<?php

namespace App\Console\Commands;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Opening\TestOrderSweep;
use App\Domain\Agents\Places\PlaceSweep;
use Illuminate\Console\Command;

/**
 * What time does to the field agents' places. Every minute: reservations that are over and test orders nobody took. With --daily,
 * in the morning, for an agent is written to: what ends tomorrow, and the phones and names that are no longer needed. Switched off
 * it does one thing: takes back a test order that was still out.
 */
class AgentsSweepCommand extends Command
{
    protected $signature = 'agents:sweep {--daily : The reminders and the personal data, once a day}';

    protected $description = "Let go of the field agents' places whose time is over (every minute), remind and forget (--daily)";

    public function handle(PlaceSweep $places, TestOrderSweep $tests): int
    {
        $done = match (true) {
            !Agents::enabled() => $this->option('daily') ? [] : ['test orders' => $tests->run()],
            $this->option('daily') => ['reminded' => $places->remind(), 'forgotten' => $places->forget()],
            default => ['expired' => $places->expire(), 'rejected' => $places->rejected(), 'test orders' => $tests->run()],
        };
        foreach (array_filter($done) as $what => $count) {
            $this->info("{$what}: {$count}");
        }

        return self::SUCCESS;
    }
}
