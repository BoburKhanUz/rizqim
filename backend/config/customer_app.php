<?php

/*
| Phase 9 (C0-F): the customer mobile app (PHASE9 plan 6.1). Everything the app's sign-in, account and release gate
| read is here, from the environment. The links of GET /app/config are not configured: they are built from
| services.site.url and services.telegram.bot_username (CustomerAppServiceProvider::links).
*/

return [
    // Off: every new customer app route answers 403 customer_app_off (GET /app/config still answers and says so).
    // POST /auth/phone/verify is closed for customers too: with a customer_mobile device 403 customer_app_off,
    // without one 422 device_required, so no customer signs in by phone while the app is off (before the app that was
    // possible; the Mini App signs in with Telegram). Unchanged: `account: staff` (the partner panel, the courier) and
    // the till's PIN. An account without Telegram cannot sign in at all then, so it cannot take a deletion request
    // back either: docs/OPERATIONS.md 47.6 before switching off
    'enabled' => (bool) env('CUSTOMER_APP_ENABLED', false),

    // The release gate of GET /app/config: an app below min_version is `outdated` (no new order); 0.0.0: nobody is.
    // `url`: the store page the "update" button opens
    'release' => [
        'min_version' => (string) env('CUSTOMER_APP_MIN_VERSION', '0.0.0'),
        'latest' => (string) env('CUSTOMER_APP_LATEST_VERSION', '0.0.0'),
        'url' => (string) env('CUSTOMER_APP_STORE_URL', ''),
    ],

    // Sign-in codes texted to phones that hold no account yet (client = customer_mobile): the platform's budget for
    // them a day and a minute, per client address a day (many people share a mobile operator's), and per phone a day
    // (a stranger's phone is not to be rung all day). Past any of them the answer is the same 200, without an SMS
    'unknown_sms' => [
        'per_day' => (int) env('CUSTOMER_APP_UNKNOWN_SMS_PER_DAY', 300),
        'per_minute' => (int) env('CUSTOMER_APP_UNKNOWN_SMS_PER_MINUTE', 10),
        'per_address_per_day' => (int) env('CUSTOMER_APP_UNKNOWN_SMS_PER_ADDRESS_PER_DAY', 40),
        'per_phone_per_day' => (int) env('CUSTOMER_APP_UNKNOWN_SMS_PER_PHONE_PER_DAY', 5),
    ],

    // A sign-in on a new device confirmed in Telegram: the request's lifetime (seconds), how many an account may be
    // sent an hour and a day, and how long a device the holder refused cannot ask again (hours)
    'approval' => [
        'ttl' => 600,
        'per_hour' => 3,
        'per_day' => 5,
        'device_block_hours' => 24,
    ],

    // H3a (owner, 31.12.2026): the sign-in code comes through the Telegram bot when the phone's one account has used it and
    // did not block it; otherwise by SMS (`channel: auto` of POST /auth/phone/send-code; Identity\BotCode). Off: always by
    // SMS, and codes of the bot open nothing. How many codes an account may be sent an hour and a day, whoever asks, and
    // the whole platform a minute and a day (past them: SMS). How long the app waits for Telegram's answer, and for how long
    // nobody asks Telegram after it did not answer (a 429 says itself for how long, down_at_most is the end of that): a request
    // that waits holds a worker of the `default` PHP-FPM pool, where orders are placed (seconds)
    'bot_code' => [
        'enabled' => (bool) env('CUSTOMER_BOT_CODE_ENABLED', true),
        'per_hour' => 5,
        'per_day' => 10,
        'platform_per_minute' => 60,
        'platform_per_day' => 3000,
        'timeout' => 2.5,
        'down_for' => 45,
        'down_at_most' => 60,
    ],

    // Lifetimes of the one-time tokens, seconds: "is this account yours", the choice between several accounts, a
    // phone change
    'claim' => ['ttl' => 600],
    'selection' => ['ttl' => 300],
    'phone_change' => ['ttl' => 900],

    // A phone proved by SMS longer ago than this on an account without Telegram no longer names its holder (days)
    'proof_max_age_days' => 180,

    'sign_in_notice' => ['keep_days' => 30],

    // "Not mine" moved a phone's proof to a new account: for this many days the previous holder can take it back by
    // proving the phone again in the Mini App (PhoneProofReturn); the record is pruned after it (customer-app:prune)
    'proof_return_days' => 30,

    // H9's limit: at most this many new accounts on one phone in 30 days ("not mine" / "I cannot reach Telegram"
    // answered again and again); past it the sign-in is refused, 429 `new_account_limit` (PhoneProofReturn)
    'new_account' => ['per_30_days' => 3],

    // The store reviewers' account: one phone and one code from the environment, off outside a review
    'review' => [
        'enabled' => (bool) env('CUSTOMER_APP_REVIEW_ENABLED', false),
        'phone' => env('CUSTOMER_APP_REVIEW_PHONE'),
        'code' => env('CUSTOMER_APP_REVIEW_CODE'),
    ],
];
