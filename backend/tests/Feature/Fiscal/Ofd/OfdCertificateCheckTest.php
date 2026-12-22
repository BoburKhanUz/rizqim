<?php

namespace Tests\Feature\Fiscal\Ofd;

use App\Domain\Fiscal\Ofd\OfdTerminals;
use App\Models\Alert;
use App\Models\OfdDailyReport;
use App\Models\OfdTerminal;
use App\Services\Admin\Monitoring\AlertEvaluator;
use App\Services\Admin\Monitoring\AlertFinding;
use App\Services\Admin\Monitoring\AlertKind;
use App\Services\Admin\Monitoring\Checks\OfdCertificateCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\MonitoringFixtures;
use Tests\TestCase;

/**
 * Wave F step C2: the alert `ofd_marketplace` (the VFM certificate's expiry: a warning at 30 days, critical at 7 days,
 * once expired, when the OFD refuses the signature, without an active VFM or with a key that does not belong to the
 * certificate; komitents that dropped out and daily reports the OFD did not take: warnings) and the OFD lines of
 * app:check-production.
 */
class OfdCertificateCheckTest extends TestCase
{
    use MonitoringFixtures;
    use OfdOpsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOfdOps();
    }

    /**
     * @return array<string, AlertFinding> by subject
     */
    private function findings(array $rule = []): array
    {
        $found = app(OfdCertificateCheck::class)->findings($this->rule(AlertKind::OFD_MARKETPLACE, $rule));
        $this->assertIsArray($found);

        return collect($found)->keyBy(fn (AlertFinding $finding) => $finding->subjectKey)->all();
    }

    private function expiring(OfdTerminal $terminal, string $in): OfdTerminal
    {
        $terminal->forceFill(['not_after' => now()->add($in)])->save();

        return $terminal;
    }

    public function test_the_kind_is_registered_with_its_thresholds(): void
    {
        $kind = AlertKind::from('ofd_marketplace');

        $this->assertSame(OfdCertificateCheck::class, $kind->check());
        $this->assertSame('critical', $kind->severity());
        $this->assertSame([30, 7], [$kind->defaults()['threshold'], $kind->defaults()['threshold_secondary']]);
        $this->assertNotSame('', $kind->label());
        $this->assertNotSame('', $kind->action());
        $rule = $this->rule($kind);
        $this->assertSame([30.0, 7.0, true], [(float) $rule->threshold, (float) $rule->threshold_secondary, (bool) $rule->enabled]);
    }

    public function test_nothing_is_reported_while_the_master_switch_is_off(): void
    {
        config(['fiscal.ofd_marketplace.enabled' => false]);

        // No VFM at all, a dropped store: still nothing, the feature is off
        $this->switchOn($this->store, self::STORE_TIN, 'vat', ['enabled' => true, 'komitent_status' => 'missing']);
        $this->assertSame([], $this->findings());
    }

    public function test_a_healthy_platform_reports_nothing(): void
    {
        $this->installTerminal();

        $this->assertSame([], $this->findings());
    }

    public function test_the_certificate_expiry_warns_at_thirty_days_and_is_critical_at_seven(): void
    {
        $terminal = $this->installTerminal();

        $this->expiring($terminal, '31 days 1 hour');
        $this->assertSame([], $this->findings());

        $this->expiring($terminal, '30 days 1 hour');
        $warning = $this->findings()['certificate'];
        $this->assertSame('warning', $warning->severity);
        $this->assertStringContainsString("{$terminal->terminal_id} sertifikati 30 kundan keyin tugaydi", $warning->title);
        $this->assertSame([$terminal->terminal_id, 30, 30, 7], [$warning->details['terminal_id'], $warning->details['days_left'], $warning->details['threshold_days'], $warning->details['critical_days']]);
        $this->assertNull($warning->storeId);

        $this->expiring($terminal, '8 days 1 hour');
        $this->assertSame('warning', $this->findings()['certificate']->severity);

        $this->expiring($terminal, '7 days 1 hour');
        $this->assertSame('critical', $this->findings()['certificate']->severity);

        $this->expiring($terminal, '3 hours');
        $soon = $this->findings()['certificate'];
        $this->assertSame(['critical', 0], [$soon->severity, $soon->details['days_left']]);

        // The team's own thresholds
        $this->expiring($terminal, '50 days 1 hour');
        $this->assertSame('warning', $this->findings(['threshold' => 60, 'threshold_secondary' => 14])['certificate']->severity);
        $this->expiring($terminal, '14 days 1 hour');
        $this->assertSame('critical', $this->findings(['threshold' => 60, 'threshold_secondary' => 14])['certificate']->severity);
    }

    public function test_an_expired_certificate_is_critical(): void
    {
        $terminal = $this->expiring($this->installTerminal(), '-2 hours');

        $found = $this->findings();

        $this->assertSame(['certificate'], array_keys($found));
        $this->assertSame('critical', $found['certificate']->severity);
        $this->assertStringContainsString('muddati tugagan', $found['certificate']->title);
        $this->assertStringContainsString($terminal->terminal_id, $found['certificate']->title);
    }

    public function test_a_signature_the_ofd_refused_is_critical_until_it_is_accepted_again(): void
    {
        $terminal = $this->installTerminal();
        app(OfdTerminals::class)->flagSignatureRejected($terminal);

        $found = $this->findings();
        $this->assertSame(['signature'], array_keys($found));
        $this->assertSame('critical', $found['signature']->severity);
        $this->assertSame($terminal->terminal_id, $found['signature']->details['terminal_id']);

        app(OfdTerminals::class)->clearSignatureRejected($terminal->fresh());
        $this->assertSame([], $this->findings());
    }

    public function test_no_active_terminal_and_a_wrong_key_are_critical(): void
    {
        $missing = $this->findings();
        $this->assertSame(['terminal'], array_keys($missing));
        $this->assertSame(['critical', ['terminal_missing']], [$missing['terminal']->severity, $missing['terminal']->details['problems']]);

        $terminal = $this->installTerminal();
        file_put_contents($this->keyFile($terminal->key_name), $this->pki->issue()['key']);
        $wrong = $this->findings();
        $this->assertSame(['key'], array_keys($wrong));
        $this->assertSame('critical', $wrong['key']->severity);

        unlink($this->keyFile($terminal->key_name));
        $this->assertSame(['key'], array_keys($this->findings()));
        // The file is named, the key itself never quoted
        $this->assertStringContainsString($terminal->key_name . '.key', $wrong['key']->title);
        $this->assertStringNotContainsString('PRIVATE KEY', json_encode([$wrong['key']->title, $wrong['key']->details]));
    }

    public function test_dropped_komitents_and_stuck_daily_reports_are_warnings(): void
    {
        $terminal = $this->installTerminal();
        $this->switchOn($this->store, self::STORE_TIN, 'vat', ['enabled' => true, 'komitent_status' => 'missing']);
        // Not switched on: its missing registration is nobody's problem yet
        $this->switchOn($this->foreignStore, '301111111', 'vat', ['enabled' => false, 'komitent_status' => 'missing']);
        OfdDailyReport::create(['terminal_id' => $terminal->terminal_id, 'report_date' => $this->tashkentDate(), 'totals' => ['TotalCount' => 1], 'status' => OfdDailyReport::FAILED, 'attempts' => 3]);
        $this->assertSame(['komitent'], array_keys($this->findings()), 'a report gets six hours of retries first');

        $this->travel(7)->hours();
        $found = $this->findings();

        $this->assertSame(['komitent', 'daily_report'], array_keys($found));
        $this->assertSame(['warning', [['id' => $this->store->id, 'name' => $this->store->name]]], [$found['komitent']->severity, $found['komitent']->details['stores']]);
        $this->assertSame(['warning', 3], [$found['daily_report']->severity, $found['daily_report']->details['reports'][0]['attempts']]);
    }

    public function test_the_evaluator_opens_and_closes_the_alerts(): void
    {
        $terminal = $this->expiring($this->installTerminal(), '20 days');
        $this->onlyRule(AlertKind::OFD_MARKETPLACE);

        app(AlertEvaluator::class)->run();

        $alert = Alert::where('kind', 'ofd_marketplace')->sole();
        $this->assertSame(['warning', 'certificate'], [$alert->severity, $alert->subject_key]);
        $this->assertNull($alert->resolved_at);

        // A new certificate is installed and activated: the alert closes
        $this->installTerminal();
        $this->assertSame('retired', $terminal->fresh()->status);
        app(AlertEvaluator::class)->run();
        $this->assertNotNull($alert->fresh()->resolved_at);
    }

    // ---- app:check-production ----

    private function safeConfig(string $env = 'production'): void
    {
        config(['app.env' => $env, 'app.debug' => false, 'telegram.allow_mock_auth' => false, 'services.telegram.webhook_secret' => 'valid_secret-1',
            'services.telegram.webapp_url' => 'https://rizqim.example/', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
            'services.payme.merchant_id' => 'cashbox', 'services.payme.secret_key' => 'payme-key',
            'services.click.service_id' => 'service', 'services.click.merchant_id' => 'merchant', 'services.click.secret_key' => 'click-key']);
        foreach (\App\Services\Payment\Paylov\PaylovAccount::KEYS as $key) {
            config(["services.paylov.{$key}" => \Illuminate\Support\Str::random(24)]);
        }
    }

    /** A production VFM with its key, the OFD's address and root certificate configured */
    private function productionOfd(): OfdTerminal
    {
        $ca = "{$this->ofdKeyDir}/ofd-root.pem";
        file_put_contents($ca, $this->pki->issue()['certificate']);
        config([
            'fiscal.ofd_marketplace.environment' => 'production',
            'fiscal.ofd_marketplace.base_url' => 'https://ofd.example.test',
            'fiscal.ofd_marketplace.ca_file' => $ca,
        ]);

        // The stand-in for the real OFD's authority: a production VFM is never one of the emulator's
        $this->pki = \Tests\Support\OfdTestPki::standIn();
        $this->pki->fakeHttp();

        return $this->installTerminal(environment: 'production');
    }

    public function test_check_production_asks_nothing_while_the_switch_is_off(): void
    {
        $this->safeConfig();
        config(['fiscal.ofd_marketplace.enabled' => false, 'fiscal.ofd_marketplace.environment' => 'emulator', 'fiscal.ofd_marketplace.base_url' => null]);

        $this->artisan('app:check-production')->doesntExpectOutputToContain('OFD_MARKETPLACE')->assertSuccessful();
    }

    public function test_check_production_passes_with_a_complete_setup(): void
    {
        $this->safeConfig();
        $this->productionOfd();

        $this->artisan('app:check-production')->doesntExpectOutputToContain('OFD_MARKETPLACE')->assertSuccessful();
    }

    public function test_check_production_refuses_the_switch_without_an_active_terminal_or_with_a_wrong_key(): void
    {
        $this->safeConfig();
        $terminal = $this->productionOfd();

        rename($this->keyFile($terminal->key_name), $this->keyFile('elsewhere'));
        $this->artisan('app:check-production')->expectsOutputToContain($terminal->key_name . '.key')->assertFailed();

        file_put_contents($this->keyFile($terminal->key_name), $this->pki->issue()['key']);
        $this->artisan('app:check-production')->expectsOutputToContain('OFD_MARKETPLACE_ENABLED=true')->assertFailed();
        rename($this->keyFile('elsewhere'), $this->keyFile($terminal->key_name));
        $this->artisan('app:check-production')->assertSuccessful();

        $terminal->forceFill(['status' => 'retired'])->save();
        $this->artisan('app:check-production')->expectsOutputToContain('faol VFM')->assertFailed();
    }

    public function test_check_production_requires_the_real_ofd_its_address_and_its_root_certificate_on_production(): void
    {
        $this->safeConfig();
        $this->productionOfd();

        config(['fiscal.ofd_marketplace.base_url' => '']);
        $this->artisan('app:check-production')->expectsOutputToContain('OFD_MARKETPLACE_BASE_URL')->assertFailed();
        config(['fiscal.ofd_marketplace.base_url' => 'http://ofd.example.test']);
        $this->artisan('app:check-production')->expectsOutputToContain('https://')->assertFailed();
        config(['fiscal.ofd_marketplace.base_url' => 'https://ofd.example.test']);

        $ca = config('fiscal.ofd_marketplace.ca_file');
        config(['fiscal.ofd_marketplace.ca_file' => null]);
        $this->artisan('app:check-production')->expectsOutputToContain('OFD_MARKETPLACE_CA_FILE')->assertFailed();
        config(['fiscal.ofd_marketplace.ca_file' => "{$this->ofdKeyDir}/absent.pem"]);
        $this->artisan('app:check-production')->expectsOutputToContain('OFD_MARKETPLACE_CA_FILE')->assertFailed();
        config(['fiscal.ofd_marketplace.ca_file' => $ca]);
        $this->artisan('app:check-production')->assertSuccessful();

        // The tax committee's helper API over plain http: the login and the TINs would travel in the clear
        foreach (['txkm.url' => 'OFD_TXKM_URL', 'tasnif_url' => 'OFD_TASNIF_URL'] as $key => $name) {
            $url = config("fiscal.ofd_marketplace.{$key}");
            config(["fiscal.ofd_marketplace.{$key}" => 'http://helper.example.test/api']);
            $this->artisan('app:check-production')->expectsOutputToContain($name)->assertFailed();
            config(["fiscal.ofd_marketplace.{$key}" => $url]);
        }
        $this->artisan('app:check-production')->assertSuccessful();

        // An emulator VFM that became the active production one (it cannot be installed as such; a row edited by hand)
        $active = app(OfdTerminals::class)->active('production');
        $real = $active->terminal_id;
        $active->forceFill(['terminal_id' => 'EM000000000042'])->save();
        $this->artisan('app:check-production')->expectsOutputToContain('emulyator terminali')->assertFailed();
        $active->forceFill(['terminal_id' => $real])->save();
        $this->artisan('app:check-production')->assertSuccessful();

        // The emulator or the test server behind the switch on production: its receipts are not fiscal
        $this->pki = \Tests\Support\OfdTestPki::make();
        foreach (['emulator', 'test'] as $environment) {
            config(['fiscal.ofd_marketplace.environment' => $environment, 'fiscal.ofd_marketplace.base_url' => 'https://ofd.example.test']);
            $this->installTerminal(environment: $environment);
            $this->artisan('app:check-production')->expectsOutputToContain('OFD_MARKETPLACE_ENV')->assertFailed();
        }
    }

    public function test_staging_may_rehearse_with_the_emulator_but_still_needs_a_terminal(): void
    {
        $this->safeConfig('staging');
        config(['fiscal.ofd_marketplace.ca_file' => null]);

        $this->artisan('app:check-production')->expectsOutputToContain('faol VFM')->assertFailed();

        $this->installTerminal();
        $this->artisan('app:check-production')->doesntExpectOutputToContain('OFD_MARKETPLACE')->assertSuccessful();
    }

    public function test_an_expired_certificate_warns_but_does_not_stop_the_application(): void
    {
        $this->safeConfig();
        $this->expiring($this->productionOfd(), '-1 hour');

        // Orders keep the payment provider's receipt; the site must still start and take them
        $this->artisan('app:check-production')->expectsOutputToContain('sertifikati muddati')->doesntExpectOutputToContain('OFD_MARKETPLACE_ENABLED=true')->assertSuccessful();
    }
}
