<?php

namespace App\Domain\Courier\Deliveries;

use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Enums\CourierSyncStatus;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Enums\ReturnResult;
use App\Domain\Courier\Models\CourierOp;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use Illuminate\Support\Carbon;

/**
 * Phase 7, K2-FM2 (docs/PHASE7_K2_PLAN.md, the last section): which food is which. The foods of an order that left the store are numbered
 * 1, 2, 3...: `food_no` is the last one, and `cash_held_by` holds that one. Written off (`food_gone_at`), what leaves next is another; brought
 * back, the same one leaves again. The journal's lines and the cash account's name the number of the food they are about.
 *
 * Ask it with the order's and the delivery's row locked.
 */
final class DeliveryFoods
{
    /** The key of a `delivered` line whose food was written off as lost, when nobody had decided that it is the one */
    public const FOUND = 'food_found';

    /** The food that is out, or was last; a row on its way from before the numbers has its first. */
    public static function last(Delivery $delivery): int
    {
        return max(1, (int) $delivery->food_no);
    }

    /** The number of what leaves the store now. */
    public static function next(Delivery $delivery): int
    {
        return $delivery->food_gone_at !== null ? self::last($delivery) + 1 : self::last($delivery);
    }

    /**
     * The number of what $courierId says they took ($word), where nobody holds food of the order: told late, it may be another one than what
     * leaves the store now, but never one that was written off, nor, on an order that is over, one that was written off as another
     * courier's and turned out to be with the customer. So a food is lost once, by one courier (courier_cash_entries_goods_lost_unique).
     */
    public function taken(Delivery $delivery, int $courierId, FoodWord $word): int
    {
        $food = max($word->writtenOff ? 0 : $word->food, self::next($delivery));
        $others = $food === self::last($delivery) && DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', DeliveryEventType::RETURN_CONFIRMED->value)
            ->where('courier_id', '!=', $courierId)->get()->contains(fn (DeliveryEvent $line) => ($line->payload['result'] ?? null) === ReturnResult::LOST->value && $line->foodNo() === $food);

        return $others ? $food + 1 : $food;
    }

    /**
     * Which food a word of $courierId's is about that they said at $at (their phone's time on the server's clock, not clamped; it may be of
     * long ago, and the order somebody else's by now). Couriers take food from the store or from the one who has it on the way.
     *
     *  - They hold food on paper, and had not taken it for a later assignment, or after these words: that one. (Else it is as anybody else's.)
     *  - Somebody else does. Given the order after that courier had taken it, they took it from them; but where they had lost food of it and
     *    do not say that they took any ($took: they do), that may be the one. Given it before, or not since, theirs is another food. The
     *    holder's stays with the holder then.
     *  - Whoever does: food of theirs that the staff had back by then is not what they mean, if they had lost one before it.
     *  - Nobody does: what they took for that assignment; the food they lost, when nobody told of a pickup of theirs since; else the one that
     *    was out with somebody when they were given the order, and was written off from under them since; else the next one to leave the store.
     *
     * @param  Carbon|null  $heard  when the server got words a person decides about now: what they have pressed since is of another food
     */
    public function toldBy(Delivery $delivery, int $courierId, Carbon $at, bool $took = false, ?Carbon $heard = null): FoodWord
    {
        $holder = $delivery->cash_held_by;
        $journal = DeliveryEvent::query()->where('delivery_id', $delivery->id)
            ->whereIn('type', [DeliveryEventType::ASSIGNED->value, DeliveryEventType::OFFERED->value, DeliveryEventType::PICKED_UP->value, DeliveryEventType::RETURN_CONFIRMED->value])
            ->orderBy('id')->get();
        $theirs = $journal->filter(fn (DeliveryEvent $line) => $line->courier_id === $courierId && in_array($line->type, [DeliveryEventType::ASSIGNED, DeliveryEventType::OFFERED], true));
        // The assignment the word is about. A phone's clock says anything: earlier than all of them, the first
        $given = $theirs->last(fn (DeliveryEvent $line) => $line->occurred_at->lte($at)) ?? $theirs->first();
        $again = $given !== null ? $theirs->first(fn (DeliveryEvent $line) => $line->id > $given->id) : null;
        $lost = $journal->filter(fn (DeliveryEvent $line) => $line->type === DeliveryEventType::RETURN_CONFIRMED && ($line->payload['result'] ?? null) === ReturnResult::LOST->value);

        $pickups = $journal->filter(fn (DeliveryEvent $line) => $line->type === DeliveryEventType::PICKED_UP);
        // Pressed by them (not a step filled in), said later and heard no earlier. It ends what the words can be about, as the next assignment does
        $newer = $heard === null ? null : $pickups->first(fn (DeliveryEvent $line) => $line->courier_id === $courierId && $line->op_id !== null
            && $line->saidAt()->gt($at) && $line->received_at->gte($heard));
        $again = $newer !== null && ($again === null || $newer->id < $again->id) ? $newer : $again;
        // Written before the next assignment, or after it and said before
        $inTime = fn (DeliveryEvent $line) => $line->courier_id === $courierId && ($again === null || $line->id < $again->id || $line->saidAt()->lt($again->saidAt()));
        $latest = $pickups->last(fn (DeliveryEvent $line) => $line->courier_id === $courierId);
        if ($holder === $courierId && ($again === null || ($latest !== null && $inTime($latest)))) {
            return new FoodWord(self::last($delivery));
        }
        $own = $pickups->last($inTime);
        $inThis = $own !== null && $given !== null && $own->id > $given->id;
        // What was written off as theirs: the food they had then (not where it was taken again before the loss), or, where nobody told of a pickup, the last there was
        $loss = $lost->last(fn (DeliveryEvent $line) => $line->courier_id === $courierId
            && ($inThis ? $line->id > $own->id && $line->foodNo() === $own->foodNo() && !$pickups->contains(fn (DeliveryEvent $one) => $one->id > $own->id && $one->id < $line->id)
                : ($again === null || $line->id < $again->id)));
        if ($loss !== null && ($inThis || (!$took && !$this->tookAnother($delivery, $courierId, $loss, $at)))) {
            return new FoodWord($loss->foodNo(), $holder !== null, true, $loss->occurred_at->lt($at));
        }
        // The staff had that food back before they said it, and they had lost one before it: that one was found. (Or the staff were wrong)
        $before = $inThis && !$took ? $lost->last(fn (DeliveryEvent $line) => $line->courier_id === $courierId && $line->id < $own->id) : null;
        if ($before !== null) {
            $back = $journal->first(fn (DeliveryEvent $line) => $line->type === DeliveryEventType::RETURN_CONFIRMED && $line->courier_id === $courierId && $line->id > $own->id
                && ($again === null || $line->id < $again->id) && $line->occurred_at->lt($at));
            if ($back !== null && !$this->tookAnother($delivery, $courierId, $back, $at)) {
                return new FoodWord($before->foodNo(), $holder !== null, true, true);
            }
        }
        if ($holder !== null) {
            $theirs = $pickups->last(fn (DeliveryEvent $line) => $line->courier_id === $holder);

            // Not the holder's: it takes the number, and theirs is given the next (handedOver())
            return new FoodWord(self::last($delivery), $given === null || $theirs === null || $given->id < $theirs->id);
        }
        // Somebody has taken food since they had theirs, or were given the order (they themselves too, after these words): that was another
        // one, whatever became of it
        $since = $inThis ? $own : $given;
        if ($newer !== null && !$inThis) {
            return new FoodWord(self::last($delivery) + 1);
        }
        if ($since !== null && $pickups->contains(fn (DeliveryEvent $line) => $line->id > $since->id && $line->courier_id !== $courierId)) {
            return new FoodWord(self::last($delivery) + 1);
        }
        $under = $given !== null && !$inThis ? $lost->first(fn (DeliveryEvent $line) => $line->id > $given->id) : null;

        return $under !== null ? new FoodWord($under->foodNo(), false, true, $under->occurred_at->lt($at)) : new FoodWord($inThis ? $own->foodNo() : self::next($delivery));
    }

    /**
     * What the row says of its foods once the customer has the one of $word: nobody holds it. Another courier's other food stays with them on
     * the row, under a number of its own, until the staff say what became of it.
     *
     * @return array<string, mixed>
     */
    public function handedOver(Delivery $delivery, FoodWord $word): array
    {
        $last = self::last($delivery);
        if ($word->othersStays && $delivery->cash_held_by !== null) {
            return $word->food === $last ? ['food_no' => $last + 1] : [];
        }

        return ['cash_held_by' => null, 'cash_held_amount' => null] + ($word->food >= $last ? ['food_no' => $word->food, 'food_gone_at' => null] : []);
    }

    /**
     * Whether food number $food, which a courier says they took at $at, of a cancelled order that nobody holds food of, is off the paper for good:
     * the staff have dealt with it since (whoever they had it from), or it is the one that was lost, the courier not having been sent for another.
     */
    public function isBackSince(Delivery $delivery, int $courierId, int $food, Carbon $at): bool
    {
        $journal = fn () => DeliveryEvent::query()->where('delivery_id', $delivery->id);
        $back = $journal()->where('type', DeliveryEventType::RETURN_CONFIRMED->value)->orderByDesc('id')->first();

        return $back !== null && (($back->occurred_at->gte($at) && $back->foodNo() >= $food) || ($delivery->food_gone_at !== null
            && !$journal()->where('courier_id', $courierId)->whereIn('type', [DeliveryEventType::ASSIGNED->value, DeliveryEventType::OFFERED->value])->where('id', '>', $back->id)->exists()));
    }

    /** Whether they said that they took food of the order, on the paper or too late for it, since they were given it (as it was at $at). */
    public function saidTheyTook(Delivery $delivery, int $courierId, Carbon $at): bool
    {
        $given = DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('courier_id', $courierId)
            ->whereIn('type', [DeliveryEventType::ASSIGNED->value, DeliveryEventType::OFFERED->value])->where('occurred_at', '<=', $at)->orderByDesc('id')->first();

        return DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', DeliveryEventType::PICKED_UP->value)->where('courier_id', $courierId)
            ->where('id', '>', $given->id ?? 0)->exists()
            || CourierOp::query()->where('delivery_id', $delivery->id)->where('courier_id', $courierId)->where('type', CourierOpType::PICKED_UP->value)
                ->where('reason', '!=', CourierSyncRejectReason::CASH_LIMIT->value)->where('occurred_at', '>=', $given->occurred_at ?? $delivery->created_at)->exists();
    }

    /**
     * Whether they said that they took food after that loss (or return), in an op that came too late to be on the paper. (One that is on the paper says
     * nothing here: they hold it no more, so it went to somebody else or was written off too. And one the limit refused took nothing.)
     */
    private function tookAnother(Delivery $delivery, int $courierId, DeliveryEvent $since, Carbon $at): bool
    {
        return CourierOp::query()->where('delivery_id', $delivery->id)->where('courier_id', $courierId)->where('type', CourierOpType::PICKED_UP->value)
            ->where('status', CourierSyncStatus::REJECTED->value)->where('reason', '!=', CourierSyncRejectReason::CASH_LIMIT->value)
            ->where('occurred_at', '>', $since->occurred_at)->where('occurred_at', '<=', $at)->exists();
    }
}
