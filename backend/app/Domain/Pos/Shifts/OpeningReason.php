<?php

namespace App\Domain\Pos\Shifts;

/**
 * Wave L (finding 9): why a shift opens with another sum than was counted at the last close of its drawer.
 */
enum OpeningReason: string
{
    case OWNER = 'owner';
    case CHANGE = 'change';
    case OTHER = 'other';

    /** What a till sent; a reason this server does not know is `other`: it never keeps a shift from opening. */
    public static function read(?string $value): ?self
    {
        return $value === null || trim($value) === '' ? null : (self::tryFrom(trim($value)) ?? self::OTHER);
    }

    public function label(): string
    {
        return match ($this) {
            self::OWNER => 'restoran egasiga berilgan',
            self::CHANGE => 'maydalash puli keltirilgan',
            self::OTHER => 'boshqa sabab',
        };
    }
}
