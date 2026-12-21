<?php

namespace App\Services\Admin\Monitoring\Checks;

use App\Domain\ClientErrors\ClientErrorApp;
use App\Domain\ClientErrors\ClientErrorCounters;
use App\Domain\ClientErrors\ClientErrorStatus;
use App\Models\AlertRule;
use App\Models\ClientErrorGroup;
use App\Services\Admin\Monitoring\AlertFinding;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7): the apps' own error reports. One subject per app (warning), when in the
 * last `window_minutes` either
 *  - the app sent at least `threshold` error reports (ClientErrorCounters: every report, also those whose sample was
 *    not stored; reports of a muted group and reports without a token are not counted), or
 *  - at least `threshold_secondary` new errors appeared in it (groups a signed-in user or a terminal first reported
 *    in the window, not muted): a release that broke something. A group only reports without a token have seen
 *    (confirmed_at NULL) is nobody's new error: anybody can send those.
 * Resolves once the window holds neither. Counts and the app's name only: never an error's text, a route or a person.
 */
class ClientErrorsCheck implements AlertCheck
{
    public function __construct(
        private readonly ClientErrorCounters $counters,
    ) {}

    public function findings(AlertRule $rule): ?array
    {
        $window = max(1, min(ClientErrorCounters::MAX_WINDOW, (int) ($rule->window_minutes ?? 15)));
        $threshold = max(1, (int) $rule->threshold);
        $newThreshold = max(1, (int) ($rule->threshold_secondary ?? 5));

        $new = ClientErrorGroup::query()
            ->where('confirmed_at', '>=', now()->subMinutes($window))
            ->where('status', '<>', ClientErrorStatus::MUTED->value)
            ->selectRaw('app, count(*) as groups')
            ->groupBy('app')
            ->pluck('groups', 'app');

        $findings = [];
        foreach (ClientErrorApp::cases() as $app) {
            $reports = $this->counters->appCount($app, $window);
            $groups = (int) ($new[$app->value] ?? 0);
            if ($reports < $threshold && $groups < $newThreshold) {
                continue;
            }
            $findings[] = new AlertFinding($app->value, "{$app->label()}: oxirgi {$window} daqiqada {$reports} ta xato xabari, {$groups} ta yangi xato", [
                'app' => $app->value,
                'reports' => $reports,
                'new_groups' => $groups,
                'window_minutes' => $window,
                'threshold' => $threshold,
                'threshold_new_groups' => $newThreshold,
            ]);
        }

        return $findings;
    }
}
