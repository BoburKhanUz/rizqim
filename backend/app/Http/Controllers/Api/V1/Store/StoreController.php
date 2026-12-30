<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Domain\Delivery\DeliveryPricing;
use App\Domain\Marketplace\GeoGrid;
use App\Domain\Marketplace\ListedBranches;
use App\Domain\Marketplace\StoreCards;
use App\Domain\Marketplace\WorkingBranches;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Request;

use App\Models\Store;

#[Group('Stores', "Restoranlar ro'yxati va baholash.")]
class StoreController extends Controller
{
    /**
     * Stores near the customer
     *
     * Active stores with a branch that delivers to the point (nearest first, `min_distance` in km), or with a branch
     * in the region/district. Without parameters the user's default address is used. Cash is shown as disabled when
     * the customer may not pay cash.
     *
     * Wave M2: answered from the marketplace read model (App\Domain\Marketplace\MarketplaceBrowse, docs/API.md "Market
     * o'qish modeli"): the same cards plus `accepting_orders` (open now, not order-locked, reachable). Open now: one
     * of its branches (`branches[].is_open`) takes orders at this hour; `opens_at` ("09:00" or null): when a closed one opens. With `page` or
     * `per_page` one page is answered, with `meta` {page, per_page, total, last_page}; without them every store, as
     * before. `for=checkout` (the cart) reads the database, as before. This method is the read model's fallback.
     *
     * Wave X7: `fulfilment=pickup` is answered before this method, with or without the read model
     * (MarketplaceBrowse::pickup, App\Domain\Marketplace\PickupDirectory): the nearest open stores that take pickup
     * orders, for a pin nobody delivers to.
     */
    #[QueryParameter('page', description: 'Wave M2: the page (from 1); with it or `per_page` the answer is one page and carries `meta`.', type: 'int', required: false)]
    #[QueryParameter('per_page', description: 'Wave M2: stores per page (default 20, at most 50).', type: 'int', required: false)]
    #[QueryParameter('lat', description: 'Latitude of the delivery point (with `lng`).', type: 'float')]
    #[QueryParameter('lng', description: 'Longitude of the delivery point (with `lat`).', type: 'float')]
    #[QueryParameter('region_id', description: 'Without coordinates: stores with a branch in this region.', type: 'int')]
    #[QueryParameter('district_id', description: 'Without coordinates: stores with a branch in this district.', type: 'int')]
    #[QueryParameter('fulfilment', description: 'Wave X7: `pickup` lists the nearest open stores that take pickup orders instead (no delivery-area filter; `lat` and `lng` required): the same cards, nearest first, each with `min_distance` (km) and `pickup_branch_id`. For a pin nobody delivers to.', type: 'string', required: false)]
    #[QueryParameter('radius_km', description: 'With `fulfilment=pickup`: how far to look (default 50, at most 100).', type: 'float', required: false)]
    #[QueryParameter('limit', description: 'With `fulfilment=pickup`: how many stores (default 5, at most 20).', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: bool, data: list<object>}')]
    public function index(Request $request)
    {
        $user = $request->user('sanctum') ?: $request->user();
        $lat = $request->query('lat');
        $lng = $request->query('lng');
        $regionId = $request->query('region_id');
        $districtId = $request->query('district_id');

        // Fallback to user default address if no parameters provided
        if (!$lat && !$lng && !$regionId && !$districtId && $user) {
            $defaultAddress = $user->addresses()->where('is_default', true)->first() 
                ?: $user->addresses()->first();
            if ($defaultAddress) {
                $lat = $defaultAddress->latitude;
                $lng = $defaultAddress->longitude;
                $regionId = $defaultAddress->region_id;
                $districtId = $defaultAddress->district_id;
            }
        }

        [$lat, $lng] = GeoGrid::point($lat, $lng) ?? [null, null];
        $byZones = ListedBranches::byZones();

        $query = Store::query()
            ->select('id', 'uuid', 'name', 'phone', 'address', 'logo', 'banner', 'description', 'is_open', 'is_premium', 'review_count', 'payment_settings', 'status', 'debt_balance', 'subscription_debt', 'credit_limit', 'open_time', 'close_time', 'min_order_amount', 'payment_account_type', 'timezone', 'delivery_pricing_mode', 'delivery_by') // P4-21: subscription_debt, so is_order_locked counts only the commission debt; wave P: payment_account_type (Store::paylovConfigured), never in the JSON (Store::INTERNAL_ATTRIBUTES)
            ->where('is_active', true)
            ->where('status', '!=', \App\Enums\StoreStatus::PAYMENT_REQUIRED->value)
            ->with(['branches' => function ($q) {
                ListedBranches::only($q->select('id', 'store_id', 'name', 'latitude', 'longitude', 'radius_km', 'address', 'phone'));
            }]);

        // Filter by Radius (if coords are present)
        if ($lat && $lng) {
            $query->whereHas('branches', function ($q) use ($lat, $lng, $byZones) {
                ListedBranches::reaching($q, $byZones)->whereRaw("
                    (6371 * acos(
                        cos(radians(?)) * cos(radians(latitude)) * 
                        cos(radians(longitude) - radians(?)) + 
                        sin(radians(?)) * sin(radians(latitude))
                    )) <= radius_km
                ", [$lat, $lng, $lat]);
            });

            // Include distance to nearest branch
            $query->withCount([
                'branches as min_distance' => function ($query) use ($lat, $lng, $byZones) {
                    ListedBranches::reaching($query->select(\DB::raw(
                        "MIN(
                            6371 * acos(
                                cos(radians(?)) * cos(radians(latitude)) * 
                                cos(radians(longitude) - radians(?)) + 
                                sin(radians(?)) * sin(radians(latitude))
                            )
                        )"
                    ))->addBinding([$lat, $lng, $lat], 'select'), $byZones);
                }
            ]);
            $query->orderBy('min_distance');
        } else {
            // Filter by Region/District fallback
            if ($districtId) {
                $query->whereHas('branches', function ($q) use ($districtId, $byZones) {
                    ListedBranches::reaching($q, $byZones)->where('district_id', $districtId);
                });
            } elseif ($regionId) {
                $query->whereHas('branches', function ($q) use ($regionId, $byZones) {
                    ListedBranches::reaching($q, $byZones)->where('region_id', $regionId);
                });
            } else {
                ListedBranches::anyOf($query, $byZones);
            }
        }

        // A deterministic order (heap order changes with every update): id, after the distance when there is one; the
        // read model (App\Domain\Marketplace\StoreDirectory) answers in the same order
        $query->orderBy('id');

        // Phase 8 (H2): closed while not one of its branches would take an order, as the read model says it
        $stores = WorkingBranches::mark($query)->get();

        $user = $request->user('sanctum') ?: $request->user();
        if ($user) {
            // Same rule checkout enforces, so cash is hidden exactly when an order would be refused
            if (\App\Models\Order::cashPickupBanApplies($user->id)) {
                $stores->each(function ($store) {
                    $settings = $store->payment_settings ?? [];
                    if (isset($settings['cash'])) {
                        if (is_array($settings['cash'])) {
                            $settings['cash']['enabled'] = false;
                        } else {
                            $settings['cash'] = false;
                        }
                    } else {
                        $settings['cash'] = false;
                    }
                    $store->payment_settings = $settings;
                });
            }
        }
            
        $from = app(DeliveryPricing::class)->fromPrices($stores);

        return response()->json([
            'success' => true,
            'data' => $stores->map(fn (Store $store) => (object) array_diff_key(StoreCards::ofStore($store, $from[(int) $store->id] ?? null), ['timezone' => true])),
        ]);
    }
}
