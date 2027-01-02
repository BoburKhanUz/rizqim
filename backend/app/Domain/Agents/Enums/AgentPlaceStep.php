<?php

namespace App\Domain\Agents\Enums;

/** How far a place an agent brings has got. Computed (App\Domain\Agents\Models\AgentPlace::step()), never stored. */
enum AgentPlaceStep: string
{
    /** Begun by the agent; the owner has not agreed yet */
    case DRAFT = 'draft';
    /** An application from the site, given to the agent; the owner has not agreed yet */
    case LEAD = 'lead';
    /** The owner gave the code */
    case AGREED = 'agreed';
    /** With RIZQIM's office */
    case IN_REVIEW = 'in_review';
    /** The office sent it back with a reason */
    case RETURNED = 'returned';
    /** The store is made and hidden; four checks are left */
    case APPROVED = 'approved';
    case OPEN = 'open';
    case RELEASED = 'released';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Boshlangan',
            self::LEAD => 'Saytdan ariza',
            self::AGREED => 'Rozilik olingan',
            self::IN_REVIEW => 'Tekshirilmoqda',
            self::RETURNED => 'Qaytarildi',
            self::APPROVED => 'Ochishga tayyor',
            self::OPEN => 'Ishlayapti',
            self::RELEASED => "To'xtatilgan",
        };
    }

    /** Whether the agent may still change what they typed about the place */
    public function editable(): bool
    {
        return in_array($this, [self::DRAFT, self::LEAD, self::AGREED, self::RETURNED], true);
    }
}
