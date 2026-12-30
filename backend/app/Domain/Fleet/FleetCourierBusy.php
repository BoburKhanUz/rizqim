<?php

namespace App\Domain\Fleet;

/** A second order for a RIZQIM courier who has one (FleetMirror): the offer is taken back whole. */
class FleetCourierBusy extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The RIZQIM courier has another order.');
    }
}
