<?php

namespace App\Services\Notifications;

use App\Models\NotificationLog;
use App\Models\User;

/**
 * The in-app notification feed: a user's NotificationLog rows, newest first, titled by their type.
 */
class NotificationFeedService
{
    public function page(User $user): array
    {
        $unreadCount = NotificationLog::where('user_id', $user->id)
            ->where('is_read', false)
            ->count();

        $paginator = NotificationLog::where('user_id', $user->id)
            ->with(['order'])
            ->orderBy('id', 'desc')
            ->paginate(20);

        $items = collect($paginator->items())->map(fn (NotificationLog $log) => $this->item($log));

        return [
            'items' => $items,
            'unread_count' => $unreadCount,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ]
        ];
    }

    public function markAllRead(User $user): void
    {
        NotificationLog::where('user_id', $user->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    protected function item(NotificationLog $log): array
    {
        $title = 'Xabar';
        $message = 'Tizim xabarnomasi';

        // Normalize type by removing telegram prefix helper strings
        $normalizedType = str_replace(
            ['telegram_customer_', 'telegram_courier_', 'telegram_branch_couriers_', 'telegram_branch_', 'telegram_manager_'],
            '',
            $log->type
        );

        if ($log->order) {
            $short = $log->order->short_code;
            $delivery = $log->order->type === 'delivery';

            if ($normalizedType === 'new_order') {
                $title = 'Yangi buyurtma 🛍';
                $message = "Yangi buyurtma qabul qilindi: #{$short}";
            } elseif ($normalizedType === 'accepted') {
                $title = 'Buyurtma qabul qilindi ✅';
                $message = "Buyurtmangiz #{$short} qabul qilindi.";
            } elseif ($normalizedType === 'preparing') {
                $title = 'Tayyorlanmoqda 🍳';
                $message = "Buyurtmangiz #{$short} tayyorlanmoqda.";
            } elseif ($normalizedType === 'ready') {
                $title = 'Tayyor bo\'ldi 📦';
                $message = match (true) {
                    // The couriers' own rows (telegram_courier_ready, telegram_branch_couriers_ready)
                    !str_starts_with($log->type, 'telegram_customer_') => "Buyurtma #{$short} tayyor, uni yetkazish kerak.",
                    $delivery => "Buyurtmangiz #{$short} tayyor, uni kuryer olib chiqadi.",
                    default => "Buyurtmangiz #{$short} tayyor, olib ketishingiz mumkin.",
                };
            } elseif ($log->type === 'telegram_courier_assigned') {
                $title = 'Sizga biriktirildi 🚚';
                $message = "Buyurtma #{$short} sizga biriktirildi.";
            } elseif ($normalizedType === 'courier_assigned') {
                $title = 'Kuryer tayinlandi 🚚';
                $message = "Buyurtmangiz #{$short} uchun kuryer tayinlandi.";
            } elseif ($normalizedType === 'on_the_way') {
                $title = 'Yo\'lda 🚀';
                $message = "Buyurtmangiz #{$short} yo'lda.";
            } elseif ($normalizedType === 'delivered') {
                $title = $delivery ? 'Yetkazib berildi 🎉' : 'Topshirildi 🎉';
                $message = $delivery
                    ? "Buyurtmangiz #{$short} muvaffaqiyatli yetkazildi. Yoqimli ishtaha!"
                    : "Buyurtmangiz #{$short} topshirildi. Yoqimli ishtaha!";
            } elseif ($normalizedType === 'canceled' || $normalizedType === 'rejected') {
                $title = 'Bekor qilindi ❌';
                // The customer's row says of the money what Telegram and the push said (as it stands now)
                $message = rtrim("Buyurtmangiz #{$short} bekor qilindi. " . (str_starts_with($log->type, 'telegram_customer_') ? CustomerRefundWords::closed($log->order) : ''));
            } elseif ($normalizedType === 'courier_delay_warning') {
                $title = 'Kuryer kechikmoqda ⚠️';
                $message = "Buyurtma #{$short}: kuryer hali yo'lga chiqmadi.";
            } elseif ($normalizedType === 'admin_message_customer') {
                $title = "RIZQIM'dan xabar";
                $message = "RIZQIM sizga #{$short} buyurtmangiz haqida xabar yubordi.";
            }
        }

        // A complaint always has an order, so these are looked at whether or not the row has one
        $about = $log->order ? "Buyurtma #{$log->order->short_code}: " : '';
        if ($normalizedType === ComplaintNotices::STORE_ANSWERED) {
            $title = 'Shikoyatga javob ✍️';
            $message = "{$about}ovqatxona shikoyatingizga javob berdi. Javobni «Shikoyatlar» bo'limida o'qing.";
        } elseif ($normalizedType === ComplaintNotices::TEAM_ANSWERED) {
            $title = 'Shikoyatga javob ✍️';
            $message = "{$about}RIZQIM shikoyatingizga javob berdi. Javobni «Shikoyatlar» bo'limida o'qing.";
        } elseif ($normalizedType === ComplaintNotices::RESOLVED) {
            $title = 'Shikoyatingiz hal qilindi ✅';
            $message = "{$about}RIZQIM shikoyatingizni hal qildi. Izohni «Shikoyatlar» bo'limida o'qing.";
        } elseif ($normalizedType === ComplaintNotices::FILED) {
            $title = 'Yangi shikoyat';
            $message = "{$about}mijoz shikoyat yubordi. «Shikoyatlar» bo'limida javob yozing.";
        } elseif ($normalizedType === RefundNotices::STORE_CASH) {
            $title = 'Mijozga naqd pul qaytaring 💸';
            $message = "{$about}qaytarish tasdiqlandi, pulni mijozga siz naqd berasiz.";
        } elseif ($normalizedType === RefundNotices::STORE_ACCOUNT) {
            $title = 'Mijozga pul qaytaring 💸';
            $message = "{$about}qaytarish tasdiqlandi, pulni o'z to'lov hisobingizdan qaytarasiz.";
        } elseif ($normalizedType === RefundNotices::STORE_INFO) {
            $title = 'Mijozga pul qaytariladi 💸';
            $message = "{$about}pulni mijozga RIZQIM qaytaradi, sizdan hech narsa kerak emas.";
        } elseif ($normalizedType === RefundNotices::STORE_PAYLOV) {
            $title = 'Mijozga pul qaytariladi 💸';
            $message = "{$about}pul mijozga o'z Paylov hisobingizdan avtomatik qaytariladi, sizdan hech narsa kerak emas.";
        } elseif ($normalizedType === RefundNotices::STORE_PAYLOV_FAILED) {
            $title = 'Mijozga pul qaytaring 💸';
            $message = "{$about}Paylov pulni avtomatik qaytara olmadi, uni o'z Paylov kabinetingizdan qaytarasiz.";
        } elseif ($normalizedType === RefundNotices::STORE_BALANCE) {
            $title = 'Mijozga pul qaytarildi ✅';
            $message = "{$about}pul mijozning keshbek balansiga qaytarildi, sizdan hech narsa kerak emas.";
        } elseif ($normalizedType === RefundNotices::TO_BALANCE) {
            $title = 'Pul qaytarildi ✅';
            $message = "{$about}pul keshbek balansingizga qaytarildi.";
        } elseif ($normalizedType === RefundNotices::PROMISED || $log->type === 'telegram_customer_refund_approved') {
            // The second is how the first version of these notices wrote it (27d84264)
            $title = 'Pul qaytarish tasdiqlandi 💸';
            $message = "{$about}pulingiz qaytariladi. Batafsil: «Buyurtmalar» bo'limi.";
        } elseif ($normalizedType === RefundNotices::RETURNED) {
            $title = 'Pul qaytarildi ✅';
            $message = "{$about}pulingiz qaytarildi. Olmagan bo'lsangiz, shikoyat yuboring.";
        } elseif ($normalizedType === 'store_payment_required') {
            $title = 'To\'lov Talab Qilinadi ⚠️';
            $message = "Do'konda qarz limiti tugaganligi sababli buyurtma olish to'xtatildi. Iltimos to'lov qiling.";
        }

        return [
            'id' => $log->id,
            'title' => $title,
            'message' => $message,
            'type' => $log->type,
            'status' => $log->status,
            'is_read' => (bool)$log->is_read,
            'read_at' => $log->read_at ? $log->read_at->toIso8601String() : null,
            'sent_at' => $log->sent_at ? $log->sent_at->toIso8601String() : now()->toIso8601String(),
        ];
    }
}
