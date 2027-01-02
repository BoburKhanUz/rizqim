<?php

namespace App\Console\Commands;

use App\Domain\Agents\Pay\AgentPayRun;
use Illuminate\Console\Command;

/**
 * What RIZQIM's field agents earned, worked out from the ledgers (App\Domain\Agents\Pay\AgentPayRun). Every ten minutes for the orders
 * whose money moved lately, and --all at night for everything. Safe to run by hand at any time. Switched off it does nothing: once they are
 * on again the next --all fills the gap.
 */
class AgentsPayCommand extends Command
{
    protected $signature = 'agents:pay {--all : Every order of every place, and the floors of the months that are over}';

    protected $description = "Write what the field agents earned and take back what was refunded (every 10 minutes; --all at night)";

    public function handle(AgentPayRun $run): int
    {
        $written = $this->option('all') ? $run->all() : $run->recent();
        if ($written > 0) {
            $this->info("written: {$written}");
        }

        return self::SUCCESS;
    }
}
