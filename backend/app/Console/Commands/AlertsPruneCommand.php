<?php

namespace App\Console\Commands;

use App\Domain\Partner\Models\BranchPause;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8, H0 (docs/PHASE8_PLAN.md 4.4): what the alarm keeps: its rings, reminders and SMS 30 days (they say who was
 * rung and when), the alerts themselves 180 days (config partner.alerts.retention). H2: and the branches' pauses 180 days
 * after they ended (config partner.pause.retention_days); one that is on is never deleted. In small steps, so a long
 * backlog never holds a lock for long.
 */
class AlertsPruneCommand extends Command
{
    private const CHUNK = 1000;

    protected $signature = 'alerts:prune';

    protected $description = 'Delete old order alerts, their deliveries and old branch pauses';

    public function handle(): int
    {
        $retention = (array) config('partner.alerts.retention');
        $deliveriesBefore = now()->subDays(max(1, (int) $retention['deliveries_days']));
        $alertsBefore = now()->subDays(max(1, (int) $retention['alerts_days']));

        $deliveries = 0;
        do {
            $ids = OrderAlertDelivery::query()->where('created_at', '<', $deliveriesBefore)->orderBy('created_at')->limit(self::CHUNK)->pluck('id');
            $deliveries += $ids->isEmpty() ? 0 : OrderAlertDelivery::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === self::CHUNK);

        $alerts = 0;
        do {
            $ids = OrderAlert::query()->where('created_at', '<', $alertsBefore)->orderBy('created_at')->limit(self::CHUNK)->pluck('id');
            if ($ids->isNotEmpty()) {
                // The key is NO ACTION: whatever is left of these alerts (a retention set the other way round) goes first
                DB::transaction(function () use ($ids, &$alerts, &$deliveries) {
                    $deliveries += OrderAlertDelivery::query()->whereIn('alert_id', $ids)->delete();
                    $alerts += OrderAlert::query()->whereIn('id', $ids)->delete();
                });
            }
        } while ($ids->count() === self::CHUNK);

        $pauses = 0;
        $pausesBefore = now()->subDays(max(1, (int) config('partner.pause.retention_days')));
        do {
            $ids = BranchPause::query()->where('ended_at', '<', $pausesBefore)->orderBy('ended_at')->limit(self::CHUNK)->pluck('id');
            $pauses += $ids->isEmpty() ? 0 : BranchPause::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === self::CHUNK);

        $this->info("Deleted {$alerts} alerts, {$deliveries} deliveries, {$pauses} pauses.");

        return self::SUCCESS;
    }
}
