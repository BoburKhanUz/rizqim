<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\HeldDeletionsSource;
use App\Domain\Account\Deletion\SendCourierCashNotice;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Jobs\SendTelegramRequest;
use App\Models\AuditLog;
use App\Models\Complaint;
use App\Models\Store;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Courier\CourierAppFixtures;
use Tests\Feature\Courier\OpenCashFixtures;
use Tests\TestCase;

/**
 * Phase 7, K2-S7 (docs/PHASE7_K2_PLAN.md section 5, question 2, and I-13): a former courier asks for their account to be
 * deleted while something is open between them and a store. A store that owes them holds the erasure without a limit; what
 * they owe holds it for 30 days from the notice to that store's owner, and then stays in the store's records with the name.
 */
class AccountDeletionCourierCashTest extends TestCase
{
    use CourierAppFixtures;
    use DeletionFixtures;
    use OpenCashFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        $this->setUpDeletion();
        $this->useCashBook();
        config(['services.telegram.bot_token' => '123456:deletion-test-token']);
        Bus::fake([SendTelegramRequest::class]);
        $this->owner->forceFill(['telegram_id' => '900100'])->save();
        // 11:00 in Tashkent: a notice made now is sent now
        $this->travelTo(Carbon::parse('2027-02-01 06:00:00', 'UTC'));
    }

    /** Somebody who carried for the store and left it before the cash was settled, as the store's staff cannot be let go any more */
    private function formerCourier(string $balance, array $attributes = []): User
    {
        $person = $this->smsCustomer(0, $attributes + ['name' => 'Karimov Sardor']);
        $this->balance($person, $balance, $this->store->id);

        return $person;
    }

    /** Asks, and lets the daily job run on the day the wait is over (and $days later) */
    private function due(User $person, int $days = 0): AccountDeletionRequest
    {
        $request = $this->askDeletion($person);
        $this->travelTo($request->execute_after->copy()->addDays($days)->addHour());

        return $request;
    }

    /** The outcome of the daily job for the one request there is */
    private function run1(): string
    {
        $result = array_filter(array_intersect_key($this->runDailyJob()->result, array_flip(['erased', 'postponed', 'scheduled', 'canceled', 'failed'])));
        $this->assertSame([1], array_values($result));

        return (string) array_key_first($result);
    }

    /** @return array<string, mixed> */
    private function shown(User $person): array
    {
        $this->app['auth']->forgetGuards();

        return array_diff_key($this->bearerJson('GET', '/api/v1/me/deletion', $this->tokenOf($person))->assertOk()->json('data'), ['keshbek_at_stake' => 1]);
    }

    /** @return list<string> what was sent to this chat */
    private function sentTo(string $chat): array
    {
        return Bus::dispatched(SendTelegramRequest::class, fn (SendTelegramRequest $job) => (string) ($job->params['chat_id'] ?? '') === $chat)
            ->map(fn (SendTelegramRequest $job) => (string) $job->params['text'])->values()->all();
    }

    private function told(User $person): int
    {
        return AuditLog::query()->where('action', AccountDeletion::AUDIT_COURIER_CASH)->where('model_id', $person->id)->count();
    }

    public function test_a_store_that_owes_the_courier_holds_the_erasure_without_a_limit(): void
    {
        $person = $this->formerCourier('-15000.00');
        $request = $this->due($person);
        $firstDue = $request->execute_after->copy();

        $this->assertSame('postponed', $this->run1());
        $this->assertSame(['state' => 'held', 'held_reason' => 'courier_credit'], $this->shown($person));
        $this->assertCount(1, $this->sentTo('900100'));
        $this->assertStringContainsString("Karimov Sardor", $this->sentTo('900100')[0]);
        $this->assertStringContainsString("restoran kuryerga 15 000 so'm qarz", $this->sentTo('900100')[0]);
        $this->assertSame(0, app(HeldDeletionsSource::class)->collect(10)['count'], 'not yet a matter for operations');

        foreach ([29, 31, 60] as $days) {
            $this->travelTo($firstDue->copy()->addDays($days)->addHour());
            $this->assertSame('postponed', $this->run1(), "day {$days}");
        }
        $this->assertNull($person->refresh()->erased_at);
        $this->assertSame(['state' => 'held', 'held_reason' => 'courier_credit'], $this->shown($person));
        $this->assertCount(1, $this->sentTo('900100'), 'the owner is told once');

        // Operations see which store has to pay whom how much, without the person's name
        $held = app(HeldDeletionsSource::class)->collect(10);
        $this->assertSame(1, $held['count']);
        $item = $held['items'][0]->toArray();
        $this->assertSame(['account_deletion_held', "/stores/{$this->store->id}"], [$item['kind'], $item['href']]);
        $this->assertSame("Restoran sobiq kuryerga 15 000 so'm qarz, to'lanmagan · o'chirish 60 kun kechikdi", $item['subtitle']);
        $this->assertStringNotContainsString('Karimov', (string) json_encode($item));

        // Paid: a real day two days ahead, and then it is carried out
        $this->balance($person, '0.00', $this->store->id);
        $this->assertSame('held', $this->shown($person)['state']);
        $this->assertSame('new_date_pending', $this->shown($person)['held_reason']);
        $this->assertSame('scheduled', $this->run1());
        $this->assertSame(['state' => 'pending', 'execute_after' => $request->refresh()->executeAfterIso()], $this->shown($person));
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame('erased', $this->run1());
    }

    public function test_what_the_courier_owes_holds_it_for_thirty_days_and_then_stays_with_the_name(): void
    {
        $person = $this->formerCourier('70000.00');
        CourierCashEntry::create(['store_id' => $this->store->id, 'courier_id' => $person->id, 'type' => 'adjustment', 'amount' => '70000.00', 'balance_before' => '0.00', 'balance_after' => '70000.00', 'seq' => 1, 'note' => 'Sardor aytdi', 'performed_by' => $this->owner->id, 'created_at' => now()]);
        $request = $this->due($person);
        // The store's time runs from its notice: the job of the day the erasure was first due
        $firstDue = now();
        $limit = $firstDue->copy()->addDays(30);

        $this->assertSame('postponed', $this->run1());
        // The one held reason with a date: the last day of the hold
        $this->assertSame(['state' => 'held', 'held_reason' => 'courier_debt', 'execute_after' => $limit->toIso8601ZuluString()], $this->shown($person));
        $this->assertCount(1, $this->sentTo('900100'));
        $text = $this->sentTo('900100')[0];
        $this->assertStringContainsString("kuryer restoranga 70 000 so'm qarz", $text);
        $this->assertStringContainsString($limit->copy()->timezone('Asia/Tashkent')->format('d.m.Y'), $text);

        // Writes are refused with the same reason and day
        $this->app['auth']->forgetGuards();
        $this->bearerJson('POST', '/api/v1/user/profile', $this->tokenOf($person), ['name' => 'X'])->assertStatus(409)
            ->assertJsonPath('data.held_reason', 'courier_debt')->assertJsonPath('data.execute_after', $limit->toIso8601ZuluString());

        $this->travelTo($firstDue->copy()->addDays(27));
        $this->assertSame('postponed', $this->run1());
        // Two days before the limit the real day is told; before the job does it, no day is promised
        $this->travelTo($firstDue->copy()->addDays(28)->addHour());
        $this->assertSame(['state' => 'held', 'held_reason' => 'courier_debt'], $this->shown($person));
        $this->assertSame('scheduled', $this->run1());
        $day = $request->refresh()->execute_after->copy();
        $this->assertTrue($day->betweenIncluded($limit, $limit->copy()->addHours(1)), $day->toIso8601String());
        $this->assertTrue($day->greaterThanOrEqualTo($firstDue->copy()->addDays(30)), 'never sooner than 30 days from the notice');
        $this->travelTo($firstDue->copy()->addDays(29)->addHour());
        $this->assertNull($this->runDailyJob()->result['erased'] ?: null);
        $this->assertNull($person->refresh()->erased_at);

        $this->travelTo($day->copy()->addMinute());
        $this->assertSame('erased', $this->run1());
        $row = $person->refresh();
        $this->assertSame(['Karimov Sardor', null], [$row->name, $row->phone]);
        $this->assertDatabaseHas('courier_cash_accounts', ['courier_id' => $person->id, 'store_id' => $this->store->id, 'balance' => '70000.00']);
        $this->assertDatabaseHas('courier_cash_entries', ['courier_id' => $person->id, 'amount' => '70000.00', 'note' => null]);
        $this->assertSame(['courier_debt_stores' => [$this->store->id]], AuditLog::query()->where('action', 'account.erased')->sole()->payload_json['open_at_erasure']);
        $this->assertCount(1, $this->sentTo('900100'), 'the owner is told once');
        $this->assertSame(1, $this->told($person));
    }

    public function test_goods_in_hand_are_a_debt_and_cover_what_the_store_owes(): void
    {
        $person = $this->formerCourier('-50000.00');
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->assign($order, $this->courier);
        $delivery = $this->deliveryOf($order);
        Delivery::query()->whereKey($delivery->id)->update(['cash_held_by' => $person->id, 'cash_held_amount' => '50000.00', 'handover_pending' => true, 'state' => 'picked_up', 'picked_up_at' => now()]);

        $this->due($person);
        $this->assertSame('postponed', $this->run1());
        $this->assertSame('courier_debt', $this->shown($person)['held_reason']);

        // The goods are gone from their hands: now the store owes
        Delivery::query()->whereKey($delivery->id)->update(['cash_held_by' => null, 'cash_held_amount' => null, 'handover_pending' => false]);
        $this->assertSame('courier_credit', $this->shown($person)['held_reason']);
    }

    public function test_owed_by_one_store_and_owing_another_the_first_wins_and_both_owners_are_told(): void
    {
        $person = $this->formerCourier('70000.00');
        $other = $this->makeStore('Ikkinchi');
        $this->makeStaff(UserRole::OWNER, null, $other)->forceFill(['telegram_id' => '900200'])->save();
        $this->balance($person, '-20000.00', $other->id);
        $request = $this->due($person);

        $this->assertSame('postponed', $this->run1());
        $this->assertSame(['state' => 'held', 'held_reason' => 'courier_credit'], $this->shown($person));
        $this->assertSame([1, 1], [count($this->sentTo('900100')), count($this->sentTo('900200'))]);
        // Each owner hears of their own store's money alone
        $this->assertStringNotContainsString('20 000', $this->sentTo('900100')[0]);
        $this->assertStringNotContainsString('70 000', $this->sentTo('900200')[0]);

        // Paid: the debt holds on, for the time its store was given on the same day
        $this->balance($person, '0.00', $other->id);
        $this->assertSame('postponed', $this->run1());
        $this->assertSame('courier_debt', $this->shown($person)['held_reason']);
        $this->assertSame(now()->addDays(30)->toIso8601ZuluString(), $this->shown($person)['execute_after']);
        $this->assertSame(2, $this->told($person));
    }

    public function test_an_order_that_owes_the_customer_is_named_before_the_couriers_money(): void
    {
        $person = $this->formerCourier('-15000.00');
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $person->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value]);
        $this->due($person);
        DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::CANCELED->value]);
        $this->assertSame('postponed', $this->run1());
        $this->assertSame('refund_due', $this->shown($person)['held_reason']);
        $this->assertSame(1, $this->told($person), 'the store hears of its debt all the same');
    }

    public function test_a_debt_paid_in_time_lets_the_account_go_two_days_later(): void
    {
        $person = $this->formerCourier('70000.00');
        $request = $this->due($person);
        $this->assertSame('postponed', $this->run1());
        $this->travel(5)->days();
        $this->balance($person, '0.00', $this->store->id);
        $this->assertSame('scheduled', $this->run1());
        $this->travelTo($request->refresh()->execute_after->copy()->addHour());
        $this->assertSame('erased', $this->run1());
    }

    public function test_settled_during_the_wait_nothing_holds_it_and_nobody_is_told(): void
    {
        $person = $this->formerCourier('70000.00');
        $request = $this->askDeletion($person);
        $this->travel(5)->days();
        $this->assertSame('pending', $this->shown($person)['state']);
        $this->balance($person, '0.00', $this->store->id);
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame('erased', $this->run1());
        $this->assertSame([], $this->sentTo('900100'));
        $this->assertSame(0, $this->told($person));
    }

    public function test_a_debt_that_comes_up_after_the_day_was_announced_has_its_thirty_days(): void
    {
        // Held by the store's own debt, settled: the real day is announced
        $person = $this->formerCourier('-5000.00');
        $request = $this->due($person);
        $this->run1();
        $this->balance($person, '0.00', $this->store->id);
        $this->assertSame('scheduled', $this->run1());

        // A charge before that day: they owe now. The store is told of it, and has 30 days from then
        $this->balance($person, '30000.00', $this->store->id);
        $this->travelTo($request->refresh()->execute_after->copy()->addHour());
        $this->assertSame('postponed', $this->run1());
        $this->assertSame(['state' => 'held', 'held_reason' => 'courier_debt', 'execute_after' => now()->addDays(30)->toIso8601ZuluString()], $this->shown($person));
        $this->assertSame(2, $this->told($person));

        // And a credit voids an announced day like a customer's money does
        $this->travel(29)->days();
        $this->assertSame('scheduled', $this->run1());
        $this->balance($person, '-5000.00', $this->store->id);
        $this->travelTo($request->refresh()->execute_after->copy()->addHour());
        $this->assertSame('postponed', $this->run1());
        $this->assertSame('courier_credit', $this->shown($person)['held_reason']);
        $this->assertCount(2, $this->sentTo('900100'), 'once of a debt and once of a credit');
    }

    /** The clock of a debt is its store's own, whatever held the erasure before it came up. */
    public function test_a_debt_that_comes_up_late_in_another_hold_has_its_thirty_days_from_the_notice(): void
    {
        $person = $this->smsCustomer(0, ['name' => 'Karimov Sardor']);
        $complaint = Complaint::create(['order_id' => $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $person->id])->id, 'user_id' => $person->id, 'type' => 'OTHER', 'description' => 'Javob yo\'q']);
        $request = $this->due($person);
        $this->assertSame('postponed', $this->run1());
        $this->assertSame(0, $this->told($person));

        // Day 25: a charge at one store; the owner is told though the erasure is held already
        $this->travel(25)->days();
        $this->balance($person, '70000.00', $this->store->id);
        $this->assertSame('postponed', $this->run1());
        $first = now();
        $this->assertCount(1, $this->sentTo('900100'));
        $this->assertStringContainsString($first->copy()->addDays(30)->timezone('Asia/Tashkent')->format('d.m.Y'), $this->sentTo('900100')[0]);
        $this->assertSame('open_complaint', $this->shown($person)['held_reason']);

        // Past the complaint's own limit the debt alone holds it, with its day
        DB::table('complaints')->where('id', $complaint->id)->update(['status' => 'closed']);
        $this->travel(10)->days();
        $this->assertSame('postponed', $this->run1());
        $this->assertSame($first->copy()->addDays(30)->toIso8601ZuluString(), $this->shown($person)['execute_after']);

        // Day 45, another store: its own 30 days, and nobody is told twice
        $this->travel(10)->days();
        $other = $this->makeStore('Ikkinchi');
        $this->makeStaff(UserRole::OWNER, null, $other)->forceFill(['telegram_id' => '900200'])->save();
        $this->balance($person, '1000.00', $other->id);
        // Not told yet: no day is promised
        $this->assertSame(['state' => 'held', 'held_reason' => 'courier_debt'], $this->shown($person));
        $this->assertSame('postponed', $this->run1());
        $second = now();
        $this->travelTo($second->copy()->addDays(27));
        $this->assertSame('postponed', $this->run1());
        $this->assertSame([1, 1], [count($this->sentTo('900100')), count($this->sentTo('900200'))]);
        $this->travelTo($second->copy()->addDays(28)->addHour());
        $this->assertSame('scheduled', $this->run1());
        $this->assertTrue($request->refresh()->execute_after->greaterThanOrEqualTo($second->copy()->addDays(30)));
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame('erased', $this->run1());
    }

    public function test_a_long_held_credit_that_becomes_a_debt_is_not_erased_at_once(): void
    {
        $person = $this->formerCourier('-15000.00');
        $this->due($person);
        $this->run1();
        $this->travel(60)->days();
        $this->balance($person, '20000.00', $this->store->id);
        $this->assertSame('postponed', $this->run1());
        $this->assertSame(['state' => 'held', 'held_reason' => 'courier_debt', 'execute_after' => now()->addDays(30)->toIso8601ZuluString()], $this->shown($person));
        $this->travel(27)->days();
        $this->assertSame('postponed', $this->run1());
    }

    /** Asked from inside a store (a tenant's transaction, under its role), every other store's money and notice is seen. */
    public function test_what_other_stores_have_open_is_found_from_inside_a_store_too(): void
    {
        $person = $this->formerCourier('70000.00');
        $elsewhere = $this->makeStore("Uchinchi do'kon");
        $request = $this->due($person);
        $this->run1();
        $inside = fn () => app(TenantContext::class)->runAs($elsewhere->id, fn () => DB::transaction(fn () => AccountDeletion::shown($request->refresh())));

        $this->assertSame(['state' => 'held', 'held_reason' => 'courier_debt', 'execute_after' => now()->addDays(30)->toIso8601ZuluString()], $inside());
        $this->balance($person, '-15000.00', $this->store->id);
        $this->balance($person, '5000.00', $elsewhere->id);
        $this->assertSame(['state' => 'held', 'held_reason' => 'courier_credit'], $inside());
    }

    /** What another transaction books while the erasure runs is met by its last read, and the whole erasure is taken back. */
    #[TestWith(['-5000.00'])]
    #[TestWith(['5000.00'])]
    public function test_money_that_comes_up_while_the_erasure_runs_takes_it_back(string $balance): void
    {
        $person = $this->smsCustomer(0, ['name' => 'Karimov Sardor']);
        $request = $this->due($person);
        $armed = true;
        DB::listen(function (QueryExecuted $query) use (&$armed, $person, $balance) {
            if ($armed && str_starts_with($query->sql, 'insert into "audit_logs"') && in_array('account.erased', $query->bindings, true)) {
                $armed = false;
                $this->balance($person, $balance, $this->store->id);
            }
        });

        $this->assertSame('postponed', $this->run1());
        $this->assertFalse($armed);
        $this->assertSame(['Karimov Sardor', AccountDeletionRequest::PENDING], [$person->refresh()->name, $request->refresh()->state]);
    }

    public function test_the_notice_waits_for_the_morning_and_says_what_is_true_then(): void
    {
        $person = $this->formerCourier('70000.00');
        $request = $this->askDeletion($person);
        Bus::fake([SendTelegramRequest::class, SendCourierCashNotice::class]);
        // The daily job's own time, 04:10 in Tashkent
        $this->travelTo($request->execute_after->copy()->addDay()->timezone('Asia/Tashkent')->setTime(4, 10));
        $this->assertSame('postponed', $this->run1());
        $job = Bus::dispatched(SendCourierCashNotice::class)->sole();
        $this->assertSame([(int) $request->id, (int) $this->store->id, 4 * 3600 + 50 * 60], [$job->requestId, $job->storeId, $job->delay]);

        $send = fn () => app()->call([$job, 'handle']);
        // Settled in the night, or the request taken back: nothing to say
        $this->balance($person, '0.00', $this->store->id);
        $send();
        $this->balance($person, '40000.00', $this->store->id);
        $request->forceFill(['state' => AccountDeletionRequest::CANCELED])->save();
        $send();
        $this->assertSame([], $this->sentTo('900100'));
        $request->forceFill(['state' => AccountDeletionRequest::PENDING])->save();
        $send();
        $this->assertStringContainsString('40 000', $this->sentTo('900100')[0]);
    }

    public function test_the_stores_group_chat_is_not_told(): void
    {
        Store::query()->whereKey($this->store->id)->update(['telegram_admin_chat_id' => '-100500']);
        $this->due($this->formerCourier('70000.00'));
        $this->run1();
        $this->assertSame([1, 0], [count($this->sentTo('900100')), count($this->sentTo('-100500'))]);
    }
}
