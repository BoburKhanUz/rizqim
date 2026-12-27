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
     * order that can still be paid, `payment_url` and `payment_expires_at` (`placed` alone: the order was placed and is
     * with another account now); or `in_progress`: nothing is known yet, ask again shortly.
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

        $placed = $this->placedBy($user, $attempt);
        if ($placed === null) {
            // At work, or past the limit of questions (IdempotencyService::attemptOf). (Or the release before
            // resource_id placed an order nobody can name: "nothing was placed" would be wrong)
            return $this->success(['state' => 'in_progress']);
        }

        $order = Order::withTrashed()->where('user_id', $user->id)->where($placed)->first();
        if ($order === null) {
            // Placed, and not this account's any more (joined to another one): 404 would promise that nothing was
            // placed, and the person would order it a second time. The order itself is not theirs to read
            return $this->success(['state' => 'placed']);
        }

        return $this->success([
            'state' => 'placed',
            'order_uuid' => $order->uuid,
            'order_number' => $order->short_code,
            'status' => $order->status->value,
        ] + $this->payment($order));
    }

    /**
     * The order the attempt placed: by the id kept with its key, else (a key of the release before) by its answer or
     * its time. Null: not known.
     *
     * @return array<string, int|string>|null
     */
    private function placedBy(User $user, IdempotencyKey $attempt): ?array
    {
        if ($attempt->resource_id !== null) {
            return ['id' => $attempt->resource_id];
        }

        $uuid = data_get(json_decode((string) $attempt->response_body, true), 'data.order_uuid');

        if (is_string($uuid)) {
            return ['uuid' => $uuid];
        }

        $id = $this->onlyOrderOfItsTime($user, $attempt);

        return $id === null ? null : ['id' => $id];
    }

    /**
     * A key the release before resource_id marked used (no lock, no answer): its order was created after the key's
     * claim and before that mark, the two times of the row. The order is certain only when the person has no other one
     * between them, and that one is no other key's. (Such keys are gone a day after the column came.)
     */
    private function onlyOrderOfItsTime(User $user, IdempotencyKey $attempt): ?int
    {
        if (!$attempt->exists || $attempt->locked_until !== null || $attempt->response_status !== null) {
            return null;
        }

        $orders = Order::withTrashed()->where('user_id', $user->id)
            ->whereBetween('created_at', [$attempt->created_at, $attempt->updated_at])->limit(2)->get(['id', 'uuid']);
        if ($orders->count() !== 1) {
            return null;
        }

        $order = $orders->sole();
        $anothers = IdempotencyKey::where('scope', $attempt->scope)->where('actor_type', $attempt->actor_type)->where('actor_id', $attempt->actor_id)
            ->whereKeyNot($attempt->id)
            ->where(fn ($query) => $query->where('resource_id', $order->id)->orWhereLike('response_body', "%{$order->uuid}%"))->exists();

        return $anothers ? null : (int) $order->id;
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

        // Written as POST /orders and the payment link write it
        $expiresAt = $link['expires_at']?->toIso8601String();

        return ['payment_url' => $link['payment_url']] + ($expiresAt === null ? [] : ['payment_expires_at' => $expiresAt]);
    }

    private function notFound(): JsonResponse
    {
        return $this->error('Topilmadi.', ['reason' => 'not_found'], 404);
    }
}
