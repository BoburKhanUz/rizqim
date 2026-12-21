<?php

/*
 * Wave P, step 2 (docs/ANALYTICS_PLAN.md 4.1, A.3, A.4): first-party Mini App analytics events, POST /api/v1/analytics/events.
 *
 * Off by default: no event is stored and the per-user daily counters (events, sessions) are not touched until the
 * privacy policy text of step 1 is published (plan section 9) and the owner switches it on with ANALYTICS_ENABLED=1.
 * The route's per-request limiter (user, session, address) runs before the controller and still counts every request.
 */
return [
    'enabled' => (bool) env('ANALYTICS_ENABLED', false),

    // T3 step 4 (docs/ANALYTICS_PLAN.md 4-qadam): campaign and store-link attribution (user_attributions,
    // pending_attributions, the launch marker that verifies an app_open's campaign claim). Follows ANALYTICS_ENABLED
    // unless ANALYTICS_ATTRIBUTION_ENABLED is set, so it can be switched on or off on its own. Off: the recorder
    // returns at once (no query, no cache write); campaign links, QR codes and the `s_<uuid>` store link still work
    'attribution' => [
        'enabled' => (bool) env('ANALYTICS_ATTRIBUTION_ENABLED', env('ANALYTICS_ENABLED', false)),
        // How long a bot /start campaign or store link waits for the person to register (decision 5-A)
        'pending_days' => 30,
        // How long a login's signed campaign / store launch may be claimed by the session's app_open
        'launch_marker_hours' => 12,
    ],

    // Ingestion limits (A.4). The per-request limits are the `analytics-events` rate limiter (AppServiceProvider);
    // events_per_day (stored events) and sessions_per_day (new session ids) are per user and enforced by
    // App\Domain\Analytics\EventIngestor. nginx has its own coarser limits in front (backend/docker/pools.sh, NGINX_ANALYTICS_*)
    'limits' => [
        'max_body_bytes' => 32768,
        'max_events' => 50,
        'requests_per_minute_user' => 20,
        'requests_per_minute_session' => 20,
        // Generous: behind a carrier NAT many customers share one address (as the telegram-auth limiter)
        'requests_per_minute_ip' => 600,
        'events_per_day' => 3000,
        // One account making many one-event sessions would skew a store's session-counted funnel
        'sessions_per_day' => 50,
    ],

    /*
     * Wave P, step 5 (docs/ANALYTICS_PLAN.md 4.2; docs/T3 design section 1): the rizqim.uz visit counter
     * (POST /api/v1/landing/visits -> landing_daily_visits) and the application form's utm_* columns. Its own key
     * (so it can be switched on alone), defaulting to the main flag. Off: the endpoint still answers 204 and stores
     * nothing, the application form drops utm_*. The route's limiter (`landing-visits`) counts every request.
     */
    'landing' => [
        'enabled' => (bool) env('ANALYTICS_LANDING_ENABLED', env('ANALYTICS_ENABLED', false)),
        'requests_per_minute_ip' => 120,
        // New (day, path, utm, referrer host, lang) rows a day; past it utm_* and referrer_host collapse to "other"
        'max_new_dimension_rows_per_day' => 2000,
        // ...of which one address (an HMAC of it) may open this many a day, so one client cannot use up the whole budget
        'max_new_dimension_rows_per_day_per_ip' => 20,
        // landing_daily_visits rows older than this many months are deleted by landing:prune-visits (monthly)
        'retention_months' => 25,
    ],
];
