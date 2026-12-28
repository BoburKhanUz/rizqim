<?php

namespace App\Domain\Partner\Enums;

/** Phase 8, H2 (docs/PHASE8_PLAN.md 6.8): branch_pauses.reason: what the person asked for. */
enum BranchPauseReason: string
{
    case MINUTES = 'minutes';
    /** Until the end of the working hours the branch is in now */
    case UNTIL_CLOSE = 'until_close';
}
