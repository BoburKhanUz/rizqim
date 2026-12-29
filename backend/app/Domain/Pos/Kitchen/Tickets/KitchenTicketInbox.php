<?php

namespace App\Domain\Pos\Kitchen\Tickets;

use App\Domain\Pos\Orders\PosOrderPresenter;
use App\Enums\DeviceType;
use App\Enums\KitchenItemStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The till's side of the kitchen tickets asked for (KitchenTicketRequests), read with the terminal's own token, so a till
 * whose screen is locked prints too (L review 2 #1).
 *
 * 1. pending(): what this till prints now (`requests`): its own (KitchenPrinters::tillOf, worked out at every read: a
 *    replaced printing till's tickets go to the new one), at most AUTO_MINUTES old; also those it took and did not say it
 *    printed (restarted, out of paper). And `missed`: what did not come out by itself, for the cashier to decide.
 * 2. claim(): it takes one and gets the ticket as it is now (a dish voided or served meanwhile is not on it, the table is
 *    the present one); nothing left to print or taken by another till: not claimed.
 * 3. printed(): it is on paper. Until then the same till gets it again.
 *
 * The time limit: a ticket older than AUTO_MINUTES, counted from when it was asked for or from when its food is due if
 * that is later (a pickup for 9:00 asked for at 8:20, the till switched on at 8:45), never comes out by itself: after an
 * hour without the till the food of old tickets is served or refused, and a pile of them would hide the new ones. It is
 * listed as missed for MISSED_HOURS on every till of the branch, to be printed or closed by hand. A ticket whose till does
 * not take it for SILENT_SECONDS (switched off, offline) shows as missed on the other tills at once.
 *
 * A till that took a ticket and said nothing for TAKEN_SECONDS, or was revoked or moved since, may have died before the
 * paper or be only slow, and nobody can tell from here: the others are told who took it, and one of them prints it only
 * when its cashier says so (`take_over`); the first till is then not given it any more.
 */
class KitchenTicketInbox
{
    /** A ticket older than this does not come out by itself. */
    public const AUTO_MINUTES = 20;

    /** Its own till has not taken it for so long: the other tills are told. */
    public const SILENT_SECONDS = 120;

    /** Taken for so long without a word: with a list read every minute the other tills know within two. */
    public const TAKEN_SECONDS = 60;

    /** What did not come out is shown for so long. */
    public const MISSED_HOURS = 3;

    /** The most one list returns. */
    public const LIMIT = 20;

    /** Nothing of such an order is cooked. */
    private const GONE = [OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED];

    /** When the food of a ticket is due: the order's pickup, or the time of a dish; null: as soon as it is cooked. */
    private const DUE = 'SELECT GREATEST(o.pickup_at, (SELECT MAX(i.due_at) FROM order_items i WHERE i.order_id = o.id AND i.deleted_at IS NULL'
        . ' AND pos_kitchen_ticket_requests.item_ids @> to_jsonb(i.id))) FROM orders o WHERE o.id = pos_kitchen_ticket_requests.order_id';

    /** One ticket: what to print and the order as the till reads it (`item_ids` names the ticket's lines). */
    public const ENTRY = 'array{request_id: string, kind: ' . KitchenTicketKind::class . ', station_id: int|null, printer_id: int|null, target_device: string|null, target_name: string|null, taken_device: string|null, taken_name: string|null, source_key: string|null, requested_at: string, note: string|null, order_label: string|null, order_note: string|null, item_ids: list<int>, order: ' . \App\Http\Controllers\Api\V1\PosHall\PosOrderController::ORDER . '}';

    public function __construct(private readonly PosOrderPresenter $orders) {}

    /**
     * @return array{requests: list<array<string, mixed>>, missed: list<array<string, mixed>>}
     */
    public function pending(Device $device): array
    {
        $branch = $this->branch($device);
        if ($branch === null) {
            return ['requests' => [], 'missed' => []];
        }

        $printers = new KitchenPrinters();
        $rows = $this->printable($this->open((int) $device->store_id, [(int) $branch->id]))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
        $takers = Device::query()->whereIn('id', $rows->pluck('taken_device_id')->filter()->unique()->all())->get()->keyBy('id');

        // Which list each is on is known without its order: only the orders that are returned are read
        $lists = ['requests' => [], 'missed' => []];
        foreach ($rows as $row) {
            $taker = $row->taken_device_id !== null ? $takers->get((int) $row->taken_device_id) : null;
            $list = $this->listOf($row, $device, $branch, $printers, $taker);
            if ($list !== null && count($lists[$list]) < self::LIMIT) {
                $lists[$list][] = [$row, $taker];
            }
        }
        $ids = array_map(fn (array $entry) => (int) $entry[0]->order_id, [...$lists['requests'], ...$lists['missed']]);
        $orders = Order::query()->with(PosOrderPresenter::RELATIONS)->whereIn('id', array_values(array_unique($ids)))->get()->keyBy('id');
        $entries = function (array $list) use ($orders, $branch, $printers): array {
            $entries = [];
            foreach ($list as [$row, $taker]) {
                $order = $orders->get((int) $row->order_id);
                $entries[] = $order !== null ? $this->entry($row, $order, $branch, $printers, $taker) : null;
            }

            return array_values(array_filter($entries));
        };

        return ['requests' => $entries($lists['requests']), 'missed' => $entries($lists['missed'])];
    }

    /**
     * The till takes the ticket before it prints it; $takeOver: its cashier decided to print one another till took and
     * said nothing of. Null: the branch has no such request.
     *
     * @return array{claimed: bool, ticket: array<string, mixed>|null}|null
     */
    public function claim(Device $device, string $requestId, bool $takeOver = false): ?array
    {
        $branch = $this->branch($device);
        $row = $branch !== null ? $this->row($device, $requestId)->first() : null;
        if ($branch === null || $row === null) {
            return null;
        }

        return DB::transaction(function () use ($device, $requestId, $branch, $row, $takeOver) {
            // The order first, as whoever changes it: a cancellation, a void or a move is on this ticket or comes after it
            $order = Order::whereKey($row->order_id)->lockForUpdate()->first();
            $row = $this->row($device, $requestId)->select('pos_kitchen_ticket_requests.*')->selectRaw('(' . self::DUE . ') AS due_at')->lockForUpdate()->first();
            $printers = new KitchenPrinters();
            $refused = ['claimed' => false, 'ticket' => null];
            if ($order === null || $row === null || (int) $row->order_id !== (int) $order->id || $row->printed_at !== null || $row->dismissed_at !== null) {
                return $refused;
            }
            $own = (int) $row->taken_device_id === (int) $device->id;
            // Another till has it on its printer, or had; past AUTO_MINUTES no till takes one by itself, so it is by hand
            if ($row->taken_at !== null && !$own && !self::expired($row) && !($takeOver && self::unheard($row, $branch, $this->taker($row)))) {
                return $refused;
            }
            if ($printers->printerFor($branch, $row->station_id !== null ? (int) $row->station_id : null, $device) === null) {
                return $refused;
            }
            $entry = $this->entry($row, $order->load(PosOrderPresenter::RELATIONS), $branch, $printers, $device);
            if ($entry === null) {
                return $refused;
            }

            $this->row($device, $requestId)->update(['taken_at' => now(), 'taken_device_id' => $device->id]);

            return ['claimed' => true, 'ticket' => $entry];
        });
    }

    /**
     * The ticket is on paper. Null: the branch has no such request; repeating changes nothing.
     */
    public function printed(Device $device, string $requestId): ?bool
    {
        if ($this->branch($device) === null || !$this->row($device, $requestId)->exists()) {
            return null;
        }

        // Not asked who took it: whoever says so has the paper
        $this->row($device, $requestId)->whereNull('printed_at')->update([
            'taken_at' => DB::raw('COALESCE(taken_at, CURRENT_TIMESTAMP)'),
            'taken_device_id' => $device->id,
            'printed_at' => now(),
        ]);

        return true;
    }

    /**
     * The cashier closed it unprinted (the kitchen was told). Null: the branch has no such request.
     */
    public function dismiss(Device $device, string $requestId): ?bool
    {
        if ($this->branch($device) === null || !$this->row($device, $requestId)->exists()) {
            return null;
        }
        $this->row($device, $requestId)->whereNull('printed_at')->whereNull('dismissed_at')->update(['dismissed_at' => now()]);

        return true;
    }

    /**
     * The branches where a ticket has waited for SILENT_SECONDS and nobody prints it (not taken, or taken by a till that
     * says nothing), for the people who have no printer: the waiter's phone, the panel. `since`: the oldest one's time.
     *
     * @param  list<int>|null  $branchIds  null: every branch of the store
     * @return list<array{id: int, name: string, since: string}>
     */
    public function silent(int $storeId, ?array $branchIds): array
    {
        $rows = $this->printable($this->open($storeId, $branchIds))
            ->where('created_at', '<', now()->subSeconds(self::SILENT_SECONDS))
            ->orderBy('created_at')
            ->get();
        $takers = Device::query()->whereIn('id', $rows->pluck('taken_device_id')->filter()->unique()->all())->get()->keyBy('id');
        $branches = Branch::query()->whereIn('id', $rows->pluck('branch_id')->unique()->all())->get()->keyBy('id');
        $silent = [];
        foreach ($rows as $row) {
            $branch = $branches->get((int) $row->branch_id);
            $taken = $row->taken_device_id !== null;
            if ($branch !== null && !isset($silent[$branch->id]) && (!$taken || self::unheard($row, $branch, $takers->get((int) $row->taken_device_id)))) {
                $silent[$branch->id] = ['id' => (int) $branch->id, 'name' => (string) $branch->name, 'since' => (string) Carbon::parse((string) $row->created_at)->toJSON()];
            }
        }

        return array_values($silent);
    }

    /**
     * @return 'requests'|'missed'|null
     */
    private function listOf(object $row, Device $device, Branch $branch, KitchenPrinters $printers, ?Device $taker): ?string
    {
        if (self::expired($row)) {
            return 'missed';
        }
        $taken = data_get($row, 'taken_device_id');
        if ($taken !== null) {
            return (int) $taken === (int) $device->id ? 'requests' : (self::unheard($row, $branch, $taker) ? 'missed' : null);
        }
        $printer = $printers->printerFor($branch, self::station($row));
        $till = $printer !== null ? $printers->tillOf($branch, $printer) : null;
        if ($printer !== null && ($till === null ? KitchenPrinters::reaches($printer, $device) : (int) $till->id === (int) $device->id)) {
            return 'requests';
        }

        return Carbon::parse((string) data_get($row, 'created_at'))->lt(now()->subSeconds(self::SILENT_SECONDS)) ? 'missed' : null;
    }

    /**
     * The ticket as it is now; null when nothing is left to print.
     *
     * @return array<string, mixed>|null
     */
    private function entry(object $row, Order $order, Branch $branch, KitchenPrinters $printers, ?Device $taker): ?array
    {
        $kind = KitchenTicketKind::from((string) data_get($row, 'kind'));
        $ids = KitchenTicketRequests::ids($row);
        $items = $order->items
            ->filter(fn (OrderItem $item) => in_array((int) $item->id, $ids, true) && match ($kind) {
                KitchenTicketKind::SENT => $item->kitchen_status === KitchenItemStatus::SENT || ($item->kitchen_status === KitchenItemStatus::PENDING && $item->fire_mode === null),
                KitchenTicketKind::MOVED => in_array($item->kitchen_status, [KitchenItemStatus::SENT, KitchenItemStatus::READY], true),
                KitchenTicketKind::VOID => true,
            })
            ->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $gone = in_array($order->status, self::GONE, true);
        if ($items === [] || ($gone && $kind !== KitchenTicketKind::VOID)) {
            return null;
        }

        $printer = $printers->printerFor($branch, self::station($row));
        $till = $printer !== null ? $printers->tillOf($branch, $printer) : null;

        return [
            'request_id' => (string) data_get($row, 'request_id'),
            'kind' => $kind->value,
            'station_id' => self::station($row),
            'printer_id' => $printer !== null ? (int) $printer->id : null,
            'target_device' => $till?->uuid,
            'target_name' => $till?->name,
            // The till that has it, or had: whether it came out there is not known
            'taken_device' => $taker?->uuid,
            'taken_name' => $taker?->name,
            'source_key' => data_get($row, 'source_key'),
            'requested_at' => Carbon::parse((string) data_get($row, 'created_at'))->toJSON(),
            'note' => data_get($row, 'note'),
            'order_label' => self::label($order),
            // What the customer wrote; a till's own ticket never carried the order's note, and neither does this one
            'order_note' => !$order->channel->isPos() && is_string($order->notes) && trim($order->notes) !== '' ? mb_substr(trim($order->notes), 0, 200) : null,
            'item_ids' => $items,
            'order' => $this->orders->order($order),
        ];
    }

    /**
     * Where an online order goes; null: the till's own words (the table, "Olib ketish").
     */
    private static function label(Order $order): ?string
    {
        if ($order->channel->isPos()) {
            return null;
        }

        return 'Onlayn, ' . match ($order->order_type) {
            OrderType::DELIVERY => 'yetkazish',
            // An order from the table's QR code: its table
            OrderType::DINE_IN => trim((string) $order->table_ref) !== '' ? trim((string) $order->table_ref) : 'zalda',
            default => 'olib ketish',
        };
    }

    /**
     * Taken, not said to be printed, and no word is to be expected: the till is gone, or silent for TAKEN_SECONDS.
     */
    private static function unheard(object $row, Branch $branch, ?Device $taker): bool
    {
        return $taker === null || $taker->revoked_at !== null || (int) $taker->branch_id !== (int) $branch->id
            || Carbon::parse((string) data_get($row, 'taken_at'))->lt(now()->subSeconds(self::TAKEN_SECONDS));
    }

    private function taker(object $row): ?Device
    {
        return Device::query()->whereKey((int) data_get($row, 'taken_device_id'))->first();
    }

    /**
     * Too late to come out by itself.
     */
    private static function expired(object $row): bool
    {
        $limit = now()->subMinutes(self::AUTO_MINUTES);
        $due = data_get($row, 'due_at');

        return Carbon::parse((string) data_get($row, 'created_at'))->lt($limit) && ($due === null || Carbon::parse((string) $due)->lt($limit));
    }

    private static function station(object $row): ?int
    {
        $id = data_get($row, 'station_id');

        return $id !== null ? (int) $id : null;
    }

    private function branch(Device $device): ?Branch
    {
        return $device->type === DeviceType::POS && $device->branch_id !== null ? Branch::find($device->branch_id) : null;
    }

    /**
     * The branches' tickets neither printed nor closed, with `due_at`; null: every branch of the store.
     *
     * @param  list<int>|null  $branchIds
     */
    private function open(int $storeId, ?array $branchIds): Builder
    {
        return DB::table('pos_kitchen_ticket_requests')
            ->select('pos_kitchen_ticket_requests.*')
            ->selectRaw('(' . self::DUE . ') AS due_at')
            ->where('store_id', $storeId)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->whereNull('printed_at')
            ->whereNull('dismissed_at');
    }

    /**
     * Those of the last MISSED_HOURS that something is left to print of (entry()): the others take no place in a list.
     */
    private function printable(Builder $query): Builder
    {
        $void = KitchenTicketKind::VOID->value;
        $sent = KitchenTicketKind::SENT->value;
        $moved = KitchenTicketKind::MOVED->value;

        return $query
            ->where(fn ($query) => $query
                ->where('created_at', '>=', now()->subHours(self::MISSED_HOURS))
                ->orWhereRaw('(' . self::DUE . ') >= ?', [now()->subHours(self::MISSED_HOURS)]))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('orders')->whereColumn('orders.id', 'pos_kitchen_ticket_requests.order_id')
                ->where(fn ($query) => $query->where('pos_kitchen_ticket_requests.kind', $void)->orWhereNotIn('orders.status', array_column(self::GONE, 'value')))
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('order_items')->whereColumn('order_items.order_id', 'orders.id')
                    ->whereNull('order_items.deleted_at')
                    ->whereRaw('pos_kitchen_ticket_requests.item_ids @> to_jsonb(order_items.id)')
                    ->where(fn ($query) => $query->where('pos_kitchen_ticket_requests.kind', $void)
                        ->orWhere('order_items.kitchen_status', KitchenItemStatus::SENT->value)
                        ->orWhere(fn ($query) => $query->where('pos_kitchen_ticket_requests.kind', $moved)->where('order_items.kitchen_status', KitchenItemStatus::READY->value))
                        ->orWhere(fn ($query) => $query->where('pos_kitchen_ticket_requests.kind', $sent)
                            ->where('order_items.kitchen_status', KitchenItemStatus::PENDING->value)->whereNull('order_items.fire_mode')))));
    }

    private function row(Device $device, string $requestId): Builder
    {
        return DB::table('pos_kitchen_ticket_requests')
            ->where('request_id', strtolower($requestId))
            ->where('store_id', $device->store_id)
            ->where('branch_id', $device->branch_id);
    }
}
