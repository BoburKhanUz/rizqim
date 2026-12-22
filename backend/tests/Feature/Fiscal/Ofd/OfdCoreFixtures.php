<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalLine;
use App\Domain\Fiscal\FiscalVat;
use App\Domain\Fiscal\Ofd\Emulator\Der;
use App\Domain\Fiscal\Ofd\OfdClient;
use App\Domain\Fiscal\Ofd\OfdSigner;
use App\Domain\Fiscal\Ofd\OfdTerminals;
use App\Models\OfdTerminal;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * Wave F step A: what the protocol-core tests need — a key directory and a throw-away certificate authority made at
 * test time (no key or certificate is stored anywhere in the repository), VFM certificates issued by it, and a fake
 * OFD behind Http::fake that checks every signed document like the real one would and answers what the test queued.
 */
trait OfdCoreFixtures
{
    protected string $ofdKeyDir = '';

    /** @var array{0: \OpenSSLAsymmetricKey, 1: \OpenSSLCertificate}|null */
    private ?array $ofdCa = null;

    /** @var list<array{json: array<string, mixed>, raw: string, url: string, content_type: string, der: string, terminal: string|null}> */
    protected array $ofdRequests = [];

    /** @var list<array<string, mixed>|int|\Closure|\Throwable> */
    protected array $ofdAnswers = [];

    private bool $ofdFaked = false;

    /** The VFM whose certificate verified the last document the fake OFD got */
    protected ?string $ofdSignedBy = null;

    protected function setUpOfd(string $environment = 'emulator'): void
    {
        $this->ofdKeyDir = sys_get_temp_dir() . '/ofd-core-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->ofdKeyDir, 0700);
        config([
            'fiscal.ofd_marketplace.key_dir' => $this->ofdKeyDir,
            'fiscal.ofd_marketplace.environment' => $environment,
            'fiscal.ofd_marketplace.base_url' => 'https://ofd.test',
        ]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->ofdKeyDir));
        // Nothing of these tests may reach a real address (an unfaked OFD, txkm or tasnif URL fails the test)
        Http::preventStrayRequests();
    }

    /**
     * A new key in the key directory (as ofd:csr leaves it) and a certificate for it whose CN is $terminalId, as the
     * OFD would issue it. Returns the certificate (PEM).
     */
    protected function ofdCertificate(string $terminalId, string $keyName, int $days = 365): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        file_put_contents("{$this->ofdKeyDir}/{$keyName}" . OfdSigner::KEY_EXTENSION, $pem);
        chmod("{$this->ofdKeyDir}/{$keyName}" . OfdSigner::KEY_EXTENSION, 0600);

        return $this->ofdSign(openssl_csr_new(['commonName' => $terminalId, 'UID' => 'rizqim-test'], $key, ['digest_alg' => 'sha256']), $days);
    }

    /**
     * $request signed by the test authority. The certificate is valid from $notBefore (long ago by default) and not
     * from the moment the test runs: a test that travels to a fixed date must not depend on the hour it is run at.
     */
    protected function ofdSign(\OpenSSLCertificateSigningRequest $request, int $days = 365, string $notBefore = '2020-01-01 00:00:00'): string
    {
        [$caKey, $caCertificate] = $this->ofdAuthority();
        openssl_x509_export(openssl_csr_sign($request, $caCertificate, $caKey, $days, ['digest_alg' => 'sha256'], random_int(1000, PHP_INT_MAX)), $certificate);

        return $this->ofdValidFrom($certificate, $caKey, new \DateTimeImmutable($notBefore, new \DateTimeZone('UTC')));
    }

    /**
     * The same certificate with another notBefore, signed again by the authority (openssl_csr_sign always starts the
     * validity at the real clock's now).
     */
    private function ofdValidFrom(string $certificatePem, \OpenSSLAsymmetricKey $caKey, \DateTimeImmutable $notBefore): string
    {
        // Certificate ::= SEQUENCE { tbsCertificate, signatureAlgorithm, signature }
        $certificate = Der::elements(Der::elements(Der::pemToDer($certificatePem))[0]['value'] ?? '') ?? [];
        $fields = Der::elements($certificate[0]['value'] ?? '') ?? [];
        $replaced = false;
        foreach ($fields as $index => $field) {
            $times = $field['tag'] === Der::SEQUENCE ? (Der::elements($field['value']) ?? []) : [];
            // Validity ::= SEQUENCE { notBefore Time, notAfter Time } (UTCTime 0x17 or GeneralizedTime 0x18)
            if (count($times) === 2 && in_array($times[0]['tag'], [0x17, 0x18], true) && in_array($times[1]['tag'], [0x17, 0x18], true)) {
                $fields[$index]['raw'] = Der::sequence(Der::encode(0x17, $notBefore->format('ymdHis') . 'Z'), $times[1]['raw']);
                $replaced = true;
                break;
            }
        }
        $tbs = Der::sequence(...array_column($fields, 'raw'));
        if (!$replaced || !openssl_sign($tbs, $signature, $caKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Cannot set the validity of a test certificate.');
        }

        return Der::derToPem(Der::sequence($tbs, $certificate[1]['raw'], Der::encode(0x03, "\0" . $signature)), 'CERTIFICATE');
    }

    /**
     * @return array{0: \OpenSSLAsymmetricKey, 1: \OpenSSLCertificate}
     */
    protected function ofdAuthority(): array
    {
        if ($this->ofdCa === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $request = openssl_csr_new(['commonName' => 'OFD core test authority'], $key, ['digest_alg' => 'sha256']);
            $this->ofdCa = [$key, openssl_csr_sign($request, null, $key, 30, ['digest_alg' => 'sha256', 'x509_extensions' => 'v3_ca'])];
        }

        return $this->ofdCa;
    }

    /** An installed and active VFM */
    protected function ofdTerminal(string $terminalId = 'EZ000000000233', string $environment = 'emulator', ?string $keyName = null): OfdTerminal
    {
        $keyName ??= 'key-' . strtolower($terminalId);
        $terminals = app(OfdTerminals::class);
        $terminals->install($this->ofdCertificate($terminalId, $keyName), $environment, $keyName);

        return $terminals->activate($terminalId);
    }

    /**
     * Routes the OFD address to a fake that verifies each document (CMS attached, DER, signed by the active VFM's
     * certificate under the test authority, no certificate inside) and then answers the next queued answer: an array
     * (merged over the accepted answer for the document), an int (that error code), a closure (given the decoded
     * ReceiptInfo, returns one of those) or a Throwable (thrown: no answer). With the queue empty: accepted.
     *
     * @param  list<array<string, mixed>|int|\Closure|\Throwable>  $answers
     */
    protected function fakeOfd(array $answers = []): void
    {
        $this->ofdAnswers = $answers;
        // Http::fake() runs every registered stub for a request: registered once, the queue is what changes
        if ($this->ofdFaked) {
            return;
        }
        $this->ofdFaked = true;
        Http::fake(['ofd.test/*' => function (Request $request) {
            $json = $this->ofdVerify($request->body());
            $this->ofdRequests[] = [
                'json' => json_decode($json, true, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING),
                'raw' => $json,
                'url' => $request->url(),
                'content_type' => $request->header('Content-Type')[0] ?? '',
                'der' => $request->body(),
                'terminal' => $this->ofdSignedBy,
            ];
            $info = end($this->ofdRequests)['json'];

            $answer = array_shift($this->ofdAnswers) ?? [];
            if ($answer instanceof \Closure) {
                $answer = $answer($info);
            }
            if ($answer instanceof \Throwable) {
                throw $answer;
            }
            if (is_int($answer)) {
                return Http::response(['Code' => $answer, 'Message' => "error {$answer}"]);
            }
            if (isset($answer['__status'])) {
                return Http::response($answer['__body'] ?? '', $answer['__status']);
            }

            // The VFM that signed the document (a retired one may still finish a receipt of its own)
            $terminal = $this->ofdSignedBy;
            $stamp = isset($info['Time']) ? date('YmdHis', strtotime($info['Time'])) : null;

            return Http::response($answer + [
                'Code' => 0,
                'Message' => 'accepted',
                'TerminalID' => $terminal,
                'ReceiptSeq' => $info['ReceiptSeq'] ?? null,
                'DateTime' => $stamp,
                'FiscalSign' => str_pad((string) (crc32($json) % 1000000000000), 12, '0', STR_PAD_LEFT),
                'QRCodeURL' => "http://ofd.soliq.uz/epi?t={$terminal}&r=" . ($info['ReceiptSeq'] ?? 0) . "&c={$stamp}&s=1",
            ]);
        }]);
    }

    /**
     * The content of a signed document, after checking it as the specification's section 5 wants it. Without a
     * certificate: the document must be signed by one of the installed VFMs (the active one is tried first), which is
     * then remembered in $ofdSignedBy.
     */
    protected function ofdVerify(string $der, ?string $certificatePem = null): string
    {
        $this->assertSame(0x30, ord($der[0]), 'the document is DER (an ASN.1 SEQUENCE), not PEM or S/MIME text');

        if ($certificatePem !== null) {
            $content = $this->ofdContent($der, $certificatePem);
            $this->assertNotNull($content, 'the CMS signature verifies against the VFM certificate');
        } else {
            $content = null;
            $terminals = OfdTerminal::orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderByDesc('id')->get();
            $this->assertNotEmpty($terminals->all(), 'a document was sent with no VFM installed');
            foreach ($terminals as $terminal) {
                $content = $this->ofdContent($der, $terminal->certificate_pem);
                if ($content !== null) {
                    $this->ofdSignedBy = $terminal->terminal_id;
                    $certificatePem = $terminal->certificate_pem;
                    break;
                }
            }
            $this->assertNotNull($content, 'the CMS signature verifies against an installed VFM certificate');
        }

        // "Without certificates": the signer's certificate is not inside the document
        $body = preg_replace('/-----[^-]+-----|\s+/', '', (string) $certificatePem);
        $this->assertStringNotContainsString(base64_decode((string) $body), $der, 'the certificate is embedded in the document');

        return (string) $content;
    }

    /** The content of $der when its signature verifies against $certificatePem under the test authority, else null */
    private function ofdContent(string $der, string $certificatePem): ?string
    {
        openssl_x509_export($this->ofdAuthority()[1], $ca);

        $dir = $this->ofdKeyDir;
        [$in, $caFile, $signer, $out] = ["{$dir}/v.p7b", "{$dir}/v-ca.crt", "{$dir}/v-signer.crt", "{$dir}/v.out"];
        file_put_contents($in, $der);
        file_put_contents($caFile, $ca);
        file_put_contents($signer, $certificatePem);
        @unlink($out);

        $verified = openssl_cms_verify($in, OPENSSL_CMS_BINARY | OPENSSL_CMS_NOINTERN, null, [$caFile], $signer, $out, null, null, OPENSSL_ENCODING_DER);
        while (openssl_error_string() !== false) {
        }

        return $verified === true ? (string) file_get_contents($out) : null;
    }

    /**
     * A receipt line as the online builder makes it: with a package code and the restaurant as komitent.
     */
    protected function ofdLine(string $amount, string $name = 'Osh', string $quantity = '1', ?string $unitPrice = null, string $unit = 'dona', string $rate = '12', ?string $tin = '301234567', string $mxik = '10202001001000001', ?string $package = '1234567'): FiscalLine
    {
        return new FiscalLine(
            name: $name,
            mxikCode: $mxik,
            packageCode: $package,
            unit: $unit,
            quantity: Quantity::of($quantity),
            unitPrice: Money::of($unitPrice ?? $amount),
            amount: Money::of($amount),
            vatRate: $rate,
            vatAmount: FiscalVat::included(Money::of($amount), $rate),
            commissionerTin: $tin,
        );
    }

    protected function ofdReceiptUrl(): string
    {
        return 'https://ofd.test' . OfdClient::RECEIPT_PATH;
    }
}
