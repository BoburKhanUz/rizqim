<?php

namespace Tests\Support;

use App\Domain\Courier\Tracking\GeoClaim;
use App\Domain\Courier\Tracking\GeoDown;
use App\Domain\Courier\Tracking\GeoPoint;
use App\Domain\Courier\Tracking\GeoRecord;
use App\Domain\Courier\Tracking\GeoState;
use App\Domain\Courier\Tracking\GeoStore;
use App\Domain\Courier\Tracking\Gps;
use App\Domain\Courier\Tracking\IngestClaims;

/**
 * The GeoStore of the default test suite, which has no Redis: the rules of RedisGeo's scripts over arrays, by the test's own
 * clock. Tests\Redis\CourierGeoRedisTest runs the same assertions (GeoStoreRules) on this one and on the real one.
 */
final class ArrayGeo implements GeoStore
{
    /** The store does not answer */
    public bool $down = false;

    /** How often anything was asked of it */
    public int $asked = 0;

    /** @var array<int, array{until: int, s: int, d: int, loc: int|null, seen: int|null, mock: bool, pace: int|null, pushed: int|null, told: int|null}> */
    private array $signals = [];

    /** @var array<int, array{until: int, s: int, point: GeoPoint}> */
    private array $positions = [];

    /** @var array<int, array{until: int, device: int}> the one phone of the shift that is heard; 0: none */
    private array $over = [];

    /** @var array<int, int> */
    private array $batches = [];

    /** @var array{int, int}|null */
    private ?array $pressure = null;

    private ?int $swept = null;

    private int $since = 0;

    /** @var array{int, int}|null */
    private ?array $missed = null;

    public function read(array $courierIds): GeoState
    {
        $now = $this->now();
        $records = [];
        foreach ($courierIds as $id) {
            if (($hb = $this->signals[$id] ?? null) === null) {
                continue;
            }
            $pos = $this->positions[$id] ?? null;
            $records[$id] = new GeoRecord($hb['s'], $hb['loc'], $hb['seen'], $hb['mock'], $pos !== null && $pos['s'] === $hb['s'] ? $pos['point'] : null, $hb['pace']);
        }

        return new GeoState($records, $this->pressure !== null && $this->pressure[1] > $now ? $this->pressure[0] : null);
    }

    public function begin(int $courierId, int $shiftId, int $deviceId, int $now): void
    {
        $this->admit($shiftId, $deviceId);
        $hb = $this->signals[$courierId] ?? null;
        if ($hb === null || $hb['s'] !== $shiftId || $hb['d'] !== $deviceId) {
            unset($this->positions[$courierId]);
            $hb = $this->blank($shiftId, $deviceId);
        }
        $this->signals[$courierId] = ['loc' => $now, 'until' => $this->now() + 86400] + $hb;
    }

    public function admit(int $shiftId, int $deviceId): void
    {
        $this->over[$shiftId] = ['until' => $this->now() + 60, 'device' => $deviceId];
    }

    public function batch(IngestClaims $claims, int $now, ?bool $mock, ?GeoPoint $point, bool $still, ?int $pace = null): bool
    {
        $clock = $this->now();
        $this->batches[intdiv($now, 60)] = ($this->batches[intdiv($now, 60)] ?? 0) + 1;
        $id = $claims->courierId;
        if (($this->over[$claims->shiftId]['device'] ?? $claims->deviceId) !== $claims->deviceId) {
            return false;
        }
        $hb = $this->signals[$id] ?? null;
        if ($hb !== null && $hb['s'] !== $claims->shiftId) {
            if ($hb['s'] > $claims->shiftId) {
                return false;
            }
            unset($this->positions[$id]);
            $hb = null;
        }
        $hb ??= $this->blank($claims->shiftId, $claims->deviceId);
        $this->signals[$id] = ['d' => $claims->deviceId, 'loc' => $now, 'mock' => $mock ?? $hb['mock'], 'pace' => $pace ??= (int) config('courier.gps.active.upload_s'), 'until' => $clock + 86400] + $hb;
        $keep = Gps::keepSeconds($pace);
        if ($point !== null && $keep - $point->ageSeconds($now) > 0 && ($this->positions[$id]['point']->measuredAt ?? 0) < $point->at) {
            $this->positions[$id] = ['until' => $clock + $keep - $point->ageSeconds($now), 's' => $claims->shiftId, 'point' => $point];
        }
        if ($still && isset($this->positions[$id])) {
            $at = $this->positions[$id]['point'];
            $this->positions[$id] = ['until' => $clock + $keep, 's' => $claims->shiftId, 'point' => new GeoPoint($at->lat, $at->lng, $at->accuracy, $now * 1000, $at->measuredAt)];
        }

        return true;
    }

    public function seen(int $courierId, int $deviceId, int $now): void
    {
        $this->now();
        if (($this->signals[$courierId]['d'] ?? null) === $deviceId) {
            $this->signals[$courierId]['seen'] = $now;
        }
    }

    public function wipe(int $courierId, ?int $shiftId): void
    {
        $clock = $this->now();
        if ($shiftId !== null) {
            $this->over[$shiftId] = ['until' => $clock + 60, 'device' => 0];
        }
        if ($shiftId === null || ($this->signals[$courierId]['s'] ?? null) === $shiftId) {
            unset($this->signals[$courierId]);
        }
        if ($shiftId === null || ($this->positions[$courierId]['s'] ?? null) === $shiftId) {
            unset($this->positions[$courierId]);
        }
    }

    public function claim(int $courierId, int $shiftId, GeoClaim $field, int $now, int $before): bool
    {
        $this->now();
        $hb = $this->signals[$courierId] ?? null;
        if ($hb === null || $hb['s'] !== $shiftId || ($hb[$field->value] !== null && $hb[$field->value] > $before)) {
            return false;
        }
        $this->signals[$courierId][$field->value] = $now;

        return true;
    }

    public function listeningSince(int $now, int $gap): int
    {
        $this->now();
        if ($this->swept === null || $now - $this->swept > $gap) {
            $this->since = $now;
        }
        $this->swept = $now;

        return $this->since;
    }

    public function listenAnew(int $now): void
    {
        $this->now();
        $this->since = $now;
    }

    public function miss(int $from, int $until): void
    {
        $this->now();
        $this->missed = [$from, $until];
    }

    public function missed(): ?array
    {
        $this->now();

        return $this->missed;
    }

    public function press(?int $uploadSeconds, int $seconds): void
    {
        $now = $this->now();
        $this->pressure = $uploadSeconds === null ? null : [$uploadSeconds, $now + $seconds];
    }

    public function vitals(int $now): array
    {
        $this->now();
        $minute = intdiv($now, 60);

        return [
            'batches_per_minute' => round(array_sum(array_map(fn (int $ago) => $this->batches[$minute - $ago] ?? 0, range(1, 5))) / 5, 1),
            'memory_used_bytes' => null,
            'memory_max_bytes' => null,
            'evicted_keys' => null,
        ];
    }

    /** @return array{until: int, s: int, d: int, loc: int|null, seen: int|null, mock: bool, pace: int|null, pushed: int|null, told: int|null} */
    private function blank(int $shiftId, int $deviceId): array
    {
        return ['until' => 0, 's' => $shiftId, 'd' => $deviceId, 'loc' => null, 'seen' => null, 'mock' => false, 'pace' => null, 'pushed' => null, 'told' => null];
    }

    /** Every question starts here: down, or what ran out goes. */
    private function now(): int
    {
        $this->asked++;
        if ($this->down) {
            throw new GeoDown();
        }
        $now = now()->getTimestamp();
        $this->signals = array_filter($this->signals, fn (array $row) => $row['until'] > $now);
        $this->positions = array_filter($this->positions, fn (array $row) => $row['until'] > $now);
        $this->over = array_filter($this->over, fn (array $row) => $row['until'] > $now);

        return $now;
    }
}
