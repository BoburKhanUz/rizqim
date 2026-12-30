<?php

namespace App\Domain\Courier\Staff;

use App\Enums\NotificationType;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Notifications\NotificationMessage;
use App\Services\Notifications\NotificationRouter;
use App\Services\Notifications\TelegramContent;
use App\Services\Push\PushContent;

/**
 * Phase 7, K2-S7: what a store's owner is told about the open cash of a courier who leaves (a deleted account, the courier app
 * switched off by RIZQIM). To the owners alone, never to the store's admin chat: that is a group, and the message names a
 * person and their debt. Plain text; Telegram and push, as each owner set the money alerts.
 */
class OwnerCashNotice
{
    /** Telegram's limit is 4096; the rest of a long list is in the audit entry */
    private const LINES = 40;

    public function __construct(private readonly NotificationRouter $router) {}

    public function deliver(int $storeId, string $title, string $text): void
    {
        $message = new NotificationMessage(
            NotificationType::POS_ALERTS,
            telegram: new TelegramContent($text),
            push: new PushContent($title, mb_substr($text, 0, 240), ['type' => NotificationType::POS_ALERTS->value], 'courier-cash'),
        );
        foreach (User::query()->where('store_id', $storeId)->where('role', UserRole::OWNER->value)->orderBy('id')->get() as $owner) {
            $this->router->send($owner, $message);
        }
    }

    /**
     * The courier app was switched off by RIZQIM with cash still open: the sums, courier by courier.
     *
     * @param  list<array{courier_id: int, name: string, balance: string, held: string}>  $couriers
     */
    public function switchedOff(int $storeId, array $couriers): void
    {
        $lines = array_map(fn (array $courier) => "- {$courier['name']}: " . OpenCash::words($courier), array_slice($couriers, 0, self::LINES));
        if (count($couriers) > self::LINES) {
            $lines[] = '- va yana ' . (count($couriers) - self::LINES) . ' kuryer';
        }
        $this->deliver($storeId, "Kuryer ilovasi o'chirildi", "RIZQIM restoraningizda kuryer ilovasini o'chirdi. Kuryerlar bilan hisob-kitob yopilmagan:\n\n" . implode("\n", $lines)
            . "\n\nBu summalar shu holicha saqlanadi, ilova o'chiq paytda o'zgarmaydi. Ilova qayta yoqilganda hisobni davom ettirasiz.");
    }
}
