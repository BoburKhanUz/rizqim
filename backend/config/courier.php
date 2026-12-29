<?php

/*
| Phase 7, the courier app (docs/PHASE7_PLAN.md). Wave K1: shifts and deliveries; K2 adds the cash section, K3 `gps`.
| Everything a store may change is a row of courier_settings; this file holds the defaults of a store without a row,
| the bounds a store's value must stay in, and what no store changes.
*/

return [
    // The defaults of courier_settings (the same figures as the column defaults of migration 2027_01_10_100100:
    // tests/Feature/Courier/ContractSchemaTest compares them). Owner answers of 27.12.2026: Q1 (a) offer with decline,
    // Q2 (a) no code, Q4 (a) no idle tracking, Q5 (a) warn, Q8 trust limit 0. A phone without the location works too: the owner
    // may require it (`tracking_required`)
    'settings' => [
        'offer_mode' => 'offer',
        'offer_timeout_s' => 180,
        'decline_enabled' => true,
        'confirmation' => 'none',
        'pickup_requires_ready' => false,
        'max_active' => 3,
        'fail_wait_s' => 600,
        'fail_return_after_s' => 1200,
        'arrival_radius_m' => 150,
        'tracking_required' => false,
        'track_idle' => false,
        'end_shift_with_cash' => 'warn',
        'pay_mode' => 'none',
        'pay_amount' => '0.00',
        'cash_limit' => '0.00',
    ],

    // [min, max] of the settings a store types (PUT /dispatch/settings; the table's CHECK holds the same bounds)
    'bounds' => [
        'offer_timeout_s' => [60, 900],
        'max_active' => [1, 10],
        'fail_wait_s' => [300, 1200],
        'fail_return_after_s' => [300, 3600],
        'arrival_radius_m' => [50, 1000],
    ],

    'offers' => [
        // An order declined or left to expire this many times is released and the staff are told (5.2)
        'max_per_order' => 3,
    ],

    'shift' => [
        // The shift ends by itself after this many hours unless a delivery is on the way (5.1 `max`)
        'max_hours' => 16,
        // The life of the permission key courier:shift:{shiftId} (and, from K3, of the ingest token)
        'key_ttl_hours' => 24,
    ],

    'sync' => [
        // POST /courier/sync: ops per batch
        'max_ops' => 50,
        // An op older than this is rejected `too_old` and listed for the staff (Z10)
        'max_age_hours' => 72,
        // How long an op waits for the order's lock before it is answered `retry` (a till holds it for a moment)
        'lock_timeout_ms' => 3000,
        // The batch stops taking new ops after this long and answers the rest `retry`: the app waits 30 s for an answer,
        // nginx 300 s
        'batch_budget_ms' => 15000,
        // An op that failed this many times with an error of ours is refused for good and handed to the staff
        'max_failures' => 10,
    ],

    'confirmation' => [
        // The customer's code: HMAC(key, order uuid) mod 10^digits; never stored, never sent to the courier app.
        // Its own key, not APP_KEY (section 4 "Sirlar")
        'code_key' => env('COURIER_CODE_KEY'),
        'digits' => 4,
        // Wrong codes before `code_locked`, counted over sync and POST /orders/{uuid}/complete together
        'max_attempts' => 5,
    ],

    'privacy' => [
        // The customer and the address leave a courier's answers this long after the delivery was delivered
        // (deliveries.ended_at; a cancelled one hides both at once) (section 4)
        'customer_visible_hours' => 2,
    ],

    'retention' => [
        'delivery_events_days' => 180,
        'delivery_declines_days' => 180,
        'courier_ops_days' => 30,
        'telegram_order_messages_days' => 30,
        // deliveries.arrived_lat/lng and done_lat/lng, counted from ended_at (the distances and arrived_far stay)
        'coordinates_days' => 30,
    ],

    // CheckUnacceptedAssignmentsJob: assignments read at a time
    'late_chunk' => 200,

    // GET /courier/* and POST /courier/sync, per caller per minute (throttle:courier)
    'rate_limit_per_minute' => 120,

    // K3, where the couriers are (docs/PHASE7_PLAN.md 5.1, 7.5 and "K3-S0 da aniqlangan"). Every number of the wave is here
    'gps' => [
        // The server's switch; the store's own is the `courier_gps` flag (App\Domain\Courier\Tracking\Gps). Off: waves K1-K2
        'enabled' => (bool) env('COURIER_GPS_ENABLED', false),
        // Signs the ingest tokens (32 characters at least, else tracking stays off). Its own key, not APP_KEY
        'ingest_key' => env('COURIER_INGEST_KEY'),

        // What the phone is told (`gps` of GET /courier/me). With an order; without one (track_idle); standing still
        'active' => ['sample_s' => 10, 'min_distance_m' => 25, 'upload_s' => 30],
        'idle' => ['sample_s' => 60, 'min_distance_m' => 150, 'upload_s' => 120],
        'paused' => ['sample_s' => 60, 'heartbeat_s' => 300],
        // Points in a batch, and the oldest one worth sending: only the newest is kept
        'max_batch' => 50,
        'max_age_s' => 300,
        // As sent and unpacked; nginx's cap too (docker/nginx.conf)
        'max_body_bytes' => 16384,

        // A point outside these is left out
        'max_accuracy_m' => 100,
        'max_speed_kmh' => 150,
        // How far ahead of the server a shifted time may be: taken as now up to here, left out above
        'future_tolerance_s' => 60,

        // The Redis of the positions (config database.redis.geo): courier:pos:{courier}, courier:hb:{courier}
        'connection' => 'geo',
        'position_ttl_s' => 180,
        'signal_ttl_hours' => 24,

        // Seconds without a signal. on_delivery: accepted ... at_customer (a batch every 30-60 s); waiting: the rest (one
        // every 5 minutes, and Android's Doze lets the alarm through once in 9)
        'online' => ['on_delivery_s' => 180, 'waiting_s' => 720],
        'lost' => ['on_delivery_s' => 300, 'waiting_s' => 900, 'push_every_s' => 1800, 'staff_after_s' => 600],
        'stale_after_s' => 1800,
        // Nobody at all heard for after_s: our outage, not theirs, when so many `couriers` fell silent together, for max_s at
        // most; of fewer, when no till, panel or customer got through either, for alone_max_s at most (Staff\OurOutage)
        'outage' => ['after_s' => 180, 'couriers' => 3, 'max_s' => 21600, 'alone_max_s' => 3600],

        // `geo:pressure`: the steps of upload_s
        'pressure_upload_s' => [30, 60, 120, 300],

        // GET /orders/{uuid}/tracking
        'tracking' => [
            'visible_s' => 120,
            // No customer sees the courier within this of the door of another order of the same trip
            'door_radius_m' => 300,
            // For so long after an order was over its courier may be at its door yet; where that is nobody knows (no pin in the
            // address), no customer sees them at all until then
            'door_unknown_s' => 1800,
            'poll_s' => 15,
            'poll_pressure_s' => 60,
            'rate_per_minute' => 20,
            // Added to the ETA for every customer who comes first
            'stop_minutes' => 3,
        ],
    ],

    // Straight line x 1.3, 20 km/h, rounded up to 5 minutes (section 4 "Masofa va ETA")
    'eta' => [
        'detour_factor' => 1.3,
        'speed_kmh' => 20,
        'round_minutes' => 5,
    ],
];
