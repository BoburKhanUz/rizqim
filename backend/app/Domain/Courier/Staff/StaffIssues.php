<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Deliveries\CourierDeliveryTracker;
use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Deliveries\DeliveryFoods;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Deliveries\FoodWord;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Notify\CashNotices;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.2, 5.3, 7.3): the sync issues the staff decide about.
 */
class StaffIssues
{
    public const PAGE = 50;

    private const RELATIONS = ['courier:id,name', 'resolver:id,name', 'delivery:id,uuid,order_id,cash_booking,cash_to_collect,pay_mode', 'delivery.order:id,uuid,short_code,status,courier_id'];

    public function __construct(
        private readonly OrderStatusService $orders,
        private readonly DeliveryAdoption $adoption,
        private readonly PermissionService $permissions,
        private readonly AuditLogger $audit,
        private readonly CourierCashBook $cash,
        private readonly DeliveryFoods $foods,
    ) {}

    /**
     * The open ones oldest first, or the resolved ones, the latest decision first.
     *
     * @return array{issues: Collection<int, CourierSyncIssue>, next_cursor: string|null}
     */
    public function page(User $staff, bool $resolved, ?PageCursor $after): array
    {
        [$column, $direction, $compare] = $resolved ? ['resolved_at', 'desc', '<'] : ['created_at', 'asc', '>'];
        $rows = $this->query($staff)
            ->when($resolved, fn (Builder $query) => $query->whereNotNull('resolved_at'), fn (Builder $query) => $query->whereNull('resolved_at'))
            ->when($after !== null, fn (Builder $query) => $query->whereRaw("({$column}, id) {$compare} (?, ?)", [$after?->at, $after?->id]))
            ->with(self::RELATIONS)->orderBy($column, $direction)->orderBy('id', $direction)->limit(self::PAGE + 1)->get();
        $page = $rows->take(self::PAGE)->values();
        $last = $page->last();

        return [
            'issues' => $page,
            'next_cursor' => $rows->count() > self::PAGE && $last !== null ? PageCursor::write($last->getRawOriginal($column), (int) $last->id) : null,
        ];
    }

    /**
     * @throws CourierRefusal
     */
    public function resolve(User $staff, string $uuid, CourierIssueDecision $decision, ?string $note): CourierSyncIssue
    {
        $found = $this->query($staff)->where('uuid', $uuid)->first() ?? throw $this->notFound();
        $orderId = $found->delivery_id !== null ? Delivery::query()->whereKey($found->delivery_id)->value('order_id') : null;
        $order = $orderId !== null ? Order::query()->find($orderId) : null;

        // The order's row first, the issue's after it: as a sync that opens one
        $work = function (?Order $order) use ($found, $staff, $decision, $note) {
            $issue = CourierSyncIssue::query()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($issue->resolved_at !== null) {
                throw new CourierRefusal('Muammo allaqachon hal qilingan.', 409, 'already_resolved');
            }
            $allowed = $this->decisions($issue, $order);
            if (!in_array($decision, $allowed, true)) {
                throw new CourierRefusal("Bu muammo uchun bunday qaror yo'q.", 422, 'decision_not_allowed',
                    ['decisions' => array_map(fn (CourierIssueDecision $one) => $one->value, $allowed)]);
            }
            // K2: what became of a courier's cash is said by whoever answers for it, and booked
            if ($decision->isAboutCash() && $order !== null && $this->cash->active()) {
                if (!$this->permissions->allows($staff, Permission::COURIER_CASH_MANAGE, $order)) {
                    throw CourierRefusal::forbidden();
                }
                $this->cash->settledIssue($issue, $decision, $staff);
            }
            if ($decision === CourierIssueDecision::MARK_DELIVERED && $order !== null) {
                $this->deliver($order, $issue, $staff);
            }
            $issue->update([
                'resolved_by' => $staff->id,
                'resolved_at' => now(),
                'decision' => $decision,
                'payload' => array_filter(['note' => $note], fn ($value) => $value !== null && $value !== '') + $issue->payload,
            ]);
            $this->audit->record('delivery.issue_resolved', $order ?? $issue, [], [], array_filter([
                'short_code' => $order?->short_code,
                'issue_uuid' => $issue->uuid,
                'reason' => $issue->reason->value,
                'decision' => $decision->value,
                'courier_id' => $issue->courier_id,
                // Not the note: it may name the customer, and nothing can be taken out of this journal. It is on the issue
            ], fn ($value) => $value !== null), ['actor' => $staff]);

            CashNotices::issueSettled($issue);

            return $issue->load(self::RELATIONS);
        };

        try {
            return $order !== null ? $this->orders->locked($order, $work) : DB::transaction(fn () => $work(null));
        } catch (OrderTransitionException $e) {
            throw StaffDeliveries::refusal($e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function shape(CourierSyncIssue $issue): array
    {
        $order = $issue->delivery?->order;
        $note = $issue->payload['note'] ?? null;

        return [
            'uuid' => (string) $issue->uuid,
            'type' => $issue->type->value,
            'reason' => $issue->reason->value,
            'created_at' => $issue->created_at?->toJSON(),
            'courier' => ['id' => (int) $issue->courier_id, 'name' => (string) $issue->courier?->name],
            'delivery_uuid' => (string) $issue->delivery?->uuid,
            'order_uuid' => (string) $order?->uuid,
            'order_code' => (string) $order?->short_code,
            'decisions' => array_map(fn (CourierIssueDecision $one) => $one->value, $this->decisions($issue, $order)),
            'resolved_at' => $issue->resolved_at?->toJSON(),
            'decision' => $issue->decision?->value,
            'resolved_by' => $issue->resolver !== null ? ['id' => (int) $issue->resolver->id, 'name' => (string) $issue->resolver->name] : null,
            'note' => is_string($note) ? $note : null,
        ];
    }

    /**
     * What may be decided now. An order that was cancelled since cannot be delivered any more: a late word about it is then what it would
     * have been after the cancellation, food and perhaps cash of an order that is over (K2). Delivered by somebody
     * else meanwhile: whose the customer's cash is may still be said. The cash of an order that did not end unseen is not the holder's to keep: another courier
     * got the food, and that delivery books it; such an issue is only settled (CourierCashBook::closedUnseen), a debt that is left is a charge
     * by hand. Nor is there anything to keep of an order paid online, but where the fee is the courier's own.
     *
     * @return list<CourierIssueDecision>
     */
    private function decisions(CourierSyncIssue $issue, ?Order $order): array
    {
        $over = $order === null || in_array($order->status, [OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED], true);
        $decisions = $issue->reason->decisions();
        if ($issue->resolved_at !== null || !$this->cash->active() || $issue->delivery === null) {
            return array_values(array_filter($decisions, fn (CourierIssueDecision $one) => !($over && $one === CourierIssueDecision::MARK_DELIVERED)));
        }

        if (in_array(CourierIssueDecision::MARK_DELIVERED, $decisions, true)) {
            $decisions = match (true) {
                $over => CourierIssueReason::ORDER_CANCELED->decisions(),
                $order->status === OrderStatus::DELIVERED && (int) $order->courier_id !== (int) $issue->courier_id => CourierIssueReason::LOST_THEN_DELIVERED->decisions(),
                default => $decisions,
            };
        }
        if ($issue->reason === CourierIssueReason::LOST_THEN_DELIVERED && $issue->delivery->cash_booking === null) {
            // Asked after "the customer has their money back": it stays with them, whichever food it was
            $decisions = [CourierIssueDecision::DISMISS, CourierIssueDecision::CASH_RETURNED];
        }
        $elsewhere = $issue->reason === CourierIssueReason::CASH_UNSETTLED && $issue->delivery->cash_booking !== CashBooking::REVIEW;
        $nothing = $issue->reason !== CourierIssueReason::CASH_UNSETTLED
            && !Money::of($issue->delivery->cash_to_collect)->isPositive() && $issue->delivery->pay_mode !== CourierPayMode::DELIVERY_FEE;

        return array_values(array_filter($decisions, fn (CourierIssueDecision $one) => !(($elsewhere || $nothing) && $one === CourierIssueDecision::CASH_KEPT)));
    }

    /**
     * The order was delivered by the courier whose action came too late, or after it was taken from them: it is theirs again, on its way,
     * then delivered, with the food that was theirs (K2, DeliveryFoods): the cash is with them, and whoever has taken other food for the
     * order keeps that on their account. One whose late word was that they could not deliver it or brought it back did not: the courier who
     * has the order now did. Delivered already: nothing to do.
     */
    private function deliver(Order $order, CourierSyncIssue $issue, User $staff): void
    {
        if ($order->status === OrderStatus::DELIVERED) {
            return;
        }
        $delivery = $this->adoption->adopt($order);
        $options = [CourierDeliveryTracker::SOURCE => DeliveryEventSource::DISPATCH];
        $courierId = (int) $issue->courier_id;
        $theirs = $order->courier_id !== null && in_array($issue->type, [CourierOpType::FAILED, CourierOpType::RETURNED], true);
        $another = !$theirs && (int) $order->courier_id !== $courierId;

        if (!in_array($order->status, [OrderStatus::ON_THE_WAY, OrderStatus::DELIVERY], true)) {
            // The food left long ago: a filled step, no kitchen is asked for it
            $step = (new DeliveryOp($issue->op_id ?? (string) Str::uuid7(), now(), now(), false))->filled();
            $order = $this->orders->transition($order, OrderStatus::ON_THE_WAY, $staff, $options + [DeliveryOp::OPTION => $step] + ($another ? ['courier_id' => $courierId] : []))->order;
        } elseif (!$theirs && $delivery !== null) {
            $options[FoodWord::OPTION] = $this->foods->toldBy($delivery, $courierId, $issue->saidAt(), heard: $issue->heardAt())->saidIn($issue->op_id);
            if ($another) {
                $order = $this->orders->transition($order, $order->status, $staff, $options + ['courier_id' => $courierId, 'reassign_on_the_way' => true])->order;
            }
        }
        $this->orders->transition($order, OrderStatus::DELIVERED, $staff, $options);
    }

    private function notFound(): CourierRefusal
    {
        return new CourierRefusal('Muammo topilmadi.', 404, 'not_found');
    }

    /**
     * @return Builder<CourierSyncIssue>
     */
    private function query(User $staff): Builder
    {
        $branch = $this->permissions->actingBranchId($staff);

        return CourierSyncIssue::query()->where('store_id', (int) $staff->store_id)
            ->when($branch !== null, fn (Builder $query) => $query->where('branch_id', $branch));
    }
}
