<?php

namespace App\Domain\Fiscal;

/**
 * fiscal_receipts.status: `pending` until the provider confirms (the POS shows "fiskal kutmoqda" and it is retried),
 * `issued` once registered (or recorded from Payme/Click), `failed` when the provider refused it or every retry ran
 * out (the owner sees it in the panel and may retry by hand). `withdrawn`: the sale was given back whole before the
 * provider ever held its receipt; final, never sent (FiscalService::withdraw, config('fiscal.refused_ways_out')).
 */
enum FiscalReceiptStatus: string
{
    case PENDING = 'pending';
    case ISSUED = 'issued';
    case FAILED = 'failed';
    case WITHDRAWN = 'withdrawn';

    /**
     * order_bills / pos_refunds.fiscal_status only, never a receipt's own status: a refund whose REFUND receipt waits
     * for the sale's (a refund receipt names a registered sale, so there is no row for it yet).
     */
    public const WAITING_SALE = 'waiting_sale';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
