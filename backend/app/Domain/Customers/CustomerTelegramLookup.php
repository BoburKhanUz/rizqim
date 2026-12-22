<?php

namespace App\Domain\Customers;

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
 */
class CustomerTelegramLookup
{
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

        $customers = User::query()
            ->where('role', UserRole::CUSTOMER->value)
            ->whereIn('phone', [$phone, ltrim($phone, '+')])
            ->where(fn ($query) => $query->where('store_id', $storeId)->orWhereNull('store_id'))
            ->whereNotNull('telegram_id')
            ->when($skipBlocked, fn ($query) => $query->whereNull('blocked_at'))
            ->orderByRaw('store_id IS NULL')
            ->orderByRaw('phone_verified_at IS NULL')
            ->orderByDesc('id')
            ->get();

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
