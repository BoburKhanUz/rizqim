<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Enums\BranchPauseEndReason;
use App\Domain\Partner\Models\BranchPause;
use App\Domain\Partner\Models\PartnerAlertSettings;
use App\Enums\BranchStatus;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\PhoneVerification;
use App\Models\StoreAvailabilityEvent;
use App\Models\User;
use App\Services\Auth\PhoneOtpService;
use App\Services\Store\BranchService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Phase 8, H2-S3 under real concurrency: two pauses are one, two ends are one, a hand on the branch while its pause ends
 * stands, a branch deleted meanwhile leaves nothing behind, and its SMS numbers stay two. Fixtures are committed and removed in tearDown.
 */
class ManagementConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use PartnerFixtures;

    private const CODES = ['+998930000021', '+998930000022'];

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }
        $this->artisan('migrate', ['--force' => true]);
        Carbon::setTestNow(now()->startOfSecond());
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        if (isset($this->store)) {
            $categoryId = $this->product->category_id;
            $this->purgeStores([$this->store->id], [$this->customer->id]);
            DB::table('features')->where('scope', 'App\\Models\\Store|' . $this->store->id)->delete();
            Category::whereKey($categoryId)->forceDelete();
            PhoneVerification::query()->whereIn('phone', self::CODES)->delete();
        }
        parent::tearDown();
    }

    public function test_pauses_at_the_same_moment_are_one(): void
    {
        $results = $this->race(4, $this->branch, fn (int $i) => $this->ask('POST', $i % 2 === 0 ? $this->owner : $this->manager, ['minutes' => [15, 30, 60, 120][$i]]));
        $this->assertSame(['200', '200', '200', '200'], $results);
        $this->assertSame(1, BranchPause::query()->where('branch_id', $this->branch->id)->count());
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, $this->branch->refresh()->status);
        $this->assertSame(1, $this->flips(), 'closed once');
    }

    public function test_the_clock_the_owner_and_a_second_clock_end_it_once(): void
    {
        for ($round = 0; $round < 3; $round++) {
            $pause = $this->pauseOf($this->branch->refresh(), ['started_at' => now()->subHour(), 'until' => now()->subMinute()]);
            $flips = $this->flips();
            $results = $this->race(4, $this->branch, fn (int $i) => $i < 2 ? Artisan::call('branches:end-pauses') : $this->ask('DELETE', $this->owner));
            $this->assertSame(['0', '0', '200', '200'], $results);
            $this->assertNotNull($pause->refresh()->ended_at);
            $this->assertSame([BranchStatus::ACTIVE, 1], [$this->branch->refresh()->status, $this->flips() - $flips]);
            $this->assertSame(1, AuditLog::query()->where('store_id', $this->store->id)->where('action', 'branch.pause_ended')->count() - $round);
        }
    }

    public function test_a_branch_closed_by_hand_while_its_pause_ends_stays_closed(): void
    {
        for ($round = 0; $round < 6; $round++) {
            // `temporarily_closed` too: the word the branch says already, because of the pause
            $status = $round % 2 === 0 ? BranchStatus::INACTIVE : BranchStatus::TEMPORARILY_CLOSED;
            $this->branch->refresh()->update(['status' => BranchStatus::ACTIVE]);
            $this->pauseOf($this->branch, ['started_at' => now()->subHour(), 'until' => now()->subMinute()]);
            $results = $this->race(3, $this->branch, function (int $i) use ($status, $round) {
                $read = Branch::query()->findOrFail($this->branch->id);
                usleep((($i * 7 + intdiv($round, 2)) % 3) * 40_000); // who waits first differs
                if ($i < 2) {
                    return $i === 0 ? Artisan::call('branches:end-pauses') : $this->ask('DELETE', $this->owner);
                }

                return app(BranchService::class)->update($read, ['status' => $status->value])->status->value;
            });
            $this->assertSame(['0', '200', $status->value], $results);
            $this->assertSame($status, $this->branch->refresh()->status, 'whoever came first');
            $this->assertSame(0, BranchPause::query()->open()->where('branch_id', $this->branch->id)->count());
        }
    }

    public function test_a_pause_longer_by_a_moment_is_not_ended_by_a_command_that_listed_the_old_one(): void
    {
        $this->pauseOf($this->branch, ['started_at' => now()->subHour(), 'until' => now()->subMinute()]);
        $listed = BranchPause::query()->open()->where('branch_id', $this->branch->id)->sole();
        $this->ask('POST', $this->owner, ['minutes' => 30]);
        $this->assertFalse(app(\App\Domain\Partner\Pause\BranchPauses::class)->expire($listed));
        $this->assertSame(BranchStatus::TEMPORARILY_CLOSED, $this->branch->refresh()->status);
    }

    public function test_a_branch_deleted_at_the_moment_of_a_pause_is_gone_with_it(): void
    {
        for ($round = 0; $round < 3; $round++) {
            $doomed = $this->makeBranch($this->store, "Doomed {$round}");
            $results = $this->race(2, $doomed, function (int $i) use ($doomed, $round) {
                usleep(($i + $round) % 2 * 50_000);

                return $i === 0 ? $this->ask('POST', $this->owner, ['minutes' => 15], $doomed) : (string) app(BranchService::class)->delete(Branch::query()->findOrFail($doomed->id));
            });
            $this->assertContains($results[0], ['200', '404']);
            $this->assertSame('', $results[1], 'a pause is no reason to keep a branch');
            $this->assertSame([0, 0], [Branch::query()->whereKey($doomed->id)->count(), BranchPause::query()->where('branch_id', $doomed->id)->count()]);
        }
    }

    public function test_a_branch_somebody_holds_does_not_keep_the_next_one_closed(): void
    {
        $over = ['started_at' => now()->subHour(), 'until' => now()->subMinute()];
        $this->pauseOf($this->branch, ['until' => now()->subMinutes(2)] + $over);
        $this->pauseOf($this->otherBranch, $over);
        $results = $this->race(1, $this->branch, fn () => Artisan::call('branches:end-pauses'), 3_500_000);
        $this->assertSame(['1'], $results, 'it says that it did not end them all');
        $this->assertSame([BranchStatus::TEMPORARILY_CLOSED, BranchStatus::ACTIVE], [$this->branch->refresh()->status, $this->otherBranch->refresh()->status]);
        $this->assertSame(0, Artisan::call('branches:end-pauses'));
        $this->assertSame(BranchStatus::ACTIVE, $this->branch->refresh()->status);
        $this->assertSame([BranchPauseEndReason::EXPIRED], BranchPause::query()->where('store_id', $this->store->id)->pluck('end_reason')->unique()->all());
    }

    // --- The SMS settings

    public function test_two_numbers_confirmed_at_the_same_moment_do_not_become_three(): void
    {
        $this->smsPhones($this->branch, '+998901112233');
        $phones = [self::CODES[0], self::CODES[1]];
        $this->codesTo(...$phones);
        $results = $this->race(2, $this->branch, fn (int $i) => $this->settings('POST', '/sms-phones/confirm', ['phone' => $phones[$i], 'code' => '123456']));
        sort($results);
        $this->assertSame(['200 ', '409 phone_limit'], $results);
        $saved = array_column(PartnerAlertSettings::query()->where('branch_id', $this->branch->id)->sole()->sms_extra_phones, 'phone', 'n');
        $this->assertSame([1, 2], array_keys($saved));
        // The one that found no room did not spend its code
        $late = $saved[2] === $phones[0] ? $phones[1] : $phones[0];
        $this->assertSame(1, PhoneVerification::query()->where('phone', $late)->whereNull('verified_at')->where('attempts', 0)->count());
        $this->assertSame('200 ', $this->settings('DELETE', '/sms-phones/1'));
        $this->assertSame('200 ', $this->settings('POST', '/sms-phones/confirm', ['phone' => $late, 'code' => '123456']));
    }

    public function test_one_number_confirmed_twice_is_there_once(): void
    {
        $this->codesTo(self::CODES[0]);
        $this->assertSame(['200 ', '200 ', '200 '], $this->race(3, $this->branch, fn () => $this->settings('POST', '/sms-phones/confirm', ['phone' => self::CODES[0], 'code' => '123456'])));
        $this->assertSame([self::CODES[0]], array_column(PartnerAlertSettings::query()->where('branch_id', $this->branch->id)->sole()->sms_extra_phones, 'phone'));
        $this->assertSame(1, AuditLog::query()->where('action', 'branch.alert_phone_added')->where('store_id', $this->store->id)->count());
    }

    public function test_the_switch_and_a_number_at_the_same_moment_both_stand(): void
    {
        $this->codesTo(self::CODES[0]);
        $results = $this->race(2, $this->branch, fn (int $i) => $i === 0
            ? $this->settings('PUT', '', ['sms_enabled' => false])
            : $this->settings('POST', '/sms-phones/confirm', ['phone' => self::CODES[0], 'code' => '123456']));
        $this->assertSame(['200 ', '200 '], $results);
        $row = PartnerAlertSettings::query()->where('branch_id', $this->branch->id)->sole();
        $this->assertSame([false, [self::CODES[0]]], [$row->sms_enabled, array_column($row->sms_extra_phones, 'phone')]);
    }

    public function test_settings_changed_while_the_branch_is_deleted_go_with_it(): void
    {
        for ($round = 0; $round < 3; $round++) {
            $doomed = $this->makeBranch($this->store, "Doomed {$round}");
            $results = $this->race(2, $doomed, function (int $i) use ($doomed, $round) {
                usleep(($i + $round) % 2 * 50_000);

                return $i === 0 ? $this->settings('PUT', '', ['sms_enabled' => false], $doomed) : (string) app(BranchService::class)->delete(Branch::query()->findOrFail($doomed->id));
            });
            $this->assertContains($results[0], ['200 ', '404 not_found']);
            $this->assertSame('', $results[1]);
            $this->assertSame([0, 0], [Branch::query()->whereKey($doomed->id)->count(), PartnerAlertSettings::query()->where('branch_id', $doomed->id)->count()]);
        }
    }

    /** A code 123456 for each, as POST .../sms-phones keeps it. */
    private function codesTo(string ...$phones): void
    {
        foreach ($phones as $phone) {
            PhoneVerification::create(['phone' => $phone, 'purpose' => PhoneOtpService::PURPOSE_PARTNER_SMS_PHONE, 'code_hash' => Hash::make('123456'), 'expires_at' => now()->addMinutes(5), 'attempts' => 0]);
        }
    }

    /** @return string its status and reason */
    private function settings(string $method, string $path, array $body = [], ?Branch $branch = null): string
    {
        $this->app['auth']->forgetGuards();
        $answer = $this->actingAs($this->owner, 'sanctum')->json($method, "/api/v1/partner/alert-settings{$path}", ['branch_id' => ($branch ?? $this->branch)->id] + $body);

        return $answer->status() . ' ' . $answer->json('data.reason');
    }

    private function ask(string $method, User $who, array $body = [], ?Branch $branch = null): int
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($who, 'sanctum')->json($method, '/api/v1/owner/branches/' . ($branch ?? $this->branch)->id . '/pause', $body)->status();
    }

    private function flips(): int
    {
        return StoreAvailabilityEvent::query()->where('branch_id', $this->branch->id)->count();
    }

    /**
     * Forked processes on connections of their own, all kept waiting for the branch's row and let go at once (as
     * AlertConcurrencyTest::race).
     *
     * @param  callable(int): mixed  $work
     * @return list<string> what each gave back ('ok' for nothing) or its error
     */
    private function race(int $count, Branch $held, callable $work, int $holdFor = 700_000): array
    {
        $dir = sys_get_temp_dir() . '/rizqim-race-' . uniqid();
        mkdir($dir);
        $pids = [];
        DB::beginTransaction();
        Branch::query()->whereKey($held->id)->lockForUpdate()->first();

        for ($i = 0; $i < $count; $i++) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');
            if ($pid === 0) {
                static $inherited = [];
                try {
                    $inherited[] = DB::connection()->getPdo();
                    DB::purge();
                    // The parent's open transaction is not the child's: what waits for a commit would wait for ever
                    $this->app['db.transactions']->rollback(DB::getDefaultConnection(), 0);
                    $this->app['auth']->forgetGuards();
                    $given = $work($i);
                    $result = is_scalar($given) ? (string) $given : 'ok';
                } catch (\Throwable $e) {
                    $result = 'error: ' . $e->getMessage();
                }
                file_put_contents("{$dir}/{$i}", $result);
                DB::disconnect();
                posix_kill(getmypid(), SIGKILL);
                exit(0);
            }
            $pids[] = $pid;
        }

        usleep($holdFor);
        DB::commit();
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        $results = array_map(fn (int $i) => (string) @file_get_contents("{$dir}/{$i}"), range(0, $count - 1));
        array_map('unlink', glob("{$dir}/*") ?: []);
        rmdir($dir);

        return $results;
    }
}
