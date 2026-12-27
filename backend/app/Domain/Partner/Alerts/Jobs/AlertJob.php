<?php

namespace App\Domain\Partner\Alerts\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4): a job of the order alarm, on its own queue (config partner.alerts.queue). Carries
 * ids only and reads everything when it runs. One attempt unless a job says otherwise: what is lost, the next step of
 * the alert (30 seconds) or alerts:sweep repairs, and nothing is ever rung twice for one step.
 */
abstract class AlertJob implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    protected function toAlarmQueue(): void
    {
        $this->onQueue((string) config('partner.alerts.queue'));
    }

    public function failed(?Throwable $e): void
    {
        // The class only: a query's message names the row's values
        Log::warning('Order alert: a job failed', ['job' => class_basename(static::class), 'exception' => $e !== null ? $e::class : null]);
    }
}
