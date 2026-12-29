<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 7, K3 (docs/PHASE7_PLAN.md "Bizning uzilish"): an outage of ours of any length is nobody's silence, while it lasts and in the
 * minutes in which the phones come back one after the other; and it hides no phone that is really silent.
 *
 * Every length with every set of couriers by hand: OUTAGE_SETS=0, 1 … 6 one after the other.
 */
class OutageLengthsTest extends TestCase
{
    use RefreshDatabase;
    use TrackingFixtures;

    /** Couriers on the road, couriers who wait, and whether a till gets through all the same (the way of the positions alone is shut) */
    private const SETS = [[3, 1, false], [1, 1, false], [3, 1, true], [2, 0, false], [1, 0, false], [0, 3, false], [1, 4, true]];

    /** @var \ArrayObject<int, string> */
    private \ArrayObject $told;

    /** @var list<array{user: User, pace: int, token: string}> */
    private array $phones = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp(['offer_mode' => 'assign']);
        $this->gps();
        config(['courier.gps.tracking.rate_per_minute' => 100000]);
        $this->told = $this->notifier();
    }

    public function test_an_outage_of_any_length_is_nobodys_silence(): void
    {
        $wrong = [];
        for ($minutes = 3; $minutes <= 45; $minutes++) {
            $number = ($minutes + (int) getenv('OUTAGE_SETS')) % count(self::SETS);
            // The sweep runs at another second of the outage every time
            $phase = ($minutes * 7 + $number * 13) % 60;
            if (($said = $this->outage($minutes * 60, self::SETS[$number], $phase)) !== []) {
                $wrong[] = "{$minutes} minutes, " . json_encode(self::SETS[$number]) . ", second {$phase}: " . implode(' ', $said);
            }
        }
        $this->assertSame([], $wrong);
    }

    /** Whoever does not come back after it, or was silent before it began, is told of as ever. */
    public function test_a_courier_who_is_really_silent_is_told_all_the_same(): void
    {
        foreach ([3, 5, 8, 20, 45] as $minutes) {
            $this->dayBegins([3, 1, false]);
            $lost = array_shift($this->phones);
            $this->minutes(2, true);
            $before = count($this->told);
            $this->minutes($minutes, false);
            $this->minutes(8, true);
            $this->assertSame(["locationLost:{$lost['user']->id}"], $this->said($before), "an outage of {$minutes} minutes");
        }
    }

    /** One on the road is silent, the only other one waits and gives a sign every five minutes, and nobody else is there to be asked. */
    public function test_a_silent_courier_beside_one_that_seldom_speaks(): void
    {
        $this->dayBegins([1, 1, false]);
        $lost = array_shift($this->phones);
        $before = count($this->told);
        $this->minutes(16, true, till: false);
        $this->assertSame(["locationLost:{$lost['user']->id}", "courierSilent:{$lost['user']->id}"], $this->said($before));
    }

    /** @param array{int, int, bool} $set @return list<string> what was said of a silence */
    private function outage(int $seconds, array $set, int $phase): array
    {
        $this->dayBegins($set);
        $before = count($this->told);
        $end = now()->addSeconds($seconds);
        $this->travel($phase)->seconds();
        while (now()->lt($end)) {
            if ($set[2]) {
                $this->till();
            }
            $this->sweep();
            $this->travel(60)->seconds();
        }
        $sweep = now();
        // It is over: the phones come back when their next batch is due, the first one at once
        $back = [];
        foreach ($this->phones as $n => $phone) {
            $back[$n] = $end->copy()->addSeconds($n === count($this->phones) - 1 ? 0 : min($phone['pace'], 17 + 41 * $n));
        }
        $this->travelTo($end);
        for ($second = 0; $second <= 360; $second++) {
            foreach ($back as $n => $at) {
                if (now()->gte($at)) {
                    $this->speaks($this->phones[$n]);
                    $back[$n] = $at->copy()->addSeconds($this->phones[$n]['pace']);
                }
            }
            if (now()->gte($sweep)) {
                $this->sweep();
                $sweep = $sweep->copy()->addSeconds(60);
            }
            $this->travel(1)->seconds();
        }

        return $this->said($before);
    }

    /** New couriers, all heard of a moment ago. @param array{int, int, bool} $set */
    private function dayBegins(array $set): void
    {
        CourierShift::query()->open()->update(['ended_at' => now(), 'end_reason' => 'forced']);
        $this->phones = [];
        foreach (range(1, $set[0] + $set[1]) as $n) {
            $courier = User::factory()->create(['role' => UserRole::COURIER, 'store_id' => $this->store->id, 'branch_id' => $this->branch->id]);
            $phone = $this->onShift($courier);
            if ($n <= $set[0]) {
                Delivery::query()->whereKey($this->assigned($courier)->id)->update(['state' => 'picked_up', 'accepted_at' => now(), 'picked_up_at' => now()]);
            }
            $this->phones[] = ['user' => $phone['user'], 'pace' => $n <= $set[0] ? 60 : 300, 'token' => $this->ingest($courier)];
        }
        array_map($this->speaks(...), $this->phones);
        $this->minutes(6, true);
    }

    /** The minutes pass; with $open whoever has to speak does, and a till of the store is on. */
    private function minutes(int $minutes, bool $open, bool $till = true): void
    {
        for ($i = 1; $i <= $minutes; $i++) {
            $this->travel(60)->seconds();
            foreach ($open ? $this->phones : [] as $n => $phone) {
                if ($phone['pace'] === 60 || $i % 5 === $n % 5) {
                    $this->speaks($phone);
                }
            }
            if ($open && $till) {
                $this->till();
            }
            $this->sweep();
        }
    }

    /** @param array{user: User, pace: int, token: string} $phone */
    private function speaks(array $phone): void
    {
        $this->locate($phone['token'], [], ['still' => false])->assertOk();
    }

    private function till(): void
    {
        Device::query()->updateOrCreate(['uuid' => '0b7f2c1e-55b1-4b0e-9d6c-3a1f6f0d7a11'], ['store_id' => $this->store->id, 'type' => 'pos', 'name' => 'Kassa', 'last_seen_at' => now()]);
    }

    private function sweep(): void
    {
        $this->artisan('courier:signals-sweep')->assertSuccessful();
    }

    /** @return list<string> */
    private function said(int $before): array
    {
        return array_values(array_filter(array_slice($this->told->getArrayCopy(), $before), fn (string $line) => preg_match('/^(locationLost|courierSilent|shiftEnded)/', $line) === 1));
    }
}
