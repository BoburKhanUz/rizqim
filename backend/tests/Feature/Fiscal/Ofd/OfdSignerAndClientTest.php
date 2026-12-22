<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\OfdClient;
use App\Domain\Fiscal\Ofd\OfdErrorCode;
use App\Domain\Fiscal\Ofd\OfdSigner;
use App\Domain\Fiscal\Ofd\OfdSigningException;
use App\Domain\Fiscal\Ofd\OfdTransportException;
use App\Models\OfdTerminal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Wave F step A: the signature (technical instruction v6.5, section 5: PKCS#7/CMS attached, DER, no certificates) and
 * the HTTP transport (6.2.1, 6.3, 6.4) with canned answers. No database, no network.
 */
class OfdSignerAndClientTest extends TestCase
{
    use OfdCoreFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfd();
    }

    private function terminal(string $keyName = 'vfm'): OfdTerminal
    {
        return new OfdTerminal(['terminal_id' => 'EZ000000000233', 'certificate_pem' => $this->ofdCertificate('EZ000000000233', $keyName), 'key_name' => $keyName]);
    }

    public function test_a_document_is_signed_as_cms_attached_der_without_certificates(): void
    {
        $terminal = $this->terminal();
        $json = '{"ReceiptSeq":1,"Name":"Osh сум ўзбек","Price":1000000}';

        $der = app(OfdSigner::class)->sign($json, $terminal);

        // ofdVerify: DER, the signature verifies against the certificate under the authority, no certificate inside
        $this->assertSame($json, $this->ofdVerify($der, $terminal->certificate_pem), 'the content is inside, byte for byte');
        $this->assertStringContainsString($json, $der, 'attached: the JSON travels in the document');
        $this->assertStringNotContainsString('Content-Type', $der, 'no MIME header is added');

        // Nothing is left behind next to the framework's files
        $this->assertSame([], glob(storage_path('framework') . '/ofd*') ?: []);
    }

    /** Review N11: a key file others can read still signs, and the log says so (once, without the key) */
    public function test_a_key_file_readable_by_others_is_reported_in_the_log(): void
    {
        $signer = app(OfdSigner::class);
        $private = $this->terminal('private');
        $exposed = $this->terminal('exposed');
        chmod("{$this->ofdKeyDir}/exposed.key", 0644);
        \Illuminate\Support\Facades\Log::spy();

        $signer->sign('{}', $private);
        $this->assertNotSame('', $signer->sign('{}', $exposed));
        $signer->sign('{}', $exposed);

        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context === ['key' => 'exposed.key', 'mode' => '0644']);
    }

    public function test_a_missing_or_foreign_key_is_refused_without_naming_key_material(): void
    {
        $signer = app(OfdSigner::class);
        $terminal = $this->terminal('vfm');
        $other = $this->terminal('other');

        $this->assertTrue($signer->keyMatches($terminal->certificate_pem, 'vfm'));
        $this->assertFalse($signer->keyMatches($terminal->certificate_pem, 'other'));
        $this->assertFalse($signer->keyMatches($terminal->certificate_pem, 'absent'));
        $this->assertFalse($signer->keyMatches('not a certificate', 'vfm'));

        $key = (string) file_get_contents("{$this->ofdKeyDir}/other.key");
        $terminal->key_name = 'other';
        foreach ([$terminal, new OfdTerminal(['certificate_pem' => $other->certificate_pem, 'key_name' => 'absent'])] as $broken) {
            try {
                $signer->sign('{}', $broken);
                $this->fail('a document must not be signed with a key that is not the certificate\'s');
            } catch (OfdSigningException $e) {
                $this->assertStringNotContainsString(substr($key, 40, 40), $e->getMessage());
                $this->assertStringNotContainsString($this->ofdKeyDir, $e->getMessage());
            }
        }

        // A key name is a plain file name: nothing that could leave the key directory
        foreach (['../vfm', 'a/b', '', '.hidden', 'x y'] as $name) {
            try {
                $signer->keyPath($name);
                $this->fail("key name [{$name}] must be refused");
            } catch (OfdSigningException) {
            }
        }
        $this->assertSame("{$this->ofdKeyDir}/vfm.key", $signer->keyPath('vfm'));
    }

    public function test_a_receipt_and_a_daily_report_are_posted_as_an_octet_stream_and_the_answer_is_parsed(): void
    {
        Http::fake([
            'ofd.test/emp/v3/receipt' => Http::response('{"Code":0,"Message":"accepted","TerminalID":"EZ000000000233","ReceiptSeq":12,"DateTime":"20220302113650","FiscalSign":"012345678901","QRCodeURL":"https://ofd.soliq.uz/epi?t=EZ000000000043\u0026r=2\u0026c=20220302113650\u0026s=852425411426"}'),
            'ofd.test/emp/v3/dreport' => Http::response(['Code' => 0, 'Message' => 'accepted', 'TerminalID' => 'EZ000000000001', 'ReportDate' => '2025-12-02']),
        ]);
        $client = app(OfdClient::class);

        $answer = $client->sendReceipt("\x30\x82binary\x00bytes");
        $this->assertTrue($answer->accepted());
        $this->assertSame(['EZ000000000233', 12, '20220302113650', '012345678901'], [$answer->terminalId, $answer->receiptSeq, $answer->dateTime, $answer->fiscalSign]);
        // "Unescape": json_decode does it
        $this->assertSame('https://ofd.soliq.uz/epi?t=EZ000000000043&r=2&c=20220302113650&s=852425411426', $answer->qrCodeUrl);
        $this->assertSame('accepted', $answer->raw['Message']);

        $report = $client->sendDailyReport('der');
        $this->assertSame([0, 'EZ000000000001', '2025-12-02'], [$report->code, $report->terminalId, $report->reportDate]);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://ofd.test/emp/v3/receipt'
            && $request->header('Content-Type') === ['application/octet-stream']
            && $request->body() === "\x30\x82binary\x00bytes");
        Http::assertSent(fn (Request $request) => $request->url() === 'https://ofd.test/emp/v3/dreport' && $request->body() === 'der');
    }

    public function test_an_error_answer_is_an_answer_and_anything_else_is_no_answer(): void
    {
        $client = app(OfdClient::class);

        Http::fake(['ofd.test/*' => Http::response(['Code' => 30, 'Message' => 'SPIC not found'])]);
        $answer = $client->sendReceipt('x');
        $this->assertSame([30, false, false], [$answer->code, $answer->accepted(), $answer->retryable()]);
        $this->assertSame("kod 30: MXIK kodi noto'g'ri (SPIC not found)", $answer->describe());

        foreach ([Http::response(['Code' => 0], 502), Http::response('<html>gateway</html>'), Http::response('[1,2]'), Http::response(['Message' => 'no code']),
            fn () => throw new ConnectionException('cURL error 28: timed out after 15000 ms for https://ofd.test (proxy http://user:secret@10.0.0.1)')] as $response) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            Http::fake(['ofd.test/*' => $response]);
            try {
                $client->sendReceipt('x');
                $this->fail('no usable answer must be a transport failure');
            } catch (OfdTransportException $e) {
                $this->assertStringNotContainsString('secret', $e->getMessage());
            }
        }
    }

    public function test_the_error_codes_of_the_specification_are_classified(): void
    {
        $retryable = [1, 4, 5, 11, 20, 21, 100];
        $permanent = [2, 3, 6, 10, 12, 30, 101];
        foreach ($retryable as $code) {
            $this->assertTrue(OfdErrorCode::isRetryable($code), "code {$code}");
        }
        foreach ($permanent as $code) {
            $this->assertFalse(OfdErrorCode::isRetryable($code), "code {$code}");
        }
        $this->assertFalse(OfdErrorCode::isRetryable(0));
        // A code the document does not list: tried again, never failed for good
        $this->assertTrue(OfdErrorCode::isRetryable(77));
        $this->assertEqualsCanonicalizing([0, ...$retryable, ...$permanent], array_map(fn (OfdErrorCode $code) => $code->value, OfdErrorCode::cases()));
        $this->assertTrue(OfdErrorCode::BAD_FORMAT->isContainerFault() && OfdErrorCode::BAD_STRUCTURE->isContainerFault() && !OfdErrorCode::MXIK->isContainerFault());
    }

    public function test_the_address_comes_from_the_configuration_per_environment(): void
    {
        $client = app(OfdClient::class);
        $this->assertSame('https://ofd.test', $client->baseUrl());

        config(['fiscal.ofd_marketplace.base_url' => null, 'fiscal.ofd_marketplace.environment' => 'test']);
        $this->assertSame('https://test.ofd.uz', $client->baseUrl());

        config(['fiscal.ofd_marketplace.environment' => 'emulator']);
        $this->assertStringEndsWith('/_ofd-emulator', (string) $client->baseUrl());

        // Production has no address in the specification: nothing is sent anywhere until one is configured
        config(['fiscal.ofd_marketplace.environment' => 'production']);
        $this->assertNull($client->baseUrl());
        Http::fake();
        try {
            $client->sendReceipt('x');
            $this->fail('nothing may be sent without an address');
        } catch (OfdTransportException) {
        }
        Http::assertNothingSent();
        $this->assertStringContainsString('OFD_MARKETPLACE_BASE_URL', (string) $client->baseUrlProblem());

        config(['fiscal.ofd_marketplace.base_url' => 'https://ofd.example/']);
        $this->assertSame('https://ofd.example', $client->baseUrl());

        // Review S5: the test and the production OFD are reached over https only; nothing is sent in the clear
        foreach (['production', 'test'] as $environment) {
            config(['fiscal.ofd_marketplace.environment' => $environment, 'fiscal.ofd_marketplace.base_url' => 'http://ofd.example']);
            $this->assertNull($client->baseUrl());
            $this->assertStringContainsString('https://', (string) $client->baseUrlProblem());
            Http::fake();
            try {
                $client->sendReceipt('x');
                $this->fail('a signed document must not travel over plain http');
            } catch (OfdTransportException $e) {
                $this->assertFalse($e->sent);
                $this->assertStringContainsString('https://', $e->getMessage());
            }
            Http::assertNothingSent();
        }
        // The emulator (this application itself, a local address) may be plain http
        config(['fiscal.ofd_marketplace.environment' => 'emulator', 'fiscal.ofd_marketplace.base_url' => 'http://backend:8000/_ofd-emulator']);
        $this->assertSame('http://backend:8000/_ofd-emulator', $client->baseUrl());
        $this->assertNull($client->baseUrlProblem());

        // An unknown environment name is the emulator, never production
        config(['fiscal.ofd_marketplace.environment' => 'prod']);
        $this->assertSame('emulator', \App\Domain\Fiscal\Ofd\OfdMarketplace::environment());
    }

    public function test_everything_is_off_by_default(): void
    {
        $defaults = require config_path('fiscal.php');
        $this->assertFalse($defaults['ofd_marketplace']['enabled']);
        $this->assertFalse($defaults['ofd_marketplace']['emulator']['enabled']);
        $this->assertSame('emulator', $defaults['ofd_marketplace']['environment']);
        $this->assertSame('/run/secrets/ofd', $defaults['ofd_marketplace']['key_dir']);
        $this->assertFalse(\App\Domain\Fiscal\Ofd\OfdMarketplace::enabled());
        // A store can never choose the platform's driver as its own
        $this->assertArrayNotHasKey('ofd_marketplace', $defaults['drivers']);
        $this->assertSame(\App\Domain\Fiscal\Ofd\OfdMarketplaceGateway::class, $defaults['platform_drivers']['ofd_marketplace']);
    }
}
