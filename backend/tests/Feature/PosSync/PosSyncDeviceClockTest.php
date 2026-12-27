<?php

namespace Tests\Feature\PosSync;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Audit F9 (review, minor 2): a till that goes by the server's time it learned (TillClock) sends `sent_at` and its
 * operations on that time, so the batch's own skew reads zero. The tablet's clock is still wrong, and the panel must
 * keep saying so: the batch says what the till added to its device clock (`clock_offset_seconds`: `sent_at` minus the
 * tablet's clock), and the device row keeps the tablet's real difference to the server.
 */
class PosSyncDeviceClockTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
    }

    public function test_the_tablets_real_skew_is_kept_when_the_till_compensates_it(): void
    {
        // The tablet is 5 hours ahead; the till took the 5 hours off (sent_at and the operation are on the server's time)
        $order = (string) Str::uuid();
        $response = $this->sync([
            $this->op('order.open', ['order' => $order, 'local_number' => 'K1-001', 'channel' => 'pos_takeaway', 'items' => [$this->line($this->tea, '1')], 'menu_taken_at' => now()->subHour()->toJSON()], null, 30),
        ], ['clock_offset_seconds' => -18000])->assertOk();

        // The times are not touched (the batch itself has no skew) ...
        $response->assertJsonPath('data.clock_skew_seconds', 0);
        $this->assertEqualsWithDelta(now()->subMinutes(30)->getTimestamp(), Order::where('external_id', $order)->firstOrFail()->offline_created_at->getTimestamp(), 2);
        // ... and the tablet's clock is reported as it is
        $response->assertJsonPath('data.clock_warning', true);
        $response->assertJsonPath('data.device.clock_skew_seconds', -18000);
        $this->assertSame(-18000, (int) $this->till['device']->refresh()->sync_clock_skew_seconds);
    }

    public function test_a_till_without_the_field_reports_as_before(): void
    {
        $response = $this->sync([], ['sent_at' => now()->addHours(2)->toJSON()])->assertOk();
        $response->assertJsonPath('data.clock_skew_seconds', -7200);
        $response->assertJsonPath('data.clock_warning', true);
        $this->assertSame(-7200, (int) $this->till['device']->refresh()->sync_clock_skew_seconds);

        // A tablet that is right, a till that adds nothing
        $response = $this->sync([], ['clock_offset_seconds' => 0])->assertOk();
        $response->assertJsonPath('data.clock_warning', false);
        $this->assertSame(0, (int) $this->till['device']->refresh()->sync_clock_skew_seconds);
    }

    public function test_a_wrong_offset_is_a_validation_error(): void
    {
        $this->sync([], ['clock_offset_seconds' => 'soon'])->assertStatus(422);
    }
}
