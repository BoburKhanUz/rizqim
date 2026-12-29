<?php

namespace App\Listeners;

use App\Events\StoreBalanceLow;
use App\Services\Telegram\TelegramMessenger;
use App\Services\Telegram\TelegramText;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendOwnerFinanceAlert implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        protected TelegramMessenger $telegram
    ) {}

    public function handle(StoreBalanceLow $event): void
    {
        $store = $event->store;
        if (!$this->telegram->isConfigured() || !$store->telegram_admin_chat_id) return;

        $msg = TelegramText::markdown("⚠️ *Diqqat! Moliyaviy ogohlantirish*\n\n"
            . "Hurmatli hamkor, sizning qarzingiz belgilangan limitdan oshib ketdi:\n"
            . "Joriy balans: *{balance} UZS*\n\n"
            . "Faoliyatingiz to'xtatilmasligi uchun zudlik bilan hisobingizni to'ldirishingizni so'raymiz.", [
                'balance' => number_format((float) $store->debt_balance, 0, '.', ' '),
            ]);

        $this->telegram->sendMessage($store->telegram_admin_chat_id, (string) $msg, $msg->options());

        // Create NotificationLog in app for the owner
        if ($owner = \App\Models\User::where('store_id', $store->id)->where('role', 'owner')->first()) {
            \App\Models\NotificationLog::create([
                'user_id' => $owner->id,
                'type' => 'store_payment_required',
                'status' => 'sent',
                'sent_at' => now(),
            ]);
        }
    }
}
