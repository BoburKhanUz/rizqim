<?php

namespace Tests\Support;

use App\Domain\Courier\Tracking\GeoClaim;
use App\Domain\Courier\Tracking\GeoPoint;
use App\Domain\Courier\Tracking\GeoStore;
use App\Domain\Courier\Tracking\IngestClaims;

/** Phase 7, K3-S5: what every GeoStore does: run on the real Redis and on the default suite's array (so the double cannot drift). */
trait GeoStoreRules
{
    abstract protected function geo(): GeoStore;

    private function claims(int $shift = 10, int $courier = 5, int $device = 70): IngestClaims
    {
        return new IngestClaims($shift, $courier, 1, $device, time() + 3600);
    }

    private function point(int $at, float $lat = 41.28433, float $lng = 69.20518): GeoPoint
    {
        return new GeoPoint($lat, $lng, 10.4, $at * 1000);
    }

    public function test_a_shift_that_never_sent_anything_is_silent_since_its_start(): void
    {
        $now = time();
        $this->assertNull($this->geo()->read([5])->of(5, 10), 'nothing is known');
        // A request alone says nothing: a phone that never tracked is not "silent"
        $this->geo()->seen(5, 70, $now);
        $this->assertNull($this->geo()->read([5])->of(5, 10));

        $this->geo()->begin(5, 10, 70, $now - 400);
        $this->assertSame($now - 400, $this->geo()->read([5])->of(5, 10)?->lastHeard());
        $this->assertNull($this->geo()->read([5])->of(5, 11), 'of another shift');
        // The shift's own phone, not another one of the courier
        $this->geo()->seen(5, 71, $now - 10);
        $this->assertSame($now - 400, $this->geo()->read([5])->of(5, 10)?->lastHeard());
        $this->geo()->seen(5, 70, $now - 20);
        $this->assertSame($now - 20, $this->geo()->read([5])->of(5, 10)?->lastHeard());
    }

    public function test_only_the_newest_point_is_kept(): void
    {
        $now = time();
        $this->assertTrue($this->geo()->batch($this->claims(), $now, false, $this->point($now - 20, 41.1), false));
        $record = $this->geo()->read([5, 6])->of(5, 10);
        $this->assertSame([41.1, 69.20518, 10.4, ($now - 20) * 1000], [$record->point->lat, $record->point->lng, $record->point->accuracy, $record->point->at]);
        // A batch that was overtaken
        $this->geo()->batch($this->claims(), $now, false, $this->point($now - 30, 41.2), false);
        $this->assertSame(41.1, $this->geo()->read([5])->of(5, 10)->point->lat);
        $this->geo()->batch($this->claims(), $now, false, $this->point($now - 10, 41.3), false);
        $this->assertSame(41.3, $this->geo()->read([5])->of(5, 10)->point->lat);
        // Too old to be shown to anybody: not stored
        $this->geo()->batch($this->claims(11, 6), $now, false, $this->point($now - 200), false);
        $this->assertNull($this->geo()->read([6])->of(6, 11)->point);
        $this->assertSame($now, $this->geo()->read([6])->of(6, 11)->lastHeard());
    }

    public function test_standing_still_renews_the_time_and_creates_nothing(): void
    {
        $now = time();
        $this->geo()->batch($this->claims(), $now, null, null, true);
        $this->assertNull($this->geo()->read([5])->of(5, 10)->point);
        $this->geo()->batch($this->claims(), $now, false, $this->point($now - 100), false);
        $this->geo()->batch($this->claims(), $now, null, null, true);
        $this->assertSame([41.28433, $now * 1000], [$this->geo()->read([5])->of(5, 10)->point->lat, $this->geo()->read([5])->of(5, 10)->point->at]);
    }

    public function test_a_mock_place_is_remembered_until_a_real_one(): void
    {
        $now = time();
        $mock = fn () => $this->geo()->read([5])->of(5, 10)->mock;
        $this->geo()->batch($this->claims(), $now, true, null, false);
        $this->assertTrue($mock());
        $this->geo()->batch($this->claims(), $now, null, null, false);
        $this->assertTrue($mock(), 'an empty batch says nothing about it');
        $this->geo()->batch($this->claims(), $now, false, $this->point($now), false);
        $this->assertFalse($mock());
    }

    public function test_the_end_of_a_shift_leaves_nothing_and_a_batch_on_its_way_writes_nothing(): void
    {
        $now = time();
        $this->geo()->batch($this->claims(), $now, false, $this->point($now), false);
        // A newer shift's record is not the old one's to wipe
        $this->geo()->wipe(5, 9);
        $this->assertNotNull($this->geo()->read([5])->of(5, 10)?->point);
        $this->geo()->wipe(5, 10);
        $this->assertSame([], $this->geo()->read([5])->records);
        $this->assertFalse($this->geo()->batch($this->claims(), $now, false, $this->point($now), false));
        $this->assertSame([], $this->geo()->read([5])->records);

        // The same shift goes on (the courier signed in again), on another phone: a clean record
        $this->geo()->begin(5, 10, 71, $now);
        $this->assertTrue($this->geo()->batch($this->claims(device: 71), $now, false, $this->point($now), false));
        // A late batch of an older shift changes nothing of a newer one's
        $this->assertFalse($this->geo()->batch($this->claims(8), $now, false, $this->point($now + 1, 1.0), false));
        $this->assertSame(41.28433, $this->geo()->read([5])->of(5, 10)->point->lat);
        // Whatever shift it is
        $this->geo()->wipe(5, null);
        $this->assertSame([], $this->geo()->read([5])->records);
    }

    public function test_a_shift_on_another_phone_starts_a_clean_record_and_on_the_same_one_goes_on(): void
    {
        $now = time();
        $this->geo()->batch($this->claims(), $now - 5, true, $this->point($now - 5), false);
        $this->geo()->begin(5, 10, 70, $now);
        $this->assertNotNull($this->geo()->read([5])->of(5, 10)->point);
        $this->geo()->begin(5, 10, 71, $now);
        $record = $this->geo()->read([5])->of(5, 10);
        $this->assertSame([null, false, $now], [$record->point, $record->mock, $record->lastHeard()]);
    }

    public function test_a_silence_is_claimed_once(): void
    {
        $now = time();
        $claim = fn (int $at, int $before, int $shift = 10) => $this->geo()->claim(5, $shift, GeoClaim::COURIER, $at, $before);
        $this->assertFalse($claim($now, $now), 'nothing is known of this courier');
        $this->geo()->begin(5, 10, 70, $now - 5000);
        $this->assertFalse($claim($now - 4000, $now - 4000, 9), 'another shift');
        $this->assertTrue($claim($now - 4000, $now - 4000 - 1800));
        $this->assertFalse($claim($now - 3000, $now - 3000 - 1800));
        $this->assertTrue($claim($now - 2100, $now - 2100 - 1800));
        $this->assertTrue($this->geo()->claim(5, 10, GeoClaim::STAFF, $now, $now - 5000), 'the staff are told apart');
        $this->assertFalse($this->geo()->claim(5, 10, GeoClaim::STAFF, $now, $now - 5000));
    }

    public function test_a_gap_between_the_sweeps_starts_the_silence_anew(): void
    {
        $now = time();
        $this->assertSame($now - 1000, $this->geo()->listeningSince($now - 1000, 180), 'the first run');
        $this->assertSame($now - 1000, $this->geo()->listeningSince($now - 940, 180));
        $this->assertSame($now - 1000, $this->geo()->listeningSince($now - 760, 180));
        $this->assertSame($now - 500, $this->geo()->listeningSince($now - 500, 180));
        $this->assertSame($now - 500, $this->geo()->listeningSince($now - 440, 180));
    }

    public function test_the_pressure_and_what_monitoring_reads(): void
    {
        $this->assertSame([null, 30], [$this->geo()->read([])->pressure, $this->geo()->read([])->uploadSeconds()]);
        $this->geo()->press(120, 600);
        $this->assertSame([120, 120], [$this->geo()->read([5])->pressure, $this->geo()->read([])->uploadSeconds()]);
        $this->geo()->press(null, 0);
        $this->assertNull($this->geo()->read([])->pressure);

        $now = time();
        foreach (range(1, 10) as $_) {
            $this->geo()->batch($this->claims(), $now, null, null, false);
        }
        $this->assertSame(0.0, $this->geo()->vitals($now)['batches_per_minute'], 'full minutes only');
        $this->assertSame(2.0, $this->geo()->vitals($now + 60)['batches_per_minute']);
    }
}
