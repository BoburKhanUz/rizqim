<?php

namespace Tests\Feature\Auth;

use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Admin\Customers\UserBlocking;
use App\Services\Auth\DeviceService;
use App\Services\Auth\IssuedTokens;
use App\Services\Auth\TokenService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PurgesStores;
use Tests\TestCase;

/**
 * A phone repeating a spent refresh token (RefreshLostAnswerTest) at the same moment as something else, with real
 * connections (forked children, as in ReferralConcurrencyTest). Fixtures are committed and removed in tearDown.
 */
class RefreshLostAnswerConcurrencyTest extends TestCase
{
    use PurgesStores;

    private string $dir;

    private User $person;

    private User $member;

    private Device $device;

    /** The spent token, and the pair whose answer was lost */
    private string $spent;

    private IssuedTokens $lost;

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
        $this->spent = app(TokenService::class)->issuePair($this->person, $this->device)->refreshToken;
        $this->lost = app(TokenService::class)->refresh($this->spent, $this->device->uuid);
    }

    protected function tearDown(): void
    {
        if (isset($this->person)) {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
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
            return $pid;
        }

        static $inherited = [];
        try {
            $inherited[] = DB::connection()->getPdo(); // the parent's socket: kept open, never used here
            DB::purge();
            DB::statement("SET lock_timeout = '60s'"); // a child that waits for its parent fails instead of hanging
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
        pcntl_waitpid($pid, $status);

        return (array) json_decode((string) @file_get_contents("{$this->dir}/{$name}"), true);
    }

    private function repeat(string $name): int
    {
        return $this->refreshInChild($name, $this->spent);
    }

    private function refreshInChild(string $name, string $token): int
    {
        return $this->inChild($name, function () use ($token) {
            $response = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $token, 'device_uuid' => $this->device->uuid]);

            return ['status' => $response->status(), 'reason' => $response->json('data.reason'), 'refresh' => $response->json('data.refresh_token'), 'access' => $response->json('data.token')];
        });
    }

    private function waiting(int $sessions): void
    {
        for ($i = 0; $i < 600; $i++) { // 30 s: a busy machine
            // Of this database only; pg_locks is readable by every role
            $n = (int) DB::selectOne("select count(distinct l.pid) as n from pg_locks l join pg_stat_activity a on a.pid = l.pid where not l.granted and a.datname = current_database()")->n;
            if ($n >= $sessions) {
                return;
            }
            usleep(50_000);
        }
        $this->fail("{$sessions} session(s) should be waiting for a lock");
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
        return ['sign-out' => ['sign-out'], 'sign-out everywhere' => ['everywhere'], 'device revoked' => ['device'], 'account blocked' => ['block'], 'new sign-in' => ['sign-in']];
    }

    private function end(string $how): void
    {
        match ($how) {
            'sign-out' => DB::transaction(fn () => app(TokenService::class)->revokeUserDevice($this->person, $this->device)),
            'everywhere' => DB::transaction(fn () => app(TokenService::class)->revokeAllForUser($this->person)),
            'device' => app(DeviceService::class)->revoke($this->device, $this->person),
            'block' => app(UserBlocking::class)->block($this->person, $this->member, 'sinov'),
            'sign-in' => app(TokenService::class)->issuePair($this->person, $this->device),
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
        usleep(700_000);
        $this->end($how); // a deadlock is an exception here, or an error of the child
        DB::commit();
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
        DB::beginTransaction();
        $issued = app(TokenService::class)->refresh($this->spent, $this->device->uuid);
        $child = $this->inChild('ending', function () use ($how) {
            $this->end($how);

            return ['done' => true];
        });
        $this->waiting(1);
        DB::commit();
        $this->assertSame(['done' => true], $this->answerOf('ending', $child));

        $this->assertNotNull(RefreshToken::whereKey($issued->refreshTokenId)->value('revoked_at'), 'the pair of the repeat outlived the ending');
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
        usleep(500_000);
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
        usleep(700_000);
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
        usleep(700_000);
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

    public function test_a_row_held_for_long_is_a_retryable_answer_and_nothing_is_spent(): void
    {
        DB::beginTransaction();
        User::whereKey($this->person->id)->lockForUpdate()->first();
        $answer = $this->answerOf('repeat', $this->repeat('repeat'));
        DB::commit();

        $this->assertSame([503, 'server_busy'], [$answer['status'] ?? null, $answer['reason'] ?? null], json_encode($answer));
        $this->assertSame([1, 1], [$this->live(), $this->accessTokens()]);
        $this->assertSame(200, $this->answerOf('again', $this->repeat('again'))['status'] ?? null);
    }
}
