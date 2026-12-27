<?php

namespace App\Domain\CustomerApp\Identity;

use App\Domain\ClientErrors\ClientErrorLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Phase 9, C0-S1 (plan 3.1, "SMS byudjetini tugatish"): sign-in codes texted to phones that hold no account yet
 * (new customers of the app) come out of budgets of their own: per client address a day, and platform-wide a
 * minute and a day. Past any of them the phone is answered like every other and sent nothing: never a 429, so the
 * answer does not say whether the phone holds an account.
 */
class UnknownPhoneSms
{
    /**
     * Counts one code request of the customer app against its address, whatever phone it is about: the address's
     * share is spent alike by phones with and without an account, so how soon it runs out says nothing about which
     * of the asked phones hold one. False: the share is used up (only a phone without an account is refused then).
     */
    public function countAddress(Request $request): bool
    {
        $perAddress = max(0, (int) config('customer_app.unknown_sms.per_address_per_day', 10));

        // Counted with an atomic increment, so parallel requests cannot go past the limit
        return RateLimiter::hit('otp-unknown:' . ClientErrorLimits::ipKey((string) $request->ip()), 86400) <= $perAddress;
    }

    /**
     * Takes one SMS to a phone without an account out of the budgets; false: nothing may be sent.
     *
     * @param  bool  $withinShare what countAddress() said for this request
     */
    public function take(bool $withinShare): bool
    {
        $perMinute = max(0, (int) config('customer_app.unknown_sms.per_minute', 10));
        $perDay = max(0, (int) config('customer_app.unknown_sms.per_day', 300));

        // The address first: one address past its share takes nothing from everybody's budget
        if (!$withinShare) {
            return false;
        }
        if (RateLimiter::hit('otp-unknown:minute', 60) > $perMinute) {
            return false;
        }

        $today = RateLimiter::hit('otp-unknown:day', 86400);
        if ($today === (int) ceil($perDay * 0.8)) {
            Log::warning('customer_app.unknown_sms: 80% of the daily budget for new phones is used', ['used' => $today, 'per_day' => $perDay]);
        }

        return $today <= $perDay;
    }
}
