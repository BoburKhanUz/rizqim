<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Review\PlaceDuplicates;
use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\Delivery\Geometry;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\StaffDeparture;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\Today\PlatformStats;
use App\Services\Finance\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The people who ordered from a new place, for the pay of its opening (docs/AGENTS.md): each counts once. Accounts are one person when they
 * have a device in common, or an order to the same door; and a person who is one of ours or of the restaurant's counts for nothing,
 * with everybody who is one with them. As the login role: customers, devices and orders of any store.
 */
final class OpeningPeople
{
    /** Orders read at a time: most places have their people long before the last of them */
    private const PAGE = 300;

    private function __construct(private readonly SamePeople $ours) {}

    /** With everybody of RIZQIM's known: the agents, those who left too, and the team. */
    public static function load(): self
    {
        $agents = Agent::query()->get(['phone', 'telegram_id']);
        $team = User::query()->whereNotNull('platform_role')->orWhere('role', UserRole::AGENT)->get(['phone', 'telegram_id']);

        return new self(SamePeople::of($agents->toBase()->merge($team)));
    }

    /**
     * Until the last of $need people is found, in the order the orders were delivered.
     *
     * @return array{counted: int, reached: CarbonImmutable|null, orders: list<int>, customers: list<int>, joined: int, left_out: int, rows: list<object{id: int, user_id: int, order_type: string, payment_method: string, shipping_address: string|null, delivered_at: string}>}
     *                                                                                                                                                                                                                         `orders` and `rows`: the first of each person; `joined`: orders of somebody already counted; `left_out`: of who counts for nothing
     */
    public function count(OpenedPlace $place, int $need, int $days): array
    {
        $groups = new PeopleGroups();
        [$ours, $left] = $this->oursAndTheirs($place);
        $orders = [];
        $seen = [];
        for ($page = 0; true; $page++) {
            $rows = $this->orders($place, $days)->offset($page * self::PAGE)->limit(self::PAGE)->get();
            $new = $rows->pluck('user_id')->map(intval(...))->unique()->reject(fn (int $id) => isset($seen[$id]))->values();
            $seen += array_fill_keys($new->all(), true);
            $this->know($groups, $new, $ours, $left);
            foreach ($rows as $order) {
                $orders[(int) $order->id] = $order;
                $door = self::door($order);
                $groups->order((int) $order->id, "user:{$order->user_id}", ...($door !== null ? [$door] : []));
                if ($groups->counted() >= $need) {
                    break 2;
                }
            }
            if ($rows->count() < self::PAGE) {
                break;
            }
        }
        $first = array_map(fn (int $id) => $orders[$id], $groups->firstOrders());
        $counted = $groups->counted();

        return [
            'counted' => $counted, 'reached' => $counted >= $need ? PlatformStats::fromColumn(end($orders)->delivered_at) : null,
            'orders' => array_map(fn (object $order) => (int) $order->id, $first), 'customers' => array_map(fn (object $order) => (int) $order->user_id, $first),
            'joined' => $groups->orders() - $counted, 'left_out' => count($orders) - $groups->orders(), 'rows' => $first,
        ];
    }

    /**
     * What is worth a look beside an opening that was earned; nothing of it stops the pay.
     *
     * @param  array{counted: int, reached: CarbonImmutable|null, orders: list<int>, customers: list<int>, joined: int, left_out: int, rows: list<object{id: int, user_id: int, order_type: string, payment_method: string, shipping_address: string|null, delivered_at: string}>}  $people
     * @return array<string, mixed> AdminAgentShapes::MARKS
     */
    public function marks(OpenedPlace $place, array $people): array
    {
        $rows = collect($people['rows']);
        $iso = fn (?object $order) => $order !== null ? PlatformStats::fromColumn($order->delivered_at)->toIso8601String() : null;
        $elsewhere = AgentEntry::query()->where('kind', AgentEntryKind::OPENING)->where('amount', '>', 0)->where('agent_id', '!=', $place->openerId)->whereNotNull('facts')
            ->pluck('facts')->flatMap(fn (array $facts) => $facts['customers'] ?? [])->intersect($people['customers'])->unique();

        return [
            'counted' => $people['counted'],
            'joined' => $people['joined'],
            'left_out' => $people['left_out'],
            'near' => self::near($people['rows']),
            'elsewhere' => $elsewhere->count(),
            'new_accounts' => User::query()->whereKey($people['customers'])->where('created_at', '>=', $place->at)->count(),
            'cash_pickup' => $rows->where('order_type', 'pickup')->where('payment_method', 'cash')->count(),
            'first_at' => $iso($rows->first()),
            'last_at' => $iso($rows->last()),
            'debt_over_limit' => Store::query()->find($place->storeId)?->exceedsCreditLimit() ?? false,
        ];
    }

    /**
     * Of these orders, those given back as a whole since.
     *
     * @param  list<int>  $orders
     * @return list<int>
     */
    public static function givenBack(array $orders): array
    {
        return $orders === [] ? [] : array_values(LedgerService::whereCommissionGivenBack(DB::table('orders')->whereIn('orders.id', $orders))->pluck('orders.id')->map(intval(...))->all());
    }

    /**
     * Delivered, through RIZQIM's own apps, placed after the opening, and not given back as a whole.
     */
    private function orders(OpenedPlace $place, int $days): \Illuminate\Database\Query\Builder
    {
        $until = $place->at->setTimezone(PlatformStats::TIMEZONE)->addDays($days)->utc();
        $orders = DB::table('orders')->where('orders.store_id', $place->storeId)->where('orders.status', OrderStatus::DELIVERED->value)->whereNull('orders.deleted_at')
            ->whereIn('orders.channel', PlatformStats::marketplaceChannels())->where('orders.created_at', '>=', $place->at)->where('orders.created_at', '<', $until)
            ->whereNot(fn ($query) => LedgerService::whereCommissionGivenBack($query))
            ->select('orders.id', 'orders.user_id', 'orders.order_type', 'orders.payment_method', 'orders.shipping_address')
            ->selectRaw('(SELECT MIN(h.created_at) FROM order_status_histories h WHERE h.order_id = orders.id AND h.status = ?) AS delivered_at', [OrderStatus::DELIVERED->value]);

        return DB::query()->fromSub($orders, 'o')->where('o.delivered_at', '>=', $place->at)->where('o.delivered_at', '<', $until)->orderBy('o.delivered_at')->orderBy('o.id');
    }

    /**
     * New customers, their devices, and whoever else signs in on those: an account of ours on the same phone is enough. Of an erased account
     * nothing is left that tells whose it was (they may have ordered, erased it and signed up again): all of them together are one person.
     *
     * @param  Collection<int, int>  $customers
     * @param  list<int>  $left
     */
    private function know(PeopleGroups $groups, Collection $customers, SamePeople $ours, array $left): void
    {
        $devices = DeviceAccountLink::query()->whereIn('user_id', $customers)->distinct()->pluck('device_uuid_hash');
        $links = $devices->isEmpty() ? collect() : DeviceAccountLink::query()->whereIn('device_uuid_hash', $devices)->get(['user_id', 'device_uuid_hash']);
        foreach ($links as $link) {
            $groups->join("user:{$link->user_id}", "device:{$link->device_uuid_hash}");
        }
        $users = User::query()->whereKey($customers->merge($links->pluck('user_id'))->unique())->get(['id', 'phone', 'telegram_id', 'platform_role', 'role', 'erased_at']);
        foreach ($users as $user) {
            if ($user->platform_role !== null || $user->role === UserRole::AGENT || in_array((int) $user->id, $left, true) || $ours->has($user->phone, $user->telegram_id)) {
                $groups->leaveOut("user:{$user->id}");
            } elseif ($user->getAttribute('erased_at') !== null) {
                $groups->join("user:{$user->id}", 'erased');
            }
        }
    }

    /**
     * Who counts for nothing here: RIZQIM's, and the restaurant's own people, those too who left it or changed their job since the opening.
     *
     * @return array{SamePeople, list<int>} the accounts of those who left: their phone may be gone
     */
    private function oursAndTheirs(OpenedPlace $place): array
    {
        $left = StaffDeparture::query()->where('store_id', $place->storeId)->where('left_at', '>=', $place->at)->distinct()->pluck('user_id')->map(intval(...))->values()->all();
        $staff = User::query()->where(fn ($query) => $query->where('store_id', $place->storeId)->where('role', '!=', UserRole::CUSTOMER))->orWhereIn('id', $left)->get(['phone', 'telegram_id']);
        $named = array_map(fn (?string $phone) => (object) ['phone' => $phone, 'telegram_id' => null], [$place->place->owner_phone, $place->place->work['staff']['phone'] ?? null, $place->place->application?->phone]);

        return [$this->ours->with(SamePeople::of(collect([...$staff, ...$named]))), $left];
    }

    /** Where an order was brought: the point, the floor and the flat. */
    private static function door(object $order): ?string
    {
        $to = self::address($order);

        return $to !== null ? 'door:' . ($to['point'] !== null ? implode(',', $to['point']) : $to['words']) . "|{$to['floor']}|{$to['flat']}" : null;
    }

    /**
     * Taken away by the customer: none, its point is the restaurant's.
     *
     * @return array{point: array{float, float}|null, words: string, floor: string, flat: string}|null
     */
    private static function address(object $order): ?array
    {
        if ($order->order_type !== 'delivery' || $order->shipping_address === null) {
            return null;
        }
        $to = json_decode($order->shipping_address, true) ?: [];
        $said = fn (string $key) => mb_strtolower(trim((string) ($to[$key] ?? '')));
        $point = is_numeric($to['latitude'] ?? null) && is_numeric($to['longitude'] ?? null) ? [round((float) $to['latitude'], 6), round((float) $to['longitude'], 6)] : null;

        return $point === null && $said('address') === '' ? null : ['point' => $point, 'words' => $said('address'), 'floor' => self::number($said('floor')), 'flat' => self::number($said('apartment'))];
    }

    /** "7", "7-", "kv 7" and "07" are one flat, "7a" and "7-a" another. */
    private static function number(string $typed): string
    {
        if (!preg_match_all('/(\d+)(?:[\s\-]*(\p{L})(?![\p{L}\d]))?/u', $typed, $found, PREG_SET_ORDER)) {
            return (string) preg_replace('/[^\p{L}]+/u', '', $typed);
        }

        return implode(',', array_map(fn (array $one) => ltrim($one[1], '0') . ($one[2] ?? ''), $found));
    }

    /**
     * How many of these orders were brought to the doorstep of another of them, or to another flat of the same house.
     *
     * @param  list<object{order_type: string, shipping_address: string|null}>  $orders
     */
    private static function near(array $orders): int
    {
        $to = array_values(array_filter(array_map(self::address(...), $orders)));
        $near = fn (array $one, array $other): bool => $one['point'] !== null && $other['point'] !== null
            ? Geometry::haversineKm(...$one['point'], ...$other['point']) * 1000 <= PlaceDuplicates::SAME_POINT_M
            : $one['words'] !== '' && $one['words'] === $other['words'];

        return count(array_filter($to, fn (array $one, int $i) => array_any($to, fn (array $other, int $j) => $i !== $j && $near($one, $other)), ARRAY_FILTER_USE_BOTH));
    }
}
