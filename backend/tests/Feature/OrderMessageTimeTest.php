<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\CheckUnacceptedAssignmentsJob;
use App\Jobs\SendOrderReport;
use App\Models\OrderAssignment;
use App\Services\Notifications\TelegramNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** L road 1, finding 5: every time in an order's message is the store's own, never the server's UTC (5 hours behind). */
class OrderMessageTimeTest extends TestCase
{
    use RefreshDatabase;
    use OrderChatFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChats();
        $this->travelTo('2026-12-29 21:05:00'); // 02:05 on the 30th in Tashkent
    }

    public function test_the_card_shows_the_stores_time(): void
    {
        app(TelegramNotificationService::class)->sendOrderCreated($this->makeOrder(OrderStatus::NEW)->fresh());
        $this->assertStringContainsString('⏰ 02:05', $this->lastIn(self::MANAGER_CHAT)['text']);

        $this->store->forceFill(['timezone' => 'Europe/Moscow'])->save();
        app(TelegramNotificationService::class)->sendOrderCreated($this->makeOrder(OrderStatus::NEW)->fresh());
        $this->assertStringContainsString('⏰ 00:05', $this->lastIn(self::MANAGER_CHAT)['text']);
        $done = app(TelegramNotificationService::class)->finishedCourierMessage($this->makeOrder(OrderStatus::DELIVERED)->fresh());
        $this->assertStringContainsString('⏰ 30.12.2026 00:05', (string) $done);
    }

    public function test_the_card_names_who_did_the_last_thing_in_uzbek(): void
    {
        [$text] = app(TelegramNotificationService::class)->buildMessageAndKeyboard($this->makeOrder(OrderStatus::ACCEPTED)->fresh(), 'Dilnoza Karimova');
        $this->assertStringContainsString('👤 *Oxirgi amal:* Dilnoza Karimova', $text);
        $this->assertStringNotContainsString('Last Action', $text);
    }

    public function test_the_late_courier_warning_shows_the_stores_time_and_day(): void
    {
        $order = $this->makeOrder(OrderStatus::COURIER_ASSIGNED, ['courier_id' => $this->courier->id]);
        OrderAssignment::create(['order_id' => $order->id, 'courier_id' => $this->courier->id, 'assigned_branch_id' => $this->branch->id, 'assigned_by' => $this->manager->id, 'assigned_at' => now()]);
        $this->travel(16)->minutes();
        dispatch_sync(new CheckUnacceptedAssignmentsJob);
        $this->assertStringContainsString('Biriktirilgan vaqt: 02:05 (30.12)', $this->lastIn(self::MANAGER_CHAT)['text']);
    }

    public function test_the_report_file_shows_the_stores_time(): void
    {
        $this->makeOrder(OrderStatus::DELIVERED, ['short_code' => 'NIGHT1']);
        $body = '';
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (Request $request) use (&$body) {
            $body = $request->body();

            return Http::response(['ok' => true, 'result' => true]);
        });
        dispatch_sync(new SendOrderReport($this->store->id, null, 'today', null, null, '5001', now()->addMinute()->toImmutable()));
        $this->assertStringContainsString('#NIGHT1,"2026-12-30 02:05"', $body);
    }
}
