<?php

namespace Tests\Feature\ClientErrors;

use App\Domain\ClientErrors\ClientErrorCounters;
use App\Domain\ClientErrors\ClientErrorLimits;
use App\Domain\Realtime\ChangeRevision;
use App\Enums\PlatformRole;
use App\Models\ClientErrorGroup;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Feature\AccessFixtures;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.3, A.4): POST /api/v1/client-errors and POST /api/v1/pos/client-errors.
 * An app's error reports are scrubbed, grouped by fingerprint and stored as capped samples; who sent one comes from
 * the token alone; nothing identifying (address, User-Agent, phone, token, e-mail) reaches the database; nothing a
 * polled screen reads moves, and the limits are the endpoints' own.
 */
class ClientErrorIngestionTest extends TestCase
{
    use AccessFixtures;
    use AdminFixtures;
    use RefreshDatabase;

    private const URL = '/api/v1/client-errors';

    private const POS_URL = '/api/v1/pos/client-errors';

    private const IP = '203.0.113.77';

    private const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Chrome/130 SecretAgent';

    private const STACK = "TypeError: Cannot read properties of undefined (reading 'total')\n    at OrderCard (https://partner.rizqim.uz/_next/static/chunks/app/orders/page-3f2a1b9c0d4e5f6a.js:1:1234)\n    at render (https://partner.rizqim.uz/_next/static/chunks/framework-0a1b2c3d.js:9:65432)";

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->setUpLifecycleStore();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function report(array $overrides = []): array
    {
        return array_merge([
            'app' => 'partner_web',
            'release' => '1.4.2',
            'platform' => 'web',
            'type' => 'TypeError',
            'message' => "Cannot read properties of undefined (reading 'total')",
            'stack' => self::STACK,
            'path' => '/orders/15234?tab=pay',
            'context' => ['screen' => 'orders', 'online' => true],
        ], $overrides);
    }

    /**
     * @param  list<mixed>  $reports
     */
    private function send(array $reports, ?string $token = null, string $url = self::URL): \Illuminate\Testing\TestResponse
    {
        return $this->withBearer($token)
            ->withServerVariables(['REMOTE_ADDR' => self::IP])
            ->withHeader('User-Agent', self::USER_AGENT)
            ->json('POST', $url, ['reports' => $reports]);
    }

    private function allStoredText(): string
    {
        return json_encode([
            DB::table('client_error_groups')->get()->all(),
            DB::table('client_error_reports')->get()->all(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function test_a_report_without_a_token_is_stored_scrubbed_grouped_and_tied_to_nobody(): void
    {
        $this->travelTo('2026-12-21 10:15:30');

        $this->send([$this->report()])
            ->assertStatus(202)
            ->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 1, 'dropped' => 0]]);

        $group = ClientErrorGroup::query()->sole();
        // (fix B, B2) a report without a token does not set the group's release, and the group is unconfirmed
        $this->assertSame(['partner_web', 'TypeError', "Cannot read properties of undefined (reading 'total')", null, 1, 'open', null], [$group->app, $group->type, $group->message, $group->last_release, $group->total, $group->status, $group->confirmed_at]);
        $this->assertSame(40, strlen($group->fingerprint));
        $this->assertSame('2026-12-21 10:15:30', $group->first_seen_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-21 10:15:30', $group->last_seen_at->format('Y-m-d H:i:s'));

        $sample = DB::table('client_error_reports')->sole();
        $this->assertSame((int) $group->id, (int) $sample->group_id);
        $this->assertSame(['2026-12-21 10:15:30', '1.4.2', 'web', '/orders/:id'], [$sample->received_at, $sample->release, $sample->platform, $sample->path]);
        $this->assertStringContainsString('page-3f2a1b9c0d4e5f6a.js:1:1234', $sample->stack);
        $this->assertEquals(['screen' => 'orders', 'online' => true], json_decode($sample->context, true));
        $this->assertSame([null, null, null], [$sample->user_id, $sample->store_id, $sample->device_id]);

        // The columns are exactly the plan's: nothing can hold an address or a User-Agent
        $this->assertSame(
            ['context', 'device_id', 'group_id', 'id', 'path', 'platform', 'received_at', 'release', 'stack', 'store_id', 'user_id'],
            collect(DB::select("SELECT column_name FROM information_schema.columns WHERE table_name = 'client_error_reports' ORDER BY column_name"))->pluck('column_name')->all(),
        );
        $stored = $this->allStoredText();
        $this->assertStringNotContainsString(self::IP, $stored);
        $this->assertStringNotContainsString('SecretAgent', $stored);
    }

    public function test_phones_tokens_bearer_headers_init_data_and_emails_never_reach_the_database(): void
    {
        $secrets = [
            'phone' => '+998901234567',
            'local phone' => '935551234',
            'spaced phone' => '90 123 45 67',
            'bearer' => '12|abcdefghijklmnopqrstuvwxyz0123456789ABCD',
            'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.SflKxwRJSMeKKF2QT4fwpMeJf36POk6yJV_adQssw5c',
            'bot token' => '123456789:AAHsecretbottokenvalue_1234567890abcdef',
            'init data hash' => 'c501b71e775f74ce10e377dea85a7ea24ecd640b223ea86dfe453e0eaed2e2b2',
            'init data user' => '279058397',
            'email' => 'aziz.karimov@example.uz',
            'card' => '8600123456789012',
            'telegram id' => '5123456789',
            'name in a query' => 'Karimov',
        ];
        $initData = 'query_id=AAHdF6IQAAAAAN0XohDhrOrc&user=%7B%22id%22%3A' . $secrets['init data user'] . '%2C%22first_name%22%3A%22Aziz%22%7D&auth_date=1662771648&hash=' . $secrets['init data hash'];

        $this->send([
            $this->report([
                'type' => 'ApiError ' . $secrets['phone'],
                'message' => "Request failed for {$secrets['phone']} ({$secrets['email']}), Authorization: Bearer {$secrets['bearer']}, card {$secrets['card']}",
                'stack' => "Error: sign-in failed for {$secrets['local phone']} / {$secrets['spaced phone']}\n"
                    . "    at login (https://partner.rizqim.uz/login?phone={$secrets['local phone']}&name=Aziz+{$secrets['name in a query']}:10:5)\n"
                    . "    at tg (https://app.rizqim.uz/#tgWebAppData=" . rawurlencode($initData) . ")\n"
                    . "    at send (https://api.telegram.org/bot{$secrets['bot token']}/sendMessage)\n"
                    . "    token={$secrets['jwt']} initData: {$initData} user {$secrets['telegram id']}",
                'path' => "https://partner.rizqim.uz/customers/{$secrets['phone']}/edit?email={$secrets['email']}#tgWebAppData=" . rawurlencode($initData),
                'release' => $secrets['phone'],
                'platform' => $secrets['email'],
                'context' => [
                    'phone' => $secrets['phone'],
                    'note' => "call {$secrets['local phone']}, mail {$secrets['email']}",
                    'initData' => $initData,
                    'authorization' => 'Bearer ' . $secrets['bearer'],
                    'email' => $secrets['email'],
                    'telegram_id' => (int) $secrets['telegram id'],
                    'attempt' => (int) $secrets['telegram id'],
                    'url' => "https://partner.rizqim.uz/login?phone={$secrets['local phone']}",
                ],
            ]),
        ])->assertStatus(202)->assertJsonPath('data.accepted', 1);

        $this->assertSame(1, DB::table('client_error_reports')->count());
        $stored = $this->allStoredText();
        foreach ($secrets as $what => $secret) {
            $this->assertStringNotContainsString($secret, $stored, "the {$what} was stored");
        }
        foreach (['AAHdF6IQAAAAAN0XohDhrOrc', 'tgWebAppData', 'first_name', 'Aziz', '99890', '1234567'] as $fragment) {
            $this->assertStringNotContainsString($fragment, $stored);
        }

        $sample = DB::table('client_error_reports')->sole();
        $this->assertSame('/customers/:id/edit', $sample->path);
        $this->assertSame([null, null], [$sample->release, $sample->platform]);
        // What a developer needs is still there
        $this->assertStringContainsString('sign-in failed', $sample->stack);
        $this->assertStringContainsString('partner.rizqim.uz/login:10:5', $sample->stack);
        $this->assertStringContainsString('Request failed for', ClientErrorGroup::query()->sole()->message);
    }

    public function test_the_caller_comes_from_the_token_never_from_the_body(): void
    {
        $body = fn (string $app) => [$this->report(['app' => $app, 'user_id' => 999, 'store_id' => 999, 'device_id' => 999, 'context' => ['user_id' => 999]])];

        // A member of staff: the user and their store
        $this->send($body('partner_web'), $this->owner->createToken('partner-web')->plainTextToken)->assertStatus(202)->assertJsonPath('data.accepted', 1);
        // A customer of the Mini App: the user, no store
        $this->send($body('miniapp'), $this->customer->createToken('mini-app')->plainTextToken)->assertStatus(202)->assertJsonPath('data.accepted', 1);
        // A token that is no good at all: a report of nobody
        $this->send($body('partner_web'), '1|not-a-token')->assertStatus(202)->assertJsonPath('data.accepted', 1);

        $this->assertEquals([
            [$this->owner->id, $this->store->id, null],
            [$this->customer->id, null, null],
            [null, null, null],
        ], DB::table('client_error_reports')->orderBy('id')->get()->map(fn ($r) => [$r->user_id, $r->store_id, $r->device_id])->all());
    }

    public function test_a_control_centre_session_is_recognised_without_counting_as_its_activity(): void
    {
        $member = $this->makeMember(PlatformRole::OPERATOR);
        $token = $this->signIn($member);
        $row = PersonalAccessToken::findToken($token);
        $idleSince = now()->subMinutes(40);
        $row->forceFill(['last_used_at' => $idleSince])->save();

        $this->send([$this->report(['app' => 'platform_admin'])], $token)->assertStatus(202)->assertJsonPath('data.accepted', 1);

        $sample = DB::table('client_error_reports')->sole();
        $this->assertSame([(int) $member->id, null, null], [(int) $sample->user_id, $sample->store_id, $sample->device_id]);
        $this->assertSame($idleSince->format('Y-m-d H:i:s'), $row->refresh()->last_used_at->format('Y-m-d H:i:s'), 'an error report does not keep an idle admin session alive');

        // An expired session is nobody (and its row is not deleted by a report)
        $row->forceFill(['last_used_at' => now()->subMinutes(90)])->save();
        // (fix B, B2: and the control centre's app is taken from nobody)
        $this->send([$this->report(['app' => 'platform_admin', 'type' => 'RangeError'])], $token)->assertStatus(202)->assertJsonPath('data.dropped', 1);
        $this->send([$this->report(['type' => 'RangeError'])], $token)->assertStatus(202)->assertJsonPath('data.accepted', 1);
        $this->assertNull(DB::table('client_error_reports')->orderByDesc('id')->first()->user_id);
        $this->assertNotNull(PersonalAccessToken::find($row->id));
    }

    public function test_the_pos_endpoint_needs_a_terminal_token_and_ties_the_report_to_the_terminal(): void
    {
        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $report = $this->report(['app' => 'pos_cashier', 'platform' => 'android 14', 'release' => '2.3.1+45', 'path' => 'CheckoutScreen', 'stack' => "#0      CartBloc.add (package:pos_cashier/cart/cart_bloc.dart:118:7)\n#1      main (package:pos_cashier/main.dart:10:5)"]);

        $this->send([$report], null, self::POS_URL)->assertUnauthorized();
        $this->send([$report], $this->owner->createToken('partner-web')->plainTextToken, self::POS_URL)->assertUnauthorized();
        $this->assertSame(0, DB::table('client_error_groups')->count());

        $this->send([$report], $terminal['token'], self::POS_URL)
            ->assertStatus(202)
            ->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 1, 'dropped' => 0]]);

        $sample = DB::table('client_error_reports')->sole();
        $this->assertSame([null, (int) $this->store->id, (int) $terminal['device']->id], [$sample->user_id, (int) $sample->store_id, (int) $sample->device_id]);
        $this->assertSame(['android 14', '2.3.1+45', 'CheckoutScreen'], [$sample->platform, $sample->release, $sample->path]);
        $this->assertSame('pos_cashier', ClientErrorGroup::query()->sole()->app);
    }

    public function test_a_pos_batch_sent_again_with_its_idempotency_key_is_counted_once(): void
    {
        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $reports = [$this->report(['app' => 'pos_waiter']), $this->report(['app' => 'pos_waiter'])];
        $send = fn (?string $key) => $this->withBearer($terminal['token'])->withHeaders($key === null ? [] : ['Idempotency-Key' => $key])->json('POST', self::POS_URL, ['reports' => $reports]);

        $send('7d2f8a3c-1b4e-4c6a-9f0d-2e5b8c7a1f30')->assertStatus(202)->assertJsonPath('data.accepted', 2);
        $send('7d2f8a3c-1b4e-4c6a-9f0d-2e5b8c7a1f30')->assertStatus(202)->assertJsonPath('data.accepted', 2)->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(2, ClientErrorGroup::query()->sole()->total);
        $this->assertSame(2, DB::table('client_error_reports')->count());

        // Without a key (or with a new one) it is a new batch
        $send(null)->assertStatus(202);
        $this->assertSame(4, ClientErrorGroup::query()->sole()->total);
    }

    public function test_each_endpoint_takes_only_its_own_apps(): void
    {
        $terminal = $this->pairTerminal($this->owner, $this->branch);

        $this->send([$this->report(['app' => 'pos_cashier']), $this->report(['app' => 'pos_kds'])])->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 0, 'dropped' => 2]]);
        $this->send([$this->report(['app' => 'partner_web']), $this->report(['app' => 'platform_admin']), $this->report(['app' => 'miniapp'])], $terminal['token'], self::POS_URL)
            ->assertStatus(202)->assertJsonPath('data.dropped', 3);
        // A terminal token on the web endpoint is nobody's: the report is taken, tied to no terminal
        $this->send([$this->report()], $terminal['token'])->assertStatus(202)->assertJsonPath('data.accepted', 1);

        $this->assertSame(['partner_web'], ClientErrorGroup::query()->pluck('app')->all());
        $this->assertNull(DB::table('client_error_reports')->sole()->device_id);

        foreach (['pos_cashier', 'pos_waiter', 'pos_kds', 'pos_display'] as $app) {
            $this->send([$this->report(['app' => $app])], $terminal['token'], self::POS_URL)->assertStatus(202)->assertJsonPath('data.accepted', 1);
        }
        $this->assertSame(5, ClientErrorGroup::query()->count());
    }

    public function test_the_same_error_is_one_group_whatever_the_host_build_position_or_message_numbers(): void
    {
        $token = $this->owner->createToken('partner-web')->plainTextToken;
        $this->travelTo('2026-12-21 10:00:00');
        $this->send([$this->report()], $token)->assertStatus(202);

        $this->travelTo('2026-12-21 11:30:00');
        $again = str_replace(['partner.rizqim.uz', '3f2a1b9c0d4e5f6a', '0a1b2c3d', ':1:1234', ':9:65432'], ['staging.rizqim.uz', 'aaaabbbbccccdddd', '99887766', ':1:77', ':3:1'], self::STACK);
        $this->send([
            $this->report(['stack' => $again, 'release' => '1.4.3', 'message' => 'another wording']),
            $this->report(['stack' => $again, 'release' => null]),
            $this->report(['type' => 'RangeError']),
            $this->report(['app' => 'miniapp']),
        ], $token)->assertStatus(202)->assertJsonPath('data.accepted', 4);

        $groups = ClientErrorGroup::query()->orderBy('id')->get();
        $this->assertCount(3, $groups);
        $first = $groups[0];
        $this->assertSame([3, '1.4.3', "Cannot read properties of undefined (reading 'total')"], [$first->total, $first->last_release, $first->message], 'the first report names the group; the newest release is kept');
        $this->assertSame(['2026-12-21 10:00:00', '2026-12-21 11:30:00'], [$first->first_seen_at->format('Y-m-d H:i:s'), $first->last_seen_at->format('Y-m-d H:i:s')]);
        $this->assertSame(3, DB::table('client_error_reports')->where('group_id', $first->id)->count());
        $this->assertSame([['miniapp', 'TypeError', 1], ['partner_web', 'RangeError', 1]], [[$groups[1]->app, $groups[1]->type, $groups[1]->total], [$groups[2]->app, $groups[2]->type, $groups[2]->total]]);

        // Without a stack the message decides, its numbers blanked
        $this->send([
            $this->report(['stack' => null, 'type' => 'ApiError', 'message' => 'Order 15 not found']),
            $this->report(['stack' => null, 'type' => 'ApiError', 'message' => 'Order 2731 not found']),
            $this->report(['stack' => null, 'type' => null, 'message' => 'Printer offline']),
        ])->assertStatus(202)->assertJsonPath('data.accepted', 3);
        $this->assertSame(2, ClientErrorGroup::query()->where('type', 'ApiError')->value('total'));
        $this->assertSame('Printer offline', ClientErrorGroup::query()->where('type', 'Error')->value('message'));
    }

    public function test_at_most_twenty_samples_per_group_and_hour_are_stored_the_rest_only_count(): void
    {
        $this->travelTo('2026-12-21 10:05:00');
        config(['client_errors.limits.user_per_minute' => 1000, 'client_errors.limits.user_per_day' => 1000]);
        $token = $this->owner->createToken('partner-web')->plainTextToken;

        for ($i = 0; $i < 3; $i++) {
            $this->send(array_fill(0, 9, $this->report()), $token)->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 9, 'dropped' => 0]]);
        }
        $group = ClientErrorGroup::query()->sole();
        $this->assertSame(27, $group->total);
        $this->assertSame(20, DB::table('client_error_reports')->count(), '9 + 9 + the 2 that still fit');

        // Another group has its own cap; the next hour starts again
        $this->send([$this->report(['type' => 'RangeError'])], $token)->assertStatus(202);
        $this->assertSame(21, DB::table('client_error_reports')->count());
        $this->travelTo('2026-12-21 11:00:01');
        $this->send([$this->report()], $token)->assertStatus(202);
        $this->assertSame(22, DB::table('client_error_reports')->count());
        $this->assertSame(28, $group->refresh()->total);
        $this->assertSame([(int) $group->id => 28], app(ClientErrorCounters::class)->last24h([(int) $group->id]), 'the 24 hour figure counts every report, not the stored samples');
    }

    public function test_a_resolved_group_reported_again_is_open_again_and_a_muted_one_stays_muted(): void
    {
        $token = $this->owner->createToken('partner-web')->plainTextToken;
        $this->send([$this->report(), $this->report(['type' => 'RangeError'])], $token)->assertStatus(202);
        [$resolved, $muted] = ClientErrorGroup::query()->orderBy('id')->get()->all();
        $resolved->forceFill(['status' => 'resolved', 'resolved_by' => $this->owner->id, 'resolved_at' => now()])->save();
        $muted->forceFill(['status' => 'muted'])->save();

        $this->send([$this->report(), $this->report(['type' => 'RangeError'])], $token)->assertStatus(202)->assertJsonPath('data.accepted', 2);

        $this->assertSame(['open', null, null, 2], [$resolved->refresh()->status, $resolved->resolved_by, $resolved->resolved_at, $resolved->total]);
        $this->assertSame(['muted', 2], [$muted->refresh()->status, $muted->total]);
        // The alert's counter leaves the muted group's reports out
        $this->assertSame(3, app(ClientErrorCounters::class)->appCount(\App\Domain\ClientErrors\ClientErrorApp::PARTNER_WEB, 15));
    }

    public function test_new_fingerprints_past_the_apps_hourly_cap_are_dropped_known_groups_still_count(): void
    {
        config(['client_errors.limits.new_groups.anonymous_per_app_hour' => 3]);

        $this->send(array_map(fn (int $i) => $this->report(['stack' => null, 'type' => "Made{$this->letters($i)}Up"]), range(1, 5)))
            ->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 3, 'dropped' => 2]]);
        $this->assertSame(3, ClientErrorGroup::query()->count());

        // A group that exists is not a new one; another app has its own cap
        $known = ClientErrorGroup::query()->orderBy('id')->first();
        $this->send([$this->report(['stack' => null, 'type' => $known->type]), $this->report(['app' => 'miniapp', 'stack' => null, 'type' => 'Fresh'])])
            ->assertStatus(202)->assertJsonPath('data.accepted', 2);
        // (the budgets per class of caller and per address: ClientErrorHardeningTest)
        $this->assertSame(2, $known->refresh()->total);
        $this->assertSame(4, ClientErrorGroup::query()->count());
    }

    private function letters(int $i): string
    {
        return str_repeat(chr(64 + $i), 3);
    }

    public function test_malformed_reports_are_dropped_and_a_malformed_envelope_is_refused(): void
    {
        $this->send([
            'a string',
            ['not', 'an', 'object'],
            $this->report(['app' => 'unknown_app']),
            $this->report(['app' => ['partner_web']]),
            $this->report(['type' => null, 'message' => null]),
            $this->report(['type' => '   ', 'message' => '']),
            // Odd optional fields are never a reason to drop: they are just not kept
            $this->report(['stack' => ['x'], 'path' => 5, 'context' => 'screen=orders', 'release' => ['1'], 'platform' => 7, 'extra' => 'ignored']),
        ])->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 1, 'dropped' => 6]]);

        $sample = DB::table('client_error_reports')->sole();
        $this->assertSame([null, null, null, null, null], [$sample->stack, $sample->path, $sample->context, $sample->release, $sample->platform]);

        foreach ([
            'no reports' => [],
            'reports not a list' => ['reports' => ['a' => $this->report()]],
            'empty' => ['reports' => []],
            'too many' => ['reports' => array_fill(0, 11, $this->report())],
            'unknown top-level field' => ['reports' => [$this->report()], 'user_id' => 5],
        ] as $name => $body) {
            $this->withBearer(null)->json('POST', self::URL, $body)->assertStatus(422, $name);
        }
        $this->assertSame(1, DB::table('client_error_reports')->count());
    }

    public function test_long_fields_are_cut_and_a_body_over_the_cap_is_refused(): void
    {
        $this->send([$this->report([
            'type' => str_repeat('Xy', 200),
            'message' => str_repeat('so ', 400),
            'stack' => str_repeat("    at fn (app.js:1:1)\n", 2000),
            'path' => '/' . str_repeat('ab/', 200),
            'context' => array_fill_keys(array_map(fn (int $i) => "k{$i}", range(1, 40)), str_repeat('x', 300)),
        ])])->assertStatus(202)->assertJsonPath('data.accepted', 1);

        $group = ClientErrorGroup::query()->sole();
        $sample = DB::table('client_error_reports')->sole();
        $this->assertSame(120, strlen($group->type));
        $this->assertLessThanOrEqual(500, strlen($group->message));
        $this->assertLessThanOrEqual(8192, strlen($sample->stack));
        $this->assertGreaterThan(8000, strlen($sample->stack));
        $this->assertLessThanOrEqual(200, strlen($sample->path));
        $this->assertLessThanOrEqual(1024, strlen($sample->context));

        config(['client_errors.limits.max_body_bytes' => 2000]);
        $this->send([$this->report(['stack' => str_repeat('x', 3000)])])
            ->assertStatus(413)->assertJsonPath('data.reason', 'payload_too_large');
        $this->assertSame(1, DB::table('client_error_reports')->count());
    }

    public function test_switched_off_nothing_is_stored(): void
    {
        config(['client_errors.enabled' => false]);
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->send([$this->report(), $this->report()])->assertStatus(202)->assertExactJson(['success' => true, 'message' => '', 'data' => ['accepted' => 0, 'dropped' => 2]]);

        $this->assertSame([], array_values(array_filter($queries, fn (string $sql) => str_contains($sql, 'client_error'))));
        $this->assertSame(0, ClientErrorGroup::query()->count());
    }

    public function test_a_batch_costs_one_read_one_upsert_per_group_and_one_insert_and_moves_no_change_token(): void
    {
        $token = $this->owner->createToken('partner-web')->plainTextToken;
        $revisions = app(ChangeRevision::class);
        $before = [$revisions->user($this->owner->id), $revisions->store($this->store->id), $revisions->branch($this->branch->id)];

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query->sql;
        });
        $this->send([$this->report(), $this->report(), $this->report(['type' => 'RangeError']), $this->report(['type' => 'SyntaxError'])], $token)
            ->assertStatus(202)->assertJsonPath('data.accepted', 4);

        $own = array_values(array_filter($queries, fn (string $sql) => str_contains($sql, 'client_error')));
        $this->assertCount(8, $own, implode("\n", $own));
        // The one batch read plus one read-back of (id, status) per group
        $this->assertSame(4, count(array_filter($own, fn (string $sql) => str_starts_with($sql, 'select'))));
        $this->assertSame(3, count(array_filter($own, fn (string $sql) => str_starts_with($sql, 'insert into "client_error_groups"'))));
        $this->assertSame(1, count(array_filter($own, fn (string $sql) => str_starts_with($sql, 'insert into "client_error_reports"'))));
        $this->assertSame([], array_values(array_filter($queries, fn (string $sql) => preg_match('/^\s*(create|alter|drop|lock)\b/i', $sql) === 1)), 'no DDL and no table lock');

        $this->assertSame($before, [$revisions->user($this->owner->id), $revisions->store($this->store->id), $revisions->branch($this->branch->id)], 'no ETag moves');
        // Its own limiter only: the `api` limit that guards the order and payment calls is not spent
        $this->assertSame(0, RateLimiter::attempts(md5('api' . 'user:' . $this->owner->id)));
    }

    public function test_a_month_not_attached_yet_lands_in_default(): void
    {
        $this->travelTo(now()->addMonths(8));

        $this->send([$this->report()])->assertStatus(202)->assertJsonPath('data.accepted', 1);

        $this->assertSame('client_error_reports_default', DB::selectOne('SELECT tableoid::regclass::text AS p FROM client_error_reports')->p);
    }

    public function test_a_signed_in_caller_is_limited_per_user_and_an_anonymous_one_per_address_and_stricter(): void
    {
        config(['client_errors.limits.user_per_minute' => 3, 'client_errors.limits.anonymous_per_minute' => 2]);
        $owner = $this->owner->createToken('partner-web')->plainTextToken;
        $manager = $this->manager->createToken('partner-web')->plainTextToken;

        for ($i = 0; $i < 2; $i++) {
            $this->send([$this->report()])->assertStatus(202);
        }
        $this->send([$this->report()])->assertStatus(429);
        // The signed-in people behind the same address have their own buckets
        for ($i = 0; $i < 3; $i++) {
            $this->send([$this->report()], $owner)->assertStatus(202);
        }
        $this->send([$this->report()], $owner)->assertStatus(429);
        $this->send([$this->report()], $manager)->assertStatus(202);
        // Another address without a token
        $this->withBearer(null)->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->json('POST', self::URL, ['reports' => [$this->report()]])->assertStatus(202);

        $this->travel(61)->seconds();
        $this->send([$this->report()])->assertStatus(202);
    }

    public function test_the_daily_limits_and_the_terminals_limit(): void
    {
        config(['client_errors.limits.user_per_minute' => 100, 'client_errors.limits.anonymous_per_minute' => 100, 'client_errors.limits.user_per_day' => 4, 'client_errors.limits.anonymous_per_day' => 3, 'client_errors.limits.device_per_minute' => 2]);
        $owner = $this->owner->createToken('partner-web')->plainTextToken;

        for ($i = 0; $i < 3; $i++) {
            $this->send([$this->report()])->assertStatus(202);
        }
        $this->send([$this->report()])->assertStatus(429);
        for ($i = 0; $i < 4; $i++) {
            $this->send([$this->report()], $owner)->assertStatus(202);
        }
        $this->send([$this->report()], $owner)->assertStatus(429);
        $this->travel(2)->hours();
        $this->send([$this->report()])->assertStatus(429);
        $this->send([$this->report()], $owner)->assertStatus(429);

        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $other = $this->pairTerminal($this->owner, $this->branch);
        $report = $this->report(['app' => 'pos_cashier']);
        $this->send([$report], $terminal['token'], self::POS_URL)->assertStatus(202);
        $this->send([$report], $terminal['token'], self::POS_URL)->assertStatus(202);
        $this->send([$report], $terminal['token'], self::POS_URL)->assertStatus(429);
        $this->send([$report], $other['token'], self::POS_URL)->assertStatus(202);

        $this->travel(25)->hours();
        $this->send([$this->report()])->assertStatus(202);
    }

    public function test_no_limiter_key_holds_the_address(): void
    {
        $key = ClientErrorLimits::ipKey(self::IP);

        $this->assertStringNotContainsString(self::IP, $key);
        $this->assertSame($key, ClientErrorLimits::ipKey(self::IP));
        $this->assertNotSame($key, ClientErrorLimits::ipKey('203.0.113.78'));
        $this->assertNotSame($key, \App\Domain\Analytics\AnalyticsLimits::ipKey(self::IP));
        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $this->assertNotSame($key, ClientErrorLimits::ipKey(self::IP), 'keyed with the app key: not a plain hash of the address');
    }
}
