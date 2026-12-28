<?php

namespace App\Domain\Partner\Pause;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8): why a branch is not paused. The answers: PartnerAnswer.
 */
enum PauseRefusal
{
    /** Closed by hand, or switched off */
    case BRANCH_NOT_OPEN;

    /** `until_close` where the branch works round the clock */
    case NO_CLOSING_TIME;

    /** `until_close` outside the working hours */
    case OUTSIDE_HOURS;
}
