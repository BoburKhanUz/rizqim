<?php

namespace Tests\Feature\Landing;

use App\Domain\Landing\LandingLimits;
use App\Domain\Landing\LandingVisits;
use App\Models\StoreApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * Wave P step 5: POST /api/v1/landing/visits (landing_daily_visits), the application form's utm_* columns and the
 * monthly prune. Nothing personal is stored; the endpoint answers 204 whatever the body is.
 */
class LandingVisitsTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        config(['analytics.landing.enabled' => true]);
        RateLimiter::clear('landing-visits');
        Cache::store(config('cache.limiter'))->flush();
    }

    /** @param array<string, mixed> $body */
    private function visit(array $body, string $ua = self::UA): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['User-Agent' => $ua])->postJson('/api/v1/landing/visits', $body);
    }

    public function test_a_visit_raises_the_daily_counter_with_normalised_values(): void
    {
        $this->visit(['path' => '/hamkor.html?x=1', 'utm_source' => ' Instagram!', 'utm_medium' => 'Campaign', 'utm_campaign' => 'R7_ABC12', 'ref' => 'https://www.Google.com/search?q=secret', 'lang' => 'RU'])->assertNoContent();
        $this->visit(['path' => '/hamkor/', 'utm_source' => 'instagram', 'utm_medium' => 'campaign', 'utm_campaign' => 'r7_abc12', 'ref' => 'google.com', 'lang' => 'ru'])->assertNoContent();

        $row = DB::table('landing_daily_visits')->sole();
        $this->assertSame(now('Asia/Tashkent')->toDateString(), $row->date);
        $this->assertSame(['/hamkor', 'instagram', 'campaign', 'r7_abc12', 'google.com', 'ru', 2], [$row->path, $row->utm_source, $row->utm_medium, $row->utm_campaign, $row->referrer_host, $row->lang, $row->visits]);
    }

    public function test_the_day_is_the_tashkent_day(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-24 19:01:00', 'UTC'));
        $this->visit(['path' => '/'])->assertNoContent();

        $this->assertSame('2026-12-25', DB::table('landing_daily_visits')->sole()->date);
    }

    public function test_absent_dimensions_are_empty_strings_and_a_long_value_is_cut(): void
    {
        $this->visit(['path' => '/', 'utm_campaign' => str_repeat('a', 80), 'lang' => 'en'])->assertNoContent();

        $row = DB::table('landing_daily_visits')->sole();
        $this->assertSame(['', '', str_repeat('a', 32), '', ''], [$row->utm_source, $row->utm_medium, $row->utm_campaign, $row->referrer_host, $row->lang]);
    }

    public function test_our_own_host_is_no_referrer(): void
    {
        $this->visit(['path' => '/', 'ref' => 'http://localhost/hamkor'])->assertNoContent();

        $this->assertSame('', DB::table('landing_daily_visits')->sole()->referrer_host);
    }

    public function test_bots_other_paths_and_garbage_are_answered_204_and_not_counted(): void
    {
        $this->visit(['path' => '/'], 'Googlebot/2.1')->assertNoContent();
        $this->visit(['path' => '/'], 'Mozilla/5.0 HeadlessChrome/120')->assertNoContent();
        $this->visit(['path' => '/'], 'TelegramBot link preview')->assertNoContent();
        $this->visit(['path' => '/admin'])->assertNoContent();
        $this->visit(['path' => ['/']])->assertNoContent();
        $this->visit([])->assertNoContent();
        $this->withHeaders(['User-Agent' => self::UA, 'Content-Type' => 'application/json'])->call('POST', '/api/v1/landing/visits', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{not json')->assertNoContent();
        $this->visit(['path' => '/', 'utm_source' => ['a'], 'pad' => str_repeat('x', 3000)])->assertNoContent();

        $this->assertSame(0, DB::table('landing_daily_visits')->count());
    }

    public function test_nothing_personal_is_stored(): void
    {
        $this->visit(['path' => '/', 'utm_source' => 'x'])->assertNoContent();

        $columns = DB::getSchemaBuilder()->getColumnListing('landing_daily_visits');
        $this->assertSame(['date', 'path', 'utm_source', 'utm_medium', 'utm_campaign', 'referrer_host', 'lang', 'visits'], $columns);
        $this->assertStringNotContainsString(self::UA, json_encode(DB::table('landing_daily_visits')->get()));
    }

    public function test_flag_off_answers_204_and_stores_nothing(): void
    {
        config(['analytics.landing.enabled' => false]);
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });

        $this->visit(['path' => '/', 'utm_campaign' => 'abc'])->assertNoContent();

        $this->assertSame(0, DB::table('landing_daily_visits')->count());
        $cache = Cache::store(config('cache.limiter'));
        $date = now('Asia/Tashkent')->toDateString();
        $this->assertFalse($cache->has(LandingLimits::newRowsKey($date)));
        $this->assertFalse($cache->has(LandingLimits::seenKey($date, sha1(implode('|', LandingVisits::dimensions(['path' => '/', 'utm_campaign' => 'abc']))))));
        $this->assertFalse($cache->has(LandingLimits::newByIpKey($date, '127.0.0.1')));
        $this->assertSame([], array_values(array_filter($queries, fn (string $q) => str_contains($q, 'landing_daily_visits') && ! str_contains($q, 'count('))));
    }

    public function test_the_landing_flag_defaults_to_the_main_flag(): void
    {
        $config = require base_path('config/analytics.php');
        $this->assertFalse($config['landing']['enabled']);
    }

    public function test_the_cardinality_cap_collapses_new_dimensions_to_other(): void
    {
        config(['analytics.landing.max_new_dimension_rows_per_day' => 2]);
        foreach (['a1', 'a2', 'a3', 'a4'] as $campaign) {
            $this->visit(['path' => '/', 'utm_source' => 'flyer', 'utm_campaign' => $campaign])->assertNoContent();
        }
        // a known tuple keeps counting under its own name; a new one is "other"
        $this->visit(['path' => '/', 'utm_source' => 'flyer', 'utm_campaign' => 'a1'])->assertNoContent();
        $this->visit(['path' => '/', 'utm_source' => 'flyer', 'utm_campaign' => 'a3'])->assertNoContent();
        $this->visit(['path' => '/'])->assertNoContent();

        $rows = DB::table('landing_daily_visits')->orderBy('utm_campaign')->get()->mapWithKeys(fn ($r) => [$r->utm_source.'/'.$r->utm_campaign => $r->visits])->all();
        $this->assertSame(['/' => 1, 'flyer/a1' => 2, 'flyer/a2' => 1, 'other/other' => 3], $rows);
    }

    public function test_one_address_has_a_daily_sub_budget_of_new_dimension_rows(): void
    {
        $this->assertSame(20, (int) config('analytics.landing.max_new_dimension_rows_per_day_per_ip'));
        foreach (range(1, 25) as $i) {
            $this->visit(['path' => '/', 'utm_campaign' => 'c'.$i])->assertNoContent();
        }
        $campaigns = DB::table('landing_daily_visits')->pluck('visits', 'utm_campaign')->all();
        $this->assertCount(21, $campaigns);
        $this->assertSame(5, $campaigns['other']);

        // another address still gets its new rows
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->visit(['path' => '/', 'utm_campaign' => 'fresh'])->assertNoContent();
        $this->assertSame(1, (int) DB::table('landing_daily_visits')->where('utm_campaign', 'fresh')->value('visits'));

        // the key is an HMAC of the address, never the address
        $key = LandingLimits::newByIpKey('2026-01-01', '10.9.9.9');
        $this->assertStringStartsWith('landing-new:2026-01-01:', $key);
        $this->assertStringNotContainsString('10.9.9.9', $key);
        $this->assertSame($key, LandingLimits::newByIpKey('2026-01-01', '10.9.9.9'));
    }

    public function test_the_cap_applies_to_a_referrer_only_dimension(): void
    {
        config(['analytics.landing.max_new_dimension_rows_per_day' => 1]);
        $this->visit(['path' => '/', 'ref' => 'https://a.example/x'])->assertNoContent();
        $this->visit(['path' => '/', 'ref' => 'https://b.example/x'])->assertNoContent();
        $this->visit(['path' => '/', 'ref' => 'https://a.example/y'])->assertNoContent();

        $this->assertEquals(['a.example' => 2, 'other' => 1], DB::table('landing_daily_visits')->pluck('visits', 'referrer_host')->all());
    }

    public function test_referrer_host_and_path_edge_cases(): void
    {
        // a host with characters outside the allowed set is no host at all (never a mangled one)
        $this->assertSame('', LandingVisits::dimensions(['path' => '/', 'ref' => 'https://ex ample!.com/'])['referrer_host']);
        $this->assertSame('', LandingVisits::dimensions(['path' => '/', 'ref' => 'https://EXAMPLE.com@evil_$.com/'])['referrer_host']);
        $this->assertSame('example.com', LandingVisits::dimensions(['path' => '/', 'ref' => 'https://www.Example.com:8080/a'])['referrer_host']);
        // a leading ? or # delimiter is not skipped: the path is empty
        $this->assertNull(LandingVisits::dimensions(['path' => '?/hamkor']));
        $this->assertNull(LandingVisits::dimensions(['path' => '#/hamkor']));
        $this->assertSame('/hamkor', LandingVisits::dimensions(['path' => '/hamkor?x=1#y'])['path']);
    }

    public function test_the_prune_keeps_the_row_at_exactly_25_months(): void
    {
        $edge = now('Asia/Tashkent')->subMonths(25)->toDateString();
        $older = now('Asia/Tashkent')->subMonths(25)->subDay()->toDateString();
        foreach ([$edge, $older] as $date) {
            DB::table('landing_daily_visits')->insert(['date' => $date, 'path' => '/', 'visits' => 1]);
        }

        $this->artisan('landing:prune-visits')->assertSuccessful();

        $this->assertSame([$edge], DB::table('landing_daily_visits')->pluck('date')->all());
    }

    public function test_the_address_limiter_answers_429_and_keys_by_an_hmac(): void
    {
        config(['analytics.landing.requests_per_minute_ip' => 3]);
        for ($i = 0; $i < 3; $i++) {
            $this->visit(['path' => '/'])->assertNoContent();
        }
        $this->visit(['path' => '/'])->assertStatus(429);

        $key = LandingLimits::ipKey('127.0.0.1');
        $this->assertStringNotContainsString('127.0.0.1', $key);
        $this->assertSame($key, LandingLimits::ipKey('127.0.0.1'));
        $this->assertNotSame($key, LandingLimits::ipKey('127.0.0.2'));
    }

    #[AsSchemaOwner]
    public function test_a_failing_counter_never_reaches_the_visitor(): void
    {
        // A savepoint, so the failed statement does not poison the test's own transaction
        DB::statement('SAVEPOINT before_failure');
        DB::statement('ALTER TABLE landing_daily_visits RENAME TO landing_daily_visits_x');
        $this->visit(['path' => '/'])->assertNoContent();
        DB::statement('ROLLBACK TO SAVEPOINT before_failure');
        $this->assertSame(0, DB::table('landing_daily_visits')->count());
    }

    public function test_the_application_form_keeps_utm_when_on_and_drops_it_when_off(): void
    {
        $form = ['name' => 'Osh markazi', 'format' => 'restaurant', 'city' => 'Samarqand', 'owner_name' => 'Aziz Karimov', 'phone' => '90 123-45-67',
            'utm_source' => 'Instagram', 'utm_medium' => 'campaign', 'utm_campaign' => 'r7_abc12'];
        RateLimiter::clear('store-app:ip:127.0.0.1');
        $this->postJson('/api/v1/store-applications', $form)->assertCreated();
        $application = StoreApplication::sole();
        $this->assertSame(['instagram', 'campaign', 'r7_abc12'], [$application->utm_source, $application->utm_medium, $application->utm_campaign]);

        StoreApplication::query()->delete();
        config(['analytics.landing.enabled' => false]);
        $this->postJson('/api/v1/store-applications', $form)->assertCreated();
        $application = StoreApplication::sole();
        $this->assertSame([null, null, null], [$application->utm_source, $application->utm_medium, $application->utm_campaign]);
    }

    public function test_the_application_form_still_works_without_utm_and_cleans_strays(): void
    {
        $form = ['name' => 'Osh markazi', 'format' => 'restaurant', 'city' => 'Samarqand', 'owner_name' => 'Aziz Karimov', 'phone' => '90 123-45-67'];
        $this->postJson('/api/v1/store-applications', $form + ['utm_source' => '!!!', 'utm_campaign' => ''])->assertCreated();
        $application = StoreApplication::sole();
        $this->assertNull($application->utm_source);
        $this->assertNull($application->utm_campaign);

        // a non-string utm_* never fails the application: it is dropped
        $this->postJson('/api/v1/store-applications', array_merge($form, ['phone' => '91 123-45-67', 'utm_source' => ['x'], 'utm_medium' => 5]))->assertCreated();
        $this->assertSame(2, StoreApplication::count());
        $this->assertNull(StoreApplication::query()->latest('id')->first()->utm_source);
        $this->assertNull(StoreApplication::query()->latest('id')->first()->utm_medium);
    }

    public function test_the_monthly_prune_deletes_rows_older_than_25_months(): void
    {
        $old = now('Asia/Tashkent')->subMonths(26)->toDateString();
        $recent = now('Asia/Tashkent')->subMonths(24)->toDateString();
        foreach ([$old, $recent] as $date) {
            DB::table('landing_daily_visits')->insert(['date' => $date, 'path' => '/', 'visits' => 3]);
        }

        $this->artisan('landing:prune-visits')->assertSuccessful();

        $this->assertSame([$recent], DB::table('landing_daily_visits')->pluck('date')->all());
        $this->assertSame(25, (int) config('analytics.landing.retention_months'));
    }

    public function test_normalisation_of_values(): void
    {
        $this->assertSame('r7_abc.1-x', LandingVisits::value('R7_ABC.1-x ?&'));
        $this->assertSame('', LandingVisits::value(['a']));
        $this->assertNull(LandingVisits::dimensions(['path' => '/etc/passwd']));
        $this->assertSame('/', LandingVisits::dimensions(['path' => '/index.html'])['path']);
    }
}
