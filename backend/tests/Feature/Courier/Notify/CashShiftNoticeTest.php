<?php

namespace Tests\Feature\Courier\Notify;

use App\Domain\Courier\Notify\CashAsks;
use App\Jobs\ReviewCashNotices;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Courier\Till\TillFixtures;
use Tests\TestCase;

/**
 * Phase 7, K2-FN: a notice says "Kassa ochiq" while a till is open and has its button while none is. The till itself neither
 * waits for that nor fails because of it.
 */
class CashShiftNoticeTest extends TestCase
{
    use CashNoticeFixtures, TillFixtures {
        TillFixtures::setUpLifecycleStore insteadof CashNoticeFixtures;
    }
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpNotices();
        $this->setUpPosBilling();
    }

    public function test_the_notices_follow_a_till_that_opens_and_closes(): void
    {
        $delivery = $this->refusedPickup();
        $this->assertNotNull($this->buttonOf($delivery));
        $this->shift = $this->openShift('100000');
        $this->assertStringContainsString('Kassa ochiq: pulni kassada qabul qiling.', $this->says($delivery));
        $this->assertNull($this->buttonOf($delivery));

        $this->closeTill($this->shift)->assertOk();
        $this->assertStringContainsString('Pulni sanab oling, keyin tugmani bosing.', $this->says($delivery));
        $this->assertSame('success', $this->press($this->manager, $this->buttonOf($delivery)));
        $this->assertCount(1, array_filter($this->telegram('sendMessage'), fn (array $call) => str_contains((string) $call['text'], "Kuryer pul to'lashi kerak")), 'edited, not sent again');
    }

    public function test_it_is_left_to_the_queue_after_the_commit(): void
    {
        $this->refusedPickup();
        Queue::fake([ReviewCashNotices::class]);
        try {
            DB::transaction(function () {
                $this->openShift('100000');
                Queue::assertNothingPushed();
                throw new \RuntimeException('undone');
            });
        } catch (\RuntimeException) {
        }
        Queue::assertNothingPushed();
        $shift = $this->openShift('100000');
        Queue::assertPushed(ReviewCashNotices::class, 1);
        // Money put into the drawer by hand changes nothing here
        $this->pos('POST', "/shifts/{$shift->uuid}/cash-movements", ['type' => 'cash_in', 'category' => 'other', 'amount' => '1000', 'note' => 'Mayda'])->assertSuccessful();
        Queue::assertPushed(ReviewCashNotices::class, 1);
        $this->closeTill($shift)->assertOk();
        Queue::assertPushed(ReviewCashNotices::class, 2);
    }

    public function test_a_queue_that_is_down_and_notices_that_break_stop_no_till(): void
    {
        $this->refusedPickup();
        config(['queue.connections.down' => ['driver' => 'nobody'], 'queue.default' => 'down']);
        $shift = $this->openShift('100000');
        $this->closeTill($shift)->assertOk();
        config(['queue.default' => 'sync']);
        $this->app->bind(CashAsks::class, fn () => throw new \LogicException('no notices today'));
        $shift = $this->openShift('100000');
        $this->closeTill($shift)->assertOk();
        $this->assertSame(['closed', 'closed'], PosShift::query()->orderBy('id')->get()->map(fn (PosShift $one) => $one->status->value)->all());
    }

    public function test_a_store_without_the_app_pays_one_small_read(): void
    {
        $this->courierApp(false);
        Queue::fake([ReviewCashNotices::class]);
        $read = [];
        DB::listen(function ($query) use (&$read) {
            // The report's own question about `self_delivery` (ShiftReport) is not the couriers' cash
            if (preg_match('/"(features|courier_\w+|deliveries|telegram_\w+)"/', $query->sql, $match) === 1 && !in_array('self_delivery', $query->bindings, true)) {
                $read[] = $match[1];
            }
        });
        $this->app->forgetScopedInstances();
        $shift = $this->openShift('100000');
        $this->assertSame(['features'], $read);
        $read = [];
        $this->app->forgetScopedInstances();
        $this->closeTill($shift)->assertOk();
        $this->assertSame(['features'], $read);
        Queue::assertNothingPushed();
    }

    private function closeTill(PosShift $shift): TestResponse
    {
        return $this->pos('POST', "/shifts/{$shift->uuid}/close", ['counted_breakdown' => ['100000' => 1]]);
    }
}
