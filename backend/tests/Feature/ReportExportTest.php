<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\SendOrderReport;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Report exports are heavy worker jobs: they run on a queue of their own, are rate limited, cover a bounded period
 * and are written a chunk of orders at a time.
 */
class ReportExportTest extends TestCase
{
    use RefreshDatabase;
    use OrderLifecycleFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.telegram.bot_token' => '123456:report-token']);
        $this->setUpLifecycleStore();
        $this->owner->update(['telegram_id' => '5003']);
    }

    private function export(array $payload)
    {
        return $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/reports/export', $payload);
    }

    public function test_reports_go_to_their_own_queue(): void
    {
        Queue::fake([SendOrderReport::class]);

        $this->export(['timeframe' => 'weekly'])->assertOk();

        Queue::assertPushedOn('reports', SendOrderReport::class);
    }

    public function test_a_custom_period_needs_both_dates_in_order_and_at_most_93_days(): void
    {
        Queue::fake([SendOrderReport::class]);

        $this->export(['timeframe' => 'custom'])->assertStatus(422)
            ->assertJsonPath('errors.start_date.0', 'Hisobot davrining boshlanish sanasini kiriting.')
            ->assertJsonPath('errors.end_date.0', 'Hisobot davrining tugash sanasini kiriting.');
        $this->export(['timeframe' => 'custom', 'start_date' => '2026-07-01', 'end_date' => '2026-06-30'])->assertStatus(422)
            ->assertJsonPath('errors.end_date.0', "Tugash sanasi boshlanish sanasidan oldin bo'lishi mumkin emas.");
        $this->export(['timeframe' => 'custom', 'start_date' => '2026-07-01', 'end_date' => '2026-10-02'])->assertStatus(422)
            ->assertJsonPath('errors.end_date.0', "Hisobot davri ko'pi bilan 93 kun bo'lishi mumkin.");
        Queue::assertNothingPushed();
        $this->travel(61)->seconds(); // past the per-minute limit

        // 1 July to 1 October: 93 days, both ends included
        $this->export(['timeframe' => 'custom', 'start_date' => '2026-07-01', 'end_date' => '2026-10-01'])->assertOk();
        Queue::assertPushed(SendOrderReport::class, fn (SendOrderReport $job) => $job->startDate === '2026-07-01' && $job->endDate === '2026-10-01');
    }

    public function test_exports_are_limited_to_3_a_minute_and_20_a_day_per_user(): void
    {
        Queue::fake([SendOrderReport::class]);

        foreach (range(1, 3) as $_) {
            $this->export(['timeframe' => 'today'])->assertOk();
        }
        $this->export(['timeframe' => 'today'])->assertStatus(429);
        // Another user has a bucket of their own
        $this->actingAs($this->manager, 'sanctum')->postJson('/api/v1/reports/export', ['timeframe' => 'today'])->assertOk();

        for ($sent = 3; $sent < 20; $sent++) {
            if ($sent % 3 === 0) {
                $this->travel(61)->seconds();
            }
            $this->export(['timeframe' => 'today'])->assertOk();
        }
        $this->travel(61)->seconds();
        $this->export(['timeframe' => 'today'])->assertStatus(429);
        Queue::assertPushed(SendOrderReport::class, 21);
    }

    public function test_the_report_is_written_a_chunk_of_orders_at_a_time_and_covers_exactly_the_period(): void
    {
        $sent = null;
        Http::fake(function (HttpRequest $request) use (&$sent) {
            $sent = $request->body();

            return Http::response(['ok' => true, 'result' => true]);
        });

        $orders = collect(range(1, 450))->map(fn (int $i) => $this->makeOrder(
            $i % 3 === 0 ? OrderStatus::CANCELED : OrderStatus::DELIVERED,
            ['total_price' => 10000 + $i, 'short_code' => "R{$i}"]
        ));
        $old = $this->makeOrder(OrderStatus::DELIVERED, ['short_code' => 'OLD1']);
        DB::table('orders')->where('id', $old->id)->update(['updated_at' => now()->subDays(40)]);

        $chunks = 0;
        DB::listen(function ($query) use (&$chunks) {
            if (str_contains($query->sql, 'from "orders"') && str_contains($query->sql, 'limit 200')) {
                $chunks++;
            }
        });

        $this->export(['timeframe' => 'monthly'])->assertOk();

        $this->assertSame(3, $chunks, '450 orders in chunks of 200');
        foreach ($orders as $order) {
            $this->assertStringContainsString("#{$order->short_code}", $sent);
        }
        $this->assertStringNotContainsString('#OLD1', $sent);
        // Newest first
        $this->assertLessThan(strpos($sent, "#{$orders->first()->short_code},"), strpos($sent, "#{$orders->last()->short_code},"));

        $delivered = $orders->filter(fn (Order $order) => $order->status === OrderStatus::DELIVERED);
        $revenue = number_format($delivered->sum(fn (Order $order) => (float) $order->total_price), 0, '.', ' ');
        $this->assertStringContainsString("Jami tushum:* {$revenue} UZS", $sent);
        $this->assertStringContainsString("Muvaffaqiyatli:* {$delivered->count()} ta", $sent);
        $this->assertStringContainsString('Bekor qilingan:* 150 ta', $sent);
    }

    public function test_today_and_a_custom_period_are_the_stores_local_days(): void
    {
        $reports = app(\App\Services\Order\OrderReportService::class);
        $at = function (string $local): Order {
            $order = $this->makeOrder(OrderStatus::DELIVERED);
            DB::table('orders')->where('id', $order->id)->update(['updated_at' => \Illuminate\Support\Carbon::parse($local, 'Asia/Tashkent')->utc()]);

            return $order;
        };
        $late = $at('2026-11-17 23:30');   // 18:30 UTC
        $night = $at('2026-11-18 00:30');  // 19:30 UTC the 17th
        $morning = $at('2026-11-18 10:00');
        $ids = fn (string $timeframe, ?string $from, ?string $to, string $now) => $reports
            ->query($this->store->id, null, $timeframe, $from, $to, \Carbon\CarbonImmutable::parse($now, 'Asia/Tashkent'))
            ->orderBy('id')->pluck('id')->all();

        // 00:45 local (19:45 UTC, still the 17th in UTC): today is the 18th from local midnight, not the UTC 17th
        $this->assertSame([$night->id, $morning->id], $ids('today', null, null, '2026-11-18 00:45'));
        // 12:00 UTC: the same local day
        $this->assertSame([$night->id, $morning->id], $ids('today', null, null, '2026-11-18 17:00'));
        $this->assertSame([$late->id], $ids('custom', '2026-11-17', '2026-11-17', '2026-11-18 17:00'));
        $this->assertSame([$night->id, $morning->id], $ids('custom', '2026-11-18', '2026-11-18', '2026-11-18 17:00'));
    }

    /**
     * Sends the report as the given user and returns the multipart body Telegram got (the CSV plus the caption).
     */
    private function sentReportBody(\App\Models\User $user): string
    {
        $sent = '';
        Http::fake(function (HttpRequest $request) use (&$sent) {
            $sent = $request->body();

            return Http::response(['ok' => true, 'result' => true]);
        });

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/reports/export', ['timeframe' => 'today'])->assertOk();

        return $sent;
    }

    private function orderWithLine(string $productName): Order
    {
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['short_code' => 'PII' . Str::random(4)]);
        \App\Models\OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => null,
            'product_name' => $productName,
            'quantity' => 1,
            'unit_price' => 10000,
            'total_price' => 10000,
        ]);

        return $order;
    }

    public function test_a_report_to_the_store_group_has_no_customer_name_or_phone(): void
    {
        $this->owner->update(['telegram_id' => null]);
        $this->store->update(['telegram_admin_chat_id' => '-100777']);
        $this->orderWithLine('Cheeseburger');

        $sent = $this->sentReportBody($this->owner->refresh());

        $this->assertStringContainsString('-100777', $sent);
        $this->assertStringContainsString('#PII', $sent);
        $this->assertStringNotContainsString('Mijoz nomi', $sent);
        $this->assertStringNotContainsString('Telefon', $sent);
        $this->assertStringNotContainsString($this->customer->name, $sent);
        $this->assertStringNotContainsString($this->customer->phone, $sent);
    }

    public function test_a_report_to_the_owners_private_chat_keeps_the_customer_columns(): void
    {
        $this->orderWithLine('Cheeseburger');

        $sent = $this->sentReportBody($this->owner);

        $this->assertStringContainsString('Mijoz nomi', $sent);
        $this->assertStringContainsString($this->customer->name, $sent);
        $this->assertStringContainsString($this->customer->phone, $sent);
    }

    public function test_the_caption_says_csv_not_xlsx(): void
    {
        $sent = $this->sentReportBody($this->owner);

        $this->assertStringContainsString('CSV', $sent);
        $this->assertStringNotContainsString('XLSX', $sent);
    }

    public function test_a_line_without_a_category_is_not_guessed_into_burgers_or_drinks(): void
    {
        // Burgers exists as a category; the line has no variant, so no real category: it must land in no category column
        $this->orderWithLine('Coca Cola');
        $this->orderWithLine('Mystery dish');

        $sent = $this->sentReportBody($this->owner);

        $this->assertStringNotContainsString('Coca Cola', $sent);
        $this->assertStringNotContainsString('Mystery dish', $sent);
    }
}
