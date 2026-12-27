<?php

// Phase 9, C0-S3: account deletion (App\Domain\Account\Deletion): the DEFAULTS, merged under `account_deletion` by
// AccountDeletionServiceProvider. No env() here (it reads nothing once the configuration is cached, and only files
// of config/ may call it): the environment's values, the marker key first of all, come from
// config/account_deletion.php, which wins over these defaults key by key.
return [

    // Days between the request and the erasure; the request can be taken back until the daily job has run
    // (owner decision Q3: 14)
    'wait_days' => 14,

    // The secret that keys the phone and Telegram hashes of erased_account_markers (HMAC-SHA256; set in
    // config/account_deletion.php from ACCOUNT_DELETION_MARKER_KEY). A secret of its own, not APP_KEY:
    // rotating either must not touch the other. Without it an account that owes a debt, is banned from cash or used
    // a once-per-customer promo code is NOT erased (its request stays pending and the daily job reports it); every
    // other account is. app:check-production refuses to start a deployed environment without it.
    // NEVER ROTATE IT: a marker does not record which key made it, so under a new value no existing marker is found
    // again (debts and bans are orphaned, and nothing says which rows). Set it once, before the first erasure.
    'marker_key' => null,

    // How long a marker that holds a debt or promo uses is kept. Proposed, not decided: the lawyer confirms the
    // period (plan 3.1, [Y]). A marker that holds only a cash ban ends with the ban.
    'marker_months' => 12,

    // An unfinished order or a refund request still waiting on the day postpones the erasure by a day at a time,
    // for at most this many days after the wait; then the account is erased whatever is open
    'postpone_days' => 30,

    // A Telegram account without a proved phone confirms the request with a sign-in this fresh (minutes)
    'fresh_sign_in_minutes' => 5,

    // The daily job walks every due request; it stops starting new erasures after this many seconds and the next run
    // takes the rest. Keep it well under the job's own timeout (ErasePendingAccounts::$timeout, 140)
    'run_seconds' => 100,

    // Due requests read per step of that walk
    'chunk' => 200,
];
