<?php

namespace Tests\Feature\Stores;

use App\Domain\Stores\AvailabilityJournal;
use App\Domain\Stores\AvailabilityReconciler;
use App\Domain\Stores\AvailabilityReport;
use App\Enums\BranchStatus;
use App\Enums\StoreStatus;
use App\Models\Branch;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\ManagementFixtures;
use Tests\TestCase;

/**
 * Review of plan step 5 (T3-B2):
 *  S1 a store that has never worked (created not available: moderation, rejected) is `onboarding`, not platform
 *     downtime: `closed_minutes` has no answer until it first becomes available and counts from that moment;
 *  S2 `stores:availability-reconcile` writes a `system` row where the live state and the newest journal row differ;
 *  S3 nothing in the journal's hooks (who did it, did it flip) can throw into the save;
 *  S4 the migration's baseline is decided per store, in chunks.
 */
class AvailabilityReviewFixesTest extends TestCase
{
    use ManagementFixtures;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_23_100110_create_store_availability_events_table.php';

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday 21 October 2026, 12:00 in Tashkent (UTC+5)
        Carbon::setTestNow(Carbon::parse('2026-10-21 07:00:00', 'UTC'));
        $this->setUpManagement();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return list<array{int|null, int, string, string}> [branch, track, kind, source] of the store's rows, oldest first */
    private function rows(int $storeId): array
    {
        return DB::table('store_availability_events')->where('store_id', $storeId)->orderBy('id')->get()
            ->map(fn (object $row) => [$row->branch_id, (int) $row->track, $row->kind, $row->source])->all();
    }

    /** @return array{minutes: int|null, from: string|null, by: array{owner: int, platform: int}|null} */
    private function closed(Store $store, string $from, string $to): array
    {
        return app(AvailabilityReport::class)->closedMinutes($store->fresh(), null, CarbonImmutable::parse($from, 'Asia/Tashkent'), CarbonImmutable::parse($to, 'Asia/Tashkent'));
    }

    // ---- S1 ----

    public function test_a_store_created_in_moderation_has_no_closed_minutes_until_it_first_becomes_available(): void
    {
        // As ApplicationPipeline creates it: `pending` (the column default)
        $store = Store::create(['name' => 'Yangi', 'commission_rate' => 10]);
        $this->assertSame([[null, 2, 'paused', 'onboarding']], $this->rows((int) $store->id));

        // Six days in moderation, moved to under_review on the way: no downtime, no answer at all
        Carbon::setTestNow(Carbon::parse('2026-10-24 07:00:00', 'UTC'));
        $store->forceFill(['status' => StoreStatus::UNDER_REVIEW->value])->save();
        Carbon::setTestNow(Carbon::parse('2026-10-27 07:00:00', 'UTC'));
        $this->assertSame(['minutes' => null, 'from' => null, 'by' => null], $this->closed($store, '2026-10-19', '2026-10-25'));
        $this->assertSame(['minutes' => null, 'from' => null, 'by' => null], $this->closed($store, '2026-10-26', '2026-10-27'));

        // Activated Tuesday 27th 12:00 local: counting starts there
        $store->forceFill(['status' => StoreStatus::ACTIVE->value])->save();
        $this->assertSame([[null, 2, 'paused', 'onboarding'], [null, 2, 'resumed', 'system']], $this->rows((int) $store->id));

        // Thursday 29th: switched off 10:00 -> 11:00 local
        Carbon::setTestNow(Carbon::parse('2026-10-29 05:00:00', 'UTC'));
        $store->forceFill(['is_open' => false])->save();
        Carbon::setTestNow(Carbon::parse('2026-10-29 06:00:00', 'UTC'));
        $store->forceFill(['is_open' => true])->save();
        Carbon::setTestNow(Carbon::parse('2026-10-30 07:00:00', 'UTC'));

        $this->assertSame(['minutes' => 60, 'from' => '2026-10-27', 'by' => ['owner' => 60, 'platform' => 0]], $this->closed($store, '2026-10-19', '2026-10-30'));
        // The days before the activation still have no answer; the days after it need no `from`
        $this->assertNull($this->closed($store, '2026-10-19', '2026-10-25')['minutes']);
        $this->assertSame(['minutes' => 60, 'from' => null, 'by' => ['owner' => 60, 'platform' => 0]], $this->closed($store, '2026-10-28', '2026-10-30'));
    }

    public function test_a_rejected_store_never_gets_an_answer_and_a_store_suspended_at_the_baseline_is_still_the_platforms(): void
    {
        $rejected = Store::create(['name' => 'Rad etilgan', 'commission_rate' => 10]);
        $rejected->forceFill(['status' => StoreStatus::REJECTED->value])->save();
        Carbon::setTestNow(Carbon::parse('2026-11-21 07:00:00', 'UTC'));
        $this->assertSame([[null, 2, 'paused', 'onboarding']], $this->rows((int) $rejected->id));
        $this->assertSame(['minutes' => null, 'from' => null, 'by' => null], $this->closed($rejected, '2026-10-01', '2026-11-21'));

        // Suspended when the journal was deployed (21 October 12:00 local), activated a day later: 24 platform hours
        DB::table('store_availability_events')->where('store_id', $this->store->id)->delete();
        DB::table('store_availability_events')->insert(['store_id' => $this->store->id, 'track' => 2, 'kind' => 'paused', 'source' => 'baseline', 'at' => '2026-10-21 07:00:00']);
        DB::table('store_availability_events')->insert(['store_id' => $this->store->id, 'track' => 2, 'kind' => 'resumed', 'source' => 'admin', 'at' => '2026-10-22 07:00:00']);
        $this->assertSame(['minutes' => 1440, 'from' => '2026-10-21', 'by' => ['owner' => 0, 'platform' => 1440]], $this->closed($this->store, '2026-10-19', '2026-10-25'));
    }

    // ---- S4 ----

    public function test_the_migration_baseline_is_decided_per_store_and_tells_onboarding_from_a_suspension(): void
    {
        $make = fn (string $name, array $columns) => tap(Store::forceCreate(['name' => $name, 'commission_rate' => 10]), fn (Store $store) => DB::table('stores')->where('id', $store->id)->update($columns));
        $pending = $make('Kutmoqda', ['status' => 'pending']);
        $review = $make("Ko'rilmoqda", ['status' => 'under_review']);
        $rejected = $make('Rad', ['status' => 'rejected']);
        $suspended = $make("To'xtatilgan", ['status' => 'suspended', 'is_open' => false]);
        $locked = $make('Qarzdor', ['status' => 'payment_required']);
        $switchedOff = $make("O'chirilgan", ['status' => 'active', 'is_active' => false]);
        // Far past the first chunk of ids
        $far = Store::forceCreate(['id' => (int) Store::max('id') + 2500, 'name' => 'Uzoq', 'status' => 'active', 'commission_rate' => 10]);
        DB::table('stores')->where('id', $far->id)->update(['is_open' => false]);
        $pausedBranch = Branch::create(['store_id' => $far->id, 'name' => 'Yopiq filial', 'radius_km' => 5]);
        DB::table('branches')->where('id', $pausedBranch->id)->update(['status' => BranchStatus::TEMPORARILY_CLOSED->value]);
        $keptBranch = Branch::create(['store_id' => $this->foreignStore->id, 'name' => 'Jurnali bor', 'radius_km' => 5]);
        DB::table('branches')->where('id', $keptBranch->id)->update(['is_active' => false]);

        // The state at deploy: an empty journal, except a store the new code has already journaled
        DB::table('store_availability_events')->delete();
        DB::table('stores')->where('id', $this->foreignStore->id)->update(['is_open' => false]);
        DB::table('store_availability_events')->insert(['store_id' => $this->foreignStore->id, 'track' => 2, 'kind' => 'resumed', 'source' => 'baseline', 'at' => '2026-10-20 07:00:00']);

        (require database_path(self::MIGRATION))->up();

        $this->assertSame([[null, 2, 'resumed', 'baseline']], $this->rows((int) $this->store->id));
        $this->assertSame([[null, 2, 'paused', 'onboarding']], $this->rows((int) $pending->id));
        $this->assertSame([[null, 2, 'paused', 'onboarding']], $this->rows((int) $review->id));
        $this->assertSame([[null, 2, 'paused', 'onboarding']], $this->rows((int) $rejected->id));
        $this->assertEqualsCanonicalizing([[null, 1, 'closed', 'baseline'], [null, 2, 'paused', 'baseline']], $this->rows((int) $suspended->id));
        $this->assertSame([[null, 2, 'paused', 'baseline']], $this->rows((int) $locked->id));
        $this->assertSame([[null, 2, 'paused', 'baseline']], $this->rows((int) $switchedOff->id));
        $this->assertEqualsCanonicalizing([[null, 1, 'closed', 'baseline'], [$pausedBranch->id, 3, 'paused', 'baseline'], [null, 2, 'resumed', 'baseline']], $this->rows((int) $far->id));
        // Already journaled: left as it is, switch and branches included
        $this->assertSame([[null, 2, 'resumed', 'baseline']], $this->rows((int) $this->foreignStore->id));
        $this->assertSame('2026-10-21 07:00:00', DB::table('store_availability_events')->where('store_id', $pending->id)->value('at'));

        // Run again (a migration that stopped half way): nothing twice
        $count = DB::table('store_availability_events')->count();
        (require database_path(self::MIGRATION))->up();
        $this->assertSame($count, DB::table('store_availability_events')->count());

        // The pending store has no answer; the suspended one is the platform's from the baseline on
        Carbon::setTestNow(Carbon::parse('2026-10-21 09:00:00', 'UTC'));
        $this->assertNull($this->closed($pending, '2026-10-21', '2026-10-21')['minutes']);
        $this->assertSame(['owner' => 0, 'platform' => 120], $this->closed($suspended, '2026-10-21', '2026-10-21')['by']);
    }

    // ---- S2 ----

    public function test_the_reconcile_command_heals_a_lost_row_of_each_track_and_writes_nothing_when_the_journal_is_right(): void
    {
        $this->assertSame(0, Artisan::call('stores:availability-reconcile'));
        $before = DB::table('store_availability_events')->count();
        $this->assertSame(['stores' => Store::count(), 'branches' => Branch::count(), 'written' => 0, 'skipped' => 0], app(AvailabilityReconciler::class)->run());
        $this->assertSame($before, DB::table('store_availability_events')->count());

        // Three changes whose journal rows were lost (written past the model hooks)
        DB::table('stores')->where('id', $this->store->id)->update(['status' => 'suspended', 'is_open' => false]);
        DB::table('branches')->where('id', $this->branch->id)->update(['status' => BranchStatus::TEMPORARILY_CLOSED->value]);
        Carbon::setTestNow(Carbon::parse('2026-10-22 07:00:00', 'UTC'));

        $this->assertSame(3, app(AvailabilityReconciler::class)->run()['written']);
        $this->assertEqualsCanonicalizing(
            [[null, 2, 'resumed', 'baseline'], [null, 2, 'paused', 'system'], [null, 1, 'closed', 'system'], [$this->branch->id, 3, 'paused', 'system']],
            $this->rows((int) $this->store->id),
        );
        $this->assertSame('2026-10-22 07:00:00', DB::table('store_availability_events')->where('source', 'system')->max('at'));
        $this->assertSame(1, DB::table('store_availability_events')->where('store_id', $this->foreignStore->id)->count());
        // Healed: a second run finds nothing
        $this->assertSame(0, app(AvailabilityReconciler::class)->run()['written']);

        // And back, lost again
        DB::table('stores')->where('id', $this->store->id)->update(['status' => 'active', 'is_open' => true]);
        DB::table('branches')->where('id', $this->branch->id)->update(['status' => BranchStatus::ACTIVE->value]);
        $this->assertSame(0, Artisan::call('stores:availability-reconcile'));
        $this->assertStringContainsString('3 ', Artisan::output());
        $this->assertSame(['opened', 'resumed', 'resumed'], DB::table('store_availability_events')->where('store_id', $this->store->id)->where('at', '2026-10-22 07:00:00')->orderByDesc('id')->limit(3)->pluck('kind')->sort()->values()->all());
        $this->assertSame(3, DB::table('store_availability_events')->where('store_id', $this->store->id)->whereIn('kind', ['opened', 'resumed'])->where('source', 'system')->count());

        $scheduled = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->contains(fn ($event) => str_contains((string) $event->command, 'stores:availability-reconcile'));
        $this->assertTrue($scheduled, 'the reconcile runs on the schedule');
    }

    public function test_a_healed_switch_row_is_the_restaurants_own_and_a_healed_status_row_the_platforms(): void
    {
        // The owner's switch went off with its row lost; the status row is fine
        DB::table('stores')->where('id', $this->store->id)->update(['is_open' => false]);
        $this->assertSame(1, app(AvailabilityReconciler::class)->run()['written']);
        Carbon::setTestNow(Carbon::parse('2026-10-22 07:00:00', 'UTC'));
        $by = $this->closed($this->store, '2026-10-21', '2026-10-22')['by'];
        $this->assertSame(0, $by['platform']);
        $this->assertGreaterThan(0, $by['owner']);

        // A lost suspension is the platform's
        DB::table('stores')->where('id', $this->store->id)->update(['is_open' => true, 'status' => 'suspended']);
        $this->assertSame(2, app(AvailabilityReconciler::class)->run()['written']);
        Carbon::setTestNow(Carbon::parse('2026-10-23 07:00:00', 'UTC'));
        $this->assertGreaterThan(0, $this->closed($this->store, '2026-10-22', '2026-10-23')['by']['platform']);
    }

    public function test_the_reconcile_never_starts_the_count_of_an_onboarding_store(): void
    {
        $pending = Store::create(['name' => 'Yangi', 'commission_rate' => 10]);
        // A second one whose first row was lost
        $lost = Store::create(['name' => "Yo'qolgan", 'commission_rate' => 10]);
        DB::table('stores')->where('id', $lost->id)->update(['status' => 'rejected']);
        DB::table('store_availability_events')->where('store_id', $lost->id)->delete();

        Carbon::setTestNow(Carbon::parse('2026-10-22 07:00:00', 'UTC'));
        $this->assertSame(1, app(AvailabilityReconciler::class)->run()['written']);

        $this->assertSame([[null, 2, 'paused', 'onboarding']], $this->rows((int) $pending->id));
        $this->assertSame([[null, 2, 'paused', 'onboarding']], $this->rows((int) $lost->id));
        Carbon::setTestNow(Carbon::parse('2026-10-25 07:00:00', 'UTC'));
        $this->assertSame(['minutes' => null, 'from' => null, 'by' => null], $this->closed($pending, '2026-10-19', '2026-10-25'));
        $this->assertSame(['minutes' => null, 'from' => null, 'by' => null], $this->closed($lost, '2026-10-19', '2026-10-25'));

        // Activated with the row lost: the reconcile writes the first `resumed`, and the count starts there
        DB::table('stores')->where('id', $pending->id)->update(['status' => 'active']);
        $this->assertSame(1, app(AvailabilityReconciler::class)->run()['written']);
        $this->assertSame([[null, 2, 'paused', 'onboarding'], [null, 2, 'resumed', 'system']], $this->rows((int) $pending->id));
        Carbon::setTestNow(Carbon::parse('2026-10-26 07:00:00', 'UTC'));
        $this->assertSame(['minutes' => 0, 'from' => '2026-10-25', 'by' => ['owner' => 0, 'platform' => 0]], $this->closed($pending, '2026-10-19', '2026-10-26'));
    }

    // ---- S3 ----

    public function test_a_throw_anywhere_in_the_journals_hooks_never_reaches_the_save(): void
    {
        $reported = [];
        $this->app->make(ExceptionHandler::class)->reportable(function (\Throwable $e) use (&$reported) {
            $reported[] = $e->getMessage();

            return false;
        });
        // Finding out who did it throws
        $broken = new class extends User
        {
            protected $table = 'users';

            public function isPlatformAccount(): bool
            {
                throw new \RuntimeException('actor broke');
            }
        };
        $broken->forceFill(['id' => $this->owner->id])->exists = true;
        auth()->setUser($broken);

        DB::transaction(function () {
            $this->store->forceFill(['is_open' => false])->save();
            $this->branch->forceFill(['status' => BranchStatus::TEMPORARILY_CLOSED->value])->save();
        });

        $this->assertFalse((bool) $this->store->fresh()->getRawOriginal('is_open'));
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, $this->branch->fresh()->status);
        $this->assertSame(['actor broke', 'actor broke'], $reported);

        // The same for the hooks of a new row and for the flip logic itself
        $reported = [];
        $store = new class extends Store
        {
            public bool $breaks = false;

            public function getAttributes()
            {
                return $this->breaks ? throw new \RuntimeException('attributes broke') : parent::getAttributes();
            }

            public function wasChanged($attributes = null)
            {
                return $this->breaks ? throw new \RuntimeException('attributes broke') : parent::wasChanged($attributes);
            }
        };
        $store->breaks = true;
        $branch = new class extends Branch
        {
            public bool $breaks = false;

            public function getAttributes()
            {
                return $this->breaks ? throw new \RuntimeException('attributes broke') : parent::getAttributes();
            }

            public function wasChanged($attributes = null)
            {
                return $this->breaks ? throw new \RuntimeException('attributes broke') : parent::wasChanged($attributes);
            }
        };
        $branch->breaks = true;
        AvailabilityJournal::storeCreated($store);
        AvailabilityJournal::storeUpdated($store, null);
        AvailabilityJournal::branchCreated($branch);
        AvailabilityJournal::branchUpdated($branch);
        $this->assertSame(array_fill(0, 4, 'attributes broke'), $reported);
    }
}
