<?php

/*
|--------------------------------------------------------------------------
| Marketplace read model (wave M2, App\Domain\Marketplace)
|--------------------------------------------------------------------------
|
| The Mini App's browse reads (GET /stores, GET /catalog, GET /catalog/availability without a branch) are answered from
| documents in the cache, not from the transactional tables: one document per area (geo cell, district, region or
| "everywhere") with the store cards, one versioned menu per store and channel, and a short-lived availability
| overlay. Orders never read them: CreateOrderAction prices and checks every line against the live tables.
| docs/OPERATIONS.md, "Market o'qish modeli".
|
*/

return [

    // false: every browse read goes to the database as before wave M2 (the rollback switch)
    'read_model' => (bool) env('MARKETPLACE_READ_MODEL', true),

    // The cache store of the documents; null: the application's default (Redis in production, by the store that says when
    // it is away). If it is unreachable, each read is built from the database (slower, never wrong).
    'cache_store' => env('MARKETPLACE_CACHE_STORE') ?? (env('CACHE_STORE') === 'redis' ? 'redis_strict' : null),

    // Geo cell edge in degrees (0.05 = about 5.6 km north-south, 4.2 km east-west in Uzbekistan). A cell holds every
    // store with a branch that may reach some point of it; the exact radius check runs per request.
    'cell_degrees' => (float) env('MARKETPLACE_CELL_DEGREES', 0.05),

    // [fresh, stale] seconds. A document is rebuilt at once when its revision changes (a hook after commit), and the
    // area and feed documents also when the revision of one of their stores moves (each entry records the store token
    // it was read under; review M2 R1-1). The time limits only bound how long a change that moved no revision can stay
    // on screen, and "stale" is that bound: inside "fresh" a document is served as is; between fresh and stale it is
    // served once more and rebuilt after the response (one request rebuilds, under a lock); after "stale" it is gone.
    'ttl' => [
        'area' => [60, 120],      // store cards of an area (GET /stores, the feed's store filter)
        'menu' => [300, 3600],    // one store's menu on one channel, and its store card with branches and reviews
        'feed' => [60, 120],      // the product pool of an area (GET /catalog without store_id)
        'global' => [60, 600],    // categories and promo banners
        'availability' => [5, 15], // stop-list, sold out, batches (GET /catalog?store_id, /catalog/availability)
    ],

    // Products kept in an area's feed pool; each request shuffles the pool and shows `feed_limit` of them.
    'feed_pool' => (int) env('MARKETPLACE_FEED_POOL', 120),
    'feed_limit' => 50,

    // GET /stores?page=..: the page size when per_page is not sent, and the most a client may ask for
    /*
    | Wave Q1 (e-commerce law O'RQ-1173 art. 16): the return and refund conditions shown on a store's page ("Sotuvchi
    | haqida") while the store has not written its own (stores.return_policy is empty). One text for every such store.
    | PENDING LAWYER REVIEW: a working draft, to be replaced by the wording the lawyer approves with the public offer.
    */
    'default_return_policy' => "Taom sifatsiz bo'lsa yoki buyurtmangizga mos kelmasa, yetkazilganidan keyin 24 soat ichida RIZQIM orqali shikoyat qiling. "
        . "Restoran shikoyatni ko'rib chiqadi va pulni qaytaradi yoki taomni almashtirib beradi. "
        . "Online to'langan pulni RIZQIM qaytaradi. "
        . "Restoran asossiz rad etsa, RIZQIM qonun va restoran bilan tuzilgan shartnoma asosida pulni o'zi qaytarishi mumkin.",

    'page_size' => 20,
    'page_size_max' => 50,

    /*
    | Wave X7: a pin no store delivers to (docs/API.md "Yetkazilmaydigan manzil").
    | - GET /stores?fulfilment=pickup: the nearest open stores that take pickup orders, within `pickup.radius_km` of
    |   the pin (a client may ask for less, never for more than `pickup.radius_max_km`), `pickup.limit` of them.
    | - area_demand: "Do'kon ochilsa xabar bering". AREA_DEMAND_ENABLED=false stops new requests (the button is not
    |   shown, POST answers 503); stored ones are still answered, cancelled and pruned. Each request keeps the pin
    |   rounded to about 100 m; a closed one is deleted after `keep_days`. One store fulfils at most
    |   `max_fulfilled_per_store_per_day` requests a day (a radius stretched over a region it does not serve).
    */
    'pickup' => [
        'radius_km' => 50,
        'radius_max_km' => 100,
        'limit' => 5,
        'limit_max' => 20,
    ],
    'area_demand' => [
        'enabled' => (bool) env('AREA_DEMAND_ENABLED', true),
        'max_open_per_user' => 5,
        'keep_days' => 90,
        // Requests one store may fulfil (close, with its message) in a day; the rest wait for the next run
        'max_fulfilled_per_store_per_day' => (int) env('AREA_DEMAND_STORE_DAILY_CAP', 200),
    ],

    // How long one request may hold the rebuild lock of a document, and how long others wait for it on a cold start
    // before building it themselves.
    'lock_seconds' => 10,
    'lock_wait_seconds' => 3,

    /*
    | Store reachability (Toast's rule). OFF unless both this switch is on and the store has its own limit
    | (stores.marketplace_offline_minutes). Then a store with active POS/KDS terminals none of which contacted the
    | server for that many minutes is shown as "not accepting orders now" and checkout refuses its orders. A store
    | without paired terminals is never affected.
    */
    'reachability' => [
        'enabled' => (bool) env('MARKETPLACE_REACHABILITY', false),
        // How long the marketplace remembers a store's terminal contact (checkout always reads it live)
        'cache_seconds' => 30,
    ],

];
