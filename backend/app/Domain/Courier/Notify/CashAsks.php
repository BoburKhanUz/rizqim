<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Cash\CashAccounts;
use App\Domain\Courier\Cash\CashGlance;
use App\Domain\Courier\Cash\CashPositions;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Domain\Pos\Shifts\ShiftStatus;
use App\Features\Features;
use App\Jobs\EditCashNotice;
use App\Models\Order;
use App\Models\PosShift;
use App\Models\TelegramAction;
use App\Support\Money;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 7, K2-S5: what is asked of the staff about a courier's cash on an order, one thing of a kind at a time. The newest
 * TelegramAction of the order and kind is the ask; `used_at` null: it is open. Another sum, or a till that opened, is a new
 * ask in the place of the old one, with a button of its own; the messages already sent are edited to it (EditCashNotice),
 * and nobody is told twice. An ask is over when nothing is due any more, whoever settled it and wherever.
 *
 * The figures are read without a lock: they decide what is said. What is booked is decided by CashDesk under the account's.
 */
class CashAsks
{
    /** After this long a courier refused again is news again to staff who have no Telegram message that could be edited */
    private const AGAIN_MINUTES = 10;

    public function __construct(
        private readonly CourierCashBook $cash,
        private readonly CashPositions $positions,
        private readonly CashAccounts $accounts,
        private readonly CashGlance $glance,
    ) {}

    public function latest(int $orderId, TelegramOrderMessageKind $kind): ?TelegramAction
    {
        return TelegramAction::query()->where('order_id', $orderId)->where('action', 'like', "{$kind->value}:%")->orderByDesc('id')->first();
    }

    /** The open ask as it is now, null when it is over (or there was none). */
    public function review(int $orderId, TelegramOrderMessageKind $kind): ?TelegramAction
    {
        return $this->settle($orderId, $kind, null)[0];
    }

    /**
     * $courierId was refused, or their money is to go back.
     *
     * @return array{TelegramAction|null, bool} the ask, null when nothing is due; whether the staff have not heard of it
     */
    public function ask(int $orderId, TelegramOrderMessageKind $kind, int $courierId): array
    {
        return $this->settle($orderId, $kind, $courierId);
    }

    /**
     * @return array{TelegramAction|null, bool}
     */
    private function settle(int $orderId, TelegramOrderMessageKind $kind, ?int $courierId): array
    {
        $order = Order::query()->find($orderId);
        if ($order === null || !Features::enabledInRequest(Features::COURIER_APP, (int) $order->store_id)) {
            return [null, false];
        }
        [$ask, $fresh, $edit] = DB::transaction(function () use ($order, $kind, $courierId) {
            // Two refusals at once are one notice
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["{$kind->value}:{$order->id}"]);
            }
            $last = $this->latest((int) $order->id, $kind);
            $open = $last !== null && $last->used_at === null ? $last : null;
            if ($open === null && $courierId === null) {
                return [null, false, false];
            }
            $before = $open !== null ? CashAsk::of((string) $open->action) : null;
            $now = $this->now($order, $kind, $courierId ?? (int) $before?->courierId);
            if ($now === null) {
                $open?->update(['used_at' => now()]);

                return [null, false, $open !== null];
            }
            if ($open !== null && !($courierId !== null && $this->unseen($open))) {
                if ($before?->action() === $now->action() && $open->expires_at->isFuture()) {
                    return [$open, false, false];
                }

                return [$this->write($order, $now), false, true];
            }

            return [$this->write($order, $now), true, false];
        });
        if ($edit) {
            $this->edit((int) $order->id, $kind);
        }

        return [$ask, $fresh];
    }

    /** Rewrites the messages of an order's notice, each in a job of its own that reads the ask when it runs. */
    public function edit(int $orderId, TelegramOrderMessageKind $kind): void
    {
        TelegramOrderMessage::query()->where('order_id', $orderId)->where('kind', $kind->value)->orderBy('id')->pluck('id')
            ->each(fn (int $id) => Bus::dispatch(new EditCashNotice($id)));
    }

    /** What is to be asked about this courier at this moment; null: nothing. */
    private function now(Order $order, TelegramOrderMessageKind $kind, int $courierId): ?CashAsk
    {
        $this->glance->forget();

        return $kind === TelegramOrderMessageKind::CASH_DUE ? $this->due($order, $courierId) : $this->owed($order, $courierId);
    }

    /**
     * What the courier pays before they may take this order: the very `due` of the refusal. Only while the order waits for
     * them: an offer is accepted first, and money for food that is not theirs could not be received (CashDesk).
     */
    private function due(Order $order, int $courierId): ?CashAsk
    {
        $storeId = (int) $order->store_id;
        foreach ($this->positions->awaited($storeId, $courierId) as ['delivery' => $delivery]) {
            if ($delivery->order_id === (int) $order->id) {
                $due = Money::of($this->cash->dueAtPickup($order, $delivery, $courierId));

                return $due->isPositive() ? new CashAsk(TelegramOrderMessageKind::CASH_DUE, $courierId, $due, !$this->tillIsOpen($storeId, $delivery->branch_id)) : null;
            }
        }

        return null;
    }

    /** What the store owes the courier and no other order of theirs is waiting for. */
    private function owed(Order $order, int $courierId): ?CashAsk
    {
        $storeId = (int) $order->store_id;
        $position = $this->positions->of($storeId, $courierId, $this->accounts->find($storeId, $courierId));
        $awaited = Money::sum(...array_column($this->positions->awaited($storeId, $courierId), 'goods'));
        $sum = Money::min($position->maxPayout(), $position->balance->plus($position->held)->plus($awaited)->negated());

        return $sum->isPositive() ? new CashAsk(TelegramOrderMessageKind::CASH_OWED, $courierId, $sum, false) : null;
    }

    /**
     * Money taken by hand where a drawer is being counted ends up in the drawer without a movement: the till's report would
     * be wrong. So where a shift is open the till takes it, and the notice says so. An order of no branch: any till of the store.
     */
    private function tillIsOpen(int $storeId, ?int $branchId): bool
    {
        return PosShift::query()->where('store_id', $storeId)->where('status', ShiftStatus::OPEN->value)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))->exists();
    }

    /** An open ask that nobody has in Telegram (pushes only, a blocked bot): it cannot be edited, so it is said again after a while. */
    private function unseen(TelegramAction $open): bool
    {
        return $open->created_at?->lt(now()->subMinutes(self::AGAIN_MINUTES))
            && !TelegramOrderMessage::query()->where('order_id', $open->order_id)->where('kind', CashAsk::of((string) $open->action)?->kind->value)->exists();
    }

    private function write(Order $order, CashAsk $ask): TelegramAction
    {
        return TelegramAction::create(['order_id' => $order->id, 'action' => $ask->action(), 'token' => Str::random(32), 'expires_at' => now()->addHours(24)]);
    }
}
