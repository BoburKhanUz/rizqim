<?php

namespace App\Domain\Account\Deletion;

use Illuminate\Http\JsonResponse;

/**
 * A rule of account deletion refusing a request: {success: false, message, data: {reason, ...}} with the status of
 * the contract (6.1). The API's answer, not a server error: never reported.
 */
class AccountDeletionException extends \RuntimeException
{
    public const ACTIVE_ORDERS = 'active_orders';

    public const STAFF_ACCOUNT = 'staff_account';

    public const CODE_INVALID = 'code_invalid';

    public const KESHBEK_CONFIRMATION_REQUIRED = 'keshbek_confirmation_required';

    public const NOT_REQUESTED = 'not_requested';

    public const PHONE_NOT_VERIFIED = 'phone_not_verified';

    public const REAUTH_REQUIRED = 'reauth_required';

    public const SMS_FAILED = 'sms_failed';

    public const DELETION_PENDING = 'deletion_pending';

    public const ACCOUNT_ERASED = 'account_erased';

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public readonly string $reason, public readonly int $status, string $message, public readonly array $data = [])
    {
        parent::__construct($message);
    }

    public static function activeOrders(): self
    {
        return new self(self::ACTIVE_ORDERS, 409, "Yakunlanmagan buyurtmangiz bor. U tugagach hisobni o'chirishingiz mumkin.");
    }

    /** `active_orders` too (the apps know that reason): nothing is unfinished, but money is still to come back */
    public static function moneyOwed(): self
    {
        return new self(self::ACTIVE_ORDERS, 409, "Sizga qaytarilishi kerak bo'lgan pul bor. Pul qaytgach hisobni o'chirishingiz mumkin.");
    }

    public static function staffAccount(): self
    {
        return new self(self::STAFF_ACCOUNT, 409, "Bu xodim hisobi: uni ilovadan o'chirib bo'lmaydi. Restoran egasiga murojaat qiling.");
    }

    public static function codeInvalid(): self
    {
        return new self(self::CODE_INVALID, 422, "Tasdiqlash kodi noto'g'ri yoki muddati tugagan. Yangi kod so'rang.");
    }

    public static function keshbekConfirmationRequired(string $balance): self
    {
        return new self(self::KESHBEK_CONFIRMATION_REQUIRED, 422, "Hisobingizda keshbek bor: hisob o'chirilganda u yo'qoladi. Davom etish uchun buni tasdiqlang.", ['balance' => $balance]);
    }

    public static function notRequested(): self
    {
        return new self(self::NOT_REQUESTED, 409, "Hisobni o'chirish so'ralmagan.");
    }

    public static function phoneNotVerified(): self
    {
        return new self(self::PHONE_NOT_VERIFIED, 422, "Hisobda tasdiqlangan telefon raqami yo'q: kod yuborilmaydi.");
    }

    public static function reauthRequired(): self
    {
        return new self(self::REAUTH_REQUIRED, 403, "Tasdiqlash uchun ilovani yopib, qayta oching va 5 daqiqa ichida yana urinib ko'ring.");
    }

    public static function smsFailed(): self
    {
        return new self(self::SMS_FAILED, 503, "SMS yuborib bo'lmadi. Birozdan keyin qayta urinib ko'ring.");
    }

    /**
     * @param  string|null  $executeAfter  the day of the erasure; null while the erasure is held back (no day to show)
     * @param  string|null  $heldReason  AccountDeletion::HELD_*, with a held erasure
     */
    public static function deletionPending(?string $executeAfter, ?string $heldReason = null): self
    {
        return new self(self::DELETION_PENDING, 409, "Hisob o'chirilishi kutilmoqda. Davom etish uchun o'chirishni bekor qiling.",
            array_filter(['execute_after' => $executeAfter, 'held_reason' => $heldReason], fn ($value) => $value !== null));
    }

    public static function accountErased(): self
    {
        return new self(self::ACCOUNT_ERASED, 401, "Bu hisob o'chirilgan.");
    }

    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'data' => ['reason' => $this->reason, ...$this->data],
        ], $this->status);
    }
}
