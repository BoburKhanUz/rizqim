<?php

namespace App\Domain\Fiscal\Ofd\Console;

use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdReadiness;
use App\Models\Store;
use Illuminate\Console\Command;

/**
 * Wave F: the nightly komitent check. Asks the tax committee once for RIZQIM's komitents and renews the stored state
 * (stores.fiscal_settings.ofd_marketplace) of every store that is switched on or was checked before. A store that
 * dropped out is marked `missing`: its new orders take the payment provider's receipt again (OfdReadiness::storeReady)
 * and the alert `ofd_marketplace` names it. An API that cannot be asked changes nothing.
 *
 * Does nothing while OFD_MARKETPLACE_ENABLED is off, unless --force or --store.
 */
class OfdKomitentCheckCommand extends Command
{
    protected $signature = 'ofd:komitent-check
        {--store= : check one store (id) and print its readiness}
        {--force : run although OFD_MARKETPLACE_ENABLED is off}';

    protected $description = 'OFD marketplace: check that the stores are registered as komitents of the platform';

    public function handle(OfdReadiness $readiness): int
    {
        $storeId = trim((string) $this->option('store'));
        if ($storeId !== '') {
            $store = ctype_digit($storeId) ? Store::find((int) $storeId) : null;
            if ($store === null) {
                $this->error("Ovqatxona topilmadi: {$storeId}");

                return self::FAILURE;
            }
            $report = $readiness->report($store, live: true);
            $this->line("Ovqatxona #{$report['store_id']}: yoqilgan — " . ($report['enabled'] ? 'ha' : "yo'q") . ', tayyor — ' . ($report['ready'] ? 'ha' : "yo'q"));
            $this->line('Komitent: ' . ($report['komitent']['status'] ?? 'tekshirilmagan') . ($report['komitent']['detail'] !== null ? " — {$report['komitent']['detail']}" : ''));
            $this->line("QQS: {$report['vat']['status']}" . ($report['vat']['detail'] !== null ? " — {$report['vat']['detail']}" : ''));
            $this->line("MXIK: {$report['mxik']['status']} ({$report['mxik']['checked']} ta kod tekshirildi)" . ($report['mxik']['detail'] !== null ? " — {$report['mxik']['detail']}" : ''));
            foreach ($report['mxik']['problems'] as $problem) {
                $this->line("  - {$problem['mxik']}" . ($problem['package_code'] !== null ? " / {$problem['package_code']}" : '') . ": {$problem['text']}");
            }

            return self::SUCCESS;
        }

        if (!$this->option('force') && !OfdMarketplace::enabled()) {
            $this->line("OFD marketpleys o'chiq (OFD_MARKETPLACE_ENABLED): komitentlar tekshirilmadi.");

            return self::SUCCESS;
        }

        $result = $readiness->checkAllKomitents();
        if (!$result['asked']) {
            // Not a failure of the schedule: without credentials the state is kept by hand
            $this->warn("Komitentlar tekshirilmadi: {$result['error']}");

            return self::SUCCESS;
        }

        $this->info("{$result['checked']} ta ovqatxona tekshirildi: {$result['registered']} tasi ro'yxatda, {$result['missing']} tasi yo'q.");
        if ($result['dropped'] !== []) {
            $this->warn("Ro'yxatdan chiqib qolganlar (yangi buyurtmalari to'lov provayderi cheki bilan ketadi): #" . implode(', #', $result['dropped']));
        }

        return self::SUCCESS;
    }
}
