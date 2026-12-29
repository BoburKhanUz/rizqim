<?php

namespace Tests\Feature\Courier\Cash;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 7, K2-FM2: the books against the street (CourierWorld): random days of three couriers, compared after every step. Fixed seeds, so
 * that a run is the same run. By hand, longer or elsewhere: RIZQIM_CASH_SEED=100 RIZQIM_CASH_DAYS=50 RIZQIM_CASH_STEPS=80.
 */
class CashOracleTest extends TestCase
{
    use CourierWorld;
    use RefreshDatabase;

    /** These days have every kind of step and nearly every decision in them (see the end of the test) */
    private const SEED = 63007;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCash('120000', ['max_active' => 10, 'offer_mode' => 'assign']);
        $third = $this->phone($this->makeStaff(UserRole::COURIER, $this->branch));
        $this->startShift($third)->assertOk();
        $this->openStreet([$this->phone, $this->theirs, $third]);
    }

    protected function tearDown(): void
    {
        $this->closeStreet();
        parent::tearDown();
    }

    public function test_every_food_and_the_customers_cash_are_where_they_really_are(): void
    {
        $first = (int) (getenv('RIZQIM_CASH_SEED') ?: self::SEED);
        $days = (int) (getenv('RIZQIM_CASH_DAYS') ?: 8);
        $steps = (int) (getenv('RIZQIM_CASH_STEPS') ?: 60);
        for ($seed = $first; $seed < $first + $days; $seed++) {
            mt_srand($seed);
            $this->diary = ["seed {$seed}"];
            for ($step = 0; $step < $steps; $step++) {
                for ($try = 0; $try < 12 && !$this->something(); $try++) {
                    // Nothing it could be done to: another one
                }
                $this->agreesNow();
            }
            $this->dayEnds();
        }
        ksort($this->did);
        if (getenv('RIZQIM_CASH_DAYS')) {
            fwrite(STDERR, json_encode(['orders' => $this->orders, 'agreed' => $this->agreed, 'waited' => $this->waited, 'did' => $this->did]) . "\n");
        }
        if ($first !== self::SEED || $days < 8) {
            return;
        }
        // Days that no longer do these prove less: another seed then
        foreach (['take', 'takeSilently', 'failsAtTheDoor', 'deliver', 'find', 'goOn', 'again', 'cancel', 'backOrLost', 'bringFound', 'transfer', 'paysIn', 'writeOff', 'daysLater', 'cashGoesAstray', 'foundAndTakenAgain',
            'lost_then_delivered: cash_kept', 'lost_then_delivered: dismiss', 'not_assigned: mark_delivered', 'too_old: mark_delivered', 'order_canceled: cash_kept', 'order_canceled: cash_returned'] as $action) {
            $this->assertGreaterThan(0, $this->did[$action] ?? 0, $action);
        }
    }
}
