<?php

namespace App\Domain\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalReceiptLock;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Enums\PaymentStatus;
use App\Models\FiscalReceipt;
use App\Models\OfdMarketplaceReceipt;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\Fiscal\OnlineFiscalRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Wave F step D (design 5.5): "Qayta tuzib yuborish" — the sale receipt of an `ofd_marketplace` payment built again
 * from the order, after the store fixed what made it impossible (an MXIK code, a package code, the TIN).
 *
 * A retry ("Qayta yuborish") sends the receipt as it was written: the lines stored on it. That cannot help a receipt
 * the OFD refused for its content (code 30: a wrong MXIK), and there is nothing to retry when the receipt could not
 * be written at all (payload.fiscal.status `blocked`). Building again reads the order as it is now:
 *  - nothing was written yet: the receipt is written under the payment's own key (`ofd:{paymentId}:sale`);
 *  - the receipts written so far all failed: a new one under `ofd:{paymentId}:sale:r{n}`.
 *
 * One sale — one receipt. A new receipt is built ONLY when the OFD cannot hold any number of the earlier ones:
 * every earlier receipt of the payment is `failed`, and each of its journal rows is closed (`rejected` by the OFD
 * for good, or `replaced` before anything was sent) and the OFD cannot hold its number (neither `uncertain` nor
 * `may_be_registered`: a refusal that followed an unanswered send does not clear the doubt). An accepted row, a row
 * the OFD may hold or a row still open refuses the rebuild, whoever asks. The earlier receipts are read under
 * their row locks, so a "Qayta yuborish" of one of them at the same moment waits and then finds itself superseded.
 *
 * Once a later receipt exists, an earlier one is never sent again (supersededBy(), asked by the gateway before every
 * send) and no longer moves the payment's state (OfdMarketplaceOrders::syncPayment).
 *
 * Nothing here is on the path of a payment or a refund: only the RIZQIM team's screen calls it.
 */
class OfdSaleRebuild
{
    public const REFUSED_NOT_OFD = 'not_ofd_order';

    public const REFUSED_NOT_PAID = 'not_paid';

    public const REFUSED_ISSUED = 'already_issued';

    public const REFUSED_IN_PROGRESS = 'in_progress';

    public const REFUSED_MAY_BE_REGISTERED = 'may_be_registered';

    public const REFUSED_NUMBER_OPEN = 'number_open';

    public const REFUSED_BLOCKED = 'still_blocked';

    public const REFUSED_NOT_WRITTEN = 'not_written';

    public function __construct(private readonly OfdMarketplaceOrders $orders) {}

    /**
     * Why the sale receipt of $payment cannot be built again right now: [code, Uzbek text], or null when it can.
     * Reads only; rebuild() asks again under the locks.
     *
     * @return array{0: string, 1: string}|null
     */
    public function refusal(Payment $payment): ?array
    {
        return $this->check($payment, $this->receiptsOf($payment)->get());
    }

    /**
     * Builds the sale receipt of $payment again from its order and asks the OFD (after the commit, as every receipt).
     *
     * @return array{receipt: FiscalReceipt|null, refused: array{0: string, 1: string}|null, problems: list<string>}
     *                                                                                                              `receipt` on success; else `refused` says why (`problems`: what still blocks the order's receipt)
     */
    public function rebuild(Payment $payment): array
    {
        return DB::transaction(function () use ($payment) {
            // One rebuild of a payment at a time
            FiscalReceiptLock::acquire((int) $payment->store_id, 'ofd-rebuild:' . $payment->id);

            $payment = Payment::with('order.store')->where('store_id', $payment->store_id)->whereKey($payment->id)->first() ?? $payment;
            // The earlier receipts stay as they are until this commits: a retry of one of them waits here
            $earlier = $this->receiptsOf($payment)->lockForUpdate()->get();
            $refused = $this->check($payment, $earlier);
            if ($refused !== null) {
                return ['receipt' => null, 'refused' => $refused, 'problems' => []];
            }

            $attempt = $earlier->isEmpty() ? 0 : $earlier->map(fn (FiscalReceipt $receipt) => self::attemptOf($receipt->idempotency_key))->max() + 1;
            $receipt = $this->orders->issueSale($payment, $attempt);
            if ($receipt !== null) {
                return ['receipt' => $receipt, 'refused' => null, 'problems' => []];
            }

            $fresh = $payment->fresh() ?? $payment;
            $fiscal = (array) (($fresh->payload ?? [])['fiscal'] ?? []);
            $problems = array_values(array_filter((array) ($fiscal['problems'] ?? []), 'is_string'));

            return ($fiscal['status'] ?? null) === OnlineFiscalRecorder::STATUS_BLOCKED
                ? ['receipt' => null, 'refused' => [self::REFUSED_BLOCKED, "Chekni hali ham tuzib bo'lmaydi: ovqatxona ma'lumotlari to'liq emas."], 'problems' => $problems]
                : ['receipt' => null, 'refused' => [self::REFUSED_NOT_WRITTEN, "Chek yozilmadi: buyurtmada boshqa chek bor yoki chek hujjati tekshiruvdan o'tmadi (jurnalga qarang)."], 'problems' => $problems];
        });
    }

    /**
     * Whether a later sale receipt was built for the same payment: $receipt must never be sent again.
     */
    public static function supersededBy(FiscalReceipt $receipt): ?FiscalReceipt
    {
        if ($receipt->driver !== OfdMarketplace::DRIVER || $receipt->type !== FiscalReceiptType::SALE || $receipt->subject_type !== 'order' || $receipt->subject_id === null) {
            return null;
        }
        $paymentId = OfdMarketplaceOrders::paymentIdOf((string) $receipt->idempotency_key);
        if ($paymentId === null) {
            return null;
        }
        $own = self::attemptOf((string) $receipt->idempotency_key);

        return FiscalReceipt::query()
            ->where('store_id', $receipt->store_id)
            ->forSubject('order', (int) $receipt->subject_id)
            ->where('type', FiscalReceiptType::SALE->value)
            ->where('driver', OfdMarketplace::DRIVER)
            ->where('idempotency_key', 'like', OfdMarketplaceOrders::saleKey($paymentId) . ':r%')
            // A receipt is never older than the one it replaces (fiscal_receipts is partitioned by month)
            ->when($receipt->created_at !== null, fn (Builder $query) => $query->where('created_at', '>=', $receipt->created_at->copy()->subDay()))
            ->orderBy('id')
            ->get()
            ->first(fn (FiscalReceipt $other) => OfdMarketplaceOrders::paymentIdOf((string) $other->idempotency_key) === $paymentId
                && self::attemptOf((string) $other->idempotency_key) > $own);
    }

    /**
     * 0 for the payment's first receipt (`ofd:{id}:sale`), n for `ofd:{id}:sale:r{n}`.
     */
    public static function attemptOf(string $idempotencyKey): int
    {
        return preg_match('/^ofd:\d+:sale:r(\d{1,6})$/', $idempotencyKey, $match) === 1 ? (int) $match[1] : 0;
    }

    /**
     * @param  Collection<int, FiscalReceipt>  $earlier  our sale receipts of the payment
     * @return array{0: string, 1: string}|null
     */
    private function check(Payment $payment, Collection $earlier): ?array
    {
        $order = $payment->order;
        if (!$order instanceof Order || !MarketplaceFiscalRoute::isOfd($order) || (int) $order->store_id !== (int) $payment->store_id) {
            return [self::REFUSED_NOT_OFD, 'Bu buyurtmaning chekini RIZQIM chiqarmaydi (yo\'li OFD marketpleys emas).'];
        }
        if ($payment->paid_at === null || $payment->status !== PaymentStatus::PAID) {
            return [self::REFUSED_NOT_PAID, "To'lov to'langan holatda emas: sotuv cheki qayta tuzilmaydi."];
        }

        foreach ($earlier as $receipt) {
            if ($receipt->status === FiscalReceiptStatus::ISSUED) {
                return [self::REFUSED_ISSUED, "Bu to'lovning cheki allaqachon ro'yxatdan o'tgan."];
            }
            if ($receipt->status !== FiscalReceiptStatus::FAILED) {
                return [self::REFUSED_IN_PROGRESS, "Chek hozir yuborilmoqda (kutilmoqda): avval natijasini kuting yoki «Qayta yuborish»ni bosing."];
            }
        }
        if ($earlier->isEmpty()) {
            return null;
        }

        $rows = OfdMarketplaceReceipt::where('store_id', $payment->store_id)
            ->whereIn('fiscal_receipt_uuid', $earlier->pluck('uuid')->all())
            ->orderBy('id')
            ->get(['id', 'terminal_id', 'receipt_seq', 'status', 'uncertain', 'may_be_registered']);
        foreach ($rows as $row) {
            $number = "VFM {$row->terminal_id}, chek raqami {$row->receipt_seq}";
            if ($row->status === OfdMarketplaceReceipt::ACCEPTED) {
                return [self::REFUSED_ISSUED, "OFD bu chekni qabul qilgan ({$number}): ikkinchi chek chiqarilmaydi."];
            }
            if ($row->mayHoldNumber()) {
                return [self::REFUSED_MAY_BE_REGISTERED, "Chek OFD'da ro'yxatdan o'tgan bo'lishi mumkin ({$number}): avval OFD/soliq kabinetida tekshiring. Yangi chek tuzilmaydi (ikki marta chek xavfi)."];
            }
            if (!in_array($row->status, [OfdMarketplaceReceipt::REJECTED, OfdMarketplaceReceipt::REPLACED], true)) {
                return [self::REFUSED_NUMBER_OPEN, "Chek raqami hali yopilmagan ({$number}): OFD uni uzil-kesil rad etmagan. «Qayta yuborish»ni ishlating."];
            }
        }

        return null;
    }

    /**
     * Our sale receipts of the payment (its own key and every rebuilt one), oldest first.
     *
     * @return Builder<FiscalReceipt>
     */
    private function receiptsOf(Payment $payment): Builder
    {
        $key = OfdMarketplaceOrders::saleKey((int) $payment->id);

        return FiscalReceipt::query()
            ->where('store_id', $payment->store_id)
            ->forSubject('order', (int) $payment->order_id)
            ->where('type', FiscalReceiptType::SALE->value)
            ->where('driver', OfdMarketplace::DRIVER)
            ->where(fn (Builder $query) => $query->where('idempotency_key', $key)->orWhere('idempotency_key', 'like', $key . ':r%'))
            ->when($payment->created_at !== null, fn (Builder $query) => $query->where('created_at', '>=', $payment->created_at->copy()->subDay()))
            ->orderBy('id');
    }
}
