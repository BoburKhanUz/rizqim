<?php

namespace App\Services\Admin\Monitoring\Checks;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Store;
use App\Services\Admin\Monitoring\AlertFinding;
use App\Services\Finance\Reports\Statement\StatementUnbalancedReporter;
use App\Services\Finance\Reports\Statement\StoreStatementService;
use Illuminate\Support\Facades\DB;

/**
 * T2 (docs/BILLING.md "Davr akti"): a store's money statement refused itself in the last `window_minutes` — its
 * ledger does not prove itself (a broken balance chain, a row of an unknown type, a balance that is not the ledger's)
 * — at least `threshold` times. One subject per store; read from the audit entries StatementUnbalancedReporter
 * writes (at most one per store an hour), over the (action, created_at) index.
 *
 * The alert never resolves just because nobody opened the statement again: before a store's unresolved alert is let
 * go (the window holds no refusal of it any more) its ledger is verified again — the whole history and the period
 * that was refused — and while that still fails the alert stays (`details.still_broken`, `refusals` 0). It resolves
 * by itself once the ledger proves itself. Verifying reads only (no audit entry, no cache).
 *
 * Details carry the store, the period asked for, invariant names and ledger row ids: never an amount.
 */
class StatementUnbalancedCheck implements AlertCheck
{
    public const MAX_FINDINGS = 50;

    /** At most this many stores are verified again in one run (each is one read of the store's two ledgers or two). */
    public const MAX_REVERIFIED = 20;

    public function __construct(
        private readonly StoreStatementService $statements,
    ) {}

    public function findings(AlertRule $rule): ?array
    {
        $window = max(1, (int) ($rule->window_minutes ?? 1440));

        $rows = DB::table('audit_logs')
            ->where('action', StatementUnbalancedReporter::AUDIT_ACTION)
            ->where('created_at', '>=', now()->subMinutes($window))
            ->whereNotNull('store_id')
            ->selectRaw('store_id, count(*) AS n, max(created_at) AS last_at, max(id) AS last_id')
            ->groupBy('store_id')
            ->havingRaw('count(*) >= ?', [max(1, (int) $rule->threshold)])
            ->orderByDesc('last_at')
            ->limit(self::MAX_FINDINGS)
            ->get();
        if ($rows->isEmpty()) {
            return $this->stillBroken($rule, [], $window);
        }

        $stores = Store::query()->withTrashed()->whereIn('id', $rows->pluck('store_id'))->pluck('name', 'id');
        $payloads = DB::table('audit_logs')->whereIn('id', $rows->pluck('last_id'))
            ->where('action', StatementUnbalancedReporter::AUDIT_ACTION)
            ->where('created_at', '>=', now()->subMinutes($window))
            ->pluck('payload_json', 'id');

        $findings = [];
        foreach ($rows as $row) {
            $payload = json_decode((string) ($payloads[$row->last_id] ?? '{}'), true);
            $violations = is_array($payload['violations'] ?? null) ? $payload['violations'] : [];
            $name = (string) ($stores[$row->store_id] ?? "Restoran #{$row->store_id}");
            $invariants = array_values(array_unique(array_filter(array_map(fn ($violation) => is_array($violation) ? ($violation['invariant'] ?? null) : null, $violations), 'is_string')));

            $findings[] = new AlertFinding(
                (string) $row->store_id,
                "{$name}: davr akti chiqmadi — ledger o'zini isbotlamadi" . ($invariants !== [] ? ' (' . implode(', ', $invariants) . ')' : ''),
                [
                    'store_id' => (int) $row->store_id,
                    'store' => $name,
                    'refusals' => (int) $row->n,
                    'from' => is_string($payload['from'] ?? null) ? $payload['from'] : null,
                    'to' => is_string($payload['to'] ?? null) ? $payload['to'] : null,
                    'violations' => array_map(fn ($violation) => [
                        'invariant' => is_array($violation) ? ($violation['invariant'] ?? null) : null,
                        'account' => is_array($violation) ? ($violation['account'] ?? null) : null,
                        'row_id' => is_array($violation) ? ($violation['row_id'] ?? null) : null,
                    ], array_slice($violations, 0, 5)),
                    'last_at' => \Illuminate\Support\Carbon::parse((string) $row->last_at, 'UTC')->toIso8601String(),
                    'window_minutes' => $window,
                    'threshold' => (int) $rule->threshold,
                ],
                (int) $row->store_id,
            );
        }

        return [...$findings, ...$this->stillBroken($rule, array_map(fn (AlertFinding $finding) => $finding->subjectKey, $findings), $window)];
    }

    /**
     * The stores whose alert is unresolved, have no refusal in the window any more, and whose ledger still does not
     * prove itself. A store that cannot be verified now (over MAX_REVERIFIED in one run) keeps its alert: an alert is
     * only let go on proof.
     *
     * @param  list<string>  $reported  subject keys the window already reports
     * @return list<AlertFinding>
     */
    private function stillBroken(AlertRule $rule, array $reported, int $window): array
    {
        if (!$rule->exists) {
            return [];
        }

        $alerts = Alert::query()->where('alert_rule_id', $rule->id)->unresolved()
            ->when($reported !== [], fn ($query) => $query->whereNotIn('subject_key', $reported))
            ->orderBy('id')->get();

        $findings = [];
        $verified = 0;
        foreach ($alerts as $alert) {
            $details = is_array($alert->details) ? $alert->details : [];
            $store = ctype_digit((string) $alert->subject_key) ? Store::query()->withTrashed()->find((int) $alert->subject_key) : null;
            if ($store === null) {
                // The store is gone for good: nothing is left to prove
                continue;
            }

            $violations = null;
            if ($verified < self::MAX_REVERIFIED) {
                $verified++;
                $violations = $this->statements->verifyHistory((int) $store->id);
                $from = is_string($details['from'] ?? null) ? $details['from'] : null;
                $to = is_string($details['to'] ?? null) ? $details['to'] : null;
                if ($violations === [] && $from !== null && $to !== null) {
                    $violations = $this->statements->verifyDays($store, $from, $to);
                }
                if ($violations === []) {
                    continue;
                }
            }

            $invariants = array_values(array_unique(array_column($violations ?? [], 'invariant')));
            $findings[] = new AlertFinding(
                (string) $alert->subject_key,
                "{$store->name}: davr akti hali ham chiqmaydi — ledger o'zini isbotlamadi" . ($invariants !== [] ? ' (' . implode(', ', $invariants) . ')' : ''),
                [
                    'store_id' => (int) $store->id,
                    'store' => (string) $store->name,
                    'refusals' => 0,
                    'still_broken' => true,
                    'from' => $details['from'] ?? null,
                    'to' => $details['to'] ?? null,
                    // Names and row ids only, never the detail (it may describe amounts)
                    'violations' => $violations === null
                        ? (is_array($details['violations'] ?? null) ? $details['violations'] : [])
                        : array_map(fn (array $violation) => [
                            'invariant' => $violation['invariant'],
                            'account' => $violation['account'],
                            'row_id' => $violation['row_id'],
                        ], array_slice($violations, 0, 5)),
                    'last_at' => $details['last_at'] ?? null,
                    'window_minutes' => $window,
                    'threshold' => (int) $rule->threshold,
                ],
                (int) $store->id,
            );
        }

        return $findings;
    }
}
