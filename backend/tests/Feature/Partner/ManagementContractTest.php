<?php

namespace Tests\Feature\Partner;

use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\ErasureInventory;
use App\Domain\Partner\Enums\BranchPauseEndReason;
use App\Domain\Partner\Models\BranchPause;
use App\Domain\Partner\Models\PartnerAlertSettings;
use App\Domain\Realtime\RevisionMap;
use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\District;
use App\Models\Region;
use App\Models\Store;
use App\Models\User;
use App\Services\Store\BranchService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\Account\Deletion\DeletionFixtures;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H2-S0 (docs/PHASE8_PLAN.md 6.1, 6.8): what is there before H2-S3 builds the routes: the pause in the branch
 * answers (and nothing of it without the flag), what the database refuses, the migrations back and forward, and what
 * goes with a branch or with an account.
 */
class ManagementContractTest extends TestCase
{
    use DeletionFixtures;
    use PartnerFixtures;
    use RefreshDatabase;

    private const NUMBERS = ['+998900000067', '+998930000009', '+998970000003'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-15T08:00:00Z');
        $this->setUpLifecycleStore();
    }

    private function asOwner(string $method, string $path, array $body = [], ?User $owner = null): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($owner ?? $this->owner, 'sanctum')->json($method, "/api/v1/owner/branches{$path}", $body);
    }

    /** What a new branch must have (BranchController::store). */
    private function newBranch(): array
    {
        $region = Region::create(['name_uz' => 'Toshkent shahri', 'is_active' => true]);
        $district = District::create(['region_id' => $region->id, 'name_uz' => 'Chilonzor tumani', 'is_active' => true]);

        return ['name' => 'Third', 'address' => "Bunyodkor ko'chasi 1", 'region_id' => $district->region_id, 'district_id' => $district->id, 'latitude' => 41.311, 'longitude' => 69.24];
    }

    // --- The branch answers

    public function test_a_branch_says_until_when_it_is_paused_in_every_answer_about_it(): void
    {
        $this->partnerApp(true);
        $second = $this->makeBranch($this->store, 'Second');
        $this->pauseOf($this->branch);
        // One that ended is no pause
        $this->pauseOf($second, ['ended_at' => now(), 'end_reason' => BranchPauseEndReason::EXPIRED]);
        $pause = ['until' => '2027-01-15T08:30:00.000Z'];

        $list = $this->asOwner('GET', '')->assertOk()->json();
        PartnerContract::assertMatches('branches.list', $list);
        $this->assertEquals([$this->branch->id => $pause, $second->id => null], array_intersect_key(array_column($list['data'], 'pause', 'id'), [$this->branch->id => 1, $second->id => 1]));
        $this->assertCount(1, array_filter(array_column($list['data'], 'pause')), 'and no other branch');
        $this->assertSame([BranchStatus::TEMPORARILY_CLOSED->value, false], [$list['data'][0]['status'], $list['data'][0]['is_open_now']]);

        $this->asOwner('GET', "/{$this->branch->id}")->assertOk()->assertJsonPath('data.pause', $pause);
        $this->asOwner('PATCH', "/{$this->branch->id}", ['name' => 'Chilonzor'])->assertOk()->assertJsonPath('data.pause', $pause);
        $created = $this->asOwner('POST', '', $this->newBranch())->assertCreated()->json('data');
        $this->assertArrayHasKey('pause', $created);
        $this->assertNull($created['pause']);
    }

    public function test_the_pause_of_many_branches_is_one_question(): void
    {
        $this->partnerApp(true);
        $asked = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->asOwner('GET', '')->assertOk();
            DB::disableQueryLog();

            return count(array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], 'branch_pauses')));
        };
        $this->assertSame(1, $asked());
        foreach (['B', 'C', 'D'] as $name) {
            $this->pauseOf($this->makeBranch($this->store, $name));
        }
        $this->assertSame(1, $asked());
    }

    public function test_without_the_flag_the_branch_answers_are_byte_for_byte_what_they_were(): void
    {
        // Even over rows of a time when the flag was on
        $this->pauseOf($this->branch);
        $this->makeBranch($this->store, 'Second');
        $before = Branch::query()->where('store_id', $this->store->id)->orderBy('id')->get()->map(fn (Branch $branch) => app(BranchService::class)->present($branch, $this->store))->all();
        DB::enableQueryLog();

        $list = $this->asOwner('GET', '')->assertOk();
        $this->assertSame(json_encode(['success' => true, 'message' => '', 'data' => $before]), $list->getContent());
        $this->assertArrayNotHasKey('pause', $this->asOwner('GET', "/{$this->branch->id}")->assertOk()->json('data'));
        $this->assertArrayNotHasKey('pause', $this->asOwner('PATCH', "/{$this->branch->id}", ['name' => 'Yangi nom'])->assertOk()->json('data'));
        $this->assertArrayNotHasKey('pause', $this->asOwner('POST', '', $this->newBranch())->assertCreated()->json('data'));

        $this->assertSame([], array_filter(DB::getQueryLog(), fn (array $query) => preg_match('/branch_pauses|partner_alert_settings/', $query['query']) === 1), 'nor is anything asked of the new tables');
    }

    public function test_a_store_never_sees_a_pause_or_a_number_of_another(): void
    {
        $this->partnerApp(true);
        $other = $this->makeStore('Other Burger');
        $foreign = $this->makeBranch($other, 'Other Branch');
        $mine = [$this->pauseOf($this->branch), $this->smsPhones($this->branch, self::NUMBERS[0])];
        $theirs = [$this->pauseOf($foreign), $this->smsPhones($foreign, self::NUMBERS[1])];

        $listed = $this->asOwner('GET', '')->assertOk()->json('data');
        $this->assertNotContains($foreign->id, array_column($listed, 'id'));
        $this->assertCount(1, array_filter(array_column($listed, 'pause')));
        $this->asOwner('GET', "/{$foreign->id}")->assertNotFound();
        app(TenantContext::class)->runAs((int) $this->store->id, function () use ($mine) {
            $this->assertSame([$mine[0]->id], BranchPause::query()->pluck('id')->all());
            $this->assertSame([$mine[1]->id], PartnerAlertSettings::query()->pluck('id')->all());
        });
        // Nobody bound (branches:end-pauses, the sweep): every store's
        $this->assertEqualsCanonicalizing([$mine[0]->id, $theirs[0]->id], BranchPause::query()->open()->pluck('id')->all());

        // The database's own word for it, when this install has the tenant role (CI job tests-app-role)
        if (($role = TenantRlsPolicyTest::tenantRole()) === null) {
            return;
        }
        DB::beginTransaction();
        DB::unprepared("SET LOCAL ROLE \"{$role}\"; SELECT set_config('app.store_id', '{$this->store->id}', true)");
        $this->assertSame([$mine[0]->id], array_map(fn ($row) => $row->id, DB::select('SELECT id FROM branch_pauses')));
        $this->assertSame([$mine[1]->id], array_map(fn ($row) => $row->id, DB::select('SELECT id FROM partner_alert_settings')));
        $this->assertRefused('42501', fn () => DB::table('partner_alert_settings')->insert(['store_id' => $other->id, 'branch_id' => $foreign->id]), "a row of another store's");
        DB::rollBack();
    }

    // --- What the database refuses

    public function test_a_branch_has_one_open_pause_and_a_pause_ends_whole(): void
    {
        $this->skipUnlessPgsql();
        $pause = $this->pauseOf($this->branch);
        $this->assertNull($pause->ended_at);
        $this->assertRefused('23505', fn () => $this->pauseOf($this->branch), 'two at once');
        // Another branch's is its own
        $this->pauseOf($this->makeBranch($this->store, 'Second'));

        $set = fn (array $values) => fn () => BranchPause::query()->whereKey($pause->id)->update($values);
        $over = ['ended_at' => now()->addMinute(), 'end_reason' => 'resumed'];
        $this->assertRefused('23514', $set(['ended_at' => now()]), 'ended without a reason');
        $this->assertRefused('23514', $set(['end_reason' => 'expired']), 'a reason without an end');
        $this->assertRefused('23514', $set(['ended_by' => $this->owner->id]), 'somebody ended what is on');
        $this->assertRefused('23514', $set(['end_reason' => 'expired', 'ended_by' => $this->owner->id] + $over), 'the clock is nobody');
        $this->assertRefused('23514', $set(['ended_at' => now()->subSecond()] + $over), 'over before it began');
        $this->assertRefused('23514', $set(['until' => $pause->started_at]), 'of no length');
        $this->assertRefused('23514', $set(['previous_status' => 'temporarily_closed']), 'a closed branch is never paused');
        foreach (['reason' => 'lunch', 'end_reason' => 'bored'] as $column => $value) {
            $this->assertRefused('23514', $set([$column => $value] + $over), $column);
        }

        $this->assertSame(1, $set($over + ['ended_by' => $this->owner->id])());
        $this->assertNotNull($this->pauseOf($this->branch)->id, 'and the next one may begin');
    }

    public function test_the_extra_numbers_are_two_at_most_confirmed_and_different(): void
    {
        $this->skipUnlessPgsql();
        [$one, $two, $three] = self::NUMBERS;
        $settings = $this->smsPhones($this->branch, $one, $two);
        $this->assertTrue($settings->sms_enabled);
        $this->assertSame([[1, $one], [2, $two]], array_map(fn (array $extra) => [$extra['n'], $extra['phone']], $settings->sms_extra_phones));
        // Never in an answer by accident
        $this->assertArrayNotHasKey('sms_extra_phones', $settings->toArray());
        $this->assertRefused('23505', fn () => $this->smsPhones($this->branch, $three), 'one row per branch');

        $at = now()->toIso8601String();
        $put = fn (mixed $phones) => fn () => DB::table('partner_alert_settings')->where('id', $settings->id)->update(['sms_extra_phones' => json_encode($phones)]);
        $row = fn (int $n, string $phone) => ['n' => $n, 'phone' => $phone, 'verified_at' => $at];
        foreach ([
            'three' => [$row(1, $one), $row(2, $two), $row(2, $three)], 'the same twice' => [$row(1, $one), $row(2, $one)], 'one place twice' => [$row(1, $one), $row(1, $two)],
            'place 3' => [$row(3, $one)], 'not confirmed' => [['n' => 1, 'phone' => $one]], 'confirmed never' => [['n' => 1, 'phone' => $one, 'verified_at' => null]],
            'no number' => [['n' => 1, 'verified_at' => $at]], 'a masked number' => [$row(1, '+99890*****67')], 'an object' => ['n' => 1], 'text' => 'none', 'null' => null, 'a bare number' => [$one],
        ] as $what => $phones) {
            $this->assertRefused('23514', $put($phones), $what);
        }
        foreach ([[], [$row(2, $two)], [$row(2, $one), $row(1, $two)]] as $phones) {
            $this->assertSame(1, $put($phones)());
        }
    }

    public function test_a_row_cannot_name_another_stores_branch(): void
    {
        $this->skipUnlessPgsql();
        $other = $this->makeStore('Other Burger');
        $foreign = $this->makeBranch($other, 'Other Branch');
        $pause = $this->pauseOf($this->branch);
        $settings = $this->smsPhones($this->branch, self::NUMBERS[0]);
        foreach ([$pause, $settings] as $row) {
            foreach (['branch_id' => $foreign->id, 'store_id' => $other->id] as $column => $id) {
                $this->assertRefused('23514', fn () => $row->newQuery()->whereKey($row->id)->update([$column => $id]), $row->getTable() . ".{$column}");
            }
        }
        $this->assertRefused('23514', fn () => PartnerAlertSettings::create(['store_id' => $this->store->id, 'branch_id' => $foreign->id]));
    }

    #[AsSchemaOwner]
    public function test_the_migrations_go_back_and_forward_and_may_be_run_twice(): void
    {
        $this->skipUnlessPgsql();
        $tables = require database_path('migrations/2027_01_13_100100_create_branch_pause_and_alert_setting_tables.php');
        $purpose = require database_path('migrations/2027_01_13_100200_add_purpose_to_phone_verifications_table.php');
        $state = fn () => [
            array_map(fn (string $table) => Schema::hasTable($table), ['branch_pauses', 'partner_alert_settings']),
            (int) DB::scalar("SELECT count(*) FROM pg_policy WHERE polname = 'tenant' AND polrelid::regclass::text IN ('branch_pauses', 'partner_alert_settings')"),
            (int) DB::scalar("SELECT count(*) FROM pg_trigger WHERE NOT tgisinternal AND tgrelid::regclass::text IN ('branch_pauses', 'partner_alert_settings')"),
            DB::scalar("SELECT to_regprocedure('partner_branch_row_store_match()') IS NOT NULL"),
            Schema::hasColumn('phone_verifications', 'purpose'),
        ];
        $there = [[true, true], 2, 2, true, true];
        $this->assertSame($there, $state());
        $purpose->up();
        $tables->up();
        $this->assertSame($there, $state());

        // A code for something else than a sign-in must not become one
        $code = fn (?string $purpose) => ['phone' => self::NUMBERS[0], 'code_hash' => 'x', 'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'updated_at' => now(), 'purpose' => $purpose];
        DB::table('phone_verifications')->insert([$code(null), $code('partner_sms_phone')]);
        $purpose->down();
        $tables->down();
        $this->assertSame(1, DB::table('phone_verifications')->count());
        $this->assertSame([[false, false], 0, 0, false, false], $state());
        $purpose->down();
        $tables->down();

        $tables->up();
        $purpose->up();
        $this->assertSame($there, $state());
    }

    // --- What goes, and when

    public function test_a_branch_is_deleted_with_its_pauses_and_its_settings(): void
    {
        $doomed = $this->makeBranch($this->store, 'Doomed');
        $this->pauseOf($doomed);
        $this->pauseOf($doomed, ['ended_at' => now(), 'end_reason' => BranchPauseEndReason::EXPIRED]);
        $this->smsPhones($doomed, self::NUMBERS[0]);
        $kept = [$this->pauseOf($this->branch)->id, $this->smsPhones($this->branch, self::NUMBERS[0])->id];

        $this->assertNull(app(BranchService::class)->delete($doomed));
        $this->assertSame([[$kept[0]], [$kept[1]]], [BranchPause::query()->pluck('id')->all(), PartnerAlertSettings::query()->pluck('id')->all()]);
    }

    public function test_the_nightly_prune_keeps_a_pause_180_days_after_its_end(): void
    {
        $ended = fn (int $days) => $this->pauseOf($this->branch, [
            'started_at' => now()->subDays($days)->subHour(), 'until' => now()->subDays($days), 'ended_at' => now()->subDays($days), 'end_reason' => BranchPauseEndReason::EXPIRED,
        ])->id;
        $ended(181);
        $kept = [$ended(179), $this->pauseOf($this->branch, ['started_at' => now()->subDays(400), 'until' => now()->subDays(399)])->id];

        $this->artisan('alerts:prune')->expectsOutputToContain('1 pauses')->assertSuccessful();
        $this->assertSame($kept, BranchPause::query()->orderBy('id')->pluck('id')->all(), 'one that is on is never deleted, however old');
    }

    public function test_a_deleted_accounts_number_goes_from_every_stores_list_and_the_others_stay(): void
    {
        $this->setUpDeletion();
        $person = $this->smsCustomer(0, ['name' => 'Qarindosh']);
        $number = (string) $person->phone;
        $other = $this->makeStore('Other Burger');
        $foreign = $this->makeBranch($other, 'Other Branch');
        $second = $this->makeBranch($this->store, 'Second');
        $lists = [$this->smsPhones($this->branch, $number, self::NUMBERS[1]), $this->smsPhones($foreign, $number), $this->smsPhones($second, self::NUMBERS[1])];
        $before = $lists[2]->getAttributes();

        $request = $this->askDeletion($person->refresh());
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->runDailyJob();
        $this->assertSame(AccountDeletionRequest::DONE, $request->refresh()->state);

        // The other number keeps its place: the sends name it
        $this->assertSame([[2, self::NUMBERS[1]]], array_map(fn (array $extra) => [$extra['n'], $extra['phone']], $lists[0]->refresh()->sms_extra_phones));
        $this->assertSame([], $lists[1]->refresh()->sms_extra_phones);
        $this->assertSame($before, $lists[2]->refresh()->getAttributes());
        $this->assertArrayHasKey('partner_alert_settings.sms_extra_phones', ErasureInventory::ERASED);
    }

    public function test_a_pause_moves_the_stores_revision(): void
    {
        $this->assertSame([[RevisionMap::STORE]], RevisionMap::TABLES['branch_pauses']);
    }

    private function skipUnlessPgsql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The checks and triggers are PostgreSQL.');
        }
    }
}
