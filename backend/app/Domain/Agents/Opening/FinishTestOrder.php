<?php

namespace App\Domain\Agents\Opening;

use App\Domain\Agents\Agents;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Takes a test order back: soon after it is accepted or refused, and when its time is up. Lost with the queue, TestOrderSweep does it. */
class FinishTestOrder implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly int $placeId) {}

    public function handle(OpeningTest $test): void
    {
        if (Agents::enabled()) {
            $test->settle($this->placeId);
        }
    }
}
