<?php

/*
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.3, A.4): the apps' own error reports, POST /api/v1/client-errors (partner
 * web, control centre, Mini App) and POST /api/v1/pos/client-errors (the POS apps), read in Monitoring → Ilova xatolari.
 * Not analytics: it is on from the start (CLIENT_ERRORS_ENABLED=0 answers 202 and stores nothing).
 */
return [
    'enabled' => (bool) env('CLIENT_ERRORS_ENABLED', true),

    'limits' => [
        // A backstop for a setup without a body cap in front; 10 reports of an 8 KB stack fit several times over
        'max_body_bytes' => 131072,
        'max_reports' => 10,
        // The `client-errors` rate limiter (App\Domain\ClientErrors\ClientErrorLimits): a signed-in caller per user,
        // anybody else (the sign-in page) per address and stricter
        'user_per_minute' => 30,
        'user_per_day' => 300,
        'anonymous_per_minute' => 10,
        'anonymous_per_day' => 300,
        // POST /pos/client-errors, per terminal
        'device_per_minute' => 60,
        // Samples stored per group and hour (the rest only add to the group's total)
        'samples_per_group_hour' => 20,
        // New groups (fingerprints never seen) an app may open in an hour: past it a report of a new fingerprint is
        // dropped, so made-up reports cannot fill client_error_groups
        'new_groups_per_app_hour' => 300,
    ],

    'retention' => [
        // A resolved group is removed this many days after it was resolved (model:prune, daily)
        'resolved_days' => 90,
        // An open group nobody resolved and no app has reported for this long is removed as well (its samples are
        // long gone: partitions.tables.client_error_reports keeps 2 months)
        'unseen_days' => 90,
    ],

    // GET /admin/monitoring/client-errors/{id}: the newest samples shown
    'samples_shown' => 20,
];
