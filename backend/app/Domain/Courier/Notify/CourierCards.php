<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Contracts\DeliveryTracker;
use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Domain\Delivery\SelfDelivery;
use App\Enums\OrderType;
use App\Features\Features;
use App\Jobs\EditCourierCard;
use App\Models\Order;
use App\Models\User;
use App\Services\Notifications\TelegramNotificationService;
use App\Services\Order\OrderQueryService;
use App\Services\Telegram\TelegramText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md section 4 "Mijoz ma'lumoti"): the Telegram messages that carried an order's
 * address (and the customer's name and phone) to its courier. They are remembered when Telegram accepts them, and
 * rewritten without those once the order is over or somebody else's, as the app and the API stop showing them then.
 * A message that could not be rewritten is tried again by the hourly `courier:cards-sweep` until its row is pruned.
 */
class CourierCards
{
    public function __construct(private readonly TelegramNotificationService $texts) {}

    /** The store uses the courier app (a server without its delivery side asks nothing). */
    public static function applies(int $storeId): bool
    {
        return app()->bound(DeliveryTracker::class) && Features::enabledInRequest(Features::COURIER_APP, $storeId);
    }

    /**
     * What SendTelegramRequest keeps of a card for $recipient; null: nothing (a store without the courier app, staff who
     * are not the order's courier). Whoever carries the order themself (SelfDelivery) is its courier in any store.
     *
     * @return array{store_id: int, order_id: int, user_id: int}|null
     */
    public static function remembered(Order $order, User $recipient): ?array
    {
        if ($order->order_type !== OrderType::DELIVERY || (int) $order->courier_id !== (int) $recipient->id
            || (!SelfDelivery::isCarried($order) && !self::applies((int) $order->store_id))) {
            return null;
        }

        return ['store_id' => (int) $order->store_id, 'order_id' => (int) $order->id, 'user_id' => (int) $recipient->id];
    }

    /**
     * Telegram delivered the card. The order may have moved on while it waited in the queue: then it is rewritten now.
     *
     * K2: a notice about a courier's cash comes with its `kind` and is CashMessages' from here on.
     *
     * @param  array{store_id: int, order_id: int, user_id: int, kind?: string}  $card
     */
    public function remember(array $card, int $chatId, int $messageId): void
    {
        $row = TelegramOrderMessage::create($card + ['chat_id' => $chatId, 'message_id' => $messageId, 'kind' => TelegramOrderMessageKind::COURIER_CARD, 'created_at' => now()]);
        if ($row->kind !== TelegramOrderMessageKind::COURIER_CARD) {
            app(CashMessages::class)->remembered($row);

            return;
        }
        $this->rewriteIfOver($row);
    }

    /** The order moved: the cards that no longer belong to its courier are rewritten. */
    public function orderMoved(int $orderId): void
    {
        $this->cards()->where('order_id', $orderId)->orderBy('id')->get()->each(fn (TelegramOrderMessage $row) => $this->rewriteIfOver($row));
    }

    /** Whatever was missed: a failed edit, an order that ended after the store switched the app off. */
    public function sweep(): int
    {
        $queued = 0;
        $this->cards()->with('order')->chunkById(500, function ($rows) use (&$queued) {
            foreach ($rows as $row) {
                $queued += rescue(fn () => $this->rewriteIfOver($row), false) ? 1 : 0;
            }
        });

        // K2: and the notices about the couriers' cash
        return $queued + rescue(fn () => app(CashMessages::class)->sweep(), 0);
    }

    /** What the message says from now on; null while the order is still that courier's. */
    public function textFor(TelegramOrderMessage $row): ?TelegramText
    {
        $order = $row->order;
        if ($order === null) {
            return null;
        }
        if (in_array($order->status, OrderQueryService::TERMINAL_STATUSES, true)) {
            return $this->texts->finishedCourierMessage($order);
        }

        return (int) $order->courier_id === $row->user_id ? null : TelegramText::markdown('*Buyurtma #{code}* endi sizda emas.', ['code' => $order->short_code]);
    }

    /** @return Builder<TelegramOrderMessage> */
    private function cards(): Builder
    {
        return TelegramOrderMessage::query()->where('kind', TelegramOrderMessageKind::COURIER_CARD->value);
    }

    private function rewriteIfOver(TelegramOrderMessage $row): bool
    {
        if ($this->textFor($row) === null) {
            return false;
        }
        Bus::dispatch(new EditCourierCard((int) $row->id));

        return true;
    }
}
