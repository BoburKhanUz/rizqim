<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\FiscalDocumentValidator;
use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalFailureKind;
use App\Domain\Fiscal\FiscalLine;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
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
 * the lines it has, as a retry always did: a sale is never kept from its receipt by what the menu says today. One thing
 * stops it: a total that is not the bill's.
 *
 * The tax regime is that of the day of the sale (FiscalReceipt::regimeToSend), whatever the store has changed to since;
 * today's only when a person asks for it ($acceptRegimeChange). A receipt nobody refused, only left unanswered, has
 * nothing to put right: it goes as it was.
 */
final class ReceiptRebuild
{
    /** blocked_reason of a receipt whose lines are not built from anything (an advance, a voucher, a nasiya repayment) */
    public const NOT_REBUILDABLE = 'not_rebuildable';

    /** blocked_reason of a receipt the provider did not refuse: it did not answer */
    public const ONLY_UNANSWERED = 'only_unanswered';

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
     * @param  bool  $acceptRegimeChange  a sale goes in the store's tax regime of today, not in that of its own day
     *
     * @throws FiscalException 409 sale_changed (another total): nothing was sent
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
        $current = TaxRegime::ofStore(Store::find($receipt->store_id)?->tax_regime);
        if ($source !== null && $this->fiscal->canRebuild($receipt) && !self::onlyUnanswered($receipt, $current, $acceptRegimeChange)) {
            try {
                $lines = $source['lines']($receipt->regimeToSend($current, $acceptRegimeChange));
            } catch (FiscalException $e) {
                $kept = $e;
            }
        }

        try {
            $after = $this->fiscal->resend($receipt, $lines, $by, $acceptRegimeChange);
        } catch (FiscalException $e) {
            $kept = $e;
            $after = $this->fiscal->resend($receipt, null, $by);
        }

        if ((int) $after->revision !== (int) $before['revision']) {
            // The store's log says that RIZQIM did it; who is in the admin's (RecordAdminAudit)
            $rizqim = $by?->isPlatformAccount() === true;
            $this->audit->record('fiscal.receipt_rebuilt', $after, $before, $after->only(['revision', 'vat_total', 'tax_regime']), [
                'receipt' => $after->uuid,
                'status' => $after->status->value,
                'mxik' => array_values(array_unique(array_column($after->lines, 'mxik_code'))),
            ] + ($rizqim ? ['by_rizqim' => true] : []), ['store_id' => $after->store_id, 'branch_id' => $after->branch_id] + ($by !== null ? ['actor' => $rizqim ? null : $by] : []));
        }

        return new ReceiptSent($after, $kept);
    }

    /**
     * What send() would put in the receipt, without asking the provider or writing anything. `regime`: the one `lines`
     * are in. `current_vat`: the VAT it would carry with $acceptRegimeChange; null when that changes nothing (a refund)
     * or cannot be told.
     *
     * @return array{can_rebuild: bool, blocked: FiscalException|null, lines: list<FiscalLine>|null, regime: TaxRegime, tax_regime: array{stored: string, current: string}, current_vat: Money|null}
     */
    public function preview(FiscalReceipt $receipt): array
    {
        // Its own row: the caller's may have its original loaded in part (id, uuid)
        $receipt = $receipt->fresh() ?? $receipt;
        $store = Store::findOrFail($receipt->store_id);
        $current = TaxRegime::ofStore($store->tax_regime);
        $regime = $receipt->regimeToSend($current);
        $lines = $blocked = $today = null;
        try {
            $lines = $this->linesOf($receipt, $store, today: false);
        } catch (FiscalException $e) {
            $blocked = $e;
        }
        if ($receipt->type !== FiscalReceiptType::REFUND) {
            try {
                $today = $regime === $current ? $lines : $this->linesOf($receipt, $store, today: true);
            } catch (FiscalException) {
            }
        }

        return [
            'can_rebuild' => $blocked === null,
            'blocked' => $blocked,
            'lines' => $lines,
            'regime' => $regime,
            'tax_regime' => ['stored' => TaxRegime::ofStore($receipt->tax_regime)->value, 'current' => $current->value],
            'current_vat' => $today !== null ? self::vatOf($today) : null,
        ];
    }

    /**
     * Its last send was not answered, and nobody asks for another regime: there is no refusal to put right.
     */
    private static function onlyUnanswered(FiscalReceipt $receipt, TaxRegime $current, bool $today): bool
    {
        return $receipt->failure_kind === FiscalFailureKind::UNANSWERED && $receipt->regimeToSend($current, $today) === $receipt->regimeToSend($current);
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
    private function linesOf(FiscalReceipt $receipt, Store $store, bool $today): array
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
        $current = TaxRegime::ofStore($store->tax_regime);
        if (self::onlyUnanswered($receipt, $current, $today)) {
            throw new FiscalException(self::ONLY_UNANSWERED, "Soliq tizimi bu chekni rad etmagan, faqat javob bermagan: u avvalgi qatorlari bilan qayta yuboriladi.", status: 409);
        }
        $regime = $receipt->regimeToSend($current, $today);
        $source = $this->source->of($receipt) ?? throw self::notRebuildable();
        self::checkTotal($receipt, $source['total']);
        $lines = $source['lines']($regime);
        $document = $receipt->toDocument();
        if (!ReceiptContent::sameSale($document->lines, $lines)) {
            throw FiscalException::saleChanged();
        }
        $this->validator->validate($document->withLines($lines, $regime), $store, $receipt->originalReceipt);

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
