<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Delivery\Geometry;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Courier\Cash\FoodFixtures;
use Tests\TestCase;

/**
 * Phase 7, K3 (docs/PHASE7_PLAN.md "Boshqa mijozning eshigi hech qachon ko'rinmaydi"): random days of two couriers, who carry the orders in
 * any order and tap what they did in time, minutes or hours too late, too early, or without a connection; the staff meanwhile give
 * orders on, take them back, write food off, send again and cancel, and shifts end and start again. What a courier really does is kept
 * apart from what they tapped. No customer may see a courier at, or within the radius of, the door of another order carried in that shift.
 *
 * More days by hand: TRACKING_DAYS=100 TRACKING_SEED=500.
 */
class TrackingDaysTest extends TestCase
{
    use FoodFixtures;
    use RefreshDatabase;
    use TrackingFixtures;

    private const STORE = [41.2756, 69.2034];

    /** @var list<string> */
    private array $log = [];

    /** @var array<int, array{door: array{float, float}, pin: bool, delivery: Delivery}> */
    private array $orders = [];

    /** @var array<int, array{phone: array{device: \App\Models\Device, token: string, user: User}, place: array{float, float}, at: int|null, since: int, bag: array<int, true>, carried: array<int, true>, owed: list<array{string, int}>, queue: list<array<string, mixed>>}> */
    private array $couriers = [];

    private int $shown = 0;

    public function test_no_day_shows_a_customer_another_ones_door(): void
    {
        $this->freezeSecond();
        $this->setUpCash('100000000', ['decline_enabled' => true]);
        $this->gps();
        config(['courier.gps.tracking.rate_per_minute' => 100000, 'courier.rate_limit_per_minute' => 100000]);
        $leaks = [];
        $seed = (int) (getenv('TRACKING_SEED') ?: 1);
        for ($day = $seed; $day < $seed + (int) (getenv('TRACKING_DAYS') ?: 12); $day++) {
            mt_srand($day);
            if (($leak = $this->day()) !== null) {
                $leaks[] = "day {$day}: {$leak}\n   " . implode("\n   ", array_slice($this->log, -16));
            }
        }
        $this->assertSame('', implode("\n", $leaks), count($leaks) . ' leaks');
        $this->assertGreaterThan(0, $this->shown, 'a map that shows nothing proves nothing');
        if (getenv('TRACKING_DAYS') !== false) {
            fwrite(STDERR, "\n{$this->shown} places shown\n");
        }
    }

    private function day(): ?string
    {
        [$this->log, $this->orders, $this->couriers] = [[], [], []];
        $this->settings(['offer_mode' => mt_rand(0, 1) ? 'offer' : 'assign']);
        foreach ([1, 2] as $who) {
            $user = User::factory()->create(['role' => UserRole::COURIER, 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'name' => 'K' . $who]);
            $this->couriers[$who] = ['phone' => $this->onShift($user), 'place' => self::STORE, 'at' => null, 'since' => 0, 'bag' => [], 'carried' => [], 'owed' => [], 'queue' => []];
        }
        foreach (range(1, mt_rand(4, 6)) as $n) {
            $door = [41.24 + mt_rand(0, 90) / 1000, 69.16 + mt_rand(0, 90) / 1000];
            $pin = mt_rand(0, 5) > 0;
            $this->orders[$n] = ['door' => $door, 'pin' => $pin, 'delivery' => $this->assigned($this->couriers[mt_rand(1, 2)]['phone']['user'], [
                'user_id' => User::factory()->create(['role' => UserRole::CUSTOMER])->id, 'payment_method' => 'cash',
                'shipping_address' => ['address' => "Uy {$n}"] + ($pin ? ['latitude' => $door[0], 'longitude' => $door[1]] : []),
            ])];
        }
        for ($step = 0; $step < 40; $step++) {
            $who = mt_rand(1, 2);
            $n = array_rand($this->orders);
            $leak = match (mt_rand(0, 14)) {
                0, 1, 2 => $this->takes($who),
                3, 4, 5, 6 => $this->goesToADoor($who),
                7, 8, 13 => $this->catchesUp($who),
                9 => $this->staff("deliveries/{$this->uuid($n)}/reassign", ['courier_id' => $this->couriers[mt_rand(1, 2)]['phone']['user']->id], $n),
                10 => $this->staff("deliveries/{$this->uuid($n)}/returned", ['result' => mt_rand(0, 1) ? 'lost' : 'received', 'note' => 'x'], $n),
                11 => $this->staff("deliveries/{$this->uuid($n)}/resolve-failure", ['decision' => mt_rand(0, 1) ? 'retry' : 'cancel', 'note' => 'x'], $n),
                12 => $this->staff("deliveries/{$this->uuid($n)}/release", [], $n),
                default => $this->startsAgain($who),
            } ?? $this->look();
            if ($leak === null && mt_rand(0, 1)) {
                $this->travel(40)->seconds();
                $this->speaks($who, mt_rand(0, 1) === 1);
                $leak = $this->look();
            }
            if ($leak !== null) {
                return $leak;
            }
        }

        return null;
    }

    private function uuid(int $n): string
    {
        return (string) $this->orders[$n]['delivery']->uuid;
    }

    /** At the store, or from the other one's hands: what is theirs to take, whether they say so or not. */
    private function takes(int $who): ?string
    {
        $theirs = array_filter($this->orders, fn (array $order, int $n) => !isset($this->couriers[$who]['bag'][$n])
            && $order['delivery']->refresh()->courier_id === $this->couriers[$who]['phone']['user']->id && !$order['delivery']->state->isFinal(), ARRAY_FILTER_USE_BOTH);
        if ($theirs === []) {
            return null;
        }
        $first = array_rand($theirs);
        $from = isset($this->couriers[3 - $who]['bag'][$first]) ? 3 - $who : null;
        $this->goes($who, $from !== null ? $this->couriers[$from]['place'] : self::STORE, $from !== null ? $this->couriers[$from]['at'] : null);
        foreach ($theirs as $n => ['delivery' => $delivery]) {
            // All that waits at the store, or some of it; of the other courier the one they came for
            if ($n !== $first && ($from !== null || isset($this->couriers[3 - $who]['bag'][$n]) || mt_rand(0, 3) === 0)) {
                continue;
            }
            if (mt_rand(0, 2) > 0) {
                $this->api($this->couriers[$who]['phone'], 'POST', "deliveries/{$delivery->uuid}/accept");
            }
            $this->note("K{$who} takes {$n}" . ($from !== null ? " from K{$from}" : ''));
            if ($from !== null) {
                unset($this->couriers[$from]['bag'][$n]);
            }
            $this->couriers[$who]['bag'][$n] = $this->couriers[$who]['carried'][$n] = true;
            $this->taps($who, 'picked_up', $n);
            $this->travel(5)->seconds();
        }

        return null;
    }

    private function goesToADoor(int $who): ?string
    {
        if ($this->couriers[$who]['bag'] === []) {
            return null;
        }
        $n = array_rand($this->couriers[$who]['bag']);
        $early = mt_rand(0, 5) === 0;
        if ($early) {
            // On the road yet, and said to be done
            $this->tap($who, mt_rand(0, 1) ? 'arrived' : 'delivered', $n);
        }
        $this->goes($who, $this->orders[$n]['door'], $n);
        $this->note("K{$who} is at the door of {$n}");
        if (($leak = $this->look()) !== null) {
            return $leak;
        }
        if (mt_rand(0, 3) > 0) {
            $this->travel(5)->seconds();
            $this->taps($who, 'arrived', $n);
        }
        $given = mt_rand(0, 2) > 0;
        $this->travel($given ? 20 : 601)->seconds();
        $this->speaks($who, mt_rand(0, 1) === 1);
        $this->taps($who, $given ? 'delivered' : 'failed', $n);
        if ($given) {
            unset($this->couriers[$who]['bag'][$n]);
        }

        // The app shows what still waits for its tap
        return mt_rand(0, 1) ? $this->catchesUp($who) : null;
    }

    /** What was done is tapped now: in time, or later (and then wherever they are), or it waits on the phone for a connection. */
    private function taps(int $who, string $what, int $n): void
    {
        // Where nobody can say where the door is, only the tap can say when the courier has left it
        match ($this->orders[$n]['pin'] ? mt_rand(0, 5) : 9) {
            0, 1 => $this->couriers[$who]['owed'][] = [$what, $n],
            2 => $this->couriers[$who]['queue'][] = $this->op($what, $this->orders[$n]['delivery'], $this->payload($who, $what), now(), true),
            default => $this->tap($who, $what, $n),
        };
    }

    private function tap(int $who, string $what, int $n): void
    {
        $this->note("K{$who} {$what} {$n}: " . $this->act($this->couriers[$who]['phone'], $what, $this->orders[$n]['delivery'], $this->payload($who, $what))['status']);
    }

    /** @return array<string, mixed> */
    private function payload(int $who, string $what): array
    {
        [$lat, $lng] = $this->couriers[$who]['place'];

        return ($what === 'failed' ? ['reason' => 'absent'] : []) + ($what !== 'picked_up' && mt_rand(0, 2) > 0 ? ['lat' => $lat, 'lng' => $lng] : []);
    }

    /** The forgotten taps, one after the other, or the queue of the phone. */
    private function catchesUp(int $who): ?string
    {
        $this->travel(5)->seconds();
        if ($this->couriers[$who]['queue'] !== [] && mt_rand(0, 1)) {
            $sent = $this->sync($this->couriers[$who]['phone'], $this->couriers[$who]['queue'])->assertOk()->json('data.results.*.status');
            $this->couriers[$who]['queue'] = [];
            $this->note("K{$who} has a connection: " . implode(' ', $sent));

            return null;
        }
        while ($this->couriers[$who]['owed'] !== [] && mt_rand(0, 2) > 0) {
            // In any order: the last one first as well
            $key = array_rand($this->couriers[$who]['owed']);
            [$what, $n] = $this->couriers[$who]['owed'][$key];
            array_splice($this->couriers[$who]['owed'], $key, 1);
            $this->tap($who, $what, $n);
            $this->travel(20)->seconds();
            $this->speaks($who, false);
            if (($leak = $this->look()) !== null) {
                return $leak;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $body */
    private function staff(string $path, array $body, int $n): ?string
    {
        $this->travel(3)->seconds();
        $answer = $this->dispatch($this->manager, 'POST', $path, $body)->getStatusCode();
        $this->note('staff: ' . basename($path) . " {$n} " . implode(' ', $body) . ": {$answer}");
        if ($answer === 200 && !$this->orders[$n]['pin']) {
            // Without a pin only the record says who may be at the door: who has the food by it, has it
            $delivery = $this->orders[$n]['delivery']->refresh();
            foreach ([1, 2] as $who) {
                if ($delivery->cash_held_by !== $this->couriers[$who]['phone']['user']->id) {
                    unset($this->couriers[$who]['bag'][$n]);
                }
            }
        }
        if (mt_rand(0, 2) === 0) {
            $this->artisan('courier:offers-expire');
        }

        return null;
    }

    /** The staff end the shift where the courier stands, and it is started again there. */
    private function startsAgain(int $who): ?string
    {
        $user = $this->couriers[$who]['phone']['user'];
        $answer = $this->dispatch($this->manager, 'POST', "couriers/{$user->id}/shift/end")->getStatusCode();
        $this->note("K{$who}'s shift ends: {$answer}");
        if ($answer !== 200) {
            return null;
        }
        $this->travel(30)->seconds();
        $this->startShift($this->couriers[$who]['phone'], ['location_enabled' => true])->assertOk();
        foreach ($this->couriers[$who]['bag'] as $n => $_) {
            $delivery = $this->orders[$n]['delivery']->refresh();
            if (!in_array($user->id, [$delivery->courier_id, $delivery->cash_held_by], true)) {
                unset($this->couriers[$who]['bag'][$n]);
            }
        }
        $this->couriers[$who]['carried'] = $this->couriers[$who]['bag'];

        return null;
    }

    /** @param array{float, float} $to */
    private function goes(int $who, array $to, ?int $door): void
    {
        $this->travel(15)->minutes();
        $this->couriers[$who] = ['place' => $to, 'at' => $door, 'since' => (int) now()->getTimestamp()] + $this->couriers[$who];
        $this->speaks($who, false);
    }

    private function speaks(int $who, bool $still): void
    {
        if (now()->getTimestamp() - $this->couriers[$who]['since'] > 900 && $this->couriers[$who]['at'] !== null) {
            // Nobody stands at a door for longer
            $this->couriers[$who] = ['place' => [41.24 + mt_rand(0, 90) / 1000, 69.16 + mt_rand(0, 90) / 1000], 'at' => null] + $this->couriers[$who];
            $still = false;
        }
        [$lat, $lng] = $this->couriers[$who]['place'];
        $token = $this->ingest($this->couriers[$who]['phone']['user']);
        $still ? $this->locate($token, [], ['still' => true]) : $this->locate($token, [$this->at($lat + mt_rand(-3, 3) / 1e5, $lng)]);
    }

    private function note(string $line): void
    {
        $this->log[] = Carbon::now()->format('H:i:s ') . $line;
    }

    private function look(): ?string
    {
        foreach ($this->orders as $mine => ['delivery' => $delivery]) {
            $order = $delivery->order->refresh();
            $this->app['auth']->forgetGuards();
            $seen = $this->flushHeaders()->actingAs($order->user, 'sanctum')->getJson("/api/v1/orders/{$order->uuid}/tracking")->assertOk()->json('data');
            if ($seen['position'] === null) {
                continue;
            }
            $this->shown++;
            $who = (int) substr($seen['courier']['first_name'], 1);
            foreach ($this->couriers[$who]['carried'] as $n => $_) {
                $other = $this->orders[$n];
                $metres = 1000 * Geometry::haversineKm($seen['position']['lat'], $seen['position']['lng'], ...$other['door']);
                if ($n !== $mine && $metres < 290 && ($other['pin'] || $this->couriers[$who]['at'] === $n)) {
                    return sprintf('the customer of %d is shown K%d %d m from the door of %d (%s)', $mine, $who, $metres, $n, json_encode($seen));
                }
            }
        }

        return null;
    }
}
