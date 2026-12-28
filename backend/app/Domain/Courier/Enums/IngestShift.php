<?php

namespace App\Domain\Courier\Enums;

/** Phase 7, K3: `shift` of the answer of POST /courier/locations. */
enum IngestShift: string
{
    case OPEN = 'open';
    /** The shift is over: the phone stops, as after a 401 `ingest_invalid` (which is what it nearly always meets) */
    case ENDED = 'ended';
}
