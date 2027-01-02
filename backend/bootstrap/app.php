<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// A POST may still become PUT/PATCH/DELETE (`_method`, X-HTTP-Method-Override), never GET/HEAD: nginx picks the php-fpm
// pool by the request method (backend/docker/nginx.conf), so a POST served as a GET route would leave the capped
// market pool for the default one (M1 review R2-4). Symfony 8 drops GET/HEAD overrides altogether.
Request::setAllowedHttpMethodOverride(['PUT', 'PATCH', 'DELETE']);

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // GET /health: monitoring report (routes/health.php; routes/api.php stays as it is)
        then: function () {
            Route::group([], base_path('routes/health.php'));
            // Registers nothing unless OFD_EMULATOR_ENABLED=true
            Route::group([], base_path('routes/ofd_emulator.php'));
        },
    )
    ->withCommands([\App\Domain\Fiscal\Ofd\Emulator\IssueEmulatorCertificateCommand::class])
    // Real-time updates (Laravel Reverb): POST /api/broadcasting/auth signs private channel subscriptions for a Sanctum
    // Bearer token (60 per minute per user, AppServiceProvider); who may join which channel is in routes/channels.php
    // P2-11: a paired POS/KDS terminal's own token (auth:device) too, for its branch's pos-branch.{id} channel only
    // P4-11: an admin session token (`admin` guard) too, for the platform.ops channel only
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api',
        // M2: a subscription this token was granted in the last REALTIME_AUTH_CACHE_SECONDS (60) is signed from the cache,
        // before auth and the throttle (the reconnect wave after a Reverb restart): app/Domain/Realtime/Http/CachedChannelAuth
        'middleware' => [\App\Domain\Realtime\Http\CachedChannelAuth::class, 'auth:sanctum,device,admin', 'throttle:broadcast-auth'],
    ])
    ->withSchedule(function (Schedule $schedule) {
        $schedule->job(new \App\Jobs\CheckUnacceptedAssignmentsJob)->everyMinute();
        // P1-12: instead of sanctum:prune-expired, which would also delete paired POS/KDS terminals' long-lived tokens
        $schedule->command('auth:prune-tokens --hours=24')->daily();
        // Scheduler yurak urishi: /health va `php artisan health:scheduler` o'lik scheduler'ni shu bo'yicha aniqlaydi
        $schedule->call([\App\Support\HealthReport::class, 'beat'])->name('health-heartbeat')->everyMinute();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(function ($request) {
            if ($request->is('api/*')) {
                return null;
            }
            return '/login';
        });

        // Har bir so'rovga X-Request-Id beradi va log kontekstiga qo'shadi (loglarni so'rov bo'yicha topish uchun)
        $middleware->append(\App\Http\Middleware\AssignRequestId::class);

        // [P2-30] API javoblari o'zbekcha: Laravel'ning validatsiya xabarlari lang/uz dan (APP_LOCALE qanday bo'lmasin)
        $middleware->api(prepend: [\App\Http\Middleware\SetApiLocale::class]);

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
            'staff.store' => \App\Http\Middleware\EnsureStaffHasStore::class,
            // M4 stage 2: binds TenantContext to the caller's store on the tenant route groups (docs/scale/M4_DESIGN.md 3.2)
            'tenant' => \App\Http\Middleware\BindTenant::class,
            // Phase 7 (K0): `feature:courier_app` (403 courier_app_off) and a required Idempotency-Key (400)
            'feature' => \App\Http\Middleware\EnsureFeature::class,
            \App\Http\Middleware\RequireIdempotencyKey::ALIAS => \App\Http\Middleware\RequireIdempotencyKey::class,
            // RIZQIM's own couriers (routes/api_fleet.php)
            'fleet.enter' => \App\Domain\Fleet\Http\Middleware\EnterFleet::class,
            'fleet.courier' => \App\Domain\Fleet\Http\Middleware\EnsureFleetCourier::class,
            // Yetkazish of the control centre (routes/api_admin_delivery.php)
            'fleet.admin' => \App\Domain\Fleet\Http\Middleware\EnterFleetAdmin::class,
            // RIZQIM's field agents (routes/api_agents.php) and their section of the control centre (routes/api_admin_agents.php)
            'agents.enter' => \App\Domain\Agents\Http\Middleware\EnterAgents::class,
            'agents.agent' => \App\Domain\Agents\Http\Middleware\EnsureAgent::class,
            'agents.admin' => \App\Domain\Agents\Http\Middleware\EnterAgentsAdmin::class,
        ]);
        // Always after authentication, wherever a group lists it: it reads the authenticated caller
        $middleware->appendToPriorityList(\Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, \App\Http\Middleware\BindTenant::class);
        // Phase 7 (K0): the required Idempotency-Key is checked last, wherever a route lists it: behind the auth
        // middleware (keys are per caller; ahead of it the same key would run the action twice) and behind the flag
        // and role checks (a store without the flag gets its 403, not the 400 of a missing key, and a stored answer
        // is never replayed past them). So the three go to the end of the priority list in this order; a route of
        // today is not reordered by it (none lists the key check, and nothing follows the other two in the list)
        $middleware->appendToPriorityList(\Illuminate\Auth\Middleware\Authorize::class, \App\Http\Middleware\EnsureFeature::class);
        $middleware->appendToPriorityList(\App\Http\Middleware\EnsureFeature::class, \App\Http\Middleware\EnsureUserHasRole::class);
        $middleware->appendToPriorityList(\App\Http\Middleware\EnsureUserHasRole::class, \App\Http\Middleware\RequireIdempotencyKey::class);
        // Every store is shut before anything of a RIZQIM courier's request is read, the sign-in included; no other route lists it
        $middleware->prependToPriorityList(\Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class, \App\Domain\Fleet\Http\Middleware\EnterFleet::class);
        // The same for a RIZQIM field agent's request
        $middleware->prependToPriorityList(\Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class, \App\Domain\Agents\Http\Middleware\EnterAgents::class);
        // Phase 7 (K1-S0), Phase 8 (H0-S0): the envelope of the courier routes and of the partner app's routes is outside
        // everything it answers for, the rate limit included (the list would else pull auth and throttle in front of it);
        // no other route lists them
        $middleware->prependToPriorityList(\Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class, \App\Domain\Courier\Http\Middleware\CourierEnvelope::class);
        $middleware->prependToPriorityList(\Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class, \App\Domain\Partner\Http\Middleware\PartnerEnvelope::class);

        // The API is reached through the Mini App nginx (Docker network) or a local proxy: trust only
        // private-network hops, and only X-Forwarded-For/Proto, so per-IP rate limits see the real client.
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'],
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Sentry: SENTRY_LARAVEL_DSN bo'sh bo'lsa hech narsa yubormaydi (config/sentry.php)
        \Sentry\Laravel\Integration::handles($exceptions);

        // Review P3-35: a POS, booking, account or fiscal rule refusing an action (409/422/403: approval_required,
        // version_conflict, has_payments, mxik_missing...) is the API's answer, not a server error: never reported
        // (no ERROR log line with a stack trace, nothing sent to Sentry). Only while it is such an answer: one that ends
        // as a 5xx, by its own status or because its render() has no answer for this request, is reported. Outside a
        // request (a job, a command) there is no answer to look at: its status decides.
        $exceptions->dontReportWhen(function (\Throwable $e): bool {
            $refusal = $e instanceof \App\Domain\Pos\Billing\PosActionException
                || $e instanceof \App\Domain\Pos\Orders\PosOrderException
                || $e instanceof \App\Domain\Pos\Booking\BookingException
                || $e instanceof \App\Domain\Pos\Accounts\CustomerAccountException
                // 422: a document that cannot be made (no MXIK, does not add up, a wrong original receipt); 409: a
                // receipt whose state does not allow what was asked
                || $e instanceof \App\Domain\Fiscal\FiscalException
                // An offline batch the till must fix or resend (409 sync_in_progress, op_id_conflict, seq_reused)
                || $e instanceof \App\Domain\Pos\Sync\PosSyncException;
            if (!$refusal || ($e->status ?? 409) >= 500) {
                return false;
            }

            $request = request();

            return $request->route() === null || $e->render($request) !== null;
        });

        // abort(500): Laravel never reports an HttpException, whatever its status. Its 4xx and a 503 (maintenance, a
        // service that is away) are answers; a 500 is a fault somebody has to see
        $exceptions->stopIgnoring(HttpException::class);
        $exceptions->dontReportWhen(fn (\Throwable $e) => $e instanceof HttpException && $e->getStatusCode() !== 500);

        // P4-11: an admin sign-in or team rule refusing a request: {success: false, message, code, data: {reason}}
        $exceptions->dontReport(\App\Services\Admin\AdminAuthException::class);
        $exceptions->render(function (\App\Services\Admin\AdminAuthException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => $e->reason,
                'data' => ['reason' => $e->reason, ...$e->data],
            ], $e->status, $e->headers);
        });

        $exceptions->shouldRenderJsonWhen(function ($request, $e) {
            if ($request->is('api/*')) {
                return true;
            }
            return $request->expectsJson();
        });

        // P3-26: a validation error in the API's envelope too ({success: false, message, data: {reason: "validation",
        // errors}}), with Laravel's top-level `errors` kept for the clients that read it there
        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            // P4-32: a payment provider switched off by the team keeps this shape with its own reason
            // Go-live review M2: a platform provider without its merchant ids (payment_provider_unconfigured), the same
            if ($e instanceof \App\Services\Payment\PaymentProviderInactiveException || $e instanceof \App\Services\Payment\PaymentProviderUnconfiguredException) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'code' => $e->reason,
                    'errors' => $e->errors(),
                    'data' => ['reason' => $e->reason, 'payment_method' => $e->method, 'errors' => $e->errors()],
                ], $e->status);
            }

            // Owner decision 1: a store's own-account credential equal to the platform's (field names only, never a value)
            if ($e instanceof \App\Services\Payment\PlatformCredentialException) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'code' => $e->reason,
                    'errors' => $e->errors(),
                    'data' => ['reason' => $e->reason, 'fields' => $e->fields, 'errors' => $e->errors()],
                ], $e->status);
            }

            // P6-31: a combo pick refused (combo_option_unavailable, combo_slot_required...): the same shape, its own code
            if ($e instanceof \App\Domain\Pos\Menu\ComboPickException) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'code' => $e->reason,
                    'errors' => $e->errors(),
                    'data' => ['reason' => $e->reason, 'errors' => $e->errors()],
                ], $e->status);
            }

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
                'data' => ['reason' => 'validation', 'errors' => $e->errors()],
            ], $e->status);
        });

        // Review M2 (LR-4): a deadlock or serialization failure (40P01/40001) that outlived its retries is a retryable
        // answer for every API client (the Mini App, the tills), never a 500 or SQL text: 503 server_busy with
        // Retry-After. It is still reported (logged with its SQL) like any other error.
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (!$request->is('api/*') || !\App\Support\ConcurrencyFailure::is($e)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => "Server hozir band. Bir necha soniyadan so'ng qayta urinib ko'ring.",
                'code' => 'server_busy',
                'data' => ['reason' => 'server_busy'],
            ], 503, ['Retry-After' => '2']);
        });

        // Phase 7 (K1-S0): a path of the courier app that is no route's (an id that is no UUID, a number no bigint holds)
        // is a 404 in the API's envelope, as an unknown delivery is; every other path of the API answers as before
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (!$request->is('api/v1/courier/*', 'api/v1/dispatch/*', 'api/v1/fleet/*', 'api/v1/agents/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Topilmadi.',
                'data' => ['reason' => 'not_found'],
            ], 404);
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            $retryAfter = max(1, (int) ($e->getHeaders()['Retry-After'] ?? 60));
            $wait = match (true) {
                $retryAfter > 3600 => ceil($retryAfter / 3600) . ' soatdan',
                $retryAfter >= 60 => ceil($retryAfter / 60) . ' daqiqadan',
                default => $retryAfter . ' soniyadan',
            };

            return response()->json([
                'success' => false,
                'message' => "Juda ko'p urinish. Iltimos, {$wait} so'ng qayta urinib ko'ring.",
                'data' => [],
            ], 429, $e->getHeaders());
        });
    })->create();
