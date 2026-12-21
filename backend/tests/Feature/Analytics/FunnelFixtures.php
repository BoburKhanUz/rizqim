<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\AnalyticsEvent;
use App\Domain\Analytics\AnalyticsPlatform;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * T4 step 16: stored Mini App events for the funnel tests, written straight into analytics_events (plain DML, as the
 * ingestion leaves them), and the rollup rows a reader test starts from.
 */
trait FunnelFixtures
{
    /** Monday 08.06.2026 .. Sunday 14.06.2026 is one ISO week; 10.06 is its Wednesday */
    protected const DAY = '2026-06-10';

    protected const MONDAY = '2026-06-08';

    /**
     * One stored event. $at is UTC (Y-m-d H:i:s).
     *
     * @param  array<string, mixed>  $columns
     */
    protected function event(User|int $user, string $session, AnalyticsEvent $event, string $at, array $columns = []): void
    {
        DB::table('analytics_events')->insert($columns + [
            'received_at' => $at, 'occurred_at' => $at, 'session_id' => $session, 'event_uid' => (string) Str::uuid(),
            'user_id' => $user instanceof User ? $user->id : $user, 'event' => $event->value, 'source' => AnalyticsEvent::SOURCE_MINIAPP,
            'platform' => AnalyticsPlatform::ANDROID->value,
        ]);
    }

    /**
     * A session of $user at $store: app_open, then one event per step name given (store_view, product_view,
     * add_to_cart, checkout_start). Returns the session id.
     *
     * @param  list<AnalyticsEvent>  $steps
     * @param  array<string, mixed>  $columns  columns of every event (platform, ...)
     */
    protected function visit(User $user, Store $store, array $steps, string $at, ?Product $product = null, array $columns = [], ?int $campaignId = null): string
    {
        $session = (string) Str::uuid();
        $this->event($user, $session, AnalyticsEvent::APP_OPEN, $at, $columns + ['campaign_id' => $campaignId]);
        foreach ($steps as $step) {
            $ids = ['store_id' => $store->id];
            if (in_array($step, [AnalyticsEvent::PRODUCT_VIEW, AnalyticsEvent::ADD_TO_CART], true)) {
                $ids['product_id'] = ($product ?? $this->product)->id;
            }
            $this->event($user, $session, $step, $at, $columns + $ids);
        }

        return $session;
    }

    /** The order_placed row the ingestion stores: the order's id and store from the server */
    protected function orderPlaced(User $user, string $session, Order $order, string $at): void
    {
        $this->event($user, $session, AnalyticsEvent::ORDER_PLACED, $at, ['order_id' => $order->id, 'store_id' => $order->store_id]);
    }

    /**
     * A Mini App order of $user placed at $at (UTC).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function placedOrder(User $user, Store $store, OrderStatus $status, string $at, array $attributes = []): Order
    {
        $order = $this->makeOrder($status, ['user_id' => $user->id, 'store_id' => $store->id, 'branch_id' => null] + $attributes);
        DB::table('orders')->where('id', $order->id)->update(['created_at' => $at]);

        return $order->refresh();
    }

    /**
     * A store week row as the night job writes it.
     *
     * @param  array<string, int>  $counts
     */
    protected function weekRow(Store|int $store, string $monday, int $users, array $counts = []): void
    {
        DB::table('analytics_funnel_daily')->insert($counts + [
            'date' => $monday, 'grain' => 2, 'store_id' => $store instanceof Store ? $store->id : $store, 'platform' => 0, 'campaign_id' => -1,
            'sessions' => $users + 2, 'users' => $users, 'store_view_sessions' => $users + 1, 'add_to_cart_sessions' => 4, 'checkout_sessions' => 3,
            'order_sessions' => 2, 'confirmed_sessions' => 2, 'delivered_sessions' => 1, 'orders_without_session' => 1, 'computed_at' => now(),
        ]);
    }

    protected function productRow(Store|int $store, string $date, int $productId, int $views, int $carts, string $quantity): void
    {
        DB::table('analytics_product_daily')->insert([
            'date' => $date, 'store_id' => $store instanceof Store ? $store->id : $store, 'product_id' => $productId,
            'view_sessions' => $views, 'add_to_cart_sessions' => $carts, 'ordered_quantity' => $quantity, 'computed_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>|null the funnel row as plain values
     */
    protected function funnelRow(int $grain, string $date, int $storeId, int $platform = 0, int $campaignId = -1): ?array
    {
        $row = DB::table('analytics_funnel_daily')->where(['grain' => $grain, 'date' => $date, 'store_id' => $storeId, 'platform' => $platform, 'campaign_id' => $campaignId])->first();
        if ($row === null) {
            return null;
        }
        $row = (array) $row;
        unset($row['date'], $row['grain'], $row['store_id'], $row['platform'], $row['campaign_id'], $row['computed_at']);

        return array_map('intval', $row);
    }
}
