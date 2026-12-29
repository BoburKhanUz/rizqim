<?php

namespace App\Domain\Courier\Tracking;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md 5.1 and "Nima qayerda va qancha turadi"): where the couriers are now and when they
 * were last heard of. The one door to `redis-geo` (RedisGeo). Everything here may be gone at any moment: no answer and no
 * record both mean "not known", and nothing else is ever concluded from them.
 *
 * Every method throws GeoDown when the store does not answer, and nothing but that. Who can do without asks
 * CourierSignals, which never throws; only the location route answers 503. Times are the server's: unix seconds, and
 * milliseconds for a point.
 */
interface GeoStore
{
    /**
     * What is known of these couriers, and the pace the server asks for.
     *
     * @param  list<int>  $courierIds
     *
     * @throws GeoDown
     */
    public function read(array $courierIds): GeoState;

    /**
     * A shift starts on a phone that can track: the silence of this courier is counted from now, also if no batch ever
     * comes. The same shift on the same phone again (a repeated start) keeps its point.
     *
     * @throws GeoDown
     */
    public function begin(int $courierId, int $shiftId, int $deviceId, int $now): void;

    /**
     * The shift is open on this phone: a mark of wipe() that is left from before (the store was not tracked for a moment) goes,
     * and a batch of another phone that is on its way right now writes nothing any more. Creates no record.
     *
     * @throws GeoDown
     */
    public function admit(int $shiftId, int $deviceId): void;

    /**
     * A batch of the phone came. $mock: the newest point was a mock one or not (null: no point said). $still: the stored
     * point is true now. The point is stored only if it was measured after the stored one. $pace: the upload_s the phone is
     * told in the answer (null: the usual one); its point is kept for as long as that takes. False: this shift is over, or
     * another phone's (wipe(), begin() or admit() was here a moment ago), nothing was written.
     *
     * @throws GeoDown
     */
    public function batch(IngestClaims $claims, int $now, ?bool $mock, ?GeoPoint $point, bool $still, ?int $pace = null): bool;

    /**
     * Another request of the courier came from the phone of their shift. Creates no record.
     *
     * @throws GeoDown
     */
    public function seen(int $courierId, int $deviceId, int $now): void;

    /**
     * Nothing of the courier is left: of this shift alone (a newer one's record stays), or of any ($shiftId null). A batch
     * of the shift that is on its way right now writes nothing any more.
     *
     * @throws GeoDown
     */
    public function wipe(int $courierId, ?int $shiftId): void;

    /**
     * "Told about this silence": true for one caller; false when it was claimed after $before already.
     *
     * @throws GeoDown
     */
    public function claim(int $courierId, int $shiftId, GeoClaim $field, int $now, int $before): bool;

    /**
     * The clock of SilentCouriers, called at each run: since when silence may be counted at all (0: always). A gap of more
     * than $gap seconds between two runs was an outage of ours (the scheduler, this store): the phones could not be heard,
     * and their silence starts again from now.
     *
     * @throws GeoDown
     */
    public function listeningSince(int $now, int $gap): int;

    /**
     * Nobody could be heard until now, by another sign than a gap between the runs: listeningSince() counts from $now.
     *
     * @throws GeoDown
     */
    public function listenAnew(int $now): void;

    /**
     * From $from to $until nobody was heard, and nobody can say whether that was our outage: it is held against no courier
     * (missed()). The last such time alone is kept.
     *
     * @throws GeoDown
     */
    public function miss(int $from, int $until): void;

    /**
     * @return array{int, int}|null what miss() was told last
     *
     * @throws GeoDown
     */
    public function missed(): ?array;

    /**
     * `geo:pressure`: the pace the phones are asked for (upload_s) for $seconds; null takes it off.
     *
     * @throws GeoDown
     */
    public function press(?int $uploadSeconds, int $seconds): void;

    /**
     * For monitoring: the batches of the last five full minutes, and the store's memory (null: not told).
     *
     * @return array{batches_per_minute: float, memory_used_bytes: int|null, memory_max_bytes: int|null, evicted_keys: int|null}
     *
     * @throws GeoDown
     */
    public function vitals(int $now): array;
}
