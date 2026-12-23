<?php

namespace Tests\Feature\PosOwnerReports;

use App\Domain\Pos\Reports\OwnerDailyReports;
use App\Domain\Pos\Stock\Control\StockCounts;
use App\Domain\Pos\Stock\Control\StockNote;
use App\Domain\Pos\Stock\Control\StockThresholds;
use App\Domain\Pos\Stock\Control\StockWriteoffs;
use App\Enums\UserRole;
use App\Jobs\SendOwnerDailyReport;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\OrderItemCost;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Stock\Sweep\StockSweepFixtures;
use Tests\TestCase;

/**
 * A3 (F2, design D8 and 3.7): the stock message of the nightly Telegram report — what is low, how many counts wait
 * for approval, how many write-offs the day had. On unless the owner switched it off (include_low_stock); it goes to
 * the report's own chats (the owners in private, or the store's group) and carries NO so'm for anybody; sent once,
 * only after a report that was sent, and it never decides the run's state.
 */
class StockNoteTest extends TestCase
{
    use RefreshDatabase;
    use StockSweepFixtures;

    /** Monday; local time is UTC+5 */
    private const DAY = '2026-12-14';

    private const GROUP = '-1001234567';

    /** @var list<array{chat: string, text: string}> */
    private array $sent = [];

    private Ingredient $oil;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.telegram.bot_token' => '123456:fake-token']);
        // Go'sht 100 000 so'm/kg, bulochka 2 000 so'm/dona. The clock: the 14th, 12:00 UTC (17:00 local)
        $this->setUpCostedMenu();
        $this->oil = $this->ingredient("Paxta yog'i", 'l', '18000');
        $this->telegram();
    }

    /** @param  callable(Request): (\GuzzleHttp\Promise\PromiseInterface|null)|null  $answer */
    private function telegram(?callable $answer = null): void
    {
        $this->sent = [];
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function (Request $request) use ($answer) {
            $this->sent[] = ['chat' => (string) $request['chat_id'], 'text' => (string) $request['text']];

            return ($answer !== null ? $answer($request) : null) ?? Http::response(['ok' => true, 'result' => ['message_id' => 1]]);
        });
    }

    /** @param  array<string, mixed>  $attributes */
    private function setting(array $attributes = [], ?Store $store = null): OwnerReportSetting
    {
        return OwnerReportSetting::updateOrCreate(['store_id' => ($store ?? $this->store)->id], $attributes + [
            'enabled' => true, 'send_time' => '23:30', 'recipients' => 'owners', 'per_branch' => false, 'next_due_at' => Carbon::parse(self::DAY . ' 18:30:00', 'UTC'),
        ]);
    }

    /** 23:30 local on the 14th has just passed: the dispatcher runs (the queue is sync: the reports go out). */
    private function dispatch(): void
    {
        $this->at(self::DAY . ' 18:30:00');
        app(OwnerDailyReports::class)->dispatchDue();
    }

    private function daySales(): void
    {
        $this->sold($this->shiftOn(self::DAY), [['Cheeseburger', '2', '100000', $this->variant->id], ['Choy', '3', '15000']], self::DAY . ' 08:00:00');
    }

    /** @param  list<array{0: Ingredient, 1: string}>  $minimums */
    private function thresholds(array $minimums, ?Branch $branch = null): void
    {
        app(StockThresholds::class)->set($branch ?? $this->branch, array_map(
            fn (array $row) => ['ingredient_id' => $row[0]->id, 'min_quantity' => $row[1], 'unit' => $row[0]->base_unit->value],
            $minimums,
        ), $this->owner);
    }

    private function writeOff(Ingredient $ingredient, string $quantity, ?Branch $branch = null): void
    {
        app(StockWriteoffs::class)->create($branch ?? $this->branch, [
            'reason' => 'spoiled', 'lines' => [['ingredient_id' => $ingredient->id, 'quantity' => $quantity, 'unit' => $ingredient->base_unit->value]],
        ], (string) Str::uuid(), $this->owner);
    }

    private function submittedCount(?Branch $branch = null): void
    {
        $counts = app(StockCounts::class);
        $count = $counts->open($branch ?? $this->branch, null, (string) Str::uuid(), $this->manager)['count'];
        $counts->setLines($count, [['ingredient_id' => $this->meat->id, 'quantity' => '3', 'unit' => 'kg']], $this->manager);
        $counts->submit($count->refresh(), $this->manager);
    }

    /**
     * The fixture of the design's example: the meat at 3.5 kg under a threshold of 5, the oil at -1.2 l under 3, the
     * buns well above theirs; one count waiting; three write-offs today.
     */
    private function stockToTalkAbout(): void
    {
        $this->at(self::DAY . ' 06:00:00');
        $this->stockIn($this->meat, '4', '360000');
        $this->stockIn($this->bun, '100', '200000');
        $this->thresholds([[$this->meat, '5'], [$this->oil, '3'], [$this->bun, '20']]);
        $this->writeOff($this->meat, '0.5');
        $this->writeOff($this->oil, '1.2');
        $this->writeOff($this->bun, '1');
        $this->submittedCount();
        $this->at(self::DAY . ' 12:00:00');
    }

    /** @return list<array{chat: string, text: string}> */
    private function stockMessages(): array
    {
        return array_values(array_filter($this->sent, fn (array $message) => str_starts_with($message['text'], '📦 Ombor')));
    }

    private function assertNoMoney(string $text): void
    {
        $this->assertDoesNotMatchRegularExpression("/so['’ʻ`]?m/iu", $text, 'the stock message never names so\'m');
        $this->assertDoesNotMatchRegularExpression('/unit_cost|amount|avg_cost|narx|tannarx|summa/iu', $text);
        // No figure of the fixture's money: 90 000 (the average), 360 000, 18 000, 100 000, 2 000
        $this->assertDoesNotMatchRegularExpression('/\d[\d\x{00A0} ]*000/u', $text);
    }

    private function api(User $user, string $method, array $data = [], string $path = ''): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum')->json($method, '/api/v1/owner/reports/daily-settings' . $path, $data);
    }

    public function test_it_follows_the_report_to_the_owners_private_chats_once_and_names_no_money(): void
    {
        $coOwner = $this->makeStaff(UserRole::OWNER);
        $this->daySales();
        $this->stockToTalkAbout();
        // The default: no row says otherwise, the message is on
        $this->setting();

        $this->dispatch();

        $owners = [(string) $this->owner->telegram_id, (string) $coOwner->telegram_id];
        $stock = $this->stockMessages();
        $this->assertEqualsCanonicalizing($owners, array_column($stock, 'chat'));
        $this->assertSame(
            "📦 Ombor — {$this->branch->name}\n"
            . "Kam qoldi (hisobot vaqtidagi holat):\n"
            . "• Paxta yog'i: −1,2 l (chegara 3 l) — minusda\n"
            . "• Go'sht: 3,2 kg (chegara 5 kg)\n"
            . "Tasdiq kutayotgan sanoq: 1 ta\n"
            . 'Bugun hisobdan chiqarildi: 3 ta yozuv',
            $stock[0]['text'],
        );
        $this->assertSame($stock[0]['text'], $stock[1]['text']);
        foreach ($stock as $message) {
            $this->assertNoMoney($message['text']);
        }
        // The report first, to the same chats; nobody else hears of the stock
        $this->assertCount(4, $this->sent);
        $this->assertStringStartsWith('Kunlik hisobot — ', $this->sent[0]['text']);
        $this->assertEqualsCanonicalizing($owners, array_values(array_unique(array_column($this->sent, 'chat'))));
        $run = OwnerReportRun::where('store_id', $this->store->id)->sole();
        $this->assertSame(OwnerReportRun::SENT, $run->status);
        $this->assertCount(2, $run->totals['delivered']['stock']);
        $this->assertCount(2, $run->totals['delivered']['daily']);

        // The same job delivered again sends nothing
        $this->sent = [];
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, self::DAY, $run->id));
        $this->assertSame([], $this->sent);
    }

    public function test_the_evening_sales_are_deducted_before_the_low_list_is_read(): void
    {
        // 4 kg in stock, a threshold of 3.9: only the day's burgers (2 x 150 g), not swept yet, bring it under
        $this->at(self::DAY . ' 06:00:00');
        $this->stockIn($this->meat, '4', '360000');
        $this->thresholds([[$this->meat, '3.9']]);
        $this->at(self::DAY . ' 12:00:00');
        $this->daySales();
        $this->setting();
        $this->assertSame(0, OrderItemCost::count());

        $this->dispatch();

        $this->assertStringContainsString("• Go'sht: 3,7 kg (chegara 3,9 kg)", $this->stockMessages()[0]['text']);
    }

    public function test_it_goes_to_the_stores_group_when_the_report_does(): void
    {
        $this->store->forceFill(['telegram_admin_chat_id' => self::GROUP])->save();
        $this->daySales();
        $this->stockToTalkAbout();
        $this->setting(['recipients' => 'store_chat']);

        $this->dispatch();

        $this->assertSame([self::GROUP, self::GROUP], array_column($this->sent, 'chat'));
        $this->assertStringStartsWith('Kunlik hisobot — ', $this->sent[0]['text']);
        $this->assertStringStartsWith('📦 Ombor — ', $this->sent[1]['text']);
        // The group reads it: all the more no money
        $this->assertNoMoney($this->sent[1]['text']);
    }

    /**
     * Security review S1: the floor reads the group, and a count is blind. The group is told which ingredients are
     * low and their thresholds, by name; never what is held (no quantity, no "minusda", no order of urgency).
     */
    public function test_the_stores_group_is_told_names_and_thresholds_but_never_what_is_held(): void
    {
        $this->store->forceFill(['telegram_admin_chat_id' => self::GROUP])->save();
        $this->daySales();
        $this->stockToTalkAbout();
        $this->setting(['recipients' => 'store_chat']);

        $this->dispatch();

        $stock = $this->stockMessages();
        $this->assertSame([self::GROUP], array_column($stock, 'chat'));
        $this->assertSame(
            "📦 Ombor — {$this->branch->name}\n"
            . "Kam qoldi:\n"
            . "• Go'sht (chegara 5 kg)\n"
            . "• Paxta yog'i (chegara 3 l)\n"
            . "Tasdiq kutayotgan sanoq: 1 ta\n"
            . 'Bugun hisobdan chiqarildi: 3 ta yozuv',
            $stock[0]['text'],
        );
        foreach (['3,2', '1,2', '−', 'minusda', 'holat'] as $held) {
            $this->assertStringNotContainsString($held, $stock[0]['text']);
        }

        // The same evening to the owners in private: the quantities are there
        $this->setting(['recipients' => 'owners']);
        OwnerReportRun::query()->delete();
        $this->telegram();
        $this->dispatch();
        $private = $this->stockMessages();
        $this->assertSame([(string) $this->owner->telegram_id], array_column($private, 'chat'));
        $this->assertStringContainsString("• Paxta yog'i: −1,2 l (chegara 3 l) — minusda\n• Go'sht: 3,2 kg (chegara 5 kg)", $private[0]['text']);

        // A group id that got onto an owner's row is a group all the same
        $this->owner->forceFill(['telegram_id' => '-100777'])->save();
        OwnerReportRun::query()->delete();
        $this->telegram();
        $this->dispatch();
        foreach ($this->stockMessages() as $message) {
            $this->assertStringNotContainsString('3,2', $message['text'], $message['chat']);
        }
    }

    public function test_switched_off_or_with_nothing_to_say_no_message_is_sent(): void
    {
        $this->daySales();
        // Nothing to say: no threshold, no count, no write-off (and a threshold that is not reached says nothing)
        $this->at(self::DAY . ' 06:00:00');
        $this->stockIn($this->meat, '50', '4500000');
        $this->thresholds([[$this->meat, '5']]);
        $this->at(self::DAY . ' 12:00:00');
        $setting = $this->setting();
        $this->assertNull(app(OwnerDailyReports::class)->stockNote($this->store, $setting, self::DAY));
        $this->dispatch();
        $this->assertCount(1, $this->sent);
        $this->assertSame([], $this->stockMessages());
        $this->assertArrayNotHasKey('stock', OwnerReportRun::where('store_id', $this->store->id)->sole()->totals['delivered']);

        // Something to say, but the owner switched it off: nothing is even read
        OwnerReportRun::query()->delete();
        $this->telegram();
        $this->at(self::DAY . ' 12:00:00');
        $this->writeOff($this->meat, '48');
        $this->assertNotNull(app(OwnerDailyReports::class)->stockNote($this->store, $this->setting(['include_low_stock' => true]), self::DAY));
        $off = $this->setting(['include_low_stock' => false, 'next_due_at' => Carbon::parse(self::DAY . ' 18:30:00', 'UTC')]);
        $this->assertNull(app(OwnerDailyReports::class)->stockNote($this->store, $off, self::DAY));
        $this->dispatch();
        $this->assertCount(1, $this->sent);
        $this->assertSame([], $this->stockMessages());
    }

    public function test_each_branch_of_the_report_has_its_block_and_a_branch_left_out_has_none(): void
    {
        $second = $this->makeBranch($this->store, 'Yunusobod');
        $third = $this->makeBranch($this->store, 'Sergeli');
        $this->daySales();
        $this->at(self::DAY . ' 06:00:00');
        $this->thresholds([[$this->meat, '5']]);
        $this->thresholds([[$this->bun, '30']], $second);
        $this->writeOff($this->bun, '2', $second);
        $this->thresholds([[$this->oil, '9']], $third);
        $this->at(self::DAY . ' 12:00:00');
        $this->setting(['branch_ids' => [$this->branch->id, $second->id]]);

        $this->dispatch();

        $stock = $this->stockMessages();
        $this->assertCount(1, $stock);
        $this->assertSame(
            "📦 Ombor — {$this->branch->name}\n"
            . "Kam qoldi (hisobot vaqtidagi holat):\n"
            // The day's two burgers left a store room nobody stocked: 2 x 150 g under zero
            . "• Go'sht: −0,3 kg (chegara 5 kg) — minusda\n"
            . "\n"
            . "📦 Ombor — Yunusobod\n"
            . "Kam qoldi (hisobot vaqtidagi holat):\n"
            . "• Bulochka: −2 dona (chegara 30 dona) — minusda\n"
            . 'Bugun hisobdan chiqarildi: 1 ta yozuv',
            $stock[0]['text'],
        );
        $this->assertStringNotContainsString('Sergeli', $stock[0]['text']);
        $this->assertStringNotContainsString("Paxta yog'i", $stock[0]['text']);
    }

    public function test_at_most_fifteen_low_lines_a_branch_then_the_rest_is_counted(): void
    {
        $this->daySales();
        $this->at(self::DAY . ' 06:00:00');
        $minimums = [];
        foreach (range(1, 18) as $n) {
            $minimums[] = [$this->ingredient(sprintf('Masalliq %02d', $n), 'kg'), '2'];
        }
        $this->thresholds($minimums);
        $this->at(self::DAY . ' 12:00:00');
        $this->setting();

        $this->dispatch();

        $text = $this->stockMessages()[0]['text'];
        $this->assertSame(StockNote::MAX_LINES, substr_count($text, '• '));
        $this->assertStringContainsString("• Masalliq 15: 0 kg (chegara 2 kg)\n… va yana 3 ta", $text);
        $this->assertStringNotContainsString('Masalliq 16', $text);
        $this->assertLessThan(4096, mb_strlen($text));
    }

    public function test_a_refusal_an_outage_or_a_failed_build_never_changes_the_runs_state(): void
    {
        $this->daySales();
        $this->stockToTalkAbout();
        $this->setting();

        // Telegram takes the report and refuses the stock message: the run is `sent`, nothing is kept as an error
        $this->telegram(fn (Request $request) => str_starts_with((string) $request['text'], '📦')
            ? Http::response(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: message is too long'], 400) : null);
        $this->dispatch();
        $this->assertCount(2, $this->sent);
        $run = OwnerReportRun::where('store_id', $this->store->id)->sole();
        $this->assertSame([OwnerReportRun::SENT, null], [$run->status, $run->error]);
        $this->assertNull(OwnerReportSetting::where('store_id', $this->store->id)->sole()->last_error);
        $this->assertArrayNotHasKey('stock', $run->totals['delivered']);

        // The message cannot even be built: the report goes out as ever
        OwnerReportRun::query()->delete();
        OwnerReportSetting::where('store_id', $this->store->id)->update(['next_due_at' => Carbon::parse(self::DAY . ' 18:30:00', 'UTC')]);
        $this->telegram();
        $this->app->bind(StockNote::class, fn () => throw new \RuntimeException('the stock note is down'));
        $this->dispatch();
        $this->assertCount(1, $this->sent);
        $this->assertStringStartsWith('Kunlik hisobot — ', $this->sent[0]['text']);
        $this->assertSame(OwnerReportRun::SENT, OwnerReportRun::where('store_id', $this->store->id)->sole()->status);
    }

    public function test_no_report_no_stock_message_and_a_correction_carries_none(): void
    {
        // Two days without a sale: the report is skipped, and so is the stock message
        $this->stockToTalkAbout();
        $this->setting();
        $this->dispatch();
        $this->assertSame([], $this->sent);
        $this->assertSame(OwnerReportRun::SKIPPED_EMPTY, OwnerReportRun::where('store_id', $this->store->id)->sole()->status);

        // A correction of a sent report is about the takings only
        OwnerReportRun::query()->delete();
        OwnerReportSetting::where('store_id', $this->store->id)->update(['next_due_at' => Carbon::parse(self::DAY . ' 18:30:00', 'UTC')]);
        $this->daySales();
        $this->dispatch();
        $run = OwnerReportRun::where('store_id', $this->store->id)->sole();
        $this->assertCount(1, $this->stockMessages());
        $this->telegram();
        $this->sold($this->shiftOn(self::DAY, null, self::DAY . ' 04:00:00'), [['Cheeseburger', '1', '50000', $this->variant->id]], self::DAY . ' 09:00:00');
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::CORRECTION, $this->store->id, self::DAY, $run->id));
        $this->assertSame([], $this->stockMessages());
    }

    public function test_a_test_send_carries_it_too_and_writes_no_run(): void
    {
        $this->daySales();
        $this->stockToTalkAbout();

        $this->api($this->owner, 'POST', ['date' => self::DAY], '/test')->assertOk();

        $this->assertCount(2, $this->sent);
        $this->assertStringStartsWith('📦 Ombor — ', $this->sent[1]['text']);
        $this->assertNoMoney($this->sent[1]['text']);
        $this->assertSame(0, OwnerReportRun::count());
    }

    public function test_the_report_and_the_profit_message_say_exactly_what_they_said_without_it(): void
    {
        $this->daySales();
        $this->stockToTalkAbout();

        $this->setting(['include_profit' => true, 'include_low_stock' => false]);
        $this->dispatch();
        $without = $this->sent;
        $this->assertCount(2, $without);

        OwnerReportRun::query()->delete();
        $this->telegram();
        $this->setting(['include_profit' => true, 'include_low_stock' => true, 'next_due_at' => Carbon::parse(self::DAY . ' 18:30:00', 'UTC')]);
        $this->dispatch();

        $this->assertCount(3, $this->sent);
        // Report, profit, stock: the first two byte for byte what they were
        $this->assertSame($without, array_slice($this->sent, 0, 2));
        $this->assertStringStartsWith('Foyda — ', $this->sent[1]['text']);
        $this->assertStringStartsWith('📦 Ombor — ', $this->sent[2]['text']);
    }

    public function test_another_stores_stock_is_never_in_it(): void
    {
        $other = $this->makeStore('Other Store');
        $otherOwner = $this->makeStaff(UserRole::OWNER, null, $other);
        $otherBranch = $this->makeBranch($other, 'Their Branch');
        $flour = $this->ingredient('Un', 'kg', '8000', 'raw', $other);
        app(StockThresholds::class)->set($otherBranch, [['ingredient_id' => $flour->id, 'min_quantity' => '7', 'unit' => 'kg']], $otherOwner);
        $this->daySales();
        $this->stockToTalkAbout();
        $setting = $this->setting();
        $theirs = $this->setting([], $other);

        $mine = app(OwnerDailyReports::class)->stockNote($this->store, $setting, self::DAY);
        $their = app(OwnerDailyReports::class)->stockNote($other, $theirs, self::DAY);

        $this->assertStringNotContainsString('Un:', (string) $mine);
        $this->assertStringNotContainsString('Their Branch', (string) $mine);
        $this->assertSame("📦 Ombor — Their Branch\nKam qoldi (hisobot vaqtidagi holat):\n• Un: 0 kg (chegara 7 kg)", $their);
    }

    public function test_a_report_about_an_earlier_day_names_the_day_of_its_write_offs(): void
    {
        $this->at('2026-12-13 08:00:00');
        $this->writeOff($this->meat, '1');
        $this->at(self::DAY . ' 12:00:00');
        $this->writeOff($this->meat, '1');
        $this->writeOff($this->meat, '1');

        $note = app(StockNote::class);
        $this->assertSame("📦 Ombor — {$this->branch->name}\n13.12.2026 kuni hisobdan chiqarildi: 1 ta yozuv", $note->text($this->store, [$this->branch], '2026-12-13'));
        $this->assertSame("📦 Ombor — {$this->branch->name}\nBugun hisobdan chiqarildi: 2 ta yozuv", $note->text($this->store, [$this->branch], self::DAY));
    }

    public function test_the_setting_is_on_by_default_read_changed_and_audited_with_the_others(): void
    {
        $valid = ['enabled' => true, 'send_time' => '23:30', 'recipients' => 'owners'];

        // No row yet: on. A row written by reports:ensure-settings is on too (the column's default)
        $this->assertTrue($this->api($this->owner, 'GET')->assertOk()->json('data.include_low_stock'));
        $other = $this->makeStore('Yangi');
        app(OwnerDailyReports::class)->ensureSettings();
        $this->assertTrue(OwnerReportSetting::where('store_id', $other->id)->sole()->include_low_stock);

        // Absent or null: kept as it is (an older panel saving the form does not switch it off)
        $this->api($this->owner, 'PUT', $valid)->assertOk()->assertJsonPath('data.include_low_stock', true);
        $this->api($this->owner, 'PUT', $valid + ['include_low_stock' => null])->assertOk()->assertJsonPath('data.include_low_stock', true);

        // Switched off: audited, before and after. It names no money, so it needs no costs permission
        $count = AuditLog::where('action', 'reports.daily_settings.updated')->count();
        $this->api($this->owner, 'PUT', $valid + ['include_low_stock' => false])->assertOk()->assertJsonPath('data.include_low_stock', false);
        $this->assertSame($count + 1, AuditLog::where('action', 'reports.daily_settings.updated')->count());
        $audit = AuditLog::where('action', 'reports.daily_settings.updated')->orderByDesc('id')->first();
        $this->assertSame([$this->owner->id, $this->store->id], [$audit->user_id, $audit->store_id]);
        $this->assertSame(['include_low_stock' => true], $audit->before);
        $this->assertSame(['include_low_stock' => false], $audit->after);
        $this->assertFalse($this->api($this->owner, 'GET')->assertOk()->json('data.include_low_stock'));
        // Absent: it stays off; the profit switch is untouched by it
        $this->api($this->owner, 'PUT', $valid)->assertOk()->assertJsonPath('data.include_low_stock', false)->assertJsonPath('data.include_profit', false);

        // And on again
        $this->api($this->owner, 'PUT', $valid + ['include_low_stock' => true])->assertOk()->assertJsonPath('data.include_low_stock', true);
        $audit = AuditLog::where('action', 'reports.daily_settings.updated')->orderByDesc('id')->first();
        $this->assertSame([['include_low_stock' => false], ['include_low_stock' => true]], [$audit->before, $audit->after]);

        $this->api($this->owner, 'PUT', $valid + ['include_low_stock' => 'ha'])->assertStatus(422);
        // The settings stay the owner's
        $this->api($this->cashier, 'PUT', $valid + ['include_low_stock' => false])->assertForbidden();
    }
}
