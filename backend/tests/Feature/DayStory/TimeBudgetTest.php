<?php

namespace Tests\Feature\DayStory;

use App\Support\TimeBudget;
use App\Support\TimeBudgetSpent;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TimeBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_statement_may_run_only_as_long_as_there_is_time_and_leaves_the_transaction_usable(): void
    {
        DB::statement("set local statement_timeout = '7s'");
        $time = new TimeBudget(0.4);
        $this->assertSame(1, $time->run(fn () => DB::transaction(fn () => DB::selectOne('select 1 as v')->v)));
        $this->assertSame('7s', self::timeout(), 'the limit of the transaction around it is put back');

        $started = microtime(true);
        $ended = null;
        try {
            $time->run(fn () => DB::transaction(fn () => DB::select('select pg_sleep(5)')));
        } catch (QueryException $e) {
            $ended = $e->getCode();
        }
        $this->assertSame('57014', $ended);
        $this->assertLessThan(3, microtime(true) - $started);
        $this->assertSame('7s', self::timeout());
    }

    public function test_when_it_is_used_up_no_statement_is_started(): void
    {
        $time = new TimeBudget(0.1);
        $done = 0;
        try {
            $time->run(function () use (&$done) {
                DB::select('select 1');
                $done++;
                usleep(150_000);
                DB::select('select 1');
                $done++;
            });
            $this->fail('it went on');
        } catch (TimeBudgetSpent) {
        }
        $this->assertSame(1, $done);
        $this->assertSame(1, DB::selectOne('select 1 as v')->v, 'outside of it everything runs');

        $this->expectException(TimeBudgetSpent::class);
        $time->run(fn () => $this->fail('nothing is left'));
    }

    public function test_a_shorter_limit_stays(): void
    {
        $within = (new TimeBudget(60))->run(fn () => DB::transaction(function () {
            DB::statement('set local statement_timeout = 5000');

            return self::timeout();
        }));
        $this->assertSame('5s', $within);
        $this->assertNotSame('0', (new TimeBudget(60))->run(fn () => DB::transaction(fn () => self::timeout())), 'none is made one');
    }

    public function test_a_shorter_limit_of_the_work_stays_however_long_it_takes(): void
    {
        $within = (new TimeBudget(60))->run(fn () => DB::transaction(function () {
            DB::selectOne('select 1');
            DB::statement('set local statement_timeout = 5000');
            usleep(300_000);
            DB::selectOne('select 1');

            return self::timeout();
        }));
        $this->assertSame('5s', $within);

        DB::statement('set local statement_timeout = 5000');
        $this->assertSame(['5s', '5s'], (new TimeBudget(60))->run(fn () => [self::timeout(), DB::transaction(fn () => self::timeout())]), 'nor that of the transaction around it');
        $this->assertSame('5s', self::timeout());
    }

    public function test_a_limit_that_was_rolled_back_is_set_again(): void
    {
        $time = new TimeBudget(1.0);
        $started = microtime(true);
        $ended = null;
        try {
            $time->run(function () {
                foreach ([1, 2] as $ignored) {
                    rescue(fn () => DB::transaction(function () {
                        DB::selectOne('select 1');
                        throw new \RuntimeException('undone');
                    }), report: false);
                }
                DB::transaction(fn () => DB::select('select pg_sleep(5)'));
            });
        } catch (QueryException $e) {
            $ended = $e->getCode();
        }
        $this->assertSame('57014', $ended);
        $this->assertLessThan(3, microtime(true) - $started);
        $this->assertSame('0', self::timeout());
    }

    public function test_one_inside_another_puts_back_what_the_outer_one_had(): void
    {
        DB::statement('set local statement_timeout = 90000');
        [$inner, $after] = (new TimeBudget(60))->run(function () {
            DB::selectOne('select 1');
            $inner = (new TimeBudget(2))->run(fn () => DB::transaction(fn () => self::ms()));

            return [$inner, self::ms()];
        });
        $this->assertTrue($inner > 1000 && $inner <= 2000, "{$inner}");
        $this->assertTrue($after > 55_000 && $after <= 60_000, "{$after}");
        $this->assertSame(90_000, self::ms());
    }

    public function test_it_costs_a_transaction_two_statements_not_one_for_each_query(): void
    {
        DB::enableQueryLog();
        (new TimeBudget(60))->run(fn () => DB::transaction(function () {
            for ($i = 0; $i < 20; $i++) {
                DB::selectOne('select 1');
            }
        }));
        $own = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query) => str_contains($query, 'statement_timeout'));
        DB::disableQueryLog();
        // Read once and set once; and put back in the transaction around it, which is the test's here
        $this->assertCount(3, $own, implode("\n", $own));

        $limits = (new TimeBudget(1.5))->run(fn () => DB::transaction(function () {
            DB::selectOne('select 1');
            usleep(600_000);

            return self::ms();
        }));
        $this->assertTrue($limits > 0 && $limits <= 900, 'shorter by more than a little: set again');
    }

    private static function ms(): int
    {
        return (int) DB::selectOne("select 1000 * extract(epoch from current_setting('statement_timeout')::interval) as v")->v;
    }

    private static function timeout(): string
    {
        return (string) DB::selectOne("select current_setting('statement_timeout') as v")->v;
    }
}
