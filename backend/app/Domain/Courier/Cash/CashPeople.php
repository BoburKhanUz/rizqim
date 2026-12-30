<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\Delivery;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use Illuminate\Database\Eloquent\Collection;

/**
 * Phase 7, K2-S3 (docs/PHASE7_K2_PLAN.md 2.2): whose cash a store may ask about: anybody with an account in it, blocked and
 * former couriers too, and whoever may deliver there now (their account is made with the first line). Anybody else is not found.
 */
class CashPeople
{
    public function __construct(private readonly OrderStatusService $orders) {}

    public function has(int $storeId, int $courierId): bool
    {
        return CourierCashAccount::query()->where('store_id', $storeId)->where('courier_id', $courierId)->exists()
            || $this->orders->assignableStaff($storeId, null)->whereKey($courierId)->exists()
            // Food taken before the accounts were kept. Not by a RIZQIM courier: they have no account with a store
            || Delivery::query()->where('store_id', $storeId)->where('cash_held_by', $courierId)->where('courier_kind', CourierKind::OWN->value)->exists();
    }

    /**
     * Everybody who may deliver in the store. The account is the store's: a manager of one branch sees them all.
     *
     * @return Collection<int, User>
     */
    public function working(int $storeId): Collection
    {
        return $this->orders->assignableStaff($storeId, null)->orderBy('name')->orderBy('id')->get();
    }

    public static function notFound(): CourierRefusal
    {
        return new CourierRefusal('Kuryer topilmadi.', 404, 'not_found');
    }
}
