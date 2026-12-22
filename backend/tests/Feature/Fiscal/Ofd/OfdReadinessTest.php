<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalSettings;
use App\Domain\Fiscal\Ofd\OfdReadiness;
use App\Models\Store;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Wave F step C2: a store's readiness for RIZQIM's marketplace receipts — the komitent registration (stored, renewed
 * nightly, the gate the route decision reads), the VAT payer status and the MXIK codes (warnings) — and the
 * platform's. A store that is not ready only keeps the payment provider's receipt: nothing here refuses anything.
 */
class OfdReadinessTest extends TestCase
{
    use OfdOpsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdOps();
    }

    private function readiness(): OfdReadiness
    {
        return app(OfdReadiness::class);
    }

    private function fresh(?Store $store = null): Store
    {
        return Store::findOrFail(($store ?? $this->store)->id);
    }

    public function test_store_ready_reads_the_switch_the_tin_and_the_last_komitent_check(): void
    {
        // Switched on by the team, never checked (no helper API credentials yet): ready
        $this->assertTrue(OfdReadiness::storeReady($this->store));
        // Callable on an instance too
        $this->assertTrue($this->readiness()->storeReady($this->store));

        foreach ([
            [['enabled' => true, 'komitent_status' => 'registered'], self::STORE_TIN, true],
            [['enabled' => true, 'komitent_status' => 'manual'], self::STORE_TIN, true],
            [['enabled' => true, 'komitent_status' => 'missing'], self::STORE_TIN, false],
            [['enabled' => false, 'komitent_status' => 'registered'], self::STORE_TIN, false],
            [['komitent_status' => 'registered'], self::STORE_TIN, false],
            [['enabled' => true], null, false],
            [['enabled' => true], '12345', false],
            [['enabled' => true], '30123456789012', true],
            [['enabled' => 'true', 'komitent_status' => 'something-else'], self::STORE_TIN, true],
        ] as [$marketplace, $tin, $ready]) {
            $this->assertSame($ready, OfdReadiness::storeReady($this->switchOn($this->store, $tin, 'vat', $marketplace)), json_encode([$marketplace, $tin]));
        }

        // No settings at all, and settings as a raw JSON string
        $this->store->forceFill(['fiscal_settings' => null])->save();
        $this->assertFalse(OfdReadiness::storeReady($this->store));
        $raw = (new Store)->forceFill(['tin' => self::STORE_TIN])->setRawAttributes(['tin' => self::STORE_TIN, 'fiscal_settings' => '{"ofd_marketplace":{"enabled":true}}']);
        $this->assertTrue(OfdReadiness::storeReady($raw));
    }

    public function test_the_komitent_check_stores_what_the_tax_committee_says(): void
    {
        $this->directory->addCommitent(self::COMMISSIONER_TIN, self::STORE_TIN, '2026-01-01', '2031-12-31');
        $updatedAt = $this->fresh()->updated_at;
        $this->travel(5)->minutes();

        $this->assertSame('registered', $this->readiness()->checkKomitent($this->store));

        $state = OfdReadiness::state($this->fresh());
        $this->assertSame(['enabled' => true, 'komitent_status' => 'registered'], ['enabled' => $state['enabled'], 'komitent_status' => $state['komitent_status']]);
        $this->assertNotNull($state['komitent_checked_at']);
        $this->assertStringContainsString('2031-12-31', (string) $state['komitent_detail']);
        $this->assertTrue(OfdReadiness::storeReady($this->fresh()));
        // The caller's own instance sees it too, and nothing else of the store moved
        $this->assertSame('registered', OfdReadiness::state($this->store)['komitent_status']);
        $this->assertFalse($this->store->isDirty());
        $this->assertTrue($updatedAt->equalTo($this->fresh()->updated_at), 'not an edit of the store');
        // The owner's own settings are as they were
        $this->assertEquals(['enabled' => true, 'driver' => 'sandbox'], array_intersect_key($this->fresh()->fiscal_settings, ['enabled' => 1, 'driver' => 1]));
    }

    public function test_a_store_that_is_not_a_komitent_is_marked_missing_and_goes_back_to_the_provider_route(): void
    {
        // Not listed at all
        $this->assertSame('missing', $this->readiness()->checkKomitent($this->store));
        $this->assertFalse(OfdReadiness::storeReady($this->fresh()));
        $this->assertStringContainsString('my.soliq.uz', (string) OfdReadiness::state($this->fresh())['komitent_detail']);

        // Listed, but the contract is over; then deleted; then no TIN on the store
        $other = $this->switchOn($this->foreignStore, '301111111');
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '301111111', '2020-01-01', '2021-12-31');
        $this->assertSame('missing', $this->readiness()->checkKomitent($other));

        $third = $this->switchOn($this->makeStore('Third'), '302222222');
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '302222222', '2020-01-01', '2035-12-31', '2026-03-11');
        $this->assertSame('missing', $this->readiness()->checkKomitent($third));
        $this->assertStringContainsString('kuchda emas', (string) OfdReadiness::state($third)['komitent_detail']);

        $fourth = $this->switchOn($this->makeStore('Fourth'), null);
        $this->assertSame('missing', $this->readiness()->checkKomitent($fourth));

        // A sole proprietor is listed by PINFL; an older row that ended does not hide the one in force
        $fifth = $this->switchOn($this->makeStore('Fifth'), '30123456789012');
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '30123456789012', '2019-01-01', '2020-12-31');
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '30123456789012', '2024-01-01', '2034-12-31');
        $this->assertSame('registered', $this->readiness()->checkKomitent($fifth));
    }

    public function test_an_api_that_cannot_be_asked_changes_nothing(): void
    {
        $this->switchOn($this->store, self::STORE_TIN, 'vat', ['enabled' => true, 'komitent_status' => 'registered', 'komitent_checked_at' => '2026-12-01T00:00:00+05:00']);
        config(['fiscal.ofd_marketplace.environment' => 'test']);

        $error = null;
        $this->assertSame('registered', $this->readiness()->checkKomitent($this->store, null, $error));
        $this->assertStringContainsString('OFD_TXKM_LOGIN', (string) $error);
        $this->assertSame('2026-12-01T00:00:00+05:00', OfdReadiness::state($this->fresh())['komitent_checked_at']);
        $this->assertTrue(OfdReadiness::storeReady($this->fresh()));

        // The nightly run: nothing asked, nothing written, not a failure
        $result = $this->readiness()->checkAllKomitents();
        $this->assertSame([false, 0], [$result['asked'], $result['checked']]);
        $this->artisan('ofd:komitent-check')->expectsOutputToContain('tekshirilmadi')->assertSuccessful();
        $this->assertSame('registered', OfdReadiness::state($this->fresh())['komitent_status']);
    }

    public function test_the_team_can_confirm_by_hand_until_the_api_answers(): void
    {
        $this->switchOn($this->store, self::STORE_TIN, 'vat', []);
        $this->assertFalse(OfdReadiness::storeReady($this->store));

        $this->readiness()->confirmKomitent($this->store, true);
        $this->readiness()->setEnabled($this->store, true);
        $this->assertSame(['enabled' => true, 'komitent_status' => 'manual'], array_intersect_key(OfdReadiness::state($this->fresh()), ['enabled' => 1, 'komitent_status' => 1]));
        $this->assertTrue(OfdReadiness::storeReady($this->fresh()));

        // The owner saves their fiscal settings: the team's keys stay
        $this->fresh()->forceFill(['fiscal_settings' => FiscalSettings::validatedUpdate(['fiscal_settings' => ['enabled' => true, 'charges' => ['delivery' => ['mxik' => '10202002001000005']]]], $this->fresh())['fiscal_settings']])->save();
        $this->assertTrue(OfdReadiness::storeReady($this->fresh()));
        $this->assertSame('10202002001000005', FiscalSettings::of($this->fresh())->charge('delivery')['mxik']);

        // An empty list is no answer: the hand-made confirmation stays
        $error = null;
        $this->assertSame('manual', $this->readiness()->checkKomitent($this->fresh(), null, $error));
        $this->assertSame(OfdReadiness::EMPTY_LIST_TEXT, $error);
        $this->assertTrue(OfdReadiness::storeReady($this->fresh()));

        // The tax committee's answer (a list that names others, not this store) replaces the hand-made one
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '309999999');
        $this->assertSame('missing', $this->readiness()->checkKomitent($this->fresh()));
        $this->assertFalse(OfdReadiness::storeReady($this->fresh()));

        $this->readiness()->setEnabled($this->store, false);
        $this->assertFalse(OfdReadiness::state($this->fresh())['enabled']);
        $this->assertSame('missing', OfdReadiness::state($this->fresh())['komitent_status'], 'the switch does not touch the state');
    }

    public function test_the_nightly_check_renews_every_store_of_the_rollout_and_names_the_ones_that_dropped_out(): void
    {
        $this->switchOn($this->store, self::STORE_TIN, 'vat', ['enabled' => true, 'komitent_status' => 'registered']);
        $dropped = $this->switchOn($this->foreignStore, '301111111', 'vat', ['enabled' => true, 'komitent_status' => 'registered']);
        $candidate = $this->switchOn($this->makeStore('Candidate'), '302222222', 'vat', ['enabled' => false]);
        $outside = $this->makeStore('Not in the rollout');
        $outside->forceFill(['tin' => '303333333', 'fiscal_settings' => ['enabled' => true, 'driver' => 'sandbox']])->save();
        $this->directory->addCommitent(self::COMMISSIONER_TIN, self::STORE_TIN);
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '302222222');
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '303333333');

        $this->artisan('ofd:komitent-check')
            ->expectsOutputToContain("3 ta ovqatxona tekshirildi: 2 tasi ro'yxatda, 1 tasi yo'q")
            ->expectsOutputToContain("#{$dropped->id}")
            ->assertSuccessful();

        $this->assertTrue(OfdReadiness::storeReady($this->fresh()));
        $this->assertFalse(OfdReadiness::storeReady($this->fresh($dropped)), 'new orders of the dropped store take the provider receipt');
        $this->assertSame('registered', OfdReadiness::state($this->fresh($candidate))['komitent_status']);
        $this->assertFalse(OfdReadiness::storeReady($this->fresh($candidate)), 'checked, but not switched on');
        $this->assertArrayNotHasKey('ofd_marketplace', $this->fresh($outside)->fiscal_settings, 'a store outside the rollout is not written');
        $this->assertSame([['id' => $dropped->id, 'name' => $dropped->name]], $this->readiness()->droppedStores());
        // One question to the tax committee for all stores
        $this->assertCount(1, array_filter($this->askedUrls(), fn (string $url) => str_contains($url, '/commitent/list/')));

        // Back on the list: ready again the next night
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '301111111');
        $this->artisan('ofd:komitent-check')->assertSuccessful();
        $this->assertTrue(OfdReadiness::storeReady($this->fresh($dropped)));
        $this->assertSame([], $this->readiness()->droppedStores());
    }

    public function test_an_empty_list_while_stores_are_registered_is_not_an_answer(): void
    {
        $this->switchOn($this->store, self::STORE_TIN, 'vat', ['enabled' => true, 'komitent_status' => 'registered', 'komitent_checked_at' => '2026-12-01T00:00:00+05:00']);
        $manual = $this->switchOn($this->foreignStore, '301111111', 'vat', ['enabled' => true, 'komitent_status' => 'manual']);
        $never = $this->switchOn($this->makeStore('Never checked'), '302222222', 'vat', ['enabled' => true]);
        // The directory has no komitent of RIZQIM at all: HTTP 200, success, an empty list

        $result = $this->readiness()->checkAllKomitents();

        $this->assertSame([false, 0, [], OfdReadiness::EMPTY_LIST_TEXT], [$result['asked'], $result['checked'], $result['dropped'], $result['error']]);
        $this->assertCount(1, array_filter($this->askedUrls(), fn (string $url) => str_contains($url, '/commitent/list/')), 'the list was asked for');
        $this->artisan('ofd:komitent-check')->expectsOutputToContain('tekshirilmadi')->assertSuccessful();
        $this->assertSame(['registered', '2026-12-01T00:00:00+05:00'], [OfdReadiness::state($this->fresh())['komitent_status'], OfdReadiness::state($this->fresh())['komitent_checked_at']]);
        $this->assertSame('manual', OfdReadiness::state($this->fresh($manual))['komitent_status']);
        $this->assertNull(OfdReadiness::state($this->fresh($never))['komitent_status']);
        $this->assertTrue(OfdReadiness::storeReady($this->fresh()));
        $this->assertSame([], $this->readiness()->droppedStores());

        // One store checked alone (the admin's "check" button): the same
        $error = null;
        $this->assertSame('registered', $this->readiness()->checkKomitent($this->fresh(), null, $error));
        $this->assertSame(OfdReadiness::EMPTY_LIST_TEXT, $error);

        // A list that names somebody is an answer: the stores that are not on it drop out
        $this->directory->addCommitent(self::COMMISSIONER_TIN, '301111111');
        $result = $this->readiness()->checkAllKomitents();
        $this->assertSame([true, 3, [$this->store->id, $never->id]], [$result['asked'], $result['checked'], $result['dropped']]);
        $this->assertSame('registered', OfdReadiness::state($this->fresh($manual))['komitent_status']);
    }

    public function test_the_nightly_check_is_quiet_while_the_master_switch_is_off(): void
    {
        config(['fiscal.ofd_marketplace.enabled' => false]);

        $this->artisan('ofd:komitent-check')->expectsOutputToContain("o'chiq")->assertSuccessful();
        $this->assertSame([], $this->askedUrls());
        $this->assertNull(OfdReadiness::state($this->fresh())['komitent_status']);

        $this->artisan('ofd:komitent-check', ['--force' => true])->assertSuccessful();
        $this->assertSame('missing', OfdReadiness::state($this->fresh())['komitent_status']);
    }

    public function test_the_vat_payer_status_is_compared_with_the_tax_regime(): void
    {
        $this->directory->setVatPayer(self::STORE_TIN, true);
        $this->assertSame(['status' => 'ok', 'payer' => true, 'tax_regime' => 'vat', 'detail' => null], $this->readiness()->vatCheck($this->store));
        $this->assertSame('ok', $this->readiness()->vatCheck($this->switchOn($this->store, self::STORE_TIN, 'vat_simplified'))['status']);

        $turnover = $this->readiness()->vatCheck($this->switchOn($this->store, self::STORE_TIN, 'turnover'));
        $this->assertSame(['warning', true], [$turnover['status'], $turnover['payer']]);
        $this->assertStringContainsString("QQS to'lovchi", (string) $turnover['detail']);

        $this->directory->setVatPayer(self::STORE_TIN, false);
        $this->assertSame('ok', $this->readiness()->vatCheck($this->store)['status']);
        $this->assertSame('warning', $this->readiness()->vatCheck($this->switchOn($this->store, self::STORE_TIN, 'vat'))['status']);

        $this->assertSame('not_checked', $this->readiness()->vatCheck($this->switchOn($this->store, null))['status']);
        config(['fiscal.ofd_marketplace.environment' => 'test']);
        $this->assertSame(['not_checked', null], array_values(array_intersect_key($this->readiness()->vatCheck($this->switchOn($this->store)), ['status' => 1, 'payer' => 1])));
    }

    public function test_the_mxik_codes_of_the_menu_and_the_charges_are_checked_against_the_catalogue(): void
    {
        $this->directory->addMxik(self::DISH_MXIK, 'Osh', [(int) self::DISH_PACKAGE]);
        // The charges that have a code by default (deposit, credit, booking fee) have no package code: the receipt
        // mapper refuses such a line, so the store is told before its first advance receipt
        $this->directory->addMxik('10202002004000001', 'Depozit', [11]);
        $this->directory->addMxik('10202002003000002', 'Bron', [12]);
        $defaults = $this->readiness()->mxikCheck($this->store);
        $this->assertSame(['warning', 3], [$defaults['status'], $defaults['checked']]);
        $this->assertSame([['package_missing', ['deposit', 'credit']], ['package_missing', ['booking_fee']]], array_map(fn (array $p) => [$p['problem'], $p['charges']], $defaults['problems']));

        $settings = $this->store->fiscal_settings;
        $settings['charges'] = ['deposit' => ['package_code' => '11'], 'credit' => ['package_code' => '11'], 'booking_fee' => ['package_code' => '12']];
        $this->store->forceFill(['fiscal_settings' => $settings])->save();
        $this->assertSame(['status' => 'ok', 'detail' => null, 'checked' => 3, 'problems' => []], $this->readiness()->mxikCheck($this->store));

        $unknown = $this->dish('Noma\'lum taom', '10202001001000777', '1');
        $wrongPackage = $this->dish('Boshqa qadoq', self::DISH_MXIK, '999');
        $noPackage = $this->dish('Qadoqsiz', self::DISH_MXIK, null);
        $replaced = $this->dish('Eski kod', '10202001001000008', '5');
        $this->dish('Kodsiz taom', null, null);
        $this->directory->addMxik('10202001001000009', 'Yangi kod', [5]);
        $this->directory->changeMxik('10202001001000008', '10202001001000009');
        $settings = $this->store->fiscal_settings;
        $settings['charges']['delivery'] = ['mxik' => '10202002001000555', 'package_code' => '7'];
        $this->store->forceFill(['fiscal_settings' => $settings])->save();

        $check = $this->readiness()->mxikCheck($this->store);

        $this->assertSame('warning', $check['status']);
        $found = [];
        foreach ($check['problems'] as $problem) {
            $found[$problem['mxik'] . '/' . ($problem['package_code'] ?? '-')] = [$problem['problem'], array_column($problem['products'], 'id'), $problem['charges'], $problem['replacement']];
        }
        ksort($found);
        $this->assertSame([
            '10202001001000001/-' => ['package_missing', [$noPackage->id], [], null],
            '10202001001000001/999' => ['package_mismatch', [$wrongPackage->id], [], null],
            '10202001001000008/5' => ['replaced', [$replaced->id], [], '10202001001000009'],
            '10202001001000777/1' => ['unknown', [$unknown->id], [], null],
            '10202002001000555/7' => ['unknown', [], ['delivery'], null],
        ], $found);

        // The catalogue's answers are reused: a second look asks nothing new
        $asked = count($this->askedUrls());
        $this->readiness()->mxikCheck($this->store);
        $this->assertCount($asked, $this->askedUrls());
    }

    public function test_a_catalogue_that_does_not_answer_leaves_the_mxik_check_not_checked(): void
    {
        config(['fiscal.ofd_marketplace.environment' => 'test', 'fiscal.ofd_marketplace.tasnif_url' => 'https://tasnif.down.test/api']);
        Http::fake(['tasnif.down.test/*' => Http::response('', 503)]);

        $check = $this->readiness()->mxikCheck($this->store);

        $this->assertSame(['not_checked', []], [$check['status'], $check['problems']]);
        $this->assertStringContainsString('503', (string) $check['detail']);
    }

    public function test_the_report_for_a_screen(): void
    {
        $this->directory->addCommitent(self::COMMISSIONER_TIN, self::STORE_TIN);
        $this->directory->setVatPayer(self::STORE_TIN, true);
        $this->directory->addMxik(self::DISH_MXIK, 'Osh', [(int) self::DISH_PACKAGE]);

        // Stored state only: nothing is asked
        $stored = $this->readiness()->report($this->store);
        $this->assertSame([], $this->askedUrls());
        $this->assertSame([$this->store->id, true, true, self::COMMISSIONER_TIN, self::STORE_TIN], [$stored['store_id'], $stored['enabled'], $stored['ready'], $stored['commissioner_tin'], $stored['komitent_id']]);
        $this->assertSame(['status' => null, 'checked_at' => null, 'detail' => null], $stored['komitent']);
        $this->assertSame(['not_checked', 'not_checked'], [$stored['vat']['status'], $stored['mxik']['status']]);

        $live = $this->readiness()->report($this->store, live: true);
        $this->assertSame(['registered', 'ok', 'warning'], [$live['komitent']['status'], $live['vat']['status'], $live['mxik']['status']]);
        $this->assertSame('registered', OfdReadiness::state($this->fresh())['komitent_status']);

        $this->artisan('ofd:komitent-check', ['--store' => $this->store->id])
            ->expectsOutputToContain('Komitent: registered')
            ->expectsOutputToContain('QQS: ok')
            ->assertSuccessful();
        $this->artisan('ofd:komitent-check', ['--store' => '999999'])->assertFailed();
    }

    public function test_platform_problems_name_what_is_missing(): void
    {
        $this->assertSame(['terminal_missing'], array_keys($this->readiness()->platformProblems()));
        $this->assertFalse($this->readiness()->platformReady());

        $standby = $this->installTerminal(activate: false);
        $this->assertSame(['terminal_missing'], array_keys($this->readiness()->platformProblems()), 'a standby VFM is not an active one');

        $terminal = app(\App\Domain\Fiscal\Ofd\OfdTerminals::class)->activate($standby->terminal_id);
        $this->assertSame([], $this->readiness()->platformProblems());
        $this->assertTrue($this->readiness()->platformReady());

        config(['fiscal.ofd_marketplace.enabled' => false]);
        $this->assertFalse($this->readiness()->platformReady(), 'the master switch is off');
        config(['fiscal.ofd_marketplace.enabled' => true]);

        // The key file is gone, or is another key
        rename($this->keyFile($terminal->key_name), $this->keyFile('moved'));
        $problems = $this->readiness()->platformProblems();
        $this->assertSame(['key_mismatch'], array_keys($problems));
        $this->assertStringContainsString($terminal->key_name . '.key', $problems['key_mismatch']);
        file_put_contents($this->keyFile($terminal->key_name), $this->pki->issue()['key']);
        $this->assertSame(['key_mismatch'], array_keys($this->readiness()->platformProblems()));
        rename($this->keyFile('moved'), $this->keyFile($terminal->key_name));
        $this->assertSame([], $this->readiness()->platformProblems());

        $terminal->forceFill(['not_after' => now()->subMinute()])->save();
        $this->assertSame(['certificate_expired'], array_keys($this->readiness()->platformProblems()));
        $terminal->forceFill(['not_after' => now()->addYear(), 'not_before' => now()->addDay()])->save();
        $this->assertSame(['certificate_not_yet_valid'], array_keys($this->readiness()->platformProblems()));
        $terminal->forceFill(['not_before' => now()->subDay()])->save();

        // Another environment has no VFM and, for production, no address until it is configured
        config(['fiscal.ofd_marketplace.environment' => 'production', 'fiscal.ofd_marketplace.base_url' => null]);
        $this->assertSame(['terminal_missing', 'base_url_missing'], array_keys($this->readiness()->platformProblems()));
        // A signed receipt never travels in the clear: an http:// address of the real OFD is no address
        config(['fiscal.ofd_marketplace.base_url' => 'http://ofd.example.test']);
        $this->assertStringContainsString('https://', $this->readiness()->platformProblems()['base_url_missing']);
        config(['fiscal.ofd_marketplace.base_url' => 'https://ofd.example.test']);
        $this->assertSame(['terminal_missing'], array_keys($this->readiness()->platformProblems()));
    }

    public function test_the_komitent_check_is_scheduled_nightly_in_tashkent_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'ofd:komitent-check'));

        $this->assertNotNull($event, 'ofd:komitent-check is scheduled');
        $this->assertSame('40 3 * * *', $event->expression);
        $this->assertSame('Asia/Tashkent', (string) $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertArrayHasKey('ofd:komitent-check', Artisan::all());
    }
}
