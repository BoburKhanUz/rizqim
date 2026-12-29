<?php

namespace App\Domain\Pos\Billing;

/**
 * Wave L: what a manager's approval is asked for, when the permission's own name would mislead (correcting a shift's
 * opening cash needs orders.cancel, as a forced close does). The value is the audit event of the action; it only names
 * the approval in the audit log (`pos.approval_granted`, `pos.approval_used`), the permission stays what is checked.
 */
enum ApprovalAction: string
{
    case SHIFT_OPENING_CORRECTED = 'pos.shift_opening_corrected';
}
