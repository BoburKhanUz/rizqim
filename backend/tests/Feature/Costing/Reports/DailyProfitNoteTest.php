<?php

namespace Tests\Feature\Costing\Reports;

use App\Domain\Pos\Reports\OwnerDailyReports;
use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Jobs\SendOwnerDailyReport;
use App\Models\AuditLog;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Costing\Sweep\SoldLineFixtures;
use Tests\TestCase;

/**
 * A1 (F4, owner's decision 3): the profit message of the nightly Telegram report — off by default; switched on only
 * by somebody who may see costs, audited; sent to the owners' private chats only (never the store's group, never
 * the staff), once; no profit figure with a low coverage; each store its own figures.
 */
class DailyProfitNoteTest extends TestCase
{
    use RefreshDatabase;
    use SoldLineFixtures;

    /** Monday; local time is UTC+5 */
    private const DAY = '2026-12-14';

    private const GROUP = '-1001234567';

    /** @var list<array{chat: string, text: string}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.telegram.bot_token' => '123456:fake-token']);
        // Go'sht 100 000 so'm/kg, bulochka 2 000: a Cheeseburger costs 17 000. The clock: the 14th, 12:00 UTC
        $this->setUpCostedMenu();
        $this->telegram();
    }

    /** @param  int|array<string, int>  $status */
    private function telegram(int|array $status = 200): void
    {
        $this->sent = [];
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function (Request $request) use ($status) {
            $chat = (string) $request['chat_id'];
            $code = is_array($status) ? ($status[$chat] ?? 200) : $status;
            $this->sent[] = ['chat' => $chat, 'text' => (string) $request['text']];

            return $code === 200
                ? Http::response(['ok' => true, 'result' => ['message_id' => 1]])
                : Http::response(['ok' => false, 'error_code' => $code, 'description' => 'Forbidden: bot was blocked by the user'], $code);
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

    /** 2 burgers 100 000 (cost 34 000) and tea 15 000 without a recipe: coverage 87 %. */
    private function daySales(): void
    {
        $this->sold($this->shiftOn(self::DAY), [['Cheeseburger', '2', '100000', $this->variant->id], ['Choy', '3', '15000']], self::DAY . ' 08:00:00');
    }

    /** @return list<array{chat: string, text: string}> */
    private function profitMessages(): array
    {
        return array_values(array_filter($this->sent, fn (array $message) => str_starts_with($message['text'], 'Foyda — ')));
    }

    private function api(User $user, string $method, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum')->json($method, '/api/v1/owner/reports/daily-settings', $data);
    }

    public function test_the_profit_message_is_off_by_default(): void
    {
        $this->daySales();
        $this->setting();

        $this->assertFalse($this->api($this->owner, 'GET')->assertOk()->json('data.include_profit'));
        // A row written by reports:ensure-settings is off too (the column's default)
        $other = $this->makeStore('Yangi');
        app(OwnerDailyReports::class)->ensureSettings();
        $this->assertFalse(OwnerReportSetting::where('store_id', $other->id)->sole()->include_profit);

        $this->dispatch();

        $this->assertSame([(string) $this->owner->telegram_id], array_column($this->sent, 'chat'));
        $this->assertStringStartsWith('Kunlik hisobot — 14.12.2026', $this->sent[0]['text']);
        $this->assertSame([], $this->profitMessages());
        foreach ($this->sent as $message) {
            $this->assertStringNotContainsString('food cost', $message['text']);
            $this->assertStringNotContainsString('Foyda', $message['text']);
        }
    }

    public function test_switched_on_it_goes_to_the_owners_private_chats_only_and_once(): void
    {
        $this->store->forceFill(['telegram_admin_chat_id' => self::GROUP])->save();
        $coOwner = $this->makeStaff(UserRole::OWNER);
        $blocked = $this->makeStaff(UserRole::OWNER);
        $blocked->forceFill(['blocked_at' => now()])->save();
        // A manager who may even see costs in the panel, and the floor staff: none of them gets it in Telegram
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::COSTS_VIEW, true, $this->owner);
        $staff = [$this->manager, $this->cashier, $this->waiter, $this->makeStaff(UserRole::MANAGER), $blocked];
        $this->daySales();
        $this->setting(['include_profit' => true]);

        $this->dispatch();

        $owners = [(string) $this->owner->telegram_id, (string) $coOwner->telegram_id];
        $profit = $this->profitMessages();
        $this->assertEqualsCanonicalizing($owners, array_column($profit, 'chat'));
        $this->assertSame(
            "Foyda — 14.12.2026\n{$this->store->name}\n"
            . "Taxminiy foyda: 66 000 so'm · food cost 34 % · qamrov 87 %\n"
            . "Tannarxi noma'lum sotuvlar: 15 000 so'm — foydaga qo'shilmagan.\n"
            . 'Faqat taom tannarxi ayirilgan: chegirma, ish haqi, ijara va boshqa xarajatlar hisobga olinmagan.',
            $profit[0]['text'],
        );
        // The report itself went to the same two chats, unchanged; nothing to the group or to the staff
        $this->assertCount(4, $this->sent);
        $chats = array_column($this->sent, 'chat');
        $this->assertNotContains(self::GROUP, $chats);
        foreach ($staff as $user) {
            $this->assertNotContains((string) $user->telegram_id, $chats);
        }
        $run = OwnerReportRun::where('store_id', $this->store->id)->sole();
        $this->assertSame(OwnerReportRun::SENT, $run->status);
        $this->assertCount(2, $run->totals['delivered']['profit']);
        $this->assertCount(2, $run->totals['delivered']['daily']);

        // The same job delivered again sends nothing
        $this->sent = [];
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, self::DAY, $run->id));
        $this->assertSame([], $this->sent);
    }

    public function test_the_stores_group_never_gets_it_even_when_the_report_goes_to_the_group(): void
    {
        $this->store->forceFill(['telegram_admin_chat_id' => self::GROUP])->save();
        $this->daySales();
        $this->setting(['include_profit' => true, 'recipients' => 'store_chat']);

        $this->dispatch();

        // The group: the report only. The owner, in private: the profit only
        $this->assertSame([self::GROUP, (string) $this->owner->telegram_id], array_column($this->sent, 'chat'));
        $this->assertStringStartsWith('Kunlik hisobot — ', $this->sent[0]['text']);
        $this->assertStringNotContainsString('foyda', mb_strtolower($this->sent[0]['text']));
        $this->assertStringStartsWith('Foyda — ', $this->sent[1]['text']);

        // An owner row that carries the group's id (or any group id) is not a private chat
        $this->telegram();
        $this->owner->forceFill(['telegram_id' => self::GROUP])->save();
        $this->makeStaff(UserRole::OWNER, null, null, ['telegram_id' => '-100999']);
        $this->assertSame([], app(OwnerDailyReports::class)->profitChats($this->store->refresh()));

        // A test send follows the same rule
        $this->owner->forceFill(['telegram_id' => '700123456'])->save();
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/owner/reports/daily-settings/test', ['date' => self::DAY])->assertOk();
        $this->assertSame([self::GROUP, '700123456'], array_column($this->sent, 'chat'));
        $this->assertStringStartsWith('Foyda — ', $this->sent[1]['text']);
    }

    public function test_a_low_coverage_is_said_plainly_instead_of_a_profit(): void
    {
        // 1 burger 50 000 (costed) of 250 000 sold: 20 %
        $this->sold($this->shiftOn(self::DAY), [['Cheeseburger', '1', '50000', $this->variant->id], ['Osh', '4', '200000']], self::DAY . ' 08:00:00');
        $this->setting(['include_profit' => true]);

        $this->dispatch();

        $text = $this->profitMessages()[0]['text'];
        $this->assertStringContainsString("Foyda ko'rsatilmadi: qamrov past — tushumning atigi 20 % qismida tannarx ma'lum.", $text);
        $this->assertStringContainsString("Retsept va narxlarni to'ldiring", $text);
        $this->assertStringNotContainsString('Taxminiy foyda', $text);
        $this->assertStringNotContainsString('33 000', $text);
        $this->assertStringNotContainsString('food cost', $text);
    }

    public function test_nothing_is_said_without_recipes_or_without_sales_and_a_refusal_does_not_fail_the_report(): void
    {
        // A store without any recipe: the report, no profit message
        $plain = $this->makeStore('Retseptsiz');
        $plainOwner = $this->makeStaff(UserRole::OWNER, null, $plain);
        $this->setting(['include_profit' => true], $plain);
        $this->assertNull(app(OwnerDailyReports::class)->profitNote($plain, OwnerReportSetting::where('store_id', $plain->id)->sole(), self::DAY));
        // A day without sales
        $this->assertNull(app(OwnerDailyReports::class)->profitNote($this->store, $this->setting(['include_profit' => true]), '2026-12-13'));
        // Off: nothing is even read
        $this->assertNull(app(OwnerDailyReports::class)->profitNote($this->store, $this->setting(['include_profit' => false]), self::DAY));

        // The co-owner's chat takes the report and then refuses the profit message: the run is still `sent`
        $this->daySales();
        $this->setting(['include_profit' => true]);
        $calls = 0;
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function (Request $request) use (&$calls) {
            $calls++;

            return str_starts_with((string) $request['text'], 'Foyda — ')
                ? Http::response(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: message is too long'], 400)
                : Http::response(['ok' => true, 'result' => ['message_id' => 1]]);
        });
        $this->dispatch();
        $this->assertSame(2, $calls);
        $run = OwnerReportRun::where('store_id', $this->store->id)->sole();
        $this->assertSame([OwnerReportRun::SENT, null], [$run->status, $run->error]);
        $this->assertNull(OwnerReportSetting::where('store_id', $this->store->id)->sole()->last_error);
    }

    public function test_each_store_gets_its_own_figures_and_its_own_setting(): void
    {
        // Another store: its own dish (cost 4 000 of 80 000), its own owner, the message on
        $other = $this->makeStore('Other Store');
        $otherOwner = $this->makeStaff(UserRole::OWNER, null, $other);
        $otherBranch = $this->makeBranch($other, 'Their Branch');
        $this->at('2026-12-10 07:00:00');
        $variant = $this->makeVariant(Product::create(['store_id' => $other->id, 'category_id' => $this->product->category_id, 'name' => 'Begona taom', 'slug' => 'begona-' . Str::random(5), 'status' => 'active']), '80000');
        $this->recipe(RecipeTarget::VARIANT, $variant->id, [[$this->ingredient('Un', 'kg', '8000', 'raw', $other), 500, 'g']], 1, $other);
        $this->at(self::DAY . ' 12:00:00');

        $theirShift = $this->shiftOn(self::DAY, $otherBranch->id);
        $theirShift->forceFill(['store_id' => $other->id])->save();
        [$bill] = $this->sold($theirShift, [['Begona taom', '1', '80000', $variant->id]], self::DAY . ' 08:00:00');
        foreach (['orders' => $bill->order_id, 'order_bills' => $bill->id] as $table => $id) {
            \Illuminate\Support\Facades\DB::table($table)->where('id', $id)->update(['store_id' => $other->id, 'branch_id' => $otherBranch->id]);
        }
        \Illuminate\Support\Facades\DB::table('payments')->where('bill_id', $bill->id)->update(['store_id' => $other->id]);
        $this->daySales();

        // Ours is off, theirs is on
        $this->setting();
        $this->setting(['include_profit' => true], $other);
        $this->dispatch();

        $profit = $this->profitMessages();
        $this->assertSame([(string) $otherOwner->telegram_id], array_column($profit, 'chat'));
        $this->assertStringContainsString("Other Store\nTaxminiy foyda: 76 000 so'm · food cost 5 % · qamrov 100 %", $profit[0]['text']);
        $this->assertStringNotContainsString('66 000', $profit[0]['text']);
        $this->assertStringNotContainsString("noma'lum", $profit[0]['text']);

        // Ours on: our figures to our owner only, theirs to theirs
        $figures = fn (Store $store) => app(OwnerDailyReports::class)->profitNote($store, new OwnerReportSetting(['store_id' => $store->id, 'include_profit' => true]), self::DAY);
        $this->assertStringContainsString("Taxminiy foyda: 66 000 so'm", (string) $figures($this->store));
        $this->assertStringNotContainsString('76 000', (string) $figures($this->store));
        $this->assertSame([(string) $this->owner->telegram_id], app(OwnerDailyReports::class)->profitChats($this->store));
        $this->assertSame([(string) $otherOwner->telegram_id], app(OwnerDailyReports::class)->profitChats($other));
    }

    public function test_switching_it_on_needs_a_costs_permission_and_is_audited(): void
    {
        $valid = ['enabled' => true, 'send_time' => '23:30', 'recipients' => 'owners'];
        $count = fn () => AuditLog::where('action', 'reports.daily_settings.updated')->count();

        // The settings are the owner's (settings.manage is not grantable): a manager who may see costs does not reach them
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::COSTS_VIEW, true, $this->owner);
        foreach ([$this->makeStaff(UserRole::MANAGER), $this->cashier] as $user) {
            $this->api($user, 'PUT', $valid + ['include_profit' => true])->assertForbidden();
        }

        // Somebody who holds settings.manage but neither costs permission (no role has that today; the rule is the
        // endpoint's own, whatever the roles become): everything but switching the profit message on
        $real = app(PermissionService::class);
        $gate = new \stdClass();
        $gate->costs = false;
        $this->partialMock(PermissionService::class, fn ($mock) => $mock->shouldReceive('has')->andReturnUsing(
            function (User $user, Permission $permission) use ($real, $gate) {
                return ($gate->costs || !in_array($permission, Permission::costReaders(), true)) && in_array($permission, $real->permissionsFor($user), true);
            },
        ));
        $this->api($this->owner, 'PUT', $valid + ['include_profit' => true])->assertForbidden()->assertJsonPath('data.reason', 'costs_permission_required');
        $this->assertFalse(OwnerReportSetting::where('store_id', $this->store->id)->exists());
        $this->assertSame(0, $count());
        $this->api($this->owner, 'PUT', $valid)->assertOk()->assertJsonPath('data.include_profit', false);
        $this->api($this->owner, 'PUT', $valid + ['include_profit' => false])->assertOk();
        $gate->costs = true;

        // The owner switches it on: audited, before and after
        $before = $count();
        $this->api($this->owner, 'PUT', $valid + ['include_profit' => true])->assertOk()->assertJsonPath('data.include_profit', true);
        $this->assertSame($before + 1, $count());
        $audit = AuditLog::where('action', 'reports.daily_settings.updated')->orderByDesc('id')->first();
        $this->assertSame([$this->owner->id, $this->store->id], [$audit->user_id, $audit->store_id]);
        $this->assertSame(['include_profit' => false], $audit->before);
        $this->assertSame(['include_profit' => true], $audit->after);

        // Absent or null: kept as it is (an older panel saving the form does not switch it off)
        $this->api($this->owner, 'PUT', $valid)->assertOk()->assertJsonPath('data.include_profit', true);
        $this->api($this->owner, 'PUT', $valid + ['include_profit' => null])->assertOk()->assertJsonPath('data.include_profit', true);
        $this->assertTrue($this->api($this->owner, 'GET')->assertOk()->json('data.include_profit'));

        // Without a costs permission it stays on when the form is saved, can be switched off, and not on again
        $gate->costs = false;
        $this->api($this->owner, 'PUT', $valid + ['include_profit' => true])->assertOk();
        $this->api($this->owner, 'PUT', $valid + ['include_profit' => false])->assertOk()->assertJsonPath('data.include_profit', false);
        $this->assertSame(['include_profit' => true], AuditLog::where('action', 'reports.daily_settings.updated')->orderByDesc('id')->first()->before);
        $this->api($this->owner, 'PUT', $valid + ['include_profit' => true])->assertForbidden();
        $this->api($this->owner, 'PUT', $valid + ['include_profit' => 'yes'])->assertStatus(422);
    }
}
