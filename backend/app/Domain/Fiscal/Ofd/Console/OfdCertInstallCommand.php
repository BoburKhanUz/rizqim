<?php

namespace App\Domain\Fiscal\Ofd\Console;

use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdSigner;
use App\Domain\Fiscal\Ofd\OfdTerminals;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Wave F: stores the certificate the OFD issued for a CSR (ofd:csr) as a `standby` VFM: checks that it belongs to the
 * key file, reads the VFM number from its CN and its validity. Nothing is sent with it until ofd:cert:activate.
 *
 * The environment option is --ofd-env (Artisan's own --env is the application's environment).
 */
class OfdCertInstallCommand extends Command
{
    protected $signature = 'ofd:cert:install
        {file : the certificate (PEM) received from the OFD}
        {--ofd-env=test : emulator | test | production}
        {--key= : the key file name without extension (default: the key in the key directory that matches)}';

    protected $description = 'OFD marketplace: install a VFM certificate (standby until ofd:cert:activate)';

    public function handle(OfdTerminals $terminals, OfdSigner $signer): int
    {
        $file = (string) $this->argument('file');
        $pem = is_file($file) && is_readable($file) ? file_get_contents($file) : false;
        if ($pem === false || trim($pem) === '') {
            $this->error("Sertifikat fayli o'qilmadi: {$file}");

            return self::FAILURE;
        }

        try {
            $key = trim((string) $this->option('key'));
            if ($key === '') {
                $key = $this->matchingKey($signer, OfdTerminals::describe($pem)['pem']);
            }
            $terminal = $terminals->install($pem, (string) $this->option('ofd-env'), $key);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("VFM {$terminal->terminal_id} o'rnatildi ({$terminal->environment}, kalit {$terminal->key_name}" . OfdSigner::KEY_EXTENSION
            . "), amal qilish muddati {$terminal->not_before->toDateString()} — {$terminal->not_after->toDateString()}.");
        $this->info("Holati: standby. Ishga tushirish: php artisan ofd:cert:activate {$terminal->terminal_id}");

        return self::SUCCESS;
    }

    private function matchingKey(OfdSigner $signer, string $pem): string
    {
        $dir = OfdMarketplace::keyDir();
        foreach (glob($dir . '/*' . OfdSigner::KEY_EXTENSION) ?: [] as $path) {
            $name = basename($path, OfdSigner::KEY_EXTENSION);
            if (preg_match(OfdSigner::KEY_NAME_PATTERN, $name) === 1 && $signer->keyMatches($pem, $name)) {
                return $name;
            }
        }

        throw new InvalidArgumentException("{$dir} katalogida bu sertifikatga mos kalit topilmadi (--key bilan ko'rsating; kalit ofd:csr yaratgan fayl bo'lishi kerak).");
    }
}
