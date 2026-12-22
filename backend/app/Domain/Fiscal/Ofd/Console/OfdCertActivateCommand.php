<?php

namespace App\Domain\Fiscal\Ofd\Console;

use App\Domain\Fiscal\Ofd\OfdTerminals;
use App\Models\OfdTerminal;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Wave F: switches the marketplace receipts of an environment to an installed VFM: the VFM active until now is
 * retired, the new one starts at ReceiptSeq 1 (technical instruction 4.2.6). Receipts still waiting take their number
 * on the new VFM at their next attempt; those whose last send got no answer are finished on the old one (the command
 * says how many there are).
 */
class OfdCertActivateCommand extends Command
{
    protected $signature = 'ofd:cert:activate {terminal_id : the VFM number (the certificate\'s CN)}';

    protected $description = 'OFD marketplace: make an installed VFM the active one of its environment';

    public function handle(OfdTerminals $terminals): int
    {
        $terminalId = trim((string) $this->argument('terminal_id'));
        $previous = OfdTerminal::where('terminal_id', $terminalId)->value('environment');
        $old = is_string($previous) ? $terminals->active($previous) : null;

        try {
            $terminal = $terminals->activate($terminalId);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($old !== null && $old->id !== $terminal->id) {
            $this->warn("Oldingi VFM {$old->terminal_id} iste'moldan chiqarildi (oxirgi chek raqami {$old->last_receipt_seq}).");
            $waiting = $terminals->openReceipts($old);
            if ($waiting['open'] > 0) {
                $this->warn("Eski VFM {$old->terminal_id} da qabul qilinmagan cheklar: {$waiting['open']} ta, shundan javobsiz qolgani (OFD'da ro'yxatdan o'tgan bo'lishi mumkin): {$waiting['uncertain']} ta.");
                $this->line('Javob olgan (yoki yuborilmagan) cheklar keyingi urinishda yangi VFM dan raqam oladi.');
                if ($waiting['uncertain'] > 0) {
                    $this->warn("Javobsiz qolgan {$waiting['uncertain']} ta chek eski VFM orqali yakunlanadi: uning kalit faylini o'chirmang va sertifikati muddati ({$old->not_after->toDateString()}) tugaguncha kuting. Muddat tugasa, ular \"failed\" bo'ladi va qo'lda tekshiriladi.");
                }
            }
        }
        $this->info("VFM {$terminal->terminal_id} faol ({$terminal->environment}); cheklar 1-raqamdan boshlanadi. Sertifikat {$terminal->not_after->toDateString()} gacha amal qiladi.");

        return self::SUCCESS;
    }
}
