<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Chain\ChainReason;
use App\Domain\Fleet\Chain\DeliveryProvider;
use App\Domain\Fleet\Enums\FleetAssignmentState;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Domain\Fleet\Models\FleetCourier;
use App\Domain\Fleet\Models\FleetShift;
use App\Domain\Fleet\Models\FleetTariff;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;

/**
 * The control centre's Yetkazish → Bugun: who is on shift, what is on its way, and how many of today's orders went to a RIZQIM
 * courier and how many to the restaurant. Read only, and nothing of a customer is in it.
 */
final class FleetToday
{
    /**
     * @return array{couriers: list<array<string, mixed>>, deliveries: list<array<string, mixed>>, counts: array{orders: int, courier: int, restaurant: int, searching: int}, reasons: list<array{reason: string, label: string, count: int}>}
     */
    public function read(): array
    {
        $live = FleetAssignment::query()->live()->orderBy('created_at')->get();
        $shifts = FleetShift::query()->open()->with('courier:id,name')->orderBy('started_at')->get();
        $zones = FleetCourier::query()->toBase()->leftJoin('fleet_zones', 'fleet_zones.id', '=', 'fleet_couriers.zone_id')
            ->whereIn('courier_id', $shifts->pluck('courier_id'))->pluck('fleet_zones.name', 'courier_id');
        $deliveries = Delivery::query()->whereIn('uuid', $live->pluck('delivery_uuid'))
            ->with(['order:id,uuid,short_code,store_id', 'order.store:id,name', 'courier:id,name'])->get()->keyBy('uuid');

        $couriers = $onTheWay = [];
        foreach ($shifts as $shift) {
            $has = $live->firstWhere('courier_id', $shift->courier_id);
            $couriers[] = [
                'id' => $shift->courier_id,
                'name' => (string) $shift->courier?->name,
                'zone' => $zones[$shift->courier_id] ?? null,
                'since' => $shift->started_at->toIso8601String(),
                'state' => $has->state->value ?? 'free',
                'state_label' => self::label($has?->state),
            ];
        }
        foreach ($live as $row) {
            $delivery = $deliveries->get($row->delivery_uuid);
            if ($row->state === FleetAssignmentState::OFFERED || $delivery === null) {
                continue;
            }
            $onTheWay[] = [
                'order' => ['uuid' => (string) $delivery->order?->uuid, 'short_code' => $delivery->order?->short_code],
                'restaurant' => (string) $delivery->order?->store?->name,
                'courier' => ['id' => $row->courier_id, 'name' => (string) $delivery->courier?->name],
                'state' => $row->state->value,
                'state_label' => self::label($row->state),
                'since' => ($row->state === FleetAssignmentState::ACCEPTED ? $delivery->accepted_at : $delivery->picked_up_at)?->toIso8601String(),
            ];
        }

        return ['couriers' => $couriers, 'deliveries' => $onTheWay] + $this->counts();
    }

    /**
     * Of the orders placed today (Tashkent) that RIZQIM was to bring: `searching` as FleetAssignments offers them (accepted by the
     * restaurant, paid, not over). One not paid or not accepted, or over before anybody carried it, is in no number.
     *
     * @return array{counts: array{orders: int, courier: int, restaurant: int, searching: int}, reasons: list<array{reason: string, label: string, count: int}>}
     */
    private function counts(): array
    {
        $rows = Order::query()->toBase()->leftJoin('deliveries', 'deliveries.order_id', '=', 'orders.id')
            ->where('orders.delivery_by', FleetAssignments::BY_RIZQIM)->where('orders.created_at', '>=', now(FleetTariff::TIMEZONE)->startOfDay()->utc())
            // The restaurant's: its turn by the chain, or carried by somebody of its own
            ->selectRaw('CASE WHEN deliveries.current_provider = ? OR (deliveries.courier_kind = ? AND (deliveries.courier_id IS NOT NULL OR deliveries.self)) THEN ? WHEN deliveries.courier_kind = ? AND deliveries.accepted_at IS NOT NULL THEN ? WHEN orders.status IN (?, ?, ?) AND orders.payment_status = ? AND orders.payment_method <> ? THEN ? END AS went',
                [DeliveryProvider::STORE, CourierKind::OWN->value, 'restaurant', CourierKind::FLEET->value, 'courier', OrderStatus::ACCEPTED->value, OrderStatus::PREPARING->value, OrderStatus::READY->value, PaymentStatus::PAID->value, 'cash', 'searching'])
            ->selectRaw('deliveries.provider_reason AS reason, COUNT(*) AS orders')->groupByRaw('1, 2')->get();
        $of = fn (string $went) => (int) $rows->where('went', $went)->sum('orders');

        $reasons = [];
        foreach (ChainReason::cases() as $reason) {
            $count = (int) $rows->where('went', 'restaurant')->where('reason', $reason->value)->sum('orders');
            if ($count > 0) {
                $reasons[] = ['reason' => $reason->value, 'label' => self::why($reason), 'count' => $count];
            }
        }

        return [
            'counts' => ['orders' => (int) $rows->whereNotNull('went')->sum('orders'), 'courier' => $of('courier'), 'restaurant' => $of('restaurant'), 'searching' => $of('searching')],
            'reasons' => $reasons,
        ];
    }

    private static function label(?FleetAssignmentState $state): string
    {
        return match ($state) {
            FleetAssignmentState::OFFERED => "Buyurtma so'raldi",
            FleetAssignmentState::ACCEPTED => 'Restoranga boryapti',
            FleetAssignmentState::CARRYING => 'Taom kuryerda',
            FleetAssignmentState::RETURNING => 'Restoranga qaytaryapti',
            default => "Bo'sh",
        };
    }

    private static function why(ChainReason $reason): string
    {
        return match ($reason) {
            ChainReason::NOBODY => "Bo'sh kuryer topilmadi",
            ChainReason::GONE => "Kuryer buyurtmani qo'yib yubordi",
            ChainReason::LATE => 'Kuryer vaqtida kelmadi',
            ChainReason::DEBT => 'Restoran qarz chegarasida',
            ChainReason::OWN => "Restoran o'zi yetkazishni tanladi",
        };
    }
}
