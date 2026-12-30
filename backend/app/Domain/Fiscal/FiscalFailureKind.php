<?php

namespace App\Domain\Fiscal;

/**
 * fiscal_receipts.failure_kind: how the last attempt to register a receipt ended. The provider answered "no"
 * (`refused`); no answer came, so the provider may hold it (`unanswered`); or it was never sent, for a reason of our
 * own (`internal`: the original receipt is archived, the store is gone, it grew too old before its first send).
 * null: nothing failed, or a receipt of before the column.
 */
enum FiscalFailureKind: string
{
    case REFUSED = 'refused';
    case UNANSWERED = 'unanswered';
    case INTERNAL = 'internal';
}
