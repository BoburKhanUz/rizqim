<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Enums\FleetAssignmentState;
use App\Domain\Fleet\Enums\FleetCourierState;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Domain\Fleet\Models\FleetCourier;
use App\Enums\AdminPermission;
use App\Services\Admin\Attention\AttentionItem;
use App\Services\Admin\Today\Attention\TodayAttentionSource;

/**
 * Bugun → "Diqqat talab qiladi": food that is with a courier RIZQIM has blocked, until it is handed over or back at its store. They
 * may have had it at the block, or have said so only after it (FleetSync::takenBefore). Nothing of a customer is in it.
 */
class BlockedCourierFoodSource extends TodayAttentionSource
{
    public function permission(): AdminPermission
    {
        return AdminPermission::ORDERS_VIEW;
    }

    public function kind(): string
    {
        return 'fleet_blocked_food';
    }

    public function label(): string
    {
        return "Ovqat bloklangan kuryerda";
    }

    public function severity(): string
    {
        return 'critical';
    }

    public function collect(int $limit): array
    {
        $carried = FleetAssignment::query()->whereIn('state', FleetAssignmentState::food())
            ->whereIn('courier_id', FleetCourier::query()->select('courier_id')->where('state', FleetCourierState::BLOCKED->value))->pluck('delivery_uuid');
        if ($carried->isEmpty()) {
            return ['count' => 0, 'items' => []];
        }
        $deliveries = Delivery::query()->whereIn('uuid', $carried)->with(['order:id,uuid,short_code,store_id', 'order.store:id,name', 'courier:id,name'])
            ->orderBy('picked_up_at')->limit($limit)->get();

        return ['count' => $carried->count(), 'items' => array_values($deliveries->map(fn (Delivery $delivery) => new AttentionItem(
            kind: $this->kind(),
            severity: $this->severity(),
            title: $this->join(["#{$delivery->order?->short_code}", $delivery->order?->store?->name]) ?? '',
            subtitle: $this->join(['RIZQIM kuryeri ' . ($delivery->courier->name ?? '—'), "bloklangan, lekin ovqat uning qo'lida. Unga qo'ng'iroq qiling"]),
            href: '/orders/' . $delivery->order?->uuid,
            since: $this->iso($delivery->picked_up_at),
            storeId: $delivery->store_id,
        ))->all())];
    }
}
