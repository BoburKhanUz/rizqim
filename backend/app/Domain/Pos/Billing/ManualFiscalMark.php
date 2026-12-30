<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\ManualReceiptMark;
use App\Enums\PaymentStatus;
use App\Models\FiscalManualMark;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Chek boshqa kassada chiqarilgan" (config('fiscal.refused_ways_out')), way out (b) of a refused receipt: what the
 * till, the panel and the admin panel share around FiscalService::recordManual. That one asks the provider first, and
 * guards against two receipts of one sale; here is what the sale is and when its money was taken, the photo, the audit
 * line and the paid bill. Who may do it is the caller's to check (RefusedWaysOut::mayMark, pos.refund, the branch).
 *
 * Never call it inside a transaction: the provider is asked over HTTP.
 */
final class ManualFiscalMark
{
    private const PHOTO_DIRECTORY = 'fiscal/manual-marks';

    private const PHOTO_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __construct(
        private readonly FiscalService $fiscal,
        private readonly BillFiscalizer $fiscalizer,
        private readonly UnreceiptedBill $unreceipted,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The receipt of a bill whose money is taken, also of one that has none yet (our own check refused it: no MXIK).
     *
     * @param  array<string, mixed>  $data  App\Http\Requests\Fiscal\ManualMarkRules, validated
     * @param  Closure|null  $applied  run in the transaction that writes the mark (the Idempotency-Key)
     *
     * @throws PosActionException 409 bill_void, bill_not_covered; and what $by->approve throws
     * @throws FiscalException FiscalService::recordManual
     */
    public function bill(OrderBill $bill, array $data, ManualMarkedBy $by, ?Closure $applied = null): FiscalReceipt
    {
        $bill = $bill->fresh() ?? $bill;
        $uuid = $bill->getAttribute('fiscal_receipt_uuid');
        $receipt = $uuid !== null ? FiscalReceipt::where('store_id', $bill->store_id)->where('uuid', $uuid)->first() : null;
        // A bill given back whole is void too: its withdrawn receipt says so better (recordManual), and one the provider may
        // hold is marked: the bill stays void, its refunds are then to be made on that device as well (BillFiscalizer)
        if ($bill->status === BillStatus::VOID && $receipt?->status !== FiscalReceiptStatus::WITHDRAWN && !CoveredOrders::waitsForWord($bill)) {
            throw PosActionException::conflict('bill_void', "Bu schyot bekor qilingan: buyurtmaning joriy schyotini oling.");
        }
        if ($receipt === null && $bill->status === BillStatus::PAID) {
            throw $bill->getAttribute('fiscal_status') === FiscalReceiptStatus::WITHDRAWN->value ? FiscalException::withdrawn() : FiscalException::alreadyIssued();
        }
        $payments = Payment::where('bill_id', $bill->id)->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])->orderBy('id')->get();
        // A stored receipt was asked for when the payments covered the bill; without one they must cover it now (also those
        // given back since)
        $taken = CoveredOrders::payments($bill);
        if ($receipt === null && Money::sum(...array_map(fn (Payment $payment) => $payment->amount, $taken))->isLessThan($bill->total)) {
            throw PosActionException::conflict('bill_not_covered', "Schyot hali to'liq to'lanmagan: avval to'lovni oling.");
        }

        return $this->record(
            $receipt?->toDocument() ?? $this->unreceipted->document($bill, $taken),
            $payments->map(fn (Payment $payment) => $payment->offline_paid_at ?? $payment->paid_at)->filter()->min(),
            $data,
            $by,
            $applied,
        );
    }

    /**
     * A stored receipt, whatever it is of: a bill's (as bill()), a refund's, a deposit's.
     *
     * @param  array<string, mixed>  $data  App\Http\Requests\Fiscal\ManualMarkRules, validated
     * @param  Closure|null  $applied  run in the transaction that writes the mark (the Idempotency-Key)
     *
     * @throws PosActionException 409 bill_void
     * @throws FiscalException 422 original_receipt_invalid (a refund before its sale); FiscalService::recordManual
     */
    public function receipt(FiscalReceipt $receipt, array $data, ManualMarkedBy $by, ?Closure $applied = null): FiscalReceipt
    {
        $subject = $receipt->subject_id;
        $bill = $receipt->subject_type === OrderBill::FISCAL_SUBJECT && $subject !== null ? OrderBill::find($subject) : null;
        if ($bill !== null && $bill->getAttribute('fiscal_receipt_uuid') === $receipt->uuid) {
            return $this->bill($bill, $data, $by, $applied);
        }
        // An archived original has no row any more: it was registered long ago
        $original = $receipt->original_receipt_id !== null ? FiscalReceipt::find($receipt->original_receipt_id) : null;
        if ($receipt->type === FiscalReceiptType::REFUND && $original !== null && $original->status !== FiscalReceiptStatus::ISSUED) {
            throw FiscalException::originalReceipt("Avval sotuv chekini belgilang: qaytarish cheki undan keyin chiqadi.");
        }
        $refund = $receipt->subject_type === PosRefund::FISCAL_SUBJECT && $subject !== null ? PosRefund::find($subject) : null;

        return $this->record($receipt->toDocument(), $refund->created_at ?? $receipt->sold_at ?? $receipt->created_at, $data, $by, $applied);
    }

    /**
     * What the audit line and the admin's entry say of a mark; the photo only as "there is one".
     *
     * @return array<string, mixed>
     */
    public static function auditMeta(FiscalReceipt $receipt): array
    {
        $mark = FiscalManualMark::where('receipt_uuid', $receipt->uuid)->firstOrFail();

        return array_filter([
            'receipt' => $receipt->uuid,
            'terminal' => $mark->terminal,
            'number' => $mark->number,
            'issued_at' => $mark->issued_at,
            'amount' => Money::of($receipt->total)->toString(),
            'reason' => $mark->reason,
            'approved_by' => $mark->approved_by,
            'photo' => $mark->photo_path !== null,
            // Our own receipt may be with its provider too: the person was told and went on
            'may_be_registered' => $mark->may_be_registered,
            'previous_driver' => $mark->previous_driver,
            'previous_error' => $mark->previous_error !== null ? mb_substr($mark->previous_error, 0, 200) : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * Where the photo of the paper receipt is; null when the mark has none (or its file is gone).
     */
    public function photoOf(FiscalReceipt $receipt): ?string
    {
        $path = FiscalManualMark::where('store_id', $receipt->store_id)->where('receipt_uuid', $receipt->uuid)->value('photo_path');

        return is_string($path) && self::disk()->exists($path) ? $path : null;
    }

    /**
     * That photo, to show. At most 10 MB (ManualMarkRules), so in one piece.
     */
    public function photo(string $path): Response
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return response((string) self::disk()->get($path), 200, [
            'Content-Type' => self::contentType($extension),
            'Content-Disposition' => 'inline; filename="chek.' . $extension . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function contentType(string $extension): string
    {
        return self::PHOTO_TYPES[$extension] ?? 'application/octet-stream';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function record(FiscalDocument $document, ?DateTimeInterface $notBefore, array $data, ManualMarkedBy $by, ?Closure $applied): FiscalReceipt
    {
        $photo = ($data['photo'] ?? null) instanceof UploadedFile ? $data['photo'] : null;
        $path = $photo !== null ? self::pathFor($photo) : null;
        $sign = trim((string) ($data['sign'] ?? ''));
        $mark = new ManualReceiptMark(
            terminal: (string) $data['terminal'],
            number: (string) $data['number'],
            issuedAt: CarbonImmutable::parse((string) $data['issued_at']),
            amount: Money::of((string) $data['amount']),
            reason: trim((string) $data['reason']),
            sign: $sign !== '' ? $sign : null,
            photoPath: $path,
            notBefore: $notBefore,
            markedBy: $by->user !== null ? (int) $by->user->id : null,
            approvedBy: $by->approvedBy,
            adminId: $by->admin !== null ? (int) $by->admin->id : null,
            mayBeRegisteredConfirmed: (bool) ($data['confirm_may_be_registered'] ?? false),
        );
        $before = FiscalReceipt::where('store_id', $document->storeId)->where('idempotency_key', $document->idempotencyKey)->first(['id', 'status', 'driver', 'created_at']);

        $written = false;
        try {
            $receipt = $this->fiscal->recordManual($document, $mark, function (FiscalReceipt $receipt, bool $new) use ($by, $applied, $before, $photo, $path, &$written) {
                if ($new) {
                    if ($by->approve !== null) {
                        ($by->approve)();
                    }
                    // The admin's own entry is written for every admin request (RecordAdminAudit)
                    if ($by->admin === null) {
                        $this->auditLine($receipt, $before, $by);
                    }
                }
                if ($applied !== null) {
                    $applied();
                }
                // The last thing before the commit: a mark that is refused for any reason has no file
                if ($new && $photo !== null && $path !== null) {
                    $written = true;
                    if (self::disk()->putFileAs(dirname($path), $photo, basename($path)) === false) {
                        throw new PosActionException('photo_failed', "Chek rasmini saqlab bo'lmadi. Qayta urinib ko'ring yoki rasmsiz yuboring.", 500);
                    }
                }
            });
        } catch (Throwable $e) {
            if ($written && $path !== null) {
                $this->dropUnusedPhoto($path);
            }
            if ($e instanceof FiscalException && $e->reason === FiscalException::ALREADY_ISSUED) {
                // Registered by the provider after all (found now, or by an attempt of this moment): the sale is done
                $held = FiscalReceipt::where('store_id', $document->storeId)->where('idempotency_key', $document->idempotencyKey)->first();
                if ($held !== null) {
                    $this->finish($held, $by);
                }
            }

            throw $e;
        }
        $this->finish($receipt, $by);

        return $receipt;
    }

    /**
     * The bill is paid and the order closed by the listener of fiscal.receipt_updated; here only when it could not
     * (it never throws) or the receipt was issued before and the bill was left behind. The mark is committed: what fails
     * here is not its failure (the till's retry and the shift's close finish the bill too).
     */
    private function finish(FiscalReceipt $receipt, ManualMarkedBy $by): void
    {
        try {
            $this->settle($receipt, $by);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function settle(FiscalReceipt $receipt, ManualMarkedBy $by): void
    {
        if ($receipt->status !== FiscalReceiptStatus::ISSUED || $receipt->subject_id === null) {
            return;
        }
        if ($receipt->subject_type === OrderBill::FISCAL_SUBJECT) {
            $bill = OrderBill::find($receipt->subject_id);
            // Of a bill that is over only the refunds that waited for this receipt go on
            if ($bill !== null) {
                $this->fiscalizer->apply($bill, $receipt->uuid, FiscalReceiptStatus::ISSUED->value, null, $by->user);
            }
        } elseif ($receipt->subject_type === PosRefund::FISCAL_SUBJECT) {
            $refund = PosRefund::find($receipt->subject_id);
            if ($refund !== null && $refund->getAttribute('fiscal_status') !== FiscalReceiptStatus::ISSUED->value) {
                $this->fiscalizer->applyRefund($refund, $receipt->uuid, FiscalReceiptStatus::ISSUED->value);
            }
        }
    }

    private function auditLine(FiscalReceipt $receipt, ?FiscalReceipt $before, ManualMarkedBy $by): void
    {
        $bill = $receipt->subject_type === OrderBill::FISCAL_SUBJECT && $receipt->subject_id !== null ? OrderBill::find($receipt->subject_id) : null;
        // In the order's own history, as every change of its bills and payments
        $order = $bill !== null ? Order::find($bill->order_id) : null;

        $this->audit->record(
            ApprovalAction::FISCAL_MANUAL_MARK->value,
            $order ?? $receipt,
            ['status' => $before?->status->value, 'driver' => $before?->driver],
            ['status' => $receipt->status->value, 'driver' => $receipt->driver],
            ($bill !== null ? ['bill' => $bill->uuid] : []) + self::auditMeta($receipt),
            ['actor' => $by->user, 'device' => $by->device, 'store_id' => (int) $receipt->store_id, 'branch_id' => $receipt->branch_id !== null ? (int) $receipt->branch_id : null],
        );
    }

    /**
     * The transaction failed after the file was written. Not when it was committed all the same (something after the
     * commit threw): the mark is there and names the file.
     */
    private function dropUnusedPhoto(string $path): void
    {
        try {
            if (!FiscalManualMark::where('photo_path', $path)->exists()) {
                self::disk()->delete($path);
            }
        } catch (Throwable $e) {
            // Better a file nobody names than a mark whose photo is gone
            report($e);
        }
    }

    private static function pathFor(UploadedFile $photo): string
    {
        $extension = strtolower($photo->guessExtension() ?: $photo->getClientOriginalExtension());

        return self::PHOTO_DIRECTORY . '/' . now()->format('Y/m') . '/' . Str::uuid()->toString() . '.' . (isset(self::PHOTO_TYPES[$extension]) ? $extension : 'jpg');
    }

    /**
     * The private disk of uploaded documents (App\Services\Finance\Adjustments\AdjustmentService::disk): never public.
     */
    private static function disk(): Filesystem
    {
        return Storage::disk((string) config('finance.adjustments.disk', 'local'));
    }
}
