<?php

namespace App\Domain\Courier;

use App\Domain\Courier\Cash\CashGlance;
use App\Domain\Courier\Cash\CourierCash;
use App\Domain\Courier\Cash\PosFeaturesSection;
use App\Domain\Courier\Confirmation\HmacDeliveryConfirmation;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Contracts\CourierEarningsBook;
use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Contracts\DeliveryDispatcher;
use App\Domain\Courier\Contracts\DeliveryTracker;
use App\Domain\Courier\Deliveries\CourierDeliveryTracker;
use App\Domain\Courier\Dispatch\OrderDispatcher;
use App\Domain\Courier\Earnings\EarningsBook;
use App\Domain\Courier\Events\CourierCashChanged;
use App\Domain\Courier\Events\DeliveryReleased;
use App\Domain\Courier\Events\DeliveryUpdated;
use App\Domain\Courier\Http\Middleware\CourierEnvelope;
use App\Domain\Courier\Http\Middleware\EnsureCourierAccess;
use App\Domain\Courier\Http\Middleware\EnsureIngest;
use App\Domain\Courier\Http\Middleware\HandOutIngest;
use App\Domain\Courier\Http\Middleware\HearCourier;
use App\Domain\Courier\Http\Middleware\ReadLocationsBody;
use App\Domain\Courier\Notify\CashNotices;
use App\Domain\Courier\Notify\CashRefusals;
use App\Domain\Courier\Notify\CourierNotices;
use App\Domain\Courier\Notify\RevokedPhones;
use App\Domain\Courier\Tracking\GeoStore;
use App\Domain\Courier\Tracking\RedisGeo;
use App\Domain\Pos\Setup\PosBootstrap;
use App\Events\Broadcast\ShiftChangedBroadcast;
use App\Features\Features;
use App\Jobs\ReviewCashNotices;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Phase 7 (docs/PHASE7_PLAN.md), the courier app. Wave K1-S0 registers what the frozen contract needs to stand: the
 * `courier.access` and `courier.envelope` middleware and the `courier` rate limit of routes/api_courier.php.
 *
 * The contracts of App\Domain\Courier\Contracts are bound here by the rows that implement them, one line each:
 * DeliveryTracker and DeliveryConfirmation by K1-S1 (register()), DeliveryDispatcher and CourierNotifier by K1-S2, the
 * CourierCashBook and CourierEarningsBook of wave K2 by K2-S3 and K2-S4.
 * For a store without the `courier_app` flag OrderStatusService::transition does exactly what it did before.
 */
class CourierServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // K1-S1
        $this->app->bind(DeliveryTracker::class, CourierDeliveryTracker::class);
        $this->app->bind(DeliveryConfirmation::class, HmacDeliveryConfirmation::class);
        // K1-S2
        $this->app->bind(DeliveryDispatcher::class, OrderDispatcher::class);
        $this->app->bind(CourierNotifier::class, CourierNotices::class);
        $this->app->scoped(RevokedPhones::class);
        // K2: the couriers' cash (S3) and what they earn (S4)
        $this->app->bind(CourierCashBook::class, CourierCash::class);
        $this->app->scoped(CashGlance::class);
        $this->app->bind(CourierEarningsBook::class, EarningsBook::class);
        // K2-S5: a pickup refused by the cash limit, until its transaction is rolled back
        $this->app->scoped(CashRefusals::class);
        $this->app->tag([PosFeaturesSection::class], PosBootstrap::CONTRIBUTORS);
        // K3-S5: where the couriers are
        $this->app->bind(GeoStore::class, RedisGeo::class);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('courier.access', EnsureCourierAccess::class);
        $router->aliasMiddleware('courier.envelope', CourierEnvelope::class);
        // K3: the phone's signs of life, and the token of its positions
        $router->aliasMiddleware('courier.heard', HearCourier::class);
        $router->aliasMiddleware('courier.ingest-token', HandOutIngest::class);
        // K3: POST /courier/locations alone
        $router->aliasMiddleware('courier.ingest', EnsureIngest::class);
        $router->aliasMiddleware('courier.locations-body', ReadLocationsBody::class);

        // K2-S5: what the staff were told about a courier's cash follows what happens to it (all three events come after the commit)
        Event::listen(CourierCashChanged::class, static fn (CourierCashChanged $event) => rescue(fn () => app(CashNotices::class)->accountChanged($event->storeId)));
        Event::listen([DeliveryUpdated::class, DeliveryReleased::class],
            static fn (DeliveryUpdated|DeliveryReleased $event) => rescue(fn () => app(CashNotices::class)->deliveryMoved($event->storeId, $event->deliveryUuid, $event->courierId)));
        // K2-FN: a till opened or closed. After its commit, and the till waits for nothing: one read of the flag, the rest is queued
        Event::listen(ShiftChangedBroadcast::class, static function (ShiftChangedBroadcast $event): void {
            if (in_array($event->change, ['opened', 'closed'], true)) {
                rescue(fn () => Features::enabledInRequest(Features::COURIER_APP, $event->storeId) ? Bus::dispatch(new ReviewCashNotices($event->storeId)) : null);
            }
        });
        Event::listen(TransactionRolledBack::class, static fn () => app(CashRefusals::class)->rolledBack());

        // GET /courier/* and POST /courier/sync: per caller (never per IP: couriers of one store share a network)
        RateLimiter::for('courier', fn (Request $request) => Limit::perMinute((int) config('courier.rate_limit_per_minute'))
            ->by('courier:' . ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // K3, GET /orders/{uuid}/tracking: per customer
        RateLimiter::for('order-tracking', fn (Request $request) => Limit::perMinute((int) config('courier.gps.tracking.rate_per_minute'))
            ->by('order-tracking:' . ($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
