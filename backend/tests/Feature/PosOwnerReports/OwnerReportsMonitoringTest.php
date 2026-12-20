<?php

namespace Tests\Feature\PosOwnerReports;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use App\Services\Admin\Monitoring\AlertEvaluator;
use App\Services\Admin\Monitoring\AlertKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\ManagementFixtures;
use Tests\Feature\MonitoringFixtures;
use Tests\TestCase;

/**
 * Wave H B2: the alert on the owners' nightly report: failed/unknown runs piling up in the rule's window, and an
 * enabled setting whose `next_due_at` passed too long ago.
 */
class OwnerReportsMonitoringTest extends TestCase
{
    use ManagementFixtures;
    use MonitoringFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->setUpManagement();
        AlertRule::ensureAll();
    }

    private function run_(string $status, int $day, array $attributes = []): OwnerReportRun
    {
        return OwnerReportRun::forceCreate($attributes + [
            'store_id' => $this->store->id,
            'business_date' => now()->subDays($day)->toDateString(),
            'status' => $status,
            'due_at' => now()->subMinutes(30),
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, Alert>
     */
    private function open()
    {
        return Alert::query()->where('kind', AlertKind::OWNER_REPORTS->value)->unresolved()->orderBy('subject_key')->get();
    }

    public function test_failed_and_unknown_runs_in_the_window_open_one_alert_and_it_resolves_when_they_age_out(): void
    {
        $rule = $this->onlyRule(AlertKind::OWNER_REPORTS);
        $this->assertSame([3, 15, 60], [$rule->threshold, $rule->threshold_secondary, $rule->window_minutes]);

        $this->run_('sent', 0);
        $this->run_('failed', 1);
        $this->run_('unknown', 2);
        app(AlertEvaluator::class)->run();
        $this->assertCount(0, $this->open(), 'two bad runs are under the threshold of three');

        $third = $this->run_('failed', 3);
        app(AlertEvaluator::class)->run();
        app(AlertEvaluator::class)->run();

        $alert = $this->open()->sole();
        $this->assertSame(['failed', 'warning'], [$alert->subject_key, $alert->severity]);
        $this->assertSame(3, $alert->details['count']);
        $this->assertSame($this->store->id, $alert->details['stores'][0]['store_id']);

        OwnerReportRun::query()->update(['updated_at' => now()->subHours(3)]);
        app(AlertEvaluator::class)->run();
        $this->assertCount(0, $this->open());
        $this->assertNotNull($third->refresh()->id);
    }

    public function test_a_run_that_was_skipped_or_sent_is_not_a_failure(): void
    {
        $this->onlyRule(AlertKind::OWNER_REPORTS, ['threshold' => 1]);
        $this->run_('skipped_no_chat', 0);
        $this->run_('missed', 1);
        $this->run_('pending', 2);

        app(AlertEvaluator::class)->run();

        $this->assertCount(0, $this->open());
    }

    public function test_an_enabled_setting_more_than_15_minutes_overdue_opens_an_alert_a_disabled_one_does_not(): void
    {
        $this->onlyRule(AlertKind::OWNER_REPORTS);
        $setting = OwnerReportSetting::forceCreate(['store_id' => $this->store->id, 'enabled' => true, 'next_due_at' => now()->subMinutes(10)]);

        app(AlertEvaluator::class)->run();
        $this->assertCount(0, $this->open(), '10 minutes late is still within the dispatcher\'s reach');

        $setting->forceFill(['next_due_at' => now()->subMinutes(20)])->save();
        app(AlertEvaluator::class)->run();
        $alert = $this->open()->sole();
        $this->assertSame(['overdue', 1], [$alert->subject_key, $alert->details['count']]);

        $setting->forceFill(['enabled' => false, 'next_due_at' => null])->save();
        app(AlertEvaluator::class)->run();
        $this->assertCount(0, $this->open());

        $setting->forceFill(['enabled' => false, 'next_due_at' => now()->subHour()])->save();
        app(AlertEvaluator::class)->run();
        $this->assertCount(0, $this->open(), 'a switched-off report is never overdue');
    }
}
