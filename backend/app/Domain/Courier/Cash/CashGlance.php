<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\Delivery;
use App\Models\User;
use App\Support\Money;

/**
 * Phase 7, K2-S3: the figures of a store's couriers as one answer shows them (`payment.due_at_pickup` of every row of a list):
 * read once for the request, whatever the number of rows and couriers. A display value: whatever decides about money reads
 * under the account's lock. CashAccounts::quickly() forgets it, so an answer after a move in the same request (a sync) is fresh.
 *
 * Scoped (CourierServiceProvider): one per request or job.
 */
class CashGlance
{
    /** @var \WeakMap<object, array<int, array{settings: CourierSettings, accounts: array<int, CourierCashAccount>, held: array<int, Money>, people: array<int, User|null>}>> by request */
    private \WeakMap $seen;

    public function __construct()
    {
        $this->seen = new \WeakMap;
    }

    public function forget(): void
    {
        $this->seen = new \WeakMap;
    }

    public function settings(int $storeId): CourierSettings
    {
        return $this->store($storeId)['settings'];
    }

    public function person(int $storeId, int $courierId): ?User
    {
        $store = $this->store($storeId);
        if (!array_key_exists($courierId, $store['people'])) {
            $store['people'][$courierId] = User::query()->find($courierId);
            $this->keep($storeId, $store);
        }

        return $store['people'][$courierId];
    }

    public function position(int $storeId, int $courierId): CashPosition
    {
        $store = $this->store($storeId);
        $account = $store['accounts'][$courierId] ?? null;

        return new CashPosition(
            Money::of($account !== null ? $account->balance : 0),
            $store['held'][$courierId] ?? Money::zero(),
            app(CashPositions::class)->limit($storeId, $account, $store['settings']),
        );
    }

    /**
     * @return array{settings: CourierSettings, accounts: array<int, CourierCashAccount>, held: array<int, Money>, people: array<int, User|null>}
     */
    private function store(int $storeId): array
    {
        $known = ($this->seen[request()] ?? [])[$storeId] ?? null;
        if ($known !== null) {
            return $known;
        }
        $waiting = Delivery::query()->where('store_id', $storeId)->whereNotNull('courier_id')
            ->where(fn ($query) => $query->whereIn('state', [DeliveryState::OFFERED->value, DeliveryState::ACCEPTED->value])->orWhere('handover_pending', true));
        $store = [
            'settings' => CourierSettings::forStore($storeId),
            'accounts' => CourierCashAccount::query()->where('store_id', $storeId)->get()->keyBy('courier_id')->all(),
            'held' => app(CashPositions::class)->held(null, $storeId),
            'people' => User::query()->whereIn('id', $waiting->select('courier_id'))->get()->keyBy('id')->all(),
        ];
        $this->keep($storeId, $store);

        return $store;
    }

    /**
     * @param  array{settings: CourierSettings, accounts: array<int, CourierCashAccount>, held: array<int, Money>, people: array<int, User|null>}  $store
     */
    private function keep(int $storeId, array $store): void
    {
        $this->seen[request()] = [$storeId => $store] + ($this->seen[request()] ?? []);
    }
}
