<?php

namespace App\Domain\Partner\Settings;

use App\Services\Auth\PhoneOtpService;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8): the code to a number a store wants to add. RIZQIM pays for the SMS and the
 * number may be anybody's, so besides the limits of every SMS code (`throttle:otp-send`, the platform's budget) a store
 * sends `partner.sms_phones.codes_per_store_daily` a day, whoever asks. Counted here, for a code about to go to the
 * gateway: a refused request uses up nothing.
 */
class SmsPhoneCodes
{
    /** `throttle:otp-send`: one a minute */
    public const RESEND_IN_S = 60;

    private const DAY_S = 86400;

    public function __construct(private readonly PhoneOtpService $otp) {}

    /**
     * @return bool false: the gateway did not take it
     *
     * @throws ThrottleRequestsException
     */
    public function send(int $storeId, string $phone): bool
    {
        $key = "partner-sms-codes:{$storeId}";
        // Counted first (an atomic increment), so requests at the same moment cannot go past it
        if (RateLimiter::hit($key, self::DAY_S) > (int) config('partner.sms_phones.codes_per_store_daily')) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => max(1, RateLimiter::availableIn($key))]);
        }
        $sent = $this->otp->send($phone, PhoneOtpService::PURPOSE_PARTNER_SMS_PHONE);
        if ($sent['rate_limited']) {
            // The platform's budget or the gateway's own limit: no SMS left, the store keeps its count
            RateLimiter::decrement($key, self::DAY_S);

            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => self::RESEND_IN_S]);
        }

        return $sent['sent'];
    }
}
