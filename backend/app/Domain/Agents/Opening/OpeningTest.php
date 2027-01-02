<?php

namespace App\Domain\Agents\Opening;

use App\Actions\Order\CreateOrderAction;
use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Enums\AgentTestState;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Delivery\ZoneResolver;
use App\Domain\Marketplace\BranchHours;
use App\Domain\Marketplace\StoreReachability;
use App\Domain\Marketplace\StoreSchedule;
use App\Domain\Marketplace\WorkingBranches;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\StoreStatus;
use App\Models\Branch;
use App\Models\BranchProductVariant;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Order\OrderStatusService;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The test order before an opening: a real one, which rings at the restaurant and is accepted there as any other, so that the
 * whole way is known to work. Then it is taken back: cancelled by the server and deleted, with what it has left where somebody
 * counts. It is never delivered (OrderStatusService refuses), so no money, keshbek or receipt ever comes of it.
 */
class OpeningTest
{
    /** From the acceptance to the taking back: the screen it was accepted on is answered first */
    public const AFTER_ACCEPTED_S = 3;

    /** From the cancellation to the deletion: what tells the phones to stop ringing is queued and reads the order */
    public const FORGOTTEN_AFTER_S = 60;

    /** So many of the cheapest dishes are tried before "no dish": one may be on the stop-list */
    private const DISHES = 10;

    /** Taken on, by whatever step the staff began with */
    private const ACCEPTED = [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY];

    public function __construct(
        private readonly CreateOrderAction $checkout,
        private readonly OrderStatusService $statuses,
        private readonly TenantContext $tenant,
        private readonly ZoneResolver $zones,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Places one, unless the restaurant has passed already.
     *
     * @throws AgentRefusal not_approved, already_open, test_running, no_dish, store_closed_now
     */
    public function send(AgentPlace $place, User $agent): AgentPlace
    {
        return Agents::rows(function () use ($place, $agent) {
            $storeId = self::approved($place);
            // One nobody took in time gives way at once
            $this->settle($place->id);

            return $this->tenant->runAs($storeId, fn () => DB::transaction(function () use ($place, $agent, $storeId) {
                $place = AgentPlace::query()->whereKey($place->id)->lockForUpdate()->firstOrFail();
                self::approved($place);
                if ($place->test_passed_at !== null) {
                    return $place;
                }
                if (Order::query()->whereKey($place->test_order_id)->whereNotIn('status', [OrderStatus::CANCELED->value, OrderStatus::REJECTED->value])->exists()) {
                    throw new AgentRefusal(AgentReason::TEST_RUNNING);
                }
                $order = $this->order($place, $storeId, $agent);
                $place->forceFill(['test_order_id' => $order->id])->save();
                $this->audit->record('agents.test_order_sent', $order, context: ['actor' => $agent]);
                DB::afterCommit(fn () => rescue(fn () => FinishTestOrder::dispatch($place->id)->delay(self::expiresAt($order))));

                return $place;
            }));
        });
    }

    /** The order has moved: whether it was a person of the restaurant who took it, and the end of it either way. */
    public function moved(Order $order): void
    {
        Agents::rows(function () use ($order) {
            $placeId = AgentPlace::query()->where('test_order_id', $order->id)->value('id');
            if ($placeId === null) {
                return;
            }
            DB::transaction(function () use ($placeId, $order) {
                $place = AgentPlace::query()->whereKey($placeId)->lockForUpdate()->firstOrFail();
                if ($place->test_passed_at === null && self::acceptedByStaff($order)) {
                    $this->pass($place);
                }
            });
            FinishTestOrder::dispatch((int) $placeId)->delay(now()->addSeconds($order->status->isCancellation() ? self::FORGOTTEN_AFTER_S + 1 : self::AFTER_ACCEPTED_S));
        });
    }

    /**
     * Takes the place's test order back if it is over (accepted, or waited for long enough): cancels it, and deletes one that was
     * cancelled or refused a while ago. Asked as often as one likes; one that still waits is left alone.
     */
    public function settle(int $placeId): void
    {
        Agents::rows(function () use ($placeId) {
            $place = AgentPlace::query()->with('application')->find($placeId);
            $storeId = $place?->application?->store_id;
            if ($storeId === null || $place->test_order_id === null) {
                return;
            }
            $this->tenant->runAs((int) $storeId, fn () => DB::transaction(function () use ($placeId) {
                $place = AgentPlace::query()->whereKey($placeId)->lockForUpdate()->firstOrFail();
                $order = Order::query()->whereKey($place->test_order_id)->lockForUpdate()->first();
                if ($order === null) {
                    return;
                }
                if ($order->status->isCancellation()) {
                    if ($order->updated_at->lessThanOrEqualTo(now()->subSeconds(self::FORGOTTEN_AFTER_S))) {
                        self::forget($order);
                    }

                    return;
                }
                if ($place->test_passed_at === null && self::acceptedByStaff($order)) {
                    $this->pass($place);
                }
                if ($place->test_passed_at !== null || !self::waits($order)) {
                    // Heard by moved(), which has it deleted in its turn
                    $this->statuses->transition($order, OrderStatus::CANCELED, null, ['cancel_reason' => CancelReason::OTHER, 'cancel_note' => 'Sinov buyurtma']);
                }
            }));
        });
    }

    /**
     * @return array<string, mixed> AgentShapes::TEST
     *
     * @phpstan-return array{state: string, expires_at: string|null, passed_at: string|null}
     *
     * @see AgentShapes::TEST
     */
    public function state(AgentPlace $place): array
    {
        $storeId = $place->application?->store_id;
        $order = $place->test_passed_at === null && $place->test_order_id !== null && $storeId !== null
            ? $this->tenant->runAs((int) $storeId, fn () => Order::query()->find($place->test_order_id)) : null;
        $waits = $order !== null && self::waits($order);
        $state = match (true) {
            $place->test_passed_at !== null => AgentTestState::PASSED,
            $waits => AgentTestState::WAITING,
            $place->test_order_id !== null => AgentTestState::NOT_ACCEPTED,
            default => AgentTestState::NONE,
        };

        return ['state' => $state->value, 'expires_at' => $waits ? self::expiresAt($order)->toIso8601String() : null, 'passed_at' => $place->test_passed_at?->toIso8601String()];
    }

    /**
     * The restaurant of a place the office has approved and nobody has opened or stopped.
     *
     * @throws AgentRefusal not_approved, already_open
     */
    public static function approved(AgentPlace $place): int
    {
        $step = $place->step();
        if ($step === AgentPlaceStep::OPEN) {
            throw new AgentRefusal(AgentReason::ALREADY_OPEN);
        }
        $store = $step === AgentPlaceStep::APPROVED ? $place->application?->store : null;

        return $store?->status === StoreStatus::PENDING ? (int) $store->id : throw new AgentRefusal(AgentReason::NOT_APPROVED);
    }

    /**
     * @throws AgentRefusal no_dish, store_closed_now
     */
    private function order(AgentPlace $place, int $storeId, User $agent): Order
    {
        /** @var Store $store */
        $store = WorkingBranches::mark(Store::query())->findOrFail($storeId);
        $branch = Branch::query()->where('store_id', $storeId)->orderBy('id')->firstOrFail();
        if (!StoreSchedule::of($store)['flag'] || !BranchHours::works($branch) || !$this->zones->isBranchOpen($branch, CarbonImmutable::now(), $store)) {
            throw new AgentRefusal(AgentReason::STORE_CLOSED_NOW);
        }

        $dishes = ProductVariant::query()->where('is_active', true)->where('price', '>', 0)
            ->whereHas('product', fn ($product) => $product->where('store_id', $storeId)->where('status', 'active'))
            ->whereNotIn('id', BranchProductVariant::query()->select('variant_id')->where('branch_id', $branch->id)->where('is_active', false))
            ->orderBy('price')->orderBy('id')->limit(self::DISHES)->get();
        $plain = null;
        foreach ($dishes as $dish) {
            // Enough of them for the smallest order the restaurant takes
            $quantity = max(1, (int) ceil(Money::of($store->min_order_amount)->toFloat() / Money::of($dish->price)->toFloat()));
            try {
                return $this->checkout->execute($agent, [['variant_id' => $dish->uuid, 'quantity' => $quantity]], [
                    'store_id' => $storeId, 'branch_id' => $branch->id, 'type' => OrderType::PICKUP->value, 'payment_method' => 'cash', 'notes' => TestOrder::NOTE,
                ], new OpeningDoor($place));
            } catch (ValidationException) {
                // On the stop-list, sold out or sold in the hall alone: the next one
            } catch (\Exception $e) {
                // The checkout says the rest of its refusals in plain words, in this very class; any other is a fault
                if ($e::class !== \Exception::class) {
                    throw $e;
                }
                $plain = $e->getMessage();
            }
        }
        if ($plain === StoreReachability::REFUSAL) {
            throw new AgentRefusal(AgentReason::STORE_CLOSED_NOW);
        }
        if ($plain !== null) {
            Log::warning('A test order before an opening was refused by the checkout.', ['place' => $place->id, 'store' => $storeId, 'refusal' => $plain]);
        }

        throw new AgentRefusal(AgentReason::NO_DISH);
    }

    private function pass(AgentPlace $place): void
    {
        $place->forceFill(['test_passed_at' => now()])->save();
        $place->record(AgentPlaceEventKind::TEST_PASSED);
    }

    /** By one of its own people: an order the office moves on proves nothing about the restaurant. */
    private static function acceptedByStaff(Order $order): bool
    {
        return OrderStatusHistory::query()->where('order_id', $order->id)->whereIn('status', array_column(self::ACCEPTED, 'value'))
            ->whereIn('user_id', User::query()->select('id')->where('store_id', $order->store_id))->exists();
    }

    private static function waits(Order $order): bool
    {
        return !$order->status->isCancellation() && self::expiresAt($order)->isFuture();
    }

    private static function expiresAt(Order $order): CarbonInterface
    {
        return $order->created_at->copy()->addMinutes((int) config('agents.test_order_minutes'));
    }

    /** What is counted or read beside the order, its alarm and its lines in the feeds, and then the order itself. */
    private static function forget(Order $order): void
    {
        foreach (OrderAlert::query()->where('order_id', $order->id)->lockForUpdate()->get() as $alert) {
            $alert->forceFill([
                'state' => OrderAlertState::VOID, 'next_ring_at' => null, 'closed_at' => $alert->closed_at ?? now(), 'version' => $alert->version + 1,
                'acked_at' => null, 'acked_by' => null, 'ack_via' => null, 'ack_reason' => null,
            ])->save();
        }
        NotificationLog::query()->where('order_id', $order->id)->delete();
        $order->delete();
    }
}
