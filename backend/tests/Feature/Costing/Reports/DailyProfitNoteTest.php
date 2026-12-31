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
 *
 * Owner's decision 23.12.2026: the managers who hold a cost permission get it too, in private — a store-wide manager
 * the owners' message, a manager bound to a branch that branch's figures only (what GET /owner/reports/profit gives
 * them); never a floor role, whatever it was granted.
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
            $this->assertStringNotContainsString('annarx ulushi', $message['text']);
            $this->assertStringNotContainsString('Foyda', $message['text']);
        }
    }

    public function test_switched_on_it_goes_to_the_owners_private_chats_only_and_once(): void
    {
        $this->store->forceFill(['telegram_admin_chat_id' => self::GROUP])->save();
        $coOwner = $this->makeStaff(UserRole::OWNER);
        $blocked = $this->makeStaff(UserRole::OWNER);
        $blocked->forceFill(['blocked_at' => now()])->save();
        // The managers (no cost permission: the default) and the floor staff: none of them gets it in Telegram
        $staff = [$this->manager, $this->cashier, $this->waiter, $this->makeStaff(UserRole::MANAGER), $blocked];
        $this->daySales();
        $this->setting(['include_profit' => true]);

        $this->dispatch();

        $owners = [(string) $this->owner->telegram_id, (string) $coOwner->telegram_id];
        $profit = $this->profitMessages();
        $this->assertEqualsCanonicalizing($owners, array_column($profit, 'chat'));
        $this->assertSame(
            "Foyda — 14.12.2026\n{$this->store->name}\n"
            . "Taxminiy foyda: 66 000 so'm\nTannarxi kiritilgan taomlar bo'yicha: sotuvning 87 %. Qolgan 15 000 so'mlik sotuv foydaga qo'shilmagan.\nTannarx ulushi 34 %\n"
            . 'Taomlar tannarxi va chegirma ayirilgan. Ish haqi, ijara va boshqa xarajatlar hisobga olinmagan.',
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
        $this->assertStringNotContainsString('Foyda: ', $text);
        $this->assertStringNotContainsString('33 000', $text);
        $this->assertStringNotContainsString('annarx ulushi', $text);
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
        $this->assertStringContainsString("Other Store\nFoyda: 76 000 so'm\nTannarx ulushi 5 %", $profit[0]['text']);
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

    // --- Owner's decision 23.12.2026: managers who may see costs ----------------------------------------------------

    private function grantCosts(?bool $allowed = true, Permission $permission = Permission::COSTS_VIEW): void
    {
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, $permission, $allowed, $this->owner);
    }

    /** 1 burger 50 000 (cost 17 000) in the second branch: with daySales() the store's profit is 99 000. */
    private function secondBranchSales(): void
    {
        $this->sold($this->shiftOn(self::DAY, $this->otherBranch->id), [['Cheeseburger', '1', '50000', $this->variant->id]], self::DAY . ' 09:00:00');
    }

    /** @return list<string> */
    private function profitChatsOf(User ...$users): array
    {
        $chats = array_column($this->profitMessages(), 'chat');

        return array_values(array_filter(array_map(fn (User $user) => (string) $user->telegram_id, $users), fn (string $chat) => in_array($chat, $chats, true)));
    }

    public function test_a_store_wide_manager_with_costs_view_gets_the_owners_message(): void
    {
        $this->store->forceFill(['telegram_admin_chat_id' => self::GROUP])->save();
        $manager = $this->makeStaff(UserRole::MANAGER);
        $this->grantCosts();
        $this->daySales();
        $this->secondBranchSales();
        $this->setting(['include_profit' => true, 'recipients' => 'store_chat']);

        $this->dispatch();

        // The report: the group only. The profit: the owner and the store-wide manager, in private, the same text
        // (the fixtures' manager is tied to the main branch: that branch's message, see the branch tests)
        $profit = $this->profitMessages();
        $this->assertSame([(string) $this->owner->telegram_id, (string) $this->manager->telegram_id, (string) $manager->telegram_id], array_column($profit, 'chat'));
        $this->assertSame($profit[0]['text'], $profit[2]['text']);
        $this->assertStringContainsString("{$this->store->name}\nTaxminiy foyda: 99 000 so'm\nTannarxi kiritilgan taomlar bo'yicha: sotuvning 90,9 %. Qolgan 15 000 so'mlik sotuv foydaga qo'shilmagan.\nTannarx ulushi 34 %", $profit[2]['text']);
        $this->assertSame([self::GROUP], array_values(array_diff(array_column($this->sent, 'chat'), array_column($profit, 'chat'))));
        // The daily report itself still goes to no manager
        $reports = array_values(array_filter($this->sent, fn (array $message) => str_starts_with($message['text'], 'Kunlik hisobot — ')));
        $this->assertSame([self::GROUP], array_column($reports, 'chat'));

        // Once: the same job again sends nothing
        $run = OwnerReportRun::where('store_id', $this->store->id)->sole();
        $this->assertSame(OwnerReportRun::SENT, $run->status);
        $this->sent = [];
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, self::DAY, $run->id));
        $this->assertSame([], $this->sent);
    }

    public function test_costs_manage_alone_lets_a_manager_get_it_as_it_lets_them_read_the_profit_report(): void
    {
        $manager = $this->makeStaff(UserRole::MANAGER);
        $this->grantCosts(true, Permission::COSTS_MANAGE);
        $this->daySales();
        $this->setting(['include_profit' => true]);

        $this->dispatch();

        $this->assertSame([(string) $manager->telegram_id], $this->profitChatsOf($manager));
    }

    public function test_a_manager_without_the_permission_gets_nothing_and_a_revoked_grant_stops_it(): void
    {
        $manager = $this->makeStaff(UserRole::MANAGER);
        $chats = fn () => array_column(app(OwnerDailyReports::class)->profitRecipients($this->store), 'chat');
        $this->daySales();
        $this->setting(['include_profit' => true]);

        // Not in a manager's defaults
        $this->assertSame([(string) $this->owner->telegram_id], $chats());
        $this->grantCosts();
        $this->assertContains((string) $manager->telegram_id, $chats());
        // Taken away again (an explicit "no", then the default): gone at once
        $this->grantCosts(false);
        $this->assertSame([(string) $this->owner->telegram_id], $chats());
        $this->grantCosts(true);
        $this->grantCosts(null);
        $this->assertSame([(string) $this->owner->telegram_id], $chats());

        $this->dispatch();

        $this->assertSame([(string) $this->owner->telegram_id], array_column($this->profitMessages(), 'chat'));
        $this->assertSame([], $this->profitChatsOf($manager, $this->manager));
    }

    public function test_the_setting_off_sends_no_manager_anything(): void
    {
        $manager = $this->makeStaff(UserRole::MANAGER);
        $this->grantCosts();
        $this->daySales();
        $this->setting();

        $this->dispatch();

        $this->assertSame([(string) $this->owner->telegram_id], array_column($this->sent, 'chat'));
        $this->assertSame([], $this->profitMessages());
    }

    public function test_a_blocked_or_unlinked_manager_and_another_stores_manager_get_nothing(): void
    {
        $this->grantCosts();
        $blocked = $this->makeStaff(UserRole::MANAGER);
        $blocked->forceFill(['blocked_at' => now()])->save();
        $invited = $this->makeStaff(UserRole::MANAGER, null, null, ['telegram_id' => 'temp_' . Str::random(8)]);
        $appOnly = $this->makeStaff(UserRole::MANAGER, null, null, ['telegram_id' => null]);
        $group = $this->makeStaff(UserRole::MANAGER, null, null, ['telegram_id' => '-100777']);
        // A manager who left the store: the row is a customer's now
        $former = $this->makeStaff(UserRole::MANAGER);
        $former->forceFill(['role' => UserRole::CUSTOMER->value, 'store_id' => null])->save();
        $other = $this->makeStore('Qo\'shni');
        $theirs = $this->makeStaff(UserRole::MANAGER, null, $other);
        $ok = $this->makeStaff(UserRole::MANAGER);
        $this->daySales();
        $this->setting(['include_profit' => true]);

        $this->dispatch();

        $this->assertSame([(string) $this->owner->telegram_id, (string) $this->manager->telegram_id, (string) $ok->telegram_id], array_column($this->profitMessages(), 'chat'));
        $this->assertCount(4, $this->sent);
        $this->assertSame([], $this->profitChatsOf($blocked, $former, $theirs));
        $this->assertNotContains('-100777', array_column($this->sent, 'chat'));
        unset($invited, $appOnly, $group);
    }

    public function test_a_floor_role_never_gets_it_even_with_a_stray_grant(): void
    {
        $this->grantCosts();
        $floor = [];
        foreach ([UserRole::CASHIER, UserRole::WAITER, UserRole::COOK, UserRole::COURIER] as $role) {
            // The service refuses such a grant; a row written past it still gives the role nothing here
            \App\Models\RolePermissionOverride::create(['store_id' => $this->store->id, 'role' => $role->value, 'permission' => Permission::COSTS_VIEW->value, 'allowed' => true]);
            \App\Models\RolePermissionOverride::create(['store_id' => $this->store->id, 'role' => $role->value, 'permission' => Permission::COSTS_MANAGE->value, 'allowed' => true]);
            $floor[] = $this->makeStaff($role);
        }
        $floor = [...$floor, $this->cashier, $this->waiter, $this->courier];
        $this->assertTrue(app(PermissionService::class)->has($floor[0], Permission::COSTS_VIEW));
        $this->daySales();
        $this->setting(['include_profit' => true]);

        $this->dispatch();

        // The owner and the branch manager of the fixtures (granted above); nobody of the floor
        $this->assertSame([(string) $this->owner->telegram_id, (string) $this->manager->telegram_id], array_column($this->profitMessages(), 'chat'));
        $this->assertSame([], $this->profitChatsOf(...$floor));
        foreach ($floor as $user) {
            $this->assertNotContains((string) $user->telegram_id, array_column($this->sent, 'chat'));
        }
    }

    public function test_a_branch_bound_manager_gets_their_own_branch_only_as_the_profit_report_gives_it(): void
    {
        $this->grantCosts();
        $second = $this->makeStaff(UserRole::MANAGER, $this->otherBranch);
        $idle = $this->makeStaff(UserRole::MANAGER, $this->makeBranch($this->store, 'Third Branch'));
        // A branch that is not the store's (a stale row): nothing, never the whole store
        $stray = $this->makeStaff(UserRole::MANAGER, $this->makeBranch($this->makeStore('Begona'), 'Elsewhere'));
        $this->daySales();
        $this->secondBranchSales();
        $this->setting(['include_profit' => true]);

        // What the API gives each of them: their branch, and a 403 for another one
        $this->sweep();
        $api = function (User $user, array $query = []) {
            $this->app['auth']->forgetGuards();
            $this->flushHeaders();

            return $this->actingAs($user, 'sanctum')->getJson('/api/v1/owner/reports/profit?' . http_build_query($query + ['from' => self::DAY, 'to' => self::DAY, 'group_by' => 'day']));
        };
        $api($this->manager)->assertOk()->assertJsonPath('data.branch_id', $this->branch->id)->assertJsonPath('data.totals.profit', '66000.00');
        $api($second)->assertOk()->assertJsonPath('data.branch_id', $this->otherBranch->id)->assertJsonPath('data.totals.profit', '33000.00');
        $api($second, ['branch_id' => $this->branch->id])->assertForbidden();

        $this->dispatch();

        $profit = array_column($this->profitMessages(), 'text', 'chat');
        $this->assertSame([(string) $this->owner->telegram_id, (string) $this->manager->telegram_id, (string) $second->telegram_id], array_map('strval', array_keys($profit)));
        // The owner: the whole store
        $this->assertStringContainsString("{$this->store->name}\nTaxminiy foyda: 99 000 so'm\nTannarxi kiritilgan taomlar bo'yicha: sotuvning 90,9 %. Qolgan 15 000 so'mlik sotuv foydaga qo'shilmagan.\nTannarx ulushi 34 %", $profit[(string) $this->owner->telegram_id]);
        // Each branch manager: that branch, named, and no figure of the store or of the other branch
        $mine = $profit[(string) $this->manager->telegram_id];
        $this->assertSame(
            "Foyda — 14.12.2026\n{$this->store->name} — Main Branch\n"
            . "Taxminiy foyda: 66 000 so'm\nTannarxi kiritilgan taomlar bo'yicha: sotuvning 87 %. Qolgan 15 000 so'mlik sotuv foydaga qo'shilmagan.\nTannarx ulushi 34 %\n"
            . 'Taomlar tannarxi va chegirma ayirilgan. Ish haqi, ijara va boshqa xarajatlar hisobga olinmagan.',
            $mine,
        );
        $theirs = $profit[(string) $second->telegram_id];
        $this->assertStringContainsString("{$this->store->name} — Second Branch\nFoyda: 33 000 so'm\nTannarx ulushi 34 %", $theirs);
        foreach ([$mine, $theirs] as $text) {
            $this->assertStringNotContainsString('99 000', $text);
            $this->assertStringNotContainsString('90,9', $text);
        }
        $this->assertStringNotContainsString('33 000', $mine);
        $this->assertStringNotContainsString('66 000', $theirs);
        // A branch without sales says nothing; the stale binding gets nothing
        $this->assertSame([], $this->profitChatsOf($idle, $stray));
        $run = OwnerReportRun::where('store_id', $this->store->id)->sole();
        $this->assertSame(OwnerReportRun::SENT, $run->status);
        $this->assertCount(3, $run->totals['delivered']['profit']);

        // The same job again: nothing a second time
        $this->sent = [];
        Bus::dispatch(new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $this->store->id, self::DAY, $run->id));
        $this->assertSame([], $this->sent);
    }

    public function test_a_branch_the_report_leaves_out_is_not_sent_to_its_manager(): void
    {
        $this->grantCosts();
        $second = $this->makeStaff(UserRole::MANAGER, $this->otherBranch);
        $wide = $this->makeStaff(UserRole::MANAGER);
        $this->daySales();
        $this->secondBranchSales();
        // The report is about the main branch only
        $this->setting(['include_profit' => true, 'branch_ids' => [$this->branch->id]]);

        $this->dispatch();

        $profit = array_column($this->profitMessages(), 'text', 'chat');
        $this->assertSame([(string) $this->owner->telegram_id, (string) $this->manager->telegram_id, (string) $wide->telegram_id], array_map('strval', array_keys($profit)));
        $this->assertSame([], $this->profitChatsOf($second));
        // The owner and the store-wide manager: the report's branches, as before
        $this->assertStringContainsString("Taxminiy foyda: 66 000 so'm", $profit[(string) $this->owner->telegram_id]);
        $this->assertSame($profit[(string) $this->owner->telegram_id], $profit[(string) $wide->telegram_id]);
        $this->assertStringContainsString("{$this->store->name} — Main Branch\nTaxminiy foyda: 66 000 so'm", $profit[(string) $this->manager->telegram_id]);
    }

    public function test_the_owners_get_exactly_what_they_got_before(): void
    {
        // An owner tied to a branch is still store-wide; a co-owner and a blocked one as before
        $coOwner = $this->makeStaff(UserRole::OWNER, $this->otherBranch);
        $blocked = $this->makeStaff(UserRole::OWNER);
        $blocked->forceFill(['blocked_at' => now()])->save();
        $this->grantCosts();
        $this->daySales();
        $this->secondBranchSales();
        $this->setting(['include_profit' => true]);

        $this->assertSame(
            [['chat' => (string) $this->owner->telegram_id, 'branch_id' => null], ['chat' => (string) $coOwner->telegram_id, 'branch_id' => null], ['chat' => (string) $this->manager->telegram_id, 'branch_id' => $this->branch->id]],
            app(OwnerDailyReports::class)->profitRecipients($this->store),
        );
        // The settings' count is of the owners, as it was
        $this->assertSame(2, $this->api($this->owner, 'GET')->assertOk()->json('data.owners_with_telegram'));

        $this->dispatch();

        $profit = array_column($this->profitMessages(), 'text', 'chat');
        $expected = "Foyda — 14.12.2026\n{$this->store->name}\n"
            . "Taxminiy foyda: 99 000 so'm\nTannarxi kiritilgan taomlar bo'yicha: sotuvning 90,9 %. Qolgan 15 000 so'mlik sotuv foydaga qo'shilmagan.\nTannarx ulushi 34 %\n"
            . 'Taomlar tannarxi va chegirma ayirilgan. Ish haqi, ijara va boshqa xarajatlar hisobga olinmagan.';
        $this->assertSame($expected, $profit[(string) $this->owner->telegram_id]);
        $this->assertSame($expected, $profit[(string) $coOwner->telegram_id]);
        $this->assertSame([], $this->profitChatsOf($blocked));
    }
}
