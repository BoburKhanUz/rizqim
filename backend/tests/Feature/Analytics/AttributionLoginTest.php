<?php

namespace Tests\Feature\Analytics;

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\QueryException;
use App\Services\Admin\Marketing\Campaigns;
use App\Domain\Analytics\StartParam;
use App\Domain\Analytics\StartKind;
use App\Domain\Analytics\Attribution\Touch;
use App\Domain\Analytics\Attribution\AttributionRecorder;
use App\Domain\Analytics\Attribution\LaunchMarker;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * T3 step 4 (docs/ANALYTICS_PLAN.md 4-qadam, plan row 4): campaign and store-link attribution at the Mini App sign-in
 * (POST /auth/telegram).
 *
 * The rules pinned here: only the start_param inside Telegram's SIGNED initData attributes (a value in the request
 * body never does); first touch, written only when the account is created; staff invites and referral tokens are
 * never stored as a campaign; a store's own bot attributes nothing; an unknown / off / ended code attributes nothing
 * and answers the same; the recorder can never fail a sign-in; with attribution off nothing is read or written; an
 * existing user's ordinary sign-in costs no extra query and no cache write.
 */
class AttributionLoginTest extends TestCase
{
    use AttributionFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTelegramBot();
        config(['analytics.attribution.enabled' => true]);
    }

    public function test_a_signed_campaign_launch_attributes_the_new_customer_once(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');

        $this->telegramLogin(7300001, signed: 'c_tg_ads_1')->assertOk()
            ->assertJsonPath('data.start.kind', 'campaign')
            ->assertJsonPath('data.start.store_uuid', null);

        $row = $this->attributionOf(7300001);
        $this->assertNotNull($row);
        $this->assertSame($campaign->id, (int) $row->campaign_id);
        $this->assertNull($row->store_id);
        $this->assertNull($row->referrer_user_id);
        $this->assertSame(1, (int) $row->start_kind, 'campaign');
        $this->assertSame(1, (int) $row->source, 'Mini App sign-in');
        $this->assertSame(1, DB::table('user_attributions')->count());
        // The code is compared lower-case
        $this->telegramLogin(7300002, signed: 'C_TG_Ads_1')->assertOk();
        $this->assertSame($campaign->id, (int) $this->attributionOf(7300002)->campaign_id);
    }

    public function test_a_start_param_in_the_request_body_never_attributes(): void
    {
        $this->makeCampaign('tg_ads_1');

        // Forged: no signed start_param, the client just claims a campaign in the body
        $this->telegramLogin(7300010, signed: null, body: 'c_tg_ads_1')->assertOk()
            ->assertJsonPath('data.start.kind', 'none')
            ->assertJsonPath('data.start.store_uuid', null);

        $this->assertDatabaseHas('users', ['telegram_id' => '7300010']);
        $this->assertSame(0, DB::table('user_attributions')->count());
        $this->assertNull(LaunchMarker::get((int) User::where('telegram_id', '7300010')->value('id')));

        // The same with a store link in the body
        $store = $this->makeLinkStore();
        $this->telegramLogin(7300011, signed: null, body: 's_' . $store->uuid)->assertOk()->assertJsonPath('data.start.store_uuid', null);
        $this->assertSame(0, DB::table('user_attributions')->count());
    }

    public function test_a_forged_body_next_to_a_signed_value_is_ignored_the_signed_one_counts(): void
    {
        $real = $this->makeCampaign('real_one');
        $this->makeCampaign('forged_one');

        $this->telegramLogin(7300020, signed: 'c_real_one', body: 'c_forged_one')->assertOk()->assertJsonPath('data.start.kind', 'campaign');

        $this->assertSame($real->id, (int) $this->attributionOf(7300020)->campaign_id);
        $this->assertSame(1, DB::table('user_attributions')->count());
    }

    public function test_first_touch_a_later_sign_in_never_changes_or_adds_a_row(): void
    {
        $first = $this->makeCampaign('first_one');
        $this->makeCampaign('second_one');

        $this->telegramLogin(7300030, signed: 'c_first_one')->assertOk();
        $before = (array) $this->attributionOf(7300030);

        $this->travel(2)->days();
        $this->telegramLogin(7300030, signed: 'c_second_one')->assertOk()->assertJsonPath('data.start.kind', 'campaign');
        $this->telegramLogin(7300030)->assertOk();

        $this->assertSame($before, (array) $this->attributionOf(7300030));
        $this->assertSame($first->id, (int) $this->attributionOf(7300030)->campaign_id);
        $this->assertSame(1, DB::table('user_attributions')->count());
    }

    public function test_an_existing_user_opening_a_campaign_link_gets_no_row_only_the_launch_marker(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');
        $this->telegramLogin(7300040)->assertOk();
        $userId = (int) User::where('telegram_id', '7300040')->value('id');
        $this->assertSame(0, DB::table('user_attributions')->count(), 'organic: no row');

        $this->telegramLogin(7300040, signed: 'c_tg_ads_1')->assertOk()->assertJsonPath('data.start.kind', 'campaign');

        $this->assertSame(0, DB::table('user_attributions')->count());
        // Last touch of the session only: what an app_open's campaign claim is checked against
        $this->assertSame(['kind' => 'campaign', 'campaign_id' => $campaign->id, 'store_id' => null], LaunchMarker::get($userId));
    }

    public function test_an_unknown_switched_off_ended_or_not_started_code_attributes_nothing_and_answers_the_same(): void
    {
        $this->makeCampaign('off_one', ['is_active' => false]);
        $this->makeCampaign('ended_one', ['ends_at' => now()->subHour()]);
        $this->makeCampaign('future_one', ['starts_at' => now()->addDay()]);
        $this->makeCampaign('live_one');

        $answers = [];
        foreach (['c_nosuch_code' => 7300050, 'c_off_one' => 7300051, 'c_ended_one' => 7300052, 'c_future_one' => 7300053, 'c_live_one' => 7300054] as $param => $telegramId) {
            $response = $this->telegramLogin($telegramId, signed: $param)->assertOk();
            $answers[$param] = $response->json('data.start');
            $this->assertSame(['token', 'user', 'store', 'sms_verification_required', 'start'], array_keys($response->json('data')));
        }

        // Nothing in the answer tells a live code from one that does not exist
        $this->assertSame(1, count(array_unique(array_map('json_encode', $answers))));
        $this->assertSame(['kind' => 'campaign', 'store_uuid' => null], $answers['c_nosuch_code']);

        $this->assertSame(1, DB::table('user_attributions')->count());
        $this->assertNotNull($this->attributionOf(7300054));
        foreach ([7300050, 7300051, 7300052, 7300053] as $telegramId) {
            $this->assertDatabaseHas('users', ['telegram_id' => (string) $telegramId]);
            $this->assertNull($this->attributionOf($telegramId));
            $this->assertNull(LaunchMarker::get((int) User::where('telegram_id', (string) $telegramId)->value('id')));
        }
    }

    public function test_a_staff_invite_is_never_stored_as_a_campaign_or_anything_else(): void
    {
        $store = $this->makeLinkStore('Xodim Oshxona');
        $token = (string) Str::uuid();
        $placeholder = User::create(['name' => 'Kassir', 'telegram_id' => 'temp_' . Str::random(8), 'store_id' => $store->id, 'role' => UserRole::CASHIER]);
        $placeholder->forceFill(['telegram_invite_token' => $token])->save();

        // Signed by Telegram, and in the body as the Mini App sends it
        $this->telegramLogin(7300060, signed: 'invite_' . $token, body: 'invite_' . $token)->assertOk()
            ->assertJsonPath('data.user.role', UserRole::CASHIER->value)
            ->assertJsonPath('data.start.kind', 'none');

        $this->assertSame(0, DB::table('user_attributions')->count());
        $this->assertSame(0, DB::table('pending_attributions')->count());
        $this->assertSame(0, DB::table('campaigns')->count());
        $this->assertNull(LaunchMarker::get((int) $placeholder->id));

        // A bare token (no prefix) and an unused invite token: a new customer is created, nothing is attributed
        $this->telegramLogin(7300061, signed: (string) Str::uuid())->assertOk()->assertJsonPath('data.user.role', UserRole::CUSTOMER->value);
        $this->telegramLogin(7300062, signed: 'invite_' . Str::uuid())->assertOk();
        $this->assertSame(0, DB::table('user_attributions')->count());
    }

    public function test_a_referral_link_is_kept_as_a_referral_never_as_a_campaign(): void
    {
        $this->makeCampaign('tg_ads_1');
        $referrer = User::create(['name' => 'Do\'st', 'telegram_id' => '7300070', 'role' => UserRole::CUSTOMER]);

        $this->telegramLogin(7300071, signed: 'rizqim_' . $referrer->id)->assertOk()->assertJsonPath('data.start.kind', 'referral');

        $row = $this->attributionOf(7300071);
        $this->assertNotNull($row);
        $this->assertNull($row->campaign_id);
        $this->assertNull($row->store_id);
        $this->assertSame($referrer->id, (int) $row->referrer_user_id);
        $this->assertSame(2, (int) $row->start_kind, 'referral');
        $this->assertSame($referrer->id, (int) User::where('telegram_id', '7300071')->value('referred_by'), 'ReferralService is untouched');
        $this->assertSame(0, DB::table('pending_attributions')->count());
        $this->assertNull(LaunchMarker::get((int) $row->user_id), 'a referral launch leaves no campaign marker');

        // A referral id that names nobody: organic, no row
        $this->telegramLogin(7300072, signed: 'rizqim_999999')->assertOk();
        $this->assertNull($this->attributionOf(7300072));
    }

    public function test_a_store_link_and_a_stores_campaign_attribute_the_store_and_open_its_page(): void
    {
        $store = $this->makeLinkStore();
        $campaign = $this->makeCampaign('r1_abcde', ['store_id' => $store->id]);

        $this->telegramLogin(7300080, signed: 's_' . $store->uuid)->assertOk()
            ->assertJsonPath('data.start.kind', 'store')
            ->assertJsonPath('data.start.store_uuid', (string) $store->uuid);
        $row = $this->attributionOf(7300080);
        $this->assertNull($row->campaign_id);
        $this->assertSame($store->id, (int) $row->store_id);
        $this->assertSame(3, (int) $row->start_kind, 'store');
        $this->assertNull(User::where('telegram_id', '7300080')->value('store_id'), 'a customer is never attached to the store');

        $this->telegramLogin(7300081, signed: 'c_r1_abcde')->assertOk()
            ->assertJsonPath('data.start.kind', 'campaign')
            ->assertJsonPath('data.start.store_uuid', (string) $store->uuid);
        $row = $this->attributionOf(7300081);
        $this->assertSame($campaign->id, (int) $row->campaign_id);
        $this->assertSame($store->id, (int) $row->store_id);
        $this->assertSame(1, (int) $row->start_kind);

        // An inactive or unknown store: nothing, and no uuid echoed back
        $closed = $this->makeLinkStore('Yopiq Oshxona', false);
        $this->telegramLogin(7300082, signed: 's_' . $closed->uuid)->assertOk()->assertJsonPath('data.start.store_uuid', null);
        $this->telegramLogin(7300083, signed: 's_' . Str::uuid())->assertOk()->assertJsonPath('data.start.store_uuid', null);
        $this->assertNull($this->attributionOf(7300082));
        $this->assertNull($this->attributionOf(7300083));

        // The legacy store_<uuid> link is the store context only: never attributed
        $this->telegramLogin(7300084, signed: 'store_' . $store->uuid)->assertOk()
            ->assertJsonPath('data.store.id', $store->id)
            ->assertJsonPath('data.start.kind', 'store')
            ->assertJsonPath('data.start.store_uuid', null);
        $this->assertNull($this->attributionOf(7300084));
    }

    public function test_a_sign_in_through_a_stores_own_bot_attributes_nothing(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');
        $store = $this->makeLinkStore('Bot Oshxona');
        $ownToken = '222222:STORE-own-bot-token';
        $store->forceFill(['telegram_bot_username' => 'store_own_bot', 'telegram_bot_token' => $ownToken])->save();
        // A link the person really opened in the global bot stays parked: the store's bot must not consume it either
        DB::table('pending_attributions')->insert(['telegram_id' => '7300090', 'campaign_id' => $campaign->id, 'created_at' => now(), 'expires_at' => now()->addDays(30)]);

        // The store's owner holds this token and can sign any start_param for any Telegram id. Audit S2: such a
        // sign-in returns nobody but that store's staff, so no customer account is created through it at all
        $this->telegramLogin(7300090, signed: 'c_tg_ads_1', botUsername: 'store_own_bot', botToken: $ownToken)->assertForbidden();

        $this->assertDatabaseMissing('users', ['telegram_id' => '7300090']);
        $this->assertSame(0, DB::table('user_attributions')->count());
        $this->assertSame(1, DB::table('pending_attributions')->count());

        // Its own staff signs in, with no launch read from the start_param the store's token signed
        $staff = User::create(['name' => 'Bot kassir', 'telegram_id' => '7300091', 'store_id' => $store->id, 'role' => UserRole::CASHIER]);
        $this->telegramLogin(7300091, signed: 'c_tg_ads_1', botUsername: 'store_own_bot', botToken: $ownToken)->assertOk()
            ->assertJsonPath('data.user.id', $staff->id)
            ->assertJsonPath('data.start.kind', 'none')
            ->assertJsonPath('data.start.store_uuid', null);
        $this->assertSame(0, DB::table('user_attributions')->count());
        $this->assertNull(LaunchMarker::get($staff->id));
    }

    public function test_staff_and_platform_accounts_never_get_a_row_or_a_marker(): void
    {
        $this->makeCampaign('tg_ads_1');
        $store = $this->makeLinkStore('Xodim Oshxona');
        $owner = User::create(['name' => 'Ega', 'telegram_id' => '7300100', 'store_id' => $store->id, 'role' => UserRole::OWNER]);
        $platform = User::create(['name' => 'Jamoa', 'telegram_id' => '7300101', 'role' => UserRole::SUPER_ADMIN]);

        $this->telegramLogin(7300100, signed: 'c_tg_ads_1')->assertOk()
            ->assertJsonPath('data.user.id', $owner->id)
            ->assertJsonPath('data.start.kind', 'none');
        $this->telegramLogin(7300101, signed: 'c_tg_ads_1')->assertStatus(403);

        $this->assertSame(0, DB::table('user_attributions')->count());
        $this->assertNull(LaunchMarker::get((int) $owner->id));
        $this->assertNull(LaunchMarker::get((int) $platform->id));
    }

    public function test_the_bots_parked_link_is_the_fallback_and_the_signed_launch_wins_over_it(): void
    {
        $parked = $this->makeCampaign('parked_one');
        $signed = $this->makeCampaign('signed_one');
        $seen = now()->subDays(3)->startOfSecond();
        foreach (['7300110', '7300111'] as $telegramId) {
            DB::table('pending_attributions')->insert(['telegram_id' => $telegramId, 'campaign_id' => $parked->id, 'created_at' => $seen, 'expires_at' => $seen->copy()->addDays(30)]);
        }
        // Expired: as if it was never parked
        DB::table('pending_attributions')->insert(['telegram_id' => '7300112', 'campaign_id' => $parked->id, 'created_at' => now()->subDays(40), 'expires_at' => now()->subDays(10)]);

        // No link on the launch: the parked one, first seen when it was parked
        $this->telegramLogin(7300110)->assertOk()->assertJsonPath('data.start.kind', 'none');
        $row = $this->attributionOf(7300110);
        $this->assertSame($parked->id, (int) $row->campaign_id);
        $this->assertSame(1, (int) $row->source);
        $this->assertSame($seen->format('Y-m-d H:i:s'), (string) $row->first_seen_at);

        // Owner decision Q2: the signed launch that creates the account wins
        $this->telegramLogin(7300111, signed: 'c_signed_one')->assertOk();
        $this->assertSame($signed->id, (int) $this->attributionOf(7300111)->campaign_id);

        $this->telegramLogin(7300112)->assertOk();
        $this->assertNull($this->attributionOf(7300112));

        $this->assertSame(0, DB::table('pending_attributions')->count(), 'always consumed when the account is created');
    }

    public function test_a_failure_while_recording_never_fails_the_sign_in(): void
    {
        $this->makeCampaign('tg_ads_1');
        // The INSERT has run inside the recorder's own savepoint when this throws
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'user_attributions')) {
                throw new \RuntimeException('attribution storage is down');
            }
        });

        $this->telegramLogin(7300120, signed: 'c_tg_ads_1')->assertOk()
            ->assertJsonPath('data.user.role', UserRole::CUSTOMER->value)
            ->assertJsonStructure(['data' => ['token', 'start' => ['kind', 'store_uuid']]]);

        $this->assertDatabaseHas('users', ['telegram_id' => '7300120']);
        $this->assertSame(0, DB::table('user_attributions')->count(), 'rolled back to the savepoint');
        // The token works: the sign-in went through
        $this->assertSame(1, DB::table('personal_access_tokens')->count());
    }

    public function test_with_attribution_off_nothing_is_read_or_written(): void
    {
        config(['analytics.attribution.enabled' => false]);
        $campaign = $this->makeCampaign('tg_ads_1');
        $store = $this->makeLinkStore();
        DB::table('pending_attributions')->insert(['telegram_id' => '7300130', 'campaign_id' => $campaign->id, 'created_at' => now(), 'expires_at' => now()->addDays(30)]);

        [$queries, $keys] = $this->recording(function () {
            // A new customer and the same one again, without a link: the three tables are not touched at all
            $this->telegramLogin(7300130)->assertOk()->assertJsonPath('data.start.kind', 'none');
            $this->telegramLogin(7300130)->assertOk();
        });
        $this->assertSame([], $this->touching($queries, ['campaigns', 'user_attributions', 'pending_attributions']));
        $this->assertSame([], $keys, 'no cache write of attribution');

        [$queries, $keys] = $this->recording(function () use ($store) {
            // With a link: the store page still opens (navigation is not gated), nothing is recorded
            $this->telegramLogin(7300131, signed: 'c_tg_ads_1')->assertOk()->assertJsonPath('data.start.kind', 'campaign');
            $this->telegramLogin(7300132, signed: 's_' . $store->uuid)->assertOk()->assertJsonPath('data.start.store_uuid', (string) $store->uuid);
        });
        $this->assertSame([], $this->touching($queries, ['user_attributions', 'pending_attributions']));
        $this->assertSame([], array_values(array_filter($keys, fn (string $key) => str_contains($key, 'analytics:launch'))), 'no launch marker');

        $this->assertSame(0, DB::table('user_attributions')->count());
        $this->assertSame(1, DB::table('pending_attributions')->count(), 'not consumed');
        foreach (['7300130', '7300131', '7300132'] as $telegramId) {
            $this->assertNull(LaunchMarker::get((int) User::where('telegram_id', $telegramId)->value('id')));
        }
    }

    public function test_an_existing_users_ordinary_sign_in_costs_no_extra_query_and_no_cache_write(): void
    {
        $this->makeCampaign('tg_ads_1');
        $this->telegramLogin(7300140)->assertOk();

        config(['analytics.attribution.enabled' => false]);
        [$off] = $this->recording(fn () => $this->telegramLogin(7300140)->assertOk());
        config(['analytics.attribution.enabled' => true]);
        [$on, $keys] = $this->recording(fn () => $this->telegramLogin(7300140)->assertOk());

        // The same statements with attribution on as with it off, and none of them about attribution
        // (the session list grows by one token a sign-in: its "not in (?, ?)" is compared without the count)
        $shape = fn (array $queries) => array_map(fn (string $sql) => preg_replace('/\((?:\?, )*\?\)/', '(?)', $sql), $queries);
        $this->assertSame($shape($off), $shape($on));
        $this->assertSame(count($off), count($on));
        $this->assertSame([], $this->touching($on, ['campaigns', 'user_attributions', 'pending_attributions']));
        $this->assertSame([], $keys);
    }

    /**
     * The SQL statements and the analytics cache keys written while $run runs.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private function recording(callable $run): array
    {
        $keys = [];
        Event::listen(KeyWritten::class, function (KeyWritten $event) use (&$keys) {
            if (str_contains($event->key, 'analytics:')) {
                $keys[] = $event->key;
            }
        });
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        $queries = array_map(fn (array $query) => (string) $query['query'], DB::getQueryLog());
        DB::disableQueryLog();
        Event::forget(KeyWritten::class);

        return [$queries, $keys];
    }

    /**
     * @param  list<string>  $queries
     * @param  list<string>  $tables
     * @return list<string>
     */
    private function touching(array $queries, array $tables): array
    {
        return array_values(array_filter($queries, fn (string $sql) => preg_match('/"(' . implode('|', $tables) . ')"/', $sql) === 1));
    }

    // ---- T3-B1 review fixes ----

    /** A2: a linked launch that resolves to nothing must not leave an earlier launch's marker to be claimed */
    public function test_a_linked_launch_that_resolves_to_nothing_forgets_an_earlier_marker(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');
        $store = $this->makeLinkStore();
        $this->telegramLogin(7300200, signed: 'c_tg_ads_1')->assertOk();
        $userId = (int) User::where('telegram_id', '7300200')->value('id');
        $this->assertNotNull(LaunchMarker::get($userId));

        // Switched off since: the next launch by the same link is not a verified campaign launch any more
        app(Campaigns::class)->update($campaign, ['is_active' => false]);
        $this->telegramLogin(7300200, signed: 'c_tg_ads_1')->assertOk()->assertJsonPath('data.start.kind', 'campaign');
        $this->assertNull(LaunchMarker::get($userId));

        // The same for a store link that names nothing, and for the legacy store_ link
        foreach (['s_' . Str::uuid(), 'store_' . $store->uuid, 'c_nosuch_code'] as $unresolved) {
            $this->telegramLogin(7300200, signed: 's_' . $store->uuid)->assertOk();
            $this->assertSame('store', LaunchMarker::get($userId)['kind']);
            $this->telegramLogin(7300200, signed: $unresolved)->assertOk();
            $this->assertNull(LaunchMarker::get($userId), $unresolved);
        }
    }

    /** A3: only the request whose DELETE took the parked row may use it */
    public function test_a_parked_link_another_request_consumed_first_is_not_used_again(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');
        DB::table('pending_attributions')->insert(['telegram_id' => '7300210', 'campaign_id' => $campaign->id, 'created_at' => now(), 'expires_at' => now()->addDays(30)]);
        // Between this request's read and its delete, another one takes the row
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with($query->sql, 'select') && str_contains($query->sql, '"pending_attributions"')) {
                DB::table('pending_attributions')->where('telegram_id', '7300210')->delete();
            }
        });

        $this->telegramLogin(7300210)->assertOk();

        $this->assertNull($this->attributionOf(7300210));
    }

    /** A5 / B-S3: a parked link is checked again when it is consumed, exactly like a signed one */
    public function test_a_parked_link_is_checked_again_when_the_account_is_created(): void
    {
        $off = $this->makeCampaign('off_later');
        $ended = $this->makeCampaign('ended_later');
        $live = $this->makeCampaign('still_live');
        $closed = $this->makeLinkStore('Yopilgan Oshxona');
        $gone = $this->makeLinkStore('Ochirilgan Oshxona');
        $open = $this->makeLinkStore('Ochiq Oshxona');
        $ofClosed = $this->makeCampaign('r9_closd', ['store_id' => $closed->id]);
        $park = fn (int $telegramId, array $row) => DB::table('pending_attributions')->insert(['telegram_id' => (string) $telegramId, 'created_at' => now(), 'expires_at' => now()->addDays(30)] + $row + ['campaign_id' => null, 'store_id' => null]);
        $park(7300220, ['campaign_id' => $off->id]);
        $park(7300221, ['campaign_id' => $ended->id]);
        $park(7300222, ['store_id' => $closed->id]);
        $park(7300223, ['store_id' => $gone->id]);
        $park(7300224, ['campaign_id' => $ofClosed->id, 'store_id' => $closed->id]);
        $park(7300225, ['campaign_id' => $live->id]);
        $park(7300226, ['store_id' => $open->id]);

        // All of it happens after the links were parked
        app(Campaigns::class)->update($off, ['is_active' => false]);
        app(Campaigns::class)->update($ended, ['ends_at' => now()->addMinute()]);
        $this->travel(5)->minutes();
        $closed->update(['is_active' => false]);
        $gone->delete();

        foreach (range(7300220, 7300224) as $telegramId) {
            $this->telegramLogin($telegramId)->assertOk()->assertJsonPath('data.start', ['kind' => 'none', 'store_uuid' => null]);
            $this->assertNull($this->attributionOf($telegramId), (string) $telegramId);
        }
        $this->telegramLogin(7300225)->assertOk();
        $this->assertSame($live->id, (int) $this->attributionOf(7300225)->campaign_id);
        $this->telegramLogin(7300226)->assertOk();
        $this->assertSame($open->id, (int) $this->attributionOf(7300226)->store_id);
        $this->assertSame(0, DB::table('pending_attributions')->count(), 'consumed either way');
    }

    /** A5: a campaign of a store that is not active attributes nothing on the signed path either */
    public function test_a_campaign_of_an_inactive_store_attributes_nothing(): void
    {
        $closed = $this->makeLinkStore('Yopiq Oshxona', false);
        $this->makeCampaign('r9_closd', ['store_id' => $closed->id]);

        $this->telegramLogin(7300230, signed: 'c_r9_closd')->assertOk()->assertJsonPath('data.start', ['kind' => 'campaign', 'store_uuid' => null]);

        $this->assertNull($this->attributionOf(7300230));
        $this->assertNull(LaunchMarker::get((int) User::where('telegram_id', '7300230')->value('id')));
    }

    /** B-N6: a store switched off takes its campaigns' cached entries with it */
    public function test_switching_a_store_off_stops_its_campaigns_at_once(): void
    {
        $store = $this->makeLinkStore();
        $this->makeCampaign('r9_store', ['store_id' => $store->id]);
        $this->assertNotNull(Campaigns::activeByCode('r9_store'));

        $store->update(['is_active' => false]);
        $this->assertNull(Campaigns::activeByCode('r9_store'));

        $store->update(['is_active' => true]);
        $this->assertNotNull(Campaigns::activeByCode('r9_store'));
        $store->delete();
        $this->assertNull(Campaigns::activeByCode('r9_store'));
    }

    /** A6: the cached entry is forgotten once the change is committed, not before (a reader would cache the old row) */
    public function test_a_campaigns_cached_entry_is_forgotten_after_the_commit(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');
        $this->assertNotNull(Campaigns::activeByCode('tg_ads_1'));

        DB::transaction(function () use ($campaign) {
            app(Campaigns::class)->update($campaign, ['is_active' => false]);
            $this->assertTrue(Cache::has('analytics:campaign:tg_ads_1'), 'still there until the commit');
        });

        $this->assertFalse(Cache::has('analytics:campaign:tg_ads_1'));
        $this->assertNull(Campaigns::activeByCode('tg_ads_1'));
    }

    /** B-N1: a lookup that fails inside somebody's transaction must not leave that transaction aborted */
    #[AsSchemaOwner]
    public function test_a_failed_lookup_does_not_abort_the_callers_transaction(): void
    {
        Exceptions::fake();
        DB::statement('ALTER TABLE campaigns RENAME TO campaigns_gone');

        $this->assertNull(app(AttributionRecorder::class)->resolve(StartParam::parse('c_any_code_1')));

        // 25P02 "current transaction is aborted" without a savepoint around the lookup
        $this->assertSame(0, DB::table('user_attributions')->count());
        Exceptions::assertReported(fn (\RuntimeException $e) => str_contains($e->getMessage(), '42P01'));
    }

    /** B-N3: a long start_param in the body is no link of ours, not a refused sign-in */
    public function test_a_very_long_start_param_in_the_body_does_not_refuse_the_sign_in(): void
    {
        $this->telegramLogin(7300240, body: str_repeat('a', 600))->assertOk()->assertJsonPath('data.start.kind', 'none');
        $this->makeCampaign('tg_ads_1');
        $this->telegramLogin(7300241, signed: 'c_tg_ads_1', body: 'c_' . str_repeat('b', 2000))->assertOk()->assertJsonPath('data.start.kind', 'campaign');
        $this->assertNotNull($this->attributionOf(7300241));
    }

    /** B-N8: a storage failure is reported without the statement's bindings (a Telegram id) */
    #[AsSchemaOwner]
    public function test_a_storage_failure_is_reported_without_the_telegram_id(): void
    {
        Exceptions::fake();
        $campaign = $this->makeCampaign('tg_ads_1');
        DB::statement('ALTER TABLE pending_attributions RENAME TO pending_attributions_gone');

        app(AttributionRecorder::class)->park('7300250', new Touch(StartKind::CAMPAIGN, $campaign->id, null, null));
        $this->telegramLogin(7300251)->assertOk();

        Exceptions::assertNotReported(QueryException::class);
        $reported = [];
        Exceptions::assertReported(function (\RuntimeException $e) use (&$reported) {
            for ($x = $e; $x !== null; $x = $x->getPrevious()) {
                $reported[] = $x->getMessage();
            }

            return true;
        });
        $this->assertNotSame([], $reported);
        foreach ($reported as $message) {
            $this->assertStringNotContainsString('7300250', $message);
            $this->assertStringNotContainsString('7300251', $message);
            $this->assertStringContainsString('42P01', $message, 'the SQLSTATE is kept');
        }
    }


}
