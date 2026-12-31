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

    private static function timeout(): string
    {
        return (string) DB::selectOne("select current_setting('statement_timeout') as v")->v;
    }
}
