<?php

namespace App\Domain\Pos\Billing;

use App\Models\FiscalReceipt;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Review L (LH 3): sale receipts of the till whose payment type was put right after they were registered
 * (PaymentTenderService). The fiscal layer cannot correct a registered receipt, so the accountant decides: each is
 * marked in the owner's list of receipts with what it says and what was really paid.
 */
final class ReceiptTenderMarks
{
    public const MARK = 'array{payment_uuid: string, registered: string, paid: string, amount: string}';

    private const DIFFERS = "payments.payload->'fiscal_tender'->>'tender' is not null and payments.payload->'fiscal_tender'->>'tender' <> payments.provider";

    /**
     * @param  iterable<FiscalReceipt>  $receipts
     * @return array<int, list<array{payment_uuid: string, registered: string, paid: string, amount: string}>>  by receipt id
     */
    public static function of(iterable $receipts): array
    {
        $bills = [];
        foreach ($receipts as $receipt) {
            if ($receipt->subject_type === OrderBill::FISCAL_SUBJECT && $receipt->type->value === 'sale') {
                $bills[(int) $receipt->subject_id] = (int) $receipt->id;
            }
        }
        $marks = [];
        if ($bills !== []) {
            foreach (Payment::whereIn('bill_id', array_keys($bills))->whereRaw(self::DIFFERS)->orderBy('id')->get() as $payment) {
                $marks[$bills[(int) $payment->bill_id]][] = [
                    'payment_uuid' => (string) $payment->uuid,
                    'registered' => (string) PaymentTenderService::registeredAs($payment),
                    'paid' => (string) $payment->provider,
                    'amount' => Money::of($payment->amount)->toString(),
                ];
            }
        }

        return $marks;
    }

    /**
     * Only the marked receipts.
     *
     * @param  Builder<FiscalReceipt>  $query
     */
    public static function only(Builder $query): void
    {
        $query->where('fiscal_receipts.subject_type', OrderBill::FISCAL_SUBJECT)->where('fiscal_receipts.type', 'sale')
            ->whereExists(fn (\Illuminate\Database\Query\Builder $payments) => $payments->from('payments')->selectRaw('1')
                ->whereColumn('payments.bill_id', 'fiscal_receipts.subject_id')->whereRaw(self::DIFFERS));
    }
}
