<?php

namespace App\Domain\Fiscal\Ofd;

use App\Models\OfdTerminal;
use Illuminate\Support\Facades\Log;

/**
 * Signs a JSON document for the OFD (technical instruction v6.5, section 5): PKCS#7/CMS, attached (the content is
 * inside), DER, without certificates — what `openssl cms -sign -nodetach -binary -outform der -nocerts` writes.
 *
 * The private key is a file `<key_dir>/<key_name>.key` (config fiscal.ofd_marketplace.key_dir, outside the repository
 * and the backed-up storage volume); the database holds only the certificate and the key's file name. The key never
 * goes into a log line or an exception message. openssl_cms_sign() works on files: the JSON and the result pass
 * through two 0600 temporary files under storage/framework that are removed whatever happens.
 */
class OfdSigner
{
    public const KEY_EXTENSION = '.key';

    /** A key file's name (without the extension): no path separators, nothing a shell or a path could misread */
    public const KEY_NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,59}$/';

    /** @var array<string, true> key files already warned about (warnIfExposed) */
    private static array $warned = [];

    /**
     * The DER bytes of the signed document.
     *
     * @throws OfdSigningException
     */
    public function sign(string $json, OfdTerminal $terminal): string
    {
        return $this->signWith($json, $terminal->certificate_pem, $this->readKey($terminal->key_name));
    }

    /**
     * @throws OfdSigningException
     */
    public function signWith(string $json, string $certificatePem, #[\SensitiveParameter] string $keyPem): string
    {
        $certificate = @openssl_x509_read($certificatePem);
        $key = @openssl_pkey_get_private($keyPem);
        if ($certificate === false || $key === false) {
            $this->drainErrors();
            throw new OfdSigningException($certificate === false ? "VFM sertifikati o'qilmadi." : "VFM yopiq kaliti o'qilmadi.");
        }
        if (!openssl_x509_check_private_key($certificate, $key)) {
            $this->drainErrors();
            throw new OfdSigningException('VFM yopiq kaliti sertifikatga mos emas.');
        }

        $in = $this->tempFile();
        $out = $this->tempFile();
        try {
            if (file_put_contents($in, $json) !== strlen($json)) {
                throw new OfdSigningException("Imzolash uchun vaqtinchalik fayl yozilmadi.");
            }
            $signed = @openssl_cms_sign($in, $out, $certificate, $key, null, OPENSSL_CMS_BINARY | OPENSSL_CMS_NOCERTS, OPENSSL_ENCODING_DER);
            $der = $signed ? file_get_contents($out) : false;
            if ($der === false || $der === '') {
                $this->drainErrors();
                throw new OfdSigningException('Hujjatni imzolab bo\'lmadi (OpenSSL).');
            }

            return $der;
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    public function keyPath(string $keyName): string
    {
        if (preg_match(self::KEY_NAME_PATTERN, $keyName) !== 1) {
            throw new OfdSigningException("Kalit fayli nomi noto'g'ri.");
        }

        return OfdMarketplace::keyDir() . '/' . $keyName . self::KEY_EXTENSION;
    }

    /**
     * Whether the key file $keyName exists, is readable and belongs to $certificatePem.
     */
    public function keyMatches(string $certificatePem, string $keyName): bool
    {
        try {
            $key = @openssl_pkey_get_private($this->readKey($keyName));
            $certificate = @openssl_x509_read($certificatePem);

            return $key !== false && $certificate !== false && openssl_x509_check_private_key($certificate, $key);
        } catch (OfdSigningException) {
            return false;
        } finally {
            $this->drainErrors();
        }
    }

    /**
     * @throws OfdSigningException
     */
    private function readKey(string $keyName): string
    {
        $path = $this->keyPath($keyName);
        $pem = is_file($path) && is_readable($path) ? @file_get_contents($path) : false;
        if ($pem === false || trim($pem) === '') {
            throw new OfdSigningException("VFM yopiq kaliti fayli topilmadi yoki o'qilmadi ({$keyName}" . self::KEY_EXTENSION . ').');
        }
        $this->warnIfExposed($path, $keyName);

        return $pem;
    }

    /**
     * A key file other accounts of the server can read (any group or world permission bit) still signs, but is said
     * in the log: once per process and file. ofd:csr writes it 0600.
     */
    private function warnIfExposed(string $path, string $keyName): void
    {
        if (isset(self::$warned[$path])) {
            return;
        }
        $mode = @fileperms($path);
        if ($mode !== false && ($mode & 0077) !== 0) {
            self::$warned[$path] = true;
            Log::warning('OFD marketplace: the VFM private key file is readable by the group or by everyone (expected mode 0600)', [
                'key' => $keyName . self::KEY_EXTENSION, 'mode' => sprintf('%04o', $mode & 07777),
            ]);
        }
    }

    private function tempFile(): string
    {
        $dir = storage_path('framework');
        // tempnam() creates the file with mode 0600
        $path = @tempnam(is_dir($dir) && is_writable($dir) ? $dir : sys_get_temp_dir(), 'ofd');
        if ($path === false) {
            throw new OfdSigningException('Imzolash uchun vaqtinchalik fayl ochilmadi.');
        }
        @chmod($path, 0600);

        return $path;
    }

    /** OpenSSL keeps its errors in a queue: emptied so they do not surface in a later, unrelated call */
    private function drainErrors(): void
    {
        while (openssl_error_string() !== false) {
        }
    }
}
