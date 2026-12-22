<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\Emulator\EmulatorCa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/** The routes behind OFD_EMULATOR_ENABLED, the production refusal and ofd:emulator:issue-cert. */
class EmulatorRouteTest extends EmulatorTestCase
{
    use RefreshDatabase;

    private function enable(): void
    {
        config(['fiscal.ofd_marketplace.emulator.enabled' => true]);
        require base_path('routes/ofd_emulator.php');
        Route::getRoutes()->refreshNameLookups();
    }

    private function post_document(string $der): \Illuminate\Testing\TestResponse
    {
        return $this->call('POST', '/_ofd-emulator/emp/v3/receipt', server: ['CONTENT_TYPE' => 'application/octet-stream'], content: $der);
    }

    public function test_the_routes_do_not_exist_by_default(): void
    {
        $this->assertFalse(Route::has('ofd-emulator.ofd'));
        $this->post_document('x')->assertNotFound();
    }

    public function test_the_routes_serve_the_emulator_when_enabled_but_never_production_or_the_api_document(): void
    {
        $this->enable();
        $this->assertTrue(Route::has('ofd-emulator.ofd'));

        $this->post_document($this->pki->sign($this->receipt()))->assertOk()->assertJsonPath('Code', 0);
        $this->postJson('/_ofd-emulator/api/txkm-api/auth/login', ['username' => 'u'])->assertOk()->assertJsonPath('token_type', 'Bearer');
        $this->getJson('/_ofd-emulator/api/cl-api/integration-mxik/get/information?mxikCode=1')->assertOk()->assertJsonPath('data', []);

        // The OpenAPI document holds the routes under api/ only (ApiDocsSpecTest)
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'ofd-emulator.')) {
                $this->assertStringStartsWith('_ofd-emulator/', $route->uri());
            }
        }

        $this->emulator->loseNextAnswer();
        $this->post_document($this->pki->sign($this->receipt(2)))->assertStatus(500);

        config(['app.env' => 'production']);
        $this->post_document($this->pki->sign($this->receipt(3)))->assertNotFound();
    }

    public function test_the_production_check_refuses_the_emulator(): void
    {
        config(['app.env' => 'production', 'app.debug' => false, 'telegram.allow_mock_auth' => false, 'services.telegram.webhook_secret' => 'valid_secret-1',
            'services.telegram.webapp_url' => 'https://app.rizqim.example/', 'app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        $this->artisan('app:check-production')->assertSuccessful();

        config(['fiscal.ofd_marketplace.emulator.enabled' => true]);
        $this->artisan('app:check-production')->expectsOutputToContain('OFD_EMULATOR_ENABLED')->assertFailed();

        config(['app.env' => 'staging']);
        $this->artisan('app:check-production')->assertSuccessful();
    }

    public function test_issue_cert_signs_a_csr_and_the_certificate_works(): void
    {
        [$key, $csr] = $this->pki->keyAndCsr('RIZQIM MCHJ', 'rizqim-marketplace-1');
        $directory = $this->pki->ca()->directory();
        $in = $directory . '/request.csr';
        $out = $directory . '/result.crt';
        file_put_contents($in, $csr);

        $this->assertSame(0, Artisan::call('ofd:emulator:issue-cert', ['csr' => $in, '--out' => $out]), Artisan::output());
        $certificate = (string) file_get_contents($out);
        $parsed = openssl_x509_parse($certificate);

        $this->assertTrue(openssl_x509_check_private_key($certificate, $key));
        $this->assertSame(1, openssl_x509_verify($certificate, $this->pki->ca()->certificate()));
        $this->assertMatchesRegularExpression('/^EM\d{12}$/', $parsed['subject']['CN']);
        $this->assertSame(['RIZQIM MCHJ', 'rizqim-marketplace-1'], [$parsed['subject']['O'], $parsed['subject']['UID']]);
        $this->assertEqualsWithDelta(now()->addYear()->getTimestamp(), $parsed['validTo_time_t'], 86400 * 2);

        $answer = $this->emulator->receipt($this->pki->sign($this->receipt(), ['key' => $key, 'certificate' => $certificate]));
        $this->assertSame([0, $parsed['subject']['CN']], [$answer['Code'], $answer['TerminalID']]);

        // Printed without --out
        $this->assertSame(0, Artisan::call('ofd:emulator:issue-cert', ['csr' => $in]));
        $this->assertStringContainsString('BEGIN CERTIFICATE', Artisan::output());
    }

    public function test_issue_cert_refuses_a_bad_request_and_production(): void
    {
        $directory = $this->pki->ca()->directory();
        [, $short] = $this->pki->keyAndCsr(bits: 1024);
        file_put_contents($directory . '/short.csr', $short);
        file_put_contents($directory . '/bad.csr', 'not a request');

        foreach (['short.csr', 'bad.csr', 'missing.csr'] as $file) {
            $this->artisan('ofd:emulator:issue-cert', ['csr' => "{$directory}/{$file}"])->assertFailed();
        }
        config(['app.env' => 'production']);
        $this->artisan('ofd:emulator:issue-cert', ['csr' => "{$directory}/short.csr"])->assertFailed();
    }

    public function test_the_ca_is_made_once_and_its_key_is_private(): void
    {
        $directory = $this->pki->ca()->directory();
        $first = (new EmulatorCa($directory))->certificate();

        $this->assertSame($first, (new EmulatorCa($directory))->certificate());
        $this->assertSame(0600, fileperms($directory . '/ca.key') & 0777);
    }
}
