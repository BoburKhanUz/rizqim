<?php

/*
| Phase 9 (C0-S3, wired by C0-I1): account deletion for customers (App\Domain\Account\Deletion; docs/OPERATIONS.md,
| "Hisobni o'chirish"). The values of the environment; every other default is the domain's own config.php, merged
| under these key by key.
*/

return [
    // Off (the default): nobody can ASK for a deletion (POST /me/deletion and /me/deletion/code answer 403
    // account_deletion_off). Everything else works whatever this says, so that switching it off strands nobody: an
    // account that already waits can still read its state and take the request back, its writes stay refused, the
    // daily job still erases what is due and sign-in still finds the markers of erased accounts.
    // Before switching it on: ACCOUNT_DELETION_MARKER_KEY below (app:check-production refuses the deploy without it).
    'enabled' => (bool) env('ACCOUNT_DELETION_ENABLED', false),

    'wait_days' => max(1, (int) env('ACCOUNT_DELETION_WAIT_DAYS', 14)),

    // A secret of its own (not APP_KEY). Set once, before the first erasure, and NEVER rotated: a marker does not
    // record which key made it, so under a new value no existing marker is found again
    'marker_key' => env('ACCOUNT_DELETION_MARKER_KEY'),

    'marker_months' => max(1, (int) env('ACCOUNT_DELETION_MARKER_MONTHS', 12)),

    'postpone_days' => max(0, (int) env('ACCOUNT_DELETION_POSTPONE_DAYS', 30)),

    // The daily job stops starting new erasures after this many seconds and the next night takes the rest (the log
    // line "Account deletion: daily run" then says left_for_next_run). It runs on the `reports` queue
    // (routes/console.php), whose worker gives a job 150 s and whose queue hands a job out again after 180 s
    // (REDIS_QUEUE_RETRY_AFTER): keep this well under both
    'run_seconds' => 100,
];
