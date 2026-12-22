<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;

/**
 * The emulator's own certificate authority, in a directory outside the repository: made on first use, it signs CSRs
 * into certificates with CN = a fake VFM number (spec 3.2), and keeps every certificate it issued, because a signed
 * document carries none. Nothing it signs means anything outside the emulator.
 */
class EmulatorCa
{
    public const TERMINAL_PREFIX = 'EM';

    /** The CN of the CA certificate: how a certificate of the emulator is told from one of the OFD */
    public const COMMON_NAME = 'RIZQIM OFD emulator CA';

    /** DER AlgorithmIdentifier sha256WithRSAEncryption */
    private const SHA256_RSA = "\x30\x0D\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x01\x0B\x05\x00";

    private readonly string $directory;

    private readonly string $commonName;

    /**
     * Without a directory: config fiscal.ofd_marketplace.emulator.ca_dir, else storage/app/ofd-emulator. Another
     * $commonName makes an authority that is not the emulator's (tests use one to stand in for the real OFD: its
     * certificates are not told apart as emulator ones, and its VFM numbers do not start with TERMINAL_PREFIX).
     */
    public function __construct(?string $directory = null, ?string $commonName = null)
    {
        $this->directory = $directory ?? (string) (config('fiscal.ofd_marketplace.emulator.ca_dir') ?: storage_path('app/ofd-emulator'));
        $this->commonName = $commonName !== null && $commonName !== '' ? $commonName : self::COMMON_NAME;
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function certificate(): string
    {
        $this->ensure();

        return (string) file_get_contents($this->directory . '/ca.crt');
    }

    public function certificatePath(): string
    {
        $this->ensure();

        return $this->directory . '/ca.crt';
    }

    /** Every certificate issued so far, one PEM after another; empty when none. */
    public function issuedBundle(): string
    {
        $bundle = '';
        foreach (glob($this->directory . '/issued/*.crt') ?: [] as $file) {
            $bundle .= file_get_contents($file);
        }

        return $bundle;
    }

    /**
     * @return array{certificate: string, terminal_id: string}
     *
     * @throws RuntimeException when the CSR is unreadable, wrongly signed or not RSA of at least 2048 bits
     */
    public function issue(string $csrPem, ?string $terminalId = null, ?DateTimeInterface $notBefore = null, ?DateTimeInterface $notAfter = null): array
    {
        $this->ensure();
        $caCert = $this->certificate();
        $caKey = openssl_pkey_get_private((string) file_get_contents($this->directory . '/ca.key'));

        $subject = @openssl_csr_get_subject($csrPem, true);
        $publicKey = @openssl_csr_get_public_key($csrPem);
        // Signing once and throwing the result away checks the request's own signature (proof of the private key)
        if ($caKey === false || $subject === false || $publicKey === false
            || @openssl_csr_sign($csrPem, $caCert, $caKey, 1, $this->options('ofd_leaf')) === false) {
            throw new RuntimeException('The CSR cannot be read or its signature is wrong.');
        }
        $details = openssl_pkey_get_details($publicKey);
        if ($details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) {
            throw new RuntimeException('The CSR must hold an RSA key of at least 2048 bits.');
        }
        $spki = Der::pemToDer($details['key']);

        $terminalId ??= ($this->commonName === self::COMMON_NAME ? self::TERMINAL_PREFIX : 'EZ') . str_pad((string) (hexdec(substr(hash('sha256', $spki), 0, 12)) % 1_000_000_000_000), 12, '0', STR_PAD_LEFT);
        $notBefore ??= new DateTimeImmutable('-5 minutes');
        $notAfter ??= new DateTimeImmutable('+1 year');
        $serial = "\x01" . random_bytes(15);

        $name = $this->attribute("\x55\x04\x03", $terminalId);
        foreach (['CN' => "\x55\x04\x0A", 'UID' => "\x09\x92\x26\x89\x93\xF2\x2C\x64\x01\x01"] as $field => $oid) {
            $value = $subject[$field] ?? null;
            if (is_string($value) && $value !== '') {
                $name .= $this->attribute($oid, $value);
            }
        }

        $tbs = Der::sequence(
            Der::encode(0xA0, Der::integer("\x02")),
            Der::integer($serial),
            self::SHA256_RSA,
            $this->subjectOf($caCert),
            Der::sequence($this->time($notBefore), $this->time($notAfter)),
            Der::sequence($name),
            $spki,
            // basicConstraints (not a CA), keyUsage digitalSignature + nonRepudiation, both critical
            Der::encode(0xA3, Der::sequence(
                Der::sequence("\x06\x03\x55\x1D\x13", "\x01\x01\xFF", Der::encode(0x04, Der::sequence())),
                Der::sequence("\x06\x03\x55\x1D\x0F", "\x01\x01\xFF", Der::encode(0x04, "\x03\x02\x06\xC0")),
            )),
        );
        if (!openssl_sign($tbs, $signature, $caKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The emulator CA cannot sign.');
        }
        $certificate = Der::derToPem(Der::sequence($tbs, self::SHA256_RSA, Der::encode(0x03, "\0" . $signature)), 'CERTIFICATE');

        $this->write('issued/' . bin2hex($serial) . '.crt', $certificate, 0644);

        return ['certificate' => $certificate, 'terminal_id' => $terminalId];
    }

    /** Creates the CA once; safe when two processes start together. */
    public function ensure(): void
    {
        if (is_file($this->directory . '/ca.crt')) {
            return;
        }
        if (!is_dir($this->directory . '/issued') && !@mkdir($this->directory . '/issued', 0700, true) && !is_dir($this->directory . '/issued')) {
            throw new RuntimeException("Cannot create {$this->directory}.");
        }

        $lock = fopen($this->directory . '/.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException("Cannot lock {$this->directory}.");
        }
        try {
            clearstatcache();
            if (is_file($this->directory . '/ca.crt')) {
                return;
            }
            $this->write('openssl.cnf', "[req]\ndistinguished_name = dn\n[dn]\n[ofd_ca]\nbasicConstraints = critical,CA:TRUE\n"
                . "keyUsage = critical,keyCertSign,cRLSign\nsubjectKeyIdentifier = hash\n[ofd_leaf]\nbasicConstraints = CA:FALSE\n", 0644);

            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048] + $this->options('ofd_ca'));
            $csr = $key === false ? false : openssl_csr_new(['commonName' => $this->commonName], $key, $this->options('ofd_ca'));
            $cert = $csr instanceof \OpenSSLCertificateSigningRequest
                ? openssl_csr_sign($csr, null, $key, 3650, $this->options('ofd_ca'), random_int(1, PHP_INT_MAX))
                : false;
            if ($cert === false || !openssl_pkey_export($key, $keyPem, null, $this->options('ofd_ca')) || !openssl_x509_export($cert, $certPem)) {
                throw new RuntimeException('Cannot create the emulator CA: ' . openssl_error_string());
            }
            $this->write('ca.key', $keyPem, 0600);
            // Last: its presence means the CA is complete
            $this->write('ca.crt', $certPem, 0644);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array<string, mixed> */
    private function options(string $extensions): array
    {
        return ['config' => $this->directory . '/openssl.cnf', 'digest_alg' => 'sha256', 'x509_extensions' => $extensions];
    }

    private function write(string $name, string $contents, int $mode): void
    {
        $path = $this->directory . '/' . $name;
        $temporary = $path . '.' . bin2hex(random_bytes(4));
        touch($temporary);
        chmod($temporary, $mode);
        if (file_put_contents($temporary, $contents) === false || !rename($temporary, $path)) {
            throw new RuntimeException("Cannot write {$path}.");
        }
    }

    private function subjectOf(string $certificatePem): string
    {
        // Certificate → tbsCertificate → [version], serial, signature, issuer, validity, subject
        $certificate = Der::elements(Der::pemToDer($certificatePem));
        $tbs = Der::elements(Der::elements($certificate[0]['value'] ?? '')[0]['value'] ?? '');

        return $tbs[5]['raw'] ?? throw new RuntimeException('The emulator CA certificate is unreadable.');
    }

    private function attribute(string $oid, string $value): string
    {
        return Der::encode(Der::SET, Der::sequence(Der::encode(0x06, $oid), Der::encode(0x0C, $value)));
    }

    private function time(DateTimeInterface $moment): string
    {
        $utc = DateTimeImmutable::createFromInterface($moment)->setTimezone(new DateTimeZone('UTC'));

        // UTCTime covers 1950-2049
        return Der::encode(0x17, $utc->format('ymdHis') . 'Z');
    }
}
