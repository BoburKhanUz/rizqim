<?php

namespace App\Domain\Account\Deletion;

/**
 * ACCOUNT_DELETION_MARKER_KEY is not set and an account that must leave a marker (a debt, a cash ban, a promo use)
 * was about to be erased. The erasure stops, whole: without the key the marker could only be written unkeyed, and
 * without the marker the debt would be washed out. The request stays pending; the daily job reports the failure.
 */
class MarkerKeyMissing extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('ACCOUNT_DELETION_MARKER_KEY is not set: an account that owes a debt, is banned from cash or used a per-customer promo code cannot be erased without it.');
    }
}
