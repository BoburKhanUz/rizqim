<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\AccountEraser;
use App\Domain\Account\Deletion\ErasedAccountMarkers;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\KeshbekTransfer;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 9, C0-S3, after the third review: the markers. A promo use is one use however often the accounts that
 * remember it are erased and come back; support's clear-marker takes off only the debt that is still the carried
 * one; an account with no key at all can be erased; money that becomes owed while the erasure runs stops it.
 */
class AccountMarkersThirdReviewTest extends TestCase
{
    use DeletionFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpDeletion();
    }

    /** @return array<string, mixed> */
    private function row(User|int $user): array
    {
        return (array) DB::table('users')->where('id', $user instanceof User ? $user->id : $user)->first();
    }

    /** The erasure itself, now: a due request and the eraser (what the daily job does for it) */
    private function eraseNow(User|int $user): void
    {
        $id = $user instanceof User ? $user->id : $user;
        $request = AccountDeletionRequest::create(['user_id' => $id, 'via' => AccountDeletionRequest::VIA_APP, 'state' => AccountDeletionRequest::PENDING, 'requested_at' => now()->subDays(15), 'execute_after' => now()->subMinute()]);
        DB::table('users')->where('id', $id)->update(['deletion_requested_at' => now()->subDays(15)]);
        $this->assertSame(AccountEraser::ERASED, app(AccountEraser::class)->erase($request));
    }

    private function promo(string $code, int $limit = 1): PromoCode
    {
        return PromoCode::create(['code' => $code, 'type' => 'fixed', 'value' => 5000, 'is_active' => true, 'per_user_limit' => $limit]);
    }

    private function gainTelegram(User|int $user, string $telegramId): void
    {
        DB::table('users')->where('id', $user instanceof User ? $user->id : $user)->update(['telegram_id' => $telegramId]);
    }

    private function gainPhone(User|int $user, string $phone): void
    {
        DB::table('users')->where('id', $user instanceof User ? $user->id : $user)->update(['phone' => $phone, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS]);
    }

    // ---- 1: one real use is one use ----

    public function test_a_use_is_counted_once_after_a_holder_of_the_split_marker_is_erased_again(): void
    {
        $markers = app(ErasedAccountMarkers::class);
        $promo = $this->promo('BIRMARTA3');
        $d = $this->smsCustomer(0, ['phone' => '+998935556001', 'telegram_id' => '776001']);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $d->id, 'promo_code_id' => $promo->id]);
        $this->eraseNow($d);

        $b = $this->smsCustomer(0, ['phone' => '+998935556001']);
        $markers->applyTo($b, '+998935556001');
        $c = $this->telegramCustomer(['telegram_id' => '776001']);
        $markers->applyTo($c, null, '776001');
        $this->assertSame([1, 1], [$markers->promoUses($b->id, $promo->id), $markers->promoUses($c->id, $promo->id)]);

        // C is erased in turn: its marker under the Telegram key remembers D's use
        $this->eraseNow($c);
        // B links that Telegram account: it remembers D's use twice over, and it is still one use
        $this->gainTelegram($b, '776001');
        $markers->applyTo($b->refresh(), null, '776001');
        $this->assertSame(1, $markers->promoUses($b->id, $promo->id));

        // And once more round: B erased, a new account with both keys
        $this->eraseNow($b);
        $again = $this->smsCustomer(0, ['phone' => '+998935556001', 'telegram_id' => '776001']);
        $markers->applyTo($again, '+998935556001', '776001');
        $this->assertSame(1, $markers->promoUses($again->id, $promo->id));

        // A use of the returned account's own is a second real use, remembered next to the first
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $again->id, 'promo_code_id' => $promo->id]);
        $this->eraseNow($again);
        $third = $this->telegramCustomer(['telegram_id' => '776001']);
        $markers->applyTo($third, null, '776001');
        $this->assertSame(2, $markers->promoUses($third->id, $promo->id));
    }

    /**
     * A seeded random walk: accounts are made with a phone, a Telegram id or both, use a promo code, owe keshbek,
     * prove or give up a key, are erased, in any order. After every step, for every live account:
     * - what the markers remember of the promo code for it never exceeds the real uses of the erased accounts it can
     *   descend from by its keys (each counted once);
     * - its balance is never below its own debt plus the debts of those accounts;
     * and the sum of all balances never changes (a debt is moved, never made or lost).
     */
    public function test_random_walks_never_count_a_use_twice_nor_make_or_lose_a_debt(): void
    {
        $markers = app(ErasedAccountMarkers::class);
        $everybody = [];

        for ($walk = 1; $walk <= 24; $walk++) {
            mt_srand(7100 + $walk);
            $promo = $this->promo("WALK{$walk}", 9);
            // One person's two keys (the walks with a second phone add a stranger's number to the mix)
            $keys = ['phone' => array_slice(["+9989301{$walk}001", "+9989301{$walk}002"], 0, 1 + $walk % 2), 'telegram_id' => ["91{$walk}001"]];
            /** @var array<int, array{phone: string|null, telegram_id: string|null}> $live */
            $live = [];
            /** @var array<string, array<int, true>> $memory erased accounts a key leads to */
            $memory = [];
            [$uses, $debt, $ancestors, $log] = [[], [], [], []];
            $holder = function (string $kind, string $key) use (&$live) {
                return array_filter($live, fn (array $account) => $account[$kind] === $key) !== [];
            };
            $free = function () use (&$live, $keys, $holder) {
                $free = [];
                foreach ($keys as $kind => $values) {
                    foreach ($values as $value) {
                        if (!$holder($kind, $value)) {
                            $free[] = [$kind, $value];
                        }
                    }
                }

                return $free;
            };
            $prove = function (int $id, string $kind, string $key) use ($markers, &$ancestors, &$memory) {
                $markers->applyTo(User::findOrFail($id), $kind === 'phone' ? $key : null, $kind === 'telegram_id' ? $key : null);
                $ancestors[$id] += $memory["{$kind}:{$key}"] ?? [];
            };

            for ($step = 1; $step <= 12; $step++) {
                $op = ['create', 'create', 'prove', 'prove', 'release', 'erase', 'erase'][mt_rand(0, 6)];
                $ids = array_keys($live);
                $pick = $ids !== [] ? $ids[mt_rand(0, count($ids) - 1)] : null;
                $available = $free();

                if ($op === 'create' && $available !== []) {
                    [$kind, $key] = $available[mt_rand(0, count($available) - 1)];
                    $owes = mt_rand(0, 1) * 1000 * mt_rand(1, 3);
                    $account = $kind === 'phone' ? $this->smsCustomer(-$owes, ['phone' => $key]) : $this->telegramCustomer(['telegram_id' => $key]);
                    DB::table('users')->where('id', $account->id)->update(['balance' => -$owes]);
                    $id = (int) $account->id;
                    $everybody[] = $id;
                    $live[$id] = ['phone' => null, 'telegram_id' => null];
                    $live[$id][$kind] = $key;
                    [$uses[$id], $debt[$id], $ancestors[$id]] = [mt_rand(0, 2) > 0 ? 1 : 0, $owes, []];
                    for ($use = 0; $use < $uses[$id]; $use++) {
                        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $id, 'promo_code_id' => $promo->id]);
                    }
                    $prove($id, $kind, $key);
                    $log[] = "create #{$id} {$kind} {$key} uses {$uses[$id]} debt {$owes}";
                } elseif ($op === 'prove' && $pick !== null) {
                    $lacking = array_values(array_filter($available, fn (array $key) => $live[$pick][$key[0]] === null));
                    if ($lacking === []) {
                        continue;
                    }
                    [$kind, $key] = $lacking[mt_rand(0, count($lacking) - 1)];
                    $kind === 'phone' ? $this->gainPhone($pick, $key) : $this->gainTelegram($pick, $key);
                    $live[$pick][$kind] = $key;
                    $prove($pick, $kind, $key);
                    $log[] = "prove #{$pick} {$kind} {$key}";
                } elseif ($op === 'release' && $pick !== null) {
                    $held = array_keys(array_filter($live[$pick], fn (?string $key) => $key !== null));
                    if ($held === []) {
                        continue;
                    }
                    $kind = $held[mt_rand(0, count($held) - 1)];
                    DB::table('users')->where('id', $pick)->update($kind === 'phone' ? ['phone' => null, 'phone_verified_at' => null, 'phone_verified_via' => null] : ['telegram_id' => null]);
                    $live[$pick][$kind] = null;
                    $log[] = "release #{$pick} {$kind}";
                } elseif ($op === 'erase' && $pick !== null) {
                    // The eraser first brings the account what its keys lead to, then leaves its own marker under them
                    foreach ($live[$pick] as $kind => $key) {
                        $ancestors[$pick] += $key !== null ? ($memory["{$kind}:{$key}"] ?? []) : [];
                    }
                    foreach ($live[$pick] as $kind => $key) {
                        if ($key !== null) {
                            $memory["{$kind}:{$key}"] = ($memory["{$kind}:{$key}"] ?? []) + [$pick => true] + $ancestors[$pick];
                        }
                    }
                    $this->eraseNow($pick);
                    unset($live[$pick]);
                    $log[] = "erase #{$pick}";
                } else {
                    continue;
                }

                $trail = "walk {$walk} (seed " . (7100 + $walk) . '): ' . implode('; ', $log);
                foreach (array_keys($live) as $id) {
                    $realUses = array_sum(array_intersect_key($uses, $ancestors[$id]));
                    $this->assertLessThanOrEqual($realUses, $markers->promoUses($id, $promo->id), "#{$id} is charged with more uses than were made — {$trail}");
                    $mayOwe = $debt[$id] + array_sum(array_intersect_key($debt, $ancestors[$id]));
                    $this->assertGreaterThanOrEqual(-$mayOwe, (float) $this->row($id)['balance'], "#{$id} owes more than its own and its predecessors' debt — {$trail}");
                }
                $this->assertSame(-1.0 * array_sum($debt), (float) DB::table('users')->whereIn('id', array_keys($debt))->sum('balance'), "a debt was made or lost — {$trail}");
            }
        }

        $this->assertGreaterThan(40, count($everybody));
        $this->assertSame(0, KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_WRITTEN_OFF)->count());
    }

    // ---- 2: clear-marker takes off only what is still the carried debt ----

    /** A debtor with the phone is erased; a stranger proves the number and inherits the debt */
    private function strangerWithCarriedDebt(string $phone, int $debt, ?string $telegramId = null): User
    {
        $debtor = $this->smsCustomer(-$debt, ['phone' => $phone] + ($telegramId !== null ? ['telegram_id' => $telegramId] : []));
        $this->eraseNow($debtor);
        $stranger = $this->smsCustomer(0, ['phone' => $phone]);
        app(ErasedAccountMarkers::class)->applyTo($stranger, $phone);
        $this->assertSame(number_format(-$debt, 2, '.', ''), (string) $this->row($stranger)['balance']);

        return $stranger;
    }

    /** A keshbek movement of the account with its record (a balance moved to it from another row) */
    private function recorded(User $account, int $amount): void
    {
        $other = $this->smsCustomer(0);
        DB::table('users')->where('id', $other->id)->decrement('balance', $amount);
        DB::table('users')->where('id', $account->id)->increment('balance', $amount);
        KeshbekTransfer::create(['from_user_id' => $other->id, 'to_user_id' => $account->id, 'amount' => $amount, 'reason' => KeshbekTransfer::REASON_INVITE_MERGE]);
    }

    private function clear(string $phone): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('account-deletion:clear-marker', ['--phone' => $phone, '--reason' => 'raqam yangi egasida', '--by' => 'operator']);
    }

    public function test_a_debt_of_the_stranger_s_own_is_not_written_off_as_the_carried_one(): void
    {
        $stranger = $this->strangerWithCarriedDebt('+998935557001', 7000);
        // Repaid in full (7000 of keshbek earned), then a debt of their own: 5000 taken back
        $this->recorded($stranger, 7000);
        $this->recorded($stranger, -5000);
        $this->assertSame('-5000.00', (string) $this->row($stranger)['balance']);

        $this->clear('+998935557001')->expectsOutputToContain('7000.00')->assertSuccessful();

        $this->assertSame('-5000.00', (string) $this->row($stranger)['balance'], 'the 5000 is their own debt');
        $this->assertSame(0, KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_WRITTEN_OFF)->count());
        $audit = AuditLog::query()->where('action', 'account.marker_cleared')->sole();
        $this->assertSame(['7000.00', '0.00', '7000.00'], [$audit->payload_json['debt_carried'], $audit->payload_json['debt_taken_off'], $audit->payload_json['already_repaid']]);
    }

    public function test_repayments_count_against_the_carried_debt_first(): void
    {
        $stranger = $this->strangerWithCarriedDebt('+998935557002', 7000);
        $this->recorded($stranger, -1000);
        $this->recorded($stranger, 3000);
        $this->assertSame('-5000.00', (string) $this->row($stranger)['balance']);

        $this->clear('+998935557002')->assertSuccessful();

        // 3000 repaid of the carried 7000: 4000 of it still stands and is taken off; their own 1000 stays
        $this->assertSame('-1000.00', (string) $this->row($stranger)['balance']);
        $this->assertSame('-4000.00', (string) KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_WRITTEN_OFF)->sole()->amount);
    }

    public function test_a_balance_the_records_do_not_explain_gets_nothing_taken_off(): void
    {
        $stranger = $this->strangerWithCarriedDebt('+998935557003', 7000);
        // A change with no record (an edit by hand): what was repaid cannot be told
        DB::table('users')->where('id', $stranger->id)->increment('balance', 2000);

        $this->clear('+998935557003')->expectsOutputToContain("qo'lda")->assertSuccessful();

        $this->assertSame('-5000.00', (string) $this->row($stranger)['balance']);
        $this->assertSame(0, KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_WRITTEN_OFF)->count());
        $audit = AuditLog::query()->where('action', 'account.marker_cleared')->sole();
        $this->assertSame(['0.00', true], [$audit->payload_json['debt_taken_off'], $audit->payload_json['records_unclear']]);
        // The ban and the promo memory are lifted all the same
        $this->assertSame(0, DB::table('erased_account_markers')->where('applied_user_id', $stranger->id)->count());
    }

    public function test_clearing_the_phone_of_the_debtor_who_came_back_by_both_keys_only_drops_the_phone_key(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $markers = app(ErasedAccountMarkers::class);
        $debtor = $this->smsCustomer(-5000, ['phone' => '+998935557004', 'telegram_id' => '777004']);
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $debtor->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDay()]);
        $this->eraseNow($debtor);
        // The debtor themselves: back by Telegram, then the phone proved again
        $back = $this->telegramCustomer(['telegram_id' => '777004']);
        $markers->applyTo($back, null, '777004');
        $this->gainPhone($back, '+998935557004');
        $markers->applyTo($back->refresh(), '+998935557004', '777004');
        $this->assertSame(ErasedAccountMarkers::BY_BOTH, DB::table('erased_account_markers')->sole()->applied_by);

        $this->clear('+998935557004')->assertSuccessful();

        $marker = DB::table('erased_account_markers')->sole();
        $this->assertSame([null, $markers->telegramHmac('777004'), $back->id, ErasedAccountMarkers::BY_TELEGRAM], [$marker->phone_hmac, $marker->telegram_hmac, (int) $marker->applied_user_id, $marker->applied_by]);
        $this->assertSame('-5000.00', (string) $this->row($back)['balance']);
        $this->assertTrue($markers->cashBanApplies($back->id));
        $this->assertSame(0, KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_WRITTEN_OFF)->count());
    }

    // ---- 3: an account with no key at all ----

    public function test_an_account_left_without_any_key_that_holds_a_keyless_row_is_erased(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $markers = app(ErasedAccountMarkers::class);
        $banned = $this->telegramCustomer(['telegram_id' => '777005']);
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $banned->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDay()]);
        $this->eraseNow($banned);
        $first = $this->telegramCustomer(['telegram_id' => '777005']);
        $markers->applyTo($first, null, '777005');
        // The Telegram account goes on to another row: the first keeps the ban on a row without a key, and has no key
        DB::table('users')->where('id', $first->id)->update(['telegram_id' => null]);
        $second = $this->telegramCustomer(['telegram_id' => '777005']);
        $markers->applyTo($second, null, '777005');
        $this->assertTrue($markers->cashBanApplies($first->id));

        $this->eraseNow($first);

        $this->assertNotNull($this->row($first)['erased_at']);
        $this->assertSame(0, DB::table('erased_account_markers')->where('applied_user_id', $first->id)->count());
        $this->assertSame(0, DB::table('erased_account_markers')->whereNull('phone_hmac')->whereNull('telegram_hmac')->count());
        $this->assertTrue($markers->cashBanApplies($second->id));
    }

    // ---- the residual: money that becomes owed while the erasure runs ----

    public function test_an_order_that_becomes_owed_while_the_erasure_runs_stops_it(): void
    {
        $customer = $this->smsCustomer(0, ['name' => 'Aziza Karimova']);
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value, 'notes' => 'eshik oldida']);
        $request = AccountDeletionRequest::create(['user_id' => $customer->id, 'via' => AccountDeletionRequest::VIA_APP, 'state' => AccountDeletionRequest::PENDING, 'requested_at' => now()->subDays(15), 'execute_after' => now()->subMinute()]);

        // Support cancels the order between the eraser's check and its commit (here: when the addresses are deleted)
        $done = false;
        DB::listen(function (QueryExecuted $query) use (&$done, $order) {
            if (!$done && str_contains($query->sql, 'delete from "addresses"')) {
                $done = true;
                DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::CANCELED->value]);
            }
        });

        $this->assertSame(AccountEraser::POSTPONED, app(AccountEraser::class)->erase($request));

        $this->assertTrue($done);
        $row = $this->row($customer);
        $this->assertSame(['Aziza Karimova', null], [$row['name'], $row['erased_at']]);
        $this->assertNotNull($row['phone']);
        $this->assertSame(AccountDeletionRequest::PENDING, $request->refresh()->state);
        $this->assertSame(0, AuditLog::query()->where('action', 'account.erased')->count());
        $this->assertSame(0, DB::table('erased_account_markers')->count());
    }
}
