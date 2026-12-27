<?php

namespace App\Domain\CustomerApp\Orders;

use Illuminate\Http\JsonResponse;

/**
 * Phase 9, C0-S2: POST /orders refused for who asks, not for what is in the cart. Rendered in the envelope of its
 * other refusals: {success: false, message, data: {reason}}. Nothing was placed, the key is free.
 */
class CheckoutRefusal extends \RuntimeException
{
    private function __construct(public readonly string $reason, public readonly int $status, string $message)
    {
        parent::__construct($message);
    }

    /** The app sent no Idempotency-Key, or one that is no UUID */
    public static function keyRequired(): self
    {
        return new self('idempotency_key_required', 400, "Ilovani yangilang va qayta urinib ko'ring.");
    }

    /** Keshbek on an install the account has known for less than KeshbekHold::HOURS */
    public static function newDeviceHold(): self
    {
        return new self('new_device_hold', 400, "Yangi qurilmada keshbek bilan to'lash kirgandan " . KeshbekHold::HOURS . " soat keyin ochiladi. Hozircha boshqa to'lov turini tanlang.");
    }

    /** The store reviewers' account (users.is_app_review) places no order in a real restaurant */
    public static function reviewAccount(): self
    {
        return new self('review_account', 409, 'Tekshiruv hisobida bu amal ishlamaydi.');
    }

    /** A refusal, not a server error: nothing is reported */
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $this->getMessage(), 'data' => ['reason' => $this->reason]], $this->status);
    }
}
