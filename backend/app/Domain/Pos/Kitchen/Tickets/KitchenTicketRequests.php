<?php

namespace App\Domain\Pos\Kitchen\Tickets;

use App\Domain\Pos\Kitchen\KitchenTargets;
use App\Domain\Pos\Sync\TransientDatabaseError;
use App\Enums\KitchenItemStatus;
use App\Events\Broadcast\KitchenTicketRequestedBroadcast;
use App\Models\Branch;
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

            $this->ask($order, $branch, KitchenTicketKind::SENT, $items, $tillPrints ? $actor : null, $tillPrints);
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
                    $waiting = [...$waiting, ...self::ids($row)];
                } else {
                    $onPaper = [...$onPaper, ...self::ids($row)];
                }
            }
            $items = $this->items($order, array_keys(array_filter($was, fn (KitchenItemStatus $status) => $status !== KitchenItemStatus::SERVED)))
                ->reject(fn (OrderItem $item) => in_array((int) $item->id, $waiting, true))
                // An online line nobody asked a ticket for was never on paper; a POS line may have been printed by its till
                ->filter(fn (OrderItem $item) => $online ? in_array((int) $item->id, $onPaper, true) : self::recent($item));

            $this->ask($order, $branch, KitchenTicketKind::VOID, $items, $tillPrints ? $actor : null, $tillPrints, $note);
        });
    }

    /**
     * @param  string|null  $from  the place the dishes were meant for
     * @param  list<int>|null  $itemIds  only these lines (null: the whole order)
     */
    public function moved(Order $order, ?string $from, ?array $itemIds = null): void
    {
        $this->quietly($order, function (Branch $branch) use ($order, $from, $itemIds) {
            $rows = $this->rows($order)->whereNull('taken_at')->whereNull('dismissed_at')->get();
            // On a waiting ticket (or a waiting note of an earlier move): it says the new table when it is printed
            $waiting = [];
            foreach ($rows as $row) {
                if ($row->kind !== KitchenTicketKind::VOID->value) {
                    $waiting = [...$waiting, ...self::ids($row)];
                }
            }
            $items = OrderItem::where('order_id', $order->id)
                ->when($itemIds !== null, fn ($query) => $query->whereIn('id', $itemIds))
                ->where('kitchen_status', KitchenItemStatus::SENT->value)
                ->whereNotNull('sent_at')
                ->whereNotIn('id', $waiting)
                ->orderBy('id')
                ->get()
                ->filter(self::recent(...));

            // The till's own screens print nothing for a move
            $this->ask($order, $branch, KitchenTicketKind::MOVED, $items, null, false, $from ?? 'Stolsiz');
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
     * @param  Collection<int, OrderItem>  $items
     */
    private function ask(Order $order, Branch $branch, KitchenTicketKind $kind, Collection $items, ?User $actor, bool $tillPrints, ?string $note = null): void
    {
        $at = $this->origin->at() ?? now();
        // Synced after a long outage: the food was served hours ago
        if ($items->isEmpty() || $at->lt(now()->subHours(KitchenTicketInbox::MISSED_HOURS))) {
            return;
        }

        $printers = new KitchenPrinters();
        $stations = new KitchenTargets();
        $till = $tillPrints ? $this->origin->printsItself($actor) : null;
        $requests = [];
        $targets = [];
        foreach ($items->groupBy(fn (OrderItem $item) => $stations->stationOf($item, (int) $branch->id) ?? 0) as $station => $lines) {
            $stationId = (int) $station !== 0 ? (int) $station : null;
            $printer = $printers->printerFor($branch, $stationId);
            if ($printer === null || ($till !== null && $printers->printerFor($branch, $stationId, $till) !== null)) {
                continue;
            }

            $requests[] = [
                'request_id' => (string) Str::uuid(),
                'store_id' => $order->store_id,
                'branch_id' => $branch->id,
                'order_id' => $order->id,
                'kind' => $kind->value,
                'station_id' => $stationId,
                'item_ids' => json_encode($lines->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),
                'note' => $note !== null ? mb_substr($note, 0, 120) : null,
                'source_key' => $this->origin->key(),
                'created_at' => $at,
            ];
            $targets[] = $printers->tillOf($branch, $printer)?->uuid;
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

        try {
            // A savepoint of its own: a statement that fails leaves the order's transaction usable
            DB::transaction(fn () => $work($branch));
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
