<?php

namespace App\Domain\Pos\Billing;

/**
 * Wave L: what a manager's approval is asked for, when the permission's own name would mislead (correcting a shift's
 * opening cash needs orders.cancel, as a forced close does). The value is the audit event of the action; it only names
 * the approval in the audit log (`pos.approval_granted`, `pos.approval_used`), the permission stays what is checked. One
 * asked for a record (FISCAL_MANUAL_MARK: a bill) is good for that action on that record only (ManagerApprovalService).
 */
enum ApprovalAction: string
{
    case SHIFT_OPENING_CORRECTED = 'pos.shift_opening_corrected';
    /** A receipt made on another device, marked by hand (config('fiscal.refused_ways_out')): pos.refund, for one bill */
    case FISCAL_MANUAL_MARK = 'pos.fiscal_manual_mark';
}
