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
use Illuminate\Cache\RateLimiter;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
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

    /** H3a: two installs type the one code of the bot at the same moment (the test's locks are each process's own: the row decides) */
    public function test_a_code_of_the_bot_typed_twice_at_once_opens_one_session(): void
    {
        $this->holder->forceFill(['telegram_id' => (string) random_int(7_000_000_000, 7_999_999_999)])->save();
        $this->anonymous('/auth/phone/send-code', ['phone' => $this->phone, 'client' => 'customer_mobile', 'channel' => 'auto'])->assertOk()->assertJsonPath('data.channel', 'telegram');
        preg_match('/\d{6}/', (string) end($this->bot)['params']['text'], $code);
        $enter = fn (string $uuid) => $this->slowly('update "phone_verifications"', 0, 700_000, fn () => $this->anonymous('/auth/phone/verify',
            ['phone' => $this->phone, 'code' => $code[0], 'channel' => 'telegram', 'device' => $this->device($uuid)]));

        $statuses = array_column($this->together([fn () => $enter(self::DEVICE), fn () => $enter(self::OTHER_DEVICE)]), 'status');
        sort($statuses);
        $this->assertSame([200, 422], $statuses);
        $this->assertSame(1, RefreshToken::where('user_id', $this->holder->id)->count());
    }

    /** @return array<string, array{list<string>, bool, int, int}> the channels asked for, whether the bot is blocked, the SMS and the codes of the bot that go */
    public static function asksAtOnce(): array
    {
        return [
            'sms twice' => [['sms', 'sms'], false, 1, 0],
            'the bot twice' => [['auto', 'auto'], false, 0, 1],
            'a fallback and an sms' => [['auto', 'sms'], true, 1, 0],
            'two fallbacks' => [['auto', 'auto'], true, 1, 0],
        ];
    }

    /** H3a: one SMS and one code of the bot a minute for a phone, also when both requests found the minute free (OtpSendLimits) */
    #[DataProvider('asksAtOnce')]
    public function test_codes_asked_for_at_once_are_one_a_minute(array $channels, bool $blocked, int $sms, int $bot): void
    {
        $this->holder->forceFill(['telegram_id' => (string) random_int(7_000_000_000, 7_999_999_999)])->save();
        $this->telegramAnswer = $blocked ? fn () => Http::response(['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was blocked by the user'], 403) : null;
        // The route's limits on, counted where both processes see them
        $this->withMiddleware(ThrottleRequests::class);
        config(['cache.limiter' => 'database']);
        (new \ReflectionProperty(RateLimiter::class, 'cache'))->setValue($this->app->make(RateLimiter::class), $this->app->make('cache')->store('database'));
        $before = DB::table('cache')->pluck('key')->all();

        try {
            // The first thing counted is the address, after the phone's minute was looked at: there both stand still
            $answers = $this->together(array_map(fn (string $channel) => fn () => $this->slowly('insert into "cache"', 0, 700_000,
                fn () => $this->anonymous('/auth/phone/send-code', ['phone' => $this->phone, 'client' => 'customer_mobile', 'channel' => $channel])), $channels));
        } finally {
            DB::table('cache')->whereNotIn('key', $before)->delete();
        }

        $statuses = array_column($answers, 'status');
        sort($statuses);
        $this->assertSame([200, 429], $statuses, json_encode($answers));
        $codes = DB::table('phone_verifications')->where('phone', $this->phone)->pluck('purpose');
        $this->assertSame([$sms, $bot], [$codes->filter(fn ($purpose) => $purpose === null)->count(), $codes->filter()->count()]);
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
