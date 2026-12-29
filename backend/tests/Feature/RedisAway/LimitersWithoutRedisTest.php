<?php

namespace Tests\Feature\RedisAway;

use App\Services\Admin\AdminLoginLockout;
use App\Services\Auth\PermissionService;
use App\Support\RedisAway\StandInLimiter;
use App\Support\RedisAway\ThrottleWithoutRedis;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use ReflectionProperty;
use Tests\Feature\PosSync\PosSyncFixtures;
use Tests\TestCase;

/** Redis is away: the limits of load let everybody through, the guards against guessing go on counting in the database */
class LimitersWithoutRedisTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;
    use WithoutRedis;

    public function test_every_named_limit_has_a_decision(): void
    {
        $registered = array_keys((new ReflectionProperty(RateLimiter::class, 'limiters'))->getValue($this->app->make(RateLimiter::class)));
        $decided = [...ThrottleWithoutRedis::OPEN, ...ThrottleWithoutRedis::COUNTED];
        $this->assertSame([], array_values(array_diff($registered, $decided)), 'Add the limit to OPEN or COUNTED of ThrottleWithoutRedis');
        $this->assertSame([], array_values(array_diff($decided, $registered)), 'A limit that is no more');
        $this->assertSame([], array_intersect(ThrottleWithoutRedis::OPEN, ThrottleWithoutRedis::COUNTED));
    }

    public function test_a_limit_of_load_is_off_and_said_once_and_a_guard_still_counts(): void
    {
        $limiter = $this->app->make(RateLimiter::class);
        $this->assertInstanceOf(StandInLimiter::class, $limiter);
        $limiter->for('api', fn () => Limit::perMinute(2)->by('one'));
        $limiter->for('staff-session', fn () => Limit::perMinute(2)->by('one'));
        Route::get('/_t/open', fn () => 'ok')->middleware('throttle:api');
        Route::get('/_t/guard', fn () => 'ok')->middleware('throttle:staff-session');
        Route::get('/_t/screen', fn () => 'ok')->middleware('throttle:90,1');
        Route::get('/_t/six', fn () => 'ok')->middleware('throttle:6,1');
        $this->takeRedisAway();
        Log::spy();

        foreach (range(1, 6) as $_) {
            $this->newProcess();
            $this->get('/_t/open')->assertOk();
            $this->get('/_t/screen')->assertOk();
            $this->get('/_t/six')->assertOk();
        }
        $this->get('/_t/six')->assertStatus(429);
        $this->get('/_t/guard')->assertOk();
        $this->newProcess();
        $this->get('/_t/guard')->assertOk();
        $this->newProcess();
        $this->get('/_t/guard')->assertStatus(429)->assertHeader('Retry-After');

        Log::shouldHaveReceived('error')->once();
        Log::shouldNotHaveReceived('warning');
    }

    public function test_guessing_a_pin_locks_the_person_out(): void
    {
        $this->setUpPosSync();
        $this->takeRedisAway();
        $try = function (string $pin) {
            $this->newProcess();
            $this->flushHeaders();

            return $this->withBearer($this->cashierToken)->withHeader('Idempotency-Key', (string) Str::uuid())
                ->postJson('/api/v1/pos/approvals', ['permission' => 'pos.refund', 'user_id' => $this->manager->id, 'pin' => $pin]);
        };
        foreach (range(1, (int) config('auth.pin.max_attempts')) as $_) {
            $last = $try('0000');
        }
        $this->assertSame(429, $last->getStatusCode(), $last->getContent());
        // The right PIN does not open it either
        $this->assertSame(429, $try(self::MANAGER_PIN)->getStatusCode());
    }

    public function test_guessing_an_admin_password_locks_the_account(): void
    {
        $this->takeRedisAway();
        $locked = false;
        foreach (range(1, (int) config('admin.login.max_attempts', 5)) as $_) {
            $this->newProcess();
            $locked = $this->app->make(AdminLoginLockout::class)->fail(AdminLoginLockout::PASSWORD, 'email:x', '10.0.0.1');
        }
        $this->assertTrue($locked);
        $this->newProcess();
        $this->assertGreaterThan(0, $this->app->make(AdminLoginLockout::class)->lockedFor(AdminLoginLockout::PASSWORD, 'email:x', '10.0.0.1'));
    }

    public function test_a_permission_taken_away_meanwhile_is_gone_at_once_and_owed_to_redis(): void
    {
        $this->setUpPosSync();
        $this->takeRedisAway();
        $permission = \App\Enums\Permission::POS_TAKE_PAYMENT;
        $can = function () use ($permission): bool {
            $this->newProcess();

            return $this->app->make(PermissionService::class)->has($this->cashier->fresh(), $permission);
        };
        $this->assertTrue($can());
        $this->app->make(PermissionService::class)->setOverride($this->store, \App\Enums\UserRole::CASHIER, $permission, false, $this->owner);
        $this->assertFalse($can());
        $this->assertDatabaseHas('cache', ['key' => 'redis-owed:' . sha1('cache|' . config('cache.prefix') . "permissions:overrides:store_{$this->store->id}|")]);
        $this->app->make(PermissionService::class)->setOverride($this->store, \App\Enums\UserRole::CASHIER, $permission, null, $this->owner);
        $this->assertTrue($can());
    }
}
