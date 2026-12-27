<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\AccountEraser;
use App\Domain\Account\Deletion\ErasedAccountMarkers;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\KeshbekTransfer;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Auth\AccountLinkingService;
use App\Services\Promo\InvalidPromoCodeException;
use App\Services\Promo\PromoCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * Phase 9, the third review, M1 (plan 3.1, "Meniki emas"): "not mine" and "I cannot reach Telegram" open an empty
 * account on the same phone, and that account must not be a clean one: the running cash ban and the promo uses of the
 * account before it come along under the phone's hash; its debt does not. And an account that waits for its erasure
 * while its phone's proof moves still leaves its debt, ban and uses under that phone when it is erased.
 */
class ProofMovedMarkerTest extends TestCase
{
    use AccessFixtures;
    use CustomerAppFlow;
    use RefreshDatabase;

    private const CHAT = '7790';

    private PromoCode $promo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpCustomerApp();
        // Not a secret: any non-empty string keys the markers' HMAC in a test
        config([
            'account_deletion.marker_key' => str_repeat('marker-key-of-a-test-', 2),
            'account_deletion.enabled' => true,
            'orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1],
        ]);
        $this->promo = PromoCode::create(['code' => 'BIRMARTA9', 'type' => 'fixed', 'value' => 5000, 'is_active' => true, 'per_user_limit' => 1]);
    }

    private function markers(): ErasedAccountMarkers
    {
        return app(ErasedAccountMarkers::class);
    }

    /** A customer with something to escape: a cash ban, a once-per-customer code used, a debt */
    private function indebted(?string $telegramId = null, string $debt = '-30000.00'): User
    {
        $user = $this->customer(self::PHONE, $telegramId);
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $user->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDays(3)]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $user->id, 'promo_code_id' => $this->promo->id]);
        DB::table('users')->where('id', $user->id)->update(['balance' => $debt]);

        return $user->refresh();
    }

    private function notMine(string $uuid = self::DEVICE): TestResponse
    {
        $step = $this->verify(self::PHONE, $this->device($uuid))->assertStatus(202)->assertJsonPath('data.reason', 'existing_account')->json('data');

        return $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'not_mine']);
    }

    private function decline(string $uuid = self::DEVICE): TestResponse
    {
        $step = $this->verify(self::PHONE, $this->device($uuid))->assertStatus(202)->assertJsonPath('data.reason', 'approval_required')->json('data');

        return $this->anonymous('/auth/phone/approval/decline', ['approval_token' => $step['approval_token']]);
    }

    private function balance(User|int $user): string
    {
        return (string) DB::table('users')->where('id', $user instanceof User ? $user->id : $user)->value('balance');
    }

    private function promoRefused(User $user, ?PromoCode $promo = null): bool
    {
        try {
            app(PromoCodeService::class)->discountFor($promo ?? $this->promo, $this->store->id, '50000', $user->id);

            return false;
        } catch (InvalidPromoCodeException) {
            return true;
        }
    }

    /** The account asks for its deletion */
    private function waiting(User $user): AccountDeletionRequest
    {
        return app(AccountDeletion::class)->request($user, null, true, null, AccountDeletionRequest::VIA_ADMIN);
    }

    private function eraseDue(AccountDeletionRequest $request): void
    {
        $this->travelTo($request->refresh()->execute_after->copy()->addMinute());
        $this->assertSame(AccountEraser::ERASED, app(AccountEraser::class)->erase($request));
    }

    public function test_not_mine_does_not_escape_the_ban_and_the_promo_limit_and_leaves_the_debt_where_it_is(): void
    {
        $old = $this->indebted();

        $new = User::findOrFail($this->notMine()->assertOk()->assertJsonPath('data.is_new_user', true)->json('data.user.id'));

        $this->assertTrue(Order::cashPickupBanApplies($new->id), 'the cash ban came along');
        $this->assertTrue($this->promoRefused($new), 'the once-per-customer code is used');
        $this->assertSame(1, $this->markers()->promoUses($new->id, $this->promo->id));
        // The debt stays on the account that made it, which lives on: a recycled number inherits no stranger's debt
        $this->assertSame(['-30000.00', '0.00'], [$this->balance($old), $this->balance($new)]);
        $this->assertSame(0, KeshbekTransfer::count());

        $marker = DB::table('erased_account_markers')->sole();
        $this->assertSame([$this->markers()->hmac(self::PHONE), null, $new->id, '0.00', null], [$marker->phone_hmac, $marker->telegram_hmac, (int) $marker->applied_user_id, (string) $marker->debt, $marker->debt_user_id]);
        // The old account is what it was: its own ban, its own use, counted once
        $this->assertTrue(Order::cashPickupBanApplies($old->id));
        $this->assertSame(0, $this->markers()->promoUses($old->id, $this->promo->id));

        // The ban is the old one, not a new thirty days
        $this->travel(28)->days();
        $this->assertFalse(Order::cashPickupBanApplies($new->id));
    }

    public function test_declining_the_approval_does_not_escape_them_either(): void
    {
        $old = $this->indebted(self::CHAT);

        $new = User::findOrFail($this->decline()->assertOk()->json('data.user.id'));

        $this->assertTrue(Order::cashPickupBanApplies($new->id));
        $this->assertTrue($this->promoRefused($new));
        $this->assertSame(['-30000.00', '0.00'], [$this->balance($old), $this->balance($new)]);
    }

    public function test_an_account_with_nothing_to_carry_leaves_no_marker(): void
    {
        $this->customer();
        $this->notMine()->assertOk();
        $this->assertSame(0, DB::table('erased_account_markers')->count());
    }

    public function test_the_memory_goes_on_through_a_second_not_mine(): void
    {
        $old = $this->indebted();
        $first = User::findOrFail($this->notMine()->assertOk()->json('data.user.id'));
        // A use of the second account's own
        $other = PromoCode::create(['code' => 'YANABITTA', 'type' => 'fixed', 'value' => 5000, 'is_active' => true, 'per_user_limit' => 1]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $first->id, 'promo_code_id' => $other->id]);
        $this->travel(2)->minutes();

        $second = User::findOrFail($this->notMine(self::OTHER_DEVICE)->assertOk()->json('data.user.id'));

        $this->assertNotSame($first->id, $second->id);
        $this->assertTrue(Order::cashPickupBanApplies($second->id));
        $this->assertSame([1, 1], [$this->markers()->promoUses($second->id, $this->promo->id), $this->markers()->promoUses($second->id, $other->id)]);
        // The first taker keeps what it was given
        $this->assertTrue(Order::cashPickupBanApplies($first->id));
        $this->assertSame([1, 0], [$this->markers()->promoUses($first->id, $this->promo->id), $this->markers()->promoUses($first->id, $other->id)]);
        $this->assertSame('-30000.00', $this->balance($old));
    }

    /** H9: the proof comes back to the account that made the uses: they are its own already */
    public function test_the_account_that_takes_its_proof_back_is_not_charged_twice(): void
    {
        $old = $this->indebted(self::CHAT);
        $twice = PromoCode::create(['code' => 'IKKIMARTA', 'type' => 'fixed', 'value' => 5000, 'is_active' => true, 'per_user_limit' => 2]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $old->id, 'promo_code_id' => $twice->id]);
        $new = User::findOrFail($this->decline()->assertOk()->json('data.user.id'));
        $this->travel(2)->minutes();

        $miniApp = $old->createToken('telegram')->plainTextToken;
        $this->as($miniApp, 'POST', '/phone/send-code', ['phone' => self::PHONE])->assertOk();
        $this->as($miniApp, 'POST', '/phone/verify-code', ['phone' => self::PHONE, 'code' => end($this->sms[self::PHONE])])->assertOk();
        $this->assertNotNull($old->refresh()->phone_verified_at);

        $this->assertFalse($this->promoRefused($old, $twice), 'one of the two uses is left');
        $this->assertTrue($this->promoRefused($old));
        $this->assertTrue($this->promoRefused($new));
        $this->assertTrue(Order::cashPickupBanApplies($new->id));
        $this->assertSame('-30000.00', $this->balance($old));

        // Erased later, the use is still one use for whoever comes back by the phone
        $this->eraseDue($this->waiting($old));
        $this->markers()->applyTo($new->refresh(), self::PHONE);
        $this->assertSame([1, 1], [$this->markers()->promoUses($new->id, $this->promo->id), $this->markers()->promoUses($new->id, $twice->id)]);
    }

    /** What an earlier ERASED account left under the phone was the old account's before the number was "not mine" */
    public function test_an_erased_strangers_debt_under_the_phone_goes_to_the_account_that_held_the_proof(): void
    {
        $erased = $this->customer();
        DB::table('users')->where('id', $erased->id)->update(['balance' => '-7000.00']);
        $old = $this->indebted(null, '0.00');
        $this->eraseDue($this->waiting($erased));
        $this->travel(-15)->days();

        $new = User::findOrFail($this->notMine()->assertOk()->json('data.user.id'));

        $this->assertSame(['0.00', '-7000.00', '0.00'], [$this->balance($erased), $this->balance($old), $this->balance($new)]);
        $this->assertTrue($this->promoRefused($new));
    }

    /** The purge of the night has not come by yet: the key of a marker past its time is free */
    public function test_a_marker_past_its_time_does_not_stand_in_the_way(): void
    {
        $gone = User::create(['name' => 'X', 'role' => UserRole::CUSTOMER]);
        DB::table('users')->where('id', $gone->id)->update(['balance' => '-4000.00', 'erased_at' => now()->subYear()]);
        DB::table('erased_account_markers')->insert(['phone_hmac' => $this->markers()->hmac(self::PHONE), 'debt' => '4000.00', 'debt_user_id' => $gone->id, 'expires_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()]);
        $this->indebted();

        $new = User::findOrFail($this->notMine()->assertOk()->json('data.user.id'));

        $this->assertTrue($this->promoRefused($new));
        // Purged as the night's job would have done it: the unclaimed debt is written off with a record
        $this->assertSame('0.00', $this->balance($gone));
        $this->assertSame(['-4000.00', ErasedAccountMarkers::REASON_DEBT_WRITTEN_OFF], [(string) KeshbekTransfer::sole()->amount, KeshbekTransfer::sole()->reason]);
        $this->assertSame(1, DB::table('erased_account_markers')->count());
    }

    // ---- the previous account waits for its erasure ----

    public function test_a_waiting_deletion_still_leaves_its_marker_under_the_phone_that_moved_away(): void
    {
        $old = $this->indebted();
        $request = $this->waiting($old);
        $this->travel(1)->days();

        // The person of the number is not refused
        $new = User::findOrFail($this->notMine()->assertOk()->json('data.user.id'));
        $this->assertSame('0.00', $this->balance($new));
        $this->assertTrue($this->promoRefused($new));

        $this->eraseDue($request);

        $this->assertNull($request->refresh()->phone_hmac, 'the request keeps nothing of the phone once it is over');
        $waiting = DB::table('erased_account_markers')->where('phone_hmac', $this->markers()->hmac(self::PHONE))->sole();
        $this->assertSame(['30000.00', $old->id, null], [(string) $waiting->debt, (int) $waiting->debt_user_id, $waiting->applied_user_id]);
        // The new account was not stripped meanwhile
        $this->assertSame(1, $this->markers()->promoUses($new->id, $this->promo->id));

        // The next proof of the phone brings the debt, once, and the uses are still one use
        $this->markers()->applyTo($new, self::PHONE);
        $this->markers()->applyTo($new, self::PHONE);
        $this->assertSame(['0.00', '-30000.00'], [$this->balance($old), $this->balance($new)]);
        $this->assertSame(1, $this->markers()->promoUses($new->id, $this->promo->id));
        $this->assertSame(1, KeshbekTransfer::where('reason', ErasedAccountMarkers::REASON_DEBT_CARRIED)->count());
    }

    /** A Telegram account that asked without a proved phone, and proved one by a contact during the wait */
    public function test_a_phone_proved_during_the_wait_is_kept_when_its_proof_moves(): void
    {
        $old = $this->indebted(self::CHAT);
        $old->forceFill(['phone_verified_at' => null])->save();
        $request = $this->waiting($old);
        $this->assertNull($request->refresh()->phone_hmac);
        $this->assertTrue(app(AccountLinkingService::class)->proveByContact($old->refresh(), self::PHONE));

        $this->decline()->assertOk();
        $this->assertSame($this->markers()->hmac(self::PHONE), $request->refresh()->phone_hmac);
        $this->eraseDue($request);

        $waiting = DB::table('erased_account_markers')->where('phone_hmac', $this->markers()->hmac(self::PHONE))->sole();
        $this->assertSame([$this->markers()->telegramHmac(self::CHAT), '30000.00'], [$waiting->telegram_hmac, (string) $waiting->debt]);
    }

    /** H5: an old proof is taken without a question; the waiting account's marker must find its key all the same */
    public function test_a_proof_taken_for_its_age_during_the_wait_is_kept_too(): void
    {
        $old = $this->indebted();
        $request = $this->waiting($old);
        $old->forceFill(['phone_verified_at' => now()->subDays(181), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();

        $this->verify()->assertOk()->assertJsonPath('data.is_new_user', true);
        $this->assertNull($old->refresh()->phone_verified_at);
        $this->eraseDue($request);

        $this->assertSame('30000.00', (string) DB::table('erased_account_markers')->where('phone_hmac', $this->markers()->hmac(self::PHONE))->value('debt'));
    }

    public function test_a_request_taken_back_forgets_the_phone(): void
    {
        $old = $this->indebted();
        $request = $this->waiting($old);
        $this->assertSame($this->markers()->hmac(self::PHONE), $request->refresh()->phone_hmac);
        app(AccountDeletion::class)->cancel($old);
        $this->assertNull($request->refresh()->phone_hmac);
    }

    /** No key on the server: nothing is remembered (as for an erased account's sign-in), and nothing breaks */
    public function test_without_a_marker_key_not_mine_works_as_before(): void
    {
        config(['account_deletion.marker_key' => null]);
        $old = $this->indebted();
        $request = $this->waiting($old);
        $this->assertNull($request->refresh()->phone_hmac);

        $new = User::findOrFail($this->notMine()->assertOk()->json('data.user.id'));

        $this->assertSame(0, DB::table('erased_account_markers')->count());
        $this->assertFalse($this->promoRefused($new));
        $this->assertSame(['-30000.00', '0.00'], [$this->balance($old), $this->balance($new)]);

        // The key set before the day, after the proof moved: the hash cannot be made any more, the erasure goes on
        config(['account_deletion.marker_key' => str_repeat('marker-key-of-a-test-', 2)]);
        $this->eraseDue($request);
        $this->assertSame(0, DB::table('erased_account_markers')->count());
    }

    /**
     * A seeded random walk over one phone: accounts use the promo code, owe keshbek, are answered "not mine", take
     * the proof back, ask for their deletion, are erased. After every step no account is charged with more uses than
     * others made, whoever took the phone by "not mine" remembers all that the account before it did, and the sum of
     * all balances is what was owed (a debt is moved, never made or lost).
     */
    public function test_random_walks_never_count_a_use_twice_nor_lose_one_nor_a_debt(): void
    {
        $linking = app(AccountLinkingService::class);
        for ($walk = 1; $walk <= 20; $walk++) {
            mt_srand(9300 + $walk);
            $phone = sprintf('+99893777%04d', $walk);
            $promo = PromoCode::create(['code' => "YURISH{$walk}", 'type' => 'fixed', 'value' => 5000, 'is_active' => true, 'per_user_limit' => 9]);
            $live = [$this->customer($phone)->id];
            /** @var array<int, int> $uses by account */
            $uses = [];
            $all = $live;
            $owed = 0;
            $trail = "walk {$walk}:";
            for ($step = 0; $step < 14; $step++) {
                $id = $live[mt_rand(0, count($live) - 1)];
                $holder = $linking->candidates($phone)->last();
                switch (mt_rand(0, 5)) {
                    case 0:
                        $trail .= " use#{$id}";
                        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $id, 'promo_code_id' => $promo->id]);
                        $uses[$id] = ($uses[$id] ?? 0) + 1;
                        break;
                    case 1:
                        $trail .= " debt#{$id}";
                        DB::table('users')->where('id', $id)->decrement('balance', 1000);
                        $owed += 1000;
                        break;
                    case 2:
                    case 3:
                        if ($holder === null) {
                            $new = $linking->newCustomer($phone);
                            $trail .= " new#{$new->id}";
                        } else {
                            $new = $linking->startAfresh($phone, $holder);
                            $this->assertNotNull($new);
                            $trail .= " notMine#{$holder->id}>#{$new->id}";
                        }
                        $this->markers()->applyTo($new, $phone);
                        if ($holder !== null) {
                            $before = ($uses[$holder->id] ?? 0) + $this->markers()->promoUses($holder->id, $promo->id);
                            $this->assertSame($before, $this->markers()->promoUses($new->id, $promo->id), "the new account remembers what the one before it did — {$trail}");
                        }
                        $live[] = $all[] = $new->id;
                        break;
                    case 4:
                        $trail .= " back#{$id}";
                        $user = User::findOrFail($id);
                        $linking->proveBySms($user, $phone);
                        $this->markers()->applyTo($user, $phone);
                        break;
                    default:
                        $user = User::findOrFail($id);
                        $pending = app(AccountDeletion::class)->pending($id);
                        if ($pending === null) {
                            $trail .= " ask#{$id}";
                            $this->waiting($user);
                        } elseif (count($live) > 1) {
                            $trail .= " erase#{$id}";
                            $pending->forceFill(['execute_after' => now()->subMinute()])->save();
                            $this->assertSame(AccountEraser::ERASED, app(AccountEraser::class)->erase($pending), $trail);
                            $live = array_values(array_diff($live, [$id]));
                        }
                }
                $this->assertSame(-$owed, (int) DB::table('users')->whereIn('id', $all)->sum('balance'), "a debt was made or lost — {$trail}");
                foreach ($live as $account) {
                    $others = array_sum($uses) - ($uses[$account] ?? 0);
                    $this->assertLessThanOrEqual($others, $this->markers()->promoUses($account, $promo->id), "#{$account} is charged with more uses than others made — {$trail}");
                }
            }
        }
        Cache::flush();
    }
}
