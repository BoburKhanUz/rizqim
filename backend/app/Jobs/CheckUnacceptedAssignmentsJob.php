<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Notifications\NotificationRouter;
use App\Services\Telegram\TelegramMessenger;
use App\Services\Telegram\TelegramText;
use App\Support\StoreTimezone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * A courier who has had an order for 15 minutes and has not left with it: who can do something about it is told, once per
 * assignment. One entry of the schedule (bootstrap/app.php, every minute) for every store.
 *
 * Without the courier app (`courier_app` off) the managers of the order's branch hear of it, as they always have. With it
 * (Phase 7, K1-S2) whoever may assign a courier does, and an offer still running is not late: it has a clock of its own
 * (courier:offers-expire).
 *
 * Only the assignments of the last 24 hours are looked at (order_assignments_current_index), in parts: an order nobody
 * closed is not read every minute for ever.
 */
class CheckUnacceptedAssignmentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const LATE_MINUTES = 15;

    private const LOOK_BACK_HOURS = 24;

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $telegram = app(TelegramMessenger::class);
        if (!$telegram->isConfigured()) {
            return;
        }

        $chunk = max(1, (int) config('courier.late_chunk', 200));
        [$from, $until, $last] = [now()->subHours(self::LOOK_BACK_HOURS), now()->subMinutes(self::LATE_MINUTES), null];
        do {
            $late = OrderAssignment::query()->with(['order', 'courier'])
                ->where('is_current', true)
                ->where('assigned_at', '>=', $from)
                ->where('assigned_at', '<=', $until)
                ->when($last !== null, fn ($query) => $query->whereRaw('(assigned_at, id) > (?, ?)', [$last?->getRawOriginal('assigned_at'), $last?->id]))
                ->whereHas('order', fn ($query) => $query->where('status', OrderStatus::COURIER_ASSIGNED->value))
                ->orderBy('assigned_at')->orderBy('id')->limit($chunk)->get();
            $this->check($telegram, $late);
            $last = $late->last();
        } while ($late->count() === $chunk);
    }

    /**
     * @param  Collection<int, OrderAssignment>  $late
     */
    private function check(TelegramMessenger $telegram, Collection $late): void
    {
        // The order or its courier may be gone meanwhile. A RIZQIM courier who is late is taken off by itself (DeliveryChain)
        $late = $late->filter(fn (OrderAssignment $assignment) => $assignment->order !== null && $assignment->courier !== null && $assignment->courier->role !== UserRole::FLEET_COURIER);
        $courierApp = Features::enabledAmong(Features::COURIER_APP, $late->map(fn (OrderAssignment $assignment) => (int) $assignment->order?->store_id)->all());
        [$withApp, $without] = $late->partition(fn (OrderAssignment $assignment) => in_array((int) $assignment->order?->store_id, $courierApp, true));
        $offered = $withApp->isEmpty() ? collect() : Delivery::query()->whereIn('order_id', $withApp->pluck('order_id')->all())
            ->where('state', DeliveryState::OFFERED->value)->pluck('order_id', 'order_id');

        foreach ($without as $assignment) {
            rescue(fn () => $this->warn($telegram, $assignment, $this->branchManagers($assignment->order)));
        }
        foreach ($withApp as $assignment) {
            // The row's courier may not be the order's any more
            if (!$offered->has($assignment->order_id) && (int) $assignment->order->courier_id === (int) $assignment->courier_id) {
                rescue(fn () => $this->warn($telegram, $assignment, $this->whoeverMayAssign($assignment->order)));
            }
        }
    }

    /**
     * @param  Collection<int, User>  $recipients
     */
    private function warn(TelegramMessenger $telegram, OrderAssignment $assignment, Collection $recipients): void
    {
        $order = $assignment->order;
        $text = TelegramText::markdown("⚠️ *KURYER KECHIKMOQDA!*\n\n"
            . "🔢 *Buyurtma raqami:* #{code}\n"
            . "👤 *Kuryer:* {courier}\n"
            . "⏳ *Biriktirilgan vaqt:* {time}\n\n"
            . "Kuryer buyurtmani 15 daqiqa ichida qabul qilib yo'lga chiqmadi. Iltimos, tekshiring! 🛵", [
                'code' => $order->short_code,
                'courier' => $assignment->courier->name,
                'time' => $assignment->assigned_at->copy()->setTimezone(StoreTimezone::of($order->store))->format('H:i (d.m)'),
            ]);

        foreach ($recipients as $staff) {
            // The job runs every minute: warn each one once per assignment, not every minute until the courier leaves
            $alreadyWarned = NotificationLog::where('order_id', $order->id)
                ->where('user_id', $staff->id)
                ->where('type', 'telegram_manager_courier_delay_warning')
                ->where('status', 'sent')
                ->where('sent_at', '>=', $assignment->assigned_at)
                ->exists();

            // The log appears only once the queued send is done (retries included): until then queue no other
            if (!$alreadyWarned && Cache::add("courier-delay-warning:{$assignment->id}:{$staff->id}", true, now()->addMinutes(15))) {
                $telegram->sendMessage($staff->telegram_id, (string) $text, $text->options(), [
                    'user_id' => $staff->id,
                    'order_id' => $order->id,
                    'type' => 'telegram_manager_courier_delay_warning',
                ]);
            }
        }
    }

    /**
     * A store without the courier app: the managers of the order's branch (never a blocked one).
     *
     * @return Collection<int, User>
     */
    private function branchManagers(Order $order): Collection
    {
        return app(NotificationRouter::class)->withoutBlocked(User::query()->where('store_id', $order->store_id)
            ->where('role', UserRole::MANAGER->value)
            ->where('branch_id', $order->branch_id))
            ->orderBy('id')->get()
            ->filter(fn (User $manager) => (bool) $manager->telegram_id)->values();
    }

    /**
     * With the courier app: the managers, of the order's branch or of the whole store, who may assign a courier; the owner
     * where none of them can be reached. Never a blocked one, nor somebody without Telegram.
     *
     * @return Collection<int, User>
     */
    private function whoeverMayAssign(Order $order): Collection
    {
        $permissions = app(PermissionService::class);
        $staff = app(NotificationRouter::class)->withoutBlocked(User::query()->where('store_id', $order->store_id)
            ->whereIn('role', [UserRole::MANAGER->value, UserRole::OWNER->value])
            ->whereNotNull('telegram_id'))
            ->orderBy('id')->get()
            ->filter(fn (User $user) => $user->hasTelegram() && $permissions->allows($user, Permission::ORDERS_ASSIGN_COURIER, $order));
        $managers = $staff->filter(fn (User $user) => $user->role === UserRole::MANAGER);

        return ($managers->isNotEmpty() ? $managers : $staff)->values();
    }
}
