<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\AccountEraser;
use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Enums\HandoverSource;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\StoreRating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Courier\CourierAppFixtures;
use Tests\Feature\Courier\DispatchRequests;
use Tests\TestCase;

/**
 * Phase 7 meets Phase 9 (docs/PHASE7_PLAN.md section 6 "Hisobni o'chirish"): what an account erasure does with the courier
 * app's tables. The customer goes from the deliveries of their orders (the door's coordinates, the couriers' and the staff's
 * words about them); a former courier goes from what is theirs alone (the Telegram cards, the points they stood at, their
 * own words). What was carried, when, for how much and by whom stays: money and duty records.
 */
class AccountErasureCourierTest extends TestCase
{
    use CourierAppFixtures;
    use DeletionFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    /** Where the courier stood when they said "I am there": the customer's door */
    private const DOOR = ['lat' => 41.2811111, 'lng' => 69.2011111, 'acc' => 12];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        $this->setUpDeletion();
    }

    private function erase(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $request = $this->askDeletion($user->refresh());
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->runDailyJob();
        $this->assertSame(AccountDeletionRequest::DONE, $request->refresh()->state);
    }

    /**
     * An order of $customer the courier on $phone could not hand over at first and then did, with a decline of $first
     * before it, and a late action the staff decided about: every column of the wave that can say something of a person.
     */
    private function eventfulDelivery(User $customer, array $phone, User $first): Delivery
    {
        $delivery = $this->assigned($first, ['user_id' => $customer->id]);
        $declined = $this->phone($first);
        $this->startShift($declined)->assertOk();
        $this->api($declined, 'POST', "deliveries/{$delivery->uuid}/decline", ['reason' => 'other', 'note' => 'Olmazorova yana chaqirdi'])->assertOk();
        $this->assign($delivery->order->refresh(), $phone['user']);
        $this->api($phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();
        $this->travel(5)->seconds();
        $this->act($phone, 'picked_up', $delivery);
        $this->act($phone, 'arrived', $delivery, self::DOOR);
        $this->travel(601)->seconds();
        $failed = $this->act($phone, 'failed', $delivery, self::DOOR + ['reason' => 'absent', 'note' => "Olmazorova eshikni ochmadi"]);
        $this->assertSame('applied', $failed['status'], (string) json_encode($failed));
        $issue = CourierSyncIssue::create(['store_id' => $delivery->store_id, 'courier_id' => $phone['user']->id, 'branch_id' => $delivery->branch_id, 'delivery_id' => $delivery->id, 'type' => 'delivered', 'reason' => 'order_canceled', 'payload' => ['seen' => 1]]);
        $this->dispatch($this->manager, 'POST', "issues/{$issue->refresh()->uuid}/resolve", ['decision' => 'dismiss', 'note' => 'Olmazorova bilan gaplashildi'])->assertOk();
        TelegramOrderMessage::create(['store_id' => $delivery->store_id, 'order_id' => $delivery->order_id, 'user_id' => $phone['user']->id, 'chat_id' => 700100, 'message_id' => $delivery->id, 'kind' => 'courier_card', 'created_at' => now()]);

        return $delivery->refresh();
    }

    /** @return array<string, mixed> */
    private function delivery(Delivery $delivery): array
    {
        return (array) DB::table('deliveries')->where('id', $delivery->id)->first();
    }

    public function test_a_customer_goes_from_the_deliveries_of_their_orders_and_the_duty_records_stay(): void
    {
        $customer = $this->smsCustomer(0, ['name' => 'Olmazorova Nilufar']);
        $other = $this->smsCustomer(0, ['name' => 'Boshqa Mijoz']);
        $phone = $this->phone($this->courier);
        $this->startShift($phone)->assertOk();
        $decliner = $this->makeStaff(UserRole::COURIER, $this->branch);
        $mine = $this->eventfulDelivery($customer, $phone, $decliner);
        $this->setStatus($mine->order->refresh(), $this->owner, 'canceled', ['cancel_reason' => 'delivery_failed_absent'])->assertOk();
        $this->dispatch($this->manager, 'POST', "deliveries/{$mine->uuid}/returned", ['result' => 'received', 'note' => 'Olmazorova olmadi, qaytdi'])->assertOk();
        $theirs = $this->eventfulDelivery($other, $phone, $this->makeStaff(UserRole::COURIER, $this->branch));
        $before = $this->delivery($mine);
        $this->assertSame([true, true, true], [$before['arrived_lat'] !== null, $before['done_lat'] !== null, $before['fail_note'] !== null], 'the delivery holds what must go');
        $events = DB::table('delivery_events')->where('delivery_id', $mine->id)->count();
        $bystander = $this->delivery($theirs);

        $this->erase($customer);

        $gone = ['arrived_lat' => null, 'arrived_lng' => null, 'done_lat' => null, 'done_lng' => null, 'fail_note' => null];
        $after = $this->delivery($mine);
        $this->assertSame($gone, array_intersect_key($after, $gone));
        // Everything else of the row is the duty record: who carried it, when, how far from the door, for how much
        $this->assertEquals(array_diff_key($before, $gone), array_diff_key($after, $gone));
        $this->assertSame([$this->courier->id, 'absent'], [(int) $after['courier_id'], $after['fail_reason']]);

        $decline = DB::table('delivery_declines')->where('delivery_id', $mine->id)->sole();
        $this->assertSame([$decliner->id, 'other', null], [(int) $decline->courier_id, $decline->reason, $decline->note]);
        $issue = CourierSyncIssue::query()->where('delivery_id', $mine->id)->sole();
        $this->assertSame([['seen' => 1], 'dismiss', $this->manager->id], [$issue->payload, $issue->decision?->value, $issue->resolved_by]);
        $this->assertSame($events, DB::table('delivery_events')->where('delivery_id', $mine->id)->count());
        $returned = DB::table('delivery_events')->where('delivery_id', $mine->id)->where('type', 'return_confirmed')->sole();
        $this->assertSame([['result' => 'received'], $this->manager->id], [json_decode($returned->payload, true), (int) $returned->actor_id]);
        // The stored answers of the staff's own requests live a day, the erasure waits longer: the scheduler's daily prune
        $this->artisan('model:prune')->assertSuccessful();
        // The security journal too: nothing can be taken out of it, so the words never went in
        $this->assertSame([], $this->tablesHolding('Olmazorova', $theirs->order_id));

        // Somebody else's delivery, and the couriers' own rows, are not touched
        $this->assertSame($bystander, $this->delivery($theirs));
        $this->assertSame(1, DB::table('delivery_declines')->where('delivery_id', $theirs->id)->whereNotNull('note')->count());
        $this->assertSame(2, DB::table('telegram_order_messages')->where('user_id', $this->courier->id)->count());
        $this->assertSame($this->courier->name, $this->courier->refresh()->name);
    }

    public function test_a_former_courier_who_is_a_customer_too_goes_from_both_sides_except_the_name_in_the_stores_records(): void
    {
        $former = $this->courier;
        $former->forceFill(['name' => 'Kuryer Botir', 'phone' => '+998901112233', 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS, 'telegram_id' => '700100'])->save();
        $phone = $this->phone($former);
        $this->startShift($phone)->assertOk();
        $customer = $this->smsCustomer(0, ['name' => 'Boshqa Mijoz']);
        $carried = $this->eventfulDelivery($customer, $phone, $this->makeStaff(UserRole::COURIER, $this->branch));
        $this->setStatus($carried->order->refresh(), $this->owner, 'canceled', ['cancel_reason' => 'delivery_failed_absent'])->assertOk();
        $this->dispatch($this->owner, 'POST', "deliveries/{$carried->uuid}/returned", ['result' => 'received'])->assertOk();
        $refused = $this->assigned($former);
        $this->api($phone, 'POST', "deliveries/{$refused->uuid}/decline", ['reason' => 'personal', 'note' => 'Bolam kasal'])->assertOk();

        // The courier's own order, carried by a colleague
        $colleague = $this->phone($this->makeStaff(UserRole::COURIER, $this->branch));
        $this->startShift($colleague)->assertOk();
        $own = $this->eventfulDelivery($former, $colleague, $this->makeStaff(UserRole::COURIER, $this->branch));
        $this->travel(5)->seconds();
        $this->assertSame('applied', $this->act($colleague, 'delivered', $own, self::DOOR)['status']);

        // While they work at the store the account cannot be deleted
        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($former->refresh()), ['code' => $this->liveCode($former)])
            ->assertStatus(409)->assertJsonPath('data.reason', 'staff_account');
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/employees/{$former->id}")->assertOk();
        $this->assertSame(UserRole::CUSTOMER, $former->refresh()->role);
        $shift = $this->shiftOf($former);
        $this->assertSame('signed_out', $shift?->end_reason?->value);

        $this->erase($former);

        // What was theirs alone is gone: the cards in their chat, the points they stood at, their words, their phone
        $this->assertSame(0, DB::table('telegram_order_messages')->where('user_id', $former->id)->count());
        $row = $this->delivery($carried);
        $this->assertSame([null, null, null, null, null], [$row['arrived_lat'], $row['arrived_lng'], $row['done_lat'], $row['done_lng'], $row['fail_note']]);
        $this->assertSame(0, DB::table('delivery_declines')->where('courier_id', $former->id)->whereNotNull('note')->count());
        $this->assertSame(1, DB::table('delivery_declines')->where('courier_id', $former->id)->count());
        $device = Device::query()->findOrFail($phone['device']->id);
        $this->assertSame([null, 'erased', null], [$device->user_id, $device->name, $device->push_token], 'the shift names the phone: emptied, not deleted');
        // As a customer: their own door is gone from the colleague's delivery
        $row = $this->delivery($own);
        $this->assertSame([null, null], [$row['arrived_lat'], $row['done_lat']]);

        // The store's records of the work: the shift, who carried what, and the name behind them
        $this->assertSame([$former->id, 'signed_out'], [$shift->refresh()->courier_id, $shift->end_reason?->value]);
        $this->assertSame($former->id, (int) DB::table('deliveries')->where('id', $carried->id)->value('courier_id'));
        $account = (array) DB::table('users')->where('id', $former->id)->first();
        $this->assertSame(['Kuryer Botir', null, null], [$account['name'], $account['phone'], $account['telegram_id']]);
        foreach (['+998901112233', 'Bolam kasal'] as $needle) {
            $this->assertSame([], $this->tablesHolding($needle), $needle);
        }
    }

    /** Somebody whose only trace is the courier app's: the store must still read whose shift, hand-over or decision it was. */
    public function test_a_shift_the_food_held_or_a_decision_about_it_keeps_the_name(): void
    {
        $eraser = app(AccountEraser::class);
        [$shift, $holder, $decider, $assigner, $plain] = array_map(fn (string $name) => $this->smsCustomer(0, ['name' => $name]), ['Smena', 'Ushlagan', 'Hal qilgan', 'Biriktirgan', 'Oddiy']);
        CourierShift::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'courier_id' => $shift->id, 'started_at' => now()->subHour(), 'ended_at' => now(), 'end_reason' => 'manual']);
        $delivery = $this->assigned();
        DB::table('deliveries')->where('id', $delivery->id)->update(['cash_held_by' => $holder->id, 'cash_held_amount' => 50000, 'assigned_by' => $assigner->id]);
        CourierSyncIssue::create(['store_id' => $this->store->id, 'courier_id' => $this->courier->id, 'delivery_id' => $delivery->id, 'type' => 'delivered', 'reason' => 'order_canceled'])
            ->update(['resolved_by' => $decider->id, 'resolved_at' => now(), 'decision' => 'cash_kept']);

        $answers = array_map(fn (User $user) => $eraser->hasStaffHistory($user->id), [$shift, $holder, $decider, $assigner, $plain]);
        $this->assertSame([true, true, true, true, false], $answers);

        $this->erase($shift);
        $this->erase($plain);
        $this->assertSame(['Smena', StoreRating::DELETED_AUTHOR], [$shift->refresh()->name, $plain->refresh()->name]);
    }

    /**
     * K2 (docs/PHASE7_K2_PLAN.md section 5, question 2): a debt outlives the account in the store's books, with the name; only the
     * words typed about it go.
     */
    public function test_a_former_couriers_cash_account_stays_with_its_debt_and_the_name(): void
    {
        [$debtor, $counter] = array_map(fn (string $name) => $this->smsCustomer(0, ['name' => $name]), ['Qarzdor Botir', 'Sanagan']);
        $of = ['store_id' => $this->store->id, 'courier_id' => $debtor->id];
        CourierCashAccount::create($of + ['balance' => 60000, 'entries_count' => 2]);
        $this->assertTrue(app(AccountEraser::class)->hasStaffHistory($debtor->id));
        $handover = CourierCashHandover::create($of + ['direction' => HandoverDirection::IN, 'balance_before' => 85000, 'counted_amount' => 25000, 'source' => HandoverSource::STAFF,
            'received_by' => $counter->id, 'request_key' => 'kalit-1', 'note' => 'Ertaga beraman dedi']);
        CourierCashEntry::create($of + ['seq' => 1, 'type' => CashEntryType::COLLECTED, 'amount' => 85000, 'balance_before' => 0, 'balance_after' => 85000, 'note' => 'Eshik oldida']);
        CourierCashEntry::create($of + ['seq' => 2, 'type' => CashEntryType::HANDOVER, 'amount' => -25000, 'balance_before' => 85000, 'balance_after' => 60000, 'handover_id' => $handover->id, 'performed_by' => $counter->id]);
        $this->assertTrue(app(AccountEraser::class)->hasStaffHistory($counter->id));

        // The debt holds the erasure for the store's 30 days (AccountDeletionCourierCashTest), then it is carried out over it
        $this->app['auth']->forgetGuards();
        $request = $this->askDeletion($debtor->refresh());
        $this->travelTo($request->execute_after->copy()->addHour());
        for ($day = 0; $day < 40 && $request->refresh()->state === AccountDeletionRequest::PENDING; $day++) {
            $this->runDailyJob();
            $this->travel(1)->days();
        }
        $this->assertSame([AccountDeletionRequest::DONE, true], [$request->state, $day > 30]);

        $this->assertSame('Qarzdor Botir', $debtor->refresh()->name);
        $this->assertSame('60000.00', (string) DB::table('courier_cash_accounts')->where($of)->value('balance'));
        $this->assertSame([['85000.00', null], ['60000.00', null]], DB::table('courier_cash_entries')->where($of)->orderBy('seq')->get(['balance_after', 'note'])
            ->map(fn (object $row) => [(string) $row->balance_after, $row->note])->all());
        $this->assertSame(['25000.00', null], [(string) $handover->refresh()->counted_amount, $handover->note]);
    }

    /**
     * Every text-like column of every table, searched for the needle.
     *
     * @return list<string> table.column
     */
    private function tablesHolding(string $needle, ?int $exceptOrder = null): array
    {
        $columns = DB::select("SELECT c.relname AS t, a.attname AS col, EXISTS (SELECT 1 FROM pg_attribute d WHERE d.attrelid = c.oid AND d.attname = 'delivery_id') AS of_delivery
            FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped
            WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p') AND NOT c.relispartition
              AND format_type(a.atttypid, a.atttypmod) ~ '^(text|character|json)' AND c.relname NOT IN ('migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs')");
        $others = $exceptOrder === null ? [] : DB::table('deliveries')->where('order_id', $exceptOrder)->pluck('id')->all();
        $found = [];
        foreach ($columns as $column) {
            $query = DB::table($column->t)->whereRaw('"' . $column->col . '"::text ILIKE ?', ["%{$needle}%"]);
            if ($others !== [] && $column->t === 'deliveries') {
                $query->whereNotIn('id', $others);
            } elseif ($others !== [] && $column->of_delivery) {
                $query->whereNotIn('delivery_id', $others);
            }
            if ($query->exists()) {
                $found[] = "{$column->t}.{$column->col}";
            }
        }

        return $found;
    }
}
