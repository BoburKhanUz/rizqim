<?php

namespace Tests\Feature\Auth;

use App\Domain\Account\Deletion\AccountEraser;
use App\Domain\CustomerApp\Identity\AppSessions;
use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Admin\Customers\UserBlocking;
use App\Services\Auth\DeviceService;
use App\Services\Auth\IssuedTokens;
use App\Services\Auth\TokenService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PurgesStores;
use Tests\TestCase;

/**
 * A phone repeating a spent refresh token (RefreshLostAnswerTest) at the same moment as something else, with real
 * connections (forked children, as in ReferralConcurrencyTest). Fixtures are committed and removed in tearDown.
 *
 * Nothing here is timed: the parent goes on when the child is blocked (waiting) or has given way once (hasMet). And
 * nothing here waits for ever: a lock taken without NOWAIT where spend() must not wait ends as a failure in seconds.
 */
class RefreshLostAnswerConcurrencyTest extends TestCase
{
    use PurgesStores;

    /** Seconds one statement may wait for a lock, in the parent and in a child */
    private const LONGEST_WAIT = 20;

    private string $dir;

    private User $person;

    private User $member;

    private Device $device;

    /** Another phone of the person, never signed in on */
    private Device $other;

    /** The spent token, and the pair whose answer was lost */
    private string $spent;

    private IssuedTokens $lost;

    /** @var array<int, int> children not waited for yet */
    private array $children = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->dir = sys_get_temp_dir() . '/rizqim-refresh-' . uniqid();
        mkdir($this->dir);
        $this->person = User::create(['name' => 'Kuryer', 'role' => UserRole::CUSTOMER]);
        $this->member = User::create(['name' => 'Yordam', 'role' => UserRole::CUSTOMER]);
        $this->device = app(DeviceService::class)->register($this->person, ['type' => DeviceType::COURIER->value]);
        $this->other = app(DeviceService::class)->register($this->person, ['type' => DeviceType::CUSTOMER_MOBILE->value]);
        $this->spent = app(TokenService::class)->issuePair($this->person, $this->device)->refreshToken;
        $this->lost = app(TokenService::class)->refresh($this->spent, $this->device->uuid);
        DB::statement("SET lock_timeout = '" . self::LONGEST_WAIT . "s'");
    }

    protected function tearDown(): void
    {
        if (isset($this->person)) {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($this->children as $pid) { // of a test that failed half way
                posix_kill($pid, SIGKILL);
                pcntl_waitpid($pid, $status);
            }
            $ids = [$this->person->id, $this->member->id];
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $ids)->where('tokenable_type', $this->person->getMorphClass())->delete();
            DB::table('refresh_tokens')->whereIn('user_id', $ids)->delete();
            DB::table('devices')->whereIn('user_id', $ids)->delete();
            $this->purgeStores([], $ids);
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    /** In a child with a connection of its own; what $work returns, or its exception, is written to a file */
    private function inChild(string $name, callable $work): int
    {
        $pid = pcntl_fork();
        $this->assertNotSame(-1, $pid, 'fork failed');
        if ($pid !== 0) {
            return $this->children[$pid] = $pid;
        }

        static $inherited = [];
        try {
            $inherited[] = DB::connection()->getPdo(); // the parent's socket: kept open, never used here
            DB::purge();
            DB::statement("SET lock_timeout = '" . self::LONGEST_WAIT . "s'");
            // One byte for every attempt that was rolled back (hasMet, metTimes)
            Event::listen(TransactionRolledBack::class, fn () => file_put_contents("{$this->dir}/{$name}.met", '.', FILE_APPEND));
            $this->app['auth']->forgetGuards();
            $answer = $work();
        } catch (\Throwable $e) {
            $answer = ['error' => $e::class . ': ' . $e->getMessage()];
        }
        file_put_contents("{$this->dir}/{$name}", json_encode($answer));
        DB::disconnect();
        posix_kill(getmypid(), SIGKILL);
        exit(0);
    }

    /**
     * @return array<string, mixed>
     */
    private function answerOf(string $name, int $pid): array
    {
        for ($until = hrtime(true) + 3 * self::LONGEST_WAIT * 1_000_000_000; pcntl_waitpid($pid, $status, WNOHANG) === 0; usleep(20_000)) {
            if (hrtime(true) > $until) {
                $this->fail("The child '{$name}' does not end");
            }
        }
        unset($this->children[$pid]);

        return (array) json_decode((string) @file_get_contents("{$this->dir}/{$name}"), true);
    }

    /** $patiently: gives way for longer than a phone's request does, so a busy machine does not end the attempts early */
    private function repeat(string $name, bool $patiently = true): int
    {
        return $this->refreshInChild($name, $this->spent, $patiently);
    }

    private function refreshInChild(string $name, string $token, bool $patiently = true, ?string $lockTimeout = null): int
    {
        return $this->inChild($name, function () use ($token, $patiently, $lockTimeout) {
            if ($patiently) {
                config(['auth.tokens.refresh_lock_wait_ms' => 1000 * self::LONGEST_WAIT]);
            }
            if ($lockTimeout !== null) {
                DB::statement("SET lock_timeout = '{$lockTimeout}'");
            }
            $response = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $token, 'device_uuid' => $this->device->uuid]);

            return ['status' => $response->status(), 'reason' => $response->json('data.reason'), 'refresh' => $response->json('data.refresh_token'), 'access' => $response->json('data.token')];
        });
    }

    /** Sessions of this database that wait for a lock now; pg_locks is readable by every role */
    private function blocked(): int
    {
        // In a transaction (the parent's) pg_stat_activity is what it was when first read there: a child that connected
        // since would never be seen
        DB::select('select pg_stat_clear_snapshot()');

        return (int) DB::selectOne("select count(distinct l.pid) as n from pg_locks l join pg_stat_activity a on a.pid = l.pid where not l.granted and a.datname = current_database()")->n;
    }

    private function waiting(int $sessions): void
    {
        $this->until(fn () => $this->blocked() >= $sessions, "{$sessions} session(s) should be waiting for a lock");
    }

    /**
     * The refresh in the child has reached the row the parent holds: it was rolled back once and tries again. Or it
     * waits there, which it must not: the parent goes on into the deadlock and the test fails.
     */
    private function hasMet(string $name): void
    {
        $this->until(fn () => $this->metTimes($name) > 0 || $this->blocked() > 0, "The child '{$name}' should have met the parent's lock");
    }

    private function metTimes(string $name): int
    {
        return strlen((string) @file_get_contents("{$this->dir}/{$name}.met"));
    }

    private function until(callable $true, string $message): void
    {
        for ($until = hrtime(true) + 30_000_000_000; !$true(); usleep(20_000)) { // 30 s: a busy machine
            if (hrtime(true) > $until) {
                $this->fail($message);
            }
        }
    }

    private function live(): int
    {
        return RefreshToken::where('user_id', $this->person->id)->whereNull('revoked_at')->whereNull('used_at')->count();
    }

    private function accessTokens(): int
    {
        return PersonalAccessToken::where('tokenable_id', $this->person->id)->where('name', TokenService::ACCESS_TOKEN_NAME)->count();
    }

    private function assertAllEnded(): void
    {
        $this->assertSame(0, RefreshToken::where('user_id', $this->person->id)->whereNull('revoked_at')->count());
        $this->assertSame(0, $this->accessTokens());
    }

    public function test_two_repeats_at_once_leave_one_valid_pair_and_nobody_signed_out(): void
    {
        DB::beginTransaction();
        RefreshToken::where('token_hash', TokenService::hash($this->spent))->lockForUpdate()->first();
        $a = $this->repeat('a');
        $b = $this->repeat('b');
        $this->waiting(2);
        DB::commit();
        $answers = [$this->answerOf('a', $a), $this->answerOf('b', $b)];

        $this->assertSame([200, 200], array_column($answers, 'status'), json_encode($answers));
        $this->assertSame([1, 1], [$this->live(), $this->accessTokens()]);
        $this->assertSame(2, RefreshToken::where('token_hash', TokenService::hash($this->spent))->sole()->grace_uses);

        // One of the two answers is that pair, and it works
        $valid = array_values(array_filter($answers, fn (array $answer) => PersonalAccessToken::findToken($answer['access']) !== null));
        $this->assertCount(1, $valid);
        $this->withToken($valid[0]['access'])->getJson('/api/v1/user')->assertOk();
        app(TokenService::class)->refresh($valid[0]['refresh'], $this->device->uuid);
        $this->assertSame(1, $this->live());
    }

    /**
     * What may end the sessions of a phone at the moment it repeats.
     *
     * @return array<string, array{string}>
     */
    public static function endings(): array
    {
        return [
            'sign-out' => ['sign-out'], 'sign-out with the spent token' => ['spent'], 'sign-out everywhere' => ['everywhere'],
            'deletion of the account asked for' => ['deletion'], 'tokens of an erased account swept' => ['sweep'],
            'app sessions ended' => ['app'], 'sessions closed by the support' => ['close'], 'other phones signed out' => ['others'],
            'device revoked' => ['device'], 'account blocked' => ['block'], 'new sign-in' => ['sign-in'],
        ];
    }

    /** Called without a transaction in production: every statement commits by itself (TokenController, PhoneVerificationController) */
    private const BY_STATEMENT = ['sign-out', 'everywhere', 'app', 'sweep'];

    private function end(string $how): void
    {
        $tokens = app(TokenService::class);
        match ($how) {
            'sign-out' => $tokens->revokeUserDevice($this->person, $this->device),
            'spent' => $this->withoutToken()->postJson('/api/v1/auth/logout', ['refresh_token' => $this->spent])->assertOk(),
            'everywhere' => $tokens->revokeAllForUser($this->person),
            'deletion' => DB::transaction(fn () => $tokens->revokeAllForUser($this->person)),
            'sweep' => app(AccountEraser::class)->sweepTokens([$this->person->id]),
            'app' => $tokens->revokeAppSessions($this->person),
            'close' => app(UserBlocking::class)->closeSessions($this->person),
            'others' => DB::transaction(fn () => AppSessions::closeOthers($this->person, $this->other)),
            'device' => app(DeviceService::class)->revoke($this->device, $this->person),
            'block' => app(UserBlocking::class)->block($this->person, $this->member, 'sinov'),
            'sign-in' => $tokens->issuePair($this->person, $this->device),
            default => throw new \LogicException($how),
        };
    }

    /**
     * The ending has reached the lost pair's row and goes on to the spent token's, which the repeat holds: the repeat
     * must not wait for the first while it holds the second.
     */
    #[DataProvider('endings')]
    public function test_a_repeat_gives_way_to_what_ends_the_session(string $how): void
    {
        DB::beginTransaction();
        RefreshToken::whereKey($this->lost->refreshTokenId)->lockForUpdate()->first();
        $child = $this->repeat('repeat');
        $this->hasMet('repeat');
        if (in_array($how, self::BY_STATEMENT, true)) {
            // The transaction opened above stands for the one statement that holds both rows, and ends with it
            DB::listen(function (QueryExecuted $query) {
                if (DB::transactionLevel() > 0 && str_starts_with($query->sql, 'update "refresh_tokens"')) {
                    DB::commit();
                }
            });
        }
        $this->end($how); // a deadlock is an exception here, or an error of the child
        $this->assertSame(in_array($how, self::BY_STATEMENT, true) ? 0 : 1, DB::transactionLevel());
        if (DB::transactionLevel() > 0) {
            DB::commit();
        }
        $answer = $this->answerOf('repeat', $child);

        $this->assertSame(401, $answer['status'] ?? null, json_encode($answer));
        if ($how === 'sign-in') {
            // As today: a dead token presented again ends its own family, not the new sign-in's
            $this->assertSame([1, 1], [$this->live(), $this->accessTokens()]);
        } else {
            $this->assertAllEnded();
        }
    }

    /**
     * The other order: the repeat has issued its pair but not committed, the ending waits for it. The new pair ends too.
     */
    #[DataProvider('endings')]
    public function test_what_ends_the_session_also_ends_the_pair_of_a_repeat_in_progress(string $how): void
    {
        $this->endDuringRefreshOf($this->spent, $how);
    }

    /**
     * The same while the lost pair is used after all: its refresh token is being spent, the older one is free.
     */
    #[DataProvider('endings')]
    public function test_what_ends_the_session_also_ends_the_pair_of_a_refresh_in_progress(string $how): void
    {
        $this->endDuringRefreshOf($this->lost->refreshToken, $how);
    }

    private function endDuringRefreshOf(string $token, string $how): void
    {
        DB::beginTransaction();
        $issued = app(TokenService::class)->refresh($token, $this->device->uuid);
        $child = $this->inChild('ending', function () use ($how) {
            $this->end($how);

            return ['done' => true];
        });
        $this->waiting(1);
        DB::commit();
        $this->assertSame(['done' => true], $this->answerOf('ending', $child));

        $this->assertSame(0, RefreshToken::whereKey($issued->refreshTokenId)->whereNull('revoked_at')->count(), 'the new pair outlived the ending');
        $this->assertNull(PersonalAccessToken::findToken($issued->accessToken));
        if ($how === 'sign-in') {
            $this->assertSame([1, 1], [$this->live(), $this->accessTokens()]);
        } else {
            $this->assertAllEnded();
        }
    }

    public function test_the_lost_pairs_first_use_and_a_repeat_at_once_never_leave_two_pairs(): void
    {
        // The refresh token of the pair is being spent (its row is held): the repeat waits its turn and is a replay
        DB::beginTransaction();
        $next = app(TokenService::class)->refresh($this->lost->refreshToken, $this->device->uuid);
        $child = $this->repeat('repeat');
        $this->hasMet('repeat');
        DB::commit();
        $answer = $this->answerOf('repeat', $child);

        $this->assertSame([401, 'refresh_reused'], [$answer['status'] ?? null, $answer['reason'] ?? null], json_encode($answer));
        $this->assertAllEnded();
        $this->assertNull(PersonalAccessToken::findToken($next->accessToken));
    }

    public function test_a_first_refresh_gives_way_to_its_device_being_revoked(): void
    {
        // The revocation has written the devices row and goes on to the refresh token, which the refresh holds
        DB::beginTransaction();
        Device::whereKey($this->device->id)->update(['revoked_at' => now()]);
        $child = $this->refreshInChild('refresh', $this->lost->refreshToken);
        $this->hasMet('refresh');
        app(TokenService::class)->revokeDevice($this->device);
        DB::commit();
        $answer = $this->answerOf('refresh', $child);

        $this->assertSame(401, $answer['status'] ?? null, json_encode($answer));
        $this->assertAllEnded();
    }

    public function test_a_replay_gives_way_to_a_sign_out(): void
    {
        // A web session: past the 30 seconds the spent token is a replay, which revokes the whole family
        Device::whereKey($this->device->id)->update(['type' => DeviceType::WEB->value]);
        RefreshToken::where('token_hash', TokenService::hash($this->spent))->update(['used_at' => now()->subHour()]);

        DB::beginTransaction();
        RefreshToken::whereKey($this->lost->refreshTokenId)->lockForUpdate()->first();
        $child = $this->repeat('repeat');
        $this->hasMet('repeat');
        app(TokenService::class)->revokeAllForUser($this->person);
        DB::commit();
        $answer = $this->answerOf('repeat', $child);

        $this->assertSame(401, $answer['status'] ?? null, json_encode($answer));
        $this->assertAllEnded();
    }

    public function test_a_sign_in_waits_for_the_refresh_token_before_it_takes_the_access_token(): void
    {
        // The other way round it would hold the access token that a refresh in progress deletes next
        DB::beginTransaction();
        RefreshToken::whereKey($this->lost->refreshTokenId)->lockForUpdate()->first();
        $child = $this->inChild('sign-in', function () {
            $this->end('sign-in');

            return ['done' => true];
        });
        $this->waiting(1);
        $free = PersonalAccessToken::whereKey(PersonalAccessToken::findToken($this->lost->accessToken)?->id)->lock('for update nowait')->first();
        DB::commit();

        $this->assertNotNull($free);
        $this->assertSame(['done' => true], $this->answerOf('sign-in', $child));
        $this->assertSame([1, 1], [$this->live(), $this->accessTokens()]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rowsHeld(): array
    {
        return ['the account' => ['users'], 'the device' => ['devices'], 'the refresh token of the pair' => ['refresh_tokens'], 'its access token' => ['personal_access_tokens']];
    }

    #[DataProvider('rowsHeld')]
    public function test_a_row_held_for_long_is_a_retryable_answer_and_nothing_is_spent(string $table): void
    {
        DB::beginTransaction();
        DB::table($table)->where('id', match ($table) {
            'users' => $this->person->id,
            'devices' => $this->device->id,
            'refresh_tokens' => $this->lost->refreshTokenId,
            default => PersonalAccessToken::findToken($this->lost->accessToken)?->id,
        })->lockForUpdate()->sole();
        $child = $this->repeat('repeat', false);
        // It never waits for the row while it holds the spent token's: seen at once, not when the wait times out
        while (!is_file("{$this->dir}/repeat")) {
            $this->assertSame(0, $this->blocked(), "waits for {$table} while it holds the spent token");
            usleep(10_000);
        }
        $answer = $this->answerOf('repeat', $child);
        DB::commit();

        $this->assertSame([503, 'server_busy'], [$answer['status'] ?? null, $answer['reason'] ?? null], json_encode($answer));
        $this->assertSame([1, 1], [$this->live(), $this->accessTokens()]);
        // Every attempt is an ERROR line in the log of PostgreSQL
        $this->assertLessThanOrEqual(16, $this->metTimes('repeat'));
        $this->assertSame(200, $this->answerOf('again', $this->repeat('again'))['status'] ?? null);
    }

    public function test_a_lock_timeout_does_not_multiply_with_the_attempts(): void
    {
        // The spent token's row is the one it does wait for: here one second (lock_timeout) in every attempt
        DB::beginTransaction();
        RefreshToken::where('token_hash', TokenService::hash($this->spent))->lockForUpdate()->sole();
        $answer = $this->answerOf('repeat', $this->refreshInChild('repeat', $this->spent, false, '1s'));
        DB::commit();

        $this->assertSame([503, 'server_busy'], [$answer['status'] ?? null, $answer['reason'] ?? null], json_encode($answer));
        $this->assertLessThanOrEqual(3, $this->metTimes('repeat'));
        $this->assertSame([1, 1], [$this->live(), $this->accessTokens()]);
    }
}
