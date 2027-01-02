<?php

use App\Jobs\AskStoreAtOpeningJob;
use App\Jobs\CancelUnpaidOnlineOrdersJob;
use App\Jobs\ReadyWaitingJob;
use App\Jobs\RetryFailedSettlementsJob;
use App\Jobs\SweepMissedReferralBonusesJob;
use App\Models\Order;
use App\Services\Finance\SettlementRecoveryService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Unpaid online orders give back stock and promo use after config('orders.unpaid_online_ttl_minutes')
Schedule::job(new CancelUnpaidOnlineOrdersJob)->everyMinute()->withoutOverlapping(10);
// Orders paid after closing: the store is asked, and the alarm rings, when it opens
Schedule::job(new AskStoreAtOpeningJob)->everyMinute()->withoutOverlapping(10);
// Delivery stage 1: a ready order nobody carries: the managers and the owner hear of it once
Schedule::job(new ReadyWaitingJob)->everyMinute()->withoutOverlapping(10);

// Wave P: Paylov payments still unconfirmed (getTransactions did not say `payed` yet) are checked again, and full
// refunds Paylov did not answer are asked again (App\Services\Payment\Paylov\PaylovReconciler)
Artisan::command('payments:paylov-reconcile', function (\App\Services\Payment\Paylov\PaylovReconciler $reconciler) {
    $done = $reconciler->run();
    $this->info("{$done['checked']} unconfirmed Paylov payment(s) checked, {$done['refunds']} refund(s) asked again, {$done['cancels']} cancel report(s) checked");
})->purpose('Re-check unconfirmed Paylov payments, retry pending Paylov refunds and verify reported Paylov cancels');
Schedule::command('payments:paylov-reconcile')->everyFiveMinutes()->withoutOverlapping(10);

// Delivered orders whose ledger booking failed are booked again until config('orders.settlement_retry_max_attempts')
Schedule::job(new RetryFailedSettlementsJob)->everyTenMinutes()->withoutOverlapping(30);

// Owner decision C: a late payment's referral bonus lost between MarkOrderAsPaid's two transactions (no marker, no
// replay) is granted once, the bonus only, decided as of the payment (App\Jobs\SweepMissedReferralBonusesJob: orders
// paid after delivery in the last 7 days, bounded; a failure is logged and tried again next hour)
Schedule::job(new SweepMissedReferralBonusesJob)->hourly()->withoutOverlapping(60);

// After the automatic retries gave up and the cause is fixed: books the given orders (ids or uuids) once more
Artisan::command('orders:retry-settlements {orders* : ids or uuids of delivered orders whose booking failed} {--confirm-unbooked : also book a paid order that has no settlement and no retry marker, once finance adjustments were checked}', function (SettlementRecoveryService $settlements) {
    $refused = false;
    foreach ($this->argument('orders') as $key) {
        $order = Order::where(ctype_digit((string) $key) ? 'id' : 'uuid', $key)->first();

        if ($order && $order->settlement_failed_at === null
            && SettlementRecoveryService::unbookedPaidOrders()->whereKey($order->id)->exists()) {
            // Review H1: paid, never credited, and not even marked. Review (double credit): finance may have credited it
            // by hand already (an adjustment carries no order_id), so it is booked only once that was checked
            if (!$this->option('confirm-unbooked')) {
                $refused = true;
                $this->warn("{$key}: paid, but neither credited to the store nor marked for a retry; not booked.");
                foreach ($settlements->unbookedChecks($order) as $line) {
                    $this->line($line);
                }
                $this->warn("Only if none of them credited this order's money: php artisan orders:retry-settlements {$order->id} --confirm-unbooked");

                continue;
            }
            // Booked as the provider's repeated completion would
            $settlements->bookAfterPayment($order->id, SettlementRecoveryService::CATCH_UP_MANUAL)
                ? $this->info("{$key}: booked")
                : $this->error("{$key}: " . ($order->fresh()->settlement_error ?? 'not booked'));
        } elseif (!$order || $order->settlement_failed_at === null) {
            $this->warn("{$key}: no failed ledger booking");
        } elseif ($settlements->retry($order->id)) {
            $this->info("{$key}: booked");
        } else {
            $this->error("{$key}: " . ($order->fresh()->settlement_error ?? 'not booked (no longer delivered)'));
        }
    }

    return $refused ? 1 : 0;
})->purpose('Book again delivered orders whose ledger booking failed');

// --- P1-23: monthly subscription invoices (docs/BILLING.md); daily so a missed 1st is caught up, idempotent ---
Schedule::job(new \App\Jobs\BillSubscriptionsJob)->dailyAt('00:15')->timezone(config('billing.timezone', 'Asia/Tashkent'))->withoutOverlapping(60);

Artisan::command('billing:run', function (\App\Services\Finance\SubscriptionService $subscriptions) {
    $this->info($subscriptions->run() . ' invoice(s) issued');
})->purpose('Bill ended subscription periods and update invoice / subscription statuses (safe to run again)');
// --- end P1-23 ---

// P1-21: stop-list entries whose `until` passed are removed (and the menus told) every minute; Idempotency-Key
// responses are kept for 24 hours, then pruned
Artisan::command('menu:expire-stop-list', function (\App\Services\Catalog\StopListService $stopList) {
    $this->info($stopList->expire() . ' expired stop-list entries removed');
})->purpose('Remove stop-list entries whose until time passed and broadcast the change');
Schedule::command('menu:expire-stop-list')->everyMinute()->withoutOverlapping(5);
// An empty pot ("qozon") stays on the kitchen's screen until "Tugadi", a new pot or the next day (docs/MENU.md §4)
Artisan::command('menu:close-empty-pots', function (\App\Services\Catalog\BatchService $batches) {
    $this->info($batches->closeEmptyOfEarlierDays() . ' empty pot(s) of earlier business days closed');
})->purpose('Close the empty open menu batches of an earlier business day of their branch, started more than 12 hours ago');
Schedule::command('menu:close-empty-pots')->hourlyAt(3)->withoutOverlapping(30);
// P3 integration fix: every prunable model of app/Models (MassPrunable / Prunable: Idempotency-Key responses, expired
// manager approvals of the POS, pos_approvals) is pruned daily; a new prunable model is picked up without a change here
Schedule::command('model:prune')->daily()->withoutOverlapping(60);
// Plan step 5 (T3): the availability journal never fails the save it records, so a row can be lost; daily, every store
// and branch is compared with the newest row of its tracks and a `system` row is written where they differ
// (App\Domain\Stores\AvailabilityReconciler). Run once by hand right after the journal is deployed
Artisan::command('stores:availability-reconcile', function (\App\Domain\Stores\AvailabilityReconciler $reconciler) {
    $done = $reconciler->run();
    $this->info("{$done['written']} availability journal correction(s) written, {$done['skipped']} left to the next run ({$done['stores']} store(s), {$done['branches']} branch(es) checked)");
})->purpose('Write a correction row where a store or branch differs from the newest row of its availability journal');
Schedule::command('stores:availability-reconcile')->dailyAt('04:23')->withoutOverlapping(30);

// Wave P step 5: rizqim.uz visit counters (landing_daily_visits, no personal data) older than 25 months are deleted monthly
Artisan::command('landing:prune-visits', function () {
    $months = (int) config('analytics.landing.retention_months', 25);
    $this->info(\Illuminate\Support\Facades\DB::table('landing_daily_visits')->where('date', '<', now('Asia/Tashkent')->subMonths($months)->toDateString())->delete() . ' landing_daily_visits row(s) deleted');
})->purpose('Delete landing_daily_visits rows older than analytics.landing.retention_months (default 25)');
Schedule::command('landing:prune-visits')->monthlyOn(1, '04:40')->withoutOverlapping(30);
// M3: failed queue jobs are kept 30 days (Monitoring's failed_jobs_spike reads the recent ones), then pruned
Schedule::command('queue:prune-failed', ['--hours' => 720])->daily()->withoutOverlapping(30);

// P3 integration fix (R20): the owner hears once about each POS hall order open longer than its branch's
// pos_settings.alerts.open_room_hours (App\Domain\Pos\Orders\PosOrderAlerts)
Artisan::command('pos:alert-long-open', function (\App\Domain\Pos\Orders\PosOrderAlerts $alerts) {
    $this->info($alerts->checkLongOpen() . ' long-open order alert(s) sent');
})->purpose('Alert the owner about POS hall orders open longer than the branch threshold (once per order)');
Schedule::command('pos:alert-long-open')->everyTenMinutes()->withoutOverlapping(10);

// The paid bills and the refunds our own check refused a receipt (a dish without MXIK): no receipt exists that the fiscal
// sweep could retry, so each is asked for again once in some hours (App\Domain\Pos\Billing\MissingReceipts; nothing while
// config('fiscal.refused_ways_out') is off)
Artisan::command('pos:ask-missing-receipts', function (\App\Domain\Pos\Billing\MissingReceipts $receipts) {
    $this->info($receipts->sweep() . ' missing receipt(s) asked for');
})->purpose('Ask again for the receipts of paid bills and refunds that never got one (safe to run any time)');
Schedule::command('pos:ask-missing-receipts')->everyTenMinutes()->withoutOverlapping(30);

// Wave M5 S2 (review): the owner's ONE summary of the discounts a till gave without internet (and of those the server
// refused) is sent at the latest 30 minutes after the first of them reached the server, also when the till never
// syncs again (App\Domain\Pos\Sync\OfflineDiscounts::sendOverdue; the till's own batches send it sooner)
Artisan::command('pos:offline-discount-summaries', function (\App\Domain\Pos\Sync\OfflineDiscounts $discounts) {
    $this->info($discounts->sendOverdue() . ' offline discount summary message(s) sent');
})->purpose("Send the owner's summary of offline discounts for tills whose queue never finished draining (once per till and outage)");
Schedule::command('pos:offline-discount-summaries')->everyTenMinutes()->withoutOverlapping(10);

// Wave M5 S3 (docs/scale/M5_DESIGN.md §4): a disconnected till's queue signing key is kept 30 days (a rescue file
// exported from it can still be checked), then erased
Artisan::command('pos:erase-sync-keys', function () {
    $this->info(\App\Domain\Pos\Sync\SyncSignature::eraseExpired() . ' disconnected device sync key(s) erased');
})->purpose('Erase the offline queue signing keys of devices disconnected more than 30 days ago');
Schedule::command('pos:erase-sync-keys')->daily()->withoutOverlapping(30);

// Wave M5 S5-a (owner answer 8): a till below the minimum app version past the 14-day grace period: the owner is told
// once per till and per minimum (App\Domain\Pos\Releases\PosAppOutdatedNotice). The till is never stopped
Artisan::command('pos:notify-outdated-apps', function (\App\Domain\Pos\Releases\PosAppOutdatedNotice $notice) {
    $this->info($notice->run() . ' outdated-app owner message(s) sent');
})->purpose('Tell store owners about tills running an app version below the minimum, once per till and minimum');
Schedule::command('pos:notify-outdated-apps')->dailyAt('05:11')->withoutOverlapping(30);

// --- Wave H (docs/H_DESIGN.md 3): the owner's nightly Telegram report ---
// Every minute: the stores whose send time has come get their run row (unique per store and business day: never sent
// twice) and a SendOwnerDailyReport on the `reports` queue, spread at config('reports.daily.rate_per_second'); then the
// one correction of yesterday's reports. Writes only owner_report_* rows: nothing on the till's path.
Artisan::command('reports:dispatch-daily', function (\App\Domain\Pos\Reports\OwnerDailyReports $reports) {
    $done = $reports->dispatchDue();
    $this->info("{$done['queued']} daily report(s) queued, {$done['missed']} missed, {$done['requeued']} lost run(s) queued again, {$done['corrections']} correction(s) queued");
})->purpose('Queue the owners\' nightly Telegram reports that are due (safe to run again)');
Schedule::command('reports:dispatch-daily')->everyMinute()->withoutOverlapping(5);

// Hourly: active stores without a settings row get the default one (on, 23:30, the owners' private chats)
Artisan::command('reports:ensure-settings', function (\App\Domain\Pos\Reports\OwnerDailyReports $reports) {
    $this->info($reports->ensureSettings() . ' store(s) given the default nightly report settings');
})->purpose('Give every active store without nightly report settings the default ones');
Schedule::command('reports:ensure-settings')->hourly()->withoutOverlapping(30);
// --- end Wave H ---

// --- T4 step 16 (B4): the Mini App funnel (analytics_funnel_daily, analytics_product_daily) ---
// Queues App\Jobs\AggregateFunnelJob on the `reports` queue (one job per day or week at a time: ShouldBeUnique):
// today's platform and product rows four times an hour; with --night the rows of D-1 and D-2 again (orders confirmed,
// delivered or cancelled after their day) and the stores' ISO week rows of the week those days are in, once that week
// has ended (Monday and Tuesday night; a running week is never counted, FunnelAggregator::week). Days are
// Asia/Tashkent days; a store in another time zone is counted on its own local day of the same date. Switched off
// (ANALYTICS_ENABLED=0): queues nothing. There is no backfill: events are not stored while the switch is off, and a
// day older than the events kept (config partitions.tables.analytics_events.online_months) is refused.
// --date=YYYY-MM-DD counts one day again by hand (with --night: that day's week too, when it has ended); a day or week
// that is final (counted after its end, ended two or more days ago) is left as it is (docs/OPERATIONS.md 40)
Artisan::command('analytics:funnel-aggregate {--date=} {--night}', function () {
    $aggregator = \App\Domain\Analytics\Funnel\FunnelAggregator::class;
    if (!$aggregator::enabled()) {
        $this->info('analytics is switched off: nothing queued');

        return 0;
    }
    $date = $this->option('date');
    if ($date !== null && !\Carbon\CarbonImmutable::hasFormat((string) $date, 'Y-m-d')) {
        $this->error('--date must be YYYY-MM-DD');

        return 1;
    }
    if ($date !== null && !$aggregator::retained((string) $date)) {
        $this->error('--date is older than the events kept (analytics_events): counting it again would write zeros over its numbers');

        return 1;
    }
    $today = \Carbon\CarbonImmutable::now(\App\Services\Admin\Today\PlatformStats::TIMEZONE)->startOfDay();
    $days = match (true) {
        $date !== null => [(string) $date],
        (bool) $this->option('night') => [$today->subDay()->toDateString(), $today->subDays(2)->toDateString()],
        default => [$today->toDateString()],
    };
    foreach ($days as $day) {
        \App\Jobs\AggregateFunnelJob::dispatch($day);
    }
    $weeks = $this->option('night') ? array_values(array_unique(array_map([$aggregator, 'monday'], $days))) : [];
    // Only a week that has ended (in Asia/Tashkent; a zone where it has not is left to the next night) and whose
    // events are all still kept
    $weeks = array_values(array_filter($weeks, fn (string $monday) => $aggregator::weekEnded($monday) && $aggregator::retained($monday, 7)));
    foreach ($weeks as $week) {
        \App\Jobs\AggregateFunnelJob::dispatch($week, true);
    }
    $this->info(count($days) . ' day(s) and ' . count($weeks) . ' week(s) queued');

    return 0;
})->purpose('Queue the Mini App funnel count of today (or, with --night, of the last two days and their ended week)');
Schedule::command('analytics:funnel-aggregate')->cron('7,22,37,52 * * * *')->timezone('Asia/Tashkent')->withoutOverlapping(10);
Schedule::command('analytics:funnel-aggregate --night')->dailyAt('00:37')->timezone('Asia/Tashkent')->withoutOverlapping(30);
// --- end T4 step 16 ---

// --- T4 step 13 (T4 design 4): customer rollups, on the `reports` queue. Monday to Saturday: the stores and customers
// with recent orders; Sunday: everything, in full (a late refund of an old order, rows whose orders are gone) — the
// nightly run is not scheduled on Sunday, the full one does its work and more. Both commands only queue jobs and
// return (nothing runs while analytics.customers.enabled is off), so withoutOverlapping(30) guards the few
// milliseconds of the command itself against a scheduler started twice, NOT the jobs: two runs of the jobs side by
// side (a slow Saturday night and the Sunday run, a backfill) are made safe by the advisory locks the writers take
// (StoreCustomerRollup, PlatformCustomerRollup). The platform's run starts half an hour after the stores' (it does not
// read their tables; the gap only spreads the load) ---
Schedule::command('analytics:customers-refresh')->days([1, 2, 3, 4, 5, 6])->at('01:13')->timezone('Asia/Tashkent')->withoutOverlapping(30);
Schedule::command('analytics:customers-refresh --full')->weeklyOn(0, '02:17')->timezone('Asia/Tashkent')->withoutOverlapping(30);
Schedule::command('analytics:platform-customers-refresh')->days([1, 2, 3, 4, 5, 6])->at('01:43')->timezone('Asia/Tashkent')->withoutOverlapping(30);
Schedule::command('analytics:platform-customers-refresh --full')->weeklyOn(0, '02:47')->timezone('Asia/Tashkent')->withoutOverlapping(30);
// --- end T4 step 13 ---

// --- T4 step 18 (B6): the keshbek liability by day (keshbek_daily_snapshots), on the `reports` queue ---
// 00:07 Asia/Tashkent: yesterday's row (the liability at the day's end, measured from the live balances) and every
// stored day's movements restated from the ledgers (App\Services\Finance\Reports\KeshbekDailySeries). No switch: money
// aggregates for Moliya → Keshbek. The days before the first run: `php artisan analytics:keshbek-backfill` once
// (docs/OPERATIONS.md). Review K4: the same job again at 06:07 — it is idempotent (a measured row is never rewritten),
// so after a good night it only restates movements, and after a night whose three tries failed it measures the day
// the same morning (its `holders` unknown by then). Each schedule has its own overlap lock (its own name)
Schedule::job(new \App\Jobs\SnapshotKeshbekJob)->dailyAt('00:07')->timezone(config('billing.timezone', 'Asia/Tashkent'))->name('keshbek-snapshot-nightly')->withoutOverlapping(30);
Schedule::job(new \App\Jobs\SnapshotKeshbekJob)->dailyAt('06:07')->timezone(config('billing.timezone', 'Asia/Tashkent'))->name('keshbek-snapshot-morning')->withoutOverlapping(30);
// --- end T4 step 18 ---

// --- T4 step 17 (B5): campaign_daily_stats (a campaign's day: visits, sign-ups, first orders, orders, GMV, commission) ---
// Queues App\Jobs\RefreshCampaignStatsJob on the `reports` queue, a week of days per job: today's rows every hour; with
// --night the 35 days before today again (an order delivered, cancelled or refunded after its day, a first touch
// erased by a privacy request); with --full every day since the first sign-up through a campaign, today included
// (Sunday, after the customers' full runs: a refund later than 35 days moves a customer's first order to another day,
// and only a run of both days counts it once; Mini App visits of days older than the stored events are kept, not
// counted again). Days are Asia/Tashkent days. Switched off (ANALYTICS_ATTRIBUTION_ENABLED / ANALYTICS_ENABLED = 0):
// queues nothing. The days before the first run: `php artisan analytics:campaigns-backfill` once (docs/OPERATIONS.md)
Artisan::command('analytics:campaigns-refresh {--night} {--full}', function () {
    $rollup = app(\App\Domain\Analytics\Campaigns\CampaignStatsRollup::class);
    if (!$rollup::enabled()) {
        $this->info('attribution is switched off: nothing queued');

        return 0;
    }
    $today = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $rollup::today(), 'UTC');
    if ($this->option('full')) {
        $first = $rollup->firstDay();
        $from = $first === null ? null : \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $first, 'UTC');
        $until = $today->addDay();
    } elseif ($this->option('night')) {
        $from = $today->subDays($rollup::RECENT_DAYS);
        $until = $today;
    } else {
        \App\Jobs\RefreshCampaignStatsJob::dispatch($today->toDateString(), 1);
        $this->info('today queued');

        return 0;
    }
    $jobs = 0;
    for (; $from !== null && $from->lessThan($until); $from = $from->addDays($rollup::MAX_DAYS)) {
        \App\Jobs\RefreshCampaignStatsJob::dispatch($from->toDateString(), (int) min($rollup::MAX_DAYS, $from->diffInDays($until)));
        $jobs++;
    }
    $this->info("{$jobs} job(s) queued");

    return 0;
})->purpose("Queue the campaign statistics of today (--night: of the 35 days before it; --full: of every day since the first sign-up through a campaign)");
Schedule::command('analytics:campaigns-refresh')->hourlyAt(23)->timezone('Asia/Tashkent')->withoutOverlapping(30);
Schedule::command('analytics:campaigns-refresh --night')->dailyAt('00:53')->timezone('Asia/Tashkent')->withoutOverlapping(30);
Schedule::command('analytics:campaigns-refresh --full')->weeklyOn(0, '03:23')->timezone('Asia/Tashkent')->withoutOverlapping(30);
// --- end T4 step 17 ---

// --- Wave A1 (tannarx kartasi, design 3.2): what the sold lines cost (order_item_costs) ---
// Queues App\Jobs\CostSoldLines on the `sweep` queue (wave S: its own queue and worker `queue-sweep`, so the nightly
// reports on `reports` never make a sweep wait), one job per store that has a recipe (unique per store). The
// job reads the lines of paid bills and delivered online orders that have no cost row yet and writes one row each,
// at the line's own sale instant (App\Domain\Pos\Costing\Sweep\CostSweeper): idempotent, and nothing on the sale,
// payment, close, receipt or sync path calls or waits for it. Queue down: sales go on, the profit report only shows
// a lower coverage until the next run. A repair by hand: `php artisan costing:sweep --store= --from=YYYY-MM-DD`
Schedule::command('costing:sweep')->everyFiveMinutes()->withoutOverlapping(10);
// Once a day, at night: the same with a window of 35 days (CostSweeper::CATCH_UP_DAYS), for the lines the five-minute
// runs passed: the queue was down longer than their lookback, a bill was paid late in an old shift, an online order
// was delivered more than a week after it was placed. Its jobs have their own uniqueness lock (store + window)
Schedule::command('costing:sweep --catch-up')->dailyAt('04:17')->timezone('Asia/Tashkent')->withoutOverlapping(30);
// --- end wave A1 ---

// --- Phase 9 (C0-I1): the customer app's accounts ---
// C0-S1: sign-in notices older than customer_app.sign_in_notice.keep_days (30) and phone-proof handovers older than
// customer_app.proof_return_days (30) are deleted daily (App\Domain\CustomerApp\Identity\Console\PruneCustomerApp)
Schedule::command('customer-app:prune')->dailyAt('04:50')->withoutOverlapping(30);
// C0-S3: account deletion, daily at 04:10 Tashkent time: due requests are erased, markers past their time deleted,
// reminders sent (App\Domain\Account\Deletion\ErasePendingAccounts; ShouldBeUnique, so a second copy is never
// queued). It runs whatever ACCOUNT_DELETION_ENABLED says (the setting only closes NEW requests) and does nothing
// while there is no request. On the `reports` queue: its worker is the CPU-limited one, away from the Telegram
// messages of `default`; the run stops starting erasures after account_deletion.run_seconds (100 s, inside that
// worker's 150 s and the queue's retry_after) and the next night takes the rest
Schedule::job(new \App\Domain\Account\Deletion\ErasePendingAccounts, (string) config('orders.reports.queue', 'reports'))
    ->dailyAt('04:10')->timezone(config('billing.timezone', 'Asia/Tashkent'))->name('account-deletion-daily');
// --- end Phase 9 ---

// --- Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.1, 5.2, section 6): the courier app's own clock. Nothing here is on the way of
// an order, a payment or a refund, and a store without the `courier_app` flag has no row any of it reads ---
// An offer nobody answered goes to the next courier or back to the store; the second push at half of its time
Artisan::command('courier:offers-expire', function () {
    $done = app(\App\Domain\Courier\Dispatch\DeliveryOffers::class)->run();
    $this->info("{$done['expired']} offer(s) ran out, {$done['reminded']} courier(s) reminded");

    return 0;
})->purpose('Pass on the delivery offers nobody answered (every minute)');
Schedule::command('courier:offers-expire')->everyMinute()->withoutOverlapping(5);
// RIZQIM's own couriers (docs/PHASE8_COURIERS_PLAN.md, stage 2): offers that ran out, orders that are ready, searches and late couriers
// whose job was lost, shifts nobody ended. With FLEET_ENABLED off, until the last order and shift are over (docs/OPERATIONS.md)
Artisan::command('fleet:tick', function () {
    $done = app(\App\Domain\Fleet\FleetAssignments::class)->tick() + app(\App\Domain\Fleet\Chain\DeliveryChain::class)->tick() + ['shifts' => app(\App\Domain\Fleet\FleetShifts::class)->sweep()];
    $this->info("{$done['expired']} offer(s) ran out, {$done['attached']} order(s) got their courier, {$done['closed']} closed, {$done['dropped']} back at the store, {$done['searched']} looked for, {$done['late']} late, {$done['shifts']} shift(s) ended");

    return 0;
})->purpose('The clock of the RIZQIM couriers (every minute)');
Schedule::command('fleet:tick')->everyMinute()->withoutOverlapping(5)->when(fn () => (bool) rescue(fn () => \App\Domain\Fleet\Fleet::hasWork(), false));
// A courier's Telegram card that still shows a customer although the order is over (Telegram refused the edit)
Artisan::command('courier:cards-sweep', function () {
    $this->info(app(\App\Domain\Courier\Notify\CourierCards::class)->sweep() . ' card(s) to rewrite');

    return 0;
})->purpose('Rewrite the Telegram courier cards of finished orders that could not be edited at once (hourly)');
Schedule::command('courier:cards-sweep')->hourlyAt(23)->withoutOverlapping(30);
// A shift left open for 16 hours, or waiting for food that is no longer out, or on a phone with no session left
Artisan::command('courier:shifts-sweep', function () {
    $this->info(app(\App\Domain\Courier\Staff\ShiftSweep::class)->run() . ' shift(s) ended');

    return 0;
})->purpose('End the courier shifts nobody ended (every 5 minutes)');
Schedule::command('courier:shifts-sweep')->everyFiveMinutes()->withoutOverlapping(10);
// K3 (docs/PHASE7_PLAN.md "Signal yo'qolsa"): the phones that went silent. Reads nothing while COURIER_GPS_ENABLED is off
Artisan::command('courier:signals-sweep', function () {
    $done = app(\App\Domain\Courier\Staff\SilentCouriers::class)->run();
    $this->info($done === null ? 'Nothing is known: tracking is off, or redis-geo does not answer'
        : "{$done['told']} courier(s) told, {$done['staff']} store(s) told, {$done['ended']} shift(s) ended");

    return 0;
})->purpose('Tell the couriers whose phones went silent, and the staff; end their shifts when nothing is on the way (every minute)');
Schedule::command('courier:signals-sweep')->everyMinute()->withoutOverlapping(5);
// K3: too many positions for this server: the phones are asked for less (`geo:pressure`). By hand, and it runs out by itself
Artisan::command('courier:geo-pressure {pace : off, or the seconds between two batches of a phone: 60, 120, 300} {--minutes=60 : how long, 1 to 1440}', function () {
    $paces = array_slice((array) config('courier.gps.pressure_upload_s'), 1);
    $pace = (string) $this->argument('pace');
    $minutes = filter_var($this->option('minutes'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1440]]);
    if ($minutes === false || ($pace !== 'off' && !in_array($pace, array_map('strval', $paces), true))) {
        $this->error('off, ' . implode(', ', $paces) . '; --minutes=1..1440');

        return 2;
    }
    try {
        app(\App\Domain\Courier\Tracking\GeoStore::class)->press($pace === 'off' ? null : (int) $pace, 60 * $minutes);
    } catch (\App\Domain\Courier\Tracking\GeoDown $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info($pace === 'off' ? 'The phones go back to their usual pace' : "Every phone is asked for a batch each {$pace} s, for {$minutes} min");

    return 0;
})->purpose('Slow the couriers\' phones down for a while, or let them go back');
Artisan::command('courier:geo-status', function () {
    $geo = app(\App\Domain\Courier\Tracking\GeoHealth::class)->snapshot();
    foreach ($geo as $what => $value) {
        $this->line("{$what}: " . (is_scalar($value) && !is_bool($value) ? $value : json_encode($value)));
    }

    return $geo['status'] === 'fail' ? 1 : 0;
})->purpose('What redis-geo holds of the couriers\' positions: sums alone');
// K2 (docs/PHASE7_K2_PLAN.md 2.4): the cash of a delivered order that could not be booked in the move itself, and the courier's
// earning that could not be written there. Not for a store with the flag off
Artisan::command('courier:cash-retry', function () {
    $this->info(app(\App\Domain\Courier\Cash\RetryCourierCashBookings::class)->run() . ' delivery(ies) booked');
    $this->info(app(\App\Domain\Courier\Earnings\RetryCourierEarnings::class)->run() . ' earning(s) written');

    return 0;
})->purpose("Book the couriers' cash and write their earnings that failed in the move itself (every 10 minutes)");
Schedule::command('courier:cash-retry')->everyTenMinutes()->withoutOverlapping(10);
// The courier who has not left 15 minutes after the assignment (CheckUnacceptedAssignmentsJob) is on the schedule of
// bootstrap/app.php, once for every store
// Journals and door coordinates after their time (config courier.retention)
Artisan::command('courier:prune', function () {
    foreach (app(\App\Domain\Courier\Prune\CourierPrune::class)->run() as $what => $rows) {
        $this->line("{$what}: {$rows}");
    }

    return 0;
})->purpose('Remove the courier app\'s old journals and coordinates (daily)');
Schedule::command('courier:prune')->dailyAt('03:47')->timezone('Asia/Tashkent')->withoutOverlapping(60);
// --- end Phase 7, K1-S2 ---

// --- Phase 8, wave H0 (docs/PHASE8_PLAN.md 4.4): the alarm of a new order ---
// Every minute: alerts whose next ring is overdue (the queue lost their job) ring on. Nightly: old rows go
Schedule::command('alerts:sweep')->everyMinute()->withoutOverlapping(5);
Schedule::command('alerts:prune')->dailyAt('03:27')->timezone('Asia/Tashkent')->withoutOverlapping(30);
// --- end Phase 8 H0 ---

// --- Phase 8, wave H2 (docs/PHASE8_PLAN.md 6.8): the end of a branch's pause, whatever the store's flag says by then ---
Schedule::command('branches:end-pauses')->everyMinute()->withoutOverlapping(5);
// --- end Phase 8 H2 ---

// --- Redis was away (App\Support\RedisAway): what the database kept meanwhile goes back; nothing to do costs three queries ---
Schedule::command('redis:catch-up')->everyMinute()->withoutOverlapping(5);

// --- RIZQIM's field agents (config/agents.php, off by default): reservations and test orders that are over; the reminders and
// the personal data once a day, at an hour a message may come ---
Schedule::command('agents:sweep')->everyMinute()->withoutOverlapping(5);
Schedule::command('agents:sweep --daily')->dailyAt('09:17')->timezone('Asia/Tashkent')->withoutOverlapping(60);
// What they earned: every ten minutes from the orders whose money moved lately, at night from all of them
Schedule::command('agents:pay')->everyTenMinutes()->withoutOverlapping(30);
Schedule::command('agents:pay --all')->dailyAt('02:41')->timezone('Asia/Tashkent')->withoutOverlapping(120);
