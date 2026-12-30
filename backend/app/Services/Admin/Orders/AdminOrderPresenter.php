<?php

namespace App\Services\Admin\Orders;

use App\Enums\AdminPermission;
use App\Enums\CancelReason;
use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefundRequest;
use App\Models\OrderSlaEvent;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\User;
use App\Services\Admin\AdminPermissionService;
use App\Services\Admin\AdminPii;
use App\Services\Payment\StoreOwnRefund;
use App\Services\Payment\StoreRefundReview;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * P4-14: marketplace orders as the Boshqaruv markazi shows them: the list row (no phone numbers) and the order card
 * (phones through AdminPii: masked unless admin.pii.view, a reveal is audited). Money as decimal strings, times ISO 8601.
 */
class AdminOrderPresenter
{
    /** Relations a list row reads. */
    public const LIST_RELATIONS = [
        'store:id,name',
        'branch:id,name,region_id',
        'branch.region:id,name_uz',
        'user:id,name',
        'courier:id,name',
        'payments:id,order_id,status,amount,payload',
    ];

    public function __construct(
        private readonly OrderSla $sla,
        private readonly AdminPii $pii,
        private readonly AdminPermissionService $permissions,
        private readonly RefundRequestService $refunds,
    ) {}

    /**
     * Adds `refund_pending` (a request waiting for approval) to each row.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public static function withRefundPending(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('orders.*');
        }

        return $query->selectRaw("exists(select 1 from order_refund_requests r where r.order_id = orders.id and r.status = 'pending') as refund_pending");
    }

    /** @var array<int, list<OrderRefundRequest>> approved refund requests by order id, read once per list page */
    private array $approved = [];

    /**
     * The list rows of a page: the approved refund requests of its finished orders are read in one query.
     *
     * @param  iterable<Order>  $orders
     * @param  array{accept: int, prepare: int, deliver: int}  $limits
     * @return list<array<string, mixed>>
     */
    public function rows(iterable $orders, array $limits, ?CarbonInterface $now = null): array
    {
        $orders = collect($orders)->values();
        $ids = $orders->filter(fn (Order $order) => self::mayOweRefund($order))->map(fn (Order $order) => (int) $order->id)->values()->all();
        $this->approved = array_fill_keys($ids, []);
        if ($ids !== []) {
            foreach (RefundRequestService::approvedRequests($ids)->get() as $request) {
                $this->approved[(int) $request->order_id][] = $request;
            }
        }

        try {
            return $orders->map(fn (Order $order) => $this->row($order, $limits, $now))->all();
        } finally {
            $this->approved = [];
        }
    }

    /**
     * @param  array{accept: int, prepare: int, deliver: int}  $limits
     * @return array<string, mixed>
     */
    public function row(Order $order, array $limits, ?CarbonInterface $now = null): array
    {
        [$acceptedAt, $enRouteAt] = AdminOrderQuery::stageTimes($order);
        $region = $order->branch?->region;

        return [
            'uuid' => (string) $order->uuid,
            'short_code' => $order->short_code,
            'status' => $order->status->value,
            'status_label' => $order->status->label($order->order_type),
            'status_group' => AdminOrderQuery::groupOf($order->status->value),
            'type' => $order->order_type->value,
            'channel' => $order->channel->value,
            'channel_label' => $order->channel->label(),
            'store' => $order->store ? ['id' => (int) $order->store->id, 'name' => (string) $order->store->name] : null,
            'branch' => $order->branch ? ['id' => (int) $order->branch->id, 'name' => (string) $order->branch->name] : null,
            'region' => $region ? ['id' => (int) $region->id, 'name' => (string) $region->name_uz] : null,
            'customer_name' => $order->user?->name,
            'total' => $order->total_price,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status->value,
            'courier' => $order->courier ? ['id' => (int) $order->courier->id, 'name' => (string) $order->courier->name] : null,
            'sla' => $this->sla->current($order, $acceptedAt, $enRouteAt, $limits, $now),
            'refund_pending' => (bool) $order->getAttribute('refund_pending'),
            'manual_refund_required' => $this->manualRefundRequired($order),
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];
    }

    /**
     * The order card (GET /admin/orders/{uuid}).
     *
     * @param  array{accept: int, prepare: int, deliver: int}  $limits
     * @return array<string, mixed>
     */
    public function card(Order $order, User $viewer, array $limits): array
    {
        $order->loadMissing([
            'store:id,name,phone,telegram_admin_chat_id',
            'branch:id,name,address,region_id',
            'branch.region:id,name_uz',
            'user:id,name,phone,telegram_id',
            'courier:id,name,phone',
            'items',
            'statusHistories.user:id,name,role,platform_role,platform_roles',
        ]);
        $order->load('payments'); // fresh: the money part must not come from a relation read before a change
        $storeRefundReviews = $this->storeRefundReviews($order);
        $now = now();
        $histories = $order->statusHistories->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();
        $acceptedAt = $histories->first(fn (OrderStatusHistory $row) => $row->status->value === 'accepted')?->created_at;
        $enRouteAt = $histories->first(fn (OrderStatusHistory $row) => in_array($row->status->value, ['on_the_way', 'delivery'], true))?->created_at;

        $requests = OrderRefundRequest::query()
            ->where('order_id', $order->id)
            ->with(['requester:id,name', 'decider:id,name'])
            ->orderByDesc('id')
            ->get();
        $requests->each(fn (OrderRefundRequest $request) => $request->setRelation('order', $order)->setRelation('orderRequests', $requests));
        $approved = $requests->filter(fn (OrderRefundRequest $request) => $request->status === OrderRefundRequest::APPROVED)->sortBy('id')->values()->all();
        $payments = StoreOwnRefund::withCash($order, $order->payments);
        $balance = RefundRequestService::balanceOf($payments, $approved);
        $left = RefundRequestService::leftByKind($order, $payments, $approved, $balance['refundable']);
        $till = \App\Domain\Pos\Billing\TillMoney::detail($order, $order->payments);
        $can = fn (AdminPermission $permission) => $this->permissions->has($viewer, $permission);

        $this->approved = [(int) $order->id => $approved];
        try {
            $base = $this->row($order, $limits, $now);
        } finally {
            $this->approved = [];
        }
        $base['sla'] = $this->sla->current($order, $acceptedAt, $enRouteAt, $limits, $now);
        $base['refund_pending'] = $requests->contains(fn (OrderRefundRequest $request) => $request->isPending());

        // The card's own store, courier and branch (with phones and the address) replace the row's short ones
        return array_replace($base, [
            'notes' => $order->notes,
            'delivery_address' => $order->order_type->value === 'delivery' ? $order->delivery_address : null,
            'customer' => $order->user ? [
                'id' => (int) $order->user->id,
                'name' => $order->user->name,
                'phone' => $this->pii->phone($viewer, $order->user->phone, 'user', (int) $order->user->id),
                'has_telegram' => $order->user->telegram_id !== null && !str_starts_with((string) $order->user->telegram_id, 'temp_'),
            ] : null,
            'courier' => $order->courier ? [
                'id' => (int) $order->courier->id,
                'name' => (string) $order->courier->name,
                'phone' => $this->pii->phone($viewer, $order->courier->phone, 'user', (int) $order->courier->id),
            ] : null,
            'store' => $order->store ? [
                'id' => (int) $order->store->id,
                'name' => (string) $order->store->name,
                'phone' => $this->pii->phone($viewer, $order->store->phone, 'store', (int) $order->store->id),
            ] : null,
            'branch' => $order->branch ? [
                'id' => (int) $order->branch->id,
                'name' => (string) $order->branch->name,
                'address' => $order->branch->address,
            ] : null,
            'items' => $order->items->sortBy('id')->values()->map(fn (OrderItem $item) => [
                'id' => (int) $item->id,
                'name' => $item->product_name,
                'variant' => $item->variant_name,
                'modifiers' => trim($item->modifiersLabel()) !== '' ? trim($item->modifiersLabel(), ' ()') : null,
                'quantity' => $item->quantityLabel(),
                'unit_price' => $item->unit_price,
                'total' => $item->total_price,
                'void' => $item->isVoid(),
            ])->all(),
            'totals' => [
                'subtotal' => $order->subtotal,
                'discount' => $order->discount,
                'delivery_price' => $order->delivery_price,
                'service_charge' => $order->service_charge_amount,
                'place_fee' => $order->place_fee_amount,
                'total' => $order->total_price,
                'commission' => $order->commission_amount,
                'payment_owner' => $order->payment_owner,
            ],
            'cancel' => $order->status->isCancellation() ? [
                'reason' => $order->cancel_reason?->value,
                'reason_label' => $order->cancel_reason?->label(),
                'note' => $order->cancel_note,
            ] : null,
            'payments' => $order->payments->sortBy('id')->values()->map(fn (Payment $payment) => [
                'uuid' => (string) $payment->uuid,
                'provider' => $payment->provider,
                'amount' => $payment->amount,
                'status' => $payment->status->value,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                // Flagged and not all of it approved for a manual refund yet
                'manual_refund_required' => !empty($payment->payload['manual_refund_required']) && $payment->status === PaymentStatus::PAID
                    && Money::of($payment->amount)->isGreaterThan($balance['allocated'][(int) $payment->id] ?? Money::zero()),
                'manual_refund_approved' => array_values(array_map(fn (array $row) => [
                    'refund_request_id' => (int) ($row['refund_request_id'] ?? 0),
                    'amount' => (string) ($row['amount'] ?? '0.00'),
                    'approved_at' => $row['approved_at'] ?? null,
                ], (array) ($payment->payload['manual_refund_approved'] ?? []))),
                // Wave P: a Paylov payment is settled only once Paylov confirms it (PaylovPayments): unconfirmed, confirmed,
                // rejected, mismatch or cancelled; and its full refund through Paylov: requested, retrying, done or failed.
                // Null for every other provider
                'confirmation' => $payment->provider === 'paylov' && is_string($payment->payload['paylov']['state'] ?? null) ? $payment->payload['paylov']['state'] : null,
                'provider_refund' => $payment->provider === 'paylov' && is_string($payment->payload['paylov']['refund']['status'] ?? null) ? $payment->payload['paylov']['refund']['status'] : null,
                // Owner decision 4: who gives this payment's money back when a refund of it is recorded
                'refund_by' => StoreOwnRefund::refundRecorded($payment) ? StoreOwnRefund::refundBy($order, $payment) : null,
                // Review finding 5: that refund is done (the provider's cancel arrived, or marked by hand); null: none
                'refund_returned' => StoreOwnRefund::refundRecorded($payment) && StoreOwnRefund::refundBy($order, $payment) !== null ? StoreOwnRefund::returned($payment) : null,
                // L wave: what of it is still to be given back by hand, whoever gives it ("0.00": nothing)
                'refund_due' => StoreOwnRefund::leftByHand($payment)->toString(),
                // Recorded as given back by hand: by a platform member, or by the store (its till or its own mark: `via`);
                // never the provider's confirmation
                'refunded_manually' => is_numeric($payment->payload[StoreOwnRefund::MANUAL_BY] ?? null) ? [
                    'by' => self::actor(\App\Models\User::query()->find((int) $payment->payload[StoreOwnRefund::MANUAL_BY])),
                    'at' => is_string($payment->payload[StoreOwnRefund::MANUAL_AT] ?? null) ? $payment->payload[StoreOwnRefund::MANUAL_AT] : null,
                    'amount' => StoreOwnRefund::returnedByHand($payment)->toString(),
                    'via' => is_string($payment->payload[StoreOwnRefund::MANUAL_VIA] ?? null) ? $payment->payload[StoreOwnRefund::MANUAL_VIA] : 'platform',
                ] : null,
                'created_at' => $payment->created_at?->toIso8601String(),
            ])->all(),
            // Wave P: provider refunds on the store's own cashbox waiting for (or given) a manager's decision
            // (StoreRefundReview): the latest one (null when none) and the whole history, the latest first
            'store_refund_review' => $storeRefundReviews[0] ?? null,
            'store_refund_reviews' => $storeRefundReviews,
            // Owner decision 4: `store_own_account` once a refund of money paid into the store's own account was
            // recorded (the store gives it back from there, RIZQIM holds none of it), `store_cash` for the cash of its
            // till (L wave), else null
            'refund_by' => $till !== null ? $till['refund_by'] : StoreOwnRefund::of($order, $order->payments),
            // Review finding 5: whether that refund is done (every such payment seen back: "Ovqatxona o'z hisobidan
            // qaytardi"); null when there is none
            'refund_returned' => $till !== null ? ($till['refund_by'] !== null ? $till['returned'] : null) : StoreOwnRefund::returnedOf($order, $order->payments),
            // Review LR, E1: what the till still has to give back of the money it took ("0.00": all of it went back); null:
            // no such money
            'till_refund_due' => $till !== null ? $till['due']->toString() : null,
            'refunds' => [
                'paid' => $balance['paid']->toString(),
                'refunded' => $balance['refunded']->toString(),
                'refundable' => $balance['refundable']->toString(),
                // What a request may ask for the food and for the delivery fee (`kind`); "0.00": no fee to give back alone,
                // so there is nothing to choose (no fee, not delivered, or Paylov, which gives back only everything)
                'goods_refundable' => $left['goods']->toString(),
                'delivery_fee_refundable' => $order->payment_method === 'paylov' ? '0.00' : $left['delivery_fee']->toString(),
                'requests' => $requests->map(fn (OrderRefundRequest $request) => $this->refundRequest($request, $viewer))->all(),
            ],
            'history' => $histories->map(fn (OrderStatusHistory $row) => [
                'status' => $row->status->value,
                'status_label' => $row->status->label($order->order_type),
                'from_status' => $row->from_status?->value,
                'at' => $row->created_at?->toIso8601String(),
                'actor' => self::actor($row->user),
                'notes' => $row->notes,
            ])->all(),
            'sla_timeline' => $this->sla->timeline($order, $histories, $limits, $now),
            'sla_events' => OrderSlaEvent::where('order_id', $order->id)->orderBy('crossed_at')->orderBy('id')->get()
                ->map(fn (OrderSlaEvent $event) => [
                    'stage' => $event->stage,
                    'stage_label' => OrderSlaSettings::label($event->stage),
                    'state' => $event->state,
                    'limit_minutes' => $event->limit_minutes,
                    'crossed_at' => $event->crossed_at->toIso8601String(),
                ])->all(),
            'fiscal_receipts' => FiscalReceipt::query()->forSubject('order', (int) $order->id)->orderBy('id')->get()
                ->map(fn (FiscalReceipt $receipt) => [
                    'uuid' => (string) $receipt->uuid,
                    'type' => $receipt->type->value,
                    'status' => $receipt->status->value,
                    'provider' => $receipt->provider,
                    'total' => $receipt->total,
                    'receipt_number' => $receipt->receipt_number,
                    'qr_url' => $receipt->qr_url,
                    'issued_at' => $receipt->issued_at?->toIso8601String(),
                    'error' => $receipt->error !== null ? mb_substr((string) $receipt->error, 0, 300) : null,
                ])->all(),
            'audit' => $this->audit($order),
            'actions' => [
                'can_intervene' => $can(AdminPermission::ORDERS_INTERVENE),
                'can_cancel' => $can(AdminPermission::ORDERS_INTERVENE) && OrderInterventionService::canCancel($order),
                'cancel_reasons' => OrderInterventionService::canCancel($order)
                    ? collect(CancelReason::staffOptionsFor($order->order_type, $order->status))->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all()
                    : [],
                'transitions' => array_map(fn ($status) => ['status' => $status->value, 'label' => $status->label($order->order_type)], OrderInterventionService::fixableTo($order)),
                'can_decide_store_refund' => $can(AdminPermission::ORDERS_REFUND_APPROVE) && $order->store_refund_review_at !== null,
                // Approving needs a member other than the one who proposed it (four eyes); dismissing does not
                'can_approve_store_refund' => $can(AdminPermission::ORDERS_REFUND_APPROVE) && $order->store_refund_review_at !== null
                    && ($storeRefundReviews[0]['proposed_by'] ?? null) !== (int) $viewer->id,
                'message_store' => $can(AdminPermission::ORDERS_INTERVENE),
                'message_customer' => $can(AdminPermission::ORDERS_INTERVENE) && $order->user !== null && app(\App\Services\Notifications\NotificationRouter::class)->reachable($order->user),
                'can_request_refund' => $can(AdminPermission::ORDERS_REFUND_REQUEST) && $this->refunds->canRequest($order)
                    && $balance['refundable']->isPositive() && !$base['refund_pending'] && !\App\Domain\Pos\Billing\OnlineTillPayment::held($order)->isPositive(),
                'can_approve_refund' => $can(AdminPermission::ORDERS_REFUND_APPROVE),
                // Review finding 5: "Ovqatxona pulni qaytardi", and "RIZQIM pulni qaytardi" when `refund_by` is null (L wave)
                // (POST /admin/orders/{uuid}/store-own-refund/returned)
                'can_mark_store_refunded' => $can(AdminPermission::ORDERS_REFUND_APPROVE)
                    && StoreOwnRefund::markable($order, $order->payments)['reason'] === null,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function refundRequest(OrderRefundRequest $request, User $viewer): array
    {
        $request->loadMissing(['requester:id,name', 'decider:id,name', 'orderRequests:id,order_id,amount,kind,status']);

        return [
            'id' => (int) $request->id,
            'uuid' => (string) $request->uuid,
            'amount' => $request->amount,
            'kind' => $request->kind,
            // Goods without the delivery fee the order has: the approver must not take the sum for all of it
            'food_only' => $request->isFoodOnly(),
            'status' => $request->status,
            'status_label' => RefundRequestService::statusLabel($request->status),
            'reason' => $request->reason,
            'requested_by' => $request->requester ? ['id' => (int) $request->requester->id, 'name' => (string) $request->requester->name] : null,
            'requested_at' => $request->created_at?->toIso8601String(),
            'decided_by' => $request->decider ? ['id' => (int) $request->decider->id, 'name' => (string) $request->decider->name] : null,
            'decided_at' => $request->decided_at?->toIso8601String(),
            'decision_note' => $request->decision_note,
            'execution' => $request->execution,
            // Owner decision 4: the store gives the money back from its own account (store_own_account), L wave: or in
            // cash (store_cash), or null
            'refund_by' => $this->refundByOf($request),
            'mine' => (int) $request->requested_by === (int) $viewer->id,
            'can_decide' => $this->refunds->canDecide($request, $viewer),
            // RIZQIM bears it, not the store: a RIZQIM courier spoiled or lost the order
        ] + ($request->isCourierFault() ? ['fault' => $request->fault] : []);
    }

    /**
     * Owner decision 4: an approved request says it (execution.refund_by, recorded at approval); one not decided yet is
     * the store's to pay back when the store holds the order's money still paid (its own account, or its cash).
     */
    private function refundByOf(OrderRefundRequest $request): ?string
    {
        if ($request->status === OrderRefundRequest::APPROVED) {
            return is_string($request->execution['refund_by'] ?? null) ? $request->execution['refund_by'] : null;
        }
        if ($request->status !== OrderRefundRequest::PENDING) {
            return null;
        }
        $order = Order::query()->whereKey($request->order_id)->first(['id', 'store_id', 'status', 'payment_owner', 'payment_method', 'channel']);
        if ($order === null) {
            return null;
        }

        return StoreOwnRefund::wouldBe($order, StoreOwnRefund::withCash($order, Payment::query()->where('order_id', $order->id)->get(['id', 'provider', 'provider_transaction_id', 'status', 'payload'])));
    }

    /**
     * @return array{id: int, name: string, role: string, team: bool}|null
     */
    public static function actor(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'id' => (int) $user->id,
            'name' => (string) $user->name,
            // Wave P: every role of a team member (a narrow select without platform_roles shows the primary one)
            'role' => $user->isPlatformStaff()
                ? implode(', ', array_map(fn (\App\Enums\PlatformRole $role) => $role->label(), $user->platformRoles()))
                : $user->role->labelUz(),
            'team' => $user->isPlatformStaff(),
        ];
    }

    /**
     * A cancelled, rejected or refunded order with money still to give back (RefundRequestService::balanceOf:
     * refundable > 0), whatever was approved of it before.
     */
    public function manualRefundRequired(Order $order): bool
    {
        if (!self::mayOweRefund($order)) {
            return false;
        }

        $approved = $this->approved[(int) $order->id] ?? RefundRequestService::approvedRequests([(int) $order->id])->get()->all();

        return RefundRequestService::balanceOf(StoreOwnRefund::withCash($order, $order->payments), $approved)['refundable']->isPositive();
    }

    /**
     * Wave P: every provider refund held by StoreRefundReview on this order's payments (pending, approved or dismissed),
     * the latest first; the card shows the latest as `store_refund_review` and all of them as `store_refund_reviews`, so
     * an earlier decision is never hidden by a later one. Ids and codes only: never a key or the provider's payload.
     * A pending one with `proposed_by` set waits for a second member's approval (four eyes).
     *
     * Review (Paylov): `reported_amount` / `paylov_amount` — what the cancel webhook and Paylov's read-back said went
     * back (so'm, null when not said), `amount_mismatch` — either is not the payment's amount, `reported_before_delivery`
     * — the cancel was first reported while the order was still in progress (applied once Paylov answered).
     *
     * @return list<array{status: string, provider: string|null, payment_uuid: string, amount: string, reason_code: int|null, reported_at: string|null, proposed_by: int|null, proposed_at: string|null, proposal_note: string|null, decided_at: string|null, decided_by: int|null, note: string|null, reported_amount: string|null, paylov_amount: string|null, amount_mismatch: bool, reported_before_delivery: bool}>
     */
    private function storeRefundReviews(Order $order): array
    {
        $string = fn (array $review, string $key): ?string => is_string($review[$key] ?? null) ? $review[$key] : null;
        $int = fn (array $review, string $key): ?int => is_numeric($review[$key] ?? null) ? (int) $review[$key] : null;

        return $order->payments->sortByDesc('id')
            ->filter(fn (Payment $payment) => StoreRefundReview::of($payment) !== null)
            ->map(function (Payment $payment) use ($string, $int) {
                $review = StoreRefundReview::of($payment) ?? [];

                return [
                    'status' => (string) ($review['status'] ?? ''),
                    'provider' => $string($review, 'provider'),
                    'payment_uuid' => (string) $payment->uuid,
                    'amount' => (string) $payment->amount,
                    'reason_code' => $int($review, 'reason'),
                    'reported_at' => $string($review, 'reported_at'),
                    'proposed_by' => $int($review, 'proposed_by'),
                    'proposed_at' => $string($review, 'proposed_at'),
                    'proposal_note' => $string($review, 'proposal_note'),
                    'decided_at' => $string($review, 'decided_at'),
                    'decided_by' => $int($review, 'decided_by'),
                    'note' => $string($review, 'note'),
                    'reported_amount' => is_int($review['reported_amount_tiyin'] ?? null) ? \App\Support\Money::fromTiyin($review['reported_amount_tiyin'])->toString() : null,
                    'paylov_amount' => is_int($review['paylov_amount_tiyin'] ?? null) ? \App\Support\Money::fromTiyin($review['paylov_amount_tiyin'])->toString() : null,
                    'amount_mismatch' => ($review['amount_mismatch'] ?? false) === true,
                    'reported_before_delivery' => ($review['reported_before_delivery'] ?? false) === true,
                ];
            })
            ->values()
            ->all();
    }

    private static function mayOweRefund(Order $order): bool
    {
        return $order->status->isCancellation() || $order->status->value === 'refunded';
    }

    /**
     * The last 50 audit entries about this order: the stores' own (order.cancelled...) and the team's (admin.orders.*).
     *
     * @return list<array<string, mixed>>
     */
    private function audit(Order $order): array
    {
        return AuditLog::query()
            ->with('user:id,name,role,platform_role,platform_roles')
            ->where('model_type', $order->getMorphClass())
            ->where('model_id', $order->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (AuditLog $log) {
                $meta = $log->payload_json;

                return [
                    'id' => (int) $log->id,
                    'action' => $log->action,
                    'actor' => self::actor($log->user),
                    'reason' => is_array($meta) && is_string($meta['reason'] ?? null) ? $meta['reason'] : null,
                    'before' => $log->before,
                    'after' => $log->after,
                    'meta' => $meta,
                    'created_at' => $log->created_at->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }
}
