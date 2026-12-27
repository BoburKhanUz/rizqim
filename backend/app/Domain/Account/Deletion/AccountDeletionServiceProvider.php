<?php

namespace App\Domain\Account\Deletion;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Phase 9, C0-S3 (docs: PHASE9 plan 3.1 "Hisobni o'chirish"): account deletion for customers. Registers the
 * `account_deletion` configuration (config.php beside this class). The routes (Http/routes.php), the
 * RefuseWhilePendingDeletion middleware on the customer's write routes and the daily schedule of ErasePendingAccounts
 * are wired by the integrator (routes/api_customer.php, routes/console.php).
 */
class AccountDeletionServiceProvider extends ServiceProvider
{
    /** The rate limiter of POST /me/deletion/code */
    public const CODE_LIMIT = 'account-deletion-code';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/config.php', 'account_deletion');

        $this->app->singleton(AccountDeletion::class);
        $this->app->singleton(AccountEraser::class);
        $this->app->singleton(ErasedAccountMarkers::class);
        $this->app->singleton(DeletionNotices::class);

        // Support's commands, each with an audit entry: a deletion asked for on somebody's behalf, and a key taken off
        // an erased account's marker
        $this->commands([Console\RequestAccountDeletion::class, Console\ClearErasedAccountMarker::class]);

        // Operations: deletions held back too long by money owed to the customer ("Bugun → Diqqat talab qiladi")
        $this->app->tag([HeldDeletionsSource::class], \App\Services\Admin\Attention\AttentionSource::TAG);
    }

    public function boot(): void
    {
        // POST /me/deletion/code sends an SMS to the caller's own proved phone: one a minute and five an hour per
        // account (the numbers of `otp-send`, which cannot be used here: it keys on a `phone` input this route does
        // not have, so every caller would share one bucket). The platform-wide SMS budget is PhoneOtpService's
        RateLimiter::for(self::CODE_LIMIT, function (Request $request) {
            $caller = $request->user() ? 'user:' . $request->user()->getAuthIdentifier() : 'ip:' . $request->ip();

            return [
                Limit::perMinute(1)->by('account-deletion-code:cooldown:' . $caller),
                Limit::perHour(5)->by('account-deletion-code:hourly:' . $caller),
            ];
        });
    }
}
