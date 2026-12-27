<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(
            \App\Services\Sms\SmsServiceInterface::class,
            // The control centre's sms_driver chooses: log (default), eskiz or onlinegroup
            \App\Services\Sms\SmsDriver::class
        );
        // Review 17 M2: the SMS failure counter (and why the last send of this request / job failed)
        $this->app->scoped(\App\Services\Sms\SmsFailures::class);

        // P4-32: the payment providers' switches, read once per request or queued job (a store list asks per store)
        $this->app->scoped(\App\Services\Payment\PaymentProviderSwitch::class);

        // M4 stage 2: the tenant request's store (BindTenant binds it per request; scoped: forgotten between jobs)
        $this->app->scoped(\App\Support\Tenancy\TenantContext::class);
        $this->app->scoped(\App\Support\Tenancy\QueuedJobsRunUnbound::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // M4 stage 2: queued jobs and queued listeners run without a tenant, also on the sync queue
        \App\Support\Tenancy\QueuedJobsRunUnbound::register($this->app['events']);

        if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        $this->configureRateLimiting();

        // Feature flags (Pennant): definitions live in app/Features
        \App\Features\Features::register();
    }

    protected function configureRateLimiting(): void
    {
        $byUser = fn (Request $request): string => $request->user() ? 'user:' . $request->user()->id : 'ip:' . $request->ip();

        // Generous: staff dashboards poll several endpoints every 8-15s
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(300)->by($byUser($request)));

        // Click / Payme callbacks (server-to-server, a few provider IPs): generous, per endpoint and IP, so a provider's
        // retry burst or a busy evening never hits it; it only stops a flood of unsigned requests from one address
        RateLimiter::for('payment-webhooks', fn (Request $request) => Limit::perMinute(1200)->by('payment-webhook:' . $request->path() . ':' . $request->ip()));

        RateLimiter::for('telegram-auth', function (Request $request) {
            // Generous per IP: behind an outer proxy / carrier NAT many users share one address
            $limits = [Limit::perMinute(300)->by('ip:' . $request->ip())];

            // Unverified id, used only as a bucket key; scoped to the IP so nobody can lock a victim's account out remotely
            parse_str((string) $request->input('initData'), $initData);
            $telegramUser = is_string($initData['user'] ?? null) ? json_decode($initData['user'], true) : null;
            $telegramId = is_array($telegramUser) ? ($telegramUser['id'] ?? null) : null;

            if (is_scalar($telegramId) && ctype_digit((string) $telegramId)) {
                $limits[] = Limit::perMinute(10)->by('tg:' . $telegramId . '|ip:' . $request->ip());
            }

            return $limits;
        });

        RateLimiter::for('otp-send', function (Request $request) {
            // Audit S3: an anonymous IPv6 caller is its /64 network (a subscriber owns the whole /64, so one address a
            // request would be a new bucket each time); the key is an HMAC, as the error-report limits'
            $user = $request->user() ? 'user:' . $request->user()->id : \App\Domain\ClientErrors\ClientErrorLimits::ipKey((string) $request->ip());
            $phone = 'phone:' . (is_scalar($request->input('phone')) ? (string) $request->input('phone') : '');

            // The platform-wide SMS budget is not here: PhoneOtpService::send counts it, for the codes really handed
            // to the gateway (a junk request refused by validation used to spend it)
            return [
                Limit::perMinute(1)->by('cooldown:' . $user),
                Limit::perMinute(1)->by('cooldown:' . $phone),
                Limit::perHour(5)->by('hourly:' . $user),
                Limit::perHour(5)->by('hourly:' . $phone),
            ];
        });

        // 10 a minute a user; without a session 10 an address. Phase 9: except the customer app's own sign-in, where
        // many phones share a mobile operator's address (CGNAT): 10 a minute a phone (or a selection token) whatever
        // address asks, and 60 an address. Guessing is held by the code itself (5 tries a code, 30 a day a phone)
        RateLimiter::for('otp-verify', function (Request $request) use ($byUser) {
            $app = !$request->user() && \App\Domain\CustomerApp\CustomerAppServiceProvider::enabled() && match ($request->path()) {
                'api/v1/auth/phone/verify' => $request->input('account') !== 'staff',
                'api/v1/auth/phone/select-account' => $request->has('ref'),
                default => false,
            };
            if (!$app) {
                return Limit::perMinute(10)->by($byUser($request));
            }

            $limits = [Limit::perMinute(60)->by('app-address:' . \App\Domain\ClientErrors\ClientErrorLimits::ipKey((string) $request->ip()))];
            $subject = $request->input($request->has('ref') ? 'selection_token' : 'phone');
            if (is_string($subject) && $subject !== '') {
                $limits[] = Limit::perMinute(10)->by('app-subject:' . hash_hmac('sha256', $subject, (string) config('app.key')));
            }

            return $limits;
        });

        RateLimiter::for('orders', fn (Request $request) => Limit::perMinute(10)->by($byUser($request)));

        // Also counted by a POST /orders/preview that checks another promo code (CountPromoPreview: the same counter)
        RateLimiter::for('promo', fn (Request $request) => Limit::perMinute(20)->by($byUser($request)));

        // Audit au4: the cart's total preview (asked again after each settled change of the cart) and the payment link of
        // an unpaid order
        RateLimiter::for('order-preview', fn (Request $request) => Limit::perMinute(60)->by($byUser($request)));
        RateLimiter::for('order-payment-link', fn (Request $request) => Limit::perMinute(20)->by($byUser($request)));

        RateLimiter::for('store-ratings', fn (Request $request) => Limit::perMinute(10)->by($byUser($request)));

        RateLimiter::for('complaints', fn (Request $request) => Limit::perMinute(5)->by($byUser($request)));

        // A customer cancelling their own order (POST /orders/{uuid}/cancel)
        RateLimiter::for('order-cancel', fn (Request $request) => Limit::perMinute(5)->by($byUser($request)));

        // Report exports: each one is a heavy worker job (a whole period's orders as a CSV)
        RateLimiter::for('report-export', fn (Request $request) => [
            Limit::perMinute(3)->by('minute:' . $byUser($request)),
            Limit::perDay(20)->by('day:' . $byUser($request)),
        ]);

        // POST /api/broadcasting/auth signs one private channel per call: a few per (re)connect of the Mini App
        // P2-11: a paired terminal (device guard) has a bucket of its own, never a user's with the same id
        RateLimiter::for('broadcast-auth', fn (Request $request) => Limit::perMinute(60)->by(
            $request->user() instanceof \App\Models\Device ? 'device:' . $request->user()->getAuthIdentifier() : $byUser($request)
        ));

        // Address lookups behind /geocode/*: one shared bucket per user; the provider itself allows ~1 request/s for everybody
        RateLimiter::for('geocode', fn (Request $request) => Limit::perMinute(30)->by($byUser($request)));

        // P1-24: public delivery zones and quotes; a customer dragging the map pin asks for a quote at every stop
        RateLimiter::for('delivery-zones', fn (Request $request) => Limit::perMinute(120)->by('ip:' . $request->ip()));
        RateLimiter::for('delivery-quote', fn (Request $request) => Limit::perMinute(60)->by('ip:' . $request->ip()));
        // P6-34 (review P6W3 S2): the Mini App's public pickup times (cached per branch and minute)
        RateLimiter::for('pickup-slots', fn (Request $request) => Limit::perMinute(30)->by('ip:' . $request->ip()));

        // Wave P step 2: POST /analytics/events, per user, per session and per IP address (an HMAC of it, never the
        // address itself) a minute; the per-user daily event budget is EventIngestor's (App\Domain\Analytics\AnalyticsLimits)
        RateLimiter::for('analytics-events', fn (Request $request) => \App\Domain\Analytics\AnalyticsLimits::forRequest($request));

        // Wave P step 5: POST /landing/visits, per IP address (an HMAC of it, never the address): App\Domain\Landing\LandingLimits
        RateLimiter::for('landing-visits', fn (Request $request) => \App\Domain\Landing\LandingLimits::forRequest($request));

        // Wave P step 6: POST /client-errors (per user, or per address for a caller without a token) and
        // POST /pos/client-errors (per terminal): App\Domain\ClientErrors\ClientErrorLimits
        RateLimiter::for('client-errors', fn (Request $request) => \App\Domain\ClientErrors\ClientErrorLimits::forWeb($request));
        RateLimiter::for('pos-client-errors', fn (Request $request) => \App\Domain\ClientErrors\ClientErrorLimits::forDevice($request));

        // P2-12: CSV report downloads from the partner web panel (streamed, but a period's orders are read in full)
        RateLimiter::for('report-csv', fn (Request $request) => [
            Limit::perMinute(6)->by('minute:' . $byUser($request)),
            Limit::perDay(100)->by('day:' . $byUser($request)),
        ]);

        // T2: the store's period statement reads the store's whole ledger index on every call (never cached)
        RateLimiter::for('statement-view', fn (Request $request) => Limit::perMinute(30)->by('statement:' . $byUser($request)));
    }
}
