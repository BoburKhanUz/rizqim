<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (5.2 move 7, Z5): how a delivered delivery was confirmed (deliveries.confirm_result).
 */
enum ConfirmResult: string
{
    /** No confirmation was asked (mode none) */
    case NONE = 'none';
    /** The code matched */
    case CODE_OK = 'code_ok';
    /** A wrong code, or none, sent offline in code mode: delivered and disputed */
    case CODE_MISMATCH = 'code_mismatch';
    /** Code mode, handed over by staff who are not the courier (audited) */
    case OVERRIDE = 'override';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
