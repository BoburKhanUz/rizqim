<?php

namespace App\Providers;

use App\Domain\Fiscal\Ofd\Console\OfdDailyReportCommand;
use App\Domain\Fiscal\Ofd\Console\OfdKomitentCheckCommand;
use App\Domain\Fiscal\Ofd\Console\OfdProviderReceiptResolveCommand;
use App\Domain\Fiscal\Ofd\Console\OfdReconcileCommand;
use App\Domain\Fiscal\Ofd\Console\OfdTestReceiptsCommand;
use App\Domain\Fiscal\Ofd\OfdMarketplace;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Wave F step C2: the operations around RIZQIM's marketplace receipts (App\Domain\Fiscal\Ofd): the readiness checks
 * (OfdReadiness, OfdCatalogClient), the daily report, the reconciliation of missing sale receipts (OfdReconciliation),
 * the conclusion test set. The certificate alert is a Monitoring
 * rule kind (AlertKind::OFD_MARKETPLACE, evaluated every minute with the others).
 *
 * The scheduled commands do nothing while OFD_MARKETPLACE_ENABLED is off (they check it themselves at run time, so
 * switching it on needs no deploy).
 */
class OfdOperationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                OfdDailyReportCommand::class,
                OfdKomitentCheckCommand::class,
                OfdTestReceiptsCommand::class,
                OfdReconcileCommand::class,
                OfdProviderReceiptResolveCommand::class,
            ]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $timezone = OfdMarketplace::timezone();
            // 00:20 Tashkent time sends the day that just ended; the later hours send again what was not accepted
            $schedule->command('ofd:daily-report')->cron('20 * * * *')->timezone($timezone)->withoutOverlapping(30)->name('ofd-daily-report');
            // Nightly: stores that are no longer RIZQIM's komitents go back to the payment provider's receipt
            $schedule->command('ofd:komitent-check')->dailyAt('03:40')->timezone($timezone)->withoutOverlapping(60)->name('ofd-komitent-check');
            // Hourly: a paid payment of an OFD-route order without a sale receipt gets its receipt job queued again
            $schedule->command('ofd:reconcile')->cron('50 * * * *')->timezone($timezone)->withoutOverlapping(30)->name('ofd-reconcile');
        });
    }
}
