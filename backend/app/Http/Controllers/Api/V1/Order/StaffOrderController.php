<?php

namespace App\Http\Controllers\Api\V1\Order;

use App\Domain\Delivery\SelfDelivery;
use App\Domain\Pos\Billing\OnlineTillPayment;
use App\Enums\CancelReason;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\Permission;
use App\Enums\RefundRoute;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ConditionalGet;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Notifications\OrderAlertService;
use App\Services\Order\KitchenService;
use App\Services\Order\OrderCodeSearch;
use App\Services\Order\OrderQueryService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Services\Order\StaffOrderPresenter;
use App\Services\Order\StaffOrderScope;
use App\Support\Money;
use App\Support\RowId;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * P2-11: orders for the store's staff (partner web board, Mini App staff screens, kitchen display; docs/API.md §9).
 *
 * The owner sees every branch of the store; managers, cashiers, waiters and cooks their branch (staff without a
 * branch: the whole store); a staff PIN session on a terminal paired to a branch: that branch (StaffOrderScope).
 * Another store's or another branch's order is a 404, like a missing one. Couriers and customers keep GET /orders,
 * whose shape and meaning are unchanged. The customer's contact details and address only reach staff with
 * orders.manage (StaffOrderPresenter): a cook never gets them.
 */
#[Group('Staff orders', "Xodimlar uchun buyurtmalar: doska, tafsilot, holat, oshxona ekrani (P2-11).")]
class StaffOrderController extends Controller
{
    use ApiResponse;

    public const ITEM = 'array{id: int, product_name: string, variant_name: string|null, quantity: int|float, unit: string, quantity_label: string, modifiers: list<array{name: string, group_name?: string, quantity: int, price_delta?: string}>, kitchen_status: string, ready_at: string|null, round_no?: int|null, fire_mode?: string, station_id?: int|null, product_id?: int|null, category_id?: int|null, sent_at?: string|null, due_at?: string|null, seat_no?: int|null, note?: string|null, voided_at?: string|null, void_reason?: string|null, course_no?: int|null, weight_status?: string|null, wait_minutes?: int|null, moved_from?: string|null, split_from_id?: int|null, target_seconds?: int|null, late?: bool, unit_price?: string, modifiers_total?: string, total_price?: string}';

    public const ORDER = 'array{uuid: string, short_code: string|null, status: string, status_label: string, type: string, channel: string, store_id: int, branch_id: int|null, branch_name: string|null, payment_method: string, payment_status: string, awaits_payment: bool, pickup: ' . \App\Domain\Pos\Takeaway\ScheduledPickup::PICKUP . '|null, subtotal: string, discount: string, delivery_price: string, service_charge_amount: string, place_fee_amount: string, packaging_amount: string, total_price: string, notes: string|null, guests_count: int|null, hall_ref: string|null, table_ref: string|null, cancel_reason: string|null, cancel_note: string|null, customer: array{name: string|null, phone: string|null}|null, delivery: array{address: string|null, latitude: float|null, longitude: float|null, zone_name: string|null, distance_km?: float}|null, can_send_out?: bool, courier: array{id: int, name: string|null, phone: string|null}|null, fleet?: ' . \App\Domain\Fleet\FleetLine::STAFF . ', items_total: int, items_ready: int, items: list<' . self::ITEM . '>, created_at: string|null, updated_at: string|null, accepted_at: string|null, preparing_at: string|null, ready_at: string|null, closed_at: string|null, waiting_seconds: int, till_unpaid?: true}';

    private const DETAIL = 'array{uuid: string, short_code: string|null, status: string, status_label: string, type: string, channel: string, store_id: int, branch_id: int|null, branch_name: string|null, payment_method: string, payment_status: string, awaits_payment: bool, pickup: ' . \App\Domain\Pos\Takeaway\ScheduledPickup::PICKUP . '|null, subtotal: string, discount: string, delivery_price: string, service_charge_amount: string, place_fee_amount: string, packaging_amount: string, total_price: string, notes: string|null, guests_count: int|null, hall_ref: string|null, table_ref: string|null, cancel_reason: string|null, cancel_note: string|null, customer: array{name: string|null, phone: string|null}|null, delivery: array{address: string|null, latitude: float|null, longitude: float|null, zone_name: string|null, distance_km?: float}|null, can_send_out?: bool, courier: array{id: int, name: string|null, phone: string|null}|null, fleet?: ' . \App\Domain\Fleet\FleetLine::STAFF . ', items_total: int, items_ready: int, items: list<' . self::ITEM . '>, created_at: string|null, updated_at: string|null, accepted_at: string|null, preparing_at: string|null, ready_at: string|null, closed_at: string|null, waiting_seconds: int, till_unpaid?: true, status_history: list<array{from_status: string|null, status: string, created_at: string|null}>, refund_by: string|null, refund_returned: bool|null, refund_due: string|null, can_mark_cash_refunded: bool, till_refund_due: string|null, accepted_by?: array{id: int, name: string}|null, next_statuses?: list<string>}';

    protected const TICKET = 'array{uuid: string, short_code: string|null, status: string, type: string, channel: string, branch_id: int|null, hall_ref: string|null, table_ref: string|null, table_label: string|null, guests_count: int|null, notes: string|null, items_total: int, items_ready: int, items: list<' . self::ITEM . '>, created_at: string|null, accepted_at: string|null, preparing_at: string|null, ready_at: string|null, canceled_at: string|null, waiting_seconds: int, queue_number: int|null, pickup_status: \\App\\Domain\\Pos\\Orders\\PickupStatus|null, assembly: ' . \App\Domain\Pos\Kitchen\KitchenAssembly::SHAPE . '|null, pickup: ' . \App\Domain\Pos\Takeaway\ScheduledPickup::PICKUP . '|null}';

    /** Longest look-back of `canceled_within` (minutes). */
    public const CANCELED_WITHIN_MAX = 60;

    public const DEFAULT_PER_PAGE = 30;

    public const MAX_PER_PAGE = 100;

    /** Longest date range of one list request (the board's history filter), in days. */
    public const MAX_RANGE_DAYS = 93;

    /** Most tickets one kitchen display response carries (meta.truncated says more exist). */
    public const TICKETS_CAP = 200;

    public function __construct(
        protected StaffOrderScope $scope,
        protected StaffOrderPresenter $presenter,
        protected OrderQueryService $orders,
        protected OrderStatusService $orderStatus,
        protected KitchenService $kitchen,
        protected OrderAlertService $alerts,
    ) {}

    /**
     * Branch orders for staff (board)
     *
     * The orders of the caller's branches, newest first, keyset-paginated: send `meta.next_cursor` back as `cursor`
     * (with the same filters) until it is null. Filters: `branch_id` (one branch; another branch the caller does not
     * work in is 403, another store's 404), `scope` (`active`: still in progress, `history`: delivered, cancelled,
     * rejected, refunded), `status` (comma-separated), `type`, `channel`, `date` or `from`/`to` (days in the store's
     * time zone, at most 93 days), `q` (the start of the order number, with or without `ORD-`; the order with exactly
     * this number opens the first page, whatever its age). Needs orders.view (owner, manager, cashier, waiter, cook).
     * Contact details and the address only for orders.manage. P2-30: `waiting_seconds` as on the kitchen tickets (from
     * acceptance, or creation, to now or to when it became ready).
     */
    #[QueryParameter('branch_id', description: 'One branch of the store; omit for every branch the caller works in.', type: 'int')]
    #[QueryParameter('scope', description: '`active` (in progress) or `history` (finished).', type: "'active'|'history'")]
    #[QueryParameter('status', description: 'Comma-separated order statuses, e.g. `new,accepted`.', type: 'string')]
    #[QueryParameter('type', description: 'delivery, pickup or dine_in.', type: "'delivery'|'pickup'|'dine_in'")]
    #[QueryParameter('channel', description: 'telegram, mobile, pos_hall, pos_takeaway or aggregator.', type: 'string')]
    #[QueryParameter('date', description: 'One day (Y-m-d, store time zone); same as from=to=date.', type: 'string')]
    #[QueryParameter('from', description: 'First day (Y-m-d, store time zone), inclusive.', type: 'string')]
    #[QueryParameter('to', description: 'Last day (Y-m-d, store time zone), inclusive.', type: 'string')]
    #[QueryParameter('q', description: 'Start of the order number (short code) as people read it, in any case, 1-20 characters: `ORD-AB12CD`, `ordab12`, `ab12` and `#ORD-AB12CD` all find ORD-AB12CD.', type: 'string')]
    #[QueryParameter('per_page', description: 'Page size, 1-100 (larger values are capped).', type: 'int', default: self::DEFAULT_PER_PAGE)]
    #[QueryParameter('cursor', description: '`meta.next_cursor` of the previous page.', type: 'string')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: list<' . self::ORDER . '>, meta: array{next_cursor: string|null, per_page: int}}')]
    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $statuses = OrderStatus::cases();
        $request->validate([
            'branch_id' => 'nullable|string|max:20',
            'scope' => 'nullable|string|in:active,history',
            'status' => 'nullable|string|max:200',
            'type' => ['nullable', 'string', Rule::in(array_map(fn (OrderType $type) => $type->value, OrderType::cases()))],
            'channel' => ['nullable', 'string', Rule::in(array_map(fn (OrderChannel $channel) => $channel->value, OrderChannel::cases()))],
            'date' => 'nullable|date_format:Y-m-d|prohibits:from,to',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'q' => ['nullable', 'string', 'max:20', 'regex:/^#?[A-Za-z0-9]+(?:-[A-Za-z0-9]*)?$/D'],
            'per_page' => 'nullable|integer|min:1',
            'cursor' => 'nullable|string|max:200',
        ], [
            'date.date_format' => "Sana Y-m-d ko'rinishida bo'lishi kerak.",
            'from.date_format' => "Sana Y-m-d ko'rinishida bo'lishi kerak.",
            'to.date_format' => "Sana Y-m-d ko'rinishida bo'lishi kerak.",
            'to.after_or_equal' => "Tugash sanasi boshlanish sanasidan oldin bo'lishi mumkin emas.",
            'q.regex' => "Buyurtma raqamida faqat harf, raqam va bitta chiziqcha bo'ladi.",
        ]);

        $wanted = [];
        foreach (array_filter(explode(',', (string) $request->query('status', ''))) as $value) {
            $status = OrderStatus::tryFrom(trim($value));
            if ($status === null) {
                throw ValidationException::withMessages(['status' => "Noto'g'ri holat: " . Str::limit(trim($value), 30)]);
            }
            $wanted[] = $status->value;
        }

        $query = $this->scope->query($user);

        if (($branchId = $request->query('branch_id')) !== null) {
            $query->where('orders.branch_id', $this->branch($user, $branchId)->id);
        }

        $scope = $request->query('scope');
        if ($scope !== null) {
            $finished = array_map(fn (OrderStatus $status) => $status->value, OrderQueryService::TERMINAL_STATUSES);
            $inScope = $scope === 'history'
                ? $finished
                : array_values(array_diff(array_map(fn (OrderStatus $status) => $status->value, $statuses), $finished));
            $wanted = $wanted === [] ? $inScope : array_values(array_intersect($wanted, $inScope));
            if ($wanted === []) {
                $query->whereRaw('1 = 0');
            }
        }
        if ($wanted !== []) {
            $query->whereIn('orders.status', array_values(array_unique($wanted)));
        }

        $query->when($request->query('type'), fn ($q, $type) => $q->where('orders.order_type', $type))
            ->when($request->query('channel'), fn ($q, $channel) => $q->where('orders.channel', $channel));

        $this->applyDates($request, $user, $query);

        $perPage = min((int) ($request->query('per_page') ?? self::DEFAULT_PER_PAGE), self::MAX_PER_PAGE);

        $cursor = $request->query('cursor');
        $exact = null;
        if ($code = (string) $request->query('q')) {
            // The order with this very number opens the first page, however old it is
            if ($cursor === null && ($whole = OrderCodeSearch::whole($code)) !== null) {
                $exact = $query->clone()->with($this->presenter->relationsFor($user))->where('orders.short_code', $whole)->first();
            }
            OrderCodeSearch::narrow($query, $code);
        }

        if ($cursor !== null) {
            $after = is_string($cursor) ? $this->orders->decodeCursor($cursor) : null;
            if ($after === null) {
                throw ValidationException::withMessages(['cursor' => "Noto'g'ri yoki eskirgan cursor. Ro'yxatni boshidan yuklang."]);
            }
            // A row comparison, so PostgreSQL seeks the (…, created_at, id) index instead of filtering newer rows
            $query->whereRaw('(orders.created_at, orders.id) < (?, ?)', [$after['created_at'], $after['id']]);
        }

        $left = $perPage - ($exact !== null ? 1 : 0);
        $rows = $query->tap(OnlineTillPayment::withHeld(...))->with($this->presenter->relationsFor($user))
            ->orderByDesc('orders.created_at')
            ->orderByDesc('orders.id')
            ->limit($left + 1)
            ->get();
        $page = $rows->take($left)->values();
        // A page of one is full with it: the rest starts from the top
        $last = $left > 0 ? $page->last() : $this->orders->beforeAll();

        if ($exact !== null) {
            $page->prepend($exact);
        }

        return response()->json([
            'success' => true,
            'message' => '',
            'data' => $page->tap(\App\Domain\Fleet\FleetLine::prepare(...))->map(fn (Order $order) => $this->presenter->order($order, $user))->all(),
            'meta' => [
                'next_cursor' => $rows->count() > $left && $last ? $this->orders->encodeCursor($last) : null,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * One order for staff (detail)
     *
     * Items with modifiers, weights and kitchen state, notes, every timestamp and the status history. 404 for an order
     * of another store or of a branch the caller does not work in. Owner decision 4: `refund_by` is `store_own_account`
     * once a refund of money paid into the store's own provider account was recorded (the store gives it back from its
     * own cabinet: RIZQIM holds none of it), `store_cash` for the cash of its till (L wave; `refund_due`: how much is
     * still to be given back, `can_mark_cash_refunded`: this person may record it here), else null; `refund_returned` whether that refund is done (the provider's
     * cancel arrived, or a RIZQIM team member recorded the store's refund: show "refunded", never "refund it" again),
     * null when there is no such refund. `till_refund_due`: money a till took for the order (an online pickup paid at the till,
     * cancelled since) goes back at the till, on its bill: what is left of it ("0.00": all of it went back); null: no such
     * money. Phase 8: `accepted_by`: the member of the store's staff who accepted the order
     * (null: nobody yet, or not one of them), and `next_statuses`: what this person may set now (draw a button
     * for each; empty: none) with POST /staff/orders/{uuid}/status, `courier_assigned` with POST
     * /orders/{uuid}/assign-courier; both only in a store with the partner app.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::DETAIL . '}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        $user = $this->user($request);
        $order = $this->find($user, $uuid, Permission::ORDERS_VIEW);

        return $this->success($this->presenter->order($order, $user, true));
    }

    /**
     * The cash was given back (a store without a till)
     *
     * L wave: records that the store handed the customer the cash of this marketplace order (`refund_by: store_cash`,
     * `refund_due` above zero; shown when `can_mark_cash_refunded`), once and for the whole sum; the customer is told. A
     * branch with a till pays from its open shift instead (POST /pos/order-refunds/{uuid}/pay): 409 `use_till`. 409
     * `already_returned`, `nothing_to_return`, `till_money` (a till took it: it goes back on its bill). Needs pos.refund; not for a staff PIN session. Answers the order's detail.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::DETAIL . '}')]
    #[ApiDocResponse(409, 'use_till, already_returned, nothing_to_return, till_money (data.reason)', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function cashRefunded(Request $request, string $uuid): JsonResponse
    {
        $user = $this->user($request);
        $order = $this->find($user, $uuid, Permission::POS_REFUND);
        app(\App\Services\Payment\StoreCashRefunds::class)->markByStore($order, $user);

        return $this->success($this->presenter->order($order->refresh(), $user, true), 'Belgilandi: pul mijozga qaytarildi.');
    }

    /**
     * Change an order's status (staff)
     *
     * By permission (docs/AUTH.md §6): orders.manage (owner, manager, cashier, waiter) accepts, starts, marks ready and
     * hands over (pickup, hall: delivered); a cook (kitchen.manage) only starts cooking (accepted → preparing) and marks
     * ready (preparing → ready); cancelling or rejecting needs orders.cancel and a `reason`. The order's state machine
     * decides what can follow what (422 otherwise). Couriers are assigned with POST /orders/{uuid}/assign-courier.
     * Marking an order ready marks all its lines ready in the kitchen. The same status again answers 200 unchanged.
     * P2-30: `on_the_way` (the assigned courier picked the order up: courier_assigned → on_the_way) with
     * orders.assign_courier; an order without an assigned courier is a 422 (assign one first).
     * Delivery stage 1, in a store with `self_delivery`: `on_the_way` of a `ready` delivery order without a courier with
     * orders.manage: whoever asks carries it (they become its `courier`) and marks it `delivered` too. Draw it by
     * `can_send_out` (no such key without the flag). Somebody else has taken it: the unchanged 200, whose message names
     * them; a courier was assigned meanwhile: 409 `stale`, whose message names the courier.
     * A POS order (pos_hall, pos_takeaway) is only moved through the kitchen here (accepted, preparing, ready): it ends
     * at the till (POST /pos/orders/{uuid}/close or /cancel), so `delivered`, `canceled`, `rejected` and `on_the_way`
     * are a 422 with `data.reason` `pos_order`.
     * An online order nobody has paid yet (`awaits_payment`) cannot be accepted: 422 with `data.reason` `awaiting_payment`.
     * Phase 8: `expect_status` (optional): the status the person saw when they decided. The order has another one by
     * now: 409 with `data.reason` `stale` and the `status` it has, nothing changed. The status it already has asked for
     * again is still the unchanged 200. Left out: nothing is compared.
     * `refund` and `paid_amount` (optional, only read when cancelling or rejecting): the two fields of the cancel preview
     * the person was shown. Other money by now (a payment landed): 409 `stale` with the new preview in `data.preview`,
     * nothing changed: show it and let the person decide again. Left out: not compared.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::DETAIL . '}')]
    #[ApiDocResponse(409, 'stale: the order no longer has `expect_status`, or its money is not `refund` / `paid_amount` any more (`data.preview`: the new cancel preview); in a store with the courier app also the refusals of a delivery', type: \App\Domain\Partner\Http\PartnerShapes::ERROR)]
    public function updateStatus(Request $request, string $uuid): JsonResponse
    {
        $user = $this->user($request);

        $request->validate([
            'status' => 'required|string|in:accepted,preparing,ready,on_the_way,delivered,canceled,rejected',
            'reason' => ['nullable', 'required_if:status,canceled,rejected', 'string', Rule::in(CancelReason::staffValues())],
            'note' => 'nullable|string|max:500',
            'expect_status' => ['nullable', 'string', Rule::in(array_column(OrderStatus::cases(), 'value'))],
            'refund' => ['nullable', 'string', Rule::in(array_column(RefundRoute::cases(), 'value'))],
            'paid_amount' => ['nullable', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/D'],
        ], [
            'refund.*' => "Pul qaytarish turi noto'g'ri.",
            'paid_amount.*' => "Qaytariladigan summa noto'g'ri.",
            'expect_status.*' => "Kutilgan holat noto'g'ri.",
            'reason.required_if' => 'Bekor qilish sababini tanlang.',
            'reason.in' => "Bekor qilish sababi noto'g'ri.",
            'note.max' => "Izoh ko'pi bilan 500 belgi bo'lishi mumkin.",
        ]);

        $order = $this->find($user, $uuid, Permission::ORDERS_VIEW);
        $status = OrderStatus::from((string) $request->input('status'));

        // P2-30: the pick-up is the assigned courier's; with none assigned the state machine would pick one by itself.
        // Delivery stage 1: or, in a store with `self_delivery`, whoever sends a ready order off carries it themself
        $self = $status === OrderStatus::ON_THE_WAY && app(SelfDelivery::class)->offers($order, $user);
        if ($status === OrderStatus::ON_THE_WAY && $order->status !== OrderStatus::ON_THE_WAY && !$self) {
            if (!$this->scope->allows($user, Permission::ORDERS_ASSIGN_COURIER, $order)) {
                return $this->error('Ruxsat etilmagan', [], 403);
            }
            if ($order->courier_id === null) {
                return $this->error('Avval buyurtmaga kuryer biriktiring.', ['reason' => 'courier_required'], 422);
            }
        }

        try {
            $result = $this->orderStatus->transition($order, $status, $user, [
                'cancel_reason' => $status->isCancellation() ? $request->input('reason') : null,
                'cancel_note' => $status->isCancellation() ? $request->input('note') : null,
                'notes' => "Xodim holatni o'zgartirdi: {$status->value} ({$user->name})",
                'staff_request' => true,
                SelfDelivery::OPTION => $self,
                // Called back to the kitchen meanwhile: it does not leave with whoever saw it ready
                'expect' => OrderStatus::tryFrom((string) $request->input('expect_status')) ?? ($self ? OrderStatus::READY : null),
                'expect_money' => [
                    'refund' => RefundRoute::tryFrom((string) $request->input('refund')),
                    'amount' => $request->filled('paid_amount') ? Money::of((string) $request->input('paid_amount')) : null,
                ],
            ]);
        } catch (OrderTransitionException $e) {
            if ($e->reason === 'reason') {
                throw ValidationException::withMessages(['reason' => $e->getMessage()]);
            }

            // Phase 7 (K0): a 409 (a DeliveryTracker's refusal) with its reason and data, as PUT /orders/{uuid}/status
            return $this->error($e->getMessage(), in_array($e->reason, ['pos_order', 'awaiting_payment'], true) ? ['reason' => $e->reason] : $e->answerData(), $e->status);
        }

        // P2-33: not for a quiet kitchen correction (ready again after a recall)
        if ($result->changed && !$result->quiet) {
            $this->alerts->statusChanged($result->order, $status->value);
        }

        return $this->success(
            $this->presenter->order($result->order->fresh() ?? $result->order, $user, true),
            $result->changed ? 'Buyurtma holati yangilandi.' : (SelfDelivery::takenText($result->order, $user) ?? 'Buyurtma allaqachon shu holatda.')
        );
    }

    /**
     * Kitchen display tickets
     *
     * The orders the kitchen is cooking (accepted and preparing; with `include_ready=1` also the ready ones not yet
     * handed over), oldest first, at most 200 (`meta.truncated`). P2-33: also an order a courier was assigned to while
     * it was cooking (courier_assigned) as long as a line is still pending; with `include_ready=1` every
     * courier_assigned order (the courier has not picked it up yet). Each ticket: lines with modifiers and
     * quantities/weights, each line's kitchen state, the notes (phone numbers masked), when it came in and was
     * accepted, and `waiting_seconds`. No customer data, no prices. Needs kitchen.manage or orders.view.
     *
     * P3-26: with `canceled_within` (minutes, 1–60) the orders cancelled or rejected within that time that had
     * reached the kitchen (a line sent, or an online order accepted) are listed too, after the live ones, with their
     * `status` (canceled / rejected) and `canceled_at`, their lines as they were (voided ones with `voided_at`), so a
     * display strikes them through instead of losing them; `canceled_at` is null on a live ticket.
     *
     * P6-13: a counter order paid first is closed (delivered) while its queue number is still `preparing`: it stays
     * listed (with `include_ready=1` also while `ready`) until the number is handed over. While a line the kitchen sees
     * is still to cook (sent or recalled, a held pre-order line with its due time) it is never dropped; once every
     * such line is done, a number nobody handed over stays at most ORDERS_KDS_CLOSED_COUNTER_MINUTES (default 240)
     * after the latest of: closed, fired (a pickup for later), its last line ready.
     *
     * P6-33 (KDS v2): each line carries its time target (`target_seconds`: the dish's own, else its station's; null:
     * none) and `late` (now − when it reached the kitchen > target; a done line: its ready time). With the module
     * `kds_expo` and an expo station, an order cooked on several stations carries `assembly` (the expo screen: which
     * stations are done, `waiting` once all are, `assembled_at`); it stays `preparing` until the expo bumps it.
     */
    #[Group('Kitchen')]
    #[QueryParameter('branch_id', description: 'One branch; omit for every branch the caller works in (a branch terminal: its branch).', type: 'int')]
    #[QueryParameter('include_ready', description: '1 (or true) to also list orders that are ready but not handed over yet.', type: 'bool')]
    #[QueryParameter('canceled_within', description: 'Minutes (1-60): also list the orders cancelled or rejected that long ago at most, with canceled_at.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: list<' . self::TICKET . '>, meta: array{truncated: bool}}')]
    public function tickets(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $request->validate([
            'branch_id' => 'nullable|string|max:20',
            // Review P3-35: `true`/`false` as a query string carries them too (1/0 as before)
            'include_ready' => ['nullable', Rule::in(['0', '1', 'true', 'false'])],
            'canceled_within' => 'nullable|integer|min:1|max:' . self::CANCELED_WITHIN_MAX,
        ], [
            'canceled_within.*' => "Bekor qilingan buyurtmalar davri 1 dan " . self::CANCELED_WITHIN_MAX . " daqiqagacha bo'lishi kerak.",
        ]);

        $includeReady = $request->boolean('include_ready');
        $statuses = [OrderStatus::ACCEPTED->value, OrderStatus::PREPARING->value];
        if ($includeReady) {
            $statuses[] = OrderStatus::READY->value;
            $statuses[] = OrderStatus::COURIER_ASSIGNED->value;
        }

        // Wave M1: a paid counter order whose number was never handed over stays on the board this long after it was
        // closed (or, a pickup for later, fired), not a whole day: a board that is never bumped no longer grows with
        // the day's orders (and pushes the newest ones past the cap)
        $counterSince = now()->subMinutes(max(1, (int) config('orders.kitchen_board.closed_counter_minutes', 240)));

        // P2-33: keyed on the lines too: a courier was assigned while the kitchen was still cooking, so the order is
        // courier_assigned with lines still pending; it stays on the display until they are bumped
        // Wave X: the branches whose paid table orders may still be on the board (the user's, or the one asked for)
        $branchIds = $this->scope->branchIds($user);
        $tableBranches = \App\Models\Branch::query()->where('store_id', (int) $user->store_id)
            ->when($branchIds !== null, fn ($branches) => $branches->whereIn('id', $branchIds))
            ->when($request->query('branch_id') !== null, fn ($branches) => $branches->whereKey($this->branch($user, (string) $request->query('branch_id'))->id))
            ->orderBy('id')->limit(50)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $query = $this->scope->query($user)->where(function ($query) use ($statuses, $includeReady, $counterSince, $tableBranches) {
            $query->whereIn('orders.status', $statuses);
            // P6-13: a counter order paid first is closed (delivered) while the kitchen still cooks its queue number
            // (a finished number never handed over drops off after orders.kitchen_board.closed_counter_minutes)
            $query->orWhere(fn ($query) => $query->where('orders.status', OrderStatus::DELIVERED->value)
                ->whereIn('orders.channel', [OrderChannel::POS_HALL->value, OrderChannel::POS_TAKEAWAY->value])
                ->whereIn('orders.pickup_status', $includeReady ? ['preparing', 'ready'] : ['preparing'])
                // Review R1-1: the window only bounds a FINISHED number nobody handed over. A line the kitchen still has
                // to cook (sent or recalled and not ready, a held pre-order line before or after its due time, a line
                // fired later) keeps the ticket however long ago the order was closed; once every such line is done
                // the window counts from the latest of: closed, fired (P6-34, a pickup for later), its last line ready
                ->where(fn ($query) => $query->where('orders.closed_at', '>=', $counterSince)
                    ->orWhere('orders.kitchen_fired_at', '>=', $counterSince)
                    ->orWhereExists(fn ($lines) => $lines->selectRaw('1')->from('order_items')
                        ->whereColumn('order_items.order_id', 'orders.id')
                        ->whereNull('order_items.deleted_at')
                        ->where(fn ($line) => $line
                            // Still to cook, and on the board (StaffOrderPresenter::kitchenSees)
                            ->where(fn ($line) => $line->whereIn('order_items.kitchen_status', \App\Enums\KitchenItemStatus::cookingValues())
                                ->where(fn ($line) => $line->whereNotNull('order_items.sent_at')
                                    ->orWhereNull('order_items.fire_mode')
                                    ->orWhere(fn ($line) => $line->where('order_items.fire_mode', \App\Enums\FireMode::HOLD->value)->whereNotNull('order_items.due_at'))))
                            // Or done within the window
                            ->orWhere(fn ($line) => $line->whereIn('order_items.kitchen_status', \App\Enums\KitchenItemStatus::doneValues())
                                ->where('order_items.ready_at', '>=', $counterSince))))));
            // Wave X: a hall order at a table paid early keeps its ticket while a sent line is still to cook, for the
            // same window after its payment (PaidTableKitchen); in both lists (a line to cook is never "ready")
            $query->orWhere(fn ($query) => \App\Domain\Pos\Kitchen\PaidTableKitchen::scope($query, $tableBranches));
            if (!$includeReady) {
                $query->orWhere(fn ($query) => $query->where('orders.status', OrderStatus::COURIER_ASSIGNED->value)
                    ->whereExists(fn ($lines) => $lines->selectRaw('1')->from('order_items')
                        ->whereColumn('order_items.order_id', 'orders.id')
                        ->where('order_items.kitchen_status', \App\Enums\KitchenItemStatus::PENDING->value)));
            }
        });
        if (($branchId = $request->query('branch_id')) !== null) {
            $query->where('orders.branch_id', $this->branch($user, $branchId)->id);
        }

        // P3-12: a POS order reaches the kitchen line by line: listed once a line was sent, or a held pre-order line
        // has its due time (StaffOrderPresenter::kitchenSees); online orders as before
        $query->where(fn ($query) => $query->whereNotIn('orders.channel', [OrderChannel::POS_HALL->value, OrderChannel::POS_TAKEAWAY->value])
            ->orWhereExists(fn ($lines) => $lines->selectRaw('1')->from('order_items')
                ->whereColumn('order_items.order_id', 'orders.id')
                ->whereNull('order_items.deleted_at')
                ->where(fn ($line) => $line->whereNotNull('order_items.sent_at')
                    ->orWhere(fn ($line) => $line->where('order_items.fire_mode', \App\Enums\FireMode::HOLD->value)
                        ->whereNotNull('order_items.due_at')
                        ->where('order_items.kitchen_status', '!=', \App\Enums\KitchenItemStatus::VOID->value)))));
        // P6-34: an online pickup for later reaches the kitchen at its kitchen time (ScheduledPickup)
        $query->where(fn ($query) => $query->whereNull('orders.kitchen_fire_at')->orWhereNotNull('orders.kitchen_fired_at')->orWhere('orders.kitchen_fire_at', '<=', now()));

        // Wave M2: a pickup for later appears on the board at its kitchen time with no write, so this answer's ETag
        // stops validating then (ConditionalGet), not only after the route's max-age
        $nextFire = $this->scope->query($user)
            ->when($request->query('branch_id') !== null, fn ($q) => $q->where('orders.branch_id', RowId::parse($request->query('branch_id'))))
            ->whereNull('orders.kitchen_fired_at')
            ->where('orders.kitchen_fire_at', '>', now())
            ->min('orders.kitchen_fire_at');
        if ($nextFire !== null) {
            ConditionalGet::validUntil($request, Carbon::parse($nextFire));
        }

        // Review M1: the cap takes the orders still open before the paid tables kept for a forgotten line (those
        // never push a live ticket off the board); what is listed is shown by time as before
        $rows = $query->with(StaffOrderPresenter::RELATIONS)
            ->orderByRaw(\App\Domain\Pos\Kitchen\PaidTableKitchen::rankSql())
            ->orderBy('orders.created_at')
            ->orderBy('orders.id')
            ->limit(self::TICKETS_CAP + 1)
            ->get();
        $truncated = $rows->count() > self::TICKETS_CAP;
        $rows = $rows->take(self::TICKETS_CAP)->sort(fn (Order $a, Order $b) => [$a->created_at, $a->id] <=> [$b->created_at, $b->id])->values();
        $now = now();

        // P3-26: what the kitchen lost lately (a cancelled or rejected order), so the display strikes it through
        if ($request->filled('canceled_within') && !$truncated) {
            $rows = $rows->concat($this->recentlyCanceled($user, $request, $request->integer('canceled_within'), self::TICKETS_CAP + 1 - $rows->count()));
            $truncated = $rows->count() > self::TICKETS_CAP;
        }

        $listed = $rows->take(self::TICKETS_CAP)->values();
        $this->presenter->takeNextLateAt();
        $data = $listed->map(fn (Order $order) => $this->presenter->ticket($order, $now))->all();

        // Wave M2: the body also changes by the clock alone; the ETag stops validating at the first such moment
        foreach ([
            $this->presenter->takeNextLateAt(),
            $this->counterLeavesAt($listed, $includeReady, $now),
            $this->paidTableLeavesAt($listed),
            $request->filled('canceled_within') ? $this->canceledLeavesAt($listed, $request->integer('canceled_within'), $now) : null,
        ] as $at) {
            if ($at !== null) {
                ConditionalGet::validUntil($request, $at);
            }
        }

        return response()->json([
            'success' => true,
            'message' => '',
            'data' => $data,
            'meta' => ['truncated' => $truncated],
        ]);
    }

    /**
     * Wave M2: the first moment a listed counter order paid first (closed while its number is still on the board)
     * drops off by the closed-counter window alone: the latest of closed, fired and its last line ready, plus the
     * window (the tickets() query). A moment already past means a line still to cook keeps it (it leaves on a write).
     *
     * @param  \Illuminate\Support\Collection<int, Order>  $listed
     */
    protected function counterLeavesAt(\Illuminate\Support\Collection $listed, bool $includeReady, Carbon $now): ?Carbon
    {
        $pickup = $includeReady ? ['preparing', 'ready'] : ['preparing'];
        $counter = $listed->filter(fn (Order $order) => $order->status === OrderStatus::DELIVERED
            && in_array($order->channel, [OrderChannel::POS_HALL, OrderChannel::POS_TAKEAWAY], true)
            && in_array($order->getAttribute('pickup_status'), $pickup, true));
        if ($counter->isEmpty()) {
            return null;
        }

        // Every line row, combo parts included, as the query counts them
        $lastReady = \Illuminate\Support\Facades\DB::table('order_items')
            ->whereIn('order_id', $counter->map(fn (Order $order) => (int) $order->id)->values()->all())
            ->whereNull('deleted_at')
            ->whereIn('kitchen_status', \App\Enums\KitchenItemStatus::doneValues())
            ->groupBy('order_id')
            ->selectRaw('order_id, max(ready_at) as last_ready')
            ->pluck('last_ready', 'order_id');
        $window = max(1, (int) config('orders.kitchen_board.closed_counter_minutes', 240));

        $first = null;
        foreach ($counter as $order) {
            $latest = null;
            foreach ([$order->getAttribute('closed_at'), $order->getAttribute('kitchen_fired_at'), $lastReady[$order->id] ?? null] as $value) {
                if ($value !== null) {
                    $at = Carbon::parse($value);
                    $latest = $latest === null || $at->greaterThan($latest) ? $at : $latest;
                }
            }
            // Listed while latest >= now − window: gone right after latest + window
            $leaves = $latest?->copy()->addMinutes($window);
            if ($leaves !== null && $leaves->greaterThanOrEqualTo($now) && ($first === null || $leaves->lessThan($first))) {
                $first = $leaves;
            }
        }

        return $first;
    }

    /**
     * Wave X: the first moment a listed table order paid early (PaidTableKitchen) drops off by the clock alone: the
     * window after its payment.
     *
     * @param  \Illuminate\Support\Collection<int, Order>  $listed
     */
    protected function paidTableLeavesAt(\Illuminate\Support\Collection $listed): ?Carbon
    {
        $times = \App\Domain\Pos\Kitchen\PaidTableKitchen::leaveTimes($listed);

        return $times === [] ? null : Carbon::instance(min($times));
    }

    /**
     * Wave M2: the first moment a listed cancelled or rejected order leaves the `canceled_within` list by the clock
     * alone: its latest cancellation plus the look-back (recentlyCanceled()).
     *
     * @param  \Illuminate\Support\Collection<int, Order>  $listed
     */
    protected function canceledLeavesAt(\Illuminate\Support\Collection $listed, int $minutes, Carbon $now): ?Carbon
    {
        $cancelled = $listed->filter(fn (Order $order) => $order->status->isCancellation());
        if ($cancelled->isEmpty()) {
            return null;
        }

        $first = null;
        $latest = \Illuminate\Support\Facades\DB::table('order_status_histories')
            ->whereIn('order_id', $cancelled->map(fn (Order $order) => (int) $order->id)->values()->all())
            ->whereIn('status', [OrderStatus::CANCELED->value, OrderStatus::REJECTED->value])
            ->groupBy('order_id')
            ->selectRaw('order_id, max(created_at) as cancelled_at')
            ->pluck('cancelled_at');
        foreach ($latest as $value) {
            $leaves = Carbon::parse((string) $value)->addMinutes($minutes);
            if ($leaves->greaterThanOrEqualTo($now) && ($first === null || $leaves->lessThan($first))) {
                $first = $leaves;
            }
        }

        return $first;
    }

    /**
     * Bump a line ready (kitchen display)
     *
     * The line is ready (kitchen.manage). The first bump of an accepted order starts it (preparing). When every line is
     * ready a delivery or pickup order becomes ready by itself; a hall order (dine_in) stays preparing until it is
     * closed. P2-33: a courier_assigned order (a courier was assigned while it was cooking) takes bumps too, with no
     * status move. 422 when the order is not in the kitchen (new, ready, on its way, finished). Bumping a ready line
     * again answers 200 unchanged. P3-26: a held pre-order line with a due time (fire_mode hold, `due_at`, not sent yet)
     * may be bumped before the till sends it — ready implies sent: it gets its station and `sent_at` now and the POS
     * order's version moves. Returns the ticket.
     */
    #[Group('Kitchen')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::TICKET . '}')]
    public function bumpItem(Request $request, string $uuid, string $item): JsonResponse
    {
        return $this->kitchenChange($request, $uuid, $item, true);
    }

    /**
     * Recall a line (kitchen display)
     *
     * Undo a mistaken bump: the line is back to pending (kitchen.manage). While the order is accepted or preparing,
     * and (P2-30) while it is ready but not yet with a courier or handed over: the order goes back to preparing
     * (`order.status_changed` and the history say so). P2-33: while a courier is assigned (courier_assigned) the line
     * is recalled with no status move. 422 once it is on its way or finished. Returns the ticket.
     */
    #[Group('Kitchen')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::TICKET . '}')]
    public function recallItem(Request $request, string $uuid, string $item): JsonResponse
    {
        return $this->kitchenChange($request, $uuid, $item, false);
    }

    protected function kitchenChange(Request $request, string $uuid, string $itemId, bool $ready): JsonResponse
    {
        $user = $this->user($request);
        // kitchen.manage itself is the route's (403); here its branch: another branch's order is a 404
        $order = $this->find($user, $uuid, Permission::KITCHEN_MANAGE);

        $id = RowId::parse($itemId);
        // P6-31: a combo part's kitchen line too (each part is bumped on its own station)
        $item = $id !== null ? OrderItem::withComboParts()->where('order_id', $order->id)->find($id) : null;
        if (!$item) {
            return $this->error('Taom topilmadi.', [], 404);
        }

        try {
            $result = $ready ? $this->kitchen->bump($order, $item, $user) : $this->kitchen->recall($order, $item, $user);
        } catch (OrderTransitionException $e) {
            return $this->error($e->getMessage(), ['reason' => $e->reason], $e->status);
        }

        foreach ($result['statuses'] as $status) {
            $this->alerts->statusChanged($result['order'], $status->value);
        }

        $fresh = $result['order']->fresh() ?? $result['order'];

        return $this->success(
            $this->presenter->ticket($fresh),
            $result['changed'] ? ($ready ? 'Taom tayyor.' : 'Taom qaytarildi.') : "O'zgarish yo'q."
        );
    }

    /**
     * P3-26: orders of the caller's branches cancelled or rejected in the last $minutes that had reached the kitchen: a
     * POS order with a sent line, an online order that was accepted. Newest last.
     *
     * @return \Illuminate\Support\Collection<int, Order>
     */
    protected function recentlyCanceled(User $user, Request $request, int $minutes, int $limit): \Illuminate\Support\Collection
    {
        $since = now()->subMinutes($minutes);
        $cancelled = [OrderStatus::CANCELED->value, OrderStatus::REJECTED->value];
        $pos = [OrderChannel::POS_HALL->value, OrderChannel::POS_TAKEAWAY->value];

        $query = $this->scope->query($user)
            ->whereIn('orders.status', $cancelled)
            ->whereExists(fn ($history) => $history->selectRaw('1')->from('order_status_histories')
                ->whereColumn('order_status_histories.order_id', 'orders.id')
                ->whereIn('order_status_histories.status', $cancelled)
                ->where('order_status_histories.created_at', '>=', $since))
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->whereIn('orders.channel', $pos)
                    ->whereExists(fn ($lines) => $lines->selectRaw('1')->from('order_items')
                        ->whereColumn('order_items.order_id', 'orders.id')
                        ->whereNotNull('order_items.sent_at')))
                ->orWhere(fn ($query) => $query->whereNotIn('orders.channel', $pos)
                    ->whereExists(fn ($history) => $history->selectRaw('1')->from('order_status_histories')
                        ->whereColumn('order_status_histories.order_id', 'orders.id')
                        ->where('order_status_histories.status', OrderStatus::ACCEPTED->value))));
        if (($branchId = $request->query('branch_id')) !== null) {
            $query->where('orders.branch_id', $this->branch($user, $branchId)->id);
        }

        return $query->with(StaffOrderPresenter::RELATIONS)
            ->orderBy('orders.updated_at')
            ->orderBy('orders.id')
            ->limit(max(0, $limit))
            ->get();
    }

    protected function user(Request $request): User
    {
        $user = $request->user();
        if (!$user instanceof User || !$this->scope->isStoreStaff($user)) {
            throw new HttpResponseException($this->error('Ruxsat etilmagan', [], 403));
        }

        return $user;
    }

    /**
     * The order behind a uuid when the caller holds $permission for it (store, branch, terminal branch); 404 otherwise.
     */
    protected function find(User $user, string $uuid, Permission $permission): Order
    {
        $order = Str::isUuid($uuid) ? Order::where('uuid', $uuid)->first() : null;

        if (!$order || !$this->scope->allows($user, $permission, $order)) {
            throw new HttpResponseException($this->error('Buyurtma topilmadi yoki sizning filialingizga tegishli emas.', [], 404));
        }

        return $order;
    }

    /**
     * The branch filter: a branch of the caller's store (404 otherwise) the caller works in (403 otherwise).
     */
    protected function branch(User $user, mixed $branchId): Branch
    {
        $id = RowId::parse($branchId);
        if ($id === null) {
            throw ValidationException::withMessages(['branch_id' => "Filial noto'g'ri."]);
        }

        $branch = Branch::where('store_id', $user->store_id)->find($id);
        if (!$branch) {
            throw new HttpResponseException($this->error('Filial topilmadi.', [], 404));
        }

        if (!$this->scope->allowsBranch($user, Permission::ORDERS_VIEW, $branch)) {
            throw new HttpResponseException($this->error('Ruxsat etilmagan', [], 403));
        }

        return $branch;
    }

    /**
     * date, or from/to: whole days in the store's time zone, at most MAX_RANGE_DAYS.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Order>  $query
     */
    protected function applyDates(Request $request, User $user, $query): void
    {
        $from = $request->query('date') ?? $request->query('from');
        $to = $request->query('date') ?? $request->query('to');
        if ($from === null && $to === null) {
            return;
        }

        // P2-33: an unknown stored time zone falls back to Asia/Tashkent (as the reports) instead of a 500
        $timezone = \App\Support\StoreTimezone::of($user->store);
        $start = $from !== null ? Carbon::createFromFormat('!Y-m-d', (string) $from, $timezone) : null;
        $end = $to !== null ? Carbon::createFromFormat('!Y-m-d', (string) $to, $timezone)?->addDay() : null;

        if ($start && $end && $start->diffInDays($end) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages(['to' => "Davr ko'pi bilan " . self::MAX_RANGE_DAYS . " kun bo'lishi mumkin."]);
        }

        if ($start) {
            $query->where('orders.created_at', '>=', $start->utc());
        }
        if ($end) {
            $query->where('orders.created_at', '<', $end->utc());
        }
    }
}
