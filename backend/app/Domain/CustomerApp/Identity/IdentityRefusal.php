<?php

namespace App\Domain\CustomerApp\Identity;

use Illuminate\Http\JsonResponse;

/**
 * Phase 9, C0-S1: a refused step of the customer app's sign-in or account routes. Rendered as the envelope the
 * contract freezes (packages/api-spec/fixtures/customer): {success: false, message, data: {reason}}. A refusal that
 * ends by itself later says when: `retry_after_days` next to the reason, and the Retry-After header.
 */
class IdentityRefusal extends \RuntimeException
{
    private const EXPIRED = 'Muddat tugadi. Qaytadan kiring.';

    private const MESSAGES = [
        'device_required' => "Ilovani yangilang va qayta urinib ko'ring.",
        'approval_denied' => 'Kirish rad etildi.',
        'approval_expired' => self::EXPIRED,
        'claim_expired' => self::EXPIRED,
        'change_expired' => self::EXPIRED,
        'selection_invalid' => "Tanlov muddati tugagan yoki noto'g'ri. Iltimos, qaytadan kiring.",
        'use_phone_change' => "Raqamni o'zgartirish uchun Profil → Raqamni o'zgartirish bo'limidan foydalaning.",
        'not_app_session' => 'Bu amal faqat ilovada ishlaydi.',
        'same_phone' => 'Bu raqam allaqachon hisobingizda.',
        'not_proved' => 'Avval hisob sizniki ekanini tasdiqlang.',
        'code_invalid' => \App\Services\Auth\PhoneOtpService::SIGN_IN_REFUSAL,
        'change_denied' => "O'zgartirish rad etildi.",
        'phone_taken' => "Bu raqam boshqa hisobga ulangan.",
        'already_answered' => 'Bu xabarga javob berilgan.',
        'not_found' => 'Topilmadi.',
        'review_account' => "Tekshiruv hisobida bu amal ishlamaydi.",
    ];

    /**
     * @param  int|null  $retryAfter  seconds until the same request can succeed
     */
    public function __construct(public readonly string $reason, public readonly int $status, ?string $message = null, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message ?? self::MESSAGES[$reason] ?? $reason);
    }

    /**
     * Seconds as the whole days a person is told to wait: rounded up, never 0.
     */
    public static function days(int $seconds): int
    {
        return max(1, (int) ceil($seconds / 86400));
    }

    /**
     * A refusal, not a server error: nothing is reported.
     */
    public function report(): void {}

    public function render(): JsonResponse
    {
        $data = ['reason' => $this->reason];
        $headers = [];
        if ($this->retryAfter !== null) {
            $data['retry_after_days'] = self::days($this->retryAfter);
            $headers['Retry-After'] = (string) $this->retryAfter;
        }

        return response()->json(['success' => false, 'message' => $this->getMessage(), 'data' => $data], $this->status, $headers);
    }
}
