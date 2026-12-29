<?php

/*
| The store reviewers of the partner and the courier app (docs/PLAY_CONSOLE.md, "App access"): Google asks for a sign-in
| without a one-time code. One phone and one six-digit code per app, for one account made for it in ONE store, the demo
| store. Off outside a review: then the sign-in, the sessions it opened and the account itself are closed.
|
| Read by App\Services\Auth\StaffReview only; `app:check-production` warns while an app is on and refuses weak values.
| The customer app has its own (config/customer_app.php, `review`): a customer who sees no store.
*/

return [
    // stores.id of the demo store. An account of any other store never signs in this way
    'store_id' => env('STAFF_APP_REVIEW_STORE_ID'),

    'apps' => [
        // A manager of the demo store
        'partner' => [
            'enabled' => (bool) env('PARTNER_APP_REVIEW_ENABLED', false),
            'phone' => env('PARTNER_APP_REVIEW_PHONE'),
            'code' => env('PARTNER_APP_REVIEW_CODE'),
        ],
        // A courier of the demo store
        'courier' => [
            'enabled' => (bool) env('COURIER_APP_REVIEW_ENABLED', false),
            'phone' => env('COURIER_APP_REVIEW_PHONE'),
            'code' => env('COURIER_APP_REVIEW_CODE'),
        ],
    ],
];
