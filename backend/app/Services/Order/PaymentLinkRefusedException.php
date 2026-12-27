<?php

namespace App\Services\Order;

/**
 * Audit au4 F2: an order that cannot be given its checkout link again (POST /orders/{uuid}/payment-link): a 422 with
 * `code` and `data.reason` one of the REASONS.
 */
class PaymentLinkRefusedException extends \RuntimeException
{
    public const NOT_ONLINE = 'not_online_payment';
    public const ALREADY_PAID = 'already_paid';
    public const ORDER_CLOSED = 'order_closed';
    public const EXPIRED = 'payment_expired';
    public const IN_PROGRESS = 'payment_in_progress';
    public const UNAVAILABLE = 'payment_unavailable';

    private const MESSAGES = [
        self::NOT_ONLINE => "Bu buyurtma onlayn to'lov bilan berilmagan.",
        self::ALREADY_PAID => "Bu buyurtma allaqachon to'langan.",
        self::ORDER_CLOSED => "Buyurtma bekor qilingan, uni to'lab bo'lmaydi.",
        self::EXPIRED => "To'lov vaqti tugadi, buyurtma bekor qilinadi. Iltimos, yangi buyurtma bering.",
        self::IN_PROGRESS => "To'lovingiz tekshirilmoqda. Bir necha daqiqadan keyin buyurtma holatini tekshiring.",
        self::UNAVAILABLE => "Bu to'lov usuli hozircha ishlamayapti. Birozdan so'ng qayta urinib ko'ring.",
    ];

    public function __construct(public readonly string $reason)
    {
        parent::__construct(self::MESSAGES[$reason] ?? self::MESSAGES[self::UNAVAILABLE]);
    }
}
