<?php

namespace App\Listeners;

use App\Events\SettlementCompleted;
use App\Services\Telegram\TelegramMessenger;
use App\Services\Telegram\TelegramText;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendSettlementCompletedAlert implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        protected TelegramMessenger $telegram
    ) {}

    public function handle(SettlementCompleted $event): void
    {
        $store = $event->store;
        if (!$this->telegram->isConfigured() || !$store->telegram_admin_chat_id) return;

        $msg = TelegramText::markdown("💰 *Pulingiz o'tkazib berildi!*\n\n"
            . "Platforma hisobidan *{amount} UZS* sizning hisobingizga muvaffaqiyatli o'tkazildi (Payout).\n"
            . "Yangi qoldiq (Bizning qarzimiz): *{balance} UZS*", [
                'amount' => number_format($event->amount, 0, '.', ' '),
                'balance' => number_format((float) $store->wallet_balance, 0, '.', ' '),
            ]);

        $this->telegram->sendMessage($store->telegram_admin_chat_id, (string) $msg, $msg->options());
    }
}
