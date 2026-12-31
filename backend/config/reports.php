<?php

return [

    // Wave H (docs/H_DESIGN.md 3): the owner's nightly Telegram report (App\Domain\Pos\Reports\OwnerDailyReports,
    // `reports:dispatch-daily` every minute). Built and sent by the worker of the `reports` queue
    // (config('orders.reports.queue')), never on the till's request path.
    'daily' => [
        // A store without a settings row gets these (reports:ensure-settings); the owner changes them in the panel
        'default_send_time' => '23:30',
        // `owners`: the owners' private chats; `store_chat`: the store's Telegram group (staff may read it)
        'default_recipients' => 'owners',

        // Telegram messages a second for a wave of reports: a report waits (its place in the wave ÷ this) seconds.
        // Telegram allows ~30 a second per bot, shared with the order alerts (as config('admin.store_broadcasts'))
        'rate_per_second' => max(1, (int) env('REPORTS_DAILY_RATE_PER_SECOND', 5)),
        // Stores taken per query by the dispatcher, and the most it takes in one run (the rest: the next minute)
        'batch' => 500,
        'max_per_run' => max(500, (int) env('REPORTS_DAILY_MAX_PER_RUN', 5000)),

        // A day whose send time passed more than this many days ago is not sent any more (`missed`)
        'max_late_days' => 2,
        // A run still `pending` this many minutes after its last sign of life was lost by the queue: the dispatcher
        // queues it again (what went out already is not sent again); past max_late_days it is closed as `unknown`
        'requeue_pending_after_minutes' => 30,
        // A store whose dispatch failed (reported) is taken again this many minutes later; the others are not held up
        'retry_after_error_minutes' => 10,
        // The one late-sales correction is looked at this many minutes into the next business day
        'correction_after_minutes' => 60,
        // statement_timeout of the report's read queries
        'statement_timeout_ms' => 10000,
        // The seconds a message waits for the reasons of the day ("Kechagi kun") and the cost sweep before them; not ready
        // by then: it goes out without them
        'reasons_seconds' => 20,

        // A1: the profit message (owner_report_settings.include_profit) gives no profit figure when less than this
        // share of the day's takings has a recorded cost; it says that the coverage is low instead
        'profit_min_coverage_percent' => 50,
    ],

];
