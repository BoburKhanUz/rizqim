<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Enums\CourierPushEvent;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Http\Middleware\EnsureCourierAccess;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Enums\NotificationType;
use App\Enums\UserRole;
use App\Jobs\SendSignedOutPush;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Notifications\NotificationMessage;
use App\Services\Notifications\NotificationRouter;
use App\Services\Push\PushContent;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md section 4 "Xabarlar", 7.4): the CourierNotifier. What is said is fixed when a
 * method is called (the mover goes on using the same Delivery object: the next courier's id is on it a moment later),
 * and everything else, the reads included, happens after the commit: no push and no Telegram call is made, or even
 * queued, while an order's or a delivery's row is locked. Whatever goes wrong is reported, never raised.
 *
 * No constructor: it is made inside the move's transaction, where nothing of the messaging may fail.
 *
 * Pushes of one delivery share the tag `delivery-<uuid>`: a newer one replaces the older one on the phone.
 */
class CourierNotices implements CourierNotifier
{
    public function offered(Delivery $delivery, bool $reminder = false): void
    {
        $expires = $delivery->offer_expires_at?->copy();
        $this->courier($delivery, $delivery->courier_id, CourierPushEvent::OFFER, $reminder ? 'Taklif javobingizni kutmoqda' : 'Yangi buyurtma taklifi', $expires?->toJSON(), $expires?->getTimestamp());
    }

    public function assigned(Delivery $delivery): void
    {
        $this->courier($delivery, $delivery->courier_id, CourierPushEvent::ASSIGNED,
            // Sent again after a failure, or given back before anybody took it over: the food is already with them
            $delivery->picked_up_at !== null && !$delivery->handover_pending ? 'Buyurtma yana sizda: mijozga olib boring' : 'Buyurtma sizga biriktirildi');
    }

    public function released(Delivery $delivery, User $from): void
    {
        $this->courier($delivery, (int) $from->id, CourierPushEvent::RELEASED, 'Buyurtma sizdan olindi');
    }

    public function canceled(Delivery $delivery): void
    {
        // The food is brought back by whoever holds it: in a hand-over that is not confirmed yet, the former courier
        $holder = $delivery->return_pending ? ($delivery->cash_held_by ?? $delivery->courier_id) : null;
        if ($holder !== null) {
            $this->courier($delivery, $holder, CourierPushEvent::RETURN_FOOD, 'Buyurtma bekor qilindi: ovqatni qaytaring');
        }
        if ($delivery->courier_id !== $holder) {
            $this->courier($delivery, $delivery->courier_id, CourierPushEvent::CANCELED, 'Buyurtma bekor qilindi');
        }
    }

    public function reassigned(Delivery $delivery, User $from): void
    {
        $this->courier($delivery, (int) $from->id, CourierPushEvent::REASSIGNED, 'Buyurtma boshqa kuryerga berildi');
    }

    public function shiftEnded(CourierShift $shift): void
    {
        $courierId = (int) $shift->courier_id;
        $until = $this->until(CourierPushEvent::SHIFT_ENDED);
        $forced = $shift->end_reason === CourierShiftEndReason::FORCED;
        $this->later(fn () => $this->push($courierId, new PushContent(
            'Smena tugadi',
            $this->worksOn($courierId, $forced) ? 'Smenangiz yakunlandi. Yangi buyurtma olish uchun smenani qayta boshlang.' : 'Smenangiz yakunlandi. Yangi buyurtma endi sizga kelmaydi.',
            ['type' => CourierPushEvent::TYPE, 'event' => CourierPushEvent::SHIFT_ENDED->value],
            'courier-shift',
            CourierPushEvent::SHIFT_ENDED->channel(),
            $until,
        )));
    }

    /**
     * Whether there is a next shift to ask for: not for somebody who may not deliver here any more, nor for one whose shift the store
     * ended because they are something else now. A manager who stands in as a courier and whose shift ended by itself starts another.
     */
    private function worksOn(int $courierId, bool $forced): bool
    {
        $user = User::query()->find($courierId);

        return $user !== null && ($user->role === UserRole::COURIER || (!$forced && EnsureCourierAccess::allows(app(PermissionService::class), $user)));
    }

    public function sessionRevoked(User $courier): void
    {
        // The account's devices have no push token any more, and the router sends nothing to a blocked account
        $tokens = app(RevokedPhones::class)->take((int) $courier->id);
        if ($tokens === []) {
            return;
        }
        $until = $this->until(CourierPushEvent::SESSION_REVOKED);
        $this->later(fn () => Bus::dispatch(new SendSignedOutPush($tokens, new PushContent(
            'Hisobdan chiqarildingiz',
            'Ilovadan foydalanish uchun qayta kiring yoki menejerga murojaat qiling.',
            ['type' => CourierPushEvent::TYPE, 'event' => CourierPushEvent::SESSION_REVOKED->value],
            'courier-shift',
            CourierPushEvent::SESSION_REVOKED->channel(),
            $until,
        ))));
    }

    public function locationLost(CourierShift $shift): void
    {
        $courierId = (int) $shift->courier_id;
        $until = $this->until(CourierPushEvent::LOCATION_LOST);
        $this->later(fn () => $this->push($courierId, new PushContent(
            'Joylashuv kelmayapti',
            "Smena davom etyapti, lekin telefoningizdan joylashuv kelmayapti. Ilovani oching.",
            ['type' => CourierPushEvent::TYPE, 'event' => CourierPushEvent::LOCATION_LOST->value],
            // The shift's tag: "shift ended" replaces it on the phone
            'courier-shift',
            CourierPushEvent::LOCATION_LOST->channel(),
            $until,
        )));
    }

    public function courierSilent(CourierShift $shift): void
    {
        $id = (int) $shift->id;
        $this->later(fn () => app(StaffNotices::class)->courierSilent($id));
    }

    public function deliveryFailed(Delivery $delivery): void
    {
        $id = (int) $delivery->id;
        $this->later(fn () => app(StaffNotices::class)->deliveryFailed($id));
    }

    public function syncIssue(CourierSyncIssue $issue): void
    {
        $id = (int) $issue->id;
        $this->later(fn () => app(StaffNotices::class)->syncIssue($id));
    }

    public function needsReassign(CourierShift $shift): void
    {
        $id = (int) $shift->id;
        $this->later(fn () => app(StaffNotices::class)->needsReassign($id));
    }

    public function shiftOverHours(CourierShift $shift): void
    {
        $id = (int) $shift->id;
        $this->later(fn () => app(StaffNotices::class)->shiftOverHours($id));
    }

    public function offersExhausted(Delivery $delivery): void
    {
        $id = (int) $delivery->id;
        $this->later(fn () => app(StaffNotices::class)->offersExhausted($id));
    }

    private function courier(Delivery $delivery, ?int $courierId, CourierPushEvent $event, string $title, ?string $expiresAt = null, ?int $until = null): void
    {
        if ($courierId === null) {
            return;
        }
        $orderId = (int) $delivery->order_id;
        $branchId = $delivery->branch_id;
        $uuid = (string) $delivery->uuid;
        $until ??= $this->until($event);

        $this->later(function () use ($courierId, $event, $title, $expiresAt, $orderId, $branchId, $uuid, $until) {
            $order = Order::query()->find($orderId, ['id', 'uuid', 'short_code']);
            if ($order === null) {
                return;
            }
            $data = array_intersect_key(
                ['delivery_uuid' => $uuid, 'order_uuid' => (string) $order->uuid, 'expires_at' => $expiresAt],
                array_flip($event->keys()),
            );
            $branch = $branchId !== null ? (string) Branch::query()->whereKey($branchId)->value('name') : '';
            $this->push($courierId, new PushContent(
                $title,
                "#{$order->short_code}" . ($branch !== '' ? " · {$branch}" : ''),
                ['type' => CourierPushEvent::TYPE, 'event' => $event->value] + $data,
                "delivery-{$uuid}",
                $event->channel(),
                $until,
            ));
        });
    }

    private function push(int $userId, PushContent $content): void
    {
        $user = User::query()->find($userId);
        if ($user !== null) {
            app(NotificationRouter::class)->send($user, new NotificationMessage(NotificationType::COURIER_TASKS, push: $content));
        }
    }

    private function until(CourierPushEvent $event): int
    {
        return now()->getTimestamp() + (int) $event->ttl();
    }

    private function later(\Closure $tell): void
    {
        rescue(fn () => DB::afterCommit(fn () => rescue($tell)));
    }
}
