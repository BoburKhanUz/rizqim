<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Enums\BranchPauseEndReason;
use App\Domain\Partner\Enums\BranchPauseReason;
use App\Domain\Partner\Enums\OrderAlertAckReason;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Domain\Partner\Enums\OrderAlertChannel;
use App\Domain\Partner\Enums\OrderAlertClock;
use App\Domain\Partner\Enums\OrderAlertDeliveryStatus;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertMode;
use App\Domain\Partner\Enums\OrderAlertPriority;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\BranchPause;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Domain\Partner\Models\PartnerAlertSettings;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Device;
use App\Services\Push\PushStatus;
use App\Services\Store\BranchService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 8, H0-S0 and H2-S0 (docs/PHASE8_PLAN.md 4.3, 6.1): the tables of the order alarm, and of H2 (more of those:
 * ManagementContractTest): their columns, what the database itself
 * refuses (no half-answered, half-closed or half-received row; nothing of another store), who reads them, and how long
 * they are kept.
 */
class ContractSchemaTest extends TestCase
{
    use PartnerFixtures;
    use RefreshDatabase;

    private const COLUMNS = [
        'order_alerts' => [
            'id', 'store_id', 'branch_id', 'order_id', 'kind', 'state', 'started_at', 'phone_ring_at', 'ring_until', 'next_ring_at', 'tier', 'rings_sent',
            'acked_at', 'acked_by', 'ack_via', 'ack_reason', 'closed_at', 'version', 'created_at', 'updated_at',
        ],
        'order_alert_deliveries' => [
            'id', 'store_id', 'alert_id', 'user_id', 'device_id', 'channel', 'tier', 'seq', 'extra_phone_no', 'sent_at', 'provider_status', 'received_at',
            'received_clock', 'shown', 'priority_delivered', 'dnd', 'muted_at', 'created_at',
        ],
        'order_alert_subscriptions' => ['id', 'store_id', 'user_id', 'branch_id', 'mode', 'away_until', 'created_at', 'updated_at'],
        // H2
        'branch_pauses' => ['id', 'store_id', 'branch_id', 'started_at', 'until', 'reason', 'created_by', 'ended_at', 'ended_by', 'end_reason', 'previous_status', 'created_at', 'updated_at'],
        'partner_alert_settings' => ['id', 'store_id', 'branch_id', 'sms_enabled', 'sms_extra_phones', 'created_at', 'updated_at'],
    ];

    /** What the nightly prune looks for (null: not pruned, a setting) */
    private const PRUNED_BY = ['order_alert_subscriptions' => null, 'partner_alert_settings' => null, 'branch_pauses' => 'ended_at'];

    private const MODELS = [
        'order_alerts' => OrderAlert::class,
        'order_alert_deliveries' => OrderAlertDelivery::class,
        'order_alert_subscriptions' => OrderAlertSubscription::class,
        'branch_pauses' => BranchPause::class,
        'partner_alert_settings' => PartnerAlertSettings::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // One moment for the whole test: a row's times are compared with each other
        $this->freezeSecond();
        $this->setUpLifecycleStore();
    }

    public function test_the_tables_have_the_columns_of_the_plan_and_their_models_fill_them(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "{$table} is missing");
            $this->assertSame($columns, Schema::getColumnListing($table), $table);
            $this->assertSame(array_values(array_diff($columns, ['id'])), (new (self::MODELS[$table]))->getFillable(), $table);
            // Never a phone number, a name or an address; but for the one column that is there for numbers
            $this->assertSame($table === 'partner_alert_settings' ? [4 => 'sms_extra_phones'] : [], preg_grep('/phone$|phones$|name|address|text|payload/', $columns), $table);
        }
        foreach (['alert_ready_at', 'alert_blocked_at'] as $column) {
            $found = collect(Schema::getColumns('devices'))->firstWhere('name', $column);
            $this->assertNotNull($found, "devices.{$column}");
            $this->assertTrue((bool) $found['nullable']);
            $this->assertSame('datetime', (new Device())->getCasts()[$column] ?? null);
            $this->assertContains($column, (new Device())->getFillable());
            // What the apps and owners see of a device does not change
            $this->assertArrayNotHasKey($column, $this->phone($this->owner)->toPublicArray());
            $this->assertContains($column, (new Device())->getHidden());
        }
        // Nothing is added to the live tables
        foreach (['orders', 'users', 'branches'] as $table) {
            $this->assertSame([], preg_grep('/order_alert|alert_ready|alert_blocked/', Schema::getColumnListing($table)), $table);
        }
    }

    public function test_the_closed_lists_of_the_code_are_the_checks_of_the_database(): void
    {
        $lists = [
            ['order_alerts', 'kind', OrderAlertKind::cases()], ['order_alerts', 'state', OrderAlertState::cases()],
            ['order_alerts', 'ack_via', OrderAlertAckVia::cases()], ['order_alerts', 'ack_reason', OrderAlertAckReason::cases()],
            ['order_alert_deliveries', 'channel', OrderAlertChannel::cases()], ['order_alert_deliveries', 'provider_status', OrderAlertDeliveryStatus::cases()],
            ['order_alert_deliveries', 'received_clock', OrderAlertClock::cases()], ['order_alert_deliveries', 'priority_delivered', OrderAlertPriority::cases()],
            ['order_alert_subscriptions', 'mode', OrderAlertMode::cases()],
            ['branch_pauses', 'reason', BranchPauseReason::cases()], ['branch_pauses', 'end_reason', BranchPauseEndReason::cases()],
        ];
        foreach ($lists as [$table, $column, $cases]) {
            $length = collect(Schema::getColumns($table))->firstWhere('name', $column)['type'];
            preg_match('/\((\d+)\)/', $length, $m);
            foreach ($cases as $case) {
                $this->assertLessThanOrEqual((int) $m[1], strlen($case->value), "{$table}.{$column}: {$case->value}");
            }
            $this->assertInstanceOf($cases[0]::class, (new (self::MODELS[$table]))->forceFill([$column => $cases[0]])->{$column}, "{$table}.{$column} is cast");
            if (DB::getDriverName() !== 'pgsql') {
                continue;
            }
            $checks = DB::table('pg_constraint')->whereRaw('conrelid = ?::regclass', [$table])->where('contype', 'c')
                ->selectRaw('pg_get_constraintdef(oid) as def')->pluck('def')
                ->filter(fn (string $def) => preg_match("/\\(\\(?{$column}\\)?::text = ANY/", $def) === 1)->values();
            $this->assertCount(1, $checks, "{$table}.{$column}: one CHECK lists its values");
            preg_match_all("/'([a-z_]+)'/", $checks[0], $m);
            $this->assertEqualsCanonicalizing(array_column($cases, 'value'), $m[1], "{$table}.{$column}");
        }
    }

    public function test_every_table_is_a_store_table_under_row_level_security_with_indexed_no_action_keys(): void
    {
        foreach (array_keys(self::COLUMNS) as $table) {
            $this->assertContains($table, TenantRls::TABLES, "{$table} is not in TenantRls::TABLES");
            $this->assertFalse((bool) collect(Schema::getColumns($table))->firstWhere('name', 'store_id')['nullable'], "{$table}.store_id must be NOT NULL");
        }
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach (array_keys(self::COLUMNS) as $table) {
            $this->assertTrue((bool) DB::scalar('SELECT relrowsecurity FROM pg_class WHERE oid = ?::regclass', [$table]), "{$table}: row-level security is off");
            $this->assertSame(1, (int) DB::scalar("SELECT count(*) FROM pg_policy WHERE polrelid = ?::regclass AND polname = 'tenant'", [$table]), "{$table}: no policy `tenant`");
            foreach (Schema::getForeignKeys($table) as $key) {
                $this->assertSame('no action', $key['on_delete'], "{$table}: {$key['name']}");
                $leads = collect(Schema::getIndexes($table))->contains(fn (array $index) => $index['columns'][0] === $key['columns'][0]);
                $this->assertTrue($leads, "{$table}.{$key['columns'][0]}: no index leads with it");
            }
            $pruned = array_key_exists($table, self::PRUNED_BY) ? self::PRUNED_BY[$table] : 'created_at';
            $this->assertTrue($pruned === null || $this->hasIndex($table, $pruned), "{$table}: the prune needs {$pruned} indexed");
        }
        $this->assertTrue($this->hasIndex('order_alerts', 'next_ring_at'), 'alerts:sweep, every minute');
        // The id is the alert_id of the pushes: a sequence, never given out twice
        $first = $this->alert();
        OrderAlert::whereKey($first->id)->delete();
        $this->assertGreaterThan($first->id, $this->alert()->id);
    }

    public function test_an_order_has_one_alert_and_it_rings_or_is_closed(): void
    {
        $alert = $this->alert();
        $this->assertSame([OrderAlertState::RINGING, OrderAlertKind::ACCEPT, 0, 0, 1], [$alert->state, $alert->kind, $alert->tier, $alert->rings_sent, $alert->version]);
        $this->assertSame([$alert->id], OrderAlert::query()->ringing()->pluck('id')->all());
        $this->assertRefused('23505', fn () => $this->alert([], $alert->order), 'a second alert of the same order');

        $set = fn (array $values) => fn () => OrderAlert::whereKey($alert->id)->update($values);
        $this->assertRefused('23514', $set(['next_ring_at' => null]), 'rings without a next ring');
        $this->assertRefused('23514', $set(['closed_at' => now()]), 'rings and is closed');
        foreach (['void', 'expired', 'acked'] as $state) {
            $this->assertRefused('23514', $set(['state' => $state]), "{$state} with a next ring");
            $this->assertRefused('23514', $set(['state' => $state, 'next_ring_at' => null]), "{$state} without the time it closed");
        }
        $this->assertRefused('23514', $set(['ring_until' => $alert->started_at]), 'ends when it starts');
        $this->assertRefused('23514', $set(['phone_ring_at' => $alert->started_at->copy()->subSecond()]), 'the phones ring before it starts');
        $this->assertRefused('23514', $set(['tier' => 5]));
        $this->assertRefused('23514', $set(['rings_sent' => -1]));

        // An order without a branch has an alert too
        $this->assertNull($this->alert([], $this->makeOrder(OrderStatus::NEW, ['branch_id' => null]))->branch_id);

        foreach (['void', 'expired'] as $state) {
            $closed = $this->alert(['state' => $state, 'next_ring_at' => null, 'closed_at' => now()]);
            $this->assertNull($closed->acked_at);
            $this->assertFalse($closed->state->isOpen());
        }
    }

    public function test_an_answer_is_whole_or_absent_and_fits_the_kind(): void
    {
        $ack = $this->acked();
        $accepted = $this->alert($ack);
        $this->assertSame($this->manager->id, $accepted->ackedBy->id);
        // The system answers without a person
        $this->alert(['acked_by' => null, 'ack_via' => 'system'] + $ack);

        foreach (['acked_at', 'ack_via', 'ack_reason'] as $missing) {
            $this->assertRefused('23514', fn () => $this->alert([$missing => null] + $ack), "acked without {$missing}");
        }
        $this->assertRefused('23514', fn () => $this->alert(['acked_at' => null, 'ack_via' => null, 'ack_reason' => null] + $ack), 'acked by a person at no time');
        $this->assertRefused('23514', fn () => $this->alert(['acked_at' => null, 'acked_by' => null, 'ack_via' => null, 'ack_reason' => null] + $ack), 'acked by nothing');
        $this->assertRefused('23514', fn () => $this->alert(['acked_at' => now()->subHour()] + $ack), 'answered before it started');
        $this->assertRefused('23514', fn () => $this->alert(['state' => 'void'] + $ack), 'void and answered');
        $this->assertRefused('23514', fn () => $this->alert(['acked_at' => now(), 'ack_via' => 'pos', 'ack_reason' => 'accepted']), 'answered and still rings');

        // A late answer: the state stays expired
        $late = $this->alert(['state' => 'expired'] + $ack);
        $this->assertSame([OrderAlertState::EXPIRED, OrderAlertAckReason::ACCEPTED], [$late->state, $late->ack_reason]);

        foreach (OrderAlertKind::cases() as $kind) {
            foreach (OrderAlertAckReason::cases() as $reason) {
                $write = fn () => $this->alert(['kind' => $kind, 'ack_reason' => $reason] + $ack);
                $reason->fits($kind) ? $write() : $this->assertRefused('23514', $write, "{$kind->value} answered with {$reason->value}");
            }
        }
        $this->assertFalse(OrderAlertAckReason::SEEN->fits(OrderAlertKind::ACCEPT));
        $this->assertTrue(OrderAlertAckReason::REJECTED->fits(OrderAlertKind::SEEN));
    }

    public function test_a_ring_is_one_row_per_phone_and_number_and_its_receipt_is_whole_or_absent(): void
    {
        $alert = $this->alert();
        $phone = $this->phone($this->manager);
        $sent = Carbon::parse('2027-01-15T08:00:15.250Z');
        $ring = $this->ring($alert, $phone, ['sent_at' => $sent]);
        $this->assertSame('250', $ring->sent_at->format('v'), 'milliseconds are kept: the delay of a ring is measured');
        $this->assertRefused('23505', fn () => $this->ring($alert, $phone), 'the same ring of the same phone twice');
        $this->ring($alert, $phone, ['seq' => 2]);
        $this->ring($alert, $this->phone($this->owner), ['seq' => 1]);

        $receipt = ['received_at' => $sent->copy()->addMilliseconds(900), 'received_clock' => 'corrected', 'shown' => true, 'priority_delivered' => 'high', 'dnd' => false];
        foreach (array_keys($receipt) as $missing) {
            $this->assertRefused('23514', fn () => $ring->fill([$missing => null] + $receipt)->save(), "a receipt without {$missing}");
            $ring->refresh();
        }
        $ring->fill($receipt)->save();
        $this->assertSame([900, OrderAlertClock::CORRECTED, OrderAlertPriority::HIGH], [
            (int) $ring->refresh()->sent_at->diffInMilliseconds($ring->received_at), $ring->received_clock, $ring->priority_delivered,
        ]);

        $this->assertRefused('23514', fn () => $this->ring($alert, $phone, ['seq' => 3, 'sent_at' => null]), 'a ring that was never sent');
        $this->assertRefused('23514', fn () => $this->ring($alert, $phone, ['seq' => null]), 'a push without a number');
        $this->assertRefused('23514', fn () => $this->ring($alert, $phone, ['seq' => 3, 'device_id' => null]), 'a push to no phone');
        $this->assertRefused('23514', fn () => $this->ring($alert, $phone, ['seq' => 3, 'user_id' => null]), "a push to nobody's phone");
        $this->assertRefused('23514', fn () => $this->ring($alert, $phone, ['seq' => 3, 'muted_at' => now()]), 'a ring is no mute mark');
        $this->assertSame(3, OrderAlertDelivery::query()->rings()->count());

        // A ring the server dropped before sending it: written, never sent, never received
        $dropped = fn (array $over = []) => $this->ring($alert, $phone, $over + ['seq' => 4, 'sent_at' => null, 'provider_status' => 'dropped']);
        $this->assertSame(OrderAlertDeliveryStatus::DROPPED, $dropped()->provider_status);
        $this->assertRefused('23514', fn () => $dropped(['seq' => 5, 'sent_at' => now()]), 'dropped and sent');
        $this->assertRefused('23514', fn () => $dropped(['seq' => 5] + $receipt), 'dropped and received');
        $this->assertSame(3, OrderAlertDelivery::query()->rings()->sent()->count());
        // Every answer of the push service has its value here
        foreach (PushStatus::cases() as $status) {
            $this->assertSame($status->value, OrderAlertDeliveryStatus::of($status)->value);
        }
    }

    public function test_a_phone_may_mute_an_alert_before_its_first_ring(): void
    {
        $alert = $this->alert();
        $phone = $this->phone($this->manager);
        $mute = fn (array $over = []) => $this->ring($alert, $phone, $over + ['seq' => OrderAlertDelivery::MUTE_SEQ, 'sent_at' => null, 'muted_at' => now()]);
        $this->assertNotNull($mute()->muted_at);
        $this->assertRefused('23505', $mute, 'muted once');
        $this->assertSame(0, OrderAlertDelivery::query()->rings()->count(), 'the mark is no ring');
        OrderAlertDelivery::query()->delete();
        $this->assertRefused('23514', fn () => $mute(['muted_at' => null]), 'a mark without its time');
        $this->assertRefused('23514', fn () => $mute(['sent_at' => now()]), 'a mark that was sent');
        $this->assertRefused('23514', fn () => $mute(['received_at' => now(), 'received_clock' => 'phone', 'shown' => true, 'priority_delivered' => 'high', 'dnd' => false]), 'a mark that was received');
    }

    public function test_a_reminder_and_an_sms_go_once_per_step_and_never_name_a_number(): void
    {
        $alert = $this->alert();
        $row = fn (array $over) => OrderAlertDelivery::create($over + ['store_id' => $alert->store_id, 'alert_id' => $alert->id, 'channel' => 'sms', 'tier' => 3, 'sent_at' => now()]);
        $row(['user_id' => $this->owner->id]);
        $row(['user_id' => $this->manager->id]);
        $row(['extra_phone_no' => 1]);
        $row(['extra_phone_no' => 2]);
        $this->assertRefused('23505', fn () => $row(['user_id' => $this->owner->id]), 'the same SMS twice');
        $this->assertRefused('23505', fn () => $row(['extra_phone_no' => 1]), 'the same extra phone twice');
        $this->assertRefused('23514', fn () => $row([]), 'an SMS to nobody');
        $this->assertRefused('23514', fn () => $row(['user_id' => $this->owner->id, 'extra_phone_no' => 1]), 'an SMS to two');
        $this->assertRefused('23514', fn () => $row(['user_id' => $this->courier->id, 'seq' => 1]), 'an SMS has no ring number');

        // Both caps count the SMS of a window: an index of their own, over the SMS alone
        if (DB::getDriverName() === 'pgsql') {
            $index = (string) DB::table('pg_indexes')->where('indexname', 'order_alert_deliveries_sms_index')->value('indexdef');
            $this->assertMatchesRegularExpression("/\(created_at, store_id\) WHERE \(\(channel\)::text = 'sms'::text\)/", $index);
        }

        // The store's group: no user, once per step
        $row(['channel' => 'telegram', 'tier' => 2]);
        $this->assertRefused('23505', fn () => $row(['channel' => 'telegram', 'tier' => 2]), 'the same reminder twice');
        $row(['channel' => 'telegram', 'tier' => 2, 'user_id' => $this->owner->id]);
        $this->assertRefused('23514', fn () => $row(['channel' => 'telegram', 'extra_phone_no' => 1]));
    }

    public function test_a_person_has_one_row_per_branch_and_one_for_all_with_the_away_time(): void
    {
        $row = fn (array $over = []) => OrderAlertSubscription::create($over + ['store_id' => $this->store->id, 'user_id' => $this->owner->id, 'mode' => 'ring']);
        $all = $row(['away_until' => now()->addHours(2), 'mode' => null])->refresh();
        $this->assertNull($all->mode);
        $this->assertRefused('23505', fn () => $row(), 'a second row for every branch');
        $row(['branch_id' => $this->branch->id]);
        $this->assertRefused('23505', fn () => $row(['branch_id' => $this->branch->id]), 'a branch twice');
        $row(['branch_id' => $this->otherBranch->id, 'mode' => 'off']);
        $this->assertRefused('23514', fn () => $row(['branch_id' => $this->makeBranch($this->store, 'Third')->id, 'away_until' => now()->addHour()]), 'away is not of one branch');

        // A person who moved to another store has their own row there: the old one, which row-level security hides from
        // the new store, is not in the way
        $other = $this->makeStore('Other Burger');
        $this->owner->forceFill(['store_id' => $other->id])->save();
        $this->assertSame($other->id, $row(['store_id' => $other->id])->store_id);
        $this->assertRefused('23514', fn () => $row(['branch_id' => $this->makeBranch($this->store, 'Fourth')->id]), 'the old store has no such person any more');
    }

    public function test_a_row_cannot_point_at_another_stores_order_branch_alert_or_person(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The store-match triggers are PostgreSQL.');
        }
        $other = $this->makeStore('Other Burger');
        $foreign = $this->makeBranch($other, 'Other Branch');
        $order = $this->makeOrder(OrderStatus::NEW);
        $alert = $this->alert([], $order);

        $this->assertRefused('23514', fn () => $this->alert(['store_id' => $other->id, 'branch_id' => null], $this->makeOrder(OrderStatus::NEW)), "another store's order");
        $this->assertRefused('23514', fn () => OrderAlert::whereKey($alert->id)->update(['branch_id' => $foreign->id]), "another store's branch");
        $this->assertRefused('23514', fn () => $this->ring($alert, $this->phone($this->manager), ['store_id' => $other->id]), "another store's alert");
        $this->assertRefused('23514', fn () => OrderAlertSubscription::create(['store_id' => $other->id, 'user_id' => $this->owner->id, 'mode' => 'ring']), "another store's person");
        $this->assertRefused('23514', fn () => OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->owner->id, 'branch_id' => $foreign->id, 'mode' => 'ring']), "another store's branch");

        // 5.3, allowed on purpose: the phone of the same person's account in another store rings too
        $linked = $this->phone($this->makeStaff(UserRole::OWNER, null, $other));
        $this->assertSame($this->store->id, $this->ring($alert, $linked)->store_id);
    }

    public function test_a_store_sees_its_own_alerts_and_the_centre_sees_all(): void
    {
        $mine = $this->alert();
        $other = $this->makeStore('Other Burger');
        $branch = $this->makeBranch($other, 'Other Branch');
        $theirs = $this->alert([], $this->makeOrder(OrderStatus::NEW, ['store_id' => $other->id, 'branch_id' => $branch->id]));
        $this->ring($theirs, $this->phone($this->makeStaff(UserRole::MANAGER, $branch, $other)));

        // A tenant request of the store (the scope of BelongsToStore; under split roles also the policy)
        app(TenantContext::class)->runAs((int) $this->store->id, function () use ($mine) {
            $this->assertSame([$mine->id], OrderAlert::query()->pluck('id')->all());
            $this->assertSame(0, OrderAlertDelivery::query()->count());
        });
        // Nobody bound (the centre's pages, alerts:sweep): every store's
        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], OrderAlert::query()->pluck('id')->all());

        // The database's own word for it, when this install has the tenant role (CI job tests-app-role)
        $role = \Tests\Feature\Tenancy\TenantRlsPolicyTest::tenantRole();
        if ($role !== null) {
            $this->assertSame(2, (int) DB::scalar('SELECT count(*) FROM order_alerts'), 'the login role (the centre) reads every store');
            DB::beginTransaction();
            DB::unprepared("SET LOCAL ROLE \"{$role}\"; SELECT set_config('app.store_id', '{$this->store->id}', true)");
            $this->assertSame([$mine->id], array_map(fn ($row) => $row->id, DB::select('SELECT id FROM order_alerts')));
            $this->assertSame(0, (int) DB::scalar('SELECT count(*) FROM order_alert_deliveries'));
            DB::rollBack();
        }
    }

    public function test_a_subscription_does_not_keep_a_branch_from_being_deleted(): void
    {
        $doomed = $this->makeBranch($this->store, 'Doomed');
        OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->owner->id, 'branch_id' => $doomed->id, 'mode' => 'off']);
        $all = OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->owner->id, 'mode' => 'escalation']);

        $this->assertNull(app(BranchService::class)->deletionRefusal($doomed));
        $this->assertNull(app(BranchService::class)->delete($doomed));
        $this->assertSame([$all->id], OrderAlertSubscription::query()->pluck('id')->all());
    }

    public function test_the_nightly_prune_keeps_deliveries_30_days_and_alerts_180(): void
    {
        $phone = $this->phone($this->manager);
        $made = function (int $days, string $state = 'void') use ($phone) {
            $at = now()->subDays($days);
            $alert = $this->alert(['state' => $state, 'started_at' => $at, 'phone_ring_at' => $at, 'ring_until' => $at->copy()->addMinutes(10), 'next_ring_at' => null, 'closed_at' => $at, 'created_at' => $at]);
            $this->ring($alert, $phone, ['created_at' => $at]);

            return $alert->id;
        };
        [$fresh, $month, $old] = [$made(29), $made(31), $made(181)];

        $this->artisan('alerts:prune')->expectsOutputToContain('1 alerts, 2 deliveries')->assertSuccessful();

        $this->assertSame([$fresh], OrderAlertDelivery::query()->pluck('alert_id')->all());
        $this->assertEqualsCanonicalizing([$fresh, $month], OrderAlert::query()->pluck('id')->all());
        $this->assertNull(OrderAlert::find($old));
        $this->artisan('alerts:prune')->expectsOutputToContain('0 alerts, 0 deliveries')->assertSuccessful();
    }

    private function hasIndex(string $table, string $leading): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn (array $index) => $index['columns'][0] === $leading);
    }
}
