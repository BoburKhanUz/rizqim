<?php

namespace App\Services\Admin\Monitoring\Checks;

use App\Events\Broadcast\OrderBroadcast;
use App\Jobs\CostSoldLines;
use App\Models\AlertRule;
use App\Services\Admin\Monitoring\AlertFinding;
use App\Services\Admin\Monitoring\AlertKind;
use App\Services\Admin\Monitoring\QueueInspector;
use App\Support\HealthReport;

/**
 * Wave S: a job of a background queue has been due and not started for `threshold` minutes (warning) or
 * `threshold_secondary` minutes (critical). One rule per queue, each with the thresholds of its own rhythm:
 *
 *  - `sweep_queue_age`: the cost and stock sweep (App\Jobs\CostSoldLines, every five minutes, worker `queue-sweep`);
 *  - `reports_queue_age`: the owners' nightly reports, the CSV exports and the rollups (worker `queue-reports`);
 *  - `alerts_queue_age` (Phase 8): the alarm of a new order (PARTNER_ALERTS_QUEUE), once a store has it. Where the alarm
 *    still shares `default` the rule looks at that queue, and QueueBacklogCheck goes on judging it by its own limits.
 *  - `photos_queue_age`: the photos to be read; judged by PhotosQueueCheck, for whom a long wait alone is no trouble.
 *
 * The age is QueueInspector's "overdue since", the same on the database and the Redis queue: counted from the moment
 * a job may run (a nightly report spread behind the others by reports.daily.rate_per_second is not waiting until its
 * turn comes, and neither is a job being run), and it also sees what only a worker would move on: on Redis a due job
 * still in the delayed set (every nightly report starts there, so a dead `queue-reports` left the list empty: wave V
 * review, S1) and, on both drivers, a job whose worker died and whose reservation ran out.
 * A queue whose size cannot be read is unknown (the alerts stay as they are); an empty one is fine.
 * QueueBacklogCheck leaves these queues to this check entirely (wave V: their size is no alarm, one job per store
 * at once is their ordinary rhythm).
 */
class QueueAgeCheck implements AlertCheck
{
    public function __construct(
        private readonly QueueInspector $queues,
        private readonly HealthReport $health,
    ) {}

    /**
     * The queue a rule kind watches; null for a kind that is not a queue-age rule.
     */
    public static function queueOf(string $kind): ?string
    {
        return match ($kind) {
            AlertKind::SWEEP_QUEUE_AGE->value => CostSoldLines::queueName(),
            AlertKind::REPORTS_QUEUE_AGE->value => (string) config('orders.reports.queue', 'reports'),
            AlertKind::ALERTS_QUEUE_AGE->value => (string) config('partner.alerts.queue', 'default'),
            AlertKind::PHOTOS_QUEUE_AGE->value => (string) config('queue.photos.queue'),
            default => null,
        };
    }

    /**
     * The queues whose waiting time has a rule of its own, and which no other rule judges.
     *
     * @return list<string>
     */
    public static function queues(): array
    {
        $alerts = self::queueOf(AlertKind::ALERTS_QUEUE_AGE->value);

        return array_values(array_unique(array_filter([
            self::queueOf(AlertKind::SWEEP_QUEUE_AGE->value),
            self::queueOf(AlertKind::REPORTS_QUEUE_AGE->value),
            self::queueOf(AlertKind::PHOTOS_QUEUE_AGE->value),
            // Its own queue only: everybody's `default` keeps its limits of size and age
            in_array($alerts, ['default', OrderBroadcast::QUEUE], true) ? null : $alerts,
        ])));
    }

    public function findings(AlertRule $rule): ?array
    {
        $queue = self::queueOf((string) $rule->kind);
        if ($queue === null || $queue === '') {
            return null;
        }
        if ($rule->kind === AlertKind::ALERTS_QUEUE_AGE->value && !$this->health->someStoreHasTheAlarm()) {
            return [];
        }
        $size = $this->health->backlog($queue);
        if ($size === null) {
            return null;
        }
        $age = $size > 0 ? $this->queues->oldestAgeSeconds($queue) : null;
        if ($age === null || $age <= $rule->threshold * 60) {
            return [];
        }

        $critical = $rule->threshold_secondary !== null && $age > $rule->threshold_secondary * 60;
        $minutes = intdiv($age, 60);
        $title = match ($rule->kind) {
            AlertKind::SWEEP_QUEUE_AGE->value => "Sweep navbatidagi eng eski vazifa {$minutes} daqiqadan beri kutmoqda: tannarx va ombor hisobi orqada qolmoqda",
            AlertKind::ALERTS_QUEUE_AGE->value => "Signal navbati ({$queue}) dagi eng eski vazifa {$minutes} daqiqadan beri kutmoqda: yangi buyurtma signali telefonlarga bormayapti",
            default => "Hisobotlar navbatidagi eng eski vazifa {$minutes} daqiqadan beri kutmoqda: kechki hisobotlar kechikmoqda",
        };

        return [new AlertFinding($queue, $title, [
            'queue' => $queue,
            'size' => $size,
            'oldest_age_seconds' => $age,
            'threshold_minutes' => $rule->threshold,
            'critical_minutes' => $rule->threshold_secondary,
        ], null, $critical ? 'critical' : 'warning')];
    }
}
