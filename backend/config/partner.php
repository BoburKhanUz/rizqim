<?php

/*
| Phase 8, the partner's mobile app (docs/PHASE8_PLAN.md). Wave H0: the alarm of a new order (section 4). Wave H2:
| managing. Everything here is the platform's: what a store may change is a row of a table (partner_alert_settings).
*/

$queue = trim((string) env('PARTNER_ALERTS_QUEUE', 'default'));

return [
    'alerts' => [
        // The queue of RingOrderAlert and SendAlertRing. `default` until the worker reads `alerts` too (docker-compose.yml:
        // --queue=alerts,default,broadcasts): a name no worker reads means no alarm rings. An empty name is `default`
        'queue' => $queue !== '' ? $queue : 'default',

        // 4.4: seconds between two rings, and since started_at of each step of the escalation
        'repeat_s' => 30,
        'escalate_after_s' => 90,      // step 2: owners on `escalation`, the store's Telegram group
        'sms_after_s' => 180,          // step 3
        'center_after_s' => 300,       // step 4: UnseenPaidOrdersSource
        'expire_after_s' => 600,       // ring_until

        // A branch where nobody has a ready phone (4.5): step 2 at once, step 3 after this many seconds. Where a linked
        // phone rings (another store's account of the same person): both after escalate_after_s
        'no_ready_phone_sms_after_s' => 30,

        // 4.6, kind `accept` only: a branch whose till was seen this recently is given the first seconds alone
        'pos_first_delay_s' => 15,
        'pos_seen_within_s' => 180,

        // android.ttl of the pushes (OrderAlertPushEvent::ttl): a ring FCM holds longer than that dies there
        'ring_ttl_s' => 30,
        'stop_ttl_s' => 60,

        // 5.3: the phones of the same person's accounts in other stores ring too (same verified sign-in phone)
        'ring_linked_accounts' => (bool) env('PARTNER_ALERTS_RING_LINKED_ACCOUNTS', true),

        'sms' => [
            'ttl_s' => 120,
            'max_recipients' => 3,
            // Per store and calendar day of the store; over the whole platform and hour (then the step is off until
            // the next hour and the operator on duty is told)
            'store_daily_limit' => 20,
            'platform_hourly_limit' => 200,
        ],

        'test' => [
            // POST /staff/alerts/test: time to lock the phone, and how often a person may ask
            'delay_s' => 15,
            'per_hour' => 6,
        ],

        'receipts' => [
            'max_items' => 50,
        ],

        'away' => [
            'max_days' => 7,
        ],

        // alerts:prune, nightly
        'retention' => [
            'deliveries_days' => 30,
            'alerts_days' => 180,
        ],
    ],

    // Wave H2 (6.8). How long a pause may be is the contract's (BranchPauseRequest)
    'pause' => [
        // alerts:prune, nightly: days after the pause ended
        'retention_days' => 180,
    ],

    // A branch's own numbers for the SMS step, besides the owner and the managers
    'sms_phones' => [
        // 2 at most: a check of the database too (partner_alert_settings)
        'max' => 2,
        // Codes sent to numbers a store wants to add, per store and day, on top of the limits of every SMS code. Counted where
        // a code is handed to the gateway, not by a `throttle:` (that one runs before the permission check: anybody of the store could spend it)
        'codes_per_store_daily' => 10,
    ],

    // GET /partner/today
    'today' => [
        'cache_s' => 60,
    ],
];
