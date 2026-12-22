<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

use Illuminate\Console\Command;
use RuntimeException;

/** The emulator's half of the rehearsal "CSR → certificate → install → activate" (the real one is done by the OFD). */
class IssueEmulatorCertificateCommand extends Command
{
    protected $signature = 'ofd:emulator:issue-cert {csr : path of the PEM certificate request} {--out= : write the certificate here instead of printing it}';

    protected $description = 'Sign a CSR with the OFD emulator\'s own CA (a test certificate with a fake VFM number)';

    public function handle(EmulatorCa $ca): int
    {
        if (config('app.env') === 'production') {
            $this->error('The OFD emulator is not for production.');

            return self::FAILURE;
        }

        $path = (string) $this->argument('csr');
        if (!is_file($path) || !is_readable($path)) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        try {
            $issued = $ca->issue((string) file_get_contents($path));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $out = (string) $this->option('out');
        if ($out === '') {
            $this->line(rtrim($issued['certificate']));
        } elseif (@file_put_contents($out, $issued['certificate']) === false) {
            $this->error("Cannot write {$out}.");

            return self::FAILURE;
        } else {
            $this->info("Certificate for VFM {$issued['terminal_id']} written to {$out}");
        }

        return self::SUCCESS;
    }
}
