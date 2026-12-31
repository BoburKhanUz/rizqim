<?php

namespace App\Services\Admin\Monitoring\Checks;

use App\Models\AlertRule;
use App\Services\Admin\Monitoring\AlertFinding;
use App\Services\Admin\Monitoring\QueueInspector;

/**
 * A queue holds more than `threshold` jobs, or a job of it has been due and not started for longer than
 * `threshold_secondary` minutes (QueueInspector::oldestAgeSeconds).
 * One subject per queue. The sweep, reports and photos queues are not judged here at all: they have rules of their own
 * (QueueAgeCheck, wave S; PhotosQueueCheck), by the waiting time of their oldest job. Wave V: their size is not a sign of trouble
 * (the nightly owner reports are one job per store at once, the cost and stock sweep one per store every five
 * minutes: at 500+ stores that alone is above any fixed limit), while a worker that stopped shows as a job that waits.
 */
class QueueBacklogCheck implements AlertCheck
{
    public function __construct(
        private readonly QueueInspector $queues,
    ) {}

    public function findings(AlertRule $rule): ?array
    {
        $maxAgeSeconds = $rule->threshold_secondary !== null ? $rule->threshold_secondary * 60 : null;

        $ownAgeRule = QueueAgeCheck::queues();
        $findings = [];
        $readable = false;
        foreach ($this->queues->snapshot() as $queue) {
            if ($queue['size'] === null) {
                continue;
            }
            $readable = true;
            if (in_array($queue['name'], $ownAgeRule, true)) {
                continue;
            }

            $tooMany = $queue['size'] > $rule->threshold;
            $tooOld = $maxAgeSeconds !== null && $queue['oldest_age_seconds'] !== null && $queue['oldest_age_seconds'] > $maxAgeSeconds;
            if (!$tooMany && !$tooOld) {
                continue;
            }

            $title = $tooMany
                ? "\"{$queue['name']}\" navbatida {$queue['size']} ta vazifa to'planib qoldi"
                : "\"{$queue['name']}\" navbatidagi eng eski vazifa " . intdiv((int) $queue['oldest_age_seconds'], 60) . ' daqiqadan beri kutmoqda';

            $findings[] = new AlertFinding($queue['name'], $title, [
                'queue' => $queue['name'],
                'size' => $queue['size'],
                'oldest_age_seconds' => $queue['oldest_age_seconds'],
                'threshold' => $rule->threshold,
                'threshold_age_minutes' => $rule->threshold_secondary,
            ]);
        }

        return $readable ? $findings : null;
    }
}
