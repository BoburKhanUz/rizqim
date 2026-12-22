<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\Emulator\EmulatorDirectory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** OfdEmulatorFake: the configured base URLs answered in process, the helper APIs included. */
class EmulatorHttpTest extends EmulatorTestCase
{
    private const OFD = 'https://ofd.example.test';

    private const TXKM = 'https://txkm.example.test/api/txkm-api';

    private const TASNIF = 'https://tasnif.example.test/api/cl-api';

    protected function setUp(): void
    {
        parent::setUp();
        config(['fiscal.ofd_marketplace.base_url' => self::OFD, 'fiscal.ofd_marketplace.txkm.url' => self::TXKM,
            'fiscal.ofd_marketplace.tasnif_url' => self::TASNIF]);
        Http::preventStrayRequests();
        $this->pki->fakeHttp();
    }

    public function test_a_receipt_over_http(): void
    {
        $response = Http::withBody($this->pki->sign($this->receipt()), 'application/octet-stream')->post(self::OFD . '/emp/v3/receipt');

        $this->assertSame(0, $response->json('Code'));
        $this->assertStringContainsString('\u0026', $response->body());
        $this->assertStringContainsString('&r=1&', $response->json('QRCodeURL'));
        $this->assertSame(404, Http::post(self::OFD . '/emp/v3/other')->status());
    }

    public function test_the_default_emulator_address_serves_every_service(): void
    {
        $base = (string) config('fiscal.ofd_marketplace.default_base_urls.emulator');
        $response = Http::withBody($this->pki->sign($this->receipt()), 'application/octet-stream')->post($base . '/emp/v3/receipt');

        $this->assertSame(0, $response->json('Code'));
        $this->assertSame('Bearer', Http::post($base . '/api/txkm-api/auth/login')->json('token_type'));
        $this->assertSame([], Http::get($base . '/api/cl-api/integration-mxik/get/information', ['mxikCode' => '1'])->json('data'));
    }

    public function test_a_lost_answer_is_returned_to_the_repeat(): void
    {
        $body = $this->pki->sign($this->receipt());
        $send = fn () => Http::withBody($body, 'application/octet-stream')->post(self::OFD . '/emp/v3/receipt');
        $this->emulator->loseNextAnswer();

        try {
            $send();
            $this->fail('the answer should be lost');
        } catch (ConnectionException) {
        }

        $first = $this->emulator->accepted($this->pki->signer()['terminal_id'], 1);
        $this->assertSame($first['answer'] ?? null, $send()->json());
    }

    public function test_the_commitent_list_vat_status_and_vfm_info(): void
    {
        $this->assertSame(401, Http::get(self::TXKM . '/emr-api/catalog/commitent/list/111111111')->status());
        $token = Http::post(self::TXKM . '/auth/login', ['username' => 'u', 'password' => 'p'])->json('access_token');
        $api = fn (string $path) => Http::withToken($token)->get(self::TXKM . $path);

        $directory = app(EmulatorDirectory::class);
        $directory->addCommitent('111111111', '123456789');
        $directory->addCommitent('111111111', '30346222796081', deletedOn: '2025-01-01');
        $directory->setVatPayer('123456789', true);

        $list = $api('/emr-api/catalog/commitent/list/111111111');
        $this->assertTrue($list->json('success'));
        $this->assertSame(['123456789', '4000-01-01 00:00:00.0'], [$list->json('data.0.tin'), $list->json('data.0.deletedDate')]);
        $this->assertSame(['30346222796081', null], [$list->json('data.1.pinfl'), $list->json('data.1.tin')]);
        $this->assertSame([], $api('/emr-api/catalog/commitent/list/222222222')->json('data'));
        $this->assertTrue($api('/emr-api/catalog/check/is-vat/123456789')->json('data'));
        $this->assertFalse($api('/emr-api/catalog/check/is-vat/987654321')->json('data'));

        $terminal = $this->pki->signer()['terminal_id'];
        $info = $api('/emr-api/catalog/info/vfm/test/' . $terminal);
        $this->assertSame([$terminal, 0], [$info->json('data.0.terminalId'), $info->json('data.0.status')]);
        $this->assertContains($terminal, array_column($api('/emr-api/catalog/info/vfm')->json('data'), 'terminalId'));
        $this->assertFalse($api('/emr-api/catalog/info/vfm/EM000000000000')->json('success'));
    }

    public function test_mxik_information_and_history(): void
    {
        $directory = app(EmulatorDirectory::class);
        $directory->addMxik('10202001001000000', 'Osh', ['1495342']);
        $directory->changeMxik('10202001001000009', '10202001001000000');
        $info = fn (string $code) => Http::get(self::TASNIF . '/integration-mxik/get/information', ['mxikCode' => $code]);

        $this->assertSame(1495342, $info('10202001001000000')->json('data.0.packages.0.code'));
        $this->assertSame([], $info('00000000000000000')->json('data'));
        $this->assertSame('10202001001000000', Http::get(self::TASNIF . '/integratiom-mxik/get/history/10202001001000009')->json('data.mxikCode'));
        $this->assertFalse(Http::get(self::TASNIF . '/integration-mxik/get/history/00000000000000000')->json('success'));
    }
}
