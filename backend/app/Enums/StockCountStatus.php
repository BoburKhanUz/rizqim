<?php

namespace App\Enums;

/**
 * A3 (nazorat): where a stock count (stock_counts.status) stands.
 *
 * - DRAFT: being typed; lines may change. Nothing is posted.
 * - SUBMITTED: sent in for approval; `counted_at` is the instant the count refers to. Nothing is posted.
 * - POSTED: approved; its `adjust` rows are in the ledger. Never changes again (a trigger refuses it).
 * - CANCELLED: given up before posting. Never changes again.
 */
enum StockCountStatus: string
{
    case DRAFT = 'draft';
    case SUBMITTED = 'submitted';
    case POSTED = 'posted';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Qoralama',
            self::SUBMITTED => 'Tasdiq kutilmoqda',
            self::POSTED => 'Tasdiqlangan',
            self::CANCELLED => 'Bekor qilingan',
        };
    }

    /** A branch has at most one count that is still open (draft or submitted). */
    public function isOpen(): bool
    {
        return $this === self::DRAFT || $this === self::SUBMITTED;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
