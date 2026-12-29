<?php

namespace App\Enums;

/**
 * A3 (nazorat): why raw ingredients were written off (stock_writeoffs.reason). A person chooses one of manual();
 * VOIDED_COOKED is written only by the sweep, for a line that reached the kitchen and was voided before payment, or whose
 * delivery failed and the order was cancelled (K2-S6).
 */
enum StockWasteReason: string
{
    case SPOILED = 'spoiled';
    case EXPIRED = 'expired';
    case DROPPED = 'dropped';
    case STAFF_MEAL = 'staff_meal';
    case OTHER = 'other';
    case VOIDED_COOKED = 'voided_cooked';

    public function label(): string
    {
        return match ($this) {
            self::SPOILED => 'Buzildi',
            self::EXPIRED => "Muddati o'tdi",
            self::DROPPED => "To'kildi yoki tushib ketdi",
            self::STAFF_MEAL => 'Xodimlar ovqati',
            self::OTHER => 'Boshqa sabab',
            self::VOIDED_COOKED => 'Pishgan taom bekor qilindi',
        };
    }

    /** Whether a person may choose it on the write-off form. */
    public function isManual(): bool
    {
        return $this !== self::VOIDED_COOKED;
    }

    /** Whether the person must say more in the note. */
    public function needsNote(): bool
    {
        return $this === self::OTHER;
    }

    /**
     * The reasons of the write-off form.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return array_values(array_filter(self::cases(), fn (self $reason) => $reason->isManual()));
    }

    /**
     * @return list<string>
     */
    public static function manualValues(): array
    {
        return array_map(fn (self $reason) => $reason->value, self::manual());
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $reason) => $reason->value, self::cases());
    }
}
