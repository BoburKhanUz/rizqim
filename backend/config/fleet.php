<?php

/*
| RIZQIM's own couriers (docs/PHASE8_COURIERS_PLAN.md, stage 2; `fleet` in the code, "RIZQIM kuryeri" to people). A courier
| without a store, who carries the orders of any store that were paid online.
|
| `enabled` is the switch of the whole server. Off: /v1/fleet/* answers 404, nobody signs in as a RIZQIM courier, and every
| answer, query and behaviour of the stores' own couriers is what it was; no store may choose RIZQIM and no new order is priced
| by its tariff (one already on its way is finished and booked as it began). On only with TENANT_RLS=1 (app:check-production) and
| once every server runs the code that can read a delivery of kind `fleet`.
*/

return [
    'enabled' => filter_var(env('FLEET_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    // The rules of a RIZQIM courier's delivery: the platform's, not the store's (docs plan 4 and 5.5). What a store decides
    // for a delivery of its order whoever brings it (the confirmation code) stays the store's
    'settings' => [
        'offer_timeout_s' => 40,
        'fail_wait_s' => 600,
        'fail_return_after_s' => 1200,
        'arrival_radius_m' => 150,
        // One order at a time in the first version (plan 4)
        'max_active' => 1,
    ],

    // The text of the consent (oferta) a courier accepted: fleet_couriers.consent_version
    'consent_version' => env('FLEET_CONSENT_VERSION', '1'),

    // Who brings an order of a store that chose RIZQIM (App\Domain\Fleet\Chain\DeliveryChain). For the whole server: no screen
    // shows these
    'search' => [
        // One courier is asked at a time, for so long
        'offer_s' => 40,
        // From the acceptance of the order to the store being told to bring it itself
        'total_s' => 180,
        // So many offers in a row that nobody answered: that courier is asked again once their app is heard from
        'missed_max' => 2,
        // A courier who has accepted is late `late_min` after the food is ready, or after the `arrive_min` they have to come in
        'arrive_min' => 15,
        'late_min' => 5,
        // And so long after they accepted, whether or not the store has said that the food is ready
        'last_min' => 60,
    ],

    'shift' => [
        // A shift older than this gets no new offer and ends once nothing is on the way
        'max_hours' => 16,
        // A blocked courier's phone may still have an "Oldim" it pressed without a connection: for so long after an accepted order
        // went back to its store the session stays open to hear it, and for nothing else (Fleet::mayFinish)
        'blocked_word_min' => 60,
    ],
];
