<?php

namespace Tests\Feature\DayStory;

use App\Domain\Pos\Reports\DayStory\DayStory;
use App\Domain\Pos\Reports\OwnerDailyReports;
use App\Domain\Pos\Shifts\ShiftStatus;
use App\Models\OrderItemCost;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "Kechagi kun" in the nightly Telegram messages: the profit message says why the profit changed; the report, which may go to
 * a group, only tells the takings, with the reasons when no profit message explains the day.
 */
class DayStoryMessagesTest extends TestCase
{
    use RefreshDatabase;
    use DayStoryFixtures;

    private const GROUP = '-1001234567';

    /** @var array<string, list<string>> texts by chat */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.telegram.bot_token' => '123456:fake-token']);
        $this->setUpCostedMenu();
        $this->store->forceFill(['telegram_admin_chat_id' => self::GROUP])->save();
        Http::fake(function (Request $request) {
            $this->sent[(string) $request['chat_id']][] = (string) $request['text'];

            return Http::response(['ok' => true, 'result' => ['message_id' => 1]]);
        });

        $this->burgers(self::BASE, ['12:00' => 20]);
        $this->at('2026-12-24 07:00:00');
        $this->sweep();
        $this->at('2026-12-29 07:00:00');
        $this->burgers(self::DAY, ['12:00' => 10]);
    }

    /** 23:30 local on the 30th has just passed. @param  array<string, mixed>  $setting */
    private function send(array $setting = []): void
    {
        OwnerReportSetting::updateOrCreate(['store_id' => $this->store->id], $setting + [
            'enabled' => true, 'send_time' => '23:30', 'recipients' => 'store_chat', 'per_branch' => false, 'include_low_stock' => false,
            'next_due_at' => Carbon::parse(self::DAY . ' 18:30:00', 'UTC'),
        ]);
        $this->at(self::DAY . ' 18:30:00');
        app(OwnerDailyReports::class)->dispatchDue();
    }

    public function test_the_profit_message_says_why_and_the_groups_report_only_how_much(): void
    {
        $this->send(['include_profit' => true]);

        $this->assertSame([
            "Foyda — 30.12.2026\n{$this->store->name}\nFoyda: 330 000 so'm\nO'tgan chorshanbadan 330 000 so'm kam\n\n"
            . "Nega kamaydi\nCheeseburger kamroq sotildi: −330 000\n\n"
            . "Tannarx ulushi 34 %\nTaomlar tannarxi va chegirma ayirilgan. Ish haqi, ijara va boshqa xarajatlar hisobga olinmagan.",
        ], $this->sent[(string) $this->owner->telegram_id]);

        $report = $this->sent[self::GROUP][0];
        $this->assertStringStartsWith("Kunlik hisobot — 30.12.2026, chorshanba\n", $report);
        $this->assertStringContainsString("Tushum: 500 000 so'm\n  taomlar tushumi o'tgan chorshanbadan 500 000 so'm kam\nCheklar: 1 ta", $report);
        foreach (['Nega', 'oyda', 'annarx', '330 000'] as $secret) {
            $this->assertStringNotContainsString($secret, $report);
        }
    }

    public function test_the_profit_message_says_what_was_given_back(): void
    {
        $this->refund(self::DAY, '50000');
        $this->send(['include_profit' => true]);

        $this->assertStringContainsString("Foyda: 330 000 so'm\nQaytarilgan pul ayirilmagan: 50 000 so'm\nO'tgan chorshanbadan", $this->sent[(string) $this->owner->telegram_id][0]);
    }

    public function test_when_dishes_without_a_recipe_moved_the_day_the_report_says_why_and_the_profit_message_does_not(): void
    {
        foreach ([self::BASE => 40, self::DAY => 10] as $date => $teas) {
            $this->bill(PosShift::where('business_date', $date)->firstOrFail(), [['Choy', (string) $teas, (string) ($teas * 5000)]], $this->utc($date, '13:00'));
        }
        $this->send(['include_profit' => true]);

        $this->assertStringNotContainsString('Nega', $this->sent[(string) $this->owner->telegram_id][0]);
        $this->assertStringContainsString("Nega kamaydi\nCheeseburger kamroq sotildi: −500 000\nChoy kamroq sotildi: −150 000\n", $this->sent[self::GROUP][0]);
    }

    public function test_without_a_profit_message_the_report_says_why_the_takings_changed(): void
    {
        $this->send();

        $this->assertSame([self::GROUP], array_map(strval(...), array_keys($this->sent)));
        $this->assertStringContainsString("so'm kam\nCheklar: 1 ta, o'rtacha chek 500 000 so'm\n\nNega kamaydi\nCheeseburger kamroq sotildi: −500 000\n\nNaqd 500 000\n", $this->sent[self::GROUP][0]);
    }

    public function test_a_profit_that_cannot_be_compared_leaves_the_reasons_to_the_report(): void
    {
        // Most of the base day's sales have no recipe: its profit is not known
        $this->bill(PosShift::where('business_date', self::BASE)->firstOrFail(), [['Choy', '500', '2500000']], $this->utc(self::BASE, '13:00'));
        $this->send(['include_profit' => true]);

        $this->assertStringContainsString("Foyda: 330 000 so'm\nTannarx ulushi", $this->sent[(string) $this->owner->telegram_id][0]);
        $this->assertStringContainsString("Nega kamaydi\nChoy kamroq sotildi: −2 500 000\nCheeseburger kamroq sotildi: −500 000\n", $this->sent[self::GROUP][0]);
    }

    public function test_a_day_that_is_not_over_is_compared_in_percent_as_before(): void
    {
        PosShift::where('business_date', self::DAY)->update(['status' => ShiftStatus::OPEN->value, 'closed_at' => null]);
        $this->send(['include_profit' => true]);

        $this->assertStringContainsString("Foyda: 330 000 so'm\nTannarx ulushi", $this->sent[(string) $this->owner->telegram_id][0]);
        $report = $this->sent[self::GROUP][0];
        $this->assertStringContainsString("  kechagiga nisbatan —, o'tgan chorshanbaga −50%\nCheklar", $report);
        $this->assertStringNotContainsString('Nega', $report);
    }

    public function test_a_story_that_fails_holds_no_message_up(): void
    {
        $this->app->bind(DayStory::class, fn () => throw new \RuntimeException('broken'));
        $this->send(['include_profit' => true]);

        $this->assertStringContainsString("Foyda: 330 000 so'm\nTannarx ulushi", $this->sent[(string) $this->owner->telegram_id][0]);
        $this->assertStringContainsString("o'tgan chorshanbaga −50%", $this->sent[self::GROUP][0]);
    }

    public function test_the_messages_do_not_wait_for_reasons_that_take_too_long(): void
    {
        // The story hangs in the database: its statement is ended, and what was read before and after it is not
        $this->app->bind(DayStory::class, function () {
            DB::select('select pg_sleep(30)');
            $this->fail('nobody ended it');
        });
        config(['reports.daily.reasons_seconds' => 1]);
        $started = microtime(true);
        $this->send(['include_profit' => true]);

        $this->assertLessThan(15, microtime(true) - $started);
        $this->assertStringContainsString("Foyda: 330 000 so'm\nTannarx ulushi", $this->sent[(string) $this->owner->telegram_id][0]);
        $this->assertStringContainsString("o'tgan chorshanbaga −50%", $this->sent[self::GROUP][0]);
        $this->assertSame(OwnerReportRun::SENT, OwnerReportRun::query()->firstOrFail()->status);
    }

    public function test_without_any_time_even_the_cost_sweep_is_left_out(): void
    {
        config(['reports.daily.reasons_seconds' => 0]);
        $costed = OrderItemCost::count();
        $this->send(['include_profit' => true]);

        $this->assertSame($costed, OrderItemCost::count());
        $this->assertStringContainsString("Tushum: 500 000 so'm", $this->sent[self::GROUP][0]);
    }

    public function test_a_profit_of_a_part_of_the_sales_is_an_estimate_and_says_of_which_part(): void
    {
        foreach ([self::BASE, self::DAY] as $date) {
            $this->bill(PosShift::where('business_date', $date)->firstOrFail(), [['Choy', '5', '100000']], $this->utc($date, '13:00'));
        }
        $this->send(['include_profit' => true]);

        $this->assertStringContainsString("Taxminiy foyda: 330 000 so'm\nTannarxi kiritilgan taomlar bo'yicha: sotuvning 83,3 %. Qolgan 100 000 so'mlik sotuv foydaga qo'shilmagan.\n"
            . "O'tgan chorshanbadan 330 000 so'm kam\n\nNega kamaydi\nCheeseburger kamroq sotildi: −330 000\n\nTannarx ulushi 34 %\nTaomlar", $this->sent[(string) $this->owner->telegram_id][0]);
    }

    public function test_a_message_per_branch_tells_that_branchs_day(): void
    {
        $this->burgers(self::BASE, ['12:00' => 2], $this->otherBranch->id);
        $this->burgers(self::DAY, ['12:00' => 12], $this->otherBranch->id);
        $this->send(['per_branch' => true]);

        $this->assertCount(2, $this->sent[self::GROUP]);
        $this->assertStringContainsString("Nega kamaydi\nCheeseburger kamroq sotildi: −500 000\n", $this->sent[self::GROUP][0]);
        $this->assertStringContainsString("Nega ko'paydi\nCheeseburger ko'proq sotildi: +500 000\n", $this->sent[self::GROUP][1]);
    }
}
