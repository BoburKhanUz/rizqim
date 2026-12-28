<?php

/*
| Phase 7, the courier app (docs/PHASE7_PLAN.md). Wave K1: shifts and deliveries; K2 adds the cash section, K3 `gps`.
| Everything a store may change is a row of courier_settings; this file holds the defaults of a store without a row,
| the bounds a store's value must stay in, and what no store changes.
*/

return [
    // The defaults of courier_settings (the same figures as the column defaults of migration 2027_01_10_100100:
    // tests/Feature/Courier/ContractSchemaTest compares them). Owner answers of 27.12.2026: Q1 (a) offer with decline,
    // Q2 (a) no code, Q4 (a) no idle tracking, Q5 (a) warn, Q8 trust limit 0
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
        'tracking_required' => true,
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

    // Straight line x 1.3, 20 km/h, rounded up to 5 minutes (section 4 "Masofa va ETA")
    'eta' => [
        'detour_factor' => 1.3,
        'speed_kmh' => 20,
        'round_minutes' => 5,
    ],
];
