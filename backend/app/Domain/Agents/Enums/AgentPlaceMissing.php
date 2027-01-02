<?php

namespace App\Domain\Agents\Enums;

/** What a place still needs before it can be sent to the office, in the order of the app's own steps. */
enum AgentPlaceMissing: string
{
    case POINT = 'point';
    case ADDRESS = 'address';
    case DISTRICT = 'district';
    case PHOTO = 'photo';
    case CONSENT = 'consent';
    case DISHES = 'dishes';
    case DISH_PRICE = 'dish_price';
    case DISH_CATEGORY = 'dish_category';
    case DELIVERY = 'delivery';
    case HOURS = 'hours';
    case WAY = 'way';
    case STAFF = 'staff';
    case STAFF_PHONE = 'staff_phone';

    public function label(): string
    {
        return match ($this) {
            self::POINT => 'Xaritadagi joyi',
            self::ADDRESS => 'Manzil',
            self::DISTRICT => 'Tuman',
            self::PHOTO => "Ko'chadan ko'rinishi",
            self::CONSENT => 'Restoran egasining roziligi',
            self::DISHES => 'Menyuda taomlar yetarli emas',
            self::DISH_PRICE => "Narxi yo'q taom bor",
            self::DISH_CATEGORY => 'Turi tanlanmagan taom bor',
            self::DELIVERY => 'Yetkazish narxi',
            self::HOURS => 'Ish vaqti',
            self::WAY => 'Yetkazib berish yoki olib ketish',
            self::STAFF => 'Buyurtma kimga kelishi',
            self::STAFF_PHONE => 'Xodimning raqami RIZQIM agentiniki',
        };
    }
}
