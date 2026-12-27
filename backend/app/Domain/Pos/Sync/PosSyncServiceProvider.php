<?php

namespace App\Domain\Pos\Sync;

use App\Domain\Pos\Setup\PosBootstrap;
use App\Models\ChannelPrice;
use App\Models\Device;
use App\Models\Modifier;
use App\Models\ProductVariant;
use App\Services\Catalog\PriceHistory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * P3-31: the offline limited mode (docs/POS_SPEC.md §5): the `offline` section of GET /pos/bootstrap (what a till keeps
 * to sell through an outage) and the rate limit of POST /pos/sync (a drained queue after an hour comes in a few dozen
 * batches; per till). Review P3-35: the POS price history (PriceHistory) follows every price change. P6: the `lan`
 * section of GET /pos/bootstrap (the local bridge's keys, App\Domain\Pos\Lan).
 */
class PosSyncServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([OfflineBootstrapSection::class, \App\Domain\Pos\Lan\LanBootstrapSection::class], PosBootstrap::CONTRIBUTORS);
    }

    public function boot(): void
    {
        // Review P3-35: every price a till may have sold at offline (PriceHistory)
        ProductVariant::saved(function (ProductVariant $variant) {
            if ($variant->wasRecentlyCreated || $variant->wasChanged('price')) {
                app(PriceHistory::class)->recordVariant((int) $variant->id);
            }
        });
        $channelPrice = function (ChannelPrice $row) {
            if ($row->product_variant_id !== null) {
                app(PriceHistory::class)->recordVariant((int) $row->product_variant_id);
            }
        };
        ChannelPrice::saved($channelPrice);
        ChannelPrice::deleted($channelPrice);
        Modifier::saved(function (Modifier $modifier) {
            if ($modifier->wasRecentlyCreated || $modifier->wasChanged('price_delta')) {
                app(PriceHistory::class)->recordModifier($modifier);
            }
        });

        // Wave X (au3 H1): money that reached the server while its till had no open shift joins the till's next
        // shift as it opens (inside the open's transaction; never in its way)
        \App\Models\PosShift::created(fn (\App\Models\PosShift $shift) => UnallocatedPayments::adoptInto($shift));

        RateLimiter::for('pos-sync', fn (Request $request) => Limit::perMinute(120)->by(
            ($device = $request->user('device')) instanceof Device ? 'pos-sync:' . $device->id : 'ip:' . $request->ip()
        ));
    }
}
