<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Enums\HandoverSource;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Staff\PageCursor;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Phase 7, K2-S3 (docs/PHASE7_K2_PLAN.md 2.2): the accounts as the screens read them. No lock is taken: CashDesk and
 * CashOffice count again under the account's.
 */
class CashPages
{
    public const PAGE = 50;

    public function __construct(
        private readonly CashAccounts $accounts,
        private readonly CashPositions $positions,
        private readonly CashOfDelivery $cash,
        private readonly CashPeople $people,
    ) {}

    /**
     * Everybody who may deliver in the store, then whoever no longer may and has something open (CourierShapes::CASH_ACCOUNT).
     * The number of queries does not grow with the couriers. GET /pos/courier-cash (K2-S3T) takes the same rows without
     * `last_received_at` (CourierShapes::TILL_CASH_ACCOUNT).
     *
     * @return list<array<string, mixed>>
     */
    public function accounts(int $storeId): array
    {
        $settings = CourierSettings::forStore($storeId);
        $accounts = CourierCashAccount::query()->where('store_id', $storeId)->get()->keyBy('courier_id');
        $held = $this->positions->held(null, $storeId);
        $awaited = collect($this->positions->awaited($storeId, null, $settings))->groupBy(fn (array $one) => (int) $one['delivery']->courier_id);

        $working = $this->people->working($storeId);
        $open = $accounts->filter(fn (CourierCashAccount $account) => !Money::of($account->balance)->isZero())->keys()->merge(array_keys($held))->unique();
        $former = User::query()->whereKey($open->diff($working->modelKeys())->values()->all())->orderBy('name')->orderBy('id')->get();
        $received = $this->lastReceived($storeId, [...$working->modelKeys(), ...$former->modelKeys()]);

        $rows = [];
        foreach ([[$working, true], [$former, false]] as [$people, $active]) {
            foreach ($people as $person) {
                $id = (int) $person->id;
                $account = $accounts->get($id);
                $position = new CashPosition(Money::of($account !== null ? $account->balance : 0), $held[$id] ?? Money::zero(), $this->positions->limit($storeId, $account, $settings));
                $theirs = $awaited->get($id, collect());
                $orders = $this->cash->keepsTheCash($person, $storeId) ? [] : $theirs->map(fn (array $one) => [
                    'order_code' => (string) $one['order']->short_code,
                    'delivery_uuid' => (string) $one['delivery']->uuid,
                    'due' => $position->missingFor($one['goods'])->toString(),
                ])->filter(fn (array $one) => Money::of($one['due'])->isPositive())->values()->all();
                $rows[] = [
                    'courier' => ['id' => $id, 'name' => (string) $person->name, 'active' => $active],
                    'balance' => $position->balance->toString(),
                    'held' => $position->held->toString(),
                    'limit' => $position->limit->toString(),
                    'limit_own' => $account !== null && $account->cash_limit !== null,
                    'max_receivable' => $position->maxReceivable(Money::sum(...$theirs->pluck('goods')->all()))->toString(),
                    'max_payout' => $position->maxPayout()->toString(),
                    'due_orders' => $orders,
                    'last_received_at' => isset($received[$id]) ? Carbon::parse($received[$id])->toJSON() : null,
                ];
            }
        }

        return $rows;
    }

    /**
     * When somebody last took money from each of these couriers: the last entry of each in courier_cash_handovers_received_index, never the
     * store's whole history. Its condition is written out as the index has it: with a bound value it would not be known to fit.
     *
     * @param  list<int>  $couriers
     * @return array<int, string>
     */
    private function lastReceived(int $storeId, array $couriers): array
    {
        return User::query()->whereKey($couriers)->toBase()->select('users.id')
            ->selectSub(CourierCashHandover::query()->where('store_id', $storeId)->whereColumn('courier_id', 'users.id')
                ->whereRaw("direction = '" . HandoverDirection::IN->value . "' AND source <> '" . HandoverSource::SELF->value . "'")->selectRaw('max(created_at)'), 'at')
            ->pluck('at', 'id')->filter()->all();
    }

    /**
     * The figures of one account and what the store may give back now.
     *
     * @return array{balance: string, held: string, limit: string, max_payout: string}
     */
    public function account(int $storeId, int $courierId): array
    {
        $position = $this->positions->of($storeId, $courierId, $this->accounts->find($storeId, $courierId));

        return [
            'balance' => $position->balance->toString(),
            'held' => $position->held->toString(),
            'limit' => $position->limit->toString(),
            'max_payout' => $position->maxPayout()->toString(),
        ];
    }

    /**
     * The lines of an account, the newest first (CourierShapes::CASH_ENTRIES).
     *
     * @return array{entries: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function entries(int $storeId, int $courierId, ?PageCursor $after): array
    {
        // Numbered under the account's lock: a later line has a higher id
        $rows = CourierCashEntry::query()->where('store_id', $storeId)->where('courier_id', $courierId)
            ->when($after !== null, fn ($query) => $query->where('id', '<', $after?->id))
            ->with('order:id,uuid,short_code')->orderByDesc('id')->limit(self::PAGE + 1)->get();
        $page = $rows->take(self::PAGE);
        $last = $page->last();

        return [
            'entries' => array_values($page->map(fn (CourierCashEntry $entry) => [
                'uuid' => (string) $entry->uuid,
                'type' => $entry->type->value,
                'amount' => (string) $entry->amount,
                'balance_after' => (string) $entry->balance_after,
                'order_code' => $entry->order?->short_code,
                'order_uuid' => $entry->order?->uuid,
                'note' => $entry->note,
                'created_at' => (string) $entry->created_at->toJSON(),
            ])->all()),
            'next_cursor' => $rows->count() > self::PAGE && $last !== null ? PageCursor::write($last->getRawOriginal('created_at'), (int) $last->id) : null,
        ];
    }

    public function has(int $storeId, int $courierId): bool
    {
        return $this->people->has($storeId, $courierId);
    }
}
