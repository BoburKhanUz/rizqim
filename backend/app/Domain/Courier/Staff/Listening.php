<?php

namespace App\Domain\Courier\Staff;

/** Phase 7, K3 (docs/PHASE7_PLAN.md "Bizning uzilish"): whether a silence of the phones may be counted against them now. */
enum Listening
{
    /** The phones can reach us: who is silent is silent by themselves. */
    case OPEN;

    /** Too early to say: nothing is done this minute, and the count goes on. */
    case UNSURE;

    /** Nobody reaches us: our outage, and the count starts again when it is over. */
    case SHUT;
}
