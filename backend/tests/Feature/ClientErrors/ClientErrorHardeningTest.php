<?php

namespace Tests\Feature\ClientErrors;

use App\Domain\ClientErrors\ClientErrorApp;
use App\Domain\ClientErrors\ClientErrorCounters;
use App\Domain\ClientErrors\ClientErrorErasure;
use App\Domain\ClientErrors\ClientErrorLimits;
use App\Enums\PlatformRole;
use App\Models\AlertRule;
use App\Models\AuditLog;
use App\Models\ClientErrorGroup;
use App\Services\Admin\Monitoring\AlertKind;
use App\Services\Admin\Monitoring\Checks\ClientErrorsCheck;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\AccessFixtures;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/**
 * Fix B of wave T1 (two independent reviews of the client error pipeline): a context PostgreSQL measures bigger than
 * PHP did never answers 500; reports without a token have small budgets of their own and cannot crowd out, reopen,
 * rename or raise an alert for anybody's errors; the control centre's app needs a control centre session; storage is
 * capped per terminal, store and app; a privacy request unties a person's samples.
 */
class ClientErrorHardeningTest extends TestCase
{
    use AccessFixtures;
    use AdminFixtures;
    use RefreshDatabase;

    private const URL = '/api/v1/client-errors';

    private const POS_URL = '/api/v1/pos/client-errors';

    private const STACK = "TypeError: x\n    at OrderCard (https://partner.rizqim.uz/_next/static/chunks/app/orders/page.js:1:1234)\n    at render (https://partner.rizqim.uz/_next/static/chunks/framework.js:9:65432)";

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->setUpLifecycleStore();
        config(['client_errors.limits.user_per_minute' => 1000, 'client_errors.limits.user_per_day' => 1000, 'client_errors.limits.anonymous_per_minute' => 1000, 'client_errors.limits.anonymous_per_day' => 1000, 'client_errors.limits.device_per_minute' => 1000]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function report(array $overrides = []): array
    {
        return array_merge(['app' => 'partner_web', 'release' => '1.4.2', 'platform' => 'web', 'type' => 'TypeError', 'message' => 'x is undefined', 'stack' => self::STACK, 'path' => '/orders'], $overrides);
    }

    /** A report of a fingerprint nobody has sent yet */
    private function fresh(int $i, array $overrides = []): array
    {
        return $this->report(['stack' => null, 'type' => 'Made' . str_repeat(chr(65 + intdiv($i, 26)) . chr(65 + $i % 26), 3) . 'Up'] + $overrides);
    }

    /**
     * @param  list<mixed>  $reports
     */
    private function send(array $reports, ?string $token = null, string $url = self::URL, string $ip = '203.0.113.77'): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withBearer($token)->withServerVariables(['REMOTE_ADDR' => $ip])->json('POST', $url, ['reports' => $reports]);
    }

    private function ownerToken(): string
    {
        return $this->owner->createToken('partner-web')->plainTextToken;
    }

    // ---- B1 ----

    public function test_a_context_of_twenty_long_values_is_stored_not_refused_by_the_database(): void
    {
        $keys = ['screen', 'route', 'component', 'action', 'locale', 'build', 'status', 'method', 'endpoint', 'connection', 'device_model', 'os', 'os_version', 'orientation', 'offline_queue', 'paired', 'retry', 'count', 'online'];
        $context = array_fill_keys($keys, str_repeat('ab cd ', 7));
        $this->assertSame(42, strlen($context['screen']));

        $this->send([$this->report(['context' => $context])], $this->ownerToken())
            ->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 1, 'dropped' => 0]]);

        $stored = DB::table('client_error_reports')->sole();
        $this->assertLessThanOrEqual(1024, (int) DB::selectOne('SELECT octet_length(context::text) AS n FROM client_error_reports')->n);
        $this->assertGreaterThan(10, count(json_decode($stored->context, true)));
    }

    public function test_huge_floats_in_a_context_are_dropped_not_written_out(): void
    {
        $this->send([$this->report(['context' => ['count' => 1e300, 'retry' => -1e300, 'memory_mb' => 1.5e200, 'status_code' => 1e15, 'screen' => 'orders']])], $this->ownerToken())
            ->assertStatus(202)->assertJsonPath('data.accepted', 1);

        $this->assertSame(['screen' => 'orders'], json_decode(DB::table('client_error_reports')->sole()->context, true));
    }

    #[AsSchemaOwner]
    public function test_a_sample_the_database_refuses_is_dropped_and_the_rest_of_the_batch_is_kept(): void
    {
        // Whatever the reason a row is refused (here: a constraint the scrubber does not know)
        DB::statement("ALTER TABLE client_error_reports ADD CONSTRAINT client_error_reports_poison CHECK (path IS DISTINCT FROM '/poison')");

        $this->send([$this->report(['type' => 'RangeError']), $this->report(['path' => '/poison']), $this->report(['type' => 'SyntaxError'])], $this->ownerToken())
            ->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 2, 'dropped' => 1]]);

        $this->assertSame(2, DB::table('client_error_reports')->count());
        $this->assertSame(3, ClientErrorGroup::query()->count(), 'the groups and their totals are kept');

        // All of it refused: still 202
        $this->send([$this->report(['path' => '/poison'])], $this->ownerToken())
            ->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 0, 'dropped' => 1]]);
    }

    public function test_the_groups_and_the_samples_of_a_batch_are_written_in_one_transaction(): void
    {
        $events = [];
        DB::listen(function (QueryExecuted $query) use (&$events) {
            if (str_contains($query->sql, 'client_error')) {
                $events[] = DB::transactionLevel();
            }
        });
        $outside = DB::transactionLevel();

        $this->send([$this->report(), $this->report(['type' => 'RangeError'])], $this->ownerToken())->assertStatus(202)->assertJsonPath('data.accepted', 2);

        $this->assertNotEmpty($events);
        $this->assertGreaterThan($outside, min($events), 'every statement of the batch runs inside its transaction');
    }

    // ---- B2 ----

    public function test_reports_without_a_token_have_their_own_small_budget_of_new_errors(): void
    {
        config(['client_errors.limits.new_groups.anonymous_per_app_hour' => 5, 'client_errors.limits.new_groups.per_address_hour' => 100]);

        // Made-up errors from many addresses use up the anonymous budget of the app...
        for ($i = 0; $i < 31; $i++) {
            $this->send([$this->fresh($i)], null, self::URL, "198.51.100.{$i}")->assertStatus(202)->assertJsonPath('data.accepted', $i < 5 ? 1 : 0);
        }
        $this->assertSame(5, ClientErrorGroup::query()->count());

        // ...and a signed-in user's and a terminal's real new errors still get through
        $this->send([$this->fresh(100)], $this->ownerToken())->assertStatus(202)->assertJsonPath('data.accepted', 1);
        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $this->send([$this->fresh(101, ['app' => 'pos_cashier'])], $terminal['token'], self::POS_URL)->assertStatus(202)->assertJsonPath('data.accepted', 1);
        // A group that exists is not a new one: an anonymous report of it still counts
        $this->send([$this->fresh(0)], null, self::URL, '198.51.100.200')->assertStatus(202)->assertJsonPath('data.accepted', 1);
        $this->assertSame(7, ClientErrorGroup::query()->count());
    }

    public function test_one_address_one_user_and_one_terminal_open_only_so_many_new_errors_an_hour(): void
    {
        config(['client_errors.limits.new_groups.per_address_hour' => 2, 'client_errors.limits.new_groups.per_user_hour' => 3, 'client_errors.limits.new_groups.per_device_hour' => 2]);
        $batch = fn (int $from, array $overrides = []) => array_map(fn (int $i) => $this->fresh($i, $overrides), range($from, $from + 4));

        $this->send($batch(0))->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 2, 'dropped' => 3]]);
        $this->send($batch(10), null, self::URL, '198.51.100.9')->assertJsonPath('data.accepted', 2);
        // Two addresses of one IPv6 /64 are one caller
        $this->send($batch(20), null, self::URL, '2001:db8:1:2::1')->assertJsonPath('data.accepted', 2);
        $this->send($batch(30), null, self::URL, '2001:db8:1:2:ffff::9')->assertJsonPath('data.accepted', 0);
        $this->send($batch(40), null, self::URL, '2001:db8:1:3::1')->assertJsonPath('data.accepted', 2);

        $this->send($batch(50), $this->ownerToken())->assertJsonPath('data.accepted', 3);
        $this->send($batch(60), $this->manager->createToken('partner-web')->plainTextToken)->assertJsonPath('data.accepted', 3);

        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $other = $this->pairTerminal($this->owner, $this->branch);
        $this->send($batch(70, ['app' => 'pos_kds']), $terminal['token'], self::POS_URL)->assertJsonPath('data.accepted', 2);
        $this->send($batch(80, ['app' => 'pos_kds']), $other['token'], self::POS_URL)->assertJsonPath('data.accepted', 2);

        // The next hour starts again
        $this->travel(61)->minutes();
        $this->send($batch(90))->assertJsonPath('data.accepted', 2);
    }

    public function test_the_class_budgets_of_users_and_terminals_are_per_app(): void
    {
        config(['client_errors.limits.new_groups.user_per_app_hour' => 2, 'client_errors.limits.new_groups.device_per_app_hour' => 1]);
        $terminal = $this->pairTerminal($this->owner, $this->branch);

        $this->send([$this->fresh(1), $this->fresh(2), $this->fresh(3)], $this->ownerToken())->assertJsonPath('data.accepted', 2);
        $this->send([$this->fresh(4, ['app' => 'miniapp'])], $this->customer->createToken('mini-app')->plainTextToken)->assertJsonPath('data.accepted', 1);
        $this->send([$this->fresh(5, ['app' => 'pos_kds']), $this->fresh(6, ['app' => 'pos_kds'])], $terminal['token'], self::POS_URL)->assertJsonPath('data.accepted', 1);
    }

    public function test_reports_without_a_token_never_count_for_the_alert(): void
    {
        AlertRule::ensureAll();
        $rule = AlertRule::query()->where('kind', AlertKind::CLIENT_ERRORS->value)->sole();
        $rule->forceFill(['threshold' => 3, 'threshold_secondary' => 2, 'window_minutes' => 15])->save();

        for ($i = 0; $i < 6; $i++) {
            $this->send([$this->fresh($i), $this->fresh($i)], null, self::URL, "198.51.100.{$i}")->assertStatus(202)->assertJsonPath('data.accepted', 2);
        }
        $this->assertSame(0, app(ClientErrorCounters::class)->appCount(ClientErrorApp::PARTNER_WEB, 15));
        $this->assertSame([], app(ClientErrorsCheck::class)->findings($rule), 'six new anonymous errors and twelve reports: no alert');

        // The same errors reported by signed-in people do count: the reports, and the groups as new ones from then on
        $this->send([$this->fresh(0), $this->fresh(1)], $this->ownerToken())->assertJsonPath('data.accepted', 2);
        $findings = app(ClientErrorsCheck::class)->findings($rule);
        $this->assertCount(1, $findings);
        $this->assertSame(['partner_web', 2, 2], [$findings[0]->details['app'], $findings[0]->details['reports'], $findings[0]->details['new_groups']]);
    }

    public function test_a_report_without_a_token_cannot_reopen_rename_or_set_the_release_of_a_group(): void
    {
        $token = $this->ownerToken();
        $this->send([$this->report(['release' => '1.4.2'])], $token)->assertJsonPath('data.accepted', 1);
        $group = ClientErrorGroup::query()->sole();
        $group->forceFill(['status' => 'resolved', 'resolved_by' => $this->owner->id, 'resolved_at' => now()])->save();

        $this->send([$this->report(['release' => '9.9.9', 'message' => 'Call the support line'])])->assertStatus(202)->assertJsonPath('data.accepted', 1);

        $group->refresh();
        $this->assertSame(['resolved', '1.4.2', 'x is undefined', 2], [$group->status, $group->last_release, $group->message, $group->total]);
        $this->assertNotNull($group->resolved_at);

        // A signed-in report of it does reopen it and moves the release
        $this->send([$this->report(['release' => '1.4.3'])], $token)->assertJsonPath('data.accepted', 1);
        $this->assertSame(['open', '1.4.3', null], [$group->refresh()->status, $group->last_release, $group->resolved_at]);
    }

    public function test_a_group_first_reported_without_a_token_takes_its_words_from_the_first_signed_in_report(): void
    {
        $this->travelTo('2026-12-21 10:00:00');
        $this->send([$this->report(['message' => 'Call the support line now', 'release' => '9.9.9'])])->assertJsonPath('data.accepted', 1);
        $group = ClientErrorGroup::query()->sole();
        $this->assertSame(['Call the support line now', null, null], [$group->message, $group->last_release, $group->confirmed_at]);

        $this->travelTo('2026-12-21 10:20:00');
        $this->send([$this->report(['message' => 'x is undefined'])], $this->ownerToken())->assertJsonPath('data.accepted', 1);
        $group->refresh();
        $this->assertSame(['x is undefined', '1.4.2', '2026-12-21 10:20:00', '2026-12-21 10:00:00'], [$group->message, $group->last_release, $group->confirmed_at->format('Y-m-d H:i:s'), $group->first_seen_at->format('Y-m-d H:i:s')]);

        // Only the first one: later reports leave the words alone
        $this->send([$this->report(['message' => 'y is undefined'])], $this->manager->createToken('partner-web')->plainTextToken)->assertJsonPath('data.accepted', 1);
        $this->assertSame(['x is undefined', '2026-12-21 10:20:00'], [$group->refresh()->message, $group->confirmed_at->format('Y-m-d H:i:s')]);
    }

    public function test_samples_without_a_token_have_their_own_cap_and_cannot_use_up_the_signed_in_ones(): void
    {
        $token = $this->ownerToken();
        for ($i = 0; $i < 3; $i++) {
            $this->send(array_fill(0, 10, $this->report()), null, self::URL, "198.51.100.{$i}")->assertStatus(202)->assertJsonPath('data.accepted', 10);
        }
        $this->assertSame(3, DB::table('client_error_reports')->count(), 'three anonymous samples per group and hour');
        $this->assertSame(30, ClientErrorGroup::query()->sole()->total);

        for ($i = 0; $i < 3; $i++) {
            $this->send(array_fill(0, 10, $this->report()), $token)->assertStatus(202)->assertJsonPath('data.accepted', 10);
        }
        $this->assertSame(20, DB::table('client_error_reports')->whereNotNull('user_id')->count(), 'the signed-in cap is its own');
        $this->assertSame(23, DB::table('client_error_reports')->count());
    }

    public function test_the_control_centres_app_needs_a_live_control_centre_session_with_two_factor(): void
    {
        $report = $this->report(['app' => 'platform_admin']);
        $member = $this->makeMember(PlatformRole::OPERATOR);
        $token = $this->signIn($member);

        $this->send([$report])->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 0, 'dropped' => 1]]);
        $this->send([$report], $this->ownerToken())->assertStatus(202)->assertJsonPath('data.dropped', 1);
        $this->send([$report], '1|not-a-token')->assertStatus(202)->assertJsonPath('data.dropped', 1);
        $this->assertSame(0, ClientErrorGroup::query()->count());

        $this->send([$report], $token)->assertStatus(202)->assertJsonPath('data.accepted', 1);
        $this->assertSame((int) $member->id, (int) DB::table('client_error_reports')->sole()->user_id);

        // Two-factor switched off since: the session is nobody's, as for the admin API itself
        $member->saveAppAuthenticationSecret(null);
        $this->send([$report], $token)->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 0, 'dropped' => 1]]);
        $this->assertSame(1, ClientErrorGroup::query()->sole()->total);
    }

    // ---- S7 ----

    public function test_a_terminal_and_a_store_send_only_so_many_reports_a_day(): void
    {
        config(['client_errors.limits.device_reports_per_day' => 5, 'client_errors.limits.store_reports_per_day' => 8]);
        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $other = $this->pairTerminal($this->owner, $this->branch);
        $batch = array_fill(0, 3, $this->report(['app' => 'pos_cashier']));

        $this->send($batch, $terminal['token'], self::POS_URL)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 3, 'dropped' => 0]]);
        $this->send($batch, $terminal['token'], self::POS_URL)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 2, 'dropped' => 1]]);
        $this->send($batch, $terminal['token'], self::POS_URL)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 0, 'dropped' => 3]]);
        $this->assertSame(5, ClientErrorGroup::query()->sole()->total);

        // The store's cap covers its terminals and its staff together: 5 + 3 = 8
        $this->send($batch, $other['token'], self::POS_URL)->assertJsonPath('data.accepted', 3);
        $this->send($batch, $other['token'], self::POS_URL)->assertJsonPath('data.accepted', 0);
        $this->send([$this->report()], $this->ownerToken())->assertJsonPath('data.accepted', 0);
        // Somebody of no store is not held by it
        $this->send([$this->report(['app' => 'miniapp'])], $this->customer->createToken('mini-app')->plainTextToken)->assertJsonPath('data.accepted', 1);

        $this->travel(25)->hours();
        $this->send($batch, $terminal['token'], self::POS_URL)->assertJsonPath('data.accepted', 3);
    }

    public function test_an_app_stores_only_so_many_samples_an_hour(): void
    {
        config(['client_errors.limits.samples_per_app_hour' => 4, 'client_errors.limits.anonymous_samples_per_app_hour' => 2]);
        $token = $this->ownerToken();

        $this->send(array_map(fn (int $i) => $this->fresh($i), range(1, 6)), $token)->assertJsonPath('data.accepted', 6);
        $this->assertSame(4, DB::table('client_error_reports')->count());
        $this->assertSame(6, ClientErrorGroup::query()->count(), 'the groups still count every report');

        // Reports without a token have a budget of their own, and another app its own
        $this->send(array_map(fn (int $i) => $this->fresh($i), range(1, 6)))->assertJsonPath('data.accepted', 6);
        $this->assertSame(6, DB::table('client_error_reports')->count());
        $this->send([$this->fresh(7, ['app' => 'miniapp'])], $this->customer->createToken('mini-app')->plainTextToken)->assertJsonPath('data.accepted', 1);
        $this->assertSame(7, DB::table('client_error_reports')->count());
    }

    public function test_the_address_key_of_an_ipv6_caller_is_its_64_bit_network(): void
    {
        $key = ClientErrorLimits::ipKey('2001:db8:1:2::1');

        $this->assertSame($key, ClientErrorLimits::ipKey('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        $this->assertNotSame($key, ClientErrorLimits::ipKey('2001:db8:1:3::1'));
        $this->assertStringNotContainsString('2001', $key);
        // IPv4, also written as an IPv6 address, stays one address
        $this->assertNotSame(ClientErrorLimits::ipKey('203.0.113.77'), ClientErrorLimits::ipKey('203.0.113.78'));
        $this->assertSame(ClientErrorLimits::ipKey('203.0.113.77'), ClientErrorLimits::ipKey('::ffff:203.0.113.77'));
    }

    // ---- S8 ----

    public function test_a_privacy_request_unties_the_persons_samples(): void
    {
        $this->send([$this->report(), $this->report(['type' => 'RangeError'])], $this->ownerToken())->assertJsonPath('data.accepted', 2);
        $this->send([$this->report(['app' => 'miniapp'])], $this->customer->createToken('mini-app')->plainTextToken)->assertJsonPath('data.accepted', 1);

        $this->assertSame(2, app(ClientErrorErasure::class)->count($this->owner->id));
        $this->assertSame(2, app(ClientErrorErasure::class)->forget($this->owner->id));

        $this->assertSame(0, DB::table('client_error_reports')->where('user_id', $this->owner->id)->count());
        $this->assertSame(2, DB::table('client_error_reports')->whereNull('user_id')->whereNull('store_id')->count(), 'the rows stay, tied to nobody and to no store');
        $this->assertSame(1, DB::table('client_error_reports')->where('user_id', $this->customer->id)->count(), 'nobody else\'s rows');
        $this->assertSame(0, app(ClientErrorErasure::class)->forget($this->owner->id));

        // The partial index of the people's samples exists on the parent
        $this->assertSame(1, (int) DB::selectOne("SELECT count(*) AS n FROM pg_indexes WHERE tablename = 'client_error_reports' AND indexdef LIKE '%(user_id) WHERE (user_id IS NOT NULL)%'")->n);
    }

    public function test_the_operator_command_and_the_user_card_action_untie_the_samples_and_record_the_count(): void
    {
        $customer = $this->customer;
        $token = $customer->createToken('mini-app')->plainTextToken;
        $this->send([$this->report(['app' => 'miniapp']), $this->report(['app' => 'miniapp', 'type' => 'RangeError'])], $token)->assertJsonPath('data.accepted', 2);

        $this->artisan('analytics:forget-user', ['user' => (string) $customer->id])->assertSuccessful();
        $this->assertSame(0, DB::table('client_error_reports')->whereNotNull('user_id')->count());
        $this->assertSame(2, AuditLog::where('action', 'cli_analytics_forgotten')->sole()->payload_json['client_error_reports_unlinked']);

        $this->send([$this->report(['app' => 'miniapp'])], $token)->assertJsonPath('data.accepted', 1);
        $support = $this->makeMember(PlatformRole::SUPPORT);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->withToken($this->confirmedSession($support))->withHeader('Idempotency-Key', (string) Str::uuid())
            ->json('POST', "/api/v1/admin/users/{$customer->id}/forget-analytics", ['reason' => "Mijoz so'rovi"])->assertOk();
        $this->assertSame(0, DB::table('client_error_reports')->whereNotNull('user_id')->count());
        $this->assertSame(1, AuditLog::where('action', 'admin.users.analytics_forgotten')->sole()->payload_json['client_error_reports_unlinked']);
    }

    // ---- N1, N2 ----

    public function test_a_status_change_reads_the_old_status_under_a_row_lock_in_one_transaction(): void
    {
        $this->send([$this->report()], $this->ownerToken());
        $group = ClientErrorGroup::query()->sole();
        $token = $this->confirmedSession($this->makeMember(PlatformRole::SUPERADMIN));
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->adminJson('POST', "/monitoring/client-errors/{$group->id}/mute", $token)->assertOk();

        $writes = array_values(array_filter($queries, fn (string $sql) => preg_match('/update\s+"?client_error_groups/i', $sql) === 1));
        $this->assertCount(1, $writes);
        $locks = array_values(array_filter($queries, fn (string $sql) => preg_match('/select .*from "client_error_groups".* for update/is', $sql) === 1));
        $this->assertCount(1, $locks);
        $entry = AuditLog::where('action', 'admin.monitoring.client_error_muted')->sole();
        $this->assertSame([['status' => 'open'], ['status' => 'muted']], [$entry->before, $entry->after]);
        $this->adminJson('POST', "/monitoring/client-errors/{$group->id}/mute", $token)->assertStatus(409);
    }

    public function test_the_lists_counts_are_cached_for_half_a_minute_and_a_text_search_needs_one_status(): void
    {
        $this->send([$this->fresh(1), $this->fresh(2)], $this->ownerToken());
        $token = $this->signIn($this->makeMember(PlatformRole::SUPERADMIN));
        $counts = fn () => $this->adminJson('GET', '/monitoring/client-errors', $token)->assertOk()->json('data.counts');

        $this->assertSame(['open' => 2, 'resolved' => 0, 'muted' => 0], $counts());
        $this->send([$this->fresh(3)], $this->ownerToken());
        $this->assertSame(2, $counts()['open'], 'not counted again within the half minute');
        $this->travel(31)->seconds();
        $this->assertSame(3, $counts()['open']);

        // A status change is seen at once
        $token = $this->confirmedSession($this->makeMember(PlatformRole::SUPERADMIN));
        $this->adminJson('POST', '/monitoring/client-errors/' . ClientErrorGroup::query()->min('id') . '/resolve', $token)->assertOk();
        $this->assertSame(['open' => 2, 'resolved' => 1, 'muted' => 0], $this->adminJson('GET', '/monitoring/client-errors', $token)->json('data.counts'));

        $this->adminJson('GET', '/monitoring/client-errors?status=all&q=Made', $token)->assertStatus(422)->assertJsonValidationErrors('q');
        $this->assertCount(2, $this->adminJson('GET', '/monitoring/client-errors?q=Made', $token)->assertOk()->json('data.data'));
        $this->assertCount(1, $this->adminJson('GET', '/monitoring/client-errors?status=resolved&q=Made', $token)->assertOk()->json('data.data'));

        // An error only ever reported without a token says so
        $this->send([$this->fresh(9)]);
        $rows = collect($this->adminJson('GET', '/monitoring/client-errors?per_page=100', $token)->json('data.data'));
        $this->assertSame([true, false, false], $rows->pluck('anonymous_only')->all());
    }
}
