<?php

namespace App\Domain\CustomerApp\Identity;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Auth\PhoneOtpService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Phase 9, C0-S1 (plan 3.1, "Play tekshiruvchilari uchun kirish"): one configured phone and six-digit code sign the
 * store reviewers in to their own account (users.is_app_review): a customer without Telegram, created at the first
 * sign-in, with no confirmation steps. No SMS goes to that phone and no SMS budget is spent.
 *
 * Never a real account: when any row that is not the review account has the phone, the setting does nothing (the
 * phone is treated like every other: a real code from a real SMS) and a warning is logged.
 */
class ReviewAccount
{
    /**
     * Whether $phone is the review phone and the review sign-in applies to it now.
     */
    public function appliesTo(string $phone): bool
    {
        $configured = config('customer_app.review.phone');
        $code = config('customer_app.review.code');

        if (config('customer_app.review.enabled') !== true || !is_string($configured) || !is_string($code)
            || preg_match('/\A\+998\d{9}\z/', $configured) !== 1 || preg_match('/\A\d{6}\z/', $code) !== 1
            || !hash_equals($configured, $phone)) {
            return false;
        }

        // A row that proved the phone (an SMS code, a Telegram contact, a store's word). One that only typed it into
        // a profile proves nothing and switches nothing off: anybody could type the review phone
        // (the staff apps' reviewers have a staff account: not this one either)
        if (User::where('phone', $phone)->whereNotNull('phone_verified_at')
            ->where(fn ($query) => $query->where('is_app_review', false)->orWhere('role', '!=', UserRole::CUSTOMER->value))->exists()) {
            // No phone in the log
            Log::warning('customer_app.review: the review phone belongs to a real account; the review sign-in is ignored');

            return false;
        }

        return true;
    }

    /**
     * The review account for a correct code (created on first use), else null. Call only when appliesTo($phone).
     *
     * @return array{user: User, created: bool}|null
     */
    public function signIn(string $phone, string $code): ?array
    {
        // The code never changes: guesses at it are counted like guesses at an SMS code (per phone, a day)
        $attempts = RateLimiter::hit('otp-verify-day:' . PhoneOtpService::phoneKey($phone), 86400);
        if ($attempts > max(1, (int) config('auth.phone_verification.max_attempts_per_day', 30))
            || !hash_equals((string) config('customer_app.review.code'), $code)) {
            return null;
        }

        $user = User::where('phone', $phone)->where('is_app_review', true)->where('role', UserRole::CUSTOMER->value)->orderBy('id')->first();
        if ($user) {
            $user->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();

            return ['user' => $user, 'created' => false];
        }

        $user = new User(['name' => 'Mijoz', 'role' => UserRole::CUSTOMER]);
        $user->forceFill(['phone' => $phone, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS, 'is_app_review' => true])->save();

        return ['user' => $user, 'created' => true];
    }
}
