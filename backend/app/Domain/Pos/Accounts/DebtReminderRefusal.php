<?php

namespace App\Domain\Pos\Accounts;

/**
 * Wave U-1: why a debt reminder cannot be sent right now (DebtReminderService). The preview carries the first one
 * that applies so the apps can disable the button and say why; the send refuses with the same code as `reason`.
 */
enum DebtReminderRefusal: string
{
    // The branch has not switched reminders on (pos_settings.debt_reminders.enabled); the only 403
    case DISABLED = 'debt_reminders_disabled';
    // A company's account: it gets the corporate statement, never a reminder
    case CORPORATE = 'corporate_account';
    case NO_DEBT = 'no_debt';
    case NO_PHONE = 'no_phone';
    // Nobody to write to: no customer with this number in the bot, or the customer switched reminders off (the two
    // are deliberately not told apart: the store is not told what a person chose)
    case NO_TELEGRAM = 'no_telegram';
    case COOLDOWN = 'reminder_cooldown';
    case QUIET_HOURS = 'quiet_hours';
    case DAILY_LIMIT = 'reminder_daily_limit';

    public function status(): int
    {
        return $this === self::DISABLED ? 403 : 422;
    }
}
