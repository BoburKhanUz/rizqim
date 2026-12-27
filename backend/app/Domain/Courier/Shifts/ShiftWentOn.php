<?php

namespace App\Domain\Courier\Shifts;

/**
 * Phase 7 (K1): between the read of a shift whose phone was signed out and the lock on its row, the shift went to another
 * phone or the courier signed in again. Thrown and caught by CourierShifts::signOut: what it had let go is rolled back.
 */
final class ShiftWentOn extends \RuntimeException {}
