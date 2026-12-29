<?php

namespace App\Domain\Courier\Tracking;

use RuntimeException;

/**
 * Phase 7, K3-S5: `redis-geo` did not answer. Carries nothing of what was asked: no command, no place, no previous
 * exception (whose trace would hold both).
 */
class GeoDown extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The store of the couriers\' positions does not answer');
    }
}
