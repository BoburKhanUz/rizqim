<?php

namespace App\Domain\Fiscal\Ofd\Console;

use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdTestReceipts;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Wave F: issues the receipt samples the OFD's conclusion asks for (sale, sale refund, advance, advance refund,
 * credit, credit refund — technical instruction v6.5, 4.2) on the active VFM of the test (or emulator) environment
 * and saves each signed JSON, the OFD's answer and the receipt link under storage/app/ofd/test-receipts/<time>/.
 * Works with OFD_MARKETPLACE_ENABLED off (this is the step before going live); refused in `production`.
 */
class OfdTestReceiptsCommand extends Command
{
    protected $signature = 'ofd:test-receipts
        {--store= : the demo store (id) whose TIN, tax regime and menu the samples use}
        {--mxik= : MXIK code of the sale line (default: the store\'s first dish that has a code and a package code)}
        {--package= : package code of the sale line}
        {--name= : name of the sale line}
        {--out= : directory for the files (default: storage/app/ofd/test-receipts/<time>)}
        {--force : confirm that --store is a demo / test store (stores carry no such mark of their own)}';

    protected $description = 'OFD marketplace: issue the conclusion test set of receipts on the test VFM';

    public function handle(OfdTestReceipts $samples): int
    {
        $storeId = trim((string) $this->option('store'));
        $store = ctype_digit($storeId) ? Store::find((int) $storeId) : null;
        if ($store === null) {
            $this->error('--store=<id> kerak: sinov cheklari qaysi ovqatxona nomidan (komitent) chiqishini ko\'rsating.');

            return self::FAILURE;
        }

        // Review S5: the samples name the store as the komitent and count in the daily report. Stores have no
        // demo / test mark to check, so the operator confirms it; a real restaurant must never be named on a sample
        if (!$this->option('force')) {
            $this->error("Sinov cheklari «{$store->name}» (#{$store->id}) nomidan, uning STIRi komitent sifatida ko'rsatilib chiqadi va kunlik hisobotga kiradi. "
                . "Bu haqiqiy ovqatxona emas, demo / sinov do'koni ekaniga ishonch hosil qiling va buyruqni --force bilan qayta ishga tushiring.");

            return self::FAILURE;
        }
        $this->warn("Diqqat: sinov cheklari «{$store->name}» (#{$store->id}) nomidan chiqariladi (--force). Ular fiskal chek emas (non_fiscal) va mijozga ko'rsatilmaydi.");

        foreach (['deposit', 'credit'] as $charge) {
            if (OfdTestReceipts::chargeBorrowsPackage($store, $charge)) {
                $this->warn("\"{$charge}\" to'lovi uchun qadoq kodi ko'rsatilmagan: sotuv qatorining qadoq kodi ishlatiladi (OFD rad etsa, Fiskal sozlamalarda kiriting).");
            }
        }

        try {
            $results = $samples->run($store, [
                'mxik' => $this->option('mxik'),
                'package' => $this->option('package'),
                'name' => $this->option('name'),
            ]);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $directory = trim((string) $this->option('out'));
        if ($directory === '') {
            $directory = storage_path('app/ofd/test-receipts/' . CarbonImmutable::now(OfdMarketplace::timezone())->format('Ymd-His'));
        }
        $files = $samples->save($results, $directory);

        $this->line('Muhit: ' . OfdMarketplace::environment());
        // The rule the lines' VAT was computed by (OfdReceiptMapper::vat): the OFD's conclusion is for this rule
        $this->line('QQS qoidasi: ' . OfdTestReceipts::vatRule() . ' (OFD_MARKETPLACE_VAT_BASE / OFD_MARKETPLACE_VAT_ROUNDING)');
        $ok = true;
        foreach ($results as $result) {
            $ok = $ok && $result['ok'];
            $where = $result['terminal_id'] !== null ? "VFM {$result['terminal_id']} № {$result['receipt_seq']}" : '—';
            $line = "{$result['title']}: {$result['status']}, {$where}, fiskal belgi: " . ($result['fiscal_sign'] ?? "yo'q");
            $result['ok'] ? $this->info($line) : $this->error($line);
            if ($result['qr_url'] !== null) {
                $this->line("    {$result['qr_url']}");
            }
            if ($result['error'] !== null) {
                $this->line("    {$result['error']}");
            }
        }
        if (count($results) < count(OfdTestReceipts::SAMPLES)) {
            $this->warn("Qolgan namunalar chiqarilmadi: ular oldingi chekka bog'liq. Sababni tuzatib, buyruqni qayta ishga tushiring.");
        }
        $this->line(count($files) . " ta fayl saqlandi: {$directory}");

        return $ok && count($results) === count(OfdTestReceipts::SAMPLES) ? self::SUCCESS : self::FAILURE;
    }
}
