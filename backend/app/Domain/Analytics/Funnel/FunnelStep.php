<?php

namespace App\Domain\Analytics\Funnel;

/**
 * T4 step 16 (docs/ANALYTICS_PLAN.md 4.1): the steps of the Mini App funnel, in order. A session "did" a step when it
 * has at least one event of it; the last three are read from the order the session's `order_placed` event names.
 */
enum FunnelStep: string
{
    case APP_OPEN = 'app_open';
    case STORE_VIEW = 'store_view';
    case ADD_TO_CART = 'add_to_cart';
    case CHECKOUT_START = 'checkout_start';
    case ORDER_PLACED = 'order_placed';
    case CONFIRMED = 'confirmed';
    case DELIVERED = 'delivered';

    /** The analytics_funnel_daily column that counts the sessions of the step */
    public function column(): string
    {
        return match ($this) {
            self::APP_OPEN => 'sessions',
            self::STORE_VIEW => 'store_view_sessions',
            self::ADD_TO_CART => 'add_to_cart_sessions',
            self::CHECKOUT_START => 'checkout_sessions',
            self::ORDER_PLACED => 'order_sessions',
            self::CONFIRMED => 'confirmed_sessions',
            self::DELIVERED => 'delivered_sessions',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::APP_OPEN => 'Ilova ochildi',
            self::STORE_VIEW => "Restoran ko'rildi",
            self::ADD_TO_CART => "Savatga qo'shildi",
            self::CHECKOUT_START => "Buyurtmaga o'tildi",
            self::ORDER_PLACED => 'Buyurtma berildi',
            self::CONFIRMED => 'Tasdiqlangan',
            self::DELIVERED => 'Yetkazilgan',
        };
    }

    /**
     * A store's funnel starts at its own page: the platform's first step (the app was opened) is not a store's.
     *
     * @return list<self>
     */
    public static function ofStore(): array
    {
        return array_values(array_filter(self::cases(), fn (self $step) => $step !== self::APP_OPEN));
    }
}
