<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Models\Order;
use App\Models\User;

/**
 * Phase 7, K2-S0: no courier's cash is kept (wave K1). Reads nothing, writes nothing, refuses nothing.
 */
final class NullCashBook implements CourierCashBook
{
    public function active(): bool
    {
        return false;
    }

    public function beforePickup(Order $order, Delivery $delivery, int $courierId, ?DeliveryOp $op, bool $override): void {}

    public function moved(Delivery $delivery, ?int $from, ?int $to): void {}

    public function delivered(Order $order, Delivery $delivery, ?User $actor, bool $writtenOff = false): void {}

    public function closedUnseen(Delivery $delivery, int $holder, string $amount): void {}

    public function lost(Delivery $delivery, User $staff, ?string $note): void {}

    public function settledIssue(CourierSyncIssue $issue, CourierIssueDecision $decision, User $staff): void {}

    public function summary(int $storeId, int $courierId): ?array
    {
        return null;
    }

    public function dueAtPickup(Order $order, Delivery $delivery, int $courierId): string
    {
        return '0.00';
    }

    public function outstanding(int $courierId, ?int $storeId = null): ?array
    {
        return null;
    }

    public function balances(int $storeId, array $courierIds): array
    {
        return array_fill_keys($courierIds, '0.00');
    }
}
