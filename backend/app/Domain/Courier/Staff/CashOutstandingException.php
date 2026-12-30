<?php

namespace App\Domain\Courier\Staff;

/**
 * Phase 7, K2-S7 (docs/PHASE7_K2_PLAN.md section 5, question 1): the courier app is not switched off for a store while its
 * couriers' cash is not settled (409 `courier_cash_outstanding`), unless a member of RIZQIM forces it.
 */
final class CashOutstandingException extends \RuntimeException
{
    public const REASON = 'courier_cash_outstanding';

    /**
     * @param  list<array{courier_id: int, name: string, balance: string, held: string}>  $couriers
     */
    public function __construct(public readonly array $couriers)
    {
        parent::__construct(count($couriers) . " ta kuryer bilan hisob-kitob yopilmagan. Avval restoran hisobni yopsin. Shoshilinch bo'lsa sabab yozib majburan o'chiring: summalar restoran egasiga yuboriladi va o'zgarmay turadi.");
    }
}
