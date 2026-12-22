<?php

namespace Tests\Support;

use App\Domain\Fiscal\Ofd\Emulator\EmulatorCa;
use App\Domain\Fiscal\Ofd\Emulator\OfdEmulatorEndpoints;
use App\Domain\Fiscal\Ofd\Emulator\OfdEmulatorFake;
use DateTimeInterface;
use RuntimeException;

/**
 * A throw-away PKI for the OFD tests: the CA, keys and certificates are generated when the test runs, in a temporary
 * directory removed when the process ends. No key or certificate is ever written in the repository.
 */
final class OfdTestPki
{
    /** The CA is made once per process (RSA generation is slow enough to matter) */
    private static ?EmulatorCa $shared = null;

    /** @var array{key: string, csr: string, certificate: string, terminal_id: string}|null */
    private static ?array $sharedSigner = null;

    private function __construct(private readonly EmulatorCa $ca) {}

    /** The process-wide CA, bound as the emulator's CA in the current application. */
    public static function make(): self
    {
        self::$shared ??= self::authority();
        app()->instance(EmulatorCa::class, self::$shared);

        return new self(self::$shared);
    }

    private static ?EmulatorCa $standIn = null;

    /**
     * The process-wide stand-in for the real OFD's authority: not the emulator's CN, VFM numbers EZ… instead of EM…,
     * so its certificates can be installed as production VFMs (OfdTerminals::install refuses the emulator's). Bound
     * as the CA the emulator trusts: the fake OFD of fakeHttp() keeps answering receipts signed with them. The
     * emulator's receipt links are not the tax service's: a test that wants a fiscal receipt from it also adds
     * 'fiscal-sandbox.invalid' to config fiscal.ofd_marketplace.qr_https_hosts.
     */
    public static function standIn(): self
    {
        self::$standIn ??= self::authority('OFD stand-in authority (tests)');
        app()->instance(EmulatorCa::class, self::$standIn);

        return new self(self::$standIn);
    }

    /** Another CA, unknown to the emulator: for wrong-signer cases. */
    public static function foreign(): self
    {
        return new self(self::authority());
    }

    public function ca(): EmulatorCa
    {
        return $this->ca;
    }

    /** Routes the configured OFD / txkm / tasnif URLs to the emulator, which trusts this CA. */
    public function fakeHttp(?string $ofdUrl = null): OfdEmulatorEndpoints
    {
        return OfdEmulatorFake::install($this->ca, $ofdUrl);
    }

    /** @return array{0: string, 1: string} [private key PEM, CSR PEM] */
    public function keyAndCsr(string $commonName = 'RIZQIM test', string $uid = 'rizqim-test', int $bits = 2048): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => $bits]);
        $csr = $key === false ? false : openssl_csr_new(['commonName' => $commonName, 'UID' => $uid], $key, ['digest_alg' => 'sha256']);
        if (!$csr instanceof \OpenSSLCertificateSigningRequest || !openssl_pkey_export($key, $keyPem) || !openssl_csr_export($csr, $csrPem)) {
            throw new RuntimeException('Cannot generate a test key: ' . openssl_error_string());
        }

        return [$keyPem, $csrPem];
    }

    /**
     * A new key and its certificate from this CA.
     *
     * @return array{key: string, csr: string, certificate: string, terminal_id: string}
     */
    public function issue(?string $terminalId = null, ?DateTimeInterface $notBefore = null, ?DateTimeInterface $notAfter = null): array
    {
        [$key, $csr] = $this->keyAndCsr();

        return ['key' => $key, 'csr' => $csr] + $this->ca->issue($csr, $terminalId, $notBefore, $notAfter);
    }

    /**
     * The signer most tests use, issued once per CA of make().
     *
     * @return array{key: string, csr: string, certificate: string, terminal_id: string}
     */
    public function signer(): array
    {
        return $this->ca === self::$shared ? (self::$sharedSigner ??= $this->issue()) : $this->issue();
    }

    /**
     * The document as spec 5 wants it (attached, DER, no certificates). $data is JSON text or an array to encode.
     *
     * @param  array<string, mixed>|string  $data
     * @param  array{key: string, certificate: string}|null  $signer
     */
    public function sign(array|string $data, ?array $signer = null, int $flags = OPENSSL_CMS_BINARY | OPENSSL_CMS_NOCERTS): string
    {
        $signer ??= $this->signer();
        $in = (string) tempnam(sys_get_temp_dir(), 'ofdpki');
        $out = (string) tempnam(sys_get_temp_dir(), 'ofdpki');
        try {
            file_put_contents($in, is_string($data) ? $data : (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if (!openssl_cms_sign($in, $out, $signer['certificate'], $signer['key'], null, $flags, OPENSSL_ENCODING_DER)) {
                throw new RuntimeException('Cannot sign: ' . openssl_error_string());
            }

            return (string) file_get_contents($out);
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    private static function authority(?string $commonName = null): EmulatorCa
    {
        $directory = sys_get_temp_dir() . '/ofd-test-ca-' . bin2hex(random_bytes(6));
        register_shutdown_function(static function () use ($directory): void {
            (new \Illuminate\Filesystem\Filesystem)->deleteDirectory($directory);
        });
        $ca = new EmulatorCa($directory, $commonName);
        $ca->ensure();

        return $ca;
    }
}
