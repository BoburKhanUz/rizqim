<?php

namespace App\Domain\Courier\Http;

use App\Domain\Courier\Enums\ShiftStartRefusal;
use App\Domain\Courier\Http\Middleware\EnsureCourierAccess;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Phase 7, K1-S1: a refusal of /courier/* (docs/PHASE7_PLAN.md 7.2) with its `data.reason`, thrown from the services and
 * answered in the envelope of the fixtures (packages/api-spec/fixtures/courier). Texts are the fixtures' own.
 */
class CourierRefusal extends RuntimeException implements ShouldntReport
{
    /**
     * @param  array<string, mixed>  $data  what `data` carries besides the reason
     */
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $reason,
        public readonly array $data = [],
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $this->getMessage(), 'data' => $this->reason !== '' ? ['reason' => $this->reason] + $this->data : (object) []], $this->status);
    }

    public static function notFound(): self
    {
        return new self('Yetkazish topilmadi.', 404, 'not_found');
    }

    /** The permission is missing: no reason, as the route's own 403. */
    public static function forbidden(): self
    {
        return new self('Ruxsat etilmagan', 403, '');
    }

    /** The answer of the route's gate (EnsureCourierAccess), for a role that changed after it. */
    public static function notCourier(): self
    {
        return new self(EnsureCourierAccess::MESSAGE, 403, EnsureCourierAccess::REASON);
    }

    /** K3: the ingest token opens nothing (any more); which part of it is wrong is not said. */
    public static function ingestInvalid(): self
    {
        return new self('Joylashuv yuborish tugadi. Ilovani oching.', 401, 'ingest_invalid');
    }

    public static function payloadTooLarge(): self
    {
        return new self("So'rov hajmi juda katta.", 413, 'payload_too_large');
    }

    /** K3: a Redis the positions need does not answer: the phone keeps its points. */
    public static function geoUnavailable(): self
    {
        return new self("Joylashuv vaqtincha qabul qilinmayapti.", 503, 'geo_unavailable');
    }

    public static function noShift(): self
    {
        return new self('Smena topilmadi.', 404, 'not_found');
    }

    public static function notAssigned(): self
    {
        return new self('Bu buyurtma endi sizga biriktirilmagan.', 409, 'not_assigned');
    }

    public static function offerExpired(): self
    {
        return new self('Taklif muddati tugadi.', 409, 'offer_expired');
    }

    public static function declineDisabled(): self
    {
        return new self("Restoran rad etishni o'chirgan. Restoranga qo'ng'iroq qiling.", 403, 'decline_disabled');
    }

    public static function alreadyPickedUp(): self
    {
        return new self("Buyurtma allaqachon yo'lda: rad etib bo'lmaydi.", 409, 'already_picked_up');
    }

    public static function deviceInvalid(): self
    {
        return new self('Bu qurilma hisobingizga ulanmagan. Qayta kiring.', 403, 'device_invalid');
    }

    public static function deviceMismatch(): self
    {
        return new self("Smenangiz boshqa qurilmada ochiq. Shu qurilmaga ko'chirilsinmi?", 403, 'device_mismatch', ['takeover' => true]);
    }

    /**
     * @param  list<array{uuid: string, order_code: string, state: string}>  $deliveries
     */
    public static function activeDeliveries(array $deliveries): self
    {
        return new self("Yo'lda buyurtma bor: avval uni topshiring yoki restoranga qaytaring.", 409, 'active_deliveries', ['deliveries' => $deliveries]);
    }

    /** K2, only in a store that ends no shift with its cash out (`end_shift_with_cash: block`). */
    public static function cashInHand(string $balance): self
    {
        return new self("Qo'lingizda restoran puli bor: avval topshiring.", 409, 'cash_in_hand', ['balance' => $balance]);
    }

    public static function shiftOnOtherDevice(): self
    {
        return self::start(ShiftStartRefusal::SHIFT_ON_OTHER_DEVICE, "Smena boshqa qurilmada ochiq. Shu qurilmaga ko'chirilsinmi?", ['takeover' => true]);
    }

    /**
     * The open shift is one this store cannot see (the courier's shift in a store they left): a takeover does not help,
     * that store's staff must end it.
     */
    public static function shiftInAnotherStore(): self
    {
        return self::start(ShiftStartRefusal::SHIFT_ON_OTHER_DEVICE, "Smenangiz boshqa restoranda ochiq qolgan. O'sha restoran uni tugatishi kerak.", ['takeover' => false]);
    }

    public static function trackingRequired(): self
    {
        return self::start(ShiftStartRefusal::TRACKING_REQUIRED, "Restoran joylashuvni kuzatishni talab qiladi. Joylashuv ruxsatini yoqing.");
    }

    public static function notificationsRequired(): self
    {
        return self::start(ShiftStartRefusal::NOTIFICATIONS_REQUIRED, "Taklif rejimida bildirishnomalar yoqilgan bo'lishi shart.");
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function start(ShiftStartRefusal $refusal, string $message, array $data = []): self
    {
        return new self($message, $refusal->status(), $refusal->value, $data);
    }
}
