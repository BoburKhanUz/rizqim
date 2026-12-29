<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Cash\CashAccounts;
use App\Domain\Courier\Cash\CashGlance;
use App\Domain\Courier\Cash\CashOfDelivery;
use App\Domain\Courier\Cash\CashPositions;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Domain\Pos\Shifts\ShiftStatus;
use App\Features\Features;
use App\Jobs\EditCashNotice;
use App\Models\Order;
use App\Models\PosShift;
use App\Models\TelegramAction;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 7, K2-S5: what is asked of the staff about a courier's cash on an order, one thing of a kind at a time. The newest
 * TelegramAction of the order and kind is the ask; `used_at` null: it is open. Another sum, or a till that opened, is a new
 * ask in the place of the old one, with a button of its own; the messages already sent are edited to it (EditCashNotice),
 * and nobody is told twice.
 *
 * "Paid" lets the food out of the store, so it is said by the reckoning of the pickup, for all the courier's waiting orders
 * together (they share one account, and any of them may leave first), and followed until the food has left: another order that
 * takes the credit, money given back or a lower limit opens the ask again (CashAskEnd).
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
        private readonly CashOfDelivery $delivered,
    ) {}

    public function latest(int $orderId, TelegramOrderMessageKind $kind): ?TelegramAction
    {
        return TelegramAction::query()->where('order_id', $orderId)->where('action', 'like', "{$kind->value}:%")->orderByDesc('id')->first();
    }

    /** The open ask as it is now; null: nothing is asked (or never was). */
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
            $before = $last !== null ? CashAsk::of((string) $last->action) : null;
            if ($before === null || $before->end?->isFinal()) {
                $last = $before = null;
            }
            if ($before === null && $courierId === null) {
                return [null, false, false];
            }
            $courier = $courierId ?? $before->courierId;
            $known = $before?->courierId === $courier ? $before : null;
            $now = $this->now($order, $kind, $courier, $known);
            $open = $last !== null && $before->end === null ? $last : null;

            if ($now->end !== null) {
                $end = $known !== null ? $now->end : CashAskEnd::OVER;
                if ($last === null || $before->end === $end) {
                    return [null, false, false];
                }
                $last->update(['action' => $before->ended($end)->action(), 'used_at' => $last->used_at ?? now()]);

                return [null, false, true];
            }

            // A refusal is news, unless it was told: an ask that came back without a word was not (CashAsk::AGAIN)
            $heard = $courierId === null || ($known !== null
                && ($now->state === CashAsk::SOME || ($open !== null && $known->state === CashAsk::DUE && !$this->unseen($open))));
            if (!$heard) {
                return [$this->write($order, $now), true, $last !== null];
            }
            if ($now->state === CashAsk::DUE && $known !== null && ($open === null || $known->state !== CashAsk::DUE)) {
                $now = $now->in(CashAsk::AGAIN);
            }
            if ($open !== null && $known !== null && $known->saysAs($now) && $open->expires_at->isFuture()) {
                // The same words and the same button; the limit they are measured by may be another
                $open->update(['action' => $now->action()]);

                return [$open, false, false];
            }

            return [$this->write($order, $now), false, true];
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

    /**
     * What the courier paid in, or was given, since the matter was first asked about: the oldest first.
     *
     * @return Collection<int, CourierCashHandover>
     */
    public function handedOver(int $storeId, CashAsk $ask): Collection
    {
        return $this->since($storeId, $ask->courierId, $ask->since, $ask->kind)->orderBy('id')->get();
    }

    /**
     * How the matter stands with this courier at this moment: an open ask, or its end.
     *
     * @param  CashAsk|null  $known  what was said about it last, while it is not over
     */
    private function now(Order $order, TelegramOrderMessageKind $kind, int $courierId, ?CashAsk $known): CashAsk
    {
        $this->glance->forget();
        // Read before the figures: a payment that lands in between counts as one that came after
        $since = $known !== null ? $known->since : (int) CourierCashHandover::query()->where('store_id', $order->store_id)->where('courier_id', $courierId)->max('id');

        return $kind === TelegramOrderMessageKind::CASH_DUE ? $this->due($order, $courierId, $known, $since) : $this->owed($order, $courierId, $since);
    }

    /**
     * What the courier pays before they may take this order: the very `due` of the refusal; and when it alone could go out for
     * what they paid, what is still missing for all that wait. Only while the order waits for them: an offer is accepted first,
     * and money for food that is not theirs could not be received (CashDesk).
     */
    private function due(Order $order, int $courierId, ?CashAsk $known, int $since): CashAsk
    {
        $storeId = (int) $order->store_id;
        $kind = TelegramOrderMessageKind::CASH_DUE;
        $position = $this->positions->of($storeId, $courierId, $this->accounts->find($storeId, $courierId));
        $ask = new CashAsk($kind, $courierId, Money::zero(), false, CashAsk::DUE, $position->limit, $since);
        // Not above the limit the money was asked with, and money came: a limit raised since pays for nothing
        $limit = $known !== null ? $known->limit : $position->limit;
        $paid = fn (Money|int $goods) => !$position->balance->plus($position->held)->plus($goods)->isGreaterThan($limit) && $this->since($storeId, $courierId, $since, $kind)->exists();

        $awaited = $this->positions->awaited($storeId, $courierId);
        $mine = null;
        foreach ($awaited as $one) {
            $mine = $one['delivery']->order_id === (int) $order->id ? $one : $mine;
        }
        if ($mine === null) {
            $delivery = Delivery::query()->where('order_id', $order->id)->first();
            $left = $delivery !== null && ($delivery->cash_held_by === $courierId || ($delivery->courier_id === $courierId && $delivery->state === DeliveryState::DELIVERED));

            return $ask->ended(match (true) {
                !$left => CashAskEnd::OVER,
                $paid(0) => CashAskEnd::SENT,
                default => CashAskEnd::TAKEN,
            });
        }

        $due = Money::of($this->cash->dueAtPickup($order, $mine['delivery'], $courierId));
        $all = Money::sum(...array_column($awaited, 'goods'));
        [$sum, $state] = [$due, CashAsk::DUE];
        if (!$due->isPositive()) {
            if (!$paid($mine['goods'])) {
                return $ask->ended(CashAskEnd::FREE);
            }
            // No limit is asked of whoever answers for the couriers' cash
            $sum = $this->delivered->keepsTheCash(User::query()->find($courierId), $storeId) ? Money::zero() : $position->missingFor($all);
            $state = CashAsk::SOME;
        }
        if (!$sum->isPositive()) {
            return $ask->ended($paid($all) ? CashAskEnd::PAID : CashAskEnd::FREE);
        }

        return new CashAsk($kind, $courierId, $sum, !$this->tillIsOpen($storeId, $mine['delivery']->branch_id), $state, $position->limit, $since);
    }

    /** What the store owes the courier and no other order of theirs is waiting for. */
    private function owed(Order $order, int $courierId, int $since): CashAsk
    {
        $storeId = (int) $order->store_id;
        $position = $this->positions->of($storeId, $courierId, $this->accounts->find($storeId, $courierId));
        $awaited = Money::sum(...array_column($this->positions->awaited($storeId, $courierId), 'goods'));
        $sum = Money::min($position->maxPayout(), $position->balance->plus($position->held)->plus($awaited)->negated());
        $ask = new CashAsk(TelegramOrderMessageKind::CASH_OWED, $courierId, Money::max($sum, 0), false, CashAsk::DUE, $position->limit, $since);

        return $sum->isPositive() ? $ask : $ask->ended(CashAskEnd::OVER);
    }

    /** @return Builder<CourierCashHandover> */
    private function since(int $storeId, int $courierId, int $since, TelegramOrderMessageKind $kind): Builder
    {
        // By the number, not the time: a payment and the ask it changed share a second
        return CourierCashHandover::query()->where('store_id', $storeId)->where('courier_id', $courierId)->where('id', '>', $since)
            ->where('direction', $kind === TelegramOrderMessageKind::CASH_DUE ? HandoverDirection::IN->value : HandoverDirection::OUT->value);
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
