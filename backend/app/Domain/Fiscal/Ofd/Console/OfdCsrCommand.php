<?php

namespace App\Domain\Fiscal\Ofd\Console;

use App\Domain\Fiscal\Ofd\OfdMarketplace;
use App\Domain\Fiscal\Ofd\OfdSigner;
use Illuminate\Console\Command;

/**
 * Wave F: the first step of registering a VFM with the OFD (technical instruction v6.5, 3.1): an RSA 2048 key and a
 * PKCS#10 request (PEM, not encrypted) whose subject carries CN (the company's name) and UID (our id of the "user").
 * The key is generated here and written to `<key dir>/<name>.key` with mode 0600; an existing file is never
 * overwritten. Only the request is printed: the key never leaves the file.
 */
class OfdCsrCommand extends Command
{
    protected $signature = 'ofd:csr
        {--cn= : the company name as registered (the CSR\'s CN)}
        {--uid= : our id of the marketplace "user" (the CSR\'s UID), e.g. rizqim-marketplace-1}
        {--name= : the key file name without extension (default: the uid)}
        {--out= : also write the request to this file}';

    protected $description = 'OFD marketplace: generate a private key (kept in the key directory) and print the certificate request (CSR)';

    public function handle(OfdSigner $signer): int
    {
        $cn = trim((string) $this->option('cn'));
        $uid = trim((string) $this->option('uid'));
        if ($cn === '' || $uid === '' || mb_strlen($cn) > 64 || mb_strlen($uid) > 64) {
            $this->error("--cn (korxona nomi) va --uid (foydalanuvchi identifikatori) kerak, har biri ko'pi bilan 64 belgi.");

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $uid));
        if (preg_match(OfdSigner::KEY_NAME_PATTERN, $name) !== 1) {
            $this->error("Kalit fayli nomi faqat lotin harf, raqam, nuqta, '-' va '_' dan iborat bo'lsin (--name).");

            return self::FAILURE;
        }

        $dir = OfdMarketplace::keyDir();
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            $this->error("Kalit katalogi yo'q va yaratib bo'lmadi: {$dir} (OFD_MARKETPLACE_KEY_DIR).");

            return self::FAILURE;
        }
        $path = $signer->keyPath($name);
        if (file_exists($path)) {
            $this->error("{$path} allaqachon bor: kalit ustidan yozilmaydi. Boshqa --name tanlang.");

            return self::FAILURE;
        }

        // A configuration of our own: the system's openssl.cnf would add its default country, state and organisation
        // to the subject, and the OFD wants CN and UID only
        $config = tempnam(sys_get_temp_dir(), 'ofdcsr');
        if ($config === false || file_put_contents($config, "[req]\ndistinguished_name = dn\n[dn]\n") === false) {
            $this->error("OpenSSL sozlamasi uchun vaqtinchalik fayl ochilmadi.");

            return self::FAILURE;
        }
        $keyPem = $csrPem = null;
        try {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config]);
            $request = $key !== false ? openssl_csr_new(['commonName' => $cn, 'UID' => $uid], $key, ['digest_alg' => 'sha256', 'config' => $config]) : false;
            $made = $key !== false && $request instanceof \OpenSSLCertificateSigningRequest
                && openssl_pkey_export($key, $keyPem, null, ['config' => $config]) && openssl_csr_export($request, $csrPem);
        } finally {
            @unlink($config);
        }
        if (!$made || !is_string($keyPem) || !is_string($csrPem)) {
            while (openssl_error_string() !== false) {
            }
            $this->error("Kalit yoki so'rovni yaratib bo'lmadi (OpenSSL).");

            return self::FAILURE;
        }

        // "x": fails when the file appeared meanwhile; created 0600 from the start
        $mask = umask(0077);
        try {
            $handle = @fopen($path, 'x');
        } finally {
            umask($mask);
        }
        if ($handle === false) {
            $this->error("Kalitni yozib bo'lmadi: {$path} (katalog faqat o'qish uchun ulangan bo'lishi mumkin).");

            return self::FAILURE;
        }
        $written = fwrite($handle, $keyPem);
        fclose($handle);
        @chmod($path, 0600);
        if ($written !== strlen($keyPem)) {
            @unlink($path);
            $this->error("Kalit to'liq yozilmadi: {$path}.");

            return self::FAILURE;
        }

        $out = (string) $this->option('out');
        if ($out !== '' && file_put_contents($out, $csrPem) === false) {
            $this->warn("So'rovni {$out} ga yozib bo'lmadi (quyida chop etildi).");
        }

        $this->line(trim($csrPem));
        $this->newLine();
        $this->info("Kalit saqlandi: {$path} (0600). Uni hech kimga bermang va nusxasini xavfsiz joyda saqlang.");
        $this->info("Yuqoridagi so'rovni (CSR) OFDga yuboring; sertifikat kelgach: php artisan ofd:cert:install <fayl> --ofd-env=test --key={$name}");

        return self::SUCCESS;
    }
}
