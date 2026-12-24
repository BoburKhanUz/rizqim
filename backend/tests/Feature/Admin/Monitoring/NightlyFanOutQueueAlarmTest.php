<?php

namespace Tests\Feature\Admin\Monitoring;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Services\Admin\Monitoring\AlertEvaluator;
use App\Services\Admin\Monitoring\AlertKind;
use App\Support\HealthReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\MonitoringFixtures;
use Tests\TestCase;

/**
 * Wave V: at 500 stores and more the ordinary rhythm of the background queues is itself hundreds of jobs. The nightly
 * owner reports put one job per store on `reports` at once (each delayed by its place ÷ reports.daily.rate_per_second,
 * OwnerDailyReports::dispatchDue), and every five minutes the cost and stock sweep puts one job per store on `sweep`.
 * A fixed size limit (`reports` > 50 in /health, any queue > 500 in the `queue_backlog` rule) called that a problem
 * every night. These two queues are judged by how long their oldest ready job has waited, here and in /health; their
 * size is a number to read, not an alarm (unless the operator sets a size limit in the environment).
 */
class NightlyFanOutQueueAlarmTest extends TestCase
{
    use MonitoringFixtures;
    use RefreshDatabase;

    private const QUEUE_RULES = [AlertKind::QUEUE_BACKLOG, AlertKind::SWEEP_QUEUE_AGE, AlertKind::REPORTS_QUEUE_AGE];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        HealthReport::beat();
        // The shipped defaults, whatever the developer's .env still carries
        config([
            'queue.default' => 'database', 'orders.reports.queue' => 'reports',
            'health.queue_backlog_warn' => 500, 'health.reports_backlog_warn' => 0, 'health.sweep_backlog_warn' => 0,
            'health.reports_age_warn_minutes' => 30, 'health.sweep_age_warn_minutes' => 15,
        ]);
        // The three queue rules with their shipped thresholds, and nothing else
        AlertRule::ensureAll();
        AlertRule::query()->whereNotIn('kind', array_map(fn (AlertKind $kind) => $kind->value, self::QUEUE_RULES))->update(['enabled' => false]);
    }

    /**
     * The `reports` queue as OwnerDailyReports::dispatchDue leaves it `$sinceSeconds` after the send time of
     * `$stores` stores: every job was created at the send time and becomes ready (its place ÷ 5) seconds later;
     * the worker has done the first `$done` of them.
     */
    private function nightlyWave(int $stores, int $sinceSeconds, int $done = 0): void
    {
        $sent = time() - $sinceSeconds;
        $rows = [];
        for ($place = $done; $place < $stores; $place++) {
            $rows[] = ['queue' => 'reports', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $sent + intdiv($place, 5), 'created_at' => $sent];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('jobs')->insert($chunk);
        }
    }

    /**
     * One round of the cost and stock sweep: a job per store, queued `$sinceSeconds` ago.
     */
    private function sweepRound(int $stores, int $sinceSeconds): void
    {
        $at = time() - $sinceSeconds;
        $rows = array_map(fn () => ['queue' => 'sweep', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $at, 'created_at' => $at], range(1, $stores));
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('jobs')->insert($chunk);
        }
    }

    /**
     * @return array<string, array{int}>
     */
    public static function storeCounts(): array
    {
        return ['1000 stores' => [1000], '2000 stores' => [2000]];
    }

    #[DataProvider('storeCounts')]
    public function test_the_nightly_fan_out_and_a_sweep_round_raise_no_alarm(int $stores): void
    {
        // Ten seconds after the send time: nothing done yet, fifty reports ready, the rest waiting for their turn
        $this->nightlyWave($stores, 10);
        $this->sweepRound($stores, 5);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.queue.status', 'ok')
            ->assertJsonPath('checks.queue.reports_backlog', $stores)
            ->assertJsonPath('checks.queue.sweep_backlog', $stores);
        $this->assertSame(0, app(AlertEvaluator::class)->run()['opened']);
        $this->assertSame(0, Alert::query()->count());

        // Twelve minutes in, the single worker is half way through: still the ordinary night
        DB::table('jobs')->where('queue', 'reports')->delete();
        $this->nightlyWave($stores, 12 * 60, intdiv($stores, 2));

        $this->getJson('/health')->assertOk()->assertJsonPath('status', 'ok')->assertJsonPath('checks.queue.reports_backlog', $stores - intdiv($stores, 2));
        $this->assertSame(0, app(AlertEvaluator::class)->run()['opened']);
    }

    public function test_a_reports_queue_that_stalls_is_caught_by_the_age_of_its_oldest_job(): void
    {
        // The worker died before the wave: 31 minutes later the first report still waits
        $this->nightlyWave(1000, 31 * 60);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.queue.status', 'backlog')
            ->assertJsonPath('checks.queue.reports_backlog', 1000)
            ->assertJsonPath('checks.queue.reports_oldest_age_seconds', fn (int $age) => $age >= 31 * 60 && $age <= 31 * 60 + 5);

        $this->assertSame(1, app(AlertEvaluator::class)->run()['opened']);
        $alert = Alert::query()->sole();
        $this->assertSame(['reports_queue_age', 'reports', 'warning'], [$alert->kind, $alert->subject_key, $alert->severity]);
    }

    public function test_a_sweep_queue_that_stalls_is_caught_by_the_age_of_its_oldest_job(): void
    {
        $this->sweepRound(1000, 16 * 60);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.queue.status', 'backlog')
            ->assertJsonPath('checks.queue.sweep_oldest_age_seconds', fn (int $age) => $age >= 16 * 60 && $age <= 16 * 60 + 5);

        $this->assertSame(1, app(AlertEvaluator::class)->run()['opened']);
        $alert = Alert::query()->sole();
        $this->assertSame(['sweep_queue_age', 'sweep', 'warning'], [$alert->kind, $alert->subject_key, $alert->severity]);
    }

    public function test_the_health_age_limits_are_settings(): void
    {
        $this->nightlyWave(10, 6 * 60);
        $this->sweepRound(10, 6 * 60);
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'ok');

        config(['health.reports_age_warn_minutes' => 5]);
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'backlog');

        config(['health.reports_age_warn_minutes' => 30, 'health.sweep_age_warn_minutes' => 5]);
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'backlog');
    }

    /**
     * Wave V review, N2: `HEALTH_REPORTS_AGE_WARN_MINUTES=` (a line left empty in .env) became (int) '' = 0, which
     * HealthReport reads as "no limit": the only check left for these queues was off, silently. There is no "off" for
     * the age limit: an empty, zero, negative or non-numeric value is the default.
     */
    public function test_an_empty_or_non_positive_age_limit_in_the_environment_is_the_default(): void
    {
        $load = function (?string $reports, ?string $sweep): array {
            $env = ['HEALTH_REPORTS_AGE_WARN_MINUTES' => $reports, 'HEALTH_SWEEP_AGE_WARN_MINUTES' => $sweep];
            $before = [];
            foreach ($env as $name => $value) {
                $before[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
                unset($_ENV[$name], $_SERVER[$name]);
                if ($value !== null) {
                    $_ENV[$name] = $_SERVER[$name] = $value;
                }
            }
            try {
                $config = require config_path('health.php');

                return [$config['reports_age_warn_minutes'], $config['sweep_age_warn_minutes']];
            } finally {
                foreach ($before as $name => [$envValue, $serverValue]) {
                    unset($_ENV[$name], $_SERVER[$name]);
                    if ($envValue !== null) {
                        $_ENV[$name] = $envValue;
                    }
                    if ($serverValue !== null) {
                        $_SERVER[$name] = $serverValue;
                    }
                }
            }
        };

        $this->assertSame([30, 15], $load(null, null));
        $this->assertSame([30, 15], $load('', ''));
        $this->assertSame([30, 15], $load('0', '0'));
        $this->assertSame([30, 15], $load('-5', 'abc'));
        $this->assertSame([45, 20], $load('45', '20'));

        // With the empty lines in .env a stalled queue is still caught
        [$reports, $sweep] = $load('', '');
        config(['health.reports_age_warn_minutes' => $reports, 'health.sweep_age_warn_minutes' => $sweep]);
        $this->nightlyWave(10, 31 * 60);
        $this->getJson('/health')->assertJsonPath('status', 'degraded')->assertJsonPath('checks.queue.status', 'backlog');
    }

    public function test_a_size_limit_from_the_environment_still_applies(): void
    {
        $this->nightlyWave(60, 10);
        $this->sweepRound(60, 5);
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'ok');

        // HEALTH_REPORTS_BACKLOG_WARN / HEALTH_SWEEP_BACKLOG_WARN: 0 (the default) is no size limit
        config(['health.reports_backlog_warn' => 50]);
        $this->getJson('/health')->assertJsonPath('status', 'degraded')->assertJsonPath('checks.queue.status', 'backlog');

        config(['health.reports_backlog_warn' => 0, 'health.sweep_backlog_warn' => 59]);
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'backlog');

        config(['health.sweep_backlog_warn' => 60]);
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'ok');
    }

    public function test_the_other_queues_keep_their_size_rule(): void
    {
        $rows = array_map(fn () => ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time(), 'created_at' => time()], range(1, 501));
        DB::table('jobs')->insert($rows);

        $this->getJson('/health')->assertJsonPath('status', 'degraded')->assertJsonPath('checks.queue.status', 'backlog')->assertJsonPath('checks.queue.default_backlog', 501);
        $this->assertSame(1, app(AlertEvaluator::class)->run()['opened']);
        $alert = Alert::query()->sole();
        $this->assertSame(['queue_backlog', 'default'], [$alert->kind, $alert->subject_key]);
    }
}
