<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Phase 8, H2 (docs/PHASE8_PLAN.md 6.2, 6.8): every minute: a branch whose pause is over goes back to the status it had.
 * Not tied to the flag `partner_app`: a store whose flag was switched off during a pause must open again too.
 *
 * H2-S0: does nothing yet (no route starts a pause); H2-S3 builds it.
 */
class EndBranchPausesCommand extends Command
{
    protected $signature = 'branches:end-pauses';

    protected $description = 'Open the branches whose pause is over (every minute)';

    public function handle(): int
    {
        return self::SUCCESS;
    }
}
