<?php

namespace App\Domain\Account\Deletion;

/**
 * Phase 9, C0-S3 (third review): money became owed to the customer while their erasure was running (an order was
 * cancelled or sent to the store's refund review after the eraser's first check), or, since K2, cash came open between a
 * store and the former courier. Thrown as the last statement of
 * the erasing transaction, so that all of it is rolled back; AccountEraser::erase() answers POSTPONED.
 */
final class OwedMoneyAppeared extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Money became owed to the customer while the account was being erased: the erasure is rolled back.');
    }
}
