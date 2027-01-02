<?php

namespace App\Domain\Agents\Enums;

/** The four things that are true before an agent can open a restaurant. */
enum AgentCheck: string
{
    case STAFF_TRAINED = 'staff_trained';
    case ALARM = 'alarm';
    case STAND = 'stand';
    case TEST_ORDER = 'test_order';

    public function label(): string
    {
        return match ($this) {
            self::STAFF_TRAINED => "Xodimga o'rgatildi",
            self::ALARM => 'Signal eshitildi',
            self::STAND => "QR stend qo'yildi",
            self::TEST_ORDER => 'Sinov buyurtma qabul qilindi',
        };
    }
}
