<?php

namespace App\Domain\Partner\Enums;

/** Phase 8, H2 (docs/PHASE8_PLAN.md 6.8): branch_pauses.end_reason: how a pause ended. */
enum BranchPauseEndReason: string
{
    /** Its time was over: branches:end-pauses put the status back */
    case EXPIRED = 'expired';
    /** Somebody pressed "open" (DELETE /owner/branches/{id}/pause) */
    case RESUMED = 'resumed';
    /** Somebody set the branch's status by hand meanwhile: their word stands, the pause puts nothing back */
    case STATUS_CHANGED = 'status_changed';
}
