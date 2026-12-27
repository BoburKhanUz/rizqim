<?php

namespace App\Domain\CustomerApp\Orders;

use App\Http\Controllers\Controller;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\User;
use App\Services\Idempotency\IdempotencyService;
use App\Services\Order\PaymentLinkRefusedException;
use App\Services\Order\PaymentLinkService;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 9, C0-S2 (PHASE9 plan 3.3 and 6.2): "what became of my order", asked by both hosts of the client (the app and
 * the Mini App) when the answer of POST /orders was lost.
 */
#[Group('Customer app')]
class CheckoutAttemptController extends Controller
{
    use ApiResponse;

    /** The scope of POST /orders in the idempotency keys (routes/api.php) */
    private const SCOPE = 'orders.store';

    public function __construct(
        protected IdempotencyService $idempotency,
        protected PaymentLinkService $paymentLinks,
    ) {}

    /**
     * Checkout attempt
     *
     * What became of the caller's POST /orders with this Idempotency-Key (asked after a lost answer or a return from
     * the payment page): `state` `placed` with `order_uuid`, `order_number`, `status` (of now) and, for an online
     * order that can still be paid, `payment_url` and `payment_expires_at`; or `in_progress`: ask again shortly.
     * 404 `not_found`: nothing was placed with this key by this caller, and nothing will be: from this answer on
     * POST /orders with the key is a 409 `attempt_abandoned`, also one that was sent before and comes late. The order
     * is sent again with a new key. Keys are known for 24 hours. Works for the Mini App too, whether or not the customer app is switched on.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{state: string, order_uuid?: string, order_number?: string, status?: string, payment_url?: string, payment_expires_at?: string}}')]
    #[ApiDocResponse(404, 'not_found', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function show(Request $request, string $key): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $attempt = $this->idempotency->attemptOf($user, self::SCOPE, $key);
        if ($attempt === null) {
            return $this->notFound();
        }

        $placed = $this->placedBy($attempt);
        if ($placed === null) {
            // At work. (Or the release before resource_id placed the order and died before it stored the answer: which
            // one it was is not known, but "nothing was placed" would be wrong)
            return $this->success(['state' => 'in_progress']);
        }

        $order = Order::withTrashed()->where('user_id', $user->id)->where($placed)->first();
        if ($order === null) {
            return $this->notFound();
        }

        return $this->success([
            'state' => 'placed',
            'order_uuid' => $order->uuid,
            'order_number' => $order->short_code,
            'status' => $order->status->value,
        ] + $this->payment($order));
    }

    /**
     * The order the attempt placed: by the id kept with its key, else (a key of the release before) by its answer.
     *
     * @return array<string, int|string>|null
     */
    private function placedBy(IdempotencyKey $attempt): ?array
    {
        if ($attempt->resource_id !== null) {
            return ['id' => $attempt->resource_id];
        }

        $uuid = data_get(json_decode((string) $attempt->response_body, true), 'data.order_uuid');

        return is_string($uuid) ? ['uuid' => $uuid] : null;
    }

    /**
     * @return array{payment_url?: string, payment_expires_at?: string}
     */
    private function payment(Order $order): array
    {
        try {
            $link = $this->paymentLinks->retryFor($order);
        } catch (PaymentLinkRefusedException) {
            // Not paid online, paid already, cancelled or too late: nothing to pay
            return [];
        }

        $expiresAt = $link['expires_at']?->copy()->utc()->format('Y-m-d\TH:i:s\Z');

        return ['payment_url' => $link['payment_url']] + ($expiresAt === null ? [] : ['payment_expires_at' => $expiresAt]);
    }

    private function notFound(): JsonResponse
    {
        return $this->error('Topilmadi.', ['reason' => 'not_found'], 404);
    }
}
