<?php

namespace App\Support;

/** The seconds of a TimeBudget are used up: the work in it was left undone. */
final class TimeBudgetSpent extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The time for this work is used up');
    }
}
