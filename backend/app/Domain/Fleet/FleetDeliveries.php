<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Deliveries\CourierDeliveries;
use App\Domain\Courier\Deliveries\DeliveryPresenter;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Enums\FleetAssignmentState;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Models\Store;
use App\Models\User;
use App\Services\Order\OrderQueryService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Which deliveries a RIZQIM courier reads: their own, of any store (CourierDeliveries for a courier without one). The stores are
 * found in `fleet_assignments` by the courier's id alone, and each delivery is read with its own store bound; what never was
 * theirs does not exist (404), whatever store it is of.
 *
 * What goes out is DeliveryPresenter's list of fields and the store's name: never a row.
 */
class FleetDeliveries extends CourierDeliveries
{
    /** A delivery that failed and was brought back stays in the list until its store decides about it, at most so long */
    private const RETURNED_DAYS = 3;

    public function __construct(
        OrderQueryService $cursors,
        private readonly FleetAssignments $assignments,
        private readonly DeliveryPresenter $presenter,
        private readonly TenantContext $tenant,
    ) {
        parent::__construct($cursors);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listed(User $courier): array
    {
        $rows = TenantRls::asApp(fn () => FleetAssignment::query()->reachable()->where('courier_id', $courier->id)
            ->where(fn (Builder $mine) => $mine->whereIn('state', FleetAssignmentState::live())
                ->orWhere(fn (Builder $back) => $back->where('state', FleetAssignmentState::RETURNED->value)->where('ended_at', '>=', now()->subDays(self::RETURNED_DAYS))))
            ->orderBy('id')->get(['delivery_uuid', 'store_id'])->toBase()->mapWithKeys(fn (FleetAssignment $row) => [$row->delivery_uuid => $row->store_id])->all());

        return $this->shapes($courier, $rows, fn (Builder $query) => $query->activeFor((int) $courier->id), false);
    }

    /**
     * Those that ended in [$from, $to), newest first.
     *
     * @param  array{at: string, id: int}|null  $after  cursor()
     * @return array{deliveries: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function past(User $courier, Carbon $from, Carbon $to, ?array $after): array
    {
        $rows = TenantRls::asApp(fn () => FleetAssignment::query()->reachable()->where('courier_id', $courier->id)
            ->whereIn('state', [FleetAssignmentState::DELIVERED->value, FleetAssignmentState::CANCELED->value])
            ->where('ended_at', '>=', $from->copy()->utc())->where('ended_at', '<', $to->copy()->utc())
            ->when($after !== null, fn (Builder $query) => $query->whereRaw('(ended_at, id) < (?, ?)', [$after['at'] ?? '', $after['id'] ?? 0]))
            ->orderByDesc('ended_at')->orderByDesc('id')->limit(self::HISTORY_PAGE + 1)->get());
        $page = $rows->take(self::HISTORY_PAGE);
        $last = $page->last();

        return [
            'deliveries' => $this->shapes($courier, $page->toBase()->mapWithKeys(fn (FleetAssignment $row) => [$row->delivery_uuid => $row->store_id])->all(),
                fn (Builder $query) => $query->where('courier_id', $courier->id), true),
            'next_cursor' => $rows->count() > self::HISTORY_PAGE && $last !== null ? self::cursorOf((string) $last->getRawOriginal('ended_at'), $last->id) : null,
        ];
    }

    /**
     * One of theirs as an answer.
     *
     * @return array<string, mixed>
     *
     * @throws CourierRefusal 404
     */
    public function one(User $courier, string $uuid): array
    {
        return $this->inStore($courier, $uuid, function () use ($courier, $uuid) {
            $delivery = $this->readable($courier, $uuid);

            return self::told($this->presenter->forCourier($delivery, $courier), $delivery);
        });
    }

    /**
     * Theirs, or theirs once (accept and decline).
     *
     * @throws CourierRefusal 404
     */
    public function answered(User $courier, string $uuid): Delivery
    {
        return $this->inStore($courier, $uuid, fn () => $this->answerable($courier, $uuid));
    }

    /**
     * $shape, which every courier reads, as a RIZQIM courier does: whose food it is, and what the way brings them (`earning`: written
     * once it is theirs, before that what it will be; null of an order that ended before they had the food).
     *
     * @param  array<string, mixed>  $shape
     * @return array<string, mixed>
     */
    public static function told(array $shape, Delivery $delivery): array
    {
        $theirs = $delivery->courier_kind === CourierKind::FLEET;
        $earning = !$theirs || ($delivery->courier_pay === null && $delivery->state === DeliveryState::CANCELED) ? null
            : $delivery->courier_pay ?? FleetEarnings::payOf($delivery->order)->toString();

        return array_replace($shape, ['earning' => $earning, 'store' => ['name' => (string) Store::query()->whereKey($delivery->store_id)->value('name')]]);
    }

    protected function query(User $courier): Builder
    {
        return Delivery::query()->where('store_id', $this->tenant->storeId() ?? throw new \LogicException('A delivery of a RIZQIM courier is read in its store.'));
    }

    /**
     * @template T
     *
     * @param  \Closure(int): T  $work
     * @return T
     *
     * @throws CourierRefusal 404
     */
    private function inStore(User $courier, string $uuid, \Closure $work): mixed
    {
        $storeId = $this->assignments->storeOf((int) $courier->id, $uuid) ?? throw CourierRefusal::notFound();

        return $this->tenant->runAs($storeId, fn () => $work($storeId));
    }

    /**
     * @param  array<string, int>  $stores  delivery uuid => store, in the order of the answer
     * @param  \Closure(Builder<Delivery>): mixed  $only
     * @return list<array<string, mixed>>
     */
    private function shapes(User $courier, array $stores, \Closure $only, bool $history): array
    {
        $shapes = [];
        foreach (array_unique($stores) as $storeId) {
            $shapes += $this->tenant->runAs($storeId, function () use ($courier, $stores, $storeId, $only, $history) {
                $query = $this->query($courier)->whereIn('uuid', array_keys($stores, $storeId, true))->with(DeliveryPresenter::RELATIONS);
                $only($query);

                return $query->get()->toBase()->mapWithKeys(fn (Delivery $delivery) => [$delivery->uuid => self::told($this->presenter->forCourier($delivery, $courier, $history), $delivery)])->all();
            });
        }

        return array_values(array_filter(array_map(fn (string $uuid) => $shapes[$uuid] ?? null, array_keys($stores))));
    }
}
