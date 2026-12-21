<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Services\Finance\Reports\Statement\StatementQuery;
use App\Services\Finance\Reports\Statement\StoreStatementService;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * T2 (docs/BILLING.md "Davr akti", docs/OPERATIONS.md): proves every store's two ledgers with the statement's own
 * checks (balance, partition, chain, amount, netting mirror, live balance, pre-ledger balance, chronology, net):
 *
 *  - over the whole history as one period;
 *  - month by month in the store's timezone (--months, on by default): a row dated in the wrong month, or a break a
 *    whole-history period hides, shows in the month a store would ask for;
 *  - and what no period can see (StatementQuery::diagnostics): a balance with no ledger row, a first row that does
 *    not start at zero, rows with no created_at, rows dated before the row booked before them.
 *
 * Reads only: it never writes a ledger row, a balance, an audit entry or an alert, so it is safe to run on production
 * at any time. One store at a time (stores are read in chunks). Run it before the statement screen is switched on,
 * and after an alert `statement_unbalanced`. Exit code 0 when every store proves itself, 1 otherwise; each finding
 * names the store, the account, its kind and the ledger row to look at.
 */
class StatementCheckCommand extends Command
{
    private const STORES_CHUNK = 200;

    /** A store's history is swept at most this many months back from its last row (ten years). */
    private const MAX_MONTHS = 120;

    protected $signature = 'finance:statement-check
        {--store= : Faqat shu ovqatxona (ID)}
        {--months=1 : Har bir kalendar oyni ham alohida tekshirish (0 — faqat butun tarix)}
        {--json : Mashina o\'qiydigan JSON}';

    protected $description = "Ovqatxonalarning hamyon va qarz yozuvlari davr akti tekshiruvlaridan o'tishini tekshiradi (faqat o'qiydi)";

    public function handle(StoreStatementService $statements, StatementQuery $query): int
    {
        $only = $this->option('store');
        if ($only !== null && preg_match('/^[1-9]\d{0,17}$/', $only) !== 1) {
            $this->error("--store: ovqatxona ID si butun son bo'lishi kerak.");

            return self::INVALID;
        }
        $months = !in_array((string) $this->option('months'), ['0', 'false', 'no', 'off'], true);

        $stores = Store::withTrashed();
        if ($only !== null) {
            $stores->whereKey((int) $only);
        }

        $checked = 0;
        $failed = [];
        foreach ($stores->lazyById(self::STORES_CHUNK) as $store) {
            $checked++;
            $findings = $this->findings($statements, $query, $store, $months);
            if ($findings !== []) {
                $failed[] = ['store_id' => (int) $store->id, 'store' => (string) $store->name, 'findings' => $findings];
            }
        }

        if ($only !== null && $checked === 0) {
            $this->error('Ovqatxona topilmadi.');

            return self::INVALID;
        }

        if ($this->option('json')) {
            $this->line((string) json_encode(['ok' => $failed === [], 'checked' => $checked, 'months' => $months, 'failed' => $failed], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

            return $failed === [] ? self::SUCCESS : self::FAILURE;
        }

        foreach ($failed as $store) {
            $this->warn("#{$store['store_id']} {$store['store']}: " . count($store['findings']) . ' ta tekshiruv buzilgan');
            foreach ($store['findings'] as $finding) {
                $this->line("  - #{$store['store_id']} {$finding['kind']}"
                    . ($finding['account'] !== null ? " [{$finding['account']}]" : '')
                    . ($finding['period'] !== null ? " {$finding['period']}" : '')
                    . ($finding['row_id'] !== null ? " yozuv #{$finding['row_id']}" : '')
                    . ": {$finding['detail']}");
            }
        }

        if ($failed === []) {
            $this->info("Tekshirildi: {$checked} ta ovqatxona. Hammasi joyida.");

            return self::SUCCESS;
        }
        $this->error("Tekshirildi: {$checked} ta ovqatxona, muammoli: " . count($failed) . ' ta.');

        return self::FAILURE;
    }

    /**
     * @return list<array{kind: string, account: string|null, period: string|null, row_id: int|null, detail: string}>
     */
    private function findings(StoreStatementService $statements, StatementQuery $query, Store $store, bool $months): array
    {
        $storeId = (int) $store->id;
        $findings = [];
        $seen = [];
        $add = function (string $kind, ?string $account, ?string $period, ?int $rowId, string $detail) use (&$findings, &$seen): void {
            // A row the whole history already names under a check is not named again for its month
            $whole = "{$kind}|{$account}|" . ($rowId ?? $detail);
            if ($period === null) {
                $seen[$whole] = true;
            } elseif (isset($seen[$whole])) {
                return;
            }
            $findings[] = ['kind' => $kind, 'account' => $account, 'period' => $period, 'row_id' => $rowId, 'detail' => $detail];
        };

        foreach ($statements->verifyHistory($storeId) as $violation) {
            $add($violation['invariant'], $violation['account'], null, $violation['row_id'], $violation['detail']);
        }
        foreach ($query->diagnostics($storeId) as $finding) {
            $add($finding['kind'], $finding['account'], null, $finding['row_id'], $finding['detail']);
        }

        $span = $months ? $query->span($storeId) : null;
        if ($span !== null) {
            $timezone = StoreTimezone::of($store);
            $last = CarbonImmutable::parse($span[1], 'UTC')->setTimezone($timezone)->startOfMonth();
            $month = CarbonImmutable::parse($span[0], 'UTC')->setTimezone($timezone)->startOfMonth();
            $month = $month->max($last->subMonths(self::MAX_MONTHS - 1));
            for (; $month->lessThanOrEqualTo($last); $month = $month->addMonth()) {
                foreach ($statements->verifyPeriod($storeId, $month->utc(), $month->addMonth()->utc()) as $violation) {
                    $add($violation['invariant'], $violation['account'], $month->format('Y-m'), $violation['row_id'], $violation['detail']);
                }
            }
        }

        return $findings;
    }
}
