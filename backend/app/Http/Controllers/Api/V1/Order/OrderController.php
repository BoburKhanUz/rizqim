<?php

namespace App\Http\Controllers\Api\V1\Order;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Traits\ApiResponse;
use App\Actions\Order\CreateOrderAction;
use App\Domain\Courier\Confirmation\HandoverCode;
use App\Domain\CustomerApp\Orders\CheckoutRefusal;
use App\Domain\CustomerApp\Orders\KeshbekHold;
use App\Domain\Delivery\DeliveryUnavailableException;
use App\Domain\Delivery\SelfDelivery;
use App\Enums\CancelReason;
use App\Enums\DeviceType;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Models\Device;
use App\Services\Idempotency\AttemptAbandonedException;
use App\Services\Idempotency\IdempotencyService;
use Illuminate\Support\Facades\DB;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Services\Notifications\NotificationFeedService;
use App\Services\Notifications\OrderAlertService;
use App\Services\Order\CourierListService;
use App\Http\Resources\CustomerOrderResource;
use App\Services\Order\CourierOrderPresenter;
use App\Services\Order\OrderQueryService;
use App\Services\Order\OrderReportService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTotalChangedException;
use App\Services\Order\OrderTransitionException;
use App\Services\Order\PaymentLinkRefusedException;
use App\Services\Order\PaymentLinkService;
use App\Services\Telegram\TelegramMessenger;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Rules\FiniteNumber;

#[Group('Orders', 'Buyurtmalar: mijoz, ega, menejer va kuryer uchun.')]
class OrderController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected CreateOrderAction $createOrderAction,
        protected OrderStatusService $orderStatus,
        protected OrderQueryService $orders,
        protected OrderAlertService $alerts,
        protected PaymentLinkService $paymentLinks,
        protected IdempotencyService $idempotency,
    ) {}

    /**
     * The channel of an order placed through POST /orders (P1-34, docs/MENU.md §7): `mobile` when the access token is
     * bound to a customer mobile app device (POST /auth/telegram or /auth/phone/verify with `device.type =
     * customer_mobile`, docs/AUTH.md), else `telegram` (the Mini App's initData token has no device). With it, for a
     * `mobile` order, the device itself.
     *
     * @return array{channel: OrderChannel, device?: Device}
     */
    private function channelOf(Request $request): array
    {
        // A TransientToken (session, tests) has no device
        $deviceId = data_get($request->user()?->currentAccessToken(), 'device_id');
        $device = $deviceId ? Device::whereKey($deviceId)->whereNull('revoked_at')->first(['id', 'type', 'created_at']) : null;

        return $device?->type === DeviceType::CUSTOMER_MOBILE ? ['channel' => OrderChannel::MOBILE, 'device' => $device] : ['channel' => OrderChannel::TELEGRAM];
    }

    /**
     * List orders
     *
     * The orders the user may see: a customer's own, a courier's deliveries, the store's (owner) or the branch's
     * (manager), newest first, with the relations the apps show. Without `scope`: every order, unpaginated (kept for
     * app versions from before scopes). `scope=active`: the orders still in progress (at most 200; `meta.truncated`
     * says more exist). `scope=history`: finished orders (delivered, canceled, rejected, refunded), keyset-paginated:
     * send `meta.next_cursor` back as `cursor` until it is null.
     *
     * Wave P (receipts): a customer's own orders (the customer role only) also carry `seller` ({legal_name, tin (a
     * 9-digit STIR or null), legal_address, phone, complaint_contact}: the seller when the order was placed, or the
     * store's current details for an older order) and `receipts` (list of {uuid, type: sale|refund, status:
     * ready|pending|unavailable, provider, url, issued_at}; `url` only ever an https ofd.soliq.uz link) and `refund`
     * (owner decision 4: {refund_by: store_own_account, returned: bool} when a refund of money paid into the
     * restaurant's own account was recorded — the restaurant gives it back, `returned` once the provider shows it back
     * or a RIZQIM team member recorded the restaurant's refund — else null). Staff lists (floor staff's own till orders included) do not.
     *
     * Wave X (X8): with a courier's token every order holds only `id`, `uuid`, `short_code`, `status`,
     * `payment_status`, `payment_method`, `order_type`, `type`, `currency`, `total_price`, `delivery_price`, `notes`,
     * `address`, `shipping_address` ({address, latitude, longitude, apartment, floor}), `branch_id`, `courier_id`,
     * `created_at`, `updated_at`, `items` ({id, product_name, variant_name, quantity, unit}; voided lines left out),
     * `user` ({name, phone}) and `branch` ({id, name, address, phone, latitude, longitude}). Once the order is
     * finished (delivered, canceled, rejected, refunded) `user.phone`, `address`, `shipping_address` and `notes` are
     * null. The same shape answers a courier's POST /orders/{uuid}/status and /complete.
     *
     * Wave X round 2 (R4): with a customer's token every order is the `CustomerOrderResource` schema (the answer of
     * POST /orders/{uuid}/cancel): what the order screens show, with `seller`, `receipts` and `refund`; no commission,
     * settlement, staff or till columns and no menu rows behind the lines (`items.*.variant`). With an owner's or a
     * manager's token `user` and `courier` are {id, name, phone} and `manager` is {id, name}, never a whole users row.
     * The documented item type stays `Order` (the owner's and manager's shape): the three role shapes share one route.
     */
    #[QueryParameter('scope', description: 'Omit for the full legacy list.', type: "'active'|'history'")]
    #[QueryParameter('per_page', description: 'Only with `scope=history`: page size, 1-50 (larger values are capped at 50).', type: 'int', default: OrderQueryService::HISTORY_DEFAULT_PER_PAGE)]
    #[QueryParameter('cursor', description: 'Only with `scope=history`: `meta.next_cursor` of the previous page.', type: 'string')]
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        $scope = $request->query('scope');

        // Wave P (receipts): a customer's own orders carry `seller` and `receipts`; staff lists are as they were
        $attach = function (\Illuminate\Support\Collection $orders) use ($user): void {
            if ($this->orders->listsOwnOrders($user)) {
                app(\App\Domain\Receipts\CustomerOrderReceipts::class)->attach($orders);
                // Owner decision 4: a refund the restaurant makes from its own account, until the money is seen back
                \App\Services\Payment\StoreOwnRefund::attachForCustomer($orders);
                \App\Services\Notifications\CustomerRefundWords::attach($orders);
            }
        };

        // Without a scope: the full, unpaginated list that app versions from before scopes still expect
        if ($scope === null) {
            $orders = $this->orders->visibleTo($user);
            $attach($orders);

            return $this->success($this->forRole($user, $orders));
        }

        $invalid = fn (string $field, string $message) => response()->json([
            'success' => false,
            'message' => $message,
            'data' => [],
            'errors' => [$field => [$message]],
        ], 422);

        if ($scope === 'active') {
            $active = $this->orders->activeFor($user);
            $attach($active['orders']);

            return response()->json([
                'success' => true,
                'message' => '',
                'data' => $this->forRole($user, $active['orders']),
                'meta' => ['truncated' => $active['truncated']],
            ]);
        }

        if ($scope !== 'history') {
            return $invalid('scope', "Noto'g'ri scope qiymati. Ruxsat etilgan qiymatlar: active, history.");
        }

        $perPage = $request->query('per_page') ?? (string) OrderQueryService::HISTORY_DEFAULT_PER_PAGE;
        if (!is_string($perPage) || !ctype_digit($perPage) || (int) $perPage < 1) {
            return $invalid('per_page', "per_page musbat butun son bo'lishi kerak.");
        }
        $perPage = min((int) $perPage, OrderQueryService::HISTORY_MAX_PER_PAGE);

        $after = null;
        $cursor = $request->query('cursor');
        if ($cursor !== null) {
            $after = is_string($cursor) ? $this->orders->decodeCursor($cursor) : null;
            if ($after === null) {
                return $invalid('cursor', "Noto'g'ri yoki eskirgan cursor. Ro'yxatni boshidan yuklang.");
            }
        }

        $history = $this->orders->historyFor($user, $perPage, $after);
        $attach($history['orders']);

        return response()->json([
            'success' => true,
            'message' => '',
            'data' => $this->forRole($user, $history['orders']),
            'meta' => ['next_cursor' => $history['next_cursor'], 'per_page' => $perPage],
        ]);
    }

    /**
     * Wave X (X8): the listed orders as this user's role reads them. A courier gets only what the delivery screen
     * shows (CourierOrderPresenter: arrays holding a subset of Order's fields, hence the documented type); every
     * other role gets the orders as before.
     *
     * @param  \Illuminate\Support\Collection<int, Order>  $orders
     * @return \Illuminate\Support\Collection<int, Order>
     */
    private function forRole(\App\Models\User $user, \Illuminate\Support\Collection $orders): \Illuminate\Support\Collection
    {
        // Round 2 (R4): a buyer's own orders are the customer shape (CustomerOrderResource)
        if ($this->orders->listsOwnOrders($user)) {
            /** @var \Illuminate\Support\Collection<int, Order> $shaped */
            $shaped = CustomerOrderResource::list($orders);

            return $shaped;
        }

        if (!CourierOrderPresenter::appliesTo($user)) {
            return $orders;
        }

        /** @var \Illuminate\Support\Collection<int, Order> $shaped */
        $shaped = app(CourierOrderPresenter::class)->list($orders);

        return $shaped;
    }

    /**
     * Mark an order delivered (courier)
     *
     * 403/422 when the order's status or the user's role does not allow it. A courier's answer is the courier
     * shape of GET /orders, already finished: no phone, address, coordinates or comment (wave X, X8).
     *
     * Phase 7 (K1), a store with `courier_app` that hands over by code: the order's courier sends the customer's 4 digits
     * in `code`. 422 `data.reason`: `confirmation_required` (no code sent), `code_invalid` (`data.attempts_left`),
     * `code_locked` (five wrong ones: the store's staff confirm it). Every other store ignores the field.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: Order}')]
    public function complete(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        $order = $this->orders->findVisible($user, $uuid);
        if (!$order) {
            return $this->error('Buyurtma topilmadi yoki sizga biriktirilmagan.', [], 404);
        }

        if (Gate::forUser($user)->denies('complete', $order)) {
            return $this->error('Ruxsat etilmagan.', [], 403);
        }

        // The customer's code is the courier app's: a store without it looks at no body, as before
        $code = null;
        if (Features::enabledInRequest(Features::COURIER_APP, (int) $order->store_id)) {
            /** @var array{code?: string|null} $body */
            $body = $request->validate(['code' => 'nullable|string|max:10']);
            $code = $body['code'] ?? null;
        }

        try {
            $result = app(HandoverCode::class)->complete($order, $user, $code, [
                'notes' => "Order completed/delivered by Courier: {$user->name}",
                'staff_request' => true,
            ]);
        } catch (OrderTransitionException $e) {
            // The three refusals of a code say so to the app (a 422's data stays empty otherwise)
            return in_array($e->reason, ['confirmation_required', 'code_invalid', 'code_locked'], true)
                ? $this->error($e->getMessage(), ['reason' => $e->reason] + $e->data, $e->status)
                : $this->refused($e);
        }

        // Wave X (X8): the courier's answer is the final shape at once (no phone, address or comment any more).
        // Round 2 (R4): staff standing in get the order with its people as {id, name, phone} (OrderQueryService)
        return $this->success(
            CourierOrderPresenter::appliesTo($user) ? app(CourierOrderPresenter::class)->present($result->order) : OrderQueryService::staffAnswer($result->order),
            'Order delivered successfully.'
        );
    }

    /**
     * Place an order (checkout)
     *
     * Prices, stock, the promo code and the delivery fee are checked on the server. `payment_url` is set for online
     * payment methods (Click, Payme, Paylov): open it to pay; the order is cancelled when it stays unpaid (a Paylov payment
     * still being confirmed with Paylov is never cancelled as unpaid). 400 with the reason
     * when the order cannot be placed (store closed, item unavailable, minimum not reached...).
     *
     * P1-21 (docs/MENU.md): `items.*.quantity` may be a fraction for items sold by weight (kg/l, at least
     * `min_quantity`, in `quantity_step` steps); `items.*.modifiers` lists the chosen modifiers as uuids or
     * `{id: uuid, quantity}`; prices always come from the server. 422 when a modifier rule is broken, the item is on
     * the branch's stop-list, its batch is sold out ("tugadi") or it is hidden on the channel. The channel is decided by
     * the server from the sign-in (P1-34): `mobile` for a token of a customer mobile app device, else `telegram`; a
     * `channel` in the body is accepted for older apps but ignored. `type=dine_in` is refused with 422 (hall orders
     * are taken by staff on the POS). An `Idempotency-Key` header makes retries safe: the same key with the same body
     * within 24 hours returns the first response (header `Idempotent-Replayed: true`), with another body 409.
     *
     * P1-32 (docs/ZONES.md): when the store has delivery zones, a `delivery` order is routed and priced by the zone
     * that covers `latitude`/`longitude`, exactly as `GET /delivery/quote` prices it: the zone's fee (free past its
     * threshold) and minimum order replace the store-wide ones, any fee the client sends is ignored. Without
     * `branch_id` the branch is picked automatically (the zone's branch, else the nearest open one); with it, that
     * branch must serve a zone covering the point. 422 with `data.reason`: `outside_zone`, `branch_outside_zone`,
     * `branch_closed`, or `below_minimum_order` (with `data.min_order_amount` and `data.subtotal`). Stores without
     * zones keep the branch radius rule and the store's delivery fee.
     *
     * P6-31 (docs/MENU.md "Kombo"): a combo line sends its picks in `items.*.combo`; 422 with `code` / `data.reason`
     * `combo_option_unavailable` (a stale pick: refresh the menu), `combo_slot_required`, `combo_slot_limit` or
     * `combo_option_invalid`.
     *
     * P4-32: a payment provider the RIZQIM team switched off (Tizim → To'lov tizimlari) is a 422 with `code` and
     * `data.reason` `payment_provider_inactive` (and `errors.payment_method`); the store's payment settings already
     * show it `{enabled: false, available: false}`. In test mode a Payme `payment_url` opens Payme's sandbox checkout.
     * The same 422 shape with `payment_provider_unconfigured` when the order would be paid to the platform's merchant
     * account and its ids are not set (no order is created).
     *
     * Audit au4: `apartment` and `floor` (delivery) are kept on the order (`shipping_address.apartment` / `.floor`) and
     * added to the address line staff read ("Chilonzor 12, 45-xonadon, 3-qavat"). `expected_total` is the total the
     * customer confirmed (`total` of `POST /orders/preview`): when the server prices the order differently now, nothing
     * is placed and the answer is 422 with `code` / `data.reason` `total_changed` and the current `data.total`; the
     * amount charged is always the server's. `payment_expires_at`: until when an online order waits for its payment
     * before it is cancelled as unpaid (null for cash / keshbek); `POST /orders/{uuid}/payment-link` gives the link again.
     *
     * Phase 9 (C0-S2), an order from the customer app (channel `mobile`): `Idempotency-Key` is required and is a UUID
     * (400 `idempotency_key_required`), `expected_total` is required (422); dishes and prices are the Mini App's
     * (`telegram`); `payment_method=keshbek` is refused for the first 24 hours after a sign-in on a new device (400
     * `new_device_hold`); after paying, the customer returns to the app. The app stores' review account places nothing
     * (409 `review_account`). What became of an order whose answer was lost: `GET /checkout/attempts/{key}`; a key it
     * answered 404 about places nothing any more (409 `attempt_abandoned`): the order is sent with a new one.
     */
    #[ApiDocResponse(400, 'The order cannot be placed; `data.reason` only for idempotency_key_required and new_device_hold', type: 'array{success: false, message: string, data: array{reason?: string}}')]
    #[ApiDocResponse(409, 'The Idempotency-Key is at work or was used for another body; `data.reason` only for review_account, deletion_pending and attempt_abandoned (the key was asked about at /checkout/attempts and nothing had been placed: send the order with a new key)', type: 'array{success: false, message: string, data: array{reason?: string}}')]
    #[ApiDocResponse(422, type: 'array{success: false, message: string, data: array{reason: string, min_order_amount?: string, subtotal?: string}}', description: "Yetkazib berish hududi: manzilga yetkazib bo'lmaydi yoki buyurtma hududning eng kam summasidan kam")]
    #[HeaderParameter('Idempotency-Key', description: '1-255 visible characters: a UUID made per checkout attempt. Required, and a UUID, from the customer app; optional from the Mini App. Same key + same body within 24 hours: the first response is returned again; another body: 409.', type: 'string')]
    public function store(Request $request): JsonResponse
    {
        // P1-34: the channel (its prices and visibility) is decided by how the customer signed in, not by the body
        $origin = $this->channelOf($request);
        // Phase 9 (C0-S2): the customer app always sends a key it can ask about after a lost answer
        // (GET /checkout/attempts/{key}) and the total its customer saw; the Mini App may, as ever
        $app = $origin['channel'] === OrderChannel::MOBILE;
        if ($app && !Str::isUuid($request->headers->get(IdempotencyService::HEADER))) {
            throw CheckoutRefusal::keyRequired();
        }

        // bail on the ids: one past bigint is a 422 here, never a database error from the exists query
        $request->validate([
            'store_id' => 'bail|required|integer|min:1|exists:stores,id',
            'items' => 'required|array|min:1',
            'items.*.variant_id' => 'required|uuid',
            // P1-21: a fraction for items sold by weight (0.5 kg, at most 3 decimals); pieces stay whole (checked per unit)
            'items.*.quantity' => 'required|numeric|gt:0|max:9999',
            'items.*.modifiers' => 'nullable|array|max:50',
            // P6-31: a combo's picks ({option_id, quantity?, modifiers?}); a required slot left out takes its default
            'items.*.combo' => 'nullable|array|max:30',
            'items.*.combo.*.option_id' => 'required|uuid',
            'items.*.combo.*.quantity' => 'nullable|integer|min:1|max:10',
            'items.*.combo.*.modifiers' => 'nullable|array|max:20',
            // P1-34: accepted for older apps, ignored: the channel is the sign-in's (channelOf)
            'channel' => ['nullable', 'string', Rule::in(\App\Enums\OrderChannel::customerValues())],
            'type' => 'required|string|in:delivery,pickup,dine_in',
            'payment_method' => 'required|string|in:cash,click,payme,uzum,paynet,paylov,keshbek',
            'branch_id' => 'bail|required_if:type,pickup|nullable|integer|min:1|exists:branches,id',
            'address' => 'required_if:type,delivery|nullable|string',
            'latitude' => ['bail', 'exclude_if:type,pickup', 'required_if:type,delivery', 'nullable', 'numeric', new FiniteNumber, 'between:-90,90'],
            'longitude' => ['bail', 'exclude_if:type,pickup', 'required_if:type,delivery', 'nullable', 'numeric', new FiniteNumber, 'between:-180,180'],
            'notes' => 'nullable|string|max:500',
            'promo_code' => 'nullable|string|max:50',
            // P6-34: a pickup for later (module scheduled_pickup), an ISO time from GET /stores/{id}/branches/{branch}/pickup-slots
            'pickup_at' => 'nullable|date',
            // Audit au4 F3: the apartment and floor of a delivery address (kept on the order and shown after the address)
            'apartment' => 'nullable|string|max:20',
            'floor' => 'nullable|string|max:20',
            // Audit au4 F5: the total the customer confirmed (POST /orders/preview `total`); another total places nothing
            'expected_total' => [Rule::requiredIf($app), 'nullable', 'numeric', 'min:0', 'max:999999999999'],
        ]);

        // P1-34: a hall order is taken by a waiter or the till (the POS path), never from the customer apps: without a
        // branch it would skip the branch's stop-list and batch checks
        if ($request->input('type') === OrderType::DINE_IN->value) {
            throw ValidationException::withMessages([
                'type' => "Zalda ovqatlanish buyurtmasini ilovadan berib bo'lmaydi: uni ofitsiant yoki kassa qabul qiladi. Yetkazib berish yoki olib ketishni tanlang.",
            ]);
        }

        try {
            $payload = $origin + $request->only(['store_id', 'type', 'payment_method', 'address', 'latitude', 'longitude', 'branch_id', 'notes', 'promo_code', 'pickup_at', 'apartment', 'floor', 'expected_total']);

            $order = $this->place($request, $payload);

            // The order is placed, whatever becomes of telling the managers
            rescue(fn () => $this->alerts->newOrder($order));

            return $this->success([
                'order_uuid' => $order->uuid,
                'order_number' => $order->short_code,
                'status' => $order->status->value,
                /** @var string|null */
                'payment_url' => rescue(fn () => $this->paymentLinks->forOrder($order)),
                /**
                 * Audit au4 F2: until when an online order waits for its payment (ISO 8601; null otherwise)
                 *
                 * @var string|null
                 */
                'payment_expires_at' => PaymentLinkService::expiresAt($order)?->toIso8601String(),
            ], 'Order created successfully.', 201);

        } catch (\Illuminate\Validation\ValidationException|CheckoutRefusal $e) {
            throw $e;
        } catch (OrderTotalChangedException $e) {
            // Audit au4 F5: the total moved since the customer confirmed it; nothing was placed
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => OrderTotalChangedException::CODE,
                'data' => ['reason' => OrderTotalChangedException::CODE, 'total' => $e->total->toString()],
            ], 422);
        } catch (DeliveryUnavailableException $e) {
            // P1-32: delivery zones, the same shape as GET /delivery/quote (data.reason, plus e.g. min_order_amount)
            return $this->error($e->getMessage(), $e->data(), 422);
        } catch (AttemptAbandonedException $e) {
            // Phase 9 (C0-S2): this attempt outlived its key; the customer was told that nothing was placed
            return $this->error($e->getMessage(), ['reason' => AttemptAbandonedException::REASON], 409);
        } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
            // The Idempotency-Key's claim was taken over by a retry: this attempt was rolled back
            return $this->error($e->getMessage(), [], 409);
        } catch (\PDOException $e) {
            // Review M2 (LR-4): a database error never reaches the app as SQL text. A deadlock or serialization
            // failure left after the retries is the retryable 503 server_busy (bootstrap/app.php); anything else is
            // logged and answered with a plain message
            if (\App\Support\ConcurrencyFailure::is($e)) {
                throw $e;
            }
            \Illuminate\Support\Facades\Log::error('Order could not be created', ['user_id' => $request->user()?->id, 'error' => $e->getMessage()]);

            return $this->error("Buyurtmani saqlab bo'lmadi. Birozdan so'ng qayta urinib ko'ring.", [], 500);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), [], 400);
        }
    }

    /**
     * Places the order in a transaction of its own.
     *
     * The Idempotency-Key is marked used in the order's own transaction, so the order and the key commit
     * together: a retry can never place it a second time (IdempotencyService::markApplied).
     * Review M2: a deadlock or serialization failure (40P01/40001) re-runs the whole transaction, at most 3
     * attempts. Safe: everything the attempt did is rolled back with it (order, stock, batches, keshbek, promo,
     * the key's mark), and its announcements wait for the commit (DB::afterCommit, ShouldDispatchAfterCommit).
     *
     * @param  array<string, mixed>  $payload
     */
    private function place(Request $request, array $payload): Order
    {
        $order = null;

        try {
            return DB::transaction(function () use ($request, $payload, &$order) {
                // Its "new" status history row is written by the action itself
                $placed = $this->createOrderAction->execute($request->user(), $request->items, $payload);
                $this->idempotency->markApplied($request, (int) $placed->id);

                return $order = $placed;
            }, 3);
        } catch (\Throwable $e) {
            // Phase 9 (C0-S2): committed, and one of the announcements that wait for the commit failed. That is not the
            // order's failure: "not placed" here made the customer order (and pay) a second time
            if (!$order instanceof Order || !Order::whereKey($order->id)->exists()) {
                throw $e;
            }
            report($e);

            return $order;
        }
    }

    /**
     * Preview an order's total (checkout)
     *
     * Audit au4: what `POST /orders` would charge for this cart, priced by the same code, without placing anything:
     * the items subtotal at the menu's current prices, the promo code's discount (with its cap and minimum), the
     * delivery fee (the zone's or the store's), the branch's packaging lines (module packaging, never discounted) and
     * the total. The cart shows this total and sends it back as `expected_total`. No payment method is needed. An order
     * below the minimum is still priced (`meets_min_order` false, `min_order_amount` the zone's or the store's); every
     * other refusal is the one `POST /orders` would give: 422 with `errors` (a dish sold out or stopped, a broken
     * modifier rule, `errors.promo_code` for a code that no longer applies), 422 with `data.reason` for a delivery
     * zone refusal, 400 with the reason otherwise (store closed, branch not found...). Money is decimal strings.
     * `keshbek_held_until` (ISO 8601) only in the customer app and only while it is so: keshbek does not pay from this
     * new device until then (`POST /orders` answers 400 `new_device_hold`).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{subtotal: string, discount: string, delivery_price: string, packaging_amount: string, packaging_lines: list<array{name: string, quantity: int, unit: string|null, unit_price: string, amount: string}>, total: string, branch_id: int, min_order_amount: string, meets_min_order: bool, keshbek_held_until?: string}}')]
    #[ApiDocResponse(422, type: 'array{success: false, message: string, data: array{reason: string, min_order_amount?: string, subtotal?: string}}', description: "Yetkazib berish hududi: manzilga yetkazib bo'lmaydi")]
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'store_id' => 'bail|required|integer|min:1|exists:stores,id',
            'items' => 'required|array|min:1',
            'items.*.variant_id' => 'required|uuid',
            'items.*.quantity' => 'required|numeric|gt:0|max:9999',
            'items.*.modifiers' => 'nullable|array|max:50',
            'items.*.combo' => 'nullable|array|max:30',
            'items.*.combo.*.option_id' => 'required|uuid',
            'items.*.combo.*.quantity' => 'nullable|integer|min:1|max:10',
            'items.*.combo.*.modifiers' => 'nullable|array|max:20',
            'type' => 'required|string|in:delivery,pickup,dine_in',
            'branch_id' => 'bail|required_if:type,pickup|nullable|integer|min:1|exists:branches,id',
            'latitude' => ['bail', 'exclude_if:type,pickup', 'required_if:type,delivery', 'nullable', 'numeric', new FiniteNumber, 'between:-90,90'],
            'longitude' => ['bail', 'exclude_if:type,pickup', 'required_if:type,delivery', 'nullable', 'numeric', new FiniteNumber, 'between:-180,180'],
            'promo_code' => 'nullable|string|max:50',
            'pickup_at' => 'nullable|date',
        ]);

        if ($request->input('type') === OrderType::DINE_IN->value) {
            throw ValidationException::withMessages([
                'type' => "Zalda ovqatlanish buyurtmasini ilovadan berib bo'lmaydi: uni ofitsiant yoki kassa qabul qiladi. Yetkazib berish yoki olib ketishni tanlang.",
            ]);
        }

        try {
            $payload = $request->only(['store_id', 'type', 'latitude', 'longitude', 'branch_id', 'promo_code', 'pickup_at']);
            $origin = $this->channelOf($request);
            $payload['channel'] = $origin['channel'];

            $preview = $this->createOrderAction->preview($request->user(), $request->items, $payload);
            // Phase 9 (C0-S2): said before the customer picks keshbek, not only as the refusal new_device_hold
            $heldUntil = isset($origin['device']) ? app(KeshbekHold::class)->until($request->user(), $origin['device']) : null;

            return $this->success([
                'subtotal' => $preview['subtotal']->toString(),
                'discount' => $preview['discount']->toString(),
                'delivery_price' => $preview['delivery_price']->toString(),
                'packaging_amount' => $preview['packaging_amount']->toString(),
                // What the customer reads of a packaging line (the fiscal codes stay on the order)
                'packaging_lines' => array_map(fn (array $line) => [
                    'name' => (string) ($line['name'] ?? ''),
                    'quantity' => (int) ($line['quantity'] ?? 0),
                    'unit' => isset($line['unit']) ? (string) $line['unit'] : null,
                    'unit_price' => \App\Support\Money::of($line['unit_price'] ?? 0)->toString(),
                    'amount' => \App\Support\Money::of($line['amount'] ?? 0)->toString(),
                ], $preview['packaging_lines']),
                'total' => $preview['total']->toString(),
                'branch_id' => $preview['branch_id'],
                'min_order_amount' => $preview['min_order_amount']->toString(),
                'meets_min_order' => $preview['meets_min_order'],
            ] + ($heldUntil === null ? [] : ['keshbek_held_until' => $heldUntil->toIso8601String()]));
        } catch (ValidationException $e) {
            throw $e;
        } catch (DeliveryUnavailableException $e) {
            return $this->error($e->getMessage(), $e->data(), 422);
        } catch (\PDOException $e) {
            if (\App\Support\ConcurrencyFailure::is($e)) {
                throw $e;
            }
            \Illuminate\Support\Facades\Log::error('Order could not be previewed', ['user_id' => $request->user()?->id, 'error' => $e->getMessage()]);

            return $this->error("Buyurtma summasini hisoblab bo'lmadi. Birozdan so'ng qayta urinib ko'ring.", [], 500);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), [], 400);
        }
    }

    /**
     * Get the payment link of an own unpaid order again (customer)
     *
     * Audit au4: the Click / Payme / Paylov checkout link of the caller's own online order that is still unpaid, for a
     * customer who closed the payment page (`payment_url` is otherwise only in the answer of `POST /orders`). Nothing
     * is written: asking again gives the same link. `expires_at`: when the order is cancelled if it stays unpaid (null
     * once the store took it on). 404 for an order that is not the caller's. 422 with `code` / `data.reason`:
     * `not_online_payment` (cash, keshbek), `already_paid`, `order_closed` (cancelled, rejected, refunded),
     * `payment_expired` (the time to pay is over: the order is being cancelled), `payment_in_progress` (a Paylov
     * payment is still being confirmed) or `payment_unavailable` (the provider is switched off or not set up).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{payment_url: string, payment_method: string, expires_at: string|null}}')]
    #[ApiDocResponse(422, type: 'array{success: false, message: string, code: string, data: array{reason: string}}')]
    public function paymentLink(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        // The caller's own order as a customer, whichever store it is at; anybody else's reads as not there
        $order = Str::isUuid($uuid) ? Order::where('uuid', $uuid)->where('user_id', $user->id)->first() : null;
        if (!$order) {
            return $this->error('Buyurtma topilmadi.', [], 404);
        }

        try {
            $link = $this->paymentLinks->retryFor($order);
        } catch (PaymentLinkRefusedException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => $e->reason,
                'data' => ['reason' => $e->reason],
            ], 422);
        }

        return $this->success([
            'payment_url' => $link['payment_url'],
            'payment_method' => $link['payment_method'],
            'expires_at' => $link['expires_at']?->toIso8601String(),
        ]);
    }

    /**
     * Change an order's status (owner, manager, courier)
     *
     * Only the transitions the order's state machine allows; cancelling or rejecting needs a `reason`. Answers 200
     * with the unchanged order when it is already in that status; 403/422 when the transition is not allowed.
     * Delivery stage 1, in a store with `self_delivery`: `on_the_way` without `courier_id` for a delivery order that has no
     * courier: whoever asks carries it; without the flag the server picks a courier.
     * A courier's answer is the courier shape of GET /orders (wave X, X8). For staff `user` and `courier` are
     * {id, name, phone} (round 2).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: Order}')]
    public function updateStatus(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        $userRole = $user->role->value ?? null; // null for an in-memory user created without a role
        if (!in_array($userRole, ['owner', 'manager', 'courier'])) {
            return $this->error('Unauthorized.', [], 403);
        }

        // Cancelling or rejecting needs a reason (App\Enums\CancelReason, payment_timeout being the system's own)
        $request->validate([
            'status' => 'required|string|in:accepted,preparing,ready,courier_assigned,on_the_way,delivery,delivered,canceled,rejected',
            'courier_id' => 'nullable|integer',
            'reason' => ['nullable', 'required_if:status,canceled,rejected', 'string', Rule::in(CancelReason::staffValues())],
            'note' => 'nullable|string|max:500',
        ], [
            'reason.required_if' => 'Bekor qilish sababini tanlang.',
            'reason.in' => "Bekor qilish sababi noto'g'ri.",
            'note.max' => "Izoh ko'pi bilan 500 belgi bo'lishi mumkin.",
        ]);

        $order = $this->orders->findVisible($user, $uuid);
        if (!$order) {
            return $this->error('Buyurtma topilmadi yoki sizning filialingizga tegishli emas.', [], 404);
        }

        $status = OrderStatus::from($request->status);

        try {
            $result = $this->orderStatus->transition($order, $status, $user, [
                'courier_id' => $request->input('courier_id'),
                'cancel_reason' => $status->isCancellation() ? $request->input('reason') : null,
                'cancel_note' => $status->isCancellation() ? $request->input('note') : null,
                'notes' => "Order status updated via Manager App to: {$status->value} by {$user->name}",
                'staff_request' => true,
                SelfDelivery::OPTION => $request->input('courier_id') === null && app(SelfDelivery::class)->asks($order, $user, $status),
            ]);
        } catch (OrderTransitionException $e) {
            // A reason the order does not allow (no_show before the store accepted it) is a 422 on the reason field
            if ($e->reason === 'reason') {
                throw ValidationException::withMessages(['reason' => $e->getMessage()]);
            }

            return $this->refused($e);
        }

        // P2-33: not for a quiet kitchen correction (ready again after a recall)
        if ($result->changed && !$result->quiet) {
            $this->alerts->statusChanged($result->order, $status->value);
        }

        return $this->success(
            // Wave X (X8): a courier's answer is shaped like their list (CourierOrderPresenter)
            CourierOrderPresenter::appliesTo($user)
                ? app(CourierOrderPresenter::class)->present($result->order)
                : OrderQueryService::staffAnswer($result->order),
            $result->changed ? 'Order status updated successfully.' : (SelfDelivery::takenText($result->order, $user) ?? 'Buyurtma allaqachon shu holatda.')
        );
    }

    /**
     * Cancel own order (customer)
     *
     * The customer cancels their own order: while it is new and unpaid, or paid after the store's
     * closing and not decided yet (Order::isCancellableByCustomer, `can_cancel`), always with the reason customer_request.
     * Money that was paid goes back as of any cancelled paid order. Stock, promo use and the like come back as with any cancellation; a payment
     * arriving afterwards is refused by the payment webhooks. Returns the order as GET /orders lists it for its
     * customer (wave X round 2: the allowlist `CustomerOrderResource`, with `seller`, `receipts` and `refund`).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: CustomerOrderResource}')]
    public function cancel(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        $request->validate([
            'reason' => ['nullable', 'string', Rule::in([CancelReason::CUSTOMER_REQUEST->value])],
            'note' => 'nullable|string|max:500',
        ], [
            'reason.in' => "Bekor qilish sababi noto'g'ri.",
            'note.max' => "Izoh ko'pi bilan 500 belgi bo'lishi mumkin.",
        ]);

        $order = Str::isUuid($uuid) ? Order::where('uuid', $uuid)->first() : null;
        if (!$order) {
            return $this->error('Buyurtma topilmadi.', [], 404);
        }

        if ((int) $order->user_id !== (int) $user->id) {
            return $this->error("Faqat o'zingizning buyurtmangizni bekor qila olasiz.", [], 403);
        }

        try {
            $result = $this->orderStatus->transition($order, OrderStatus::CANCELED, $user, [
                'customer' => true,
                'cancel_reason' => CancelReason::CUSTOMER_REQUEST,
                'cancel_note' => $request->input('note'),
                'notes' => 'Mijoz buyurtmani bekor qildi',
            ]);
        } catch (OrderTransitionException $e) {
            return $this->error($e->getMessage(), [], $e->status);
        }

        // An order still waiting for its payment was never told to the store: nor is its end
        $neverTold = $result->from === OrderStatus::NEW && $result->order->store_decides_from === null
            && in_array((string) $result->order->payment_method, \App\Services\Admin\Orders\OrderSla::onlineMethods(), true);
        if ($result->changed && !$neverTold) {
            // The customer hears from the OrderCancelled listener; the staff who got the order's card hear from here
            app(\App\Services\Notifications\StoreOrderNews::class)->customerCancelled($result->order);
        }

        // Round 2 (R4): the buyer's shape of GET /orders, with the same `seller`, `receipts` and `refund`
        $own = collect([$result->order]);
        app(\App\Domain\Receipts\CustomerOrderReceipts::class)->attach($own);
        \App\Services\Payment\StoreOwnRefund::attachForCustomer($own);
        \App\Services\Notifications\CustomerRefundWords::attach($own);

        return $this->success(new CustomerOrderResource($result->order), 'Buyurtma bekor qilindi.');
    }

    /**
     * Couriers an order can be assigned to (orders.assign_courier)
     *
     * The store's couriers (and staff who deliver), with their `role` (courier, manager, owner) and a label for it. P2-30: by the orders.assign_courier
     * permission (owner and manager by default), not the role; staff tied to a branch get their branch's couriers.
     */
    #[Group('Couriers')]
    #[QueryParameter('branch_id', description: "Owner only: that branch's couriers plus those of no branch. A manager always gets their own branch.", type: 'int')]
    public function couriers(Request $request, CourierListService $couriers): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        // The permission is the route's; couriers and customers never hold it
        if (!$user->store_id || !$user->role->isStoreStaff() || $user->role === UserRole::COURIER) {
            return $this->error('Ruxsat etilmagan.', [], 403);
        }

        return $this->success($couriers->forAssigner($user, $request->only('branch_id')));
    }

    /**
     * Assign a courier to an order (orders.assign_courier)
     *
     * 403/422 when the order's status does not allow it or the courier is not the store's. P2-30: by permission
     * (orders.assign_courier with orders.manage on this order: OrderPolicy::assignCourier), not by role. `user` and
     * `courier` in the answer are {id, name, phone} (wave X round 2). Phase 8: `expect_status` (optional): the status
     * the person saw, as on POST /staff/orders/{uuid}/status. The order has another one by now: 409 with `data.reason`
     * `stale` and the `status` it has, nothing changed. The courier it already has asked for again is the unchanged
     * 200. Left out: nothing is compared.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: Order}')]
    #[ApiDocResponse(409, 'stale: the order no longer has `expect_status`; in a store with the courier app also the refusals of a delivery', type: \App\Domain\Partner\Http\PartnerShapes::ERROR)]
    public function assignCourier(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        if (!$user->role->isStoreStaff() || $user->role === UserRole::COURIER) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        $request->validate([
            'courier_id' => 'required|integer',
            'expect_status' => ['nullable', 'string', Rule::in(array_column(OrderStatus::cases(), 'value'))],
        ], [
            'expect_status.*' => "Kutilgan holat noto'g'ri.",
        ]);

        $order = $this->orders->findVisible($user, $uuid);
        if (!$order) {
            return $this->error('Buyurtma topilmadi yoki sizning filialingizga tegishli emas.', [], 404);
        }

        try {
            $result = $this->orderStatus->transition($order, OrderStatus::COURIER_ASSIGNED, $user, [
                'courier_id' => $request->input('courier_id'),
                'notes' => "Courier assigned by {$user->name}",
                'staff_request' => true,
                'expect' => OrderStatus::tryFrom((string) $request->input('expect_status')),
            ]);
        } catch (OrderTransitionException $e) {
            return $this->refused($e);
        }

        // The courier hears about it from the SendCourierAssignedAlert listener, as with every other way of assigning one
        // Round 2 (R4): the customer and the courier as {id, name, phone}, never a whole users row
        return $this->success(OrderQueryService::staffAnswer($result->order), 'Courier assigned successfully.');
    }

    /**
     * Send a sales report to the user's Telegram (owner, manager)
     *
     * Built by a queue worker and sent as a file to the user's (or the store's) Telegram chat; the response only says
     * it was queued. A custom period needs both dates and is at most 93 days.
     */
    #[Group('Reports')]
    public function exportReport(Request $request, OrderReportService $reports, TelegramMessenger $telegram): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        $userRole = $user->role->value ?? null; // null for an in-memory user created without a role
        if (!in_array($userRole, ['owner', 'manager']) || !$user->store_id) {
            return $this->error('Ruxsat etilmagan.', [], 403);
        }
        // P2-33: a PIN session whose terminal is gone acts nowhere
        if (app(\App\Services\Auth\PermissionService::class)->actingBranchId($user) === \App\Services\Auth\PermissionService::NO_BRANCH) {
            return $this->error('Ruxsat etilmagan.', [], 403);
        }

        // A custom period needs both dates and is capped, so no export reads the store's whole history
        $maxDays = (int) config('orders.reports.max_custom_days', 93);
        $request->validate([
            'timeframe' => 'required|string|in:today,weekly,monthly,yearly,custom',
            'start_date' => 'nullable|required_if:timeframe,custom|date',
            'end_date' => [
                'nullable', 'required_if:timeframe,custom', 'date', 'after_or_equal:start_date',
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $maxDays) {
                    $start = $request->input('start_date');
                    if ($request->input('timeframe') !== 'custom' || !is_string($start) || strtotime($start) === false || !is_string($value)) {
                        return;
                    }
                    if (\Carbon\Carbon::parse($start)->startOfDay()->diffInDays(\Carbon\Carbon::parse($value)->startOfDay()) + 1 > $maxDays) {
                        $fail("Hisobot davri ko'pi bilan {$maxDays} kun bo'lishi mumkin.");
                    }
                },
            ],
        ], [
            'start_date.required_if' => 'Hisobot davrining boshlanish sanasini kiriting.',
            'end_date.required_if' => 'Hisobot davrining tugash sanasini kiriting.',
            'start_date.date' => "Boshlanish sanasi noto'g'ri.",
            'end_date.date' => "Tugash sanasi noto'g'ri.",
            'end_date.after_or_equal' => "Tugash sanasi boshlanish sanasidan oldin bo'lishi mumkin emas.",
        ]);

        if (!$telegram->isConfigured()) {
            return $this->error('Telegram bot not configured globally.', [], 400);
        }

        $chatId = $reports->chatIdFor($user);
        if (!$chatId) {
            return $this->error('Target Telegram Chat ID not found.', [], 400);
        }

        // Built and sent by a queue worker: Telegram's own failures are retried and logged there
        try {
            $reports->queue($user, $chatId, $request->only(['timeframe', 'start_date', 'end_date']));
        } catch (\Exception $e) {
            return $this->error('Xatolik yuz berdi: ' . $e->getMessage(), [], 500);
        }

        return $this->success(null, 'Hisobot Telegramingizga muvaffaqiyatli yuborildi! 🚀');
    }

    /**
     * In-app notifications
     *
     * The user's notification feed, newest first, 20 per page, with the unread count.
     */
    #[Group('Notifications')]
    #[QueryParameter('page', description: 'Page number (Laravel pagination).', type: 'int', default: 1)]
    public function notifications(Request $request, NotificationFeedService $feed): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        return $this->success($feed->page($user));
    }

    /**
     * Mark all notifications read
     */
    #[Group('Notifications')]
    public function markNotificationsRead(Request $request, NotificationFeedService $feed): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        $feed->markAllRead($user);

        return $this->success(null, 'Barcha xabarnomalar o\'qildi deb belgilandi.');
    }

    /**
     * The answer to a move OrderStatusService refused: its message and status, with an empty `data` as always; a 409
     * with its reason and data (OrderTransitionException::answerData).
     */
    private function refused(OrderTransitionException $e): JsonResponse
    {
        return $this->error($e->getMessage(), $e->answerData(), $e->status);
    }
}
