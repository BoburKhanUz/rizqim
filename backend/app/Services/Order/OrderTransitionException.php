<?php

namespace App\Services\Order;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use RuntimeException;

class OrderTransitionException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $data  Phase 7 (K0): what a refusal tells the client besides its reason (a
     *                                      DeliveryTracker's 409 `cash_limit`: the limit, the balance, what to hand
     *                                      in first). The order endpoints answer a 409 with `data.reason` and these
     */
    public function __construct(
        string $message,
        public readonly int $status = 422,
        public readonly string $reason = 'illegal',
        public readonly array $data = [],
    ) {
        parent::__construct($message);
    }

    /**
     * Phase 7 (K0): the `data` of the answer the order endpoints give to this refusal: a 409 names its `reason` and
     * carries its data (a store with the `courier_app` flag: `not_ready`, `cash_limit` with the limit and the
     * balance); any other refusal keeps the empty `data` it always had (no move of a store without the flag is a 409).
     *
     * @return array<string, mixed>
     */
    public function answerData(): array
    {
        return $this->status === 409 ? ['reason' => $this->reason] + $this->data : [];
    }

    public static function illegal(OrderStatus $from, OrderStatus $to, ?OrderType $type): self
    {
        return new self("Buyurtmani «{$from->label($type)}» holatidan «{$to->label($type)}» holatiga o'tkazib bo'lmaydi.");
    }

    /**
     * The action was offered for a status the order has since left (e.g. an old Telegram button).
     */
    public static function stale(OrderStatus $from, OrderStatus $to, ?OrderType $type): self
    {
        return new self("Buyurtmani «{$from->label($type)}» holatidan «{$to->label($type)}» holatiga o'tkazib bo'lmaydi.", 422, 'stale');
    }

    /**
     * Phase 8 (H1): the person decided on another status than the order has (option `expect`): 409 with what it is.
     */
    public static function movedOn(OrderStatus $now, ?OrderType $type): self
    {
        return new self("Buyurtma holati o'zgargan: hozir «{$now->label($type)}». Ekranni yangilang.", 409, 'stale', [
            'status' => $now->value,
            'status_label' => $now->label($type),
        ]);
    }

    /**
     * Delivery stage 1: somebody set out to carry the order themself (option `self_delivery`) and it has a courier by now:
     * the 409 of movedOn(), with who that is.
     */
    public static function hasCourier(OrderStatus $now, ?OrderType $type, string $courier): self
    {
        return new self($now->isOnTheWay() ? "Buyurtmani {$courier} olib ketdi. Ekranni yangilang." : "Buyurtmaga kuryer biriktirilgan: {$courier}. Ekranni yangilang.", 409, 'stale', [
            'status' => $now->value,
            'status_label' => $now->label($type),
        ]);
    }

    /**
     * Phase 8 (H1 review M2): the money of the order is not what the person was shown (option `expect_money`: a payment
     * landed, or was given back): 409 with what the cancellation would do now.
     *
     * @param  array<string, mixed>  $preview  CancelPreview::of
     */
    public static function moneyMoved(OrderStatus $now, ?OrderType $type, array $preview): self
    {
        return new self("Buyurtma to'lovi o'zgargan. Yangi ma'lumotni ko'rib, qaytadan tasdiqlang.", 409, 'stale', [
            'status' => $now->value,
            'status_label' => $now->label($type),
            'preview' => $preview,
        ]);
    }

    /**
     * An online order nobody has paid yet is not the store's to accept (OrderSla::awaitsPayment).
     */
    public static function awaitingPayment(): self
    {
        return new self("Bu buyurtma hali to'lanmagan. To'langach sizga xabar beramiz.", 422, 'awaiting_payment');
    }

    public static function forbidden(): self
    {
        return new self("Sizda bu buyurtma holatini o'zgartirishga ruxsat yo'q.", 403, 'forbidden');
    }

    public static function invalidCourier(): self
    {
        return new self("Kuryer topilmadi yoki bu restoran/filialga tegishli emas.", 422, 'courier');
    }

    public static function noCourier(): self
    {
        return new self("Buyurtmani biriktirish uchun kuryer topilmadi.", 422, 'courier');
    }

    public static function courierNotApplicable(): self
    {
        return new self("Kuryer faqat buyurtma yetkazib berishga topshirilganda biriktiriladi.", 422, 'courier');
    }

    public static function reasonRequired(): self
    {
        return new self("Bekor qilish sababini tanlang.", 422, 'reason');
    }

    public static function reasonNotAllowed(): self
    {
        return new self("Bu sababni tanlab bo'lmaydi.", 422, 'reason');
    }

    public static function noShowNotApplicable(): self
    {
        return new self("«Mijoz kelmadi» sababi faqat qabul qilingan olib ketish buyurtmasini bekor qilishda tanlanadi.", 422, 'reason');
    }

    /**
     * Review U-B1: a POS order (pos_hall, pos_takeaway) ends at the till only: POST /pos/orders/{uuid}/close once its
     * bills are paid, or /pos/orders/{uuid}/cancel. A staff status request may only move it through the kitchen.
     */
    public static function posOrder(): self
    {
        return new self("POS buyurtmasi faqat kassada yopiladi yoki bekor qilinadi.", 422, 'pos_order');
    }

    /**
     * The customer's own cancel: the store already took the order, or it is paid.
     */
    public static function notCancellableByCustomer(): self
    {
        return new self("Buyurtmani endi bekor qilib bo'lmaydi: u allaqachon qabul qilingan yoki to'langan.", 422, 'not_cancellable');
    }

    /**
     * Phase 7 (K0): a courier is released only while the order waits for them; once it left with a courier it is
     * handed over on the way or resolved, never released.
     */
    public static function alreadyPickedUp(): self
    {
        return new self("Buyurtma allaqachon yo'lda: kuryerni bo'shatib bo'lmaydi.", 409, 'already_picked_up');
    }
}
