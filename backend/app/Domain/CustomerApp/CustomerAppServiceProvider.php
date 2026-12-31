<?php

namespace App\Domain\CustomerApp;

use App\Domain\ClientErrors\ClientErrorLimits;
use App\Domain\CustomerApp\Http\EnsureCustomerAppEnabled;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Phase 9, C0-F (PHASE9 plan 6.1): the customer mobile app. Names the `customer-app` middleware of its routes
 * (routes/api_customer.php) and the limits of three of them, and reads the `customer_app` configuration for
 * them (config/customer_app.php, which Laravel loads with the rest of config/).
 */
class CustomerAppServiceProvider extends ServiceProvider
{
    /** `customer-app`: 403 customer_app_off while `customer_app.enabled` is off */
    public const MIDDLEWARE = 'customer-app';

    /**
     * The limit of POST /me/phone-change: the numbers of `otp-send` (one a minute and five an hour, per account and
     * per phone), keyed on this route's `new_phone`. `otp-send` itself keys on a `phone` input the route does not
     * have, so every caller would share its per-phone bucket: one phone change a minute for the whole platform.
     */
    public const PHONE_CHANGE_LIMIT = 'customer-phone-change';

    /**
     * The limit of GET /app/config, the app's first request at every start, with no token to count by: 600 a minute
     * an address. A mobile operator puts many phones behind one address, and an install that is refused here does not
     * start; the answer reads no table.
     */
    public const CONFIG_LIMIT = 'customer-app-config';

    /**
     * The limit of GET /checkout/attempts/{key}: 60 a minute a person, in a counter of its own (`throttle:60,1` has
     * one for all the routes of a person that use it, so a busy screen could keep them from hearing of their order).
     */
    public const ATTEMPTS_LIMIT = 'checkout-attempts';

    public function boot(): void
    {
        RateLimiter::for(self::ATTEMPTS_LIMIT, fn (Request $request) => Limit::perMinute(60)->by('user:' . $request->user()?->getAuthIdentifier()));
        RateLimiter::for(self::CONFIG_LIMIT, fn (Request $request) => Limit::perMinute(600)->by(ClientErrorLimits::ipKey((string) $request->ip())));

        $this->app['router']->aliasMiddleware(self::MIDDLEWARE, EnsureCustomerAppEnabled::class);
        // First wherever a route lists it, ahead of the token check and the limits Laravel sorts to the front: a closed
        // route answers its 403 and does nothing else. Only routes that list the middleware are reordered by this.
        // Through the application's one HTTP kernel (the contract's binding): it owns the list the router sorts by
        $this->app->make(Kernel::class)->prependToMiddlewarePriority(EnsureCustomerAppEnabled::class);

        RateLimiter::for(self::PHONE_CHANGE_LIMIT, function (Request $request) {
            $caller = $request->user() ? 'user:' . $request->user()->getAuthIdentifier() : 'ip:' . $request->ip();
            $phone = 'phone:' . (is_scalar($request->input('new_phone')) ? (string) $request->input('new_phone') : '');

            return [
                Limit::perMinute(1)->by('phone-change:cooldown:' . $caller),
                Limit::perMinute(1)->by('phone-change:cooldown:' . $phone),
                Limit::perHour(5)->by('phone-change:hourly:' . $caller),
                Limit::perHour(5)->by('phone-change:hourly:' . $phone),
            ];
        });
    }

    public static function enabled(): bool
    {
        return config('customer_app.enabled') === true;
    }

    /**
     * The pages the app opens: the terms, the privacy policy and "delete my account" on the site (infra/landing/site),
     * support in the bot. An unset bot gives an empty support link, never a broken one.
     *
     * @return array{terms: string, privacy: string, delete_account: string, support: string}
     */
    public static function links(): array
    {
        $site = rtrim((string) config('services.site.url'), '/');

        return [
            'terms' => $site . '/shartlar',
            'privacy' => $site . '/maxfiylik',
            'delete_account' => $site . '/hisobni-ochirish',
            'support' => self::botUrl() ?? '',
        ];
    }

    /**
     * The platform's bot, or null while its name is not set.
     */
    public static function botUrl(): ?string
    {
        $bot = ltrim(trim((string) config('services.telegram.bot_username')), '@');

        return $bot === '' ? null : 'https://t.me/' . $bot;
    }

    /**
     * The way back to the app's screen of the code (infra/links, /k/), on the host the payment returns by; null without one.
     * The code is in the fragment, which a browser sends to nobody; no phone and no id goes with it.
     */
    public static function codeLink(string $code): ?string
    {
        $host = rtrim(trim((string) config('services.links.url')), '/');

        return preg_match('~^https://[^\s/?#]+$~', $host) === 1 ? $host . '/k/#' . $code : null;
    }
}
