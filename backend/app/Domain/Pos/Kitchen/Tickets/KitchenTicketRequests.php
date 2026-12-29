<?php

namespace App\Domain\Pos\Kitchen\Tickets;

use App\Domain\Pos\Kitchen\KitchenTargets;
use App\Domain\Pos\Menu\ComboKitchen;
use App\Domain\Pos\Sync\TransientDatabaseError;
use App\Enums\KitchenItemStatus;
use App\Events\Broadcast\KitchenTicketRequestedBroadcast;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * L review 2 #1 (docs/POS_SPEC.md 2.8, 2.11): a kitchen that works on paper gets every ticket no till printed itself.
 * The server never prints: it keeps a request (`pos_kitchen_ticket_requests`), one per station per change, tells the
 * branch's terminals (`kitchen.ticket_requested`), and one till takes it and prints it (KitchenTicketInbox), as the
 * waiter's bill print requests work.
 *
 * - sent(): dishes that went to the kitchen: from a waiter's phone or the browser, an online order accepted anywhere
 *   (the till, the panel, the partner app, Telegram, by itself), an order for later at its kitchen time, a held course.
 *   A dish is asked for once in the order's life.
 * - voided(): dishes taken off. One whose ticket is still waiting just leaves it; one on paper already gets a void
 *   ticket ("O'CHIRILDI").
 * - moved(): the order went to another table: a waiting ticket says the new one by itself (its content is read when a
 *   till takes it); for dishes on paper that are still cooking the station gets a note.
 * - dishMoved(): one dish, or a part of it, went to another table: the same, for that dish alone ("KO'CHIRILDI").
 *
 * What the till that made the change prints itself (KitchenTicketOrigin) is not asked for, except a station whose
 * printer that till cannot reach (on another till's cable). A station without a printer gets no request: a branch
 * without kitchen printers sees no change at all.
 *
 * The caller holds the order's row lock. A failure here never fails the order's change: it is reported and the ticket is
 * missing, as with a printer that is off; only a database that must be asked again (a deadlock, a lost connection)
 * goes through.
 */
class KitchenTicketRequests
{
    /** Rows are pruned after this many days. */
    public const KEEP_DAYS = 2;

    public function __construct(
        private readonly KitchenTicketOrigin $origin,
    ) {}

    /**
     * @param  list<int>  $itemIds
     * @param  bool  $tillPrints  whether the cashier app prints this change itself when it is the one that made it
     */
    public function sent(Order $order, array $itemIds, ?User $actor = null, bool $tillPrints = true): void
    {
        $this->quietly($order, function (Branch $branch) use ($order, $itemIds, $actor, $tillPrints) {
            $asked = [];
            foreach ($this->rows($order)->where('kind', KitchenTicketKind::SENT->value)->get() as $row) {
                $asked = [...$asked, ...self::ids($row)];
            }
            $items = $this->items($order, array_values(array_diff($itemIds, $asked)));

            $this->ask($order, $branch, KitchenTicketKind::SENT, self::lines($items, $branch), $tillPrints ? $actor : null, $tillPrints);
        });
    }

    /**
     * @param  array<int, KitchenItemStatus>  $was  the voided lines that had reached the kitchen: id => their state before
     * @param  string|null  $note  why, when the lines do not say it (an online order cancelled whole)
     */
    public function voided(Order $order, array $was, ?User $actor = null, bool $tillPrints = true, ?string $note = null): void
    {
        $this->quietly($order, function (Branch $branch) use ($order, $was, $actor, $tillPrints, $note) {
            $online = !$order->channel->isPos();
            $waiting = [];
            $onPaper = [];
            foreach ($this->rows($order)->where('kind', KitchenTicketKind::SENT->value)->get() as $row) {
                if ($row->taken_at === null && $row->dismissed_at === null) {
                    $waiting[] = $row;
                } else {
                    $onPaper[] = $row;
                }
            }
            $items = $this->items($order, array_keys(array_filter($was, fn (KitchenItemStatus $status) => $status !== KitchenItemStatus::SERVED)))
                ->filter(fn (OrderItem $item) => $online || self::recent($item));
            $lines = array_filter(
                self::lines($items, $branch),
                fn (array $line) => !self::on($waiting, $line)
                    // An online line nobody asked a ticket for was never on paper; a POS line may have been printed by its till
                    && (!$online || self::on($onPaper, $line)),
            );

            $this->ask($order, $branch, KitchenTicketKind::VOID, $lines, $tillPrints ? $actor : null, $tillPrints, $note);
        });
    }

    /**
     * @param  string|null  $from  the place the dishes were meant for
     * @param  list<int>|null  $itemIds  only these lines (null: the whole order)
     */
    public function moved(Order $order, ?string $from, ?array $itemIds = null): void
    {
        $this->quietly($order, function (Branch $branch) use ($order, $from, $itemIds) {
            // On a waiting ticket (or a waiting note of an earlier move): it says the new table when it is printed
            $waiting = $this->rows($order)->whereNull('taken_at')->whereNull('dismissed_at')->where('kind', '!=', KitchenTicketKind::VOID->value)->get()->all();
            $items = OrderItem::where('order_id', $order->id)
                ->when($itemIds !== null, fn ($query) => $query->whereIn('id', $itemIds))
                ->where('kitchen_status', KitchenItemStatus::SENT->value)
                ->whereNotNull('sent_at')
                ->orderBy('id')
                ->get()
                ->filter(self::recent(...));
            $lines = array_filter(self::lines($items, $branch), fn (array $line) => !self::on($waiting, $line));

            // The till's own screens print nothing for a move
            $this->ask($order, $branch, KitchenTicketKind::MOVED, $lines, null, false, $from ?? 'Stolsiz');
        });
    }

    /**
     * $source was joined into $target: its waiting tickets follow their dishes, the ones on paper are told the new table.
     *
     * @param  list<int>  $itemIds  the source's lines, the target's now
     */
    public function merged(Order $target, Order $source, array $itemIds): void
    {
        $this->quietly($target, function () use ($target, $source) {
            DB::table('pos_kitchen_ticket_requests')
                ->where('store_id', $source->store_id)
                ->where('order_id', $source->id)
                ->whereNull('printed_at')
                ->update(['order_id' => $target->id]);
        });
        $this->moved($target, $source->table_ref, $itemIds);
    }

    /**
     * One dish ($itemId at $source), or a part of it, is $target's line $moved now (PosOrderService::moveItem). What is
     * not on paper yet follows it: a ticket to cook says the new table, a note of an earlier move keeps the place the
     * paper says (back there: nothing to tell). The stations that have it on paper get a note, printed by the till that
     * moved it where it reaches the printer. Served or never sent: nothing.
     *
     * @param  string  $from  the place it was meant for
     * @param  string  $to  its place now
     */
    public function dishMoved(Order $source, Order $target, int $itemId, OrderItem $moved, string $from, string $to, User $actor): void
    {
        $this->quietly($target, function (Branch $branch) use ($source, $target, $itemId, $moved, $from, $to, $actor) {
            $id = (int) $moved->id;
            $followed = [];
            $rows = $this->rows($source)->whereNull('printed_at')->whereNull('dismissed_at')->where('kind', '!=', KitchenTicketKind::VOID->value)->get()
                ->filter(fn (object $row) => in_array($itemId, self::ids($row), true));
            foreach ($rows as $row) {
                $free = data_get($row, 'taken_at') === null;
                // The lines this ticket is still about at the first table (of a part moved: the rest of the dish)
                $stay = OrderItem::where('order_id', $source->id)->whereIn('id', self::ids($row))->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
                $request = DB::table('pos_kitchen_ticket_requests')->where('id', data_get($row, 'id'));
                $back = $free && data_get($row, 'kind') === KitchenTicketKind::MOVED->value && data_get($row, 'note') === $to;
                if ($stay === []) {
                    // A till that holds it goes on with it: a request that vanished takes its job out of the printer's queue
                    $back ? $request->delete() : $request->update(['order_id' => $target->id]);
                } elseif ($free) {
                    $request->update(['item_ids' => json_encode($stay)]);
                    if (!$back) {
                        DB::table('pos_kitchen_ticket_requests')->insert(['request_id' => (string) Str::uuid(), 'order_id' => $target->id, 'item_ids' => json_encode([$id])]
                            + array_diff_key((array) $row, ['id' => 1]));
                        event(new KitchenTicketRequestedBroadcast($target, KitchenTicketKind::from((string) data_get($row, 'kind')), $this->tillAt($branch, $row)));
                    }
                }
                if ($free) {
                    $followed[] = (object) ['station_id' => data_get($row, 'station_id'), 'item_ids' => json_encode([$id])];
                }
            }

            // On the pass (ready) its paper still says the first table
            $items = $this->items($target, [$id])
                ->filter(fn (OrderItem $item) => in_array($item->kitchen_status, [KitchenItemStatus::SENT, KitchenItemStatus::READY], true) && self::recent($item));
            $lines = array_filter(self::lines($items, $branch), fn (array $line) => !self::on($followed, $line));
            $this->ask($target, $branch, KitchenTicketKind::MOVED, $lines, $actor, true, $from, true);
        });
    }

    /**
     * The hub printed the dishes of a request itself while the internet was gone, and the server had asked a till for them
     * already (its answer was lost, the request came again): on paper, nobody is asked any more.
     *
     * @param  list<string>  $keys  what names the request (KitchenTicketOrigin::key())
     * @param  list<int|null>|null  $stations  the stations it printed; null: every one whose printer it reaches
     */
    public function printedByHub(Device $hub, array $keys, ?array $stations): void
    {
        $branch = $hub->branch_id !== null ? Branch::find($hub->branch_id) : null;
        $keys = array_values(array_unique(array_map('strtolower', array_filter($keys, Str::isUuid(...)))));
        if ($branch === null || $keys === [] || $stations === []) {
            return;
        }

        $this->guarded(function () use ($hub, $branch, $keys, $stations) {
            $open = fn () => DB::table('pos_kitchen_ticket_requests')
                ->where('store_id', $hub->store_id)
                ->where('branch_id', $branch->id)
                ->whereIn('source_key', $keys)
                ->where('kind', KitchenTicketKind::SENT->value)
                ->whereNull('printed_at');
            $printers = new KitchenPrinters();
            $printed = [];
            foreach ($open()->get(['id', 'station_id']) as $row) {
                $station = $row->station_id !== null ? (int) $row->station_id : null;
                if ($stations !== null ? in_array($station, $stations, true) : $printers->printerFor($branch, $station, $hub) !== null) {
                    $printed[] = (int) $row->id;
                }
            }
            if ($printed !== []) {
                $open()->whereIn('id', $printed)->update(['taken_at' => now(), 'taken_device_id' => $hub->id, 'printed_at' => now()]);
            }
        });
    }

    /**
     * Where the lines cook: one entry per line and station. A combo line has no station of its own: it is named on the
     * ticket of every station that cooks a part of it (LR review C1; the till prints that station's parts only:
     * `combo_parts[].station_id`).
     *
     * @param  Collection<int, OrderItem>  $items
     * @return list<array{item: int, station: int|null, combo: bool}>
     */
    private static function lines(Collection $items, Branch $branch): array
    {
        $stations = new KitchenTargets();
        $parts = ComboKitchen::partStations($items);
        $lines = [];
        foreach ($items as $item) {
            $id = (int) $item->id;
            $cooks = $parts[$id] ?? [];
            foreach ($cooks !== [] ? array_unique($cooks, SORT_REGULAR) : [$stations->stationOf($item, (int) $branch->id)] as $station) {
                $lines[] = ['item' => $id, 'station' => $station, 'combo' => $cooks !== []];
            }
        }

        return $lines;
    }

    /**
     * Whether one of these requests names the line (a combo's: the request of that very station).
     *
     * @param  array<int, object>  $rows
     * @param  array{item: int, station: int|null, combo: bool}  $line
     */
    private static function on(array $rows, array $line): bool
    {
        foreach ($rows as $row) {
            $station = data_get($row, 'station_id');
            if (in_array($line['item'], self::ids($row), true) && (!$line['combo'] || ($station !== null ? (int) $station : null) === $line['station'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The till a waiting request is for, as the broadcast names it.
     *
     * @return list<string>
     */
    private function tillAt(Branch $branch, object $row): array
    {
        $printers = new KitchenPrinters();
        $station = data_get($row, 'station_id');
        $printer = $printers->printerFor($branch, $station !== null ? (int) $station : null);

        $till = $printer !== null ? $printers->tillOf($branch, $printer) : null;

        return $till !== null ? [(string) $till->uuid] : [];
    }

    /**
     * @param  array<int, array{item: int, station: int|null, combo: bool}>  $lines
     * @param  bool  $held  the till that made the change does not know what to print: where it reaches the printer the
     *                      request is asked too, as one it already took (it prints it, and after a restart as well)
     */
    private function ask(Order $order, Branch $branch, KitchenTicketKind $kind, array $lines, ?User $actor, bool $tillPrints, ?string $note = null, bool $held = false): void
    {
        $at = $this->origin->at() ?? now();
        // Synced after a long outage: the food was served hours ago
        if ($lines === [] || $at->lt(now()->subHours(KitchenTicketInbox::MISSED_HOURS))) {
            return;
        }

        $printers = new KitchenPrinters();
        $till = $tillPrints ? $this->origin->printsItself($actor) : null;
        $requests = [];
        $targets = [];
        $stations = [];
        foreach ($lines as $line) {
            $stations[$line['station'] ?? 0][] = $line['item'];
        }
        foreach ($stations as $station => $ids) {
            $stationId = $station !== 0 ? $station : null;
            $printer = $printers->printerFor($branch, $stationId);
            if ($printer === null || ($kind === KitchenTicketKind::SENT && $this->origin->printedAt($stationId)) ) {
                continue;
            }
            $own = $till !== null && $printers->printerFor($branch, $stationId, $till) !== null;
            if ($own && !$held) {
                continue;
            }

            $requests[] = [
                'request_id' => (string) Str::uuid(),
                'store_id' => $order->store_id,
                'branch_id' => $branch->id,
                'order_id' => $order->id,
                'kind' => $kind->value,
                'station_id' => $stationId,
                'item_ids' => json_encode($ids),
                'note' => $note !== null ? mb_substr($note, 0, 120) : null,
                'source_key' => $this->origin->key(),
                'taken_at' => $own ? now() : null,
                'taken_device_id' => $own ? $till->id : null,
                'created_at' => $at,
            ];
            $targets[] = $own ? $till->uuid : $printers->tillOf($branch, $printer)?->uuid;
        }
        if ($requests === []) {
            return;
        }

        DB::table('pos_kitchen_ticket_requests')->insert($requests);
        DB::table('pos_kitchen_ticket_requests')
            ->where('store_id', $order->store_id)
            ->where('branch_id', $branch->id)
            ->where('created_at', '<', now()->subDays(self::KEEP_DAYS))
            ->delete();

        event(new KitchenTicketRequestedBroadcast($order, $kind, array_values(array_unique(array_filter($targets)))));
    }

    /**
     * @param  Closure(Branch): void  $work
     */
    private function quietly(Order $order, Closure $work): void
    {
        $branch = $order->branch_id !== null ? Branch::find($order->branch_id) : null;
        if ($branch === null) {
            return;
        }

        $this->guarded(fn () => $work($branch));
    }

    /**
     * @param  Closure(): void  $work
     */
    private function guarded(Closure $work): void
    {
        try {
            // A savepoint of its own: a statement that fails leaves the order's transaction usable
            DB::transaction($work);
        } catch (Throwable $e) {
            if (TransientDatabaseError::is($e)) {
                throw $e;
            }
            report($e);
        }
    }

    private function rows(Order $order): \Illuminate\Database\Query\Builder
    {
        return DB::table('pos_kitchen_ticket_requests')->where('store_id', $order->store_id)->where('order_id', $order->id);
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, OrderItem>
     */
    private function items(Order $order, array $ids): Collection
    {
        return OrderItem::where('order_id', $order->id)->whereIn('id', $ids)->orderBy('id')->get();
    }

    /** Sent within the hours a paper still says anything. */
    private static function recent(OrderItem $item): bool
    {
        return $item->sent_at !== null && Carbon::parse($item->sent_at)->gte(now()->subHours(KitchenTicketInbox::MISSED_HOURS));
    }

    /**
     * @return list<int>
     */
    public static function ids(object $row): array
    {
        return array_values(array_map('intval', (array) json_decode((string) data_get($row, 'item_ids', '[]'), true)));
    }
}
