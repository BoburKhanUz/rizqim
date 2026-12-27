<?php

namespace App\Domain\CustomerApp\Identity;

/**
 * Phase 9 (third review, m1): the account a sign-in was about to open was erased since it was read. Nothing was
 * written to it. The question the caller answered is over: 410 claim_expired, unless the caller has a better answer
 * (CustomerSignIn::signIn, select).
 */
class AccountErasedMeanwhile extends IdentityRefusal
{
    public function __construct()
    {
        parent::__construct('claim_expired', 410);
    }
}
