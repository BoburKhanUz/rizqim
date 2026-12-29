<?php

namespace Tests\Feature\Courier\Till;

use App\Domain\Courier\Cash\CashAccounts;
use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Enums\UserRole;
use App\Models\PosShift;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Courier\Cash\CashRaces;
use Tests\TestCase;

/**
 * Phase 7, K2-S3T (docs/PHASE7_K2_PLAN.md 3: I-5, I-6): the couriers' cash and the till's own work at the same moment, in real
 * processes. The courier waits, never the till.
 */
class TillConcurrencyTest extends TestCase
{
    use CashRaces, TillFixtures {
        TillFixtures::setUpLifecycleStore insteadof CashRaces;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces('0');
        $this->setUpPosBilling();
        $this->shift = $this->openShift('100000');
    }

    private function said(TestResponse $answer): string
    {
        return $answer->getStatusCode() . ':' . ($answer->json('data.reason') ?? $answer->json('data.handover_uuid') ?? '');
    }

    /** @return array{0: string, 1: float} what it said and how many seconds it took */
    private static function timed(string $result): array
    {
        [$said, $took] = explode('|', $result) + [1 => '99'];

        return [$said, (float) $took];
    }

    private function clock(callable $work): string
    {
        $start = microtime(true);
        $said = $work();

        return $said . '|' . round(microtime(true) - $start, 3);
    }

    private function owes(string $amount, ?int $courierId = null): void
    {
        app(CashOffice::class)->charge($this->store->id, $courierId ?? $this->courier->id, Money::of($amount), 'Qarz', null, $this->owner);
    }

    /** I-6: the same key on the till, in the Mini App and on the till again. */
    public function test_one_key_on_two_screens_is_one_hand_over(): void
    {
        foreach (range(1, 6) as $round) {
            $this->owes('20000');
            $key = (string) Str::uuid();
            $results = $this->race(3, fn (int $i) => $this->said($i === 1 ? $this->receive($this->courier, '20000', $key) : $this->tillReceive($this->courier, '20000', [], $key)));
            $done = array_values(array_unique(array_filter($results, fn (string $said) => str_starts_with($said, '200:'))));
            $this->assertCount(1, $done, json_encode($results) ?: '');
            // The two of one route: the middleware may answer the second that the first is still at work
            $this->assertSame([], array_values(array_diff($results, $done, ['409:'])), json_encode($results) ?: '');
            $this->assertSame([$round, '0.00'], [CourierCashHandover::query()->where('store_id', $this->store->id)->count(), $this->balance()]);
        }
        $this->paired();
    }

    /** Two cashiers take the whole debt at once, each into a drawer of their own: the money is there once. */
    public function test_two_tills_do_not_take_one_debt_twice(): void
    {
        $second = $this->pairTerminal($this->owner, $this->branch);
        $colleague = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $token = $this->pinSession($second, $colleague, '6642');
        $other = $this->openShift('0', $second['device'], $colleague);
        foreach (range(1, 6) as $round) {
            $this->owes('30000');
            $results = $this->race(2, fn (int $i) => $this->said($i === 0 ? $this->tillReceive($this->courier, '30000') : $this->tillReceive($this->courier, '30000', ['shift_uuid' => $other->uuid], null, $token)));
            $this->assertCount(1, array_keys($results, '422:nothing_to_hand_over', true), json_encode($results) ?: '');
            $this->assertSame([$round, '0.00'], [$this->movements(), $this->balance()]);
        }
        $this->assertSame(self::plus('100000', '180000'), self::plus($this->expected(), $this->expected($other)));
        $this->paired();
    }

    /** Two payouts from one drawer that holds the cash of one. */
    public function test_a_drawer_does_not_pay_out_more_than_it_holds(): void
    {
        foreach ([$this->courier, $this->second] as $courier) {
            $this->accepted($courier->is($this->courier) ? $this->phone : $this->theirs, ['total_price' => 70000]);
            $this->receive($courier, '70000')->assertOk();
        }
        $results = $this->race(2, fn (int $i) => $this->said($this->tillPayout([$this->courier, $this->second][$i], '70000')));
        $this->assertCount(1, array_keys($results, '409:not_enough_cash', true), json_encode($results) ?: '');
        $this->assertSame([1, '30000.00'], [$this->movements(), $this->expected()]);
        $this->paired();
    }

    /** I-5: a courier's account is locked for five seconds: a till sells, reports and closes meanwhile. */
    public function test_a_locked_account_holds_no_till_up(): void
    {
        $this->owes('20000');
        $order = $this->posOrder();
        $bill = $this->bill($order)->assertCreated()->json('data.bills.0');
        $second = $this->pairTerminal($this->owner, $this->branch);
        $other = $this->openShift('0', $second['device']);
        $work = [
            fn () => (string) $this->pay($bill['uuid'], [['tender' => 'cash', 'amount' => $bill['total']]])->getStatusCode(),
            fn () => (string) $this->pos('GET', "/shifts/{$this->shift->uuid}/x-report")->getStatusCode(),
            fn () => (string) $this->pos('POST', "/shifts/{$other->uuid}/close", ['counted_breakdown' => ['1000' => 0]])->getStatusCode(),
            fn () => (string) $this->pos('GET', "/shifts/{$this->shift->uuid}/courier-cash")->getStatusCode(),
            fn () => (string) $this->pos('GET', '/courier-cash')->getStatusCode(),
            fn () => $this->said($this->tillReceive($this->courier, '20000')),
        ];
        $results = $this->race(count($work), fn (int $i) => $this->clock($work[$i]), fn () => app(CashAccounts::class)->lock($this->store->id, [$this->courier->id]), 5_000_000);
        $results = array_map(self::timed(...), $results);
        $this->assertSame(['200', '200', '200', '200', '200', '409:busy'], array_column($results, 0));
        foreach ($results as $i => [, $took]) {
            $this->assertLessThan($i === 5 ? 3.5 : 2.5, $took, "work {$i}");
        }
        $this->assertSame([0, '20000.00'], [$this->movements(), $this->balance()]);
    }

    /** The shift is busy: the courier is told to come again, with the same key, and the till's next payment goes on. */
    public function test_a_busy_shift_sends_the_courier_away(): void
    {
        $this->owes('20000');
        $key = (string) Str::uuid();
        $results = $this->race(2, fn (int $i) => $this->clock(fn () => $i === 0 ? $this->said($this->tillReceive($this->courier, '20000', [], $key)) : (string) $this->pos('GET', "/shifts/{$this->shift->uuid}/courier-cash")->getStatusCode()),
            fn () => PosShift::lockForMoney((int) $this->shift->id), 3_000_000);
        [[$receive, $waited], [$block, $read]] = array_map(self::timed(...), $results);
        $this->assertSame(['409:busy', '200'], [$receive, $block]);
        $this->assertLessThan(2.5, max($waited, $read));
        $this->assertSame([0, '20000.00'], [$this->movements(), $this->balance()]);
        $this->tillReceive($this->courier, '20000', [], $key)->assertOk()->assertJsonPath('data.balance', '0.00');

        // A receive keeps the shift no longer than its own work: payments beside it all go through
        $bills = array_map(fn () => $this->bill($this->posOrder())->assertCreated()->json('data.bills.0'), range(1, 3));
        $this->owes('30000');
        $results = $this->race(4, fn (int $i) => $i === 3 ? $this->said($this->tillReceive($this->courier, '30000')) : (string) $this->pay($bills[$i]['uuid'], [['tender' => 'cash', 'amount' => $bills[$i]['total']]])->getStatusCode());
        $this->assertSame(['200', '200', '200'], array_slice($results, 0, 3));
        $this->assertContains(substr($results[3], 0, 3), ['200', '409']);
        $this->paired();
    }

    /**
     * I-5: tips are paid out (the shift, then the person's row) while the same person pays in (their account, then the
     * shift). A circle would end as a deadlock of the tip payout, which waits without a limit; on a database with a short
     * deadlock_timeout (ALTER DATABASE … SET, a superuser's) the count below sees the courier's side too.
     */
    public function test_a_tip_payout_and_a_receive_never_wait_in_a_circle(): void
    {
        $before = $this->deadlocks();
        DB::table('pos_tips')->insert(['uuid' => (string) Str::uuid(), 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'shift_id' => $this->shift->id, 'business_date' => $this->shift->business_date->toDateString(),
            'kind' => 'tip', 'method' => 'cash', 'mode' => 'personal', 'amount' => '500000', 'staff_id' => $this->manager->id, 'created_at' => now(), 'updated_at' => now()]);
        // A till of their own: a second PIN on the cashier's would sign the cashier out
        $managerToken = $this->pinSession($this->pairTerminal($this->owner, $this->branch), $this->manager, self::MANAGER_PIN);
        $this->owes('1000000', $this->manager->id);
        $rounds = 25;
        $results = $this->race(4, function (int $i) use ($rounds, $managerToken) {
            $said = [];
            for ($n = 0; $n < $rounds; $n++) {
                $answer = $i % 2 === 0 ? $this->tillReceive($this->manager, '100')
                    : $this->pos('POST', "/shifts/{$this->shift->uuid}/cash-movements", ['type' => 'wage', 'category' => 'tips', 'amount' => '100', 'employee_id' => $this->manager->id], $managerToken);
                $said[] = $answer->getStatusCode() . ':' . $answer->json('data.reason');
            }

            return json_encode(array_count_values($said)) ?: '';
        });
        $total = [];
        foreach ($results as $i => $result) {
            $counts = json_decode($result, true);
            $this->assertIsArray($counts, $result);
            $this->assertSame([], array_diff(array_keys($counts), $i % 2 === 0 ? ['200:', '409:busy'] : ['201:']), $result);
            $total[$i % 2] = ($total[$i % 2] ?? 0) + array_sum($counts);
        }
        $this->assertSame([2 * $rounds, 2 * $rounds], $total);
        usleep(1_200_000);
        $this->assertSame($before, $this->deadlocks());
        $this->assertSame($this->movements(), CourierCashEntry::query()->where('courier_id', $this->manager->id)->where('type', 'handover')->count());
        $this->assertGreaterThan(0, $this->movements());
        $this->assertSame(2 * $rounds, DB::table('cash_movements')->where('store_id', $this->store->id)->where('category', 'tips')->count());
        $this->paired();
    }
}
