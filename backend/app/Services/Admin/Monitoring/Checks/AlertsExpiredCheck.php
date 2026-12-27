<?php

namespace App\Services\Admin\Monitoring\Checks;

use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlert;
use App\Models\AlertRule;
use App\Models\Store;
use App\Services\Admin\Monitoring\AlertFinding;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.7): alarms of new orders that rang to their end with nobody answering (`expired`: ten
 * minutes, every phone, Telegram and SMS). `threshold` of them in the last `window_minutes` warn: a store that does not
 * hear its orders. The same at `threshold_secondary` stores or more is critical: then it is not the stores, the alarm
 * itself does not come through (Firebase, the queue, SMS). One subject. Counts and names of stores only: never an order,
 * a customer or a sum.
 */
class AlertsExpiredCheck implements AlertCheck
{
    public function findings(AlertRule $rule): ?array
    {
        $window = max(1, (int) ($rule->window_minutes ?? 60));
        $since = now()->subMinutes($window);
        // created_at has the index; an alert that expired in the window was opened at most its whole length earlier
        $expired = OrderAlert::query()->where('state', OrderAlertState::EXPIRED->value)->where('closed_at', '>=', $since)
            ->where('created_at', '>=', $since->copy()->subSeconds((int) config('partner.alerts.expire_after_s'))->subHour());
        $count = (clone $expired)->count();
        if ($count === 0 || $count < $rule->threshold) {
            return [];
        }
        $stores = (clone $expired)->distinct()->count('store_id');
        $worst = (clone $expired)->selectRaw('store_id, count(*) as alerts')->groupBy('store_id')->orderByDesc('alerts')->orderBy('store_id')->limit(5)->get();
        $names = Store::query()->whereIn('id', $worst->pluck('store_id'))->pluck('name', 'id');
        $critical = $rule->threshold_secondary !== null && $stores >= $rule->threshold_secondary;

        return [new AlertFinding('expired', "Oxirgi {$window} daqiqada {$count} ta yangi buyurtma signaliga hech kim javob bermadi ({$stores} ta ovqatxona)", [
            'count' => $count,
            'store_count' => $stores,
            'window_minutes' => $window,
            'threshold' => (int) $rule->threshold,
            'critical_stores' => $rule->threshold_secondary,
            'stores' => $worst->map(fn (OrderAlert $row) => ['store_id' => (int) $row->store_id, 'name' => $names[$row->store_id] ?? null, 'alerts' => (int) $row->getAttribute('alerts')])->all(),
        ], null, $critical ? 'critical' : 'warning')];
    }
}
