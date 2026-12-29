<?php

namespace App\Http\Controllers\Api\V1\PosBilling;

use App\Enums\Permission;
use App\Models\Order;
use App\Services\Payment\StoreCashRefunds;
use App\Support\Money;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * L wave: the cash of marketplace orders that the store gives back to the customer from the drawer of an open shift
 * (App\Services\Payment\StoreCashRefunds). Online only; the till's own bills are refunded by POST /pos/refunds, and nothing
 * of the till's work asks for these.
 */
#[Group('POS: billing', "Kassa: schyot, bo'lish, to'lov, qaytarish, smena, X/Z va menejer tasdig'i (P3-18).")]
#[HeaderParameter('Idempotency-Key', description: "Required on every change: a new UUID per action, the same one when retrying it (428 without).", type: 'string')]
class PosOrderRefundController extends PosBillingController
{
    /**
     * Cash to give back to customers
     *
     * The marketplace orders of the caller's branches paid in cash whose refund was decided and whose money was not given
     * back yet, the longest waiting first (at most 100). `amount`: what the customer gets now. `customer_name` only for
     * orders.manage. `bill_refund: true`: a till took the order's money (an online pickup paid at the till, cancelled since):
     * it is given back on the order's bill (POST /pos/refunds, today's shift), `pay` answers 409 `till_money` for it; no key
     * otherwise. Needs pos.cash_in_out, pos.open_shift or pos.close_shift.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: list<array{order_uuid: string, short_code: string|null, amount: string, order_total: string, order_type: string, customer_name: string|null, decided_at: string|null, bill_refund?: bool}>}')]
    public function index(Request $request): JsonResponse
    {
        $user = $this->staff($request);
        $rows = app(StoreCashRefunds::class)->owed((int) $user->store_id, $this->scope->branchIds($user));

        return $this->success(array_map(fn (array $row) => [
            'order_uuid' => (string) $row['order']->uuid,
            'short_code' => $row['order']->short_code,
            'amount' => $row['amount']->toString(),
            'order_total' => (string) $row['order']->total_price,
            'order_type' => $row['order']->order_type->value,
            'customer_name' => $this->permissions->allows($user, Permission::ORDERS_MANAGE, $row['order']) ? $row['order']->user?->name : null,
            'decided_at' => $row['decided_at'],
        ] + ($row['bill'] ? ['bill_refund' => true] : []), $rows));
    }

    /**
     * Give an order's cash back
     *
     * `amount` (the sum the list showed) leaves the drawer of the open shift `shift_uuid` as one `cash_out` movement of the
     * category `order_refund` with the order's number, and the refund is recorded as given back; the customer is told. 409
     * `amount_changed` (`amount`: the sum now), `already_returned`, `nothing_to_return`, `not_enough_cash` (`expected_cash`),
     * `shift_closed`, `till_money` (the money is given back on the order's bill); 404 for another store's or branch's order or shift. Needs pos.cash_in_out, or a manager's
     * `approval_token` for it (403 `approval_required`).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{order_uuid: string, amount: string}}')]
    #[ApiDocResponse(409, 'amount_changed, already_returned, nothing_to_return, not_enough_cash, shift_closed, till_money (data.reason)', type: 'array{success: false, message: string, data: array{reason: string, amount?: string, expected_cash?: string}}')]
    public function pay(Request $request, string $uuid): JsonResponse
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        $data = $request->validate([
            'shift_uuid' => 'required|uuid',
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'approval_token' => 'nullable|string|max:100',
        ]);
        $shift = $this->shift($user, (string) $data['shift_uuid']);
        $order = Str::isUuid($uuid) ? Order::where('uuid', $uuid)->where('store_id', $user->store_id)->first() : null;
        // The drawer pays for its own branch; an order without a branch is the whole store's
        if ($order === null || ($order->branch_id !== null && (int) $order->branch_id !== (int) $shift->branch_id)) {
            throw new HttpResponseException($this->error('Buyurtma topilmadi yoki sizning filialingizga tegishli emas.', [], 404));
        }

        $paid = app(StoreCashRefunds::class)->payFromTill($order, $shift, Money::of((string) $data['amount']), $user, $this->terminal($user), $data['approval_token'] ?? null, $this->applied($request));

        return $this->success(['order_uuid' => (string) $order->uuid, 'amount' => $paid->toString()], 'Pul mijozga qaytarildi.');
    }
}
