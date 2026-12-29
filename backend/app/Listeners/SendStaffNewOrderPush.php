<?php

namespace App\Listeners;

use App\Domain\Partner\Alerts\AlertAudience;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\DeviceType;
use App\Enums\NotificationType;
use App\Enums\UserRole;
use App\Events\OrderCreated;
use App\Features\Features;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Notifications\NotificationMessage;
use App\Services\Notifications\NotificationRouter;
use App\Services\Push\OrderPushMessages;
use App\Services\Push\PushSender;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The app push for a new order, to the staff who may act on it: the managers of its branch and the store-wide managers,
 * the owners when there is no manager (the same people the Telegram order card goes to). The Telegram messages stay
 * where they are; this only adds the push, and only for staff who keep it on for new orders. Not queued: it just
 * queues one SendPushNotification per device, and nothing it does can fail the order that was created.
 */
class SendStaffNewOrderPush
{
    public function __construct(
        protected NotificationRouter $router,
        protected PushSender $push,
        protected OrderPushMessages $messages,
        protected PartnerOrderAlert $alarm,
    ) {}

    public function handle(OrderCreated $event): void
    {
        $this->tell($event->order);
    }

    /**
     * Whom the new order's push goes to.
     *
     * @return Collection<int, User>
     */
    public static function staffOf(Order $order): Collection
    {
        $staff = User::where('store_id', $order->store_id)
            ->where('role', UserRole::MANAGER->value)
            ->where(fn ($query) => $query->whereNull('branch_id')
                ->when($order->branch_id, fn ($query) => $query->orWhere('branch_id', $order->branch_id)))
            ->get();

        return $staff->isNotEmpty() ? $staff : User::where('store_id', $order->store_id)->where('role', UserRole::OWNER->value)->get();
    }

    /**
     * The alarm and the push of an order that is the store's now: at the checkout, or with its payment (StoreOrderNews).
     * An online order nobody has paid yet is told to nobody.
     */
    public function tell(Order $order): void
    {
        if (OrderSla::awaitsPayment($order)) {
            return;
        }
        $this->alarm->created(new OrderCreated($order)); // first: whom it rings gets no push (peopleWithTheAlarm)

        try {
            if (!$this->push->isConfigured()) {
                return;
            }

            $staff = self::staffOf($order);
            $content = $this->messages->forNewOrder($order);
            $alarmed = $staff->isNotEmpty() ? $this->peopleWithTheAlarm($order) : [];

            foreach ($staff as $person) {
                $this->router->send($person, new NotificationMessage(
                    NotificationType::STAFF_NEW_ORDER,
                    push: $content,
                    deviceTypes: in_array((int) $person->id, $alarmed, true) ? [DeviceType::WEB] : null,
                ));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Phase 8 (docs/PHASE8_PLAN.md 3): whom the alarm rings on their phone for this very order, from its first step:
     * this push then goes to their browser only, so that one phone never tells of one order twice. Everybody else keeps
     * it as it was: on escalation, off or away, with a phone where the alarm was never heard, without the right to act
     * on orders; and everyone when no alert is open for the order (none is due yet, or opening it failed). Without the
     * flag nobody: every push goes where it went.
     *
     * @return list<int> user ids
     */
    private function peopleWithTheAlarm(Order $order): array
    {
        if (!Features::enabledInRequest(Features::PARTNER_APP, (int) $order->store_id)) {
            return [];
        }
        try {
            // In a transaction of its own: a read that fails must not spoil one the caller may still have open
            return DB::transaction(fn () => OrderAlert::query()->where('order_id', $order->id)->ringing()->exists()
                ? app(AlertAudience::class)->ringing((int) $order->store_id, $order->branch_id !== null ? (int) $order->branch_id : null)
                : []);
        } catch (Throwable $e) {
            Log::error('Order alert: who hears it could not be read, the push goes to everyone', ['order_id' => $order->id, 'exception' => $e::class]);

            return [];
        }
    }
}
