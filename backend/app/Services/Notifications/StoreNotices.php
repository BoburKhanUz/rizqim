<?php

namespace App\Services\Notifications;

use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Push\PushContent;
use App\Services\Telegram\TelegramMessenger;
use Illuminate\Support\Facades\DB;

/**
 * L wave: a word to the store about one of its orders that is not the order's card: a new complaint, money to give back.
 * To the store's own Telegram chat and to its people as a new order goes to them: the managers of the branch and the
 * store-wide ones who may see orders (orders.view); the owners when no manager can be reached. Each gets Telegram, the
 * push of their app and a row in their feed. Plain text: a customer's words cannot break the message.
 */
class StoreNotices
{
    public function __construct(
        private readonly NotificationRouter $router,
        private readonly NotificationPreferenceService $preferences,
        private readonly PermissionService $permissions,
        private readonly TelegramMessenger $telegram,
    ) {}

    /**
     * @param  string  $feedType  NotificationLog.type, worded by NotificationFeedService
     */
    public function send(Order $order, string $text, PushContent $push, string $feedType): void
    {
        $storeChat = (string) ($order->store->telegram_admin_chat_id ?? '');
        if ($storeChat !== '' && $this->telegram->isConfigured()) {
            $this->telegram->sendMessage($storeChat, $text);
        }

        $people = $this->router->withoutBlocked(User::query()->where('store_id', $order->store_id)
            ->whereIn('role', [UserRole::MANAGER->value, UserRole::OWNER->value]))->orderBy('id')->get()
            ->filter(fn (User $user) => $this->permissions->allows($user, Permission::ORDERS_VIEW, $order));
        [$owners, $managers] = $people->partition(fn (User $user) => $user->role === UserRole::OWNER);

        foreach ([$managers, $owners] as $group) {
            $reached = false;
            foreach ($group as $person) {
                // The store's chat may be the person's own: one message, not two
                $told = $storeChat !== '' && $storeChat === (string) $person->telegram_id
                    && $this->preferences->allows($person, NotificationType::STAFF_NEW_ORDER, NotificationChannel::TELEGRAM);
                $reached = $this->router->send($person, new NotificationMessage(
                    NotificationType::STAFF_NEW_ORDER,
                    telegram: $told ? null : new TelegramContent($text),
                    push: $push,
                )) !== [] || $told || $reached;
                self::keep((int) $person->id, (int) $order->id, $feedType);
            }
            if ($reached) {
                return;
            }
        }
    }

    /** One row of the person's feed, whichever way (or none) the message itself went. */
    public static function keep(int $userId, int $orderId, string $type): void
    {
        // A savepoint when inside a transaction: a refused insert must not poison the caller's
        DB::transaction(fn () => NotificationLog::create(['user_id' => $userId, 'order_id' => $orderId, 'type' => $type, 'status' => 'sent', 'sent_at' => now()]));
    }
}
