<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\DeviceService;
use App\Services\Auth\TokenService;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PurgesStores;
use Tests\TestCase;

/**
 * Review of C0-S2, m4 and m6, under real processes with a connection each: a token of an older session is presented on
 * an install at the moment somebody signs in on it again. Fixtures are committed and removed in tearDown.
 */
class SessionEndConcurrencyTest extends TestCase
{
    use CustomerAppFlow;
    use PurgesStores;

    private const COMMIT = 'the first commit';

    private string $dir;

    private string $phone;

    private User $holder;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpCustomerApp();
        $this->phone = '+99894' . random_int(1000000, 9999999);
        $this->dir = sys_get_temp_dir() . '/rizqim-session-end-' . uniqid();
        mkdir($this->dir);
        $this->holder = $this->customer($this->phone);
    }

    protected function tearDown(): void
    {
        if (isset($this->holder)) {
            $ids = [$this->holder->id];
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $ids)->delete();
            DB::table('phone_verifications')->where('phone', $this->phone)->delete();
            foreach (['device_account_links', 'sign_in_notices', 'refresh_tokens', 'devices'] as $table) {
                DB::table($table)->whereIn('user_id', $ids)->delete();
            }
            $this->purgeStores([], $ids);
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function ends(): array
    {
        return ['a refresh with it' => ['/auth/refresh'], 'a sign-out with it' => ['/auth/logout']];
    }

    #[DataProvider('ends')]
    public function test_a_spent_token_at_the_moment_of_a_new_sign_in_leaves_the_install_known(string $uri): void
    {
        $old = $this->signInAsMine($this->phone);
        $body = ['refresh_token' => $old['refresh_token'], 'device_uuid' => $old['device']['uuid']];
        $next = $this->anonymous('/auth/refresh', $body)->assertOk()->json('data');
        $this->as($next['token'], 'GET', '/user')->assertOk();
        $since = now()->subDays(3)->startOfSecond();
        DeviceAccountLink::where('user_id', $this->holder->id)->update(['first_seen_at' => $since]);
        RefreshToken::where('user_id', $this->holder->id)->whereNotNull('used_at')->update(['used_at' => now()->subDay()]);

        foreach (['the sign-in first', 'the token first'] as $n => $order) {
            // The session on the install ran out by itself: nothing alive keeps it known but the sign-in now being opened
            RefreshToken::where('user_id', $this->holder->id)->whereNull('used_at')->update(['expires_at' => now()->subMinute()]);
            $code = $this->codeFor($this->phone);
            // The sign-in stops with the devices row locked. The token's request comes in its middle, or has ended the
            // token's family before it and forgets the install in its middle
            [$signIn] = $this->together([
                fn () => $this->slowly('update "devices"', $n === 0 ? 0 : 300_000, 1_500_000, fn () => $this->verify($this->phone, null, $code)),
                fn () => $this->slowly(self::COMMIT, $n === 0 ? 300_000 : 0, 1_000_000, fn () => $this->anonymous($uri, $body)),
            ]);
            $this->assertSame(200, $signIn['status'], json_encode($signIn['body']));

            $link = DeviceAccountLink::where('user_id', $this->holder->id)->sole();
            $this->assertNull($link->revoked_at, $order);
            $this->assertEquals($since, $link->first_seen_at, $order);
            $this->as($signIn['body']['data']['token'], 'GET', '/user')->assertOk();
        }
    }

    /**
     * The sign-in holds the devices row and wants the refresh tokens; the sign-out holds the token and wants the row.
     */
    public function test_a_sign_in_and_a_sign_out_of_one_install_end_well_together(): void
    {
        $device = Device::create(['user_id' => $this->holder->id, 'type' => 'web', 'name' => 'Panel', 'push_token' => 'push-of-the-panel']);
        $issued = app(TokenService::class)->issuePair($this->holder, $device);

        $answers = $this->together([
            fn () => $this->slowly('for update', 0, 600_000, function () use ($device) {
                app(DeviceService::class)->signIn($this->holder, ['type' => 'web', 'uuid' => $device->uuid, 'name' => 'Panel']);

                return response()->json([]);
            }, 'from "devices"'),
            fn () => $this->slowly('for update', 0, 600_000, fn () => $this->anonymous('/auth/logout', ['refresh_token' => $issued->refreshToken]), 'from "refresh_tokens"'),
        ]);

        $this->assertSame([200, 200], array_column($answers, 'status'), json_encode($answers));
        $this->assertGreaterThan(0, array_sum(array_column($answers, 'rolled_back')), 'the two never met');
        $this->assertSame(1, Device::where('user_id', $this->holder->id)->count());
    }

    /**
     * $request begins after $before; after its first statement with $sql (and $also), or its first commit, it stands
     * still for $hold.
     */
    private function slowly(string $sql, int $before, int $hold, callable $request, string $also = ''): mixed
    {
        usleep($before);
        $seen = false;
        Event::listen(TransactionCommitted::class, function ($event) use ($sql, $hold, &$seen) {
            if (!$seen && $sql === self::COMMIT && $event->connection->transactionLevel() === 0) {
                $seen = true;
                usleep($hold);
            }
        });
        DB::listen(function ($query) use ($sql, $also, $hold, &$seen) {
            if (!$seen && str_contains($query->sql, $sql) && str_contains($query->sql, $also)) {
                $seen = true;
                usleep($hold);
            }
        });

        return $request();
    }

    /**
     * Each request in a process of its own.
     *
     * @param  list<callable>  $requests
     * @return list<array{status: int, body: array<string, mixed>, rolled_back: int}>
     */
    private function together(array $requests): array
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        $pids = [];
        foreach ($requests as $i => $request) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');
            if ($pid === 0) {
                $this->runChild($i, $request);
            }
            $pids[] = $pid;
        }
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_map(fn (int $i) => (array) json_decode((string) @file_get_contents("{$this->dir}/{$i}"), true), array_keys($requests));
    }

    /** In the child: a connection of its own, its answer in a file, and an exit that skips PHPUnit's shutdown */
    private function runChild(int $i, callable $request): never
    {
        static $inherited = [];

        try {
            $inherited[] = DB::connection()->getPdo();
            DB::purge();
            $this->app['auth']->forgetGuards();
            $rolledBack = 0;
            Event::listen(TransactionRolledBack::class, function () use (&$rolledBack) {
                $rolledBack++;
            });
            $response = $request();
            file_put_contents("{$this->dir}/{$i}", json_encode([
                'status' => $response->getStatusCode(), 'body' => json_decode((string) $response->getContent(), true),
                'rolled_back' => $rolledBack,
            ]));
        } catch (\Throwable $e) {
            file_put_contents("{$this->dir}/{$i}", json_encode(['status' => 0, 'body' => ['error' => (string) $e], 'rolled_back' => 0]));
        }

        DB::disconnect();
        posix_kill(getmypid(), SIGKILL);
        exit(0);
    }
}
