<?php

// A whole number above zero, else the default: an empty line in .env (`HEALTH_REPORTS_AGE_WARN_MINUTES=`) must not
// read as 0 = "no limit" (wave V review, N2)
$positive = static fn (mixed $value, int $default): int => is_numeric($value) && (int) $value > 0 ? (int) $value : $default;

return [

    // Scheduler yurak urishi (cache) shu soniyadan eski bo'lsa scheduler "stale" hisoblanadi (har daqiqada yoziladi)
    'scheduler_max_age' => (int) env('HEALTH_SCHEDULER_MAX_AGE', 180),

    // Navbatdagi joblar shu sondan oshsa /health "degraded" (200) qaytaradi (`default` navbati)
    'queue_backlog_warn' => (int) env('HEALTH_QUEUE_BACKLOG_WARN', 500),
    // Wave V: the `reports` and `sweep` queues are judged by how long their most overdue job has been due and not
    // started (QueueInspector::oldestAgeSeconds), not by their size.
    // The nightly owner reports put one job per store on `reports` at once, and every five minutes the cost and stock
    // sweep puts one job per store on `sweep`: at 500+ stores a fixed size limit called every night a problem.
    // /health is "degraded" when a job of the queue has been due and not started for longer than this many minutes
    // (the warning thresholds of the `reports_queue_age` / `sweep_queue_age` monitoring rules). This check cannot be
    // switched off: empty, zero, negative or not a number = the default.
    'reports_age_warn_minutes' => $positive(env('HEALTH_REPORTS_AGE_WARN_MINUTES'), 30),
    'sweep_age_warn_minutes' => $positive(env('HEALTH_SWEEP_AGE_WARN_MINUTES'), 15),
    // Phase 8: the queue of the order alarm (config partner.alerts.queue), once it is not `default`: minutes too
    'alerts_age_warn_minutes' => $positive(env('HEALTH_ALERTS_AGE_WARN_MINUTES'), 2),
    // Optional fixed size limits for the two queues; 0 (the default) = none. Set one well above the number of active
    // stores, or the nightly reports trip it.
    'reports_backlog_warn' => (int) env('HEALTH_REPORTS_BACKLOG_WARN', 0),
    'sweep_backlog_warn' => (int) env('HEALTH_SWEEP_BACKLOG_WARN', 0),

    // Raqamlar (kechikish, navbat uzunligi, yurak urishi yoshi) faqat ichki tarmoqdan yoki shu token bilan
    // (`X-Health-Token` header'i) so'ralganda qaytadi; boshqalarga faqat ok/degraded/fail. Bo'sh = token o'chiq.
    'token' => (string) env('HEALTH_TOKEN', ''),
    // Ichki tarmoq: loopback va xususiy manzillar (Docker tarmog'i, VPN). Mijoz IP'si ishonchli proksilar (bootstrap/app.php)
    // X-Forwarded-For orqali aniqlanadi.
    'internal_networks' => ['127.0.0.0/8', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7'],

];
