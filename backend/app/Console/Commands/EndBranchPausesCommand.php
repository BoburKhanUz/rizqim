<?php

namespace App\Console\Commands;

use App\Domain\Partner\Models\BranchPause;
use App\Domain\Partner\Pause\BranchPauses;
use Illuminate\Console\Command;
use Throwable;

/**
 * Phase 8, H2 (docs/PHASE8_PLAN.md 6.2, 6.8): every minute: a branch whose pause is over goes back to the status it had.
 * Not tied to the flag `partner_app`: a store whose flag was switched off during a pause must open again too. A run that
 * was missed, or a branch that failed (reported), is made good by the next one: every pause that is over is taken, however
 * long ago, each in a transaction of its own.
 */
class EndBranchPausesCommand extends Command
{
    protected $signature = 'branches:end-pauses';

    protected $description = 'Open the branches whose pause is over (every minute)';

    public function handle(BranchPauses $pauses): int
    {
        $ended = $failed = 0;
        foreach (BranchPause::query()->open()->where('until', '<=', now())->orderBy('until')->orderBy('id')->get() as $pause) {
            try {
                $ended += $pauses->expire($pause) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }
        if ($ended + $failed > 0) {
            $this->info("Ended: {$ended}, failed: {$failed}");
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
