<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\Emulator\EmulatorDirectory;
use App\Domain\Fiscal\Ofd\OfdCatalogClient;
use App\Domain\Fiscal\Ofd\OfdCatalogException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Wave F step C2: the helper APIs (technical instruction v6.5, sections 7-10) through the emulator: komitents, VAT
 * payer status, VFM state, MXIK codes; where the client asks in the emulator environment; what it does without
 * credentials and when the API does not answer.
 */
class OfdCatalogClientTest extends TestCase
{
    use OfdOpsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdOps();
    }

    private function client(): OfdCatalogClient
    {
        return app(OfdCatalogClient::class);
    }

    public function test_the_emulator_environment_asks_the_emulator_under_the_ofd_address(): void
    {
        // Whatever the real addresses are configured to
        config(['fiscal.ofd_marketplace.txkm.url' => 'https://txkm.soliq.uz/api/txkm-api', 'fiscal.ofd_marketplace.tasnif_url' => 'https://tasnif.soliq.uz/api/cl-api']);

        $this->assertSame(self::OFD_URL . '/api/txkm-api', $this->client()->txkmUrl());
        $this->assertSame(self::OFD_URL . '/api/cl-api', $this->client()->tasnifUrl());
        $this->assertTrue($this->client()->configured(), 'the emulator needs no login');

        $this->client()->isVatPayer(self::STORE_TIN);
        $this->client()->mxik(self::DISH_MXIK);

        $this->assertSame([
            'POST ' . self::OFD_URL . '/api/txkm-api/auth/login',
            'GET ' . self::OFD_URL . '/api/txkm-api/emr-api/catalog/check/is-vat/' . self::STORE_TIN,
            'GET ' . self::OFD_URL . '/api/cl-api/integration-mxik/get/information?mxikCode=' . self::DISH_MXIK,
        ], $this->askedUrls());
    }

    public function test_komitents_are_listed_with_their_dates_and_covers_reads_them(): void
    {
        $this->directory->addCommitent(self::COMMISSIONER_TIN, self::STORE_TIN, '2026-01-01', '2030-12-31');
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '30123456789012', '2020-01-01', '2021-12-31');
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '301111111', '2020-01-01', '2035-12-31', '2026-03-11');
        $this->directory->addCommitent('399999999', '302222222');

        $rows = $this->client()->commitents();

        $this->assertSame([self::STORE_TIN, null, '301111111'], array_column($rows, 'tin'));
        $this->assertSame([null, '30123456789012', null], array_column($rows, 'pinfl'));
        $this->assertSame('2026-01-01 00:00:00', $rows[0]['begins_at']->format('Y-m-d H:i:s'));
        $this->assertSame('Asia/Tashkent', $rows[0]['begins_at']->getTimezone()->getName());
        $this->assertTrue(OfdCatalogClient::covers($rows[0]));
        $this->assertFalse(OfdCatalogClient::covers($rows[0], new \DateTimeImmutable('2025-12-31 23:00:00', new \DateTimeZone('Asia/Tashkent'))), 'before the contract');
        $this->assertTrue(OfdCatalogClient::covers($rows[0], new \DateTimeImmutable('2030-12-31 18:00:00', new \DateTimeZone('Asia/Tashkent'))), 'the last day counts');
        $this->assertFalse(OfdCatalogClient::covers($rows[1]), 'the contract is over');
        $this->assertFalse(OfdCatalogClient::covers($rows[2]), 'the row was deleted');

        // Another commission agent's list
        $this->assertSame(['302222222'], array_column($this->client()->commitents('399999999'), 'tin'));
        $this->assertSame([], $this->client()->commitents('388888888'));
    }

    public function test_without_the_platform_tin_the_komitent_list_is_not_asked(): void
    {
        config(['fiscal.ofd_marketplace.txkm.commissioner_tin' => '']);

        $this->assertNull($this->client()->commissionerTin());
        try {
            $this->client()->commitents();
            $this->fail('expected a refusal');
        } catch (OfdCatalogException $e) {
            $this->assertStringContainsString('OFD_COMMISSIONER_TIN', $e->getMessage());
        }
        $this->assertSame([], $this->askedUrls());
    }

    public function test_vat_payer_status(): void
    {
        $this->directory->setVatPayer(self::STORE_TIN, true);

        $this->assertTrue($this->client()->isVatPayer(self::STORE_TIN));
        $this->assertFalse($this->client()->isVatPayer('301111111'));

        $this->expectException(OfdCatalogException::class);
        $this->client()->isVatPayer('12');
    }

    public function test_the_state_of_a_vfm(): void
    {
        $terminal = $this->installTerminal();

        $info = $this->client()->terminalInfo($terminal->terminal_id);
        $this->assertSame($terminal->terminal_id, $info['terminal_id']);
        $this->assertSame(0, $info['status']);
        $this->assertSame($terminal->not_after->timestamp, $info['expires_at']->timestamp);

        $this->assertNull($this->client()->terminalInfo('EZ999999999999'));
    }

    public function test_the_test_environment_asks_the_test_vfm_path_with_the_login_the_ofd_gave(): void
    {
        $terminal = $this->installTerminal();
        config([
            'fiscal.ofd_marketplace.environment' => 'test',
            'fiscal.ofd_marketplace.txkm.url' => 'https://txkm.soliq.uz/api/txkm-api/',
            'fiscal.ofd_marketplace.txkm.login' => 'rizqim-login',
            'fiscal.ofd_marketplace.txkm.password' => 'not-a-real-password',
        ]);

        $this->assertSame($terminal->terminal_id, $this->client()->terminalInfo($terminal->terminal_id)['terminal_id']);

        $recorded = Http::recorded();
        /** @var Request $login */
        $login = $recorded[0][0];
        $this->assertSame('https://txkm.soliq.uz/api/txkm-api/auth/login', $login->url());
        $this->assertSame(['username' => 'rizqim-login', 'password' => 'not-a-real-password'], $login->data());
        /** @var Request $asked */
        $asked = $recorded[1][0];
        $this->assertSame("https://txkm.soliq.uz/api/txkm-api/emr-api/catalog/info/vfm/test/{$terminal->terminal_id}", $asked->url());
        $this->assertSame(['Bearer ' . EmulatorDirectory::TOKEN], $asked->header('Authorization'));
    }

    public function test_the_token_is_reused_and_asked_again_when_it_is_refused(): void
    {
        $this->client()->isVatPayer(self::STORE_TIN);
        $this->client()->isVatPayer(self::STORE_TIN);
        $this->assertCount(1, array_filter($this->askedUrls(), fn (string $url) => str_ends_with($url, '/auth/login')), 'one login for two questions');

        // The stored token is no longer accepted: one new login, the question is asked again
        Cache::put('ofd:txkm:token:' . sha1(self::OFD_URL . '/api/txkm-api'), 'stale-token', 600);
        $this->assertFalse($this->client()->isVatPayer(self::STORE_TIN));
        $this->assertCount(2, array_filter($this->askedUrls(), fn (string $url) => str_ends_with($url, '/auth/login')));
    }

    public function test_without_credentials_the_real_api_is_not_asked(): void
    {
        config(['fiscal.ofd_marketplace.environment' => 'test']);

        $this->assertFalse($this->client()->configured());
        try {
            $this->client()->isVatPayer(self::STORE_TIN);
            $this->fail('expected a refusal');
        } catch (OfdCatalogException $e) {
            $this->assertStringContainsString('OFD_TXKM_LOGIN', $e->getMessage());
        }
        $this->assertSame([], $this->askedUrls());
    }

    public function test_mxik_codes_packages_and_replaced_codes(): void
    {
        $this->directory->addMxik(self::DISH_MXIK, 'Osh', [1503985, 1503986]);
        $this->directory->addMxik('10202001001000009', 'Yangi kod');
        $this->directory->changeMxik('10202001001000008', '10202001001000009');

        $this->assertSame(['mxik' => self::DISH_MXIK, 'name' => 'Osh', 'packages' => ['1503985', '1503986']], $this->client()->mxik(self::DISH_MXIK));
        $this->assertNull($this->client()->mxik('10202001001000777'), 'the catalogue has no such code');
        $this->assertNull($this->client()->mxik('123'), 'not a code at all: not asked');

        $this->assertSame(self::DISH_MXIK, $this->client()->currentMxik(self::DISH_MXIK));
        $this->assertSame('10202001001000009', $this->client()->currentMxik('10202001001000008'));
        $this->assertNull($this->client()->currentMxik('10202001001000777'));
    }

    public function test_an_api_that_does_not_answer_is_an_exception_without_the_address_or_the_password(): void
    {
        config([
            'fiscal.ofd_marketplace.environment' => 'test',
            'fiscal.ofd_marketplace.txkm.url' => 'https://txkm.down.test/api',
            'fiscal.ofd_marketplace.tasnif_url' => 'https://tasnif.down.test/api',
            'fiscal.ofd_marketplace.txkm.login' => 'rizqim-login',
            'fiscal.ofd_marketplace.txkm.password' => 'not-a-real-password',
        ]);
        Http::fake([
            'txkm.down.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: timed out for https://txkm.down.test with not-a-real-password'),
            'tasnif.down.test/*' => Http::response('<html>502</html>', 502),
        ]);

        foreach ([fn () => $this->client()->commitents(), fn () => $this->client()->isVatPayer(self::STORE_TIN), fn () => $this->client()->mxik(self::DISH_MXIK), fn () => $this->client()->currentMxik(self::DISH_MXIK)] as $ask) {
            try {
                $ask();
                $this->fail('expected OfdCatalogException');
            } catch (OfdCatalogException $e) {
                $this->assertStringNotContainsString('not-a-real-password', $e->getMessage());
                $this->assertStringNotContainsString('down.test', $e->getMessage());
                // Nothing is chained either: whoever logs the exception with its causes gets no address and no secret
                $this->assertNull($e->getPrevious());
                $this->assertStringNotContainsString('not-a-real-password', (string) $e);
            }
        }
    }

    public function test_outside_the_emulator_the_helper_api_is_asked_over_https_only(): void
    {
        config([
            'fiscal.ofd_marketplace.environment' => 'test',
            'fiscal.ofd_marketplace.txkm.url' => 'http://txkm.plain.test/api',
            'fiscal.ofd_marketplace.tasnif_url' => 'http://tasnif.plain.test/api',
            'fiscal.ofd_marketplace.txkm.login' => 'rizqim-login',
            'fiscal.ofd_marketplace.txkm.password' => 'not-a-real-password',
        ]);
        Http::fake(['*' => Http::response(['success' => true, 'data' => [], 'access_token' => 'abc'])]);

        $this->assertSame([null, null], [$this->client()->txkmUrl(), $this->client()->tasnifUrl()]);
        $this->assertCount(2, $this->client()->urlProblems());
        foreach ([fn () => $this->client()->commitents(), fn () => $this->client()->isVatPayer(self::STORE_TIN), fn () => $this->client()->mxik(self::DISH_MXIK), fn () => $this->client()->currentMxik(self::DISH_MXIK)] as $ask) {
            try {
                $ask();
                $this->fail('expected OfdCatalogException');
            } catch (OfdCatalogException $e) {
                $this->assertStringContainsString('https://', $e->getMessage());
            }
        }
        // Nothing left the server: no login, no token, no TIN
        Http::assertNothingSent();

        config(['fiscal.ofd_marketplace.txkm.url' => 'HTTPS://txkm.soliq.uz/api/txkm-api', 'fiscal.ofd_marketplace.tasnif_url' => 'https://tasnif.soliq.uz/api/cl-api']);
        $this->assertSame([], $this->client()->urlProblems());
        $this->assertSame('HTTPS://txkm.soliq.uz/api/txkm-api', $this->client()->txkmUrl());
        // The emulator's own routes are whatever the application's address is
        config(['fiscal.ofd_marketplace.environment' => 'emulator', 'fiscal.ofd_marketplace.txkm.url' => 'http://txkm.plain.test/api']);
        $this->assertSame([], $this->client()->urlProblems());
        $this->assertNotNull($this->client()->txkmUrl());
    }

    public function test_an_answer_of_another_shape_is_not_taken_for_a_result(): void
    {
        config([
            'fiscal.ofd_marketplace.environment' => 'test',
            'fiscal.ofd_marketplace.txkm.url' => 'https://txkm.odd.test/api',
            'fiscal.ofd_marketplace.txkm.login' => 'rizqim-login',
            'fiscal.ofd_marketplace.txkm.password' => 'not-a-real-password',
        ]);
        Http::fake([
            'txkm.odd.test/api/auth/login' => Http::response(['data' => ['access_token' => 'abc']]),
            'txkm.odd.test/api/emr-api/catalog/commitent/*' => Http::response(['success' => false, 'reason' => 'Ruxsat yo\'q']),
            // The document's own wording: "data": {true}
            'txkm.odd.test/api/emr-api/catalog/check/is-vat/301111111' => Http::response(['success' => true, 'data' => [true]]),
            'txkm.odd.test/api/emr-api/catalog/check/is-vat/*' => Http::response(['success' => true, 'data' => ['payer' => 'maybe']]),
        ]);

        try {
            $this->client()->commitents();
            $this->fail('expected OfdCatalogException');
        } catch (OfdCatalogException $e) {
            $this->assertStringContainsString("Ruxsat yo'q", $e->getMessage());
        }
        $this->assertTrue($this->client()->isVatPayer('301111111'));
        $this->expectException(OfdCatalogException::class);
        $this->client()->isVatPayer(self::STORE_TIN);
    }
}
