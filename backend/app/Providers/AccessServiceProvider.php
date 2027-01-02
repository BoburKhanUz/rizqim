<?php

namespace App\Providers;

use App\Auth\AdminTokenGuard;
use App\Auth\DeviceTokenGuard;
use App\Auth\SanctumTokenGuard;
use App\Domain\ClientErrors\ClientErrorLimits;
use App\Enums\Permission;
use App\Models\Device;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use Illuminate\Auth\RequestGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * P1-12 access layer: the `device` guard for paired terminals, device-bound token checks, the permission Gate, the
 * audit observers and the rate limits of the auth/device endpoints (routes/api_access.php).
 */
class AccessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PermissionService::class);
    }

    public function boot(): void
    {
        $this->configureGuards();
        $this->configureGate();
        $this->configureAudit();
        $this->configureRateLimiting();

        $this->app['router']->aliasMiddleware('permission', \App\Http\Middleware\EnsureUserHasPermission::class);
        $this->app['router']->aliasMiddleware('not-staff-session', \App\Http\Middleware\RejectStaffSession::class);

        // P4-11: the admin API (routes/api_admin.php)
        $this->app['router']->aliasMiddleware('admin.can', \App\Http\Middleware\EnsureAdminPermission::class);
        $this->app['router']->aliasMiddleware('admin.recent', \App\Http\Middleware\RequireAdminReauth::class);
        $this->app['router']->aliasMiddleware('admin.audit', \App\Http\Middleware\RecordAdminAudit::class);
    }

    protected function configureGuards(): void
    {
        // Wave M1: auth:sanctum — Sanctum's own guard, with the last_used_at write throttled (SanctumTokenGuard).
        // Registered after SanctumServiceProvider (package providers boot first), so this driver replaces Sanctum's.
        Auth::resolved(function ($auth) {
            $auth->extend('sanctum', function ($app, $name, array $config) use ($auth) {
                $guard = new RequestGuard(
                    new SanctumTokenGuard($auth, config('sanctum.expiration'), $config['provider'] ?? null, (bool) config('sanctum.last_used_at', true)),
                    $app['request'],
                    $auth->createUserProvider($config['provider'] ?? null),
                );
                $app->refresh('request', $guard, 'setRequest');

                return $guard;
            });
        });

        // auth:device — a terminal's own token; never the global SANCTUM_TOKEN_EXPIRATION, never a session user
        Auth::resolved(function ($auth) {
            $auth->extend('device-token', function ($app, $name, array $config) use ($auth) {
                $guard = new RequestGuard(
                    new DeviceTokenGuard($auth, null, $config['provider'] ?? null),
                    $app['request'],
                    $auth->createUserProvider($config['provider'] ?? null),
                );
                $app->refresh('request', $guard, 'setRequest');

                return $guard;
            });
        });

        // P4-11: auth:admin — an admin session token only (AdminTokenGuard does every check itself)
        Auth::resolved(function ($auth) {
            $auth->extend('admin-token', function ($app, $name, array $config) use ($auth) {
                $guard = new RequestGuard(
                    new AdminTokenGuard($auth, null, $config['provider'] ?? null),
                    $app['request'],
                    $auth->createUserProvider($config['provider'] ?? null),
                );
                $app->refresh('request', $guard, 'setRequest');

                return $guard;
            });
        });

        // A token bound to a device (staff PIN session, refreshable app session, terminal) dies with the device.
        // P4-11: the `sanctum` and `device` guards never accept an admin session token, nor a disabled member's token.
        // P4-25: nor any token of a superadmin or platform account: they act only through the control center (an admin
        // token, AdminTokenGuard), so tokens they got earlier from a Telegram / phone sign-in stop working
        Sanctum::authenticateAccessTokensUsing(function ($accessToken, bool $isValid) {
            if (!$isValid || ($accessToken instanceof PersonalAccessToken && AdminTokenGuard::isAdminToken($accessToken))) {
                return false;
            }

            $tokenable = $accessToken->tokenable;
            // P4-31: nor a token of an account blocked in Mijozlar va yordam
            // Phase 9 (C0-S3): nor a token of an erased account (one minted while the erasure ran)
            if ($tokenable instanceof User && ($tokenable->isPlatformAccount() || $tokenable->platform_disabled_at !== null || $tokenable->blocked_at !== null || $tokenable->getAttribute('erased_at') !== null)) {
                return false;
            }
            // Nor one of the store reviewers' staff account once the review is switched off
            if ($tokenable instanceof User && app(\App\Services\Auth\StaffReview::class)->isClosed($tokenable)) {
                return false;
            }

            // A RIZQIM courier's opens their own routes and no store's (docs/PHASE8_COURIERS_PLAN.md, 9)
            if ($tokenable instanceof User && !\App\Domain\Fleet\FleetWall::lets($tokenable, request())) {
                return false;
            }

            // Nor a RIZQIM field agent's, but theirs (docs/AGENTS.md)
            if ($tokenable instanceof User && !\App\Domain\Agents\AgentWall::lets($tokenable, request())) {
                return false;
            }

            $deviceId = $accessToken->getAttribute('device_id');
            if ($deviceId === null) {
                return true;
            }

            // M2-4: a terminal's own token (tokenable = that device): its row was read for this request just above, so
            // its revoked_at is exactly as fresh as a second query would be (one statement less on every terminal call)
            if ($tokenable instanceof Device && (int) $tokenable->getKey() === (int) $deviceId) {
                return !$tokenable->isRevoked();
            }

            return Device::whereKey($deviceId)->whereNull('revoked_at')->exists();
        });
    }

    protected function configureGate(): void
    {
        // `$user->can('orders.cancel', $order)`, `@can`, the `can:` middleware: abilities named like a Permission go to
        // PermissionService; everything else (policies) is untouched
        Gate::before(function ($user, string $ability, array $arguments = []) {
            $permission = Permission::tryFrom($ability);
            if (!$permission || !$user instanceof User) {
                return null;
            }

            return app(PermissionService::class)->allows($user, $permission, $arguments[0] ?? null);
        });
    }

    protected function configureAudit(): void
    {
        // Role changes from anywhere: the API, the store panel, the invite flow
        User::updated(function (User $user) {
            if (!$user->wasChanged('role') && !($user->wasChanged('branch_id') && $user->role->isStoreStaff())) {
                return;
            }

            $original = $user->getOriginal();
            app(AuditLogger::class)->record(
                $user->wasChanged('role') ? 'staff.role_changed' : 'staff.branch_changed',
                $user,
                ['role' => $original['role'] ?? null, 'branch_id' => $original['branch_id'] ?? null],
                ['role' => $user->role->value, 'branch_id' => $user->branch_id],
                ['staff_name' => $user->name],
            );
        });

        // Price changes of the menu (variants carry the price)
        ProductVariant::updated(function (ProductVariant $variant) {
            // The same amount written another way (8000 over "8000.00") is no change
            if (!$variant->wasChanged('price') || \App\Support\Money::of($variant->getOriginal('price'))->equals($variant->price)) {
                return;
            }

            $variant->loadMissing('product');
            app(AuditLogger::class)->record(
                'product.price_changed',
                $variant,
                ['price' => $variant->getOriginal('price')],
                ['price' => $variant->price],
                ['product' => $variant->product?->name, 'variant' => $variant->name],
                ['store_id' => $variant->product?->store_id, 'branch_id' => null],
            );
        });
    }

    protected function configureRateLimiting(): void
    {
        $byUser = fn (Request $request): string => $request->user() ? 'user:' . $request->user()->getAuthIdentifier() : 'ip:' . $request->ip();

        // No user yet (the access token has expired), so counted by the refresh token: 10 a minute, whatever address
        // sends it. Phase 9: a mobile operator puts thousands of phones behind one address (CGNAT), so the address has
        // only a wide ceiling against junk. That opens no guessing: a refresh token is 256 random bits, and every
        // request costs one indexed lookup of its hash
        $byRefreshToken = function (Request $request): array {
            $token = $request->input('refresh_token');

            return array_merge(
                [Limit::perMinute(600)->by('address:' . ClientErrorLimits::ipKey((string) $request->ip()))],
                is_string($token) && $token !== '' ? [Limit::perMinute(10)->by('token:' . hash('sha256', $token))] : [],
            );
        };

        // POST /auth/refresh
        RateLimiter::for('auth-refresh', $byRefreshToken);

        // POST /devices/pair: per address and per subnet (/24, IPv6 /64), never one platform-wide bucket that anybody
        // could fill to stop every terminal pairing. An unusual total is logged (TerminalController::watchPairingVolume)
        RateLimiter::for('device-pair', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:' . $request->ip()),
            Limit::perMinute((int) config('auth.pairing.subnet_attempts_per_minute', 30))
                ->by('net:' . IpUtils::anonymize((string) $request->ip(), 1, 8)),
        ]);

        // GET /pos/releases (public manifest): per address, the response itself is cached for 5 minutes
        RateLimiter::for('pos-releases', fn (Request $request) => Limit::perMinute(max(1, (int) config('pos.releases.manifest_per_minute', 30)))->by('ip:' . $request->ip()));

        RateLimiter::for('pairing-code', fn (Request $request) => [
            Limit::perMinute(5)->by('minute:' . $byUser($request)),
            Limit::perHour(30)->by('hour:' . $byUser($request)),
        ]);

        // A terminal's own calls (device guard): by device
        RateLimiter::for('terminal', fn (Request $request) => Limit::perMinute(120)->by(
            ($device = $request->user('device')) instanceof Device ? 'device:' . $device->id : 'ip:' . $request->ip()
        ));

        // PIN sign-ins per terminal (the per person lockout is StaffPinService's)
        RateLimiter::for('staff-session', fn (Request $request) => [
            Limit::perMinute(10)->by(($device = $request->user('device')) instanceof Device ? 'device:' . $device->id : 'ip:' . $request->ip()),
            Limit::perMinute(60)->by('ip:' . $request->ip()),
        ]);

        RateLimiter::for('devices', fn (Request $request) => Limit::perMinute(60)->by($byUser($request)));

        // PINs, roles, permission overrides
        RateLimiter::for('staff-admin', fn (Request $request) => Limit::perMinute(30)->by($byUser($request)));

        RateLimiter::for('audit-logs', fn (Request $request) => Limit::perMinute(60)->by($byUser($request)));

        // A signed-in caller by user; signing out with the refresh token alone, as POST /auth/refresh
        RateLimiter::for('auth-logout', fn (Request $request) => $request->user() ? Limit::perMinute(30)->by($byUser($request)) : $byRefreshToken($request));

        // P4-11: admin sign-in steps per address (the per-account lockout is AdminLoginLockout's), the admin API per
        // member, the search palette (debounced in the app)
        RateLimiter::for('admin-auth', fn (Request $request) => Limit::perMinute(20)->by('ip:' . $request->ip()));
        RateLimiter::for('admin-api', fn (Request $request) => Limit::perMinute(240)->by($byUser($request)));
        RateLimiter::for('admin-search', fn (Request $request) => Limit::perMinute(90)->by($byUser($request)));
    }
}
