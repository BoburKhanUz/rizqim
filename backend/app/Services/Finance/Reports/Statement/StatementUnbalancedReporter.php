<?php

namespace App\Services\Finance\Reports\Statement;

use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * T2: tells the RIZQIM team that a store's statement refused itself (owner decision Q5): an error in the log every
 * time, and an audit entry (`finance.statement_unbalanced`, at most one per store an hour) that the Monitoring alert
 * `statement_unbalanced` reads (StatementUnbalancedCheck). Ids and invariant names only: never a figure.
 *
 * Reporting must never turn the refusal into a 500: a failure to write the entry is reported and swallowed.
 */
class StatementUnbalancedReporter
{
    public const AUDIT_ACTION = 'finance.statement_unbalanced';

    /** One audit entry per store in this many seconds, however often the statement is opened. */
    public const QUIET_SECONDS = 3600;

    private const MAX_VIOLATIONS = 10;

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function report(Store $store, StatementUnbalanced $problem, string $from, string $to, ?User $actor = null): void
    {
        $violations = array_slice($problem->violations, 0, self::MAX_VIOLATIONS);
        Log::error($problem->getMessage(), ['store_id' => (int) $store->id, 'from' => $from, 'to' => $to, 'violations' => $violations]);

        $held = false;
        try {
            if (!Cache::add(self::cacheKey((int) $store->id), 1, self::QUIET_SECONDS)) {
                return;
            }
            $held = true;

            $this->audit->record(self::AUDIT_ACTION, $store, [], [], [
                'from' => $from,
                'to' => $to,
                // The store can read its own audit log: the check's name and the row, never the detail (it holds amounts)
                'violations' => array_map(fn (array $violation) => [
                    'invariant' => $violation['invariant'],
                    'account' => $violation['account'],
                    'row_id' => $violation['row_id'],
                ], $violations),
            ], ['actor' => $actor, 'device' => null, 'store_id' => (int) $store->id, 'branch_id' => null]);
        } catch (\Throwable $e) {
            // The entry was not written: the quiet hour must not start, or the alert would never be raised
            if ($held) {
                try {
                    Cache::forget(self::cacheKey((int) $store->id));
                } catch (\Throwable) {
                    // The cache is down as well: the key expires by itself
                }
            }
            report($e);
        }
    }

    public static function cacheKey(int $storeId): string
    {
        return "finance:statement-unbalanced:{$storeId}";
    }
}
