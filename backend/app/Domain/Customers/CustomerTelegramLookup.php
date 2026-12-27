<?php

namespace App\Domain\Customers;

use App\Domain\CustomerApp\CustomerAppServiceProvider;
use App\Domain\Pos\Booking\UzPhone;
use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Notifications\NotificationPreferenceService;
use App\Services\Telegram\TelegramMessenger;

/**
 * Wave U-1: the one rule by which a phone a cashier typed (a booking's contact phone, a nasiya account's phone) is
 * matched to a RIZQIM customer who can be written to on Telegram. Shared by the booking confirmation
 * (App\Domain\Pos\Booking\BookingConfirmationService) and the debt reminder
 * (App\Domain\Pos\Accounts\DebtReminderService), so the two can never disagree about who a number belongs to.
 *
 * A match is a user with the customer role, of this store or of no store yet, with that phone and a real Telegram
 * account (a phone reaches a user only through the bot's own-contact button, so it really belongs to that Telegram
 * account), who has not switched the message type off for Telegram. The store's own customer first, then one whose
 * phone is verified (a phone shared from the bot's contact button is not marked verified, so an unverified one is
 * still used), then the newest. Null when there is none or the bot is not set up.
 *
 * Review U-S1: a debt reminder is stricter (STRICT). The number is one person's, so when any account with it switched
 * the type off, or is blocked where blocked accounts are left out, nobody is written to: the reminder never goes to
 * another Telegram account with the same number instead. Otherwise only the first in the order above gets it.
 */
class CustomerTelegramLookup
{
    /** Message types for which one account's refusal (an opt-out, a block) silences every account with the number. */
    private const STRICT = [NotificationType::DEBT_REMINDERS];

    public function __construct(
        protected TelegramMessenger $telegram,
        protected NotificationPreferenceService $preferences,
    ) {}

    /**
     * @param  bool  $skipBlocked  leave out an account blocked in the control center (users.blocked_at)
     */
    public function find(int $storeId, ?string $phone, NotificationType $type, bool $skipBlocked = false): ?User
    {
        $phone = UzPhone::normalize($phone);
        if ($phone === null || !$this->telegram->isConfigured()) {
            return null;
        }

        $strict = in_array($type, self::STRICT, true);
        $customers = User::query()
            ->where('role', UserRole::CUSTOMER->value)
            ->whereIn('phone', [$phone, ltrim($phone, '+')])
            ->where(fn ($query) => $query->where('store_id', $storeId)->orWhereNull('store_id'))
            ->whereNotNull('telegram_id')
            ->when($skipBlocked && !$strict, fn ($query) => $query->whereNull('blocked_at'))
            ->orderByRaw('store_id IS NULL')
            // Phase 9 (C0-S1): a phone proved by a Telegram contact ranks as an unproved one here (as before that
            // proof existed): the contact proves a row to the customer app, it does not say who should get the
            // messages about the number. With the customer app on, the newest SMS proof wins among the proved rows
            // (a proof from before phone_verified_via was kept names no way: it is not the contact's, and a plain `=`
            // would make the whole key null and put that row last)
            ->orderByRaw("(phone_verified_at IS NULL OR phone_verified_via IS NOT DISTINCT FROM 'telegram')")
            ->when(CustomerAppServiceProvider::enabled(), fn ($query) => $query->orderByRaw(
                "CASE WHEN phone_verified_via IS NOT DISTINCT FROM 'telegram' THEN NULL ELSE phone_verified_at END DESC NULLS LAST"
            ))
            ->orderByDesc('id')
            ->get();

        if ($strict) {
            foreach ($customers as $customer) {
                if (($skipBlocked && $customer->isBlocked()) || !$this->preferences->allows($customer, $type, NotificationChannel::TELEGRAM)) {
                    return null;
                }
            }

            return $customers->first(fn (User $customer) => $customer->hasTelegram());
        }

        foreach ($customers as $customer) {
            if ($customer->hasTelegram() && $this->preferences->allows($customer, $type, NotificationChannel::TELEGRAM)) {
                return $customer;
            }
        }

        return null;
    }

    /**
     * The Telegram chat of the match (a private chat's id is the user's Telegram id), or null.
     */
    public function chat(int $storeId, ?string $phone, NotificationType $type, bool $skipBlocked = false): ?string
    {
        $customer = $this->find($storeId, $phone, $type, $skipBlocked);

        return $customer !== null ? (string) $customer->telegram_id : null;
    }
}
