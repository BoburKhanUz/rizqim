<?php

namespace App\Services\Admin\Monitoring\Checks;

use App\Domain\Ai\PhotoLine;
use App\Models\AlertRule;
use App\Services\Admin\Monitoring\AlertFinding;
use App\Services\Admin\Monitoring\QueueInspector;
use App\Support\HealthReport;

/**
 * The queue of photos to be read (docs/MENU_PHOTO.md, docs/STOCK_PHOTO.md). A job of it takes minutes, so a photo that waits is no sign of trouble
 * and neither its age nor the size of the queue is judged by QueueBacklogCheck. Critical: photos wait and none has begun for
 * `threshold` minutes, which is when they are given up (config menu.photo.still_minutes, the same in stock.photo; PhotoLine). Warning: the line
 * moves, yet a photo waits longer than `threshold_secondary` minutes, some time before it is given up for that
 * (menu.photo.queued_minutes): there are too few workers.
 */
class PhotosQueueCheck implements AlertCheck
{
    public function __construct(
        private readonly QueueInspector $queues,
        private readonly HealthReport $health,
    ) {}

    public function findings(AlertRule $rule): ?array
    {
        $queue = (string) QueueAgeCheck::queueOf((string) $rule->kind);
        $size = $queue === '' ? null : $this->health->backlog($queue);
        if ($size === null) {
            return null;
        }
        $age = $size > 0 ? $this->queues->oldestAgeSeconds($queue) : null;
        if ($age === null) {
            return [];
        }
        $last = PhotoLine::lastStart();
        // After a quiet time the line stands from the moment somebody waits in it
        $still = $last === null ? $age : min($age, max(0, now()->getTimestamp() - $last->getTimestamp()));

        $stands = $still > $rule->threshold * 60;
        if (!$stands && ($rule->threshold_secondary === null || $age <= $rule->threshold_secondary * 60)) {
            return [];
        }
        $title = $stands
            ? 'Rasmlar navbati ' . intdiv($still, 60) . ' daqiqadan beri qimirlamayapti: yuborilgan rasmlar o\'qilmayapti'
            : 'Rasmlar navbatidagi eng eski rasm ' . intdiv($age, 60) . ' daqiqadan beri kutmoqda: navbat yuryapti, lekin ishchi yetishmayapti';

        return [new AlertFinding($queue, $title, [
            'queue' => $queue,
            'size' => $size,
            'oldest_age_seconds' => $age,
            'still_minutes' => intdiv($still, 60),
            'threshold_minutes' => $rule->threshold,
            'waiting_minutes' => $rule->threshold_secondary,
        ], null, $stands ? 'critical' : 'warning')];
    }
}
