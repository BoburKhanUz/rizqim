<?php

namespace App\Services\Admin\Monitoring\Checks;

use App\Models\AlertRule;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use App\Models\Store;
use App\Services\Admin\Monitoring\AlertFinding;

/**
 * Wave H B2 (docs/H_DESIGN.md 9): the owners' nightly Telegram report. Two subjects:
 *  - `failed` (warning): at least `threshold` runs ended `failed` or `unknown` in the last `window_minutes`: Telegram
 *    keeps refusing the reports or the worker keeps losing them;
 *  - `overdue` (warning): an enabled setting whose `next_due_at` passed more than `threshold_secondary` minutes ago:
 *    the dispatcher (`reports:dispatch-daily`) or the `reports` queue is not keeping up.
 * Counts and store ids only: never a chat id, a figure or a name of a person.
 */
class OwnerReportsCheck implements AlertCheck
{
    public function findings(AlertRule $rule): ?array
    {
        $window = max(1, (int) ($rule->window_minutes ?? 60));
        $late = max(1, (int) ($rule->threshold_secondary ?? 15));
        $findings = [];

        $failed = OwnerReportRun::query()
            ->whereIn('status', [OwnerReportRun::FAILED, OwnerReportRun::UNKNOWN])
            ->where('updated_at', '>=', now()->subMinutes($window));
        $count = (clone $failed)->count();
        if ($count > 0 && $count >= $rule->threshold) {
            $stores = (clone $failed)->selectRaw('store_id, count(*) as runs')->groupBy('store_id')->orderByDesc('runs')->limit(5)->get();
            $names = Store::query()->whereIn('id', $stores->pluck('store_id'))->pluck('name', 'id');

            $findings[] = new AlertFinding('failed', "Oxirgi {$window} daqiqada {$count} ta kunlik hisobot yuborilmadi (failed/unknown)", [
                'count' => $count,
                'window_minutes' => $window,
                'threshold' => (int) $rule->threshold,
                'stores' => $stores->map(fn ($row) => ['store_id' => (int) $row->store_id, 'name' => $names[$row->store_id] ?? null, 'runs' => (int) $row->getAttribute('runs')])->all(),
            ]);
        }

        $overdue = OwnerReportSetting::query()
            ->where('enabled', true)
            ->where('next_due_at', '<', now()->subMinutes($late));
        $stuck = (clone $overdue)->count();
        if ($stuck > 0) {
            $oldest = (clone $overdue)->min('next_due_at');
            $findings[] = new AlertFinding('overdue', "{$stuck} ta restoranning kunlik hisoboti {$late} daqiqadan ortiq kechikdi: reports:dispatch-daily yoki reports navbati ishlamayapti", [
                'count' => $stuck,
                'late_minutes' => $late,
                'oldest_due_at' => $oldest ? \Illuminate\Support\Carbon::parse((string) $oldest, 'UTC')->toIso8601String() : null,
            ]);
        }

        return $findings;
    }
}
