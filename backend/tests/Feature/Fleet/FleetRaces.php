<?php

namespace Tests\Feature\Fleet;

use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\User;
use App\Support\Tenancy\TenantRls;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Feature\AuditLogCleanup;
use Tests\Support\PurgesStores;

/** Forked processes, each with a connection of its own, over the committed rows of FleetFixtures; and their way out. */
trait FleetRaces
{
    use AuditLogCleanup;
    use PurgesStores;

    private string $dir;

    /** @param  \Closure(): void  $fixtures */
    protected function setUpRaces(\Closure $fixtures): void
    {
        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }
        $this->artisan('migrate', ['--force' => true]);
        $fixtures();
        $this->dir = sys_get_temp_dir() . '/rizqim-fleet-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDownRaces(): void
    {
        if (isset($this->store)) {
            $stores = array_filter([$this->store->id, $this->other->id ?? null]);
            $fleet = User::query()->where('role', 'fleet_courier')->pluck('id')->all();
            $userIds = [...User::query()->whereIn('store_id', $stores)->pluck('id')->all(), $this->customer->id, ...$fleet];
            $this->purgeAsOwner('ALTER TABLE fleet_entries DISABLE TRIGGER USER');
            // Those of a courier; the zones with their prices, the payouts and the field agents are not written here
            foreach (array_diff(array_reverse(TenantRls::PLATFORM_ONLY), ['fleet_zones', 'fleet_tariffs', 'fleet_payout_lists', 'fleet_payouts', 'fleet_payout_entries', 'agents', 'agent_places', 'agent_place_events',
                'agent_contracts', 'agent_pay_terms', 'agent_payout_lists', 'agent_payouts', 'agent_disputes', 'agent_entries']) as $table) {
                DB::table($table)->whereIn('courier_id', $fleet)->delete();
            }
            $this->purgeAsOwner('ALTER TABLE fleet_entries ENABLE TRIGGER USER');
            // Of no store: purgeStores() does not find them
            $this->withoutAuditLogGuard(fn () => DB::table('audit_logs')->where('action', 'like', 'fleet.courier%')->delete());
            IdempotencyKey::query()->where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $userIds)->delete();
            DB::table('features')->whereIn('scope', [Feature::serializeScope($this->store), Feature::serializeScope($this->other)])->delete();
            $categoryId = $this->product->category_id;
            $this->purgeStores($stores, $userIds);
            Category::query()->whereKey($categoryId)->forceDelete();
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }
    }

    protected function lock(Order $order): void
    {
        Order::query()->whereKey($order->id)->lockForUpdate()->first();
    }

    /**
     * CourierConcurrencyTest::race(): $count children, each on a connection of its own, while the parent holds what $hold locks.
     *
     * @param  callable(int): string  $work
     * @param  callable(): mixed  $hold
     * @return list<string>
     */
    protected function race(int $count, callable $work, callable $hold, int $holdUs = 700_000): array
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        $pids = [];
        DB::beginTransaction();
        $hold();
        for ($i = 0; $i < $count; $i++) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');
            if ($pid === 0) {
                static $inherited = [];
                try {
                    $inherited[] = DB::connection()->getPdo();
                    DB::purge();
                    $this->app['auth']->forgetGuards();
                    $result = $work($i);
                } catch (\Throwable $e) {
                    $result = 'error: ' . $e->getMessage();
                }
                file_put_contents("{$this->dir}/result-{$i}", $result);
                DB::disconnect();
                posix_kill(getmypid(), SIGKILL);
                exit(0);
            }
            $pids[] = $pid;
        }
        usleep($holdUs);
        DB::commit();
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_map(fn (int $i) => (string) @file_get_contents("{$this->dir}/result-{$i}"), range(0, $count - 1));
    }
}
