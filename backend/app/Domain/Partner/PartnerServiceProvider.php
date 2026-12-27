<?php

namespace App\Domain\Partner;

use App\Domain\Partner\Http\Middleware\PartnerEnvelope;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Phase 8 (docs/PHASE8_PLAN.md), the partner's mobile app: the `partner.envelope` middleware and the rate limit of the
 * test alarm (routes/api_partner.php). The alarm itself hangs on the order's events (App\Listeners\PartnerOrderAlert)
 * and on alerts:sweep; without the flag `partner_app` neither opens an alert for a store.
 */
class PartnerServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->aliasMiddleware('partner.envelope', PartnerEnvelope::class);

        // POST /staff/alerts/test: per person
        RateLimiter::for('partner-alert-test', fn (Request $request) => Limit::perHour((int) config('partner.alerts.test.per_hour'))
            ->by('partner-alert-test:' . ($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
