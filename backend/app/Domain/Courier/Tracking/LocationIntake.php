<?php

namespace App\Domain\Courier\Tracking;

use App\Domain\Courier\Enums\IngestShift;
use App\Domain\Realtime\ChangeRevision;
use DateTimeImmutable;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md 7.5 and "Eski nuqtalar va bufer"): a batch of POST /courier/locations, whose body the
 * request has checked. Only the newest good point is kept; what is of no use is left out without a word and not counted in
 * `accepted`. PostgreSQL is not opened, and the shared Redis is only read (the courier's revision).
 *
 * The phone's clock may be wrong by any amount: every `t` is moved by (now - `sent_at`), both being of the same clock.
 */
class LocationIntake
{
    public function __construct(
        private readonly GeoStore $geo,
        private readonly ChangeRevision $revisions,
    ) {}

    /**
     * @param  array{points?: array<int, array<string, mixed>>, still?: mixed, sent_at: string}  $batch
     * @return array{accepted: int, upload_s: int, sample_s: int, rev: string|null, shift: string}
     *
     * @throws GeoDown
     */
    public function take(IngestClaims $claims, array $batch): array
    {
        $now = (int) now()->getTimestampMs();
        $state = $this->geo->read([$claims->courierId]);
        $points = $this->onOurClock($batch['points'] ?? [], $now - self::milliseconds($batch['sent_at']));

        $last = $state->of($claims->courierId, $claims->shiftId)?->point;
        $newest = null;
        $accepted = 0;
        foreach ($points as [$at, $mock, $point]) {
            if ($mock || !$this->fits($at, $point, $last, $now)) {
                continue;
            }
            $newest = $last = new GeoPoint((float) $point['lat'], (float) $point['lng'], (float) $point['acc'], min($at, $now));
            $accepted++;
        }
        // What the newest one says: a phone that mocks its place now, or does no more
        $mock = $points !== [] ? $points[count($points) - 1][1] : null;
        $still = filter_var($batch['still'] ?? false, FILTER_VALIDATE_BOOLEAN) && $mock !== true;

        $pace = $state->uploadSeconds();
        $open = $this->geo->batch($claims, intdiv($now, 1000), $mock, $newest, $still, $pace);

        return [
            'accepted' => $open ? $accepted : 0,
            'upload_s' => $pace,
            'sample_s' => (int) config('courier.gps.active.sample_s'),
            'rev' => $this->revisions->peekUser($claims->courierId),
            'shift' => ($open ? IngestShift::OPEN : IngestShift::ENDED)->value,
        ];
    }

    /**
     * The points with their times on the server's clock, the oldest first.
     *
     * @param  array<int, array<string, mixed>>  $points
     * @return list<array{0: int, 1: bool, 2: array<string, mixed>}> time in milliseconds, mock, the point
     */
    private function onOurClock(array $points, int $shift): array
    {
        $ours = array_map(fn (array $point) => [
            self::milliseconds((string) $point['t']) + $shift,
            filter_var($point['mock'] ?? false, FILTER_VALIDATE_BOOLEAN),
            $point,
        ], array_values($points));
        usort($ours, fn (array $a, array $b) => $a[0] <=> $b[0]);

        return $ours;
    }

    /**
     * @param  array<string, mixed>  $point
     */
    private function fits(int $at, array $point, ?GeoPoint $last, int $now): bool
    {
        $gps = config('courier.gps');
        if ($at < $now - 1000 * $gps['max_age_s'] || $at > $now + 1000 * $gps['future_tolerance_s'] || (float) $point['acc'] > $gps['max_accuracy_m']) {
            return false;
        }
        if ($last === null) {
            return true;
        }
        // Not since the time of a `still`: the way began before it, and its first points would wait until the speed fits
        $seconds = (min($at, $now) - $last->mayHaveLeftAt()) / 1000;
        if ($seconds <= 0) {
            return false;
        }
        // The least they can have moved: both places are circles, and two rough ones a second apart are no flight
        $metres = $last->metresTo((float) $point['lat'], (float) $point['lng']) - $last->accuracy - (float) $point['acc'];

        return $metres / $seconds * 3.6 <= $gps['max_speed_kmh'];
    }

    private static function milliseconds(string $time): int
    {
        return (int) (new DateTimeImmutable($time))->format('Uv');
    }
}
