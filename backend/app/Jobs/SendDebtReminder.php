<?php

namespace App\Jobs;

use App\Domain\Pos\Accounts\DebtReminderService;
use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Models\User;
use App\Services\Notifications\NotificationPreferenceService;
use App\Services\Telegram\TelegramMessenger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Wave U-1: the nasiya debt reminder to the customer (App\Domain\Pos\Accounts\DebtReminderService), sent by a queue
 * worker once the request that asked for it has committed, to the customer's own chat with the bot through
 * TelegramMessenger (which queues and retries the Bot API call as every other Telegram message), with the button that
 * switches reminders off.
 *
 * The customer is looked at again here: one who was blocked or switched reminders off after the manager pressed the
 * button gets nothing. Tried once; a failure is logged (no chat id, phone or text), never reported back to the till.
 */
class SendDebtReminder implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        public int $accountId,
        public int $userId,
        public string $text,
    ) {}

    public function handle(TelegramMessenger $telegram, NotificationPreferenceService $preferences): void
    {
        try {
            $customer = User::find($this->userId);
            if ($customer === null || $customer->isBlocked() || !$customer->hasTelegram()
                || !$preferences->allows($customer, NotificationType::DEBT_REMINDERS, NotificationChannel::TELEGRAM)) {
                return;
            }

            // Plain text (no parse_mode): a store's name never breaks the message
            $telegram->sendMessage((string) $customer->telegram_id, $this->text, ['reply_markup' => DebtReminderService::keyboard()]);
        } catch (Throwable $e) {
            Log::error("Customer account {$this->accountId}: the debt reminder failed: " . mb_substr($e->getMessage(), 0, 300));
        }
    }
}
