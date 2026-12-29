<?php

namespace App\Listeners;

use App\Events\OrderCreated;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendOrderNotificationToTelegram
{
    /**
     * Create the event listener.
     */
    public function __construct(
        protected \App\Services\Notifications\TelegramNotificationService $telegramService
    ) {}

    /**
     * Handle the event.
     */
    public function handle(OrderCreated $event): void
    {
        // Not paid yet: not the store's order (StoreOrderNews sends the card with the payment)
        if (\App\Services\Admin\Orders\OrderSla::awaitsPayment($event->order)) {
            return;
        }
        // Reported here: thrown, it would keep the listeners after this one (the staff's push) from being called
        rescue(fn () => $this->telegramService->sendOrderCreated($event->order));
    }
}
