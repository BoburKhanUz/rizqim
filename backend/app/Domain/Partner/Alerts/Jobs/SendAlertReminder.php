<?php

namespace App\Domain\Partner\Alerts\Jobs;

use App\Domain\Partner\Alerts\OrderOutcome;
use App\Domain\Partner\Alerts\Push\AlertTexts;
use App\Domain\Partner\Enums\OrderAlertChannel;
use App\Domain\Partner\Enums\OrderAlertDeliveryStatus;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Models\Order;
use App\Services\Telegram\TelegramMessenger;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4, step 2): one reminder in the store's Telegram group. The row is the claim; the
 * message leaves after its commit and is dropped once the alert's time is over.
 */
class SendAlertReminder extends AlertJob
{
    private const TIER = 2;

    public function __construct(public int $alertId)
    {
        $this->toAlarmQueue();
    }

    public function handle(TelegramMessenger $telegram): void
    {
        $message = DB::transaction(function () use ($telegram) {
            $alert = OrderAlert::query()->whereKey($this->alertId)->sharedLock()->first();
            $order = $alert !== null ? Order::query()->with('store')->find($alert->order_id) : null;
            $chatId = $order?->store?->telegram_admin_chat_id;
            // Answered meanwhile (the next step closes the alert when its listener did not): no reminder
            if ($alert === null || $order === null || blank($chatId) || !$alert->state->isOpen() || OrderOutcome::of($alert, $order) !== null) {
                return null;
            }
            $row = OrderAlertDelivery::query()->createOrFirst(
                ['alert_id' => $alert->id, 'channel' => OrderAlertChannel::TELEGRAM, 'tier' => self::TIER, 'user_id' => null],
                [
                    'store_id' => $alert->store_id,
                    'sent_at' => now(),
                    'provider_status' => $telegram->isConfigured() ? OrderAlertDeliveryStatus::SENT : OrderAlertDeliveryStatus::DISABLED,
                    'created_at' => now(),
                ],
            );

            return $row->wasRecentlyCreated
                ? [$alert->ring_until->getTimestamp(), $chatId, AlertTexts::reminder($order, max(0, (int) $alert->started_at->diffInSeconds(now())))]
                : null;
        });
        if ($message !== null) {
            $telegram->sendMessageBefore($message[0], $message[1], $message[2], ['parse_mode' => null]);
        }
    }
}
