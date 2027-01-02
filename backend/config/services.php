<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME'),
        'webapp_url' => env('TELEGRAM_WEBAPP_URL'),
        // T3: the Mini App's short name in BotFather (t.me/<bot>/<short>?startapp=...). Unset: campaign and store links
        // are t.me/<bot>?startapp=..., which needs the bot's Main Mini App set in BotFather (docs/OPERATIONS.md)
        'miniapp_short_name' => env('TELEGRAM_MINIAPP_SHORT_NAME'),
        // Platform alerts for superadmins (e.g. a delivered order whose ledger booking failed); none when unset
        'superadmin_chat_id' => env('TELEGRAM_SUPERADMIN_CHAT_ID'),
        // P4-15: the ops group that hears about monitoring alerts (opened and resolved); the superadmin chat when unset
        'ops_chat_id' => env('TELEGRAM_OPS_CHAT_ID'),
    ],

    // The bot of RIZQIM's field agents (config/agents.php): a bot of its own, so that no launch and no update of the customers'
    // bot is good there, nor the other way round. Its Mini App is at the customers' address + /agents/ (Agents::appUrl())
    'agent_telegram' => [
        'bot_token' => env('AGENT_TELEGRAM_BOT_TOKEN'),
        'webhook_secret' => env('AGENT_TELEGRAM_WEBHOOK_SECRET'),
        'bot_username' => env('AGENT_TELEGRAM_BOT_USERNAME'),
    ],

    // P4-32: the partner web panel (partner/web), where a store's top-up payment returns to; APP_URL when unset
    'partner_web' => [
        'url' => env('PARTNER_WEB_URL'),
    ],

    // The public site (infra/landing): the bot's phone request links its /shartlar and /maxfiylik pages
    'site' => [
        'url' => env('SITE_URL', 'https://rizqim.uz'),
    ],

    // Phase 9: the customer app's link host (infra/links); an app order's payment returns to <url>/p/<order uuid>
    'links' => [
        'url' => env('LINKS_URL') ?: 'https://links.rizqim.uz',
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Platform-level merchant credentials. No defaults at all: secrets so the webhooks fail closed when unset, ids so a
    // server without them never sends customers to a sample Click service / Payme cashbox (go-live review)
    'click' => [
        'secret_key' => env('CLICK_SECRET_KEY'),
        'service_id' => env('CLICK_SERVICE_ID'),
        'merchant_id' => env('CLICK_MERCHANT_ID'),
        // P3-14: Merchant API user (Click cabinet) for sending fiscal receipt items; unset = no Click fiscal data
        'merchant_user_id' => env('CLICK_MERCHANT_USER_ID'),
    ],

    'payme' => [
        'secret_key' => env('PAYME_SECRET_KEY'),
        'merchant_id' => env('PAYME_MERCHANT_ID'),
    ],

    // Wave P: Paylov (developer.paylov.uz). merchant_id names the checkout link; consumer_key/consumer_secret and
    // username/password get the API token (subscribe/authorization) that confirms each payment, refunds it and
    // registers its fiscal receipt; callback_login/callback_password are the Basic Auth Paylov sends to our webhook
    // (merchants/paylov-payment-gateway, "STEP 1"). No defaults: the webhook fails closed and checkout refuses Paylov
    // (payment_provider_unconfigured) until all of them are set here or in Tizim → To'lov tizimlari.
    'paylov' => [
        'merchant_id' => env('PAYLOV_MERCHANT_ID'),
        'consumer_key' => env('PAYLOV_CONSUMER_KEY'),
        'consumer_secret' => env('PAYLOV_CONSUMER_SECRET'),
        'username' => env('PAYLOV_USERNAME'),
        'password' => env('PAYLOV_PASSWORD'),
        'callback_login' => env('PAYLOV_CALLBACK_LOGIN'),
        'callback_password' => env('PAYLOV_CALLBACK_PASSWORD'),
        // The docs call it BASE_URL and show gw2.paylov.uz only in an example (subscribe/card-bind/create-link): the
        // host Paylov names at onboarding goes here
        'base_url' => env('PAYLOV_BASE_URL', 'https://gw2.paylov.uz'),
        // merchants/creating-payment-link: "Combine encoded query with base URL (https://my.paylov.uz/checkout/create/{query})"
        'checkout_url' => env('PAYLOV_CHECKOUT_URL', 'https://my.paylov.uz/checkout/create/'),
    ],

    // Review S#7: Tizim → To'lov tizimlari may put a platform provider in `test` (Payme's sandbox checkout) on
    // APP_ENV=production only with this set: a live customer would otherwise pay into the sandbox
    'payments' => [
        'allow_test_mode' => (bool) env('PAYMENTS_ALLOW_TEST_MODE', false),
    ],

    // Address search / reverse geocoding behind /api/v1/geocode/* (see App\Services\Geo). The Mini App never calls a
    // geocoder directly: the server adds the identification, caching and rate limiting a provider's usage policy asks for.
    'geocoding' => [
        // Only "nominatim" is implemented; others are added in App\Services\Geo\GeocoderManager
        'provider' => env('GEOCODING_PROVIDER', 'nominatim'),
        // Seconds an answer is remembered (minimum one day, default a week)
        'cache_ttl' => (int) env('GEOCODING_CACHE_TTL', 604800),
    ],

    'nominatim' => [
        'base_url' => env('NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org'),
        // Contact put into the User-Agent as the usage policy of the public instance requires; falls back to APP_URL
        'email' => env('NOMINATIM_EMAIL'),
        'accept_language' => 'uz,ru',
        'country_codes' => 'uz',
        'timeout' => 5,
        // The public instance allows 1 request per second for the whole platform. 0 turns the pause off (self-hosted Nominatim only)
        'min_interval' => (float) env('NOMINATIM_MIN_INTERVAL', 1),
        // Seconds a request may wait for the request slot before the API answers 503 (with Retry-After): short, so a
        // queue of cache misses never ties up PHP workers
        'lock_wait' => 0.5,
    ],

    // SMS through Eskiz (sms_driver = eskiz): the email and password are control-centre settings, never here
    'eskiz' => [
        'timeout' => 10,
        'connect_timeout' => 5,
    ],

    // Wave P: the owner's SMS gateway (sms_driver = onlinegroup). The API key is a control-centre secret
    // (onlinegroup_api_key, or ONLINEGROUP_API_KEY in .env), never here. Docs: https://sms.onlinegroup.uz/docs
    'onlinegroup' => [
        'base_url' => env('ONLINEGROUP_SMS_BASE_URL', 'https://sms.onlinegroup.uz'),
        'timeout' => 10,
        'connect_timeout' => 5,
        // A code lives 5 minutes (PhoneOtpService passes its own lifetime): a code the gateway could not hand to a SIM
        // by then expires unsent. Every other message (a booking confirmation, a Telegram link) waits up to
        // message_ttl_seconds in the gateway's queue.
        'ttl_seconds' => 300,
        'message_ttl_seconds' => (int) env('ONLINEGROUP_SMS_MESSAGE_TTL', 3600),
    ],

];
