<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\FiscalDocumentValidator;
use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalLine;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\FiscalSnapshot;
use App\Domain\Fiscal\ReceiptContent;
use App\Domain\Fiscal\TaxRegime;
use App\Models\FiscalReceipt;
use App\Models\OrderBill;
use App\Models\PosRefund;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;

/**
 * "Tuzatib qayta yuborish" (config('fiscal.refused_ways_out')): a receipt that was not registered goes again, with the
 * lines ReceiptLineSource builds for it today. The one road of the till's, the panel's and the admin's retry and of the
 * shift's close; the callers ask for the flag, not this.
 *
 * Whether new lines may go at all is FiscalService::resend's to say (never while the provider may hold the first ones).
 * When new lines cannot be made (a dish without MXIK, a quantity that is not the sale's any more), the receipt goes with
 * the lines it has, as a retry always did: a sale is never kept from its receipt by what the menu says today. Two things
 * stop it: a total that is not the bill's, and a tax regime changed since the sale that nobody has said yes to.
 */
final class ReceiptRebuild
{
    /** blocked_reason of a receipt whose lines are not built from anything (an advance, a voucher, a nasiya repayment) */
    public const NOT_REBUILDABLE = 'not_rebuildable';

    public function __construct(
        private readonly FiscalService $fiscal,
        private readonly ReceiptLineSource $source,
        private readonly FiscalDocumentValidator $validator,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Sends the receipt again. Two presses at once give one send: the second gets the receipt as it is (`busy`). An
     * HTTP call: never inside a transaction. An issued, external or withdrawn receipt is returned as it is.
     *
     * @throws FiscalException 409 tax_regime_changed (unless $acceptRegimeChange), 409 sale_changed (another total):
     *                         nothing was sent
     */
    public function send(FiscalReceipt $receipt, ?User $by = null, bool $acceptRegimeChange = false): ReceiptSent
    {
        // Let go as soon as the provider has answered; a request that died holds it no longer than an attempt's lease
        $lock = Cache::lock("fiscal:resend:{$receipt->uuid}", max(10, (int) config('fiscal.retry.lease_seconds', 120)));
        if (!$lock->get()) {
            return new ReceiptSent($receipt->fresh() ?? $receipt, busy: true);
        }
        try {
            return $this->sendOnce($receipt->fresh() ?? $receipt, $by, $acceptRegimeChange);
        } finally {
            $lock->release();
        }
    }

    private function sendOnce(FiscalReceipt $receipt, ?User $by, bool $acceptRegimeChange): ReceiptSent
    {
        if (!in_array($receipt->status, [FiscalReceiptStatus::FAILED, FiscalReceiptStatus::PENDING], true) || $receipt->driver === 'external') {
            return new ReceiptSent($receipt);
        }
        $before = $receipt->only(['revision', 'vat_total', 'tax_regime']);
        $lines = $kept = null;
        $source = $this->source->of($receipt);
        if ($source !== null) {
            self::checkTotal($receipt, $source['total']);
        }
        if ($source !== null && $this->fiscal->canRebuild($receipt)) {
            try {
                $lines = $source['lines']();
            } catch (FiscalException $e) {
                $kept = $e;
            }
        }

        try {
            $after = $this->fiscal->resend($receipt, $lines, $by, $acceptRegimeChange);
        } catch (FiscalException $e) {
            if ($e->reason === FiscalException::TAX_REGIME_CHANGED) {
                throw $e;
            }
            $kept = $e;
            $after = $this->fiscal->resend($receipt, null, $by);
        }

        if ((int) $after->revision !== (int) $before['revision']) {
            $this->audit->record('fiscal.receipt_rebuilt', $after, $before, $after->only(['revision', 'vat_total', 'tax_regime']), [
                'receipt' => $after->uuid,
                'status' => $after->status->value,
                'mxik' => array_values(array_unique(array_column($after->lines, 'mxik_code'))),
            ], ['store_id' => $after->store_id, 'branch_id' => $after->branch_id] + ($by !== null ? ['actor' => $by] : []));
        }

        return new ReceiptSent($after, $kept);
    }

    /**
     * What send() would put in the receipt, without asking the provider or writing anything.
     *
     * @return array{can_rebuild: bool, blocked: FiscalException|null, lines: list<FiscalLine>|null, tax_regime: array{stored: string, current: string}}
     */
    public function preview(FiscalReceipt $receipt): array
    {
        // Its own row: the caller's may have its original loaded in part (id, uuid)
        $receipt = $receipt->fresh() ?? $receipt;
        $store = Store::findOrFail($receipt->store_id);
        $lines = $blocked = null;
        try {
            $lines = $this->linesOf($receipt, $store);
        } catch (FiscalException $e) {
            $blocked = $e;
        }

        return [
            'can_rebuild' => $blocked === null,
            'blocked' => $blocked,
            'lines' => $lines,
            'tax_regime' => ['stored' => TaxRegime::ofStore($receipt->tax_regime)->value, 'current' => TaxRegime::ofStore($store->tax_regime)->value],
        ];
    }

    /**
     * A line as a receipt stores it, with the product to open for putting its code right.
     *
     * @return array<string, mixed>
     */
    public static function view(FiscalLine $line, TaxRegime $regime): array
    {
        return ['product_id' => $line->productId] + FiscalSnapshot::lines([$line], $regime)[0];
    }

    /**
     * @param  list<FiscalLine>  $lines
     */
    public static function vatOf(array $lines): Money
    {
        return Money::sum(...array_map(fn (FiscalLine $line) => $line->vatAmount, $lines));
    }

    /**
     * @return list<FiscalLine>
     *
     * @throws FiscalException
     */
    private function linesOf(FiscalReceipt $receipt, Store $store): array
    {
        if (!$this->fiscal->canRebuild($receipt)) {
            throw match (true) {
                $receipt->status === FiscalReceiptStatus::WITHDRAWN => FiscalException::withdrawn(),
                $receipt->status === FiscalReceiptStatus::ISSUED || $receipt->driver === 'external' => FiscalException::alreadyIssued(),
                array_key_exists($receipt->driver, (array) config('fiscal.platform_drivers', [])) => FiscalException::platformReceipt(),
                !in_array($receipt->subject_type, [OrderBill::FISCAL_SUBJECT, PosRefund::FISCAL_SUBJECT], true) => self::notRebuildable(),
                default => FiscalException::mayBeRegistered(),
            };
        }
        if ($receipt->isLeased()) {
            throw FiscalException::busy();
        }
        $source = $this->source->of($receipt) ?? throw self::notRebuildable();
        self::checkTotal($receipt, $source['total']);
        $lines = $source['lines']();
        $document = $receipt->toDocument();
        if (!ReceiptContent::sameSale($document->lines, $lines)) {
            throw FiscalException::saleChanged();
        }
        $this->validator->validate($document->withLines($lines), $store, $receipt->originalReceipt);

        return $lines;
    }

    private static function checkTotal(FiscalReceipt $receipt, Money $total): void
    {
        if (!$total->equals($receipt->total)) {
            throw FiscalException::saleChanged();
        }
    }

    private static function notRebuildable(): FiscalException
    {
        return new FiscalException(self::NOT_REBUILDABLE, "Bu turdagi chek qayta tuzilmaydi: u avvalgi qatorlari bilan qayta yuboriladi.", status: 409);
    }
}
