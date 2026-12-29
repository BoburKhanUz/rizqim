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
 * The time limit: a ticket older than AUTO_MINUTES never comes out by itself: after an hour without the till the food
 * of old tickets is served or refused, and a pile of them would hide the new ones. It is listed as missed for
 * MISSED_HOURS on every till of the branch, to be printed or closed by hand. A ticket whose till does not take it for
 * SILENT_SECONDS (switched off, offline) shows as missed on the other tills at once.
 */
class KitchenTicketInbox
{
    /** A ticket older than this does not come out by itself. */
    public const AUTO_MINUTES = 20;

    /** Its own till has not taken it for so long: the other tills are told. */
    public const SILENT_SECONDS = 120;

    /** What did not come out is shown for so long. */
    public const MISSED_HOURS = 3;

    /** The most one list returns. */
    public const LIMIT = 20;

    /** One ticket: what to print and the order as the till reads it (`item_ids` names the ticket's lines). */
    public const ENTRY = 'array{request_id: string, kind: ' . KitchenTicketKind::class . ', station_id: int|null, printer_id: int|null, target_device: string|null, target_name: string|null, source_key: string|null, requested_at: string, note: string|null, order_label: string|null, order_note: string|null, item_ids: list<int>, order: ' . \App\Http\Controllers\Api\V1\PosHall\PosOrderController::ORDER . '}';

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
        $rows = DB::table('pos_kitchen_ticket_requests')
            ->where('store_id', $device->store_id)
            ->where('branch_id', $branch->id)
            ->whereNull('printed_at')
            ->whereNull('dismissed_at')
            ->where('created_at', '>=', now()->subHours(self::MISSED_HOURS))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
        $orders = Order::query()->with(PosOrderPresenter::RELATIONS)->whereIn('id', $rows->pluck('order_id')->unique()->all())->get()->keyBy('id');

        $requests = [];
        $missed = [];
        foreach ($rows as $row) {
            $list = $this->listOf($row, $device, $branch, $printers);
            $order = $orders->get((int) $row->order_id);
            if ($list === null || $order === null || count($list === 'requests' ? $requests : $missed) >= self::LIMIT) {
                continue;
            }
            $entry = $this->entry($row, $order, $branch, $printers);
            if ($entry === null) {
                continue;
            }
            if ($list === 'requests') {
                $requests[] = $entry;
            } else {
                $missed[] = $entry;
            }
        }

        return ['requests' => $requests, 'missed' => $missed];
    }

    /**
     * The till takes the ticket before it prints it. Null: the branch has no such request.
     *
     * @return array{claimed: bool, ticket: array<string, mixed>|null}|null
     */
    public function claim(Device $device, string $requestId): ?array
    {
        $branch = $this->branch($device);
        $row = $branch !== null ? $this->row($device, $requestId)->first() : null;
        if ($branch === null || $row === null) {
            return null;
        }

        return DB::transaction(function () use ($device, $requestId, $branch, $row) {
            // The order first, as whoever changes it: a cancellation, a void or a move is on this ticket or comes after it
            $order = Order::whereKey($row->order_id)->lockForUpdate()->first();
            $row = $this->row($device, $requestId)->lockForUpdate()->first();
            $printers = new KitchenPrinters();
            $refused = ['claimed' => false, 'ticket' => null];
            if ($order === null || $row === null || (int) $row->order_id !== (int) $order->id || $row->printed_at !== null || $row->dismissed_at !== null) {
                return $refused;
            }
            $own = (int) $row->taken_device_id === (int) $device->id;
            // Another till has it on its printer (one that did not say so for AUTO_MINUTES may be taken over by hand)
            if ($row->taken_at !== null && !$own && !self::expired($row)) {
                return $refused;
            }
            if ($printers->printerFor($branch, $row->station_id !== null ? (int) $row->station_id : null, $device) === null) {
                return $refused;
            }
            $entry = $this->entry($row, $order->load(PosOrderPresenter::RELATIONS), $branch, $printers);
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
     * @return 'requests'|'missed'|null
     */
    private function listOf(object $row, Device $device, Branch $branch, KitchenPrinters $printers): ?string
    {
        if (self::expired($row)) {
            return 'missed';
        }
        $taken = data_get($row, 'taken_device_id');
        if ($taken !== null) {
            return (int) $taken === (int) $device->id ? 'requests' : null;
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
    private function entry(object $row, Order $order, Branch $branch, KitchenPrinters $printers): ?array
    {
        $kind = KitchenTicketKind::from((string) data_get($row, 'kind'));
        $ids = KitchenTicketRequests::ids($row);
        $items = $order->items
            ->filter(fn (OrderItem $item) => in_array((int) $item->id, $ids, true) && match ($kind) {
                KitchenTicketKind::SENT => $item->kitchen_status === KitchenItemStatus::SENT || ($item->kitchen_status === KitchenItemStatus::PENDING && $item->fire_mode === null),
                KitchenTicketKind::MOVED => $item->kitchen_status === KitchenItemStatus::SENT,
                KitchenTicketKind::VOID => true,
            })
            ->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $gone = in_array($order->status, [OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED], true);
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

    private static function expired(object $row): bool
    {
        return Carbon::parse((string) data_get($row, 'created_at'))->lt(now()->subMinutes(self::AUTO_MINUTES));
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

    private function row(Device $device, string $requestId): \Illuminate\Database\Query\Builder
    {
        return DB::table('pos_kitchen_ticket_requests')
            ->where('request_id', strtolower($requestId))
            ->where('store_id', $device->store_id)
            ->where('branch_id', $device->branch_id);
    }
}
