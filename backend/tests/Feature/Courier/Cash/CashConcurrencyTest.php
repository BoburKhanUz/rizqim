<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Cash\CashAccounts;
use App\Domain\Courier\Cash\CashDesk;
use App\Domain\Courier\Cash\CashHandover;
use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Cash\RetryCourierCashBookings;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 7, K2-S3 (docs/PHASE7_K2_PLAN.md 3: I-5, I-6, I-7, I-14): two at once on one courier's account.
 */
class CashConcurrencyTest extends TestCase
{
    use CashRaces;
    use FoodFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces('50000');
    }

    /** Hands cash over through the service, as a till or a button would; says what came of it. */
    private function hand(string $way, User $courier, string $amount, string $key, User $staff): string
    {
        try {
            $done = app(CashDesk::class)->{$way}(new CashHandover($this->store->id, $courier->id, Money::of($amount), $staff, $key));

            return $done->handover->uuid . ':' . $done->balance->toString();
        } catch (CourierRefusal $e) {
            return $e->reason;
        }
    }

    private function pickup(Delivery $delivery): string
    {
        $answer = $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/pickup");

        return $answer->getStatusCode() . ':' . $answer->json('data.reason');
    }

    /** The limit lets one go, and nobody has an account yet. */
    public function test_two_pickups_do_not_pass_the_limit_together(): void
    {
        foreach (range(1, 4) as $round) {
            [$one, $two] = [$this->accepted(), $this->accepted()];
            $results = $this->race(2, fn (int $i) => $this->pickup($i === 0 ? $one : $two));
            sort($results);
            $this->assertSame(['200:', '409:cash_limit'], $results);
            $this->assertSame('50000.00', $this->held());
            foreach ([$one, $two] as $delivery) {
                $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
                if ($delivery->refresh()->return_pending) {
                    $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
                }
            }
            $this->assertSame('0.00', $this->held());
        }
    }

    public function test_the_same_money_is_received_once(): void
    {
        $delivery = $this->away();
        $this->setStatus($delivery->order, $this->courier, 'delivered')->assertOk();
        // One key on three screens
        $key = (string) Str::uuid();
        $results = $this->race(3, fn (int $i) => $this->hand('receive', $this->courier, '20000', $key, [$this->manager, $this->owner, $this->manager][$i]));
        $this->assertCount(1, array_unique($results), json_encode($results) ?: '');
        $this->assertStringEndsWith(':30000.00', $results[0]);
        // Two people take the same debt
        $results = $this->race(2, fn (int $i) => $this->hand('receive', $this->courier, '30000', "key-{$i}", [$this->manager, $this->owner][$i]));
        $this->assertCount(1, array_keys($results, 'nothing_to_hand_over', true), json_encode($results) ?: '');
        $this->assertSame([2, '0.00'], [CourierCashHandover::query()->where('store_id', $this->store->id)->count(), $this->balance()]);
        // One key, two couriers
        $office = app(CashOffice::class);
        $office->charge($this->store->id, $this->courier->id, Money::of('1000'), 'Qarz', null, $this->owner);
        $office->charge($this->store->id, $this->second->id, Money::of('1000'), 'Qarz', null, $this->owner);
        $results = $this->race(2, fn (int $i) => $this->hand('receive', $i === 0 ? $this->courier : $this->second, '1000', 'shared', $this->manager));
        $this->assertCount(1, array_keys($results, '', true), json_encode($results) ?: '');
        $this->proven();
    }

    /** The app's `delivered` and the Mini App's at the same moment. */
    public function test_an_order_is_collected_once(): void
    {
        foreach (range(1, 4) as $round) {
            $delivery = $this->away();
            $op = $this->op('delivered', $delivery);
            $this->race(2, fn (int $i) => (string) ($i === 0 ? $this->sync($this->phone, [$op]) : $this->setStatus($delivery->order, $this->courier, 'delivered'))->getStatusCode());
            $this->assertSame([OrderStatus::DELIVERED, $round], [$delivery->order->refresh()->status, count(array_keys($this->lines(), 'collected:50000.00', true))]);
            $this->receive($this->courier, '50000')->assertOk();
        }
        $this->proven();
    }

    /** Paid in ahead: the money goes back or the food goes out, never both. */
    public function test_a_payout_and_a_pickup_do_not_pass_together(): void
    {
        $this->settings(['cash_limit' => '0']);
        foreach (range(1, 4) as $round) {
            $delivery = $this->accepted();
            $this->receive($this->courier, '50000')->assertOk();
            $results = $this->race(2, fn (int $i) => $i === 0 ? $this->pickup($delivery) : $this->hand('payout', $this->courier, '50000', "back-{$round}", $this->owner));
            $this->assertContains([$results[0], strstr($results[1], ':') ?: $results[1]], [['200:', 'exceeds_credit'], ['409:cash_limit', ':0.00']], json_encode($results) ?: '');
            if ($results[0] === '200:') {
                $this->setStatus($delivery->order, $this->courier, 'delivered')->assertOk();
            } else {
                $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
            }
            $this->assertSame(['0.00', '0.00'], [$this->balance(), $this->held()]);
        }
        $this->proven();
    }

    /** I-14: two orders change hands crosswise; the accounts are locked in one order, so nobody waits in a circle. */
    public function test_two_hand_overs_that_cross_do_not_lock_each_other(): void
    {
        $this->settings(['cash_limit' => '500000']);
        $before = $this->deadlocks();
        foreach (range(1, 8) as $round) {
            [$mine, $yours] = [$this->away(), $this->away($this->theirs)];
            $this->dispatch($this->manager, 'POST', "deliveries/{$mine->uuid}/reassign", ['courier_id' => $this->second->id])->assertOk();
            $this->dispatch($this->manager, 'POST', "deliveries/{$yours->uuid}/reassign", ['courier_id' => $this->courier->id])->assertOk();
            $ops = [$this->op('picked_up', $mine), $this->op('picked_up', $yours)];
            // The account that both lock last is kept until both are at it: locked in two orders they would wait in a circle
            $results = $this->race(2, fn (int $i) => (string) $this->sync([$this->theirs, $this->phone][$i], [$ops[$i]])->json('data.results.0.status'),
                fn () => app(CashAccounts::class)->lock($this->store->id, [max($this->courier->id, $this->second->id)]), 2_000_000, untilAllWait: true);
            $this->assertSame(['applied', 'applied'], $results, "round {$round}");
            $this->assertSame([$this->second->id, $this->courier->id], [$mine->refresh()->cash_held_by, $yours->refresh()->cash_held_by]);
            $this->setStatus($mine->order, $this->second, 'delivered')->assertOk();
            $this->setStatus($yours->order, $this->courier, 'delivered')->assertOk();
            $this->receive($this->courier, '50000')->assertOk();
            $this->receive($this->second, '50000')->assertOk();
        }
        usleep(1_200_000);
        $this->assertSame($before, $this->deadlocks());
        $this->proven();
    }

    /**
     * I-5: somebody keeps the account locked. A courier's or a staff member's action is told to try again; the end of an order
     * is late by one wait of half a second at the most, and booked afterwards.
     */
    public function test_an_account_somebody_keeps_holds_nobody_up(): void
    {
        $this->settings(['cash_limit' => '500000']);
        [$away, $filled, $accepted] = [$this->away(), $this->accepted(), $this->accepted()];
        $this->settings(['cash_limit' => '60000']);
        $timed = function (callable $work): string {
            $start = microtime(true);
            $said = $work();

            return $said . '|' . round((microtime(true) - $start) * 1000);
        };
        $work = [
            fn () => (string) $this->setStatus($away->order, $this->courier, 'delivered')->getStatusCode(),
            // The pickup nobody pressed asks for the account three times: it waits once
            fn () => (string) $this->sync($this->phone, [$this->op('delivered', $filled)])->json('data.results.0.status'),
            fn () => (string) $this->pickup($accepted),
            fn () => $this->hand('receive', $this->courier, '1000', 'busy', $this->manager),
        ];
        $results = $this->race(4, fn (int $i) => $timed($work[$i]), fn () => app(CashAccounts::class)->lock($this->store->id, [$this->courier->id]), 4_000_000);
        $said = array_map(fn (string $result) => explode('|', $result)[0], $results);
        $this->assertSame(['200', 'applied', '409:busy', 'busy'], $said, json_encode($results) ?: '');
        foreach ($results as $result) {
            $this->assertLessThan(2500, (int) explode('|', $result)[1], $result);
        }
        $this->assertSame([CashBooking::DUE, CashBooking::DUE], [$away->refresh()->cash_booking, $filled->refresh()->cash_booking]);
        $this->assertSame([], $this->lines());
        // Above the limit or not is still said, once
        $this->assertSame([[], ['over_limit:picked_up']], [$this->issues($away), $this->issues($filled)]);
        $this->assertSame(2, app(RetryCourierCashBookings::class)->run());
        $this->assertSame(['100000.00', 0], [$this->balance(), Delivery::query()->where('store_id', $this->store->id)->where('cash_booking', 'due')->count()]);
        $this->proven();
    }

    /** Asked three times in one move, waited for once (CashAccounts::quickly). */
    public function test_a_move_waits_for_an_account_once(): void
    {
        CourierCashAccount::query()->insertOrIgnore(['store_id' => $this->store->id, 'courier_id' => $this->courier->id, 'created_at' => now(), 'updated_at' => now()]);
        $lock = fn () => app(CashAccounts::class)->quickly(fn () => app(CashAccounts::class)->lock($this->store->id, [$this->courier->id]));
        $results = $this->race(1, function () use ($lock) {
            $waits = [];
            DB::transaction(function () use ($lock, &$waits) {
                foreach (range(1, 3) as $time) {
                    $start = microtime(true);
                    $busy = false;
                    try {
                        $lock();
                    } catch (\Throwable $e) {
                        $busy = CashAccounts::isContention($e);
                    }
                    $waits[] = ($busy ? 'busy' : 'got') . (microtime(true) - $start > 0.4 ? ':waited' : '');
                }
                $waits[] = (string) DB::scalar("SELECT current_setting('lock_timeout')");
            });
            // Another transaction asks again
            sleep(2);
            DB::transaction($lock);

            return implode(',', [...$waits, 'later']);
        }, fn () => app(CashAccounts::class)->lock($this->store->id, [$this->courier->id]), 2_000_000);
        $this->assertSame(['busy:waited,busy,busy,0,later'], $results);
    }

    /**
     * K2-FM2: whichever of two comes first, each food and the customer's cash end on one account.
     *
     * @param  callable(): Delivery  $before
     * @param  list<callable(Delivery): TestResponse>  $two
     * @param  callable(list<int>, Delivery): void  $after
     */
    private function whicheverIsFirst(callable $before, array $two, callable $after): void
    {
        $this->settings(['cash_limit' => '900000']);
        $deadlocks = $this->deadlocks();
        foreach (range(1, 5) as $round) {
            $delivery = $before()->refresh();
            $results = $this->race(2, function (int $i) use ($two, $delivery, $round) {
                // Now the one is a little earlier, now the other
                usleep(($i + $round) % 2 * 15_000 * intdiv($round, 2));

                return (string) $two[$i]($delivery)->getStatusCode();
            });
            $after(array_map(intval(...), $results), $delivery->refresh());
            foreach ([$this->courier, $this->second] as $courier) {
                if (($owed = $this->balance($courier)) !== '0.00') {
                    $this->receive($courier, $owed)->assertOk();
                }
            }
        }
        usleep(1_200_000);
        $this->assertSame($deadlocks, $this->deadlocks());
        $this->proven();
    }

    /** @return array<string, string> what holds on the account of each */
    private function owed(): array
    {
        return ['first' => $this->balance(), 'second' => $this->balance($this->second), 'held' => $this->held($this->second)];
    }

    /** The staff write down that the first one delivered, while the second one takes food. */
    public function test_the_word_of_one_and_the_pickup_of_another(): void
    {
        $this->whicheverIsFirst(function () {
            $delivery = $this->away();
            $delivered = $this->op('delivered', $delivery, [], now()->addSecond(), true);
            $this->giveTo($this->second, $delivery);
            $this->sync($this->phone, [$delivered])->assertOk()->assertJsonPath('data.results.0.reason', 'not_assigned');

            return $delivery;
        }, [
            fn (Delivery $one) => $this->decide($one, 'mark_delivered', $this->courier),
            fn (Delivery $one) => $this->sync($this->theirs, [$this->op('picked_up', $one)]),
        ], function (array $said, Delivery $one) {
            $this->assertSame([200, 200], $said);
            $this->assertSame([$this->courier->id, 'delivered'], [$one->courier_id, $one->state->value]);
            $left = $one->cash_held_by !== null;
            $this->assertSame(['first' => '50000.00', 'second' => '0.00', 'held' => $left ? '50000.00' : '0.00'], $this->owed());
            if ($left) {
                $this->assertSame($this->second->id, $one->cash_held_by);
                $this->dispatch($this->manager, 'POST', "deliveries/{$one->uuid}/returned", ['result' => 'received'])->assertOk();
            }
            $this->assertSame('0.00', $this->held($this->second));
        });
    }

    /** Sent again for the food they had lost, and already at the counter. */
    public function test_the_same_courier_is_sent_again_and_takes_food(): void
    {
        $this->whicheverIsFirst(function () {
            $delivery = $this->away();
            $this->lose($this->phone, $delivery);

            return $delivery;
        }, [
            fn (Delivery $one) => $this->dispatch($this->manager, 'POST', "deliveries/{$one->uuid}/reassign", ['courier_id' => $this->courier->id]),
            fn (Delivery $one) => $this->sync($this->phone, [$this->op('picked_up', $one)]),
        ], function (array $said, Delivery $one) {
            $this->assertSame([200, 200], $said);
            if ($one->cash_held_by === null) {
                $this->applied($this->phone, 'picked_up', $one);
            }
            $this->assertSame([2, '50000.00', '50000.00'], [$one->refresh()->food_no, $this->balance(), $this->held()]);
            $this->applied($this->phone, 'delivered', $one);
            $this->assertSame(['100000.00', '0.00'], [$this->balance(), $this->held()]);
        });
    }

    /** Two couriers say that they delivered one cancelled order, and both are believed: the last word stands. */
    public function test_two_decisions_about_one_customers_cash(): void
    {
        $this->whicheverIsFirst(function () {
            $delivery = $this->away();
            $mine = $this->op('delivered', $delivery, [], now()->addSecond(), true);
            $this->giveTo($this->second, $delivery);
            $this->sync($this->phone, [$mine])->assertOk();
            $this->applied($this->theirs, 'picked_up', $delivery);
            $theirs = $this->op('delivered', $delivery, [], now()->addSecond(), true);
            $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
            $this->travel(3)->seconds();
            $this->sync($this->theirs, [$theirs])->assertOk()->assertJsonPath('data.results.0.reason', 'order_canceled');

            return $delivery;
        }, [
            fn (Delivery $one) => $this->decide($one, 'cash_kept', $this->courier),
            fn (Delivery $one) => $this->decide($one, 'cash_kept', $this->second),
        ], function (array $said, Delivery $one) {
            $this->assertSame([200, 200], $said);
            $owed = [$this->balance(), $this->balance($this->second)];
            sort($owed);
            $this->assertSame(['0.00', '50000.00'], $owed);
            if ($one->cash_held_by !== null) {
                $this->dispatch($this->manager, 'POST', "deliveries/{$one->uuid}/returned", ['result' => 'received'])->assertOk();
            }
            $this->assertSame('0.00', $this->held($this->second));
        });
    }

    /** Written off at the very moment it is handed over. */
    public function test_lost_and_delivered_at_once(): void
    {
        $this->whicheverIsFirst(function () {
            $delivery = $this->away();
            $this->applied($this->phone, 'arrived', $delivery);
            $this->travel(601)->seconds();
            $this->applied($this->phone, 'failed', $delivery, ['reason' => 'absent']);

            return $delivery;
        }, [
            fn (Delivery $one) => $this->dispatch($this->manager, 'POST', "deliveries/{$one->uuid}/returned", ['result' => 'lost', 'note' => 'Yiqilib tushgan']),
            fn (Delivery $one) => $this->sync($this->phone, [$this->op('delivered', $one)]),
        ], function (array $said, Delivery $one) {
            $this->assertSame(200, $said[1]);
            $this->assertContains($said[0], [200, 409]);
            $this->assertSame(['delivered', null], [$one->state->value, $one->cash_held_by]);
            $this->assertSame($said[0] === 200 ? ['lost_then_delivered:delivered'] : [], $this->issues($one));
            $this->assertSame(['50000.00', '0.00'], [$this->balance(), $this->held()]);
        });
    }
}
