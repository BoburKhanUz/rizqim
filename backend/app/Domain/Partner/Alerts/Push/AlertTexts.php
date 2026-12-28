<?php

namespace App\Domain\Partner\Alerts\Push;

use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertPushEvent;
use App\Domain\Partner\Enums\OrderAlertStopReason;
use App\Domain\Partner\Http\PartnerTime;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\OrderType;
use App\Models\Order;
use App\Services\Push\PushContent;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 6.3): every word the alarm sends. The order's code, the store, the branch and the order's
 * type; never a sum, never the customer (fixtures/partner/README.md rule 7). Fixtures: push.*.json.
 */
final class AlertTexts
{
    public static function ring(OrderAlert $alert, Order $order, int $seq, CarbonInterface $at): PushContent
    {
        $place = implode(', ', array_filter([$order->store?->name, $order->branch?->name]));
        $type = match ($order->order_type) {
            OrderType::DELIVERY => 'yetkazib berish',
            OrderType::PICKUP => 'olib ketish',
            default => null,
        };
        $title = ($alert->kind === OrderAlertKind::SEEN ? "To'langan buyurtma" : 'Yangi buyurtma') . ' ' . self::code($order);

        return self::content(OrderAlertPushEvent::RING, [
            'alert_id' => (string) $alert->id,
            'seq' => (string) $seq,
            'order_uuid' => (string) $order->uuid,
            'short_code' => (string) $order->short_code,
            'store_id' => (string) $alert->store_id,
            'branch_id' => (string) ($alert->branch_id ?? ''),
            'kind' => $alert->kind->value,
            'title' => $title,
            'body' => implode(': ', array_filter([$place, $type])),
            'sent_at' => PartnerTime::iso($at),
        ]);
    }

    public static function stop(OrderAlert $alert, Order $order): ?PushContent
    {
        $reason = OrderAlertStopReason::of($alert->state, $alert->ack_reason);
        if ($reason === null) {
            return null;
        }
        $who = trim((string) $alert->ackedBy?->name);
        $body = match ($reason) {
            OrderAlertStopReason::ACCEPTED => $who !== '' ? "{$who} qabul qildi" : 'Qabul qilindi',
            OrderAlertStopReason::REJECTED => $who !== '' ? "{$who} rad etdi" : 'Rad etildi',
            OrderAlertStopReason::SEEN => $who !== '' ? "{$who} ko'rdi" : "Ko'rildi",
            OrderAlertStopReason::CANCELED => $order->status->isCancellation() ? 'Buyurtma bekor qilindi' : "Signal to'xtatildi",
            OrderAlertStopReason::EXPIRED => 'Hech kim javob bermadi',
        };

        return self::content(OrderAlertPushEvent::STOP, [
            'alert_id' => (string) $alert->id,
            'reason' => $reason->value,
            'title' => self::code($order),
            'body' => $body,
        ]);
    }

    public static function test(CarbonInterface $at): PushContent
    {
        return self::content(OrderAlertPushEvent::TEST, [
            'seq' => (string) $at->getTimestampMs(),
            'title' => 'Signalni sinash',
            'body' => 'Signal eshitilsa, ilovani ochib «Eshitdim» ni bosing.',
            'sent_at' => PartnerTime::iso($at),
        ]);
    }

    /** The store's Telegram group, once: at 90 seconds, or at once where no phone is ready to ring. */
    public static function reminder(Order $order, int $elapsed): string
    {
        return $elapsed >= 30
            ? '⚠️ ' . self::code($order) . " {$elapsed} soniyadan beri javobsiz"
            : '⚠️ ' . self::code($order) . ' javob kutmoqda: bu filialda signal chaladigan tayyor telefon yo\'q';
    }

    public static function sms(Order $order, int $elapsed): string
    {
        $minutes = intdiv($elapsed, 60);

        return 'RIZQIM: ' . self::code($order) . ' buyurtma ' . ($minutes >= 1 ? "{$minutes} daqiqadan beri javobsiz" : 'javob kutmoqda');
    }

    private static function code(Order $order): string
    {
        return '#' . $order->short_code;
    }

    /**
     * @param  array<string, string>  $data
     */
    private static function content(OrderAlertPushEvent $event, array $data): PushContent
    {
        $data['title'] = Str::limit($data['title'], OrderAlertPushEvent::TITLE_MAX - 1, '…');
        $data['body'] = Str::limit($data['body'], OrderAlertPushEvent::BODY_MAX - 1, '…');

        return new PushContent($data['title'], $data['body'], ['type' => OrderAlertPushEvent::TYPE, 'event' => $event->value] + $data);
    }
}
