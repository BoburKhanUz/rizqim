<?php

namespace App\Domain\AreaDemand;

use App\Console\Commands\SweepAreaDemandCommand;
use App\Jobs\NotifyAreaDemand;
use App\Models\AreaDemandRequest;
use App\Models\Branch;
use App\Models\DeliveryZone;
use App\Models\Store;
use App\Support\RedisAway\StandIn;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Wave X7 ("Do'kon ochilsa xabar bering"): the hooks that notice a delivery area that may have grown, whoever saves
 * it (BranchService, the owner settings, the control centre): a branch created, moved, widened, resumed; a delivery
 * zone drawn, redrawn or switched on; a store that went live, or left its zones for another way of pricing. Each queues NotifyAreaDemand for the store after commit,
 * and only while some customer waits.
 *
 * "Somebody waits" is a flag in the cache (WAITING), never a query: the hook runs inside other code's save, and a
 * statement of its own there could fail that code's transaction or show up as a read of its endpoint. The flag is set
 * when a request is created and set or cleared by the nightly `area-demand:sweep`. A lost flag (a cache flush) only
 * delays the message to that sweep, which tests every open request anyway. The hook never fails the save: a cache or
 * queue problem is reported.
 */
class AreaDemandServiceProvider extends ServiceProvider
{
    private const BRANCH_COLUMNS = ['latitude', 'longitude', 'radius_km', 'status', 'is_active', 'store_id'];

    private const STORE_COLUMNS = ['is_active', 'status', 'delivery_pricing_mode'];

    private const ZONE_COLUMNS = ['polygon', 'active', 'branch_id'];

    /** Cache key: set while open requests may exist */
    public const WAITING = 'area_demand:waiting';

    private const WAITING_DAYS = 30;

    /**
     * Records whether some customer waits (the hooks queue the job only then).
     */
    public static function waiting(bool $waiting): void
    {
        try {
            $waiting
                ? StandIn::memory()->put(self::WAITING, 1, now()->addDays(self::WAITING_DAYS))
                : StandIn::memory()->forget(self::WAITING);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SweepAreaDemandCommand::class]);
        }

        AreaDemandRequest::created(fn () => self::waiting(true));

        Branch::saved(function (Branch $branch) {
            if ($branch->wasRecentlyCreated || $branch->wasChanged(self::BRANCH_COLUMNS)) {
                self::queue($branch, (int) $branch->store_id);
            }
        });

        Store::saved(function (Store $store) {
            // A new store has no branch yet: its first branch queues the job
            if (!$store->wasRecentlyCreated && $store->wasChanged(self::STORE_COLUMNS)) {
                self::queue($store, (int) $store->id);
            }
        });

        // A store with zones delivers only inside them: a zone drawn, redrawn or switched on may cover a waiting point
        DeliveryZone::saved(function (DeliveryZone $zone) {
            if ($zone->wasRecentlyCreated || $zone->wasChanged(self::ZONE_COLUMNS)) {
                self::queue($zone, (int) $zone->store_id);
            }
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('area-demand:sweep')->dailyAt('03:40')->timezone('Asia/Tashkent')->withoutOverlapping(60)->name('area-demand-sweep');
        });
    }

    private static function queue(Model $model, int $storeId): void
    {
        if ($storeId <= 0) {
            return;
        }

        try {
            if (!StandIn::memory()->get(self::WAITING)) {
                return; // nobody waits (or the flag is lost: the nightly sweep catches up)
            }

            // After the outermost commit (at once without a transaction; dropped on a rollback), inside our own
            // catch: a failed push may not reach the code that saved the branch
            $model->getConnection()->afterCommit(function () use ($storeId) {
                try {
                    NotifyAreaDemand::dispatch($storeId);
                } catch (Throwable $e) {
                    report($e);
                }
            });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
