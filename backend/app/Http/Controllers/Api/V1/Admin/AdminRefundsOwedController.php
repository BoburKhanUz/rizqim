<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminRules;
use App\Models\Order;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\Orders\OwedRefunds;
use App\Services\Admin\Orders\StoreOwnRefundReturned;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * L review, D4: the marketplace orders whose money has to go back by hand and was not written down as returned (the ones
 * "Bugun" counts as `refund_owed`), and one mark for several of them that were given back long ago.
 */
#[Group('Admin')]
class AdminRefundsOwedController extends AdminController
{
    /**
     * Refunds not given back yet
     *
     * The orders whose money has to be returned by hand (by RIZQIM: `refund_by` null; by the store: `store_own_account`,
     * `store_cash`), the oldest first, with the sum still owed and since when. `count` is all of them; cursor pages
     * (`per_page` 1–100, default 100). Nothing of the customer is shown.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<array{uuid: string, short_code: string|null, status: string, status_label: string, payment_method: string|null, store: array{id: int, name: string}|null, amount: string, refund_by: string|null, since: string|null, created_at: string|null}>, count: int, next_cursor: string|null}}')]
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'per_page' => 'nullable|integer|min:1|max:100',
            'cursor' => 'nullable|string|max:500',
        ], UzValidation::messages());

        return $this->success(OwedRefunds::page((int) ($data['per_page'] ?? 100)));
    }

    /**
     * Mark several refunds as given back earlier
     *
     * For money that went back before it could be written down here: each order's refund is marked done as
     * POST /admin/orders/{uuid}/store-own-refund/returned does it, but NO customer is told (they got their money long ago).
     * A refund made today is marked on its order's card, which tells the customer. Up to 100 orders, each with the `amount`
     * the member saw as owed: an order that owes another sum now is left as it is. `reason` is required; every marked order
     * has its own line in the audit log. `skipped` names the orders left as they are: `already`, `amount_changed`,
     * `no_approved_refund`, `not_store_own_refund`, `till_money` (a till took it and gives it back) or `not_found`. Send an Idempotency-Key; marking again changes nothing.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{marked: list<string>, skipped: list<array{uuid: string, reason: string}>, amount: string}}')]
    public function settledEarlier(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reason' => AdminRules::reason(),
            'orders' => 'required|array|list|min:1|max:100',
            'orders.*.uuid' => 'required|uuid|distinct',
            'orders.*.amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
        ], UzValidation::messages());

        $result = app(StoreOwnRefundReturned::class)->settledEarlier($data['orders'], $this->member($request), $data['reason'], [
            'ip' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);
        // Written order by order, with the mark itself
        AdminAudit::for($request)->skip();

        $message = $result['marked'] === [] ? "Hech bir buyurtma belgilanmadi: ro'yxatni yangilang."
            : 'Belgilandi: ' . count($result['marked']) . ' ta buyurtma puli avval qaytarilgan. Mijozlarga xabar yuborilmadi.'
                . ($result['skipped'] !== [] ? ' ' . count($result['skipped']) . " tasi belgilanmadi: ro'yxatni yangilang." : '');

        return $this->success($result, $message);
    }
}
