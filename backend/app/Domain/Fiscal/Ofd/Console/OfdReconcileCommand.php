<?php

namespace App\Domain\Fiscal\Ofd\Console;

use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdReconciliation;
use Illuminate\Console\Command;

/**
 * Wave F: the hourly reconciliation of RIZQIM's own sale receipts (OfdReconciliation). A paid payment of an OFD-route
 * order that has no sale receipt (the queue push failed, the job gave up, the receipt was blocked and its cause is
 * fixed, a second payment was kept) gets its receipt job queued again. Idempotent by the receipt key: running it any
 * number of times never makes a second receipt.
 *
 * Does nothing while OFD_MARKETPLACE_ENABLED is off, unless --force (orders routed before the switch went off still
 * owe their receipts: run it by hand then).
 */
class OfdReconcileCommand extends Command
{
    protected $signature = 'ofd:reconcile
        {--dry-run : only list what would be queued}
        {--force : run although OFD_MARKETPLACE_ENABLED is off}';

    protected $description = 'OFD marketplace: queue again the sale receipts of paid payments that have none';

    public function handle(OfdReconciliation $reconciliation): int
    {
        if (!$this->option('force') && !OfdMarketplace::enabled()) {
            $this->line("OFD marketpleys o'chiq (OFD_MARKETPLACE_ENABLED): cheklar solishtirilmadi.");

            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $result = $reconciliation->run($dry);
        $days = OfdReconciliation::days();
        if ($result['found'] === 0) {
            $this->info("Oxirgi {$days} kunda sotuv cheki yo'q to'lov topilmadi.");

            return self::SUCCESS;
        }

        $this->warn("Sotuv cheki yo'q to'lovlar: {$result['found']} ta (shundan to'xtab turgani: {$result['blocked']}, provayder cheki sabab ushlab turilgani: {$result['held']}).");
        $this->line(($dry ? 'Navbatga qo\'yiladi' : 'Qayta navbatga qo\'yildi') . ': ' . ($dry ? count($result['payment_ids']) : $result['queued']) . ' ta'
            . ($result['payment_ids'] !== [] ? ' (to\'lov #' . implode(', #', array_slice($result['payment_ids'], 0, 30)) . ')' : ''));

        return self::SUCCESS;
    }
}
