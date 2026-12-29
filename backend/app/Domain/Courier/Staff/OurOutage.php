<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Tracking\CourierSignals;
use App\Domain\Courier\Tracking\GeoState;
use App\Models\Device;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Phase 7, K3 (docs/PHASE7_PLAN.md "Bizning uzilish"): when the way from the phones to the server is shut (the edge, the
 * network, a deploy) while the scheduler and `redis-geo` work, every courier is silent, and none of them is at fault.
 *
 * Only a time in which no courier of any store was heard is looked at. Several phones that fell silent together do not die in
 * the same few minutes: ours. One or two may well, and in a small network they may be all there is: then the other clients
 * are asked (a till, a panel, a customer's page). If somebody got through lately the phone is silent by itself; if nobody did
 * either, nobody can tell, and it is held against us, though not for ever.
 *
 * An outage of a few minutes is over before that can be said: a phone that waits is asked for a sign every five minutes only, so
 * nobody is overdue yet. unheardSince() names such a time from its second minute on, and SilentCouriers counts it against nobody.
 */
class OurOutage
{
    /** A till that is on writes that it was seen once a minute */
    private const THIS_MINUTE = 90;

    /**
     * @param  list<array{int, Collection<int, CourierShift>, GeoState}>  $stores  store id, its open shifts, what is known of their couriers
     */
    public function listening(array $stores, int $now): Listening
    {
        $heard = $this->heard($stores);
        $config = config('courier.gps.outage');
        $latest = $heard === [] ? $now : max($heard);
        $gone = $now - $latest;
        if ($gone <= (int) $config['after_s'] || $gone > (int) $config['max_s']) {
            return Listening::OPEN;
        }
        // Somebody may only be between two signs of life
        if ($this->anyWithinPace($stores, $now)) {
            return Listening::UNSURE;
        }
        if ($this->together($heard)) {
            return Listening::SHUT;
        }

        return $gone > (int) $config['alone_max_s'] ? Listening::OPEN : $this->others($now, (int) $config['after_s']);
    }

    /**
     * The last time any courier was heard, when nobody has been for two minutes and that may be our outage; else null. When many fell
     * silent together, or no other client gets through this very minute. Asked at every run, before anybody can say more: what
     * one run saw is still known when the outage is over.
     *
     * @param  list<array{int, Collection<int, CourierShift>, GeoState}>  $stores
     */
    public function unheardSince(array $stores, int $now): ?int
    {
        $heard = $this->heard($stores);
        $config = config('courier.gps.outage');
        $gone = $heard === [] ? 0 : $now - max($heard);
        if ($gone < (int) $config['after_s'] - 60 || $gone > (int) $config['max_s']) {
            return null;
        }
        $ours = $this->together($heard) || ($gone <= (int) $config['alone_max_s'] && $this->lastOfOthers($now - self::THIS_MINUTE) < $now - self::THIS_MINUTE);

        return $ours ? max($heard) : null;
    }

    /**
     * The last time any courier was heard, however long ago.
     *
     * @param  list<array{int, Collection<int, CourierShift>, GeoState}>  $stores
     */
    public function lastHeard(array $stores, int $now): int
    {
        $heard = $this->heard($stores);

        return $heard === [] ? $now : max($heard);
    }

    /**
     * @param  list<array{int, Collection<int, CourierShift>, GeoState}>  $stores
     * @return list<int> when each phone that is known was last heard
     */
    private function heard(array $stores): array
    {
        $heard = [];
        foreach ($stores as [, $shifts, $state]) {
            foreach ($shifts as $shift) {
                $last = $state->of((int) $shift->courier_id, (int) $shift->id)?->lastHeard();
                if ($last !== null) {
                    $heard[] = $last;
                }
            }
        }

        return $heard;
    }

    /**
     * Whether so many fell silent together that it was not their phones. Those who were silent long before the last one was heard say
     * nothing of an outage.
     *
     * @param  list<int>  $heard
     */
    private function together(array $heard): bool
    {
        return $heard !== [] && count(array_filter($heard, fn (int $last) => $last >= max($heard) - $this->waitingPace())) >= (int) config('courier.gps.outage.couriers');
    }

    /**
     * Whether a phone of any store is not overdue yet, by what it was asked for.
     *
     * @param  list<array{int, Collection<int, CourierShift>, GeoState}>  $stores
     */
    private function anyWithinPace(array $stores, int $now): bool
    {
        foreach ($stores as [$storeId, $shifts, $state]) {
            $withOrder = CourierSignals::withOrder($storeId, array_values($shifts->map(fn (CourierShift $shift) => (int) $shift->courier_id)->all()));
            foreach ($shifts as $shift) {
                $id = (int) $shift->courier_id;
                $record = $state->of($id, (int) $shift->id);
                $last = $record?->lastHeard();
                $pace = isset($withOrder[$id]) && $last !== null ? CourierSignals::limit('online', $withOrder[$id], $last, $state, $record->pace) : $this->waitingPace();
                if ($last !== null && $now - $last < $pace) {
                    return true;
                }
            }
        }

        return false;
    }

    /** A phone without an order gives a sign every `paused.heartbeat_s`. */
    private function waitingPace(): int
    {
        return (int) config('courier.gps.paused.heartbeat_s') + 60;
    }

    /** Whether any other client got through. A session's last use is written once in some minutes: until then nobody can say. */
    private function others(int $now, int $lately): Listening
    {
        $last = $this->lastOfOthers($now - $lately);

        return match (true) {
            $last >= $now - $lately => Listening::OPEN,
            $last >= $now - max($lately, 60 * (int) config('sanctum.last_used_at_throttle_minutes', 5) + 60) => Listening::UNSURE,
            default => Listening::SHUT,
        };
    }

    /** When another client got through last. Not looked for any further once one did after $enough. */
    private function lastOfOthers(int $enough): int
    {
        // The tills first: an index answers that
        $last = $this->time(Device::query()->whereNull('revoked_at')->whereNotNull('store_id')->max('last_seen_at'));

        return $last >= $enough ? $last : max($last, $this->time(PersonalAccessToken::query()->max('last_used_at')));
    }

    private function time(mixed $stamp): int
    {
        return is_string($stamp) ? Carbon::parse($stamp)->getTimestamp() : 0;
    }
}
