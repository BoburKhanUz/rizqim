<?php

namespace App\Services\Finance\Reports\Statement;

use RuntimeException;

/**
 * T2: a statement that does not prove itself is never shown (owner decision: refuse, alert the RIZQIM team). Carries
 * which invariants failed and the first ledger row each points at — ids and names only, never a figure.
 */
class StatementUnbalanced extends RuntimeException
{
    public const CODE = 'statement_unbalanced';

    /** I1: opening + the period's movements = closing. */
    public const BALANCE = 'balance';

    /** I2: every row falls in a known line. */
    public const PARTITION = 'partition';

    /** I3: each row starts at the balance the previous row ended at (also across the period's start). */
    public const CHAIN = 'chain';

    /** I4: a row's amount is its movement (a referral bonus: its movement is 0). */
    public const AMOUNT = 'amount';

    /** I5: the netted part of a payout left the wallet and paid the debt by the same amount. */
    public const NETTING_MIRROR = 'netting_mirror';

    /** I6: with no later row, the closing balance is the store's balance now. */
    public const LIVE_BALANCE = 'live_balance';

    /** An account's first ledger row does not start at zero: the balance before it has no row behind it. */
    public const PRE_LEDGER_BALANCE = 'pre_ledger_balance';

    /**
     * A row is dated far (StatementQuery::SKEW_SECONDS or more) from where it stands in the ledger, or not at all:
     * the period cannot say which day its money moved.
     */
    public const CHRONOLOGY = 'chronology';

    /** I8: the summary rows add up to the change of the net position. */
    public const NET = 'net';

    /**
     * @param  list<array{invariant: string, account: string|null, row_id: int|null, detail: string}>  $violations
     */
    public function __construct(
        public readonly int $storeId,
        public readonly array $violations,
    ) {
        parent::__construct("Statement of store {$storeId} is unbalanced: " . implode(', ', array_map(
            fn (array $violation) => $violation['invariant'] . ($violation['account'] !== null ? "({$violation['account']})" : '') . ($violation['row_id'] !== null ? "#{$violation['row_id']}" : ''),
            $violations,
        )));
    }
}
