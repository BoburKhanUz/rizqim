<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\DeclineReason;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\EndShiftWithCash;
use App\Domain\Courier\Enums\FailReason;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Enums\OfferMode;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Enums\CourierSyncStatus;
use App\Domain\Courier\Models\CourierOp;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Domain\Realtime\ChangeRevision;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 7, K1-S0 (docs/PHASE7_PLAN.md section 6): the K1 tables as the plan froze them: columns, the constraints the
 * database itself holds (one delivery per order, one open shift per courier, one registry row per op, one decline per
 * courier, the closed value sets, the cash-held pair), row-level security, and that a row cannot point at another
 * store's order, branch or delivery. The defaults of courier_settings are the ones of config/courier.php.
 */
class ContractSchemaTest extends TestCase
{
    use RefreshDatabase;
    use HooksFixtures;

    private const TABLES = [
        'courier_settings', 'courier_shifts', 'deliveries', 'delivery_events', 'delivery_declines', 'courier_ops', 'courier_sync_issues',
        'telegram_order_messages',
    ];

    /** The columns the plan names (section 6); `id` and the timestamps are the table's own */
    private const COLUMNS = [
        'courier_settings' => [
            'store_id', 'offer_mode', 'offer_timeout_s', 'decline_enabled', 'confirmation', 'pickup_requires_ready', 'max_active', 'fail_wait_s',
            'fail_return_after_s', 'arrival_radius_m', 'tracking_required', 'track_idle', 'end_shift_with_cash', 'pay_mode', 'pay_amount', 'cash_limit',
        ],
        'courier_shifts' => [
            'uuid', 'store_id', 'branch_id', 'courier_id', 'device_id', 'started_at', 'ended_at', 'end_reason', 'needs_reassign', 'over_hours_at', 'deliveries_count',
            'cash_collected', 'earnings',
        ],
        'deliveries' => [
            'uuid', 'store_id', 'branch_id', 'order_id', 'courier_id', 'courier_kind', 'self', 'state', 'offer_expires_at', 'offers_count', 'assigned_by',
            'sequence', 'assigned_at', 'accepted_at', 'picked_up_at', 'arrived_at', 'failed_at', 'completed_at', 'returned_at', 'ended_at', 'handover_pending', 'return_pending',
            'cash_to_collect', 'cash_booking', 'cash_booked_at', 'cash_held_by', 'cash_held_amount', 'food_no', 'food_gone_at', 'pay_mode', 'confirm_mode', 'confirm_result', 'code_attempts',
            'disputed', 'unpaid_online', 'arrived_lat', 'arrived_lng', 'arrived_distance_m', 'arrived_far', 'done_lat', 'done_lng', 'done_accuracy_m', 'dropoff_distance_m', 'fail_reason',
            'fail_note', 'earning_amount', 'courier_pay', 'platform_part', 'current_provider', 'provider_reason', 'search_ends_at', 'pickup_due_at', 'version',
        ],
        'delivery_events' => ['store_id', 'delivery_id', 'courier_id', 'actor_id', 'type', 'source', 'occurred_at', 'received_at', 'op_id', 'food_no', 'payload'],
        'delivery_declines' => ['store_id', 'delivery_id', 'courier_id', 'reason', 'note', 'count', 'created_at', 'declined_at'],
        'courier_ops' => ['store_id', 'op_id', 'courier_id', 'device_id', 'seq', 'type', 'delivery_id', 'status', 'reason', 'result_data', 'occurred_at', 'received_at'],
        'courier_sync_issues' => [
            'uuid', 'store_id', 'branch_id', 'courier_id', 'delivery_id', 'op_id', 'type', 'reason', 'payload', 'resolved_by', 'resolved_at', 'decision',
        ],
        'telegram_order_messages' => ['store_id', 'order_id', 'user_id', 'chat_id', 'message_id', 'kind', 'created_at'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    public function test_the_tables_have_the_columns_of_the_plan(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "{$table} is missing");
            $own = array_values(array_diff(Schema::getColumnListing($table), ['id', 'created_at', 'updated_at']));
            $expected = array_values(array_diff($columns, ['created_at']));
            sort($own);
            sort($expected);
            $this->assertSame($expected, $own, "{$table}: columns");
        }
        $this->assertSame(array_keys(self::COLUMNS), self::TABLES);
    }

    /**
     * Coordinator's decisions on the plan's gaps: `times.assigned_at` reads deliveries.assigned_at (written at each
     * assignment, cleared at release), and a repeated op_id answers the `data` of the stored result
     * (courier_ops.result_data: json, never a code, a coordinate, a phone or an address).
     */
    public function test_a_delivery_keeps_when_it_was_assigned_and_an_op_keeps_the_data_of_its_result(): void
    {
        $assigned = collect(Schema::getColumns('deliveries'))->firstWhere('name', 'assigned_at');
        $this->assertNotNull($assigned, 'deliveries.assigned_at');
        $this->assertTrue((bool) $assigned['nullable']);
        $this->assertStringStartsWith('timestamp', (string) $assigned['type_name']);
        $this->assertContains('assigned_at', (new \App\Domain\Courier\Models\Delivery())->getFillable());
        $this->assertSame('datetime', (new \App\Domain\Courier\Models\Delivery())->getCasts()['assigned_at'] ?? null);

        $data = collect(Schema::getColumns('courier_ops'))->firstWhere('name', 'result_data');
        $this->assertNotNull($data, 'courier_ops.result_data');
        $this->assertTrue((bool) $data['nullable']);
        $this->assertSame('jsonb', (string) $data['type_name']);
        $this->assertContains('result_data', (new \App\Domain\Courier\Models\CourierOp())->getFillable());
        $this->assertSame('array', (new \App\Domain\Courier\Models\CourierOp())->getCasts()['result_data'] ?? null);
    }

    public function test_every_table_is_a_store_table_under_row_level_security(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertContains($table, TenantRls::TABLES, "{$table} is not in TenantRls::TABLES");
            $store = collect(Schema::getColumns($table))->firstWhere('name', 'store_id');
            $this->assertNotNull($store);
            $this->assertFalse((bool) $store['nullable'], "{$table}.store_id must be NOT NULL");
        }
        $this->assertCount(64, TenantRls::TABLES, 'the stop-list history makes 64, a stock receipt from a photo (stock_imports, stock_import_photos, stock_paper_names) makes 63, a menu entered from photos (menu_imports, menu_import_photos) makes 60, the kilometre prices (branch_delivery_tariffs) make 58, the two of the refused receipts 57, staff_departures 55; wave K1 takes the tables under row-level security from 37 to 45, H0 (the order alarm) to 48, K2 (CashSchemaTest) to 52');

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach (self::TABLES as $table) {
            $this->assertTrue((bool) DB::scalar('SELECT relrowsecurity FROM pg_class WHERE oid = ?::regclass', [$table]), "{$table}: row-level security is off");
            $this->assertSame(1, (int) DB::scalar("SELECT count(*) FROM pg_policy WHERE polrelid = ?::regclass AND polname = 'tenant'", [$table]), "{$table}: no policy `tenant`");
        }
    }

    public function test_a_store_without_a_row_reads_the_defaults_of_the_config_and_the_table_agrees(): void
    {
        $defaults = config('courier.settings');
        $this->assertSame(CourierSettings::FIELDS, array_keys($defaults));

        $unsaved = CourierSettings::forStore($this->store->id);
        $this->assertFalse($unsaved->exists);
        $this->assertSame(0, CourierSettings::query()->count(), 'Reading the settings writes nothing');

        // The column defaults: a row created with the store alone
        $saved = CourierSettings::create(['store_id' => $this->store->id])->refresh();
        foreach ($defaults as $field => $value) {
            $this->assertSame($value, $this->plain($saved->{$field}), "courier_settings.{$field}: the column default is not the config's");
            $this->assertSame($value, $this->plain($unsaved->{$field}), "CourierSettings::forStore: {$field}");
        }
        $this->assertTrue(CourierSettings::forStore($this->store->id)->exists);

        // Owner answers of 27.12.2026 (Q1, Q2, Q4, Q5, Q8)
        $this->assertSame(OfferMode::OFFER, $saved->offer_mode);
        $this->assertTrue($saved->decline_enabled);
        $this->assertSame(ConfirmationMode::NONE, $saved->confirmation);
        $this->assertFalse($saved->track_idle);
        $this->assertFalse($saved->tracking_required, 'K3-F: a courier who refuses the location can work until the owner decides otherwise');
        $this->assertSame(EndShiftWithCash::WARN, $saved->end_shift_with_cash);
        $this->assertSame(CourierPayMode::NONE, $saved->pay_mode);
        $this->assertSame('0.00', $saved->cash_limit);
    }

    /** K3-F: no screen ever offered `tracking_required`, so a row that has it on got it from the old default. */
    #[\Tests\Concerns\AsSchemaOwner]
    public function test_the_stores_that_saved_their_settings_do_not_require_the_location_any_more(): void
    {
        $migration = require database_path('migrations/2027_01_14_100100_make_courier_tracking_optional.php');
        $migration->down();
        $row = CourierSettings::create(['store_id' => $this->store->id, 'max_active' => 5])->refresh();
        $this->assertTrue($row->tracking_required, 'the default is back');
        $migration->up();
        $this->assertSame([false, 5], [$row->refresh()->tracking_required, $row->max_active]);
        $row->delete();
        $this->assertFalse(CourierSettings::create(['store_id' => $this->store->id])->refresh()->tracking_required);

        // Down again: what an owner decided since is not known to be the default's, and stays
        $migration->down();
        $this->assertFalse(CourierSettings::forStore($this->store->id)->tracking_required);
        $migration->up();
    }

    public function test_one_settings_row_per_store_and_the_bounds_hold(): void
    {
        CourierSettings::create(['store_id' => $this->store->id]);
        $this->assertRefused('23505', fn () => CourierSettings::create(['store_id' => $this->store->id]));

        foreach (config('courier.bounds') as $field => [$min, $max]) {
            $this->assertRefused('23514', fn () => CourierSettings::query()->where('store_id', $this->store->id)->update([$field => $min - 1]), "{$field} below {$min}");
            $this->assertRefused('23514', fn () => CourierSettings::query()->where('store_id', $this->store->id)->update([$field => $max + 1]), "{$field} above {$max}");
            CourierSettings::query()->where('store_id', $this->store->id)->update([$field => $min]);
            CourierSettings::query()->where('store_id', $this->store->id)->update([$field => $max]);
        }
        $this->assertRefused('23514', fn () => CourierSettings::query()->where('store_id', $this->store->id)->update(['offer_mode' => 'auction']));
    }

    public function test_a_courier_has_one_open_shift(): void
    {
        $first = $this->shift();
        $this->assertTrue($first->isOpen());
        $this->assertTrue(Str::isUuid($first->uuid));
        $this->assertRefused('23505', fn () => $this->shift(), 'a second open shift of the same courier');

        // ended_at and end_reason are set together
        $this->assertRefused('23514', fn () => CourierShift::whereKey($first->id)->update(['ended_at' => now()]));
        CourierShift::whereKey($first->id)->update(['ended_at' => now(), 'end_reason' => CourierShiftEndReason::MANUAL->value]);
        $this->assertFalse($first->refresh()->isOpen());
        $this->assertSame(CourierShiftEndReason::MANUAL, $first->end_reason);

        $second = $this->shift();
        $this->assertSame([$second->id], CourierShift::query()->open()->pluck('id')->all());
        $this->assertRefused('23514', fn () => CourierShift::whereKey($second->id)->update(['ended_at' => now(), 'end_reason' => 'bored']));
    }

    public function test_an_order_has_one_delivery_and_its_values_are_closed(): void
    {
        $order = $this->deliveryOrder(OrderStatus::READY);
        $delivery = $this->delivery($order);
        $this->assertSame(1, $delivery->version);
        $this->assertSame(ConfirmationMode::NONE, $delivery->confirm_mode);
        $this->assertSame('own', $delivery->courier_kind->value);
        $this->assertSame('0.00', $delivery->cash_to_collect);

        $this->assertRefused('23505', fn () => $this->delivery($order), 'a second delivery of the same order');

        foreach (DeliveryState::cases() as $state) {
            Delivery::whereKey($delivery->id)->update($this->rowIn($state));
            $this->assertSame($state, $delivery->refresh()->state);
        }
        Delivery::whereKey($delivery->id)->update($this->rowIn(DeliveryState::ACCEPTED));
        $this->assertRefused('23514', fn () => Delivery::whereKey($delivery->id)->update(['state' => 'at_store']), '7A has no at_store state');
        $this->assertRefused('23514', fn () => Delivery::whereKey($delivery->id)->update(['fail_reason' => 'rain']));
        $this->assertRefused('23514', fn () => Delivery::whereKey($delivery->id)->update(['confirm_result' => 'photo']));
        $this->assertRefused('23514', fn () => Delivery::whereKey($delivery->id)->update(['cash_to_collect' => -1]));

        // 5.4: who holds the goods and for how much are one fact
        $this->assertRefused('23514', fn () => Delivery::whereKey($delivery->id)->update(['cash_held_by' => $this->courier->id]));
        $this->assertRefused('23514', fn () => Delivery::whereKey($delivery->id)->update(['cash_held_amount' => 50000]));
        Delivery::whereKey($delivery->id)->update(['cash_held_by' => $this->courier->id, 'cash_held_amount' => 50000]);
        $this->assertSame('50000.00', $delivery->refresh()->cash_held_amount);
    }

    public function test_on_the_way_is_picked_up_at_the_customer_or_failed_and_not_returned(): void
    {
        $delivery = $this->delivery($this->deliveryOrder(OrderStatus::READY));
        $expected = [
            'offered' => false, 'accepted' => false, 'picked_up' => true, 'at_customer' => true, 'failed' => true, 'delivered' => false,
            'canceled' => false, 'released' => false,
        ];
        foreach ($expected as $state => $onTheWay) {
            Delivery::whereKey($delivery->id)->update(['returned_at' => null] + $this->rowIn(DeliveryState::from($state)));
            $this->assertSame($onTheWay, $delivery->refresh()->isOnTheWay(), $state);
            $this->assertSame($onTheWay, Delivery::query()->onTheWay()->whereKey($delivery->id)->exists(), "scope: {$state}");
        }
        Delivery::whereKey($delivery->id)->update(['returned_at' => now()] + $this->rowIn(DeliveryState::FAILED));
        $this->assertFalse($delivery->refresh()->isOnTheWay(), 'failed and brought back frees the shift');
        $this->assertFalse(Delivery::query()->onTheWay()->whereKey($delivery->id)->exists());
        $this->assertTrue(Delivery::query()->active()->whereKey($delivery->id)->exists());
    }

    public function test_the_journal_the_declines_and_the_op_registry_refuse_a_repeat(): void
    {
        $delivery = $this->delivery($this->deliveryOrder(OrderStatus::READY));
        $op = (string) Str::uuid();

        $event = fn (?string $opId) => DeliveryEvent::create([
            'store_id' => $this->store->id, 'delivery_id' => $delivery->id, 'courier_id' => $this->courier->id, 'type' => DeliveryEventType::PICKED_UP,
            'source' => DeliveryEventSource::APP, 'occurred_at' => now(), 'received_at' => now(), 'op_id' => $opId,
        ]);
        $first = $event($op)->refresh();
        $this->assertSame([], $first->payload);
        $this->assertRefused('23505', fn () => $event($op), 'two journal rows of one op');
        $event(null);
        $event(null);
        $this->assertRefused('23514', fn () => DeliveryEvent::whereKey($first->id)->update(['source' => 'telegram']));

        $decline = fn () => DeliveryDecline::create(['store_id' => $this->store->id, 'delivery_id' => $delivery->id, 'courier_id' => $this->courier->id, 'reason' => DeclineReason::TOO_FAR, 'declined_at' => now()]);
        $this->assertNotNull($decline()->refresh()->created_at);
        $this->assertRefused('23505', $decline, 'one row per courier and delivery: a second decline updates it (see the decline test)');

        $registry = fn (array $over = []) => CourierOp::create($over + [
            'store_id' => $this->store->id, 'op_id' => $op, 'courier_id' => $this->courier->id, 'seq' => 1, 'type' => CourierOpType::PICKED_UP,
            'delivery_id' => $delivery->id, 'status' => CourierSyncStatus::APPLIED, 'occurred_at' => now(), 'received_at' => now(),
        ]);
        $registry();
        $this->assertRefused('23505', $registry, 'an op_id is claimed once per store');
        $this->assertRefused('23514', fn () => $registry(['op_id' => (string) Str::uuid(), 'status' => CourierSyncStatus::RETRY]), 'a retry is never stored');
        $this->assertRefused('23514', fn () => $registry(['op_id' => (string) Str::uuid(), 'status' => CourierSyncStatus::REJECTED]), 'a rejection names its reason');
        $rejected = $registry(['op_id' => (string) Str::uuid(), 'status' => CourierSyncStatus::REJECTED, 'reason' => CourierSyncRejectReason::TOO_OLD])->refresh();
        $this->assertSame(CourierSyncRejectReason::TOO_OLD, $rejected->reason);
    }

    public function test_a_sync_issue_is_open_until_decided_and_a_telegram_message_is_remembered_once(): void
    {
        $order = $this->deliveryOrder(OrderStatus::READY);
        $delivery = $this->delivery($order);
        $issue = CourierSyncIssue::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'courier_id' => $this->courier->id, 'delivery_id' => $delivery->id,
            'type' => CourierOpType::DELIVERED, 'reason' => CourierIssueReason::TOO_OLD,
        ])->refresh();
        $this->assertTrue(Str::isUuid($issue->uuid));
        $this->assertSame([], $issue->payload);
        $this->assertSame([$issue->id], CourierSyncIssue::query()->open()->pluck('id')->all());
        $this->assertSame([CourierIssueDecision::MARK_DELIVERED, CourierIssueDecision::DISMISS], $issue->reason->decisions());

        $this->assertRefused('23514', fn () => CourierSyncIssue::whereKey($issue->id)->update(['resolved_at' => now()]), 'resolved without a decision');
        $this->assertRefused('23514', fn () => CourierSyncIssue::whereKey($issue->id)->update(['resolved_at' => now(), 'decision' => 'forgive']));
        CourierSyncIssue::whereKey($issue->id)->update(['resolved_at' => now(), 'decision' => CourierIssueDecision::DISMISS->value, 'resolved_by' => $this->manager->id]);
        $this->assertSame(0, CourierSyncIssue::query()->open()->count());

        $message = fn () => TelegramOrderMessage::create(['store_id' => $this->store->id, 'order_id' => $order->id, 'user_id' => $this->courier->id, 'chat_id' => 700000001, 'message_id' => 55, 'kind' => 'courier_card']);
        $this->assertNotNull($message()->refresh()->created_at);
        $this->assertRefused('23505', $message, 'one row per Telegram message');
    }

    public function test_a_row_cannot_point_at_another_stores_order_branch_or_delivery(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The store-match triggers are PostgreSQL.');
        }
        $other = $this->makeStore('Other Burger');
        $otherBranch = $this->makeBranch($other, 'Other Branch');
        $order = $this->deliveryOrder(OrderStatus::READY);
        $delivery = $this->delivery($order);

        $this->assertRefused('23514', fn () => Delivery::create(['store_id' => $other->id, 'order_id' => $this->deliveryOrder(OrderStatus::READY)->id, 'state' => DeliveryState::OFFERED]), "another store's order");
        $this->assertRefused('23514', fn () => Delivery::whereKey($delivery->id)->update(['branch_id' => $otherBranch->id]), "another store's branch");
        $this->assertRefused('23514', fn () => $this->shift(['branch_id' => $otherBranch->id]), "a shift in another store's branch");
        $this->assertRefused('23514', fn () => DeliveryEvent::create([
            'store_id' => $other->id, 'delivery_id' => $delivery->id, 'type' => DeliveryEventType::OFFERED, 'source' => DeliveryEventSource::SYSTEM,
            'occurred_at' => now(), 'received_at' => now(),
        ]), "a journal row of another store's delivery");
        $this->assertRefused('23514', fn () => DeliveryDecline::create(['store_id' => $other->id, 'delivery_id' => $delivery->id, 'courier_id' => $this->courier->id, 'reason' => DeclineReason::OTHER, 'declined_at' => now()]));
        $this->assertRefused('23514', fn () => CourierOp::create([
            'store_id' => $other->id, 'op_id' => (string) Str::uuid(), 'courier_id' => $this->courier->id, 'seq' => 1, 'type' => CourierOpType::ARRIVED,
            'delivery_id' => $delivery->id, 'status' => CourierSyncStatus::APPLIED, 'occurred_at' => now(), 'received_at' => now(),
        ]));
        $this->assertRefused('23514', fn () => CourierSyncIssue::create([
            'store_id' => $other->id, 'courier_id' => $this->courier->id, 'delivery_id' => $delivery->id, 'type' => CourierOpType::DELIVERED, 'reason' => CourierIssueReason::TOO_OLD,
        ]));
        $this->assertRefused('23514', fn () => TelegramOrderMessage::create(['store_id' => $other->id, 'order_id' => $order->id, 'user_id' => $this->courier->id, 'chat_id' => 1, 'message_id' => 1, 'kind' => 'courier_card']));
    }

    public function test_nothing_of_a_store_can_be_deleted_from_under_its_courier_rows(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('pg_constraint is PostgreSQL.');
        }
        // 'a' = NO ACTION: the only delete rule a table under row-level security may have (TenantFkActionsTest)
        $rules = DB::table('pg_constraint')->where('contype', 'f')
            ->whereIn(DB::raw('conrelid::regclass::text'), self::TABLES)
            ->pluck('confdeltype', 'conname');
        $this->assertGreaterThanOrEqual(25, $rules->count());
        $this->assertSame([], $rules->reject(fn ($rule) => $rule === 'a')->keys()->all());

        // And nothing was added to the live orders table itself
        $this->assertSame([], array_values(array_filter(Schema::getColumnListing('orders'), fn (string $column) => str_contains($column, 'delivery_id'))));
    }

    /**
     * Review M1 and B2: the row cannot contradict its state. A courier unless released or cancelled; none when
     * released; an offer has its expiry; delivered has completed_at; failed has its reason and time; return_pending
     * only when cancelled; ended_at exactly on the two final states (the two-hour privacy, the history and the 30-day
     * clearing read it).
     */
    public function test_a_delivery_row_cannot_contradict_its_state(): void
    {
        $delivery = $this->delivery($this->deliveryOrder(OrderStatus::READY));
        $set = fn (array $values) => fn () => Delivery::whereKey($delivery->id)->update($values);

        $this->assertRefused('23514', $set(['offer_expires_at' => null]), 'an offer without its expiry');
        $this->assertRefused('23514', $set(['courier_id' => null]), 'an offer without a courier');
        $this->assertRefused('23514', $set(['return_pending' => true]), 'return_pending on a delivery that is not cancelled');
        $this->assertRefused('23514', $set(['ended_at' => now()]), 'ended_at on a delivery that is not final');
        foreach ([DeliveryState::ACCEPTED, DeliveryState::PICKED_UP, DeliveryState::AT_CUSTOMER] as $state) {
            $this->assertRefused('23514', $set(['courier_id' => null] + $this->rowIn($state)), "{$state->value} without a courier");
        }
        $this->assertRefused('23514', $set(['state' => 'released']), 'released and still somebody\'s');
        $this->assertRefused('23514', $set(['fail_reason' => null] + $this->rowIn(DeliveryState::FAILED)), 'failed without a reason');
        $this->assertRefused('23514', $set(['failed_at' => null] + $this->rowIn(DeliveryState::FAILED)), 'failed without its time');
        $this->assertRefused('23514', $set(['completed_at' => null] + $this->rowIn(DeliveryState::DELIVERED)), 'delivered without completed_at');
        $this->assertRefused('23514', $set(['ended_at' => null] + $this->rowIn(DeliveryState::DELIVERED)), 'delivered without ended_at');
        $this->assertRefused('23514', $set(['ended_at' => null] + $this->rowIn(DeliveryState::CANCELED)), 'cancelled without ended_at');

        // The legal rows of 5.2: cancelled with or without a courier, with the food still out or not
        Delivery::whereKey($delivery->id)->update(['return_pending' => true] + $this->rowIn(DeliveryState::CANCELED));
        Delivery::whereKey($delivery->id)->update(['courier_id' => null, 'return_pending' => false] + $this->rowIn(DeliveryState::CANCELED));
        $this->assertNotNull($delivery->refresh()->ended_at);
        $this->assertContains('ended_at', $delivery->getFillable());
        $this->assertSame('datetime', $delivery->getCasts()['ended_at'] ?? null);
    }

    /**
     * Review B1, m18: what a courier's active list holds. Their own deliveries that are not final and not released;
     * a cancelled one whose food is still out (return_pending) for its courier or for whoever holds the food; and a
     * delivery handed over on the way for the courier who still holds the food (cash_held_by) until the new one
     * confirms.
     */
    public function test_the_active_list_of_a_courier_is_theirs_what_they_must_bring_back_and_what_they_hand_over(): void
    {
        $delivery = $this->delivery($this->deliveryOrder(OrderStatus::READY));
        $other = $this->makeStaff(\App\Enums\UserRole::COURIER, $this->branch);
        $mine = fn (\App\Models\User $who) => Delivery::query()->activeFor($who->id)->whereKey($delivery->id)->exists();
        $active = ['offered' => true, 'accepted' => true, 'picked_up' => true, 'at_customer' => true, 'failed' => true, 'delivered' => false, 'canceled' => false, 'released' => false];
        foreach ($active as $state => $expected) {
            Delivery::whereKey($delivery->id)->update($this->rowIn(DeliveryState::from($state)));
            $this->assertSame($expected, $mine($this->courier), $state);
            $this->assertSame($expected, Delivery::query()->active()->whereKey($delivery->id)->exists(), "active(): {$state}");
            $this->assertFalse($mine($other), "{$state}: another courier's");
        }
        Delivery::whereKey($delivery->id)->update(['return_pending' => true] + $this->rowIn(DeliveryState::CANCELED));
        $this->assertTrue($mine($this->courier), 'cancelled with the food out: "bring it back" stays in the list');
        $this->assertTrue(Delivery::query()->active()->whereKey($delivery->id)->exists());
        $this->assertTrue($delivery->refresh()->isActive());
        Delivery::whereKey($delivery->id)->update(['return_pending' => false]);
        $this->assertFalse($mine($this->courier));
        $this->assertFalse($delivery->refresh()->isActive());

        // Handed over on the way: the new courier's, and still the former one's (the holder of the food) to read
        Delivery::whereKey($delivery->id)->update(['courier_id' => $other->id, 'handover_pending' => true, 'cash_held_by' => $this->courier->id, 'cash_held_amount' => 0] + $this->rowIn(DeliveryState::PICKED_UP));
        $this->assertTrue($mine($other));
        $this->assertTrue($mine($this->courier), 'the former courier until the hand-over is confirmed');
        $this->assertSame($this->courier->id, $delivery->refresh()->handoverFromId());
        // m18: every write moves the revision of both, so neither phone's poll answers 304 with an old list: a write that
        // leaves courier_id alone (the new courier cannot come, the order is cancelled) and the confirmation itself
        $revisions = app(ChangeRevision::class);
        $seen = fn () => [$revisions->user($this->courier->id), $revisions->user($other->id)];
        $before = $seen();
        Delivery::whereKey($delivery->id)->update(['sequence' => 7]);
        $between = $seen();
        $this->assertNotSame($before[0], $between[0], 'the former courier');
        $this->assertNotSame($before[1], $between[1], 'the new courier');
        Delivery::whereKey($delivery->id)->update(['handover_pending' => false, 'cash_held_by' => $other->id]);
        $this->assertNotSame($between[0], $seen()[0], 'the former courier: it left their list');
        $this->assertFalse($mine($this->courier));
        $this->assertNull($delivery->refresh()->handoverFromId());
    }

    /**
     * Review M2: a decline is one row per courier and delivery, written as an upsert: the last reason and time and
     * how many times. `no_answer` is the dispatcher's own reason for an offer left to expire; the courier is never
     * offered it as a choice.
     */
    public function test_a_decline_is_one_row_with_the_last_reason_and_no_answer_is_the_systems_reason(): void
    {
        $delivery = $this->delivery($this->deliveryOrder(OrderStatus::READY));
        $first = DeliveryDecline::record($delivery, $this->courier->id, DeclineReason::TOO_FAR);
        $this->assertSame(1, $first->count);
        $again = DeliveryDecline::record($delivery, $this->courier->id, DeclineReason::NO_ANSWER);
        $this->assertSame($first->id, $again->id);
        $this->assertSame(2, $again->count);
        $this->assertSame(DeclineReason::NO_ANSWER, $again->reason);
        $this->assertNotNull($again->declined_at);
        $this->assertSame(1, DeliveryDecline::query()->count());
        $third = DeliveryDecline::record($delivery, $this->courier->id, DeclineReason::OTHER, 'Mashina buzildi');
        $this->assertSame([3, 'Mashina buzildi'], [$third->count, $third->note]);

        $this->assertNotContains(DeclineReason::NO_ANSWER, DeclineReason::choices());
        $this->assertSame(['too_far', 'too_many_orders', 'vehicle_problem', 'personal', 'other'], array_column(DeclineReason::choices(), 'value'));
        $this->assertRefused('23514', fn () => DeliveryDecline::whereKey($first->id)->update(['reason' => 'asleep']));
        $this->assertRefused('23514', fn () => DeliveryDecline::whereKey($first->id)->update(['count' => 0]));
    }

    /**
     * Review m1, m2, m6, m7, m19: the indexes the jobs and lists of K1 and K2 need exist while the tables are empty;
     * `deliveries.source` is gone (the journal says how each move came); the arrival keeps its own distance and
     * whether the courier confirmed from afar; one open issue per delivery and reason.
     */
    public function test_the_indexes_and_columns_the_review_asked_for(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('pg_indexes is PostgreSQL.');
        }
        $definitions = DB::table('pg_indexes')->whereIn('tablename', self::TABLES)->pluck('indexdef')->map(fn ($d) => preg_replace('/\s+/', ' ', (string) $d))->all();
        $has = fn (string $needle) => count(array_filter($definitions, fn (string $d) => str_contains($d, $needle))) > 0;
        $this->assertTrue($has('ON public.delivery_events USING btree (store_id)'), 'm1');
        $this->assertTrue($has('ON public.deliveries USING btree (courier_id, ended_at)'), 'm2: a courier\'s history');
        $this->assertTrue($has('deliveries_coordinates_index ON public.deliveries USING btree (ended_at) WHERE'), 'm2: the 30-day clearing');
        $this->assertTrue($has('deliveries_cash_due_index ON public.deliveries USING btree (id) WHERE'), 'm2: RetryCourierCashBookings (K2: by cash_booking, in place of deliveries_cash_unbooked_index)');
        $this->assertTrue($has('UNIQUE INDEX courier_sync_issues_open_courier_unique ON public.courier_sync_issues USING btree (delivery_id, reason, courier_id) WHERE (resolved_at IS NULL)'), 'm7, K2: of each courier');

        $this->assertFalse(Schema::hasColumn('deliveries', 'source'), 'm6');
        $this->assertFalse(class_exists(\App\Domain\Courier\Enums\DeliverySource::class), 'm6');

        $delivery = $this->delivery($this->deliveryOrder(OrderStatus::READY));
        Delivery::whereKey($delivery->id)->update(['arrived_distance_m' => 420, 'arrived_far' => true]);
        $this->assertTrue($delivery->refresh()->arrived_far);
        $this->assertSame(420, $delivery->arrived_distance_m);

        $issue = fn () => CourierSyncIssue::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'courier_id' => $this->courier->id, 'delivery_id' => $delivery->id,
            'type' => CourierOpType::PICKED_UP, 'reason' => CourierIssueReason::TOO_OLD,
        ]);
        $open = $issue();
        $this->assertRefused('23505', $issue, 'a second open issue of the same delivery, reason and courier');
        CourierSyncIssue::whereKey($open->id)->update(['resolved_at' => now(), 'decision' => CourierIssueDecision::DISMISS->value, 'resolved_by' => $this->manager->id]);
        $issue();
    }

    /** What a row must carry to be in $state (the CHECKs of the migration), from any other state. */
    private function rowIn(DeliveryState $state): array
    {
        $final = $state->isFinal();

        return [
            'state' => $state->value,
            'courier_id' => $state === DeliveryState::RELEASED ? null : $this->courier->id,
            'offer_expires_at' => $state === DeliveryState::OFFERED ? now()->addMinutes(3) : null,
            'fail_reason' => $state === DeliveryState::FAILED ? 'absent' : null,
            'failed_at' => $state === DeliveryState::FAILED ? now() : null,
            'completed_at' => $state === DeliveryState::DELIVERED ? now() : null,
            'ended_at' => $final ? now() : null,
            'return_pending' => false,
        ];
    }

    private function shift(array $over = []): CourierShift
    {
        return CourierShift::create($over + ['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'courier_id' => $this->courier->id, 'started_at' => now()])->refresh();
    }

    private function delivery(Order $order): Delivery
    {
        return Delivery::create([
            'store_id' => $order->store_id, 'branch_id' => $order->branch_id, 'order_id' => $order->id, 'courier_id' => $this->courier->id,
            'state' => DeliveryState::OFFERED, 'offer_expires_at' => now()->addMinutes(3),
        ])->refresh();
    }

    private function plain(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }

    /**
     * $write is refused by the database with $sqlState; the failed statement is rolled back to a savepoint so the
     * test's transaction goes on.
     */
    private function assertRefused(string $sqlState, \Closure $write, string $what = ''): void
    {
        try {
            DB::transaction(fn () => $write());
        } catch (QueryException $e) {
            $this->assertSame($sqlState, (string) $e->getCode(), $what . ': ' . $e->getMessage());

            return;
        }
        $this->fail("The database accepted what it must refuse ({$sqlState}): {$what}");
    }
}
