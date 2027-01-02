<?php

/*
| RIZQIM's field agents (docs/AGENTS.md). What the business decides about them (how long a place is reserved, how many dishes a
| place needs, what an agent is paid) is not here and has no default anywhere: the superadmin types it in the control centre
| (App\Services\Admin\System\SystemSettings, group `agents`).
*/
return [
    // Off: no route of theirs exists (404), nobody is asked, nothing is swept but a test order still out and old personal data
    'enabled' => (bool) env('AGENTS_ENABLED', false),

    // The text of the agreement an agent accepted: agents.consent_version
    'consent_version' => env('AGENTS_CONSENT_VERSION', '1'),

    // One launch of the Mini App
    'token_hours' => 12,
    'invite_hours' => 72,

    // Technical limits (App\Domain\Agents\AgentsServiceProvider and the services that count by themselves)
    'limits' => [
        'requests_per_minute' => 120,
        'session_per_minute_ip' => 20,
        // Counted by the sign-in once the launch is verified: an id nobody has proved is not worth a counter
        'session_per_minute_telegram' => 10,
        'similar_per_minute' => 30,
        'similar_per_day' => 300,
        'photos_per_hour' => 30,
        'places_per_day' => 20,
        // Each may say whether a staff's number is an agent's
        'submits_per_day' => 40,
        'test_orders_per_day' => 10,
        'disputes_per_day' => 20,
        // The owner's code: for one phone all agents together, for one agent, for one place
        'consent' => [
            'phone' => ['minute' => 1, 'hour' => 3, 'day' => 5, 'month' => 10],
            'agent' => ['hour' => 10, 'day' => 30],
            'place' => 6,
            // Every "Kod yuborish" of a day, sent or refused: what is said of a phone is no directory of phones
            'tries' => ['agent' => 60, 'place' => 20],
            'resend_seconds' => 30,
            // After "Bu men emasman" no message of any agent goes to the phone
            'denied_days' => 30,
        ],
    ],

    // How long a test order waits for the staff
    'test_order_minutes' => 10,

    // When the owner's phone, name and the positions of a place go, and its photos with them
    'retention' => [
        'unagreed_days' => 30,
        'released_days' => 180,
    ],
];
