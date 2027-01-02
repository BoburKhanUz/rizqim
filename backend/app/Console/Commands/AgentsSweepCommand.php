<?php

namespace App\Console\Commands;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Places\PlaceSweep;
use Illuminate\Console\Command;

/**
 * What time does to the field agents' places. Every minute: reservations that are over and test orders nobody took. With --daily,
 * in the morning, for an agent is written to: what ends tomorrow, and the phones and names that are no longer needed. Switched off
 * it does nothing.
 */
class AgentsSweepCommand extends Command
{
    protected $signature = 'agents:sweep {--daily : The reminders and the personal data, once a day}';

    protected $description = "Let go of the field agents' places whose time is over (every minute), remind and forget (--daily)";

    public function handle(PlaceSweep $places): int
    {
        if (!Agents::enabled()) {
            return self::SUCCESS;
        }
        $done = $this->option('daily')
            ? ['reminded' => $places->remind(), 'forgotten' => $places->forget()]
            : ['expired' => $places->expire(), 'test orders' => $this->testOrders()];
        foreach (array_filter($done) as $what => $count) {
            $this->info("{$what}: {$count}");
        }

        return self::SUCCESS;
    }

    /** AT THE JOIN WITH P3: the test orders nobody has accepted in time, in P3's own class; how many were ended. */
    private function testOrders(): int
    {
        return 0;
    }
}
