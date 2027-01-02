<?php

namespace App\Domain\Agents;

use App\Domain\Agents\Opening\OpeningTest;
use App\Domain\Agents\Opening\TestOrder;
use App\Domain\ClientErrors\ClientErrorLimits;
use App\Events\OrderCancelled;
use App\Events\OrderStatusUpdated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * RIZQIM's field agents (docs/AGENTS.md): the rate limits of their routes. What a limit does while Redis is away is
 * App\Support\RedisAway\ThrottleWithoutRedis.
 */
class AgentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $limit = static fn (string $name): int => (int) config("agents.limits.{$name}");
        $caller = static fn (Request $request, string $what): string => "{$what}:" . ($request->user()?->getAuthIdentifier() ?? ClientErrorLimits::ipKey((string) $request->ip()));

        RateLimiter::for('agents', fn (Request $request) => Limit::perMinute($limit('requests_per_minute'))->by($caller($request, 'agents')));
        // No user yet. Per Telegram id the sign-in counts by itself, once the launch is verified
        RateLimiter::for('agents-session', fn (Request $request) => Limit::perMinute($limit('session_per_minute_ip'))->by($caller($request, 'agents-session')));
        RateLimiter::for('agents-similar', fn (Request $request) => [
            Limit::perMinute($limit('similar_per_minute'))->by($caller($request, 'agents-similar:minute')),
            Limit::perDay($limit('similar_per_day'))->by($caller($request, 'agents-similar:day')),
        ]);
        RateLimiter::for('agents-photo', fn (Request $request) => Limit::perHour($limit('photos_per_hour'))->by($caller($request, 'agents-photo')));
        RateLimiter::for('agents-submit', fn (Request $request) => Limit::perDay($limit('submits_per_day'))->by($caller($request, 'agents-submit')));
        RateLimiter::for('agents-dispute', fn (Request $request) => Limit::perDay($limit('disputes_per_day'))->by($caller($request, 'agents-dispute')));
        // Per place, whoever holds it: it rings at the restaurant
        RateLimiter::for('agents-test-order', fn (Request $request) => Limit::perDay($limit('test_orders_per_day'))->by('agents-test-order:' . strtolower((string) $request->route('uuid'))));

        // The end of a test order begins where the restaurant takes it on. It never stands in the way of the person who did
        $moved = function (OrderStatusUpdated|OrderCancelled $event) {
            if (Agents::enabled()) {
                rescue(fn () => TestOrder::is($event->order) ? app(OpeningTest::class)->moved($event->order) : null);
            }
        };
        Event::listen(OrderStatusUpdated::class, $moved);
        Event::listen(OrderCancelled::class, $moved);
    }
}
