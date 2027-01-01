<?php

namespace App\Domain\Partner\Http;

use App\Domain\Partner\Alerts\LastListenerException;
use App\Domain\Partner\Models\OrderAlert;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use stdClass;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 6.2): the answers of the partner app's API, in the shapes of PartnerShapes and the fixtures.
 */
final class PartnerAnswer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function ok(array $data = []): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'OK', 'data' => $data === [] ? new stdClass : $data]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function refuse(int $status, string $reason, string $message, array $data = []): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'data' => ['reason' => $reason] + $data], $status);
    }

    /** The app is the owner's and the managers' (AppBootstrap::supports). */
    public static function roleNotSupported(): JsonResponse
    {
        return self::refuse(403, 'role_not_supported', 'Bu ilova biznes egasi va menejer uchun.');
    }

    public static function noSuchAlert(): JsonResponse
    {
        return self::refuse(404, 'not_found', 'Signal topilmadi.');
    }

    public static function notYourPhone(): JsonResponse
    {
        return self::refuse(403, 'device_mismatch', 'Bu telefon sizning hisobingizga ulanmagan. Ilovaga qayta kiring.');
    }

    public static function decisionRequired(): JsonResponse
    {
        return self::refuse(422, 'decision_required', 'Buyurtma qaror kutmoqda: uni qabul qiling yoki rad eting.');
    }

    public static function lastListener(LastListenerException $e): JsonResponse
    {
        return self::refuse(409, 'last_listener', $e->getMessage(), [
            'branches' => $e->branches->map(fn (Branch $branch) => ['id' => (int) $branch->id, 'name' => (string) $branch->name])->values()->all(),
        ]);
    }

    // --- Wave H2 (docs/PHASE8_PLAN.md 6.8): the refusals of pauses and alarm settings, word for word as the fixtures

    /** Another store's branch, or another branch's for a branch-bound caller. */
    public static function noSuchBranch(): JsonResponse
    {
        return self::refuse(404, 'not_found', 'Filial topilmadi.');
    }

    /** Closed by hand already: a pause would open it at its end. */
    public static function branchNotOpen(): JsonResponse
    {
        return self::refuse(409, 'branch_not_open', "Filial allaqachon yopiq, pauza qo'yib bo'lmaydi.");
    }

    /** `until_close` where the branch works round the clock. */
    public static function noClosingTime(): JsonResponse
    {
        return self::refuse(422, 'no_closing_time', 'Filial kechayu kunduz ishlaydi. Pauza uchun daqiqani tanlang.');
    }

    /** `until_close` outside the working hours. */
    public static function outsideHours(): JsonResponse
    {
        return self::refuse(422, 'outside_hours', 'Filial hozir ish vaqtida emas. Pauza uchun daqiqani tanlang.');
    }

    public static function phoneLimit(): JsonResponse
    {
        return self::refuse(409, 'phone_limit', "Ko'pi bilan " . (int) config('partner.sms_phones.max') . " ta qo'shimcha raqam bo'ladi. Avval bittasini o'chiring.");
    }

    public static function phoneExists(): JsonResponse
    {
        return self::refuse(409, 'phone_exists', "Bu raqam allaqachon qo'shilgan.");
    }

    public static function codeInvalid(): JsonResponse
    {
        return self::refuse(422, 'code_invalid', "Kod noto'g'ri. Tekshirib qayta kiriting.");
    }

    /** Also: its tries are used up, or no code was asked for. */
    public static function codeExpired(): JsonResponse
    {
        return self::refuse(422, 'code_expired', "Kod eskirgan. Yangi kod so'rang.");
    }

    public static function smsFailed(): JsonResponse
    {
        return self::refuse(503, 'sms_failed', "SMS yuborib bo'lmadi. Birozdan keyin qayta urinib ko'ring.");
    }

    /**
     * @param  bool  $ring  AlertSound
     * @return array<string, mixed> PartnerShapes::ALERT
     */
    public static function alert(OrderAlert $alert, Order $order, bool $ring): array
    {
        return [
            'id' => (int) $alert->id,
            'order_uuid' => (string) $order->uuid,
            'short_code' => (string) $order->short_code,
            'store_id' => (int) $alert->store_id,
            'branch_id' => $alert->branch_id,
            'kind' => $alert->kind->value,
            'state' => $alert->state->value,
            'started_at' => PartnerTime::iso($alert->started_at),
            'phone_ring_at' => PartnerTime::iso($alert->phone_ring_at),
            'ring_until' => PartnerTime::iso($alert->ring_until),
            'tier' => (int) $alert->tier,
            'ring' => $ring,
            'type' => $order->order_type->value,
            'paid' => $order->payment_status === PaymentStatus::PAID,
            'version' => (int) $alert->version,
        ];
    }

    /**
     * @return array<string, mixed> PartnerShapes::ACK
     */
    public static function ack(OrderAlert $alert, Order $order): array
    {
        $person = $alert->ackedBy;

        return [
            'id' => (int) $alert->id,
            'order_uuid' => (string) $order->uuid,
            'state' => $alert->state->value,
            'acked_at' => PartnerTime::isoOrNull($alert->acked_at),
            'acked_by' => $person !== null ? ['id' => (int) $person->id, 'name' => (string) $person->name] : null,
            'ack_via' => $alert->ack_via?->value,
            'ack_reason' => $alert->ack_reason?->value,
            'version' => (int) $alert->version,
        ];
    }
}
