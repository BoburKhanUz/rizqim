<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Cash\CashDesk;
use App\Domain\Courier\Cash\CashDrawer;
use App\Domain\Courier\Cash\CashHandover;
use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Cash\CashPages;
use App\Domain\Courier\Cash\CashText;
use App\Domain\Courier\Cash\DrawerMovement;
use App\Domain\Courier\Cash\RequestKey;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Events\CourierCashChanged;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\PosShift;
use App\Models\User;
use App\Rules\WholeSom;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\AsSchemaOwner;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K2-S3 (docs/PHASE7_K2_PLAN.md 2.2, 3: I-1, I-2, I-6, I-15, I-17): the staff's side of a courier's account, without a till
 * (/dispatch/cash) and with the drawer K2-S3T brings.
 */
class CashDeskTest extends TestCase
{
    use CashFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCash('100000');
    }

    /** A delivered cash order on $phone's courier's account. */
    private function delivered(?array $phone = null): Order
    {
        $phone ??= $this->phone;
        $delivery = $this->away($phone);
        $this->applied($phone, 'delivered', $delivery);

        return $delivery->order->refresh();
    }

    // --- cash that changes hands

    public function test_cash_is_received_up_to_what_is_owed(): void
    {
        $this->delivered();
        $this->accepted();
        // Owed, and the food they are about to carry: paid in ahead
        CourierContract::assertMatches('dispatch.cash_receive.422.exceeds_due', $this->receive($this->courier, '100001')->assertStatus(422)->json());
        $this->receive($this->courier, '100001')->assertJsonPath('data.max', '100000.00')->assertJsonPath('message', "Kuryer buncha pul topshirmaydi: eng ko'pi bilan 100 000 so'm.");
        $answer = $this->receive($this->courier, '30000')->assertOk();
        CourierContract::assertMatches('dispatch.cash_receive', $answer->json());
        $this->assertSame(['20000.00', '0.00'], [$answer->json('data.balance'), $answer->json('data.held')]);
        $handover = CourierCashHandover::query()->sole();
        $this->assertSame([$answer->json('data.handover_uuid'), 'in', 'staff', '50000.00', '30000.00', $this->manager->id, null, null],
            [$handover->uuid, $handover->direction->value, $handover->source->value, (string) $handover->balance_before, (string) $handover->counted_amount, $handover->received_by, $handover->shift_id, $handover->cash_movement_id]);
        $audit = AuditLog::query()->where('action', 'courier_cash.receive')->sole();
        $this->assertSame([['balance' => '50000.00'], ['balance' => '20000.00']], [$audit->before, $audit->after]);

        CourierContract::assertMatches('dispatch.cash_receive.422.nothing_to_hand_over', $this->receive($this->second, '1000')->assertStatus(422)->json());
        $this->proven();
    }

    public function test_cash_is_given_back_up_to_what_the_store_owes(): void
    {
        $this->accepted();
        $this->receive($this->courier, '50000')->assertOk();
        CourierContract::assertMatches('dispatch.cash_payout.422.exceeds_credit', $this->payout($this->courier, '50001')->assertStatus(422)->json());
        $answer = $this->payout($this->courier, '20000')->assertOk();
        CourierContract::assertMatches('dispatch.cash_payout', $answer->json());
        $this->assertSame('-30000.00', $answer->json('data.balance'));
        // The till's cash would leave with the courier: nothing is owed to the other one
        $this->payout($this->second, '1')->assertStatus(422)->assertJsonPath('data.max', '0.00');
        $this->proven();
    }

    /** I-6: a key is one hand-over, on whatever screen it comes. */
    public function test_the_same_key_is_the_same_money(): void
    {
        $this->delivered();
        [$key, $long] = [(string) Str::uuid(), str_repeat('k', 90)];
        $first = $this->receive($this->courier, '20000', $key)->assertOk()->json();
        $this->assertSame($first, $this->receive($this->courier, '20000', $key)->assertOk()->json());
        // Another screen: no answer of the middleware's is kept there, the service knows the key
        $desk = app(CashDesk::class);
        $ask = fn (string $amount, string $key, ?User $courier = null) => new CashHandover($this->store->id, ($courier ?? $this->courier)->id, Money::of($amount), $this->owner, $key);
        $again = $desk->receive($ask('20000', $key));
        $this->assertSame([true, $first['data']['handover_uuid'], '30000.00'], [$again->replayed, $again->handover->uuid, $again->balance->toString()]);
        $this->assertFalse($desk->receive($ask('10000', $long))->replayed);
        $this->assertTrue($desk->receive($ask('10000', $long))->replayed);
        $this->assertSame([hash('sha256', $long), 'short'], [CourierCashHandover::query()->latest('id')->value('request_key'), RequestKey::of('short')]);

        // Other money under the same key
        foreach ([fn () => $desk->receive($ask('5000', $key)), fn () => $desk->payout($ask('20000', $key)), fn () => $desk->receive($ask('20000', $key, $this->second))] as $other) {
            try {
                $other();
                $this->fail('one key, two hand-overs');
            } catch (CourierRefusal $e) {
                $this->assertSame(409, $e->status);
            }
        }
        $this->assertSame(['collected:50000.00', 'handover:-20000.00', 'handover:-10000.00'], $this->lines());
        $this->proven();
    }

    public function test_nobody_takes_their_own_money(): void
    {
        foreach (['receive' => ['counted_amount' => '1000'], 'payout' => ['amount' => '1000']] as $path => $body) {
            $this->cash("{$this->manager->id}/{$path}", $body)->assertStatus(422)->assertJsonPath('data.reason', 'self_receive');
        }
        CourierContract::assertMatches('dispatch.cash_receive.422.self_receive', $this->receive($this->manager, '1000')->json());
        $this->assertSame(0, CourierCashAccount::query()->where('courier_id', $this->manager->id)->count());
    }

    /** K2-S3T's side: the drawer moves once per key, after every refusal, and a refusal of its own undoes everything. */
    public function test_a_till_brings_its_drawer(): void
    {
        $this->delivered();
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $shift = $this->till($cashier);
        $drawer = new class($shift, $cashier->id) implements CashDrawer
        {
            /** @var list<string> */
            public array $moved = [];

            public bool $closed = false;

            public function __construct(private readonly PosShift $shift, private readonly int $cashierId) {}

            public function move(HandoverDirection $direction, Money $amount): DrawerMovement
            {
                $this->moved[] = "{$direction->value}:{$amount->toString()}";
                if ($this->closed) {
                    throw new CourierRefusal('Smena yopilgan.', 409, 'shift_closed');
                }
                $movement = CashMovement::create(['store_id' => $this->shift->store_id, 'branch_id' => $this->shift->branch_id, 'shift_id' => $this->shift->id, 'type' => 'cash_in', 'amount' => $amount->toString(), 'note' => 'Kuryer', 'user_id' => $this->cashierId]);

                return new DrawerMovement($this->shift->id, $movement->id, $this->shift->branch_id);
            }
        };
        $ask = fn (string $amount, string $key) => new CashHandover($this->store->id, $this->courier->id, Money::of($amount), $cashier, $key, 'Kassaga', $drawer);
        $desk = app(CashDesk::class);
        $done = $desk->receive($ask('50000', 'one'));
        $this->assertTrue($desk->receive($ask('50000', 'one'))->replayed);
        $this->assertSame(['in:50000.00'], $drawer->moved);
        $this->assertSame(['till', $shift->id, CashMovement::query()->sole()->id], [$done->handover->source->value, $done->handover->shift_id, $done->handover->cash_movement_id]);

        // More than is owed: refused before the drawer is asked
        $this->refused('nothing_to_hand_over', fn () => $desk->receive($ask('1', 'two')));
        $this->assertCount(1, $drawer->moved);
        $this->delivered();
        $drawer->closed = true;
        $this->refused('shift_closed', fn () => $desk->receive($ask('50000', 'three')));
        $this->assertSame(['50000.00', 1], [$this->balance(), CourierCashHandover::query()->count()]);
        $this->proven();
    }

    private function till(User $cashier): PosShift
    {
        $attributes = ['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'opened_by' => $cashier->id, 'opened_at' => now(), 'business_date' => now()->toDateString(), 'opening_cash' => 0, 'status' => 'open'];

        return PosShift::forceCreate($attributes)->refresh();
    }

    private function refused(string $reason, \Closure $work): CourierRefusal
    {
        try {
            $work();
        } catch (CourierRefusal $e) {
            $this->assertSame($reason, $e->reason);

            return $e;
        }
        $this->fail("not refused: {$reason}");
    }

    // --- corrections (I-15)

    public function test_an_order_paid_by_transfer_comes_off_the_account_once(): void
    {
        $order = $this->delivered();
        $body = ['order_uuid' => $order->uuid, 'note' => "Mijoz kartaga o'tkazgan"];
        $answer = $this->cash("{$this->courier->id}/non-cash", $body)->assertOk();
        CourierContract::assertMatches('dispatch.cash_non_cash', $answer->json());
        $this->assertSame([['collected:50000.00', 'non_cash:-50000.00'], '0.00'], [$this->lines(), $answer->json('data.balance')]);
        $this->assertSame($body['note'], CourierCashEntry::query()->latest('id')->first()->note);
        CourierContract::assertMatches('dispatch.cash_non_cash.409.already_reversed', $this->cash("{$this->courier->id}/non-cash", $body)->assertStatus(409)->json());
        $this->assertStringNotContainsString('kartaga', (string) AuditLog::query()->where('action', 'courier_cash.non_cash')->sole()->toJson());

        // Another courier's, one on its way, one of nobody
        $this->cash("{$this->second->id}/non-cash", $body)->assertStatus(422)->assertJsonPath('data.reason', 'not_collected');
        $away = $this->away();
        CourierContract::assertMatches('dispatch.cash_non_cash.422.not_collected', $this->cash("{$this->courier->id}/non-cash", ['order_uuid' => $away->order->uuid] + $body)->assertStatus(422)->json());
        $this->cash("{$this->courier->id}/non-cash", ['order_uuid' => (string) Str::uuid()] + $body)->assertStatus(404);
        $this->proven();
    }

    /** What an old price with tiyin left on an account: the till and hands take whole so'm, a correction closes the rest. */
    public function test_tiyin_left_on_an_account_go_only_as_the_exact_rest(): void
    {
        $delivery = $this->away(null, ['total_price' => '50000.50']);
        $this->applied($this->phone, 'delivered', $delivery);
        $this->assertSame('50000.50', $this->balance());
        $refused = fn (TestResponse $answer, string $field) => $this->assertSame([WholeSom::MESSAGE], $answer->assertStatus(422)->json("errors.{$field}"));
        // The whole debt is a sum of its own; any other with tiyin is not
        $refused($this->receive($this->courier, '49999.50'), 'counted_amount');
        $this->receive($this->courier, '50000')->assertOk()->assertJsonPath('data.balance', '0.50');
        $shortage = fn (string $amount) => $this->cash("{$this->courier->id}/shortage", ['amount' => $amount, 'reason' => 'Eski narxdan qolgan tiyin']);
        $refused($shortage('0.25'), 'amount');
        $shortage('0.50')->assertOk()->assertJsonPath('data.balance', '0.00');

        // The other way round: the order turns out to be paid by transfer, and the store owes them what it took
        $this->cash("{$this->courier->id}/non-cash", ['order_uuid' => $delivery->order->uuid, 'note' => 'Karta'])->assertOk()->assertJsonPath('data.balance', '-50000.50');
        $refused($this->payout($this->courier, '50000.50'), 'amount');
        $this->payout($this->courier, '50000')->assertOk()->assertJsonPath('data.balance', '-0.50');
        $charge = fn (string $amount) => $this->cash("{$this->courier->id}/charge", ['amount' => $amount, 'reason' => 'Eski narxdan qolgan tiyin']);
        $refused($charge('0.25'), 'amount');
        $charge('0.50')->assertOk();
        $this->assertSame('0.00', $this->balance());
        $this->proven();
    }

    public function test_a_limit_and_the_pay_saved_with_tiyin_may_stay(): void
    {
        $this->settings(['cash_limit' => '200000.50', 'pay_amount' => '7000.50']);
        $save = fn (array $body) => $this->dispatch($this->owner, 'PUT', 'settings', $body);
        $save(['max_active' => 4, 'cash_limit' => '200000.50', 'pay_amount' => 7000.5])->assertOk()
            ->assertJsonPath('data.max_active', 4)->assertJsonPath('data.cash_limit', '200000.50')->assertJsonPath('data.pay_amount', '7000.50');
        // Each keeps its own old value, not the other's
        $save(['cash_limit' => '7000.50'])->assertStatus(422)->assertJsonPath('errors.cash_limit.0', WholeSom::MESSAGE);

        $limit = fn (mixed $sum) => $this->dispatch($this->owner, 'PUT', "cash/{$this->courier->id}/limit", ['cash_limit' => $sum]);
        $limit('300000.00')->assertOk();
        CourierCashAccount::query()->where('courier_id', $this->courier->id)->update(['cash_limit' => '300000.50']);
        $limit('300000.50')->assertOk();
        $limit('300000.75')->assertStatus(422)->assertJsonPath('errors.cash_limit.0', WholeSom::MESSAGE);
        $this->assertSame('300000.50', CourierCashAccount::query()->where('courier_id', $this->courier->id)->sole()->cash_limit);
    }

    /** The list tells when somebody last brought money: the last row of each courier, not every hand-over the store ever had. */
    #[AsSchemaOwner] // only the owner of a table can ANALYZE it: for another role PostgreSQL skips it with a warning
    public function test_the_list_does_not_read_the_history(): void
    {
        $second = $this->second->id;
        $row = ['store_id' => $this->store->id, 'balance_before' => 0, 'counted_amount' => 1000, 'direction' => 'in', 'source' => 'staff', 'received_by' => $this->owner->id];
        DB::table('courier_cash_handovers')->insert(array_map(fn (int $i) => ['uuid' => (string) Str::uuid(), 'courier_id' => $i % 2 ? $this->courier->id : $second, 'request_key' => "old-{$i}",
            'created_at' => now()->subDays(400)->addMinutes($i)] + $row, range(1, 2000)));
        // Later, and not money brought by them: paid out, and a manager's own
        foreach ([['direction' => 'out'], ['source' => 'self', 'received_by' => $second]] as $i => $more) {
            DB::table('courier_cash_handovers')->insert($more + ['uuid' => (string) Str::uuid(), 'courier_id' => $second, 'request_key' => "other-{$i}", 'created_at' => now()] + $row);
        }
        DB::unprepared('ANALYZE courier_cash_handovers');
        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            if (str_contains($query->sql, 'courier_cash_handovers') && !str_starts_with($query->sql, 'EXPLAIN')) {
                $asked[] = [$query->sql, $query->bindings];
            }
        });
        $accounts = collect(app(CashPages::class)->accounts($this->store->id))->keyBy('courier.id');
        $this->assertSame([now()->subDays(400)->addMinutes(1999)->toJSON(), now()->subDays(400)->addMinutes(2000)->toJSON()],
            [$accounts[$this->courier->id]['last_received_at'], $accounts[$second]['last_received_at']]);
        $this->assertNull($accounts[$this->manager->id]['last_received_at'] ?? null);

        $this->assertCount(1, $asked);
        $read = 0;
        $walk = function (array $node) use (&$walk, &$read): void {
            if (($node['Relation Name'] ?? null) === 'courier_cash_handovers') {
                $read += ($node['Actual Rows'] + ($node['Rows Removed by Filter'] ?? 0)) * $node['Actual Loops'];
            }
            array_map($walk, $node['Plans'] ?? []);
        };
        $walk(json_decode(DB::selectOne('EXPLAIN (ANALYZE, FORMAT JSON) ' . $asked[0][0], $asked[0][1])->{'QUERY PLAN'}, true)[0]['Plan']);
        $this->assertLessThanOrEqual(count($accounts), $read);
    }

    /** The key is spent in the transaction of the line: a process that died before it answered leaves no repeat a refusal of what worked. */
    public function test_the_key_of_a_correction_is_spent_with_its_line(): void
    {
        $order = $this->delivered();
        $applied = 0;
        DB::listen(function ($query) use (&$applied) {
            $applied += (int) (str_starts_with($query->sql, 'update "idempotency_keys"') && !str_contains($query->sql, 'response_status" =') && str_contains($query->sql, '"locked_until" = ?') && $query->bindings[0] === null);
        });
        foreach (['shortage' => ['amount' => '1000', 'reason' => 'Kamomad'], 'charge' => ['amount' => '1000', 'reason' => 'Idish'], 'non-cash' => ['order_uuid' => $order->uuid, 'note' => "O'tkazma"]] as $path => $body) {
            [$applied, $key] = [0, (string) Str::uuid()];
            $this->cash("{$this->courier->id}/{$path}", $body, null, $key)->assertOk();
            $this->assertSame(1, $applied, $path);
            // No answer was stored: the repeat never hears that it was refused for the first one's work
            IdempotencyKey::query()->where('key', $key)->update(['response_status' => null, 'response_body' => null, 'response_content_type' => null, 'locked_until' => null]);
            config(['menu.idempotency.wait_seconds' => 0]);
            $lines = $this->lines();
            $this->assertNull($this->cash("{$this->courier->id}/{$path}", $body, null, $key)->assertStatus(409)->json('data.reason'), $path);
            $this->assertSame($lines, $this->lines());
        }
    }

    public function test_a_shortage_is_written_off_up_to_the_debt(): void
    {
        $this->delivered();
        CourierContract::assertMatches('dispatch.cash_shortage.422.exceeds_balance', $this->cash("{$this->courier->id}/shortage", ['amount' => '50001', 'reason' => 'Kamomad'])->assertStatus(422)->json());
        $key = (string) Str::uuid();
        $answer = $this->cash("{$this->courier->id}/shortage", ['amount' => '20000', 'reason' => 'Mijoz Aliyev bermadi'], null, $key)->assertOk();
        CourierContract::assertMatches('dispatch.cash_shortage', $answer->json());
        $this->assertSame($answer->json(), $this->cash("{$this->courier->id}/shortage", ['amount' => '20000', 'reason' => 'Mijoz Aliyev bermadi'], null, $key)->assertOk()->json());
        $this->assertSame(['collected:50000.00', 'shortage:-20000.00'], $this->lines());
        // The words are on the line, where an erasure reaches them
        $this->assertSame('Mijoz Aliyev bermadi', CourierCashEntry::query()->latest('id')->first()->note);
        $this->assertStringNotContainsString('Aliyev', (string) AuditLog::query()->where('action', 'courier_cash.shortage')->sole()->toJson());
        $this->cash("{$this->second->id}/shortage", ['amount' => '1', 'reason' => 'Kamomad'])->assertStatus(422)->assertJsonPath('data.max', '0.00');
        $this->proven();
    }

    public function test_a_debt_is_written_by_hand_and_once_for_an_order(): void
    {
        $office = app(CashOffice::class);
        $spent = 0;
        $charge = function (User $courier, string $amount, ?Order $order = null) use ($office, &$spent) {
            return $office->charge($this->store->id, $courier->id, Money::of($amount), 'Mijoz Aliyev puli', $order?->uuid, $this->manager, function () use (&$spent) { $spent++; });
        };
        $this->assertSame('7000.00', $charge($this->courier, '7000')->toString());
        $this->assertSame('14000.00', $charge($this->courier, '7000')->toString());
        $order = $this->delivered();
        $this->refused('already_charged', fn () => $charge($this->courier, '50000', $order));
        // Never theirs, and offered only: not found
        $this->refused('not_found', fn () => $charge($this->second, '50000', $order));
        $delivery = Delivery::query()->where('order_id', $order->id)->sole();
        $event = ['store_id' => $this->store->id, 'delivery_id' => $delivery->id, 'courier_id' => $this->second->id, 'source' => 'legacy', 'occurred_at' => now(), 'received_at' => now()];
        DeliveryEvent::create(['type' => 'offered'] + $event);
        $this->refused('not_found', fn () => $charge($this->second, '50000', $order));
        // They carried it before the one who collected, and had the money
        DeliveryEvent::create(['type' => 'picked_up'] + $event);
        $this->assertSame('50000.00', $charge($this->second, '50000', $order)->toString());
        $e = $this->refused('already_charged', fn () => $charge($this->second, '1000', $order));
        $this->assertSame(409, $e->status);
        $this->assertSame(3, $spent, 'the key is spent with the line');
        $this->refused('not_found', fn () => $charge($this->makeStaff(UserRole::COURIER, null, $this->makeStore('Boshqa')), '1000'));
        $this->refused('not_found', fn () => $charge($this->courier, '1000', $this->deliveryOrder(OrderStatus::NEW)));
        $line = CourierCashEntry::query()->where('courier_id', $this->second->id)->sole();
        $this->assertSame(['adjustment', 'Mijoz Aliyev puli', $order->id, $this->manager->id], [$line->type->value, $line->note, $line->order_id, $line->performed_by]);
        $this->assertStringNotContainsString('Aliyev', AuditLog::query()->where('action', 'courier_cash.charge')->get()->toJson());
        $this->proven();
    }

    public function test_the_route_of_a_charge(): void
    {
        $order = $this->away()->order;
        $path = "{$this->courier->id}/charge";
        $body = ['amount' => '75000.00', 'reason' => "Onlayn to'langan taom yo'lda yo'qoldi", 'order_uuid' => $order->uuid];
        $before = Money::of($this->balance());
        $key = (string) Str::uuid();
        $answer = $this->cash($path, $body, null, $key)->assertOk();
        CourierContract::assertMatches('dispatch.cash_charge', $answer->json());
        $this->assertSame($before->plus('75000')->toString(), $answer->json('data.balance'));
        // The same press again, and another one
        $this->assertSame($answer->json('data'), $this->cash($path, $body, null, $key)->assertOk()->json('data'));
        CourierContract::assertMatches('dispatch.cash_charge.409.already_charged', $this->cash($path, $body)->assertStatus(409)->json());
        $this->assertSame($before->plus('75000')->toString(), $this->balance());
        // Without an order as often as somebody answers for it
        $this->cash($path, ['amount' => '1000', 'reason' => 'Idish'])->assertOk();
        $this->cash($path, ['amount' => '1000', 'reason' => 'Idish', 'order_uuid' => null])->assertOk();
        $this->assertSame($before->plus('77000')->toString(), $this->balance());
        foreach ([['amount' => '0'], ['amount' => '-5'], ['reason' => ''], ['order_uuid' => 'x']] as $wrong) {
            $this->cash($path, $wrong + $body)->assertStatus(422);
        }
        $this->cash("{$this->second->id}/charge", $body)->assertStatus(404)->assertJsonPath('data.reason', 'not_found');
        $this->cash($path, $body, $this->makeStaff(UserRole::CASHIER, $this->branch))->assertStatus(403);
        // The lines name their order, as the two forms that take one need it
        $lines = $this->dispatch($this->manager, 'GET', "cash/{$this->courier->id}/entries")->assertOk()->json('data.entries');
        $this->assertSame([null, null, $order->uuid], array_column(array_slice($lines, 0, 3), 'order_uuid'));
        $this->proven();
    }

    public function test_a_courier_has_a_limit_of_their_own(): void
    {
        $put = fn (User $staff, mixed $limit) => $this->dispatch($staff, 'PUT', "cash/{$this->courier->id}/limit", ['cash_limit' => $limit]);
        CourierContract::assertMatches('dispatch.cash_limit', $put($this->owner, '250000')->assertOk()->json());
        $this->assertSame('250000.00', $this->api($this->phone, 'GET', 'me')->json('data.cash.limit'));
        $put($this->owner, '250000')->assertOk();
        $audit = AuditLog::query()->where('action', 'courier_cash.limit_changed')->sole();
        $this->assertSame([['cash_limit' => null], ['cash_limit' => '250000.00']], [$audit->before, $audit->after]);
        $put($this->owner, null)->assertOk()->assertJsonPath('data.limit', '100000.00');
        $put($this->manager, '1')->assertForbidden();
    }

    // --- what is read

    public function test_the_list_is_everybody_who_may_deliver_and_whoever_owes(): void
    {
        $this->delivered();
        $accepted = $this->accepted();
        $this->receive($this->courier, '10000')->assertOk();
        $this->settings(['cash_limit' => '60000']);
        // Somebody who left with the store's money, and one who left with nothing
        $gone = $this->makeStaff(UserRole::COURIER, $this->branch, null, ['name' => 'Ketgan']);
        $clean = $this->makeStaff(UserRole::COURIER, $this->branch, null, ['name' => 'Toza']);
        $desk = app(CashOffice::class);
        $desk->charge($this->store->id, $gone->id, Money::of('7000'), 'Qarz', null, $this->owner);
        $desk->charge($this->store->id, $clean->id, Money::of('7000'), 'Qarz', null, $this->owner);
        $this->receive($clean, '7000')->assertOk();
        User::query()->whereKey([$gone->id, $clean->id])->update(['blocked_at' => now()]);

        $answer = $this->dispatch($this->manager, 'GET', 'cash')->assertOk();
        CourierContract::assertMatches('dispatch.cash', $answer->json());
        $rows = collect($answer->json('data'))->keyBy('courier.id');
        $this->assertSame([
            'courier' => ['id' => $this->courier->id, 'name' => $this->courier->name, 'active' => true],
            'balance' => '40000.00', 'held' => '0.00', 'limit' => '60000.00', 'limit_own' => false, 'max_receivable' => '90000.00', 'max_payout' => '0.00',
            'due_orders' => [['order_code' => $accepted->order->short_code, 'delivery_uuid' => $accepted->uuid, 'due' => '30000.00']],
        ], collect($rows[$this->courier->id])->except('last_received_at')->all());
        $this->assertNotNull($rows[$this->courier->id]['last_received_at']);
        $this->assertSame([false, '7000.00', null], [$rows[$gone->id]['courier']['active'], $rows[$gone->id]['balance'], $rows[$gone->id]['last_received_at']]);
        $this->assertFalse($rows->has($clean->id));
        $this->assertTrue($rows->has($this->second->id));

        // I-13, this row's part: a blocked courier can still pay
        $this->receive($gone, '7000')->assertOk()->assertJsonPath('data.balance', '0.00');
    }

    public function test_the_lines_come_page_by_page(): void
    {
        $office = app(CashOffice::class);
        foreach (range(1, 52) as $sum) {
            $office->charge($this->store->id, $this->courier->id, Money::of($sum), "Qarz {$sum}", null, $this->owner);
        }
        $order = $this->delivered();
        $first = $this->dispatch($this->manager, 'GET', "cash/{$this->courier->id}/entries")->assertOk();
        CourierContract::assertMatches('dispatch.cash_entries', $first->json());
        $this->assertSame([50, 'collected', $order->short_code, '51378.00'], [count($first->json('data.entries')), ...array_values(array_intersect_key($first->json('data.entries.0'), array_flip(['type', 'order_code']))), $first->json('data.entries.0.balance_after')]);
        $next = $this->dispatch($this->manager, 'GET', "cash/{$this->courier->id}/entries", ['cursor' => $first->json('data.next_cursor')])->assertOk();
        $this->assertSame([['Qarz 3', 'Qarz 2', 'Qarz 1'], null], [array_column($next->json('data.entries'), 'note'), $next->json('data.next_cursor')]);

        // The courier's own
        $own = $this->api($this->phone, 'GET', 'cash')->assertOk();
        CourierContract::assertMatches('courier.cash', $own->json());
        $this->assertSame(['51378.00', '0.00', '100000.00', '0.00'], [$own->json('data.balance'), $own->json('data.held'), $own->json('data.limit'), $own->json('data.max_payout')]);
        $this->assertSame($first->json('data.entries'), $own->json('data.entries'));
    }

    // --- whose store it is (I-17)

    public function test_another_stores_courier_is_not_found_and_two_stores_are_two_accounts(): void
    {
        $other = $this->makeStore('Boshqa');
        $this->courierApp(true, $other);
        $theirOwner = $this->makeStaff(UserRole::OWNER, null, $other);
        $order = $this->delivered();
        foreach (['receive' => ['counted_amount' => '1'], 'payout' => ['amount' => '1'], 'shortage' => ['amount' => '1', 'reason' => 'x'], 'non-cash' => ['order_uuid' => $order->uuid, 'note' => 'x']] as $path => $body) {
            $refused = $this->cash("{$this->courier->id}/{$path}", $body, $theirOwner)->assertStatus(404);
            $this->assertSame('not_found', $refused->json('data.reason'), $path);
        }
        $this->dispatch($theirOwner, 'GET', "cash/{$this->courier->id}/entries")->assertStatus(404);
        $this->dispatch($theirOwner, 'PUT', "cash/{$this->courier->id}/limit", ['cash_limit' => '1'])->assertStatus(404);
        $this->assertNotContains($this->courier->id, array_column(array_column($this->dispatch($theirOwner, 'GET', 'cash')->json('data'), 'courier'), 'id'));

        // The courier works for the other store now: what they owe here stays here
        $this->courier->forceFill(['store_id' => $other->id, 'branch_id' => null])->save();
        app(CashOffice::class)->charge($other->id, $this->courier->id, Money::of('3000'), 'Qarz', null, $theirOwner);
        $this->assertSame(['50000.00', '3000.00'], CourierCashAccount::query()->where('courier_id', $this->courier->id)->orderBy('store_id')->pluck('balance')->map(strval(...))->all());
        $book = app(CourierCashBook::class);
        $this->assertSame(['balance' => '53000.00', 'held' => '0.00'], $book->outstanding($this->courier->id));
        $this->assertSame(['balance' => '3000.00', 'held' => '0.00'], $book->outstanding($this->courier->id, $other->id));
        $this->assertNull($book->outstanding($this->second->id));
        // Store by store from outside a tenant, and from a request bound to one of them (an account's deletion, the app switched off)
        $context = app(TenantContext::class);
        $each = fn () => TenantRls::asApp(fn () => array_map(fn (int $id) => $context->runAs($id, fn () => $book->outstanding($this->courier->id, $id)), [$this->store->id, $other->id]));
        $open = [['balance' => '50000.00', 'held' => '0.00'], ['balance' => '3000.00', 'held' => '0.00']];
        $this->assertSame($open, $each());
        $this->assertSame($open, $context->runAs($other->id, fn () => DB::transaction($each)));
        $this->assertSame($open[1], $context->runAs($other->id, fn () => DB::transaction(fn () => $book->outstanding($this->courier->id, $other->id))));
        $this->receive($this->courier, '50000')->assertOk()->assertJsonPath('data.balance', '0.00');
        $this->proven();
    }

    // --- the journal and the event (I-1)

    public function test_a_line_is_never_changed(): void
    {
        $this->delivered();
        $id = CourierCashEntry::query()->sole()->id;
        foreach ([fn () => DB::table('courier_cash_entries')->where('id', $id)->update(['performed_by' => $this->owner->id]), fn () => DB::table('courier_cash_entries')->where('id', $id)->delete()] as $change) {
            try {
                DB::transaction($change);
                $this->fail('the journal was changed');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append only', $e->getMessage());
            }
        }
    }

    public function test_the_screens_hear_of_it_once_per_change(): void
    {
        $delivery = $this->away();
        Event::fake([CourierCashChanged::class]);
        $this->applied($this->phone, 'delivered', $delivery);
        Event::assertDispatchedTimes(CourierCashChanged::class, 1);
        $key = (string) Str::uuid();
        $this->receive($this->courier, '1000', $key)->assertOk();
        Event::assertDispatchedTimes(CourierCashChanged::class, 2);
        app(CashDesk::class)->receive(new CashHandover($this->store->id, $this->courier->id, Money::of('1000'), $this->manager, $key));
        $this->receive($this->courier, '900000')->assertStatus(422);
        Event::assertDispatchedTimes(CourierCashChanged::class, 2);
    }

    public function test_a_sum_is_read_as_people_write_it(): void
    {
        $this->assertSame(["0 so'm", "999 so'm", "1 000 so'm", "-85 000 so'm", "1 234 567,50 so'm"],
            array_map(fn (string $sum) => CashText::sum(Money::of($sum)), ['0', '999', '1000', '-85000', '1234567.5']));
    }
}
