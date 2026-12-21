<?php

use App\Jobs\CancelUnpaidOnlineOrdersJob;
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
