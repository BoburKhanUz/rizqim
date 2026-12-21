<?php

namespace Tests\Feature\ClientErrors;

use App\Domain\ClientErrors\ClientErrorApp;
use App\Domain\ClientErrors\ClientErrorCounters;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\ClientErrorGroup;
use App\Services\Admin\Monitoring\AlertEvaluator;
use App\Services\Admin\Monitoring\AlertKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\MonitoringFixtures;
use Tests\TestCase;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7): the `client_errors` alert. Per app, in the rule's window: many error
 * reports, or several new errors. Muted groups never count; the alert says counts and the app only.
 */
class ClientErrorsAlertTest extends TestCase
{
    use MonitoringFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        AlertRule::ensureAll();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Alert>
     */
    private function open()
    {
        return Alert::query()->where('kind', AlertKind::CLIENT_ERRORS->value)->unresolved()->orderBy('subject_key')->get();
    }

    /** Sent by signed-in users: a report without a token never counts for the alert (ClientErrorHardeningTest) */
    private function send(array $reports, string $url = '/api/v1/client-errors'): void
    {
        $this->app['auth']->forgetGuards();
        $token = \App\Models\User::factory()->create()->createToken('mini-app')->plainTextToken;
        $this->withToken($token)->withServerVariables(['REMOTE_ADDR' => '203.0.113.' . random_int(1, 250)])->json('POST', $url, ['reports' => $reports])
            ->assertStatus(202)->assertJsonPath('data.dropped', 0);
    }

    private function report(string $type, string $app = 'partner_web'): array
    {
        return ['app' => $app, 'type' => $type, 'message' => 'Mijoz +998901234567 topilmadi', 'release' => '1.4.2'];
    }

    public function test_the_rule_has_its_defaults_and_fields(): void
    {
        $rule = $this->onlyRule(AlertKind::CLIENT_ERRORS);

        $this->assertSame([20, 5, 15, true], [$rule->threshold, $rule->threshold_secondary, $rule->window_minutes, (bool) $rule->enabled]);
        $this->assertSame('warning', AlertKind::CLIENT_ERRORS->severity());
        $fields = AlertKind::CLIENT_ERRORS->fields();
        $this->assertNotNull($fields['threshold_secondary']);
        $this->assertNotNull($fields['window']);
        $this->assertLessThanOrEqual(ClientErrorCounters::MAX_WINDOW, $fields['window']['max']);
    }

    public function test_many_reports_of_one_app_in_the_window_open_one_alert_per_app_and_it_resolves_when_they_age_out(): void
    {
        $this->onlyRule(AlertKind::CLIENT_ERRORS, ['threshold' => 6, 'threshold_secondary' => 50, 'window_minutes' => 15]);
        $this->travelTo('2026-12-21 10:00:10');

        $this->send(array_fill(0, 5, $this->report('TypeError')));
        $this->send(array_fill(0, 9, $this->report('TypeError', 'miniapp')));
        app(AlertEvaluator::class)->run();
        $alert = $this->open()->sole();
        $this->assertSame(['miniapp', 'warning', null], [$alert->subject_key, $alert->severity, $alert->store_id]);

        $this->travel(5)->minutes();
        $this->send([$this->report('TypeError')]);
        app(AlertEvaluator::class)->run();
        app(AlertEvaluator::class)->run();

        $alerts = $this->open();
        $this->assertSame(['miniapp', 'partner_web'], $alerts->pluck('subject_key')->all());
        $partner = $alerts[1];
        $this->assertSame("Hamkor paneli: oxirgi 15 daqiqada 6 ta xato xabari, 1 ta yangi xato", $partner->title);
        $this->assertEquals(['app' => 'partner_web', 'reports' => 6, 'new_groups' => 1, 'window_minutes' => 15, 'threshold' => 6, 'threshold_new_groups' => 50], $partner->details);
        // Counts and the app only: nothing of the error itself
        $this->assertStringNotContainsString('998901234567', json_encode($alerts->toArray()));
        $this->assertStringNotContainsString('topilmadi', json_encode($alerts->toArray()));

        // 11 minutes later the first five are out of the window: one report left
        $this->travel(11)->minutes();
        app(AlertEvaluator::class)->run();
        $this->assertCount(0, $this->open());
    }

    public function test_several_new_errors_in_one_app_open_the_alert_even_with_few_reports(): void
    {
        $this->onlyRule(AlertKind::CLIENT_ERRORS, ['threshold' => 1000, 'threshold_secondary' => 3, 'window_minutes' => 15]);

        $this->send([$this->report('TypeError'), $this->report('RangeError'), $this->report('SyntaxError', 'miniapp')]);
        app(AlertEvaluator::class)->run();
        $this->assertCount(0, $this->open(), 'two new errors in the panel, one in the Mini App');

        $this->send([$this->report('ReferenceError')]);
        app(AlertEvaluator::class)->run();
        $alert = $this->open()->sole();
        $this->assertSame('partner_web', $alert->subject_key);
        $this->assertSame([3, 3], [$alert->details['new_groups'], $alert->details['reports']]);

        // The same errors again are not new ones; once they are older than the window the alert goes
        $this->travel(16)->minutes();
        $this->send([$this->report('TypeError'), $this->report('RangeError'), $this->report('ReferenceError')]);
        app(AlertEvaluator::class)->run();
        $this->assertCount(0, $this->open());
    }

    public function test_a_muted_group_never_counts_for_the_alert(): void
    {
        $this->onlyRule(AlertKind::CLIENT_ERRORS, ['threshold' => 3, 'threshold_secondary' => 1, 'window_minutes' => 15]);

        $this->send([$this->report('TypeError')]);
        ClientErrorGroup::query()->update(['status' => 'muted']);
        Cache::flush();
        $this->send(array_fill(0, 8, $this->report('TypeError')));

        app(AlertEvaluator::class)->run();

        $this->assertCount(0, $this->open());
        $this->assertSame(9, ClientErrorGroup::query()->sole()->total, 'still counted on the group');
        $this->assertSame(0, app(ClientErrorCounters::class)->appCount(ClientErrorApp::PARTNER_WEB, 15));
    }
}
