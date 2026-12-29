<?php

namespace App\Services\Admin\Orders;

use App\Domain\Pos\Billing\TillMoney;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\RefundNotices;
use App\Services\Payment\StoreOwnRefund;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Review finding 5: "Ovqatxona pulni qaytardi" — one platform member (admin.orders.refund_approve) records that the
 * store gave the customer back money RIZQIM never held (StoreOwnRefund): from its own provider account, for providers
 * that send no refund confirmation (Click, Uzum, Paynet; Paylov once its cancel failed for good), or, L wave, in cash
 * (which the store's till or its own mark records too: StoreCashRefunds). It marks each such payment done by hand
 * (StoreOwnRefund::markReturned, the sum once; the payment's own status stays what the provider reported), which turns the customer's "the restaurant refunds it" into "refunded" and clears the instruction on the
 * admin card and the partner order detail. It never touches the ledger or the commission: those were decided by the
 * two-person flow that approved the refund. Money RIZQIM collected (`refund_by` null) is marked the same way: RIZQIM gave it back from its
 * provider cabinet, which sends no confirmation either. Idempotent; refused for a POS order and for an order whose
 * refund was not decided. Money of the store's own account has no store-side action: only the member who checked it says it.
 * The customer hears that the money was given back, and what to do when it was not (RefundNotices); settledEarlier marks a
 * list of old ones without that message.
 */
final class StoreOwnRefundReturned
{
    public function __construct(private readonly RefundNotices $notices) {}

    /** The audit action of settledEarlier(), one line an order */
    public const SETTLED_EARLIER = 'admin.orders.store_own_refund.settled_earlier';

    /**
     * L review, D4: several refunds that were given back long ago, marked at once without a word to the customers. Each order
     * by itself, its mark and its line of the audit log in one transaction; one that owes another sum than the member saw,
     * or cannot be marked, is left as it is.
     *
     * @param  list<array{uuid: string, amount: string}>  $orders
     * @param  array{ip: string|null, user_agent: string}  $client
     * @return array{marked: list<string>, skipped: list<array{uuid: string, reason: string}>, amount: string}
     */
    public function settledEarlier(array $orders, User $member, string $reason, array $client): array
    {
        $found = Order::query()->whereIn('uuid', array_column($orders, 'uuid'))->get()->keyBy('uuid');
        [$marked, $skipped, $total] = [[], [], Money::zero()];
        foreach ($orders as $seen) {
            $order = $found->get($seen['uuid']);
            if ($order === null) {
                $skipped[] = ['uuid' => $seen['uuid'], 'reason' => 'not_found'];

                continue;
            }
            try {
                $result = DB::transaction(function () use ($order, $member, $seen, $reason, $client): array {
                    $result = $this->record($order, $member, Money::of($seen['amount']));
                    if (!$result['replayed']) {
                        app(AuditLogger::class)->record(self::SETTLED_EARLIER, $order, [], [], [
                            'short_code' => $order->short_code,
                            'payment_ids' => $result['payment_ids'],
                            'refund_by' => $result['refund_by'],
                            'amount' => $result['amount'],
                            'customer_not_told' => true,
                            'reason' => $reason,
                        ], ['actor' => $member, 'device' => null, 'store_id' => (int) $order->store_id, 'branch_id' => null, ...$client]);
                    }

                    return $result;
                });
            } catch (AdminOrderException $e) {
                $skipped[] = ['uuid' => $seen['uuid'], 'reason' => $e->reason];

                continue;
            }
            if ($result['replayed']) {
                $skipped[] = ['uuid' => $seen['uuid'], 'reason' => 'already'];

                continue;
            }
            $marked[] = $seen['uuid'];
            $total = $total->plus(Money::of($result['amount']));
        }

        return ['marked' => $marked, 'skipped' => $skipped, 'amount' => $total->toString()];
    }

    /**
     * @return array{payment_ids: list<int>, refund_by: string|null, amount: string, replayed: bool} `amount`: what this mark recorded
     *
     * @throws AdminOrderException
     */
    public function mark(Order $order, User $member): array
    {
        $result = $this->record($order, $member);
        if (!$result['replayed']) {
            $this->notices->returned($order, Money::of($result['amount']), $result['refund_by']);
        }

        return $result;
    }

    /**
     * @param  Money|null  $expected  what the member saw as owed; another sum now is refused (`amount_changed`)
     * @return array{payment_ids: list<int>, refund_by: string|null, amount: string, replayed: bool}
     *
     * @throws AdminOrderException
     */
    private function record(Order $order, User $member, ?Money $expected = null): array
    {
        return DB::transaction(function () use ($order, $member, $expected): array {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $payments = Payment::where('order_id', $order->id)->orderBy('id')->lockForUpdate()->get();
            $markable = StoreOwnRefund::markable($order, $payments);

            if ($markable['reason'] === 'already') {
                return ['payment_ids' => [], 'refund_by' => StoreOwnRefund::of($order, $payments), 'amount' => '0.00', 'replayed' => true];
            }
            if ($markable['reason'] === 'not_store_own_refund') {
                throw new AdminOrderException(
                    "Bu kassa buyurtmasi: uning puli ovqatxona kassasidagi qaytarish bilan qaytariladi.",
                    'not_store_own_refund',
                    422,
                );
            }
            if ($markable['reason'] === TillMoney::REASON) {
                // Of an order that stands and has no refund decided: what the till holds of it
                [$due, $held] = [TillMoney::due($order, $payments), TillMoney::on($order)];
                $sum = ($due->isPositive() ? 'Qaytariladigan summa: ' : 'Kassadagi summa: ') . number_format(($due->isPositive() ? $due : $held)->toFloat(), 0, '.', ' ') . " so'm.";
                throw new AdminOrderException(
                    TillMoney::GIVEN_BACK_BY . " {$sum} Ovqatxonaga ayting: kassada #{$order->short_code} buyurtmasini raqami bilan topib, «Pulni qaytarish»ni bossin.",
                    TillMoney::REASON,
                    422,
                    ['amount' => ($due->isPositive() ? $due : $held)->toString()],
                );
            }
            if ($markable['reason'] !== null) {
                throw new AdminOrderException(
                    "Bu buyurtma uchun tasdiqlangan qaytarish yo'q: avval qaytarish so'rovi tasdiqlanishi kerak.",
                    'no_approved_refund',
                    422,
                );
            }

            $left = Money::sum(...array_map(fn (Payment $payment) => StoreOwnRefund::leftByHand($payment), $markable['payments']));
            if ($expected !== null && !$left->equals($expected)) {
                throw new AdminOrderException("Bu buyurtma bo'yicha qaytariladigan summa o'zgargan: ro'yxatni yangilang.", 'amount_changed', 409);
            }

            $amount = Money::sum(...array_map(fn (Payment $payment) => StoreOwnRefund::markReturned($payment, (int) $member->id, 'platform'), $markable['payments']));

            return [
                'payment_ids' => array_map(fn (Payment $payment) => (int) $payment->id, $markable['payments']),
                'refund_by' => StoreOwnRefund::refundBy($order, $markable['payments'][0]),
                'amount' => $amount->toString(),
                'replayed' => false,
            ];
        });
    }
}
