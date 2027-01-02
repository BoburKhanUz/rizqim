<?php

namespace App\Console\Commands;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Opening\TestOrderSweep;
use App\Domain\Agents\Places\PlaceSweep;
use Illuminate\Console\Command;

/**
 * What time does to the field agents' places. Every minute: reservations that are over and test orders nobody took. With --daily,
 * in the morning, for an agent is written to: what ends tomorrow, and the phones and names that are no longer needed; these
 * go while it is all switched off too.
 */
class AgentsSweepCommand extends Command
{
    protected $signature = 'agents:sweep {--daily : The reminders and the personal data, once a day}';

    protected $description = "Let go of the field agents' places whose time is over (every minute), remind and forget (--daily)";

    public function handle(PlaceSweep $places, TestOrderSweep $tests): int
    {
        if (!Agents::enabled()) {
            // What is no longer needed of people goes all the same
            $this->option('daily') && $places->forget();

            return self::SUCCESS;
        }
        $done = $this->option('daily')
            ? ['reminded' => $places->remind(), 'forgotten' => $places->forget()]
            : ['expired' => $places->expire(), 'test orders' => $tests->run()];
        foreach (array_filter($done) as $what => $count) {
            $this->info("{$what}: {$count}");
        }

        return self::SUCCESS;
    }
}
