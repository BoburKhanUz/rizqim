<?php

namespace App\Domain\Fleet\Enums;

/** Whether a RIZQIM courier may work (fleet_couriers.state). */
enum FleetCourierState: string
{
    /** Signed up, not looked at yet: signs in and reads their own state, nothing else */
    case NEW = 'new';
    case APPROVED = 'approved';
    /** Their tokens are dead and no sign-in opens a new one */
    case BLOCKED = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::NEW => 'Yangi',
            self::APPROVED => 'Ishlayapti',
            self::BLOCKED => 'Bloklangan',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
