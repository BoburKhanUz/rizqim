<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\Acquisition;
use App\Domain\Analytics\AnalyticsErasure;
use App\Domain\Analytics\Campaigns\CampaignStatsRollup;
use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use App\Support\Partitions\PartitionManager;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * A privacy request (docs/OPERATIONS.md "Maxfiylik so'rovlari: statistikani o'chirish"): AnalyticsErasure::forget()
 * deletes every analytics_events row of one user, in every month and DEFAULT, with one DELETE of the parent table by
 * user_id (each partition read by its user_id index), and writes nothing else. The admin card action and the operator
 * command `analytics:forget-user` both use it. Events are never anonymous: every stored row carries the token's user.
 */
class AnalyticsForgetUserTest extends TestCase
{
    use AccessFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->customer->refresh();
        config(['analytics.enabled' => true]);
    }

    private function insertFor(int $userId, string $receivedAt): void
    {
        DB::table('analytics_events')->insert([
            'received_at' => $receivedAt, 'occurred_at' => $receivedAt, 'session_id' => (string) Str::uuid(), 'event_uid' => (string) Str::uuid(),
            'user_id' => $userId, 'event' => 1, 'source' => 1, 'platform' => 0,
        ]);
    }

    /** Rows of the user in this month, the month two back (the oldest attached) and a far month (DEFAULT) */
    private function seedAcrossPartitions(int $userId): void
    {
        $month = PartitionManager::monthStart(now());
        $this->insertFor($userId, now()->format('Y-m-d H:i:s'));
        $this->insertFor($userId, $month->subMonths(2)->addDays(3)->format('Y-m-d H:i:s'));
        $this->insertFor($userId, $month->addMonths(8)->addDays(1)->format('Y-m-d H:i:s'));
    }

    private function rowsOf(int $userId): int
    {
        return DB::table('analytics_events')->where('user_id', $userId)->count();
    }

    public function test_forget_deletes_every_month_of_one_user_by_the_user_index_and_writes_nothing_else(): void
    {
        $this->seedAcrossPartitions($this->customer->id);
        $other = $this->makeCustomer();
        $this->seedAcrossPartitions($other->id);
        $this->assertSame('analytics_events_default', DB::selectOne('SELECT tableoid::regclass::text AS p FROM analytics_events WHERE user_id = ? ORDER BY received_at DESC LIMIT 1', [$this->customer->id])->p);
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query;
        });

        $this->assertSame(3, app(AnalyticsErasure::class)->forget($this->customer->id));

        $writes = array_values(array_filter($queries, fn (QueryExecuted $q) => preg_match('/^\s*(insert|update|delete)\b/i', $q->sql) === 1));
        // The events, then (T3 step 4) the first-touch row and the links parked for the person's Telegram id, then
        // (T4 step 13) the rollup's copy of the first touch
        $this->assertCount(4, $writes);
        $this->assertMatchesRegularExpression('/^delete from "analytics_events" where "user_id" = \?$/i', $writes[0]->sql);
        $this->assertMatchesRegularExpression('/^delete from "user_attributions" where "user_id" = \?$/i', $writes[1]->sql);
        $this->assertMatchesRegularExpression('/^delete from "pending_attributions" where "telegram_id" in \(select "telegram_id" from "users"/i', $writes[2]->sql);
        $this->assertMatchesRegularExpression('/^update "platform_customer_stats" set "campaign_id" = \?, "attributed_store_id" = \?, "acquisition" = \? where "user_id" = \? and \(/i', $writes[3]->sql);
        // Besides the writes: the rollups' advisory locks (review A S1; T4 step 17 review I-2), between the events and
        // the rest — the customers' lock first, then the campaigns' (that order everywhere)
        $others = array_values(array_filter($queries, fn (QueryExecuted $q) => !in_array($q, $writes, true)));
        $this->assertCount(2, $others);
        $this->assertSame(['SELECT pg_advisory_xact_lock(hashtext(?))', [PlatformCustomerRollup::LOCK_KEY]], [$others[0]->sql, $others[0]->bindings]);
        $this->assertSame(['SELECT pg_advisory_xact_lock(hashtext(?))', [CampaignStatsRollup::LOCK_KEY]], [$others[1]->sql, $others[1]->bindings]);
        $this->assertSame([$writes[0], $others[0], $others[1], $writes[1]], array_slice($queries, 0, 4));
        $this->assertSame(0, $this->rowsOf($this->customer->id), 'every month, DEFAULT included');
        $this->assertSame(3, $this->rowsOf($other->id), 'nobody else\'s rows');
        $this->assertSame(0, app(AnalyticsErasure::class)->forget($this->customer->id), 'again: nothing left');

        // Not pruned by month (a user's rows are in every month): each partition, DEFAULT included, by its user_id index
        DB::statement('SET LOCAL enable_seqscan = off');
        $plan = collect(DB::select('EXPLAIN DELETE FROM analytics_events WHERE user_id = ?', [$this->customer->id]))->pluck('QUERY PLAN')->implode("\n");
        $this->assertDoesNotMatchRegularExpression('/Seq Scan/', $plan);
        $probes = preg_match_all('/(?:Bitmap Index Scan on|Index (?:Only )?Scan using) analytics_events_\w+?_user_id_(?:index|idx)/', $plan);
        $this->assertSame(count(app(PartitionManager::class)->partitions('analytics_events')), $probes, $plan);
        // No row-level security on it (not a tenant table: TenantRlsInventoryTest MIXED): no tenant role is needed
        $this->assertFalse((bool) DB::selectOne("SELECT relrowsecurity AS r FROM pg_class WHERE oid = 'analytics_events'::regclass")->r);
    }

    /**
     * T4 step 13 (design 2 and 8, "Erasure"; B0 review outcomes): the nightly rollup's copy of the first touch is reset
     * with the first touch itself — campaign_id and attributed_store_id NULL, acquisition organic — and counted; the
     * row's order totals stay, and the next run, finding no first-touch row, writes the person as organic.
     */
    public function test_forget_resets_the_rollups_copy_of_the_attribution_and_keeps_the_order_totals(): void
    {
        $erasure = app(AnalyticsErasure::class);
        $other = $this->makeCustomer();
        $now = now()->format('Y-m-d H:i:s');
        $row = fn (int $userId, array $copy) => $copy + [
            'user_id' => $userId, 'signed_up_at' => $now, 'first_order_at' => $now, 'last_order_at' => $now, 'first_store_id' => $this->store->id,
            'first_channel' => 'telegram', 'delivered_orders' => 3, 'gmv' => '300000.00', 'gmv_30d' => '200000.00', 'commission' => '30000.00',
            'commission_30d' => '20000.00', 'stores_count' => 1, 'referred' => true, 'computed_at' => $now,
        ];
        $campaignId = (int) DB::table('campaigns')->insertGetId(['uuid' => (string) Str::uuid(), 'code' => 'bahor', 'name' => 'Bahor', 'channel' => 'telegram_ads', 'starts_at' => $now, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $copy = ['campaign_id' => $campaignId, 'acquisition' => Acquisition::CAMPAIGN->value, 'attributed_store_id' => $this->store->id];
        DB::table('platform_customer_stats')->insert([$row($this->customer->id, $copy), $row($other->id, $copy)]);
        DB::table('user_attributions')->insert(['user_id' => $this->customer->id, 'campaign_id' => $campaignId, 'store_id' => $this->store->id, 'start_kind' => 1, 'source' => 1, 'first_seen_at' => $now, 'created_at' => $now]);

        $this->assertSame(2, $erasure->count($this->customer->id), 'the first-touch row and its copy');
        $this->assertSame(2, $erasure->forget($this->customer->id));

        $mine = (array) DB::table('platform_customer_stats')->where('user_id', $this->customer->id)->first();
        $this->assertSame([null, Acquisition::ORGANIC->value, null], [$mine['campaign_id'], $mine['acquisition'], $mine['attributed_store_id']]);
        $this->assertSame([3, '300000.00', '200000.00', '30000.00', '20000.00', true], [$mine['delivered_orders'], $mine['gmv'], $mine['gmv_30d'], $mine['commission'], $mine['commission_30d'], $mine['referred']], 'the order totals and the account\'s own field stay');
        $theirs = (array) DB::table('platform_customer_stats')->where('user_id', $other->id)->first();
        $this->assertSame([$campaignId, Acquisition::CAMPAIGN->value, $this->store->id], [$theirs['campaign_id'], $theirs['acquisition'], $theirs['attributed_store_id']], 'nobody else\'s row');

        $this->assertSame(0, $erasure->count($this->customer->id));
        $this->assertSame(0, $erasure->forget($this->customer->id), 'a second run changes nothing');

        // The next run of the rollup does not bring the campaign back: there is no first-touch row to copy
        Order::create(['store_id' => $this->store->id, 'user_id' => $this->customer->id, 'status' => OrderStatus::DELIVERED, 'order_type' => 'pickup', 'payment_method' => 'cash', 'total_price' => 50000, 'commission_amount' => 0]);
        app(PlatformCustomerRollup::class)->refreshUsers([$this->customer->id]);
        $rebuilt = (array) DB::table('platform_customer_stats')->where('user_id', $this->customer->id)->first();
        $this->assertSame([null, Acquisition::ORGANIC->value, null, 1], [$rebuilt['campaign_id'], $rebuilt['acquisition'], $rebuilt['attributed_store_id'], $rebuilt['delivered_orders']]);
        foreach (app(PlatformCustomerRollup::class)->cohortMonths(false) as $month) {
            app(PlatformCustomerRollup::class)->refreshCohortMonth($month);
        }
        $this->assertSame(['all', 'organic'], DB::table('platform_cohort_stats')->orderBy('segment')->pluck('segment')->all(), 'no campaign segment counts the person');

        // A store-link or referral copy alone (no campaign) is reset and counted too
        DB::table('platform_customer_stats')->where('user_id', $this->customer->id)->update(['acquisition' => Acquisition::STORE_LINK->value, 'attributed_store_id' => $this->store->id]);
        $this->assertSame(1, $erasure->count($this->customer->id));
        $this->assertSame(1, $erasure->forgetAttribution($this->customer->id));
        $this->assertSame(0, DB::table('platform_customer_stats')->where('acquisition', '<>', 0)->where('user_id', $this->customer->id)->count());
    }

    /**
     * Review A S1 (reproduced with two connections): a platform batch that read the first-touch row before the erasure
     * deleted it wrote the campaign back into platform_customer_stats after the erasure's reset — the person stayed
     * under the campaign until the next run. The delete and the reset are now ONE transaction that first takes the
     * batches' own advisory lock: the erasure waits for a running batch (and then resets what it wrote), a batch
     * waits for the erasure (and then finds no first-touch row).
     */
    public function test_the_attribution_is_forgotten_in_one_transaction_under_the_rollups_lock(): void
    {
        $now = now()->format('Y-m-d H:i:s');
        DB::table('user_attributions')->insert(['user_id' => $this->customer->id, 'store_id' => $this->store->id, 'start_kind' => 3, 'source' => 1, 'first_seen_at' => $now, 'created_at' => $now]);
        DB::table('platform_customer_stats')->insert([
            'user_id' => $this->customer->id, 'signed_up_at' => $now, 'first_order_at' => $now, 'last_order_at' => $now, 'first_store_id' => $this->store->id,
            'first_channel' => 'telegram', 'acquisition' => Acquisition::STORE_LINK->value, 'attributed_store_id' => $this->store->id, 'computed_at' => $now,
        ]);
        $outside = DB::transactionLevel();
        $seen = [];
        DB::listen(function (QueryExecuted $query) use (&$seen) {
            $seen[] = [preg_replace('/^(\w+)\b(?: from| into)? ?"?(\w+)?.*$/s', '$1 $2', strtolower($query->sql)), DB::transactionLevel(), $query->bindings[0] ?? null];
        });

        $this->assertSame(2, app(AnalyticsErasure::class)->forgetAttribution($this->customer->id));

        $this->assertSame([
            ['select pg_advisory_xact_lock', $outside + 1, PlatformCustomerRollup::LOCK_KEY],
            ['select pg_advisory_xact_lock', $outside + 1, CampaignStatsRollup::LOCK_KEY],
            ['delete user_attributions', $outside + 1, $this->customer->id],
            ['delete pending_attributions', $outside + 1, $this->customer->id],
            ['update platform_customer_stats', $outside + 1, null],
        ], $seen, 'the locks first (customers, then campaigns), then every write, all inside one transaction');
        $this->assertSame($outside, DB::transactionLevel());

        // A failure after the delete takes the delete back with it: never a deleted first touch with its copy left
        DB::table('user_attributions')->insert(['user_id' => $this->customer->id, 'store_id' => $this->store->id, 'start_kind' => 3, 'source' => 1, 'first_seen_at' => $now, 'created_at' => $now]);
        DB::table('platform_customer_stats')->where('user_id', $this->customer->id)->update(['acquisition' => Acquisition::STORE_LINK->value, 'attributed_store_id' => $this->store->id]);
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'update "platform_customer_stats"')) {
                throw new \LogicException('the reset fails');
            }
        });
        try {
            app(AnalyticsErasure::class)->forgetAttribution($this->customer->id);
            $this->fail('the failure is the caller\'s to see');
        } catch (\LogicException) {
        }
        $this->assertSame(1, DB::table('user_attributions')->where('user_id', $this->customer->id)->count());
    }

    public function test_events_are_never_anonymous(): void
    {
        // The ingestion only ever runs for a token's user: a call without one is refused, so a user's rows are all of
        // their rows (no row with user_id NULL is written by it)
        $batch = ['session_id' => (string) Str::uuid(), 'platform' => 'android', 'events' => [['uid' => (string) Str::uuid(), 'name' => 'app_open', 'at' => (int) now()->getTimestampMs()]]];
        $this->postJson('/api/v1/analytics/events', $batch)->assertUnauthorized();
        $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/analytics/events', $batch)->assertStatus(202)->assertJsonPath('data.accepted', 1);
        $this->assertSame(0, DB::table('analytics_events')->whereNull('user_id')->count());
        $this->assertSame(1, app(AnalyticsErasure::class)->forget($this->customer->id));
    }

    public function test_the_operator_command_forgets_a_user_prints_the_count_and_is_audited(): void
    {
        $this->seedAcrossPartitions($this->customer->id);
        $other = $this->makeCustomer();
        $this->insertFor($other->id, now()->format('Y-m-d H:i:s'));

        $this->artisan('analytics:forget-user', ['user' => (string) $this->customer->id, '--reason' => "Mijoz so'rovi #12"])
            ->expectsOutputToContain("3 ta statistika yozuvi o'chirildi")
            ->assertSuccessful();

        $this->assertSame(0, $this->rowsOf($this->customer->id));
        $this->assertSame(1, $this->rowsOf($other->id));
        $entry = AuditLog::where('action', 'cli_analytics_forgotten')->sole();
        $this->assertSame(User::class, $entry->model_type);
        $this->assertSame($this->customer->id, (int) $entry->model_id);
        $this->assertSame(3, $entry->payload_json['analytics_events_deleted']);
        $this->assertSame("Mijoz so'rovi #12", $entry->payload_json['reason']);

        $this->artisan('analytics:forget-user', ['user' => '999999999'])->assertFailed();
        $this->artisan('analytics:forget-user', ['user' => 'abc'])->assertFailed();
        $this->assertSame(1, AuditLog::where('action', 'cli_analytics_forgotten')->count());
    }
}
