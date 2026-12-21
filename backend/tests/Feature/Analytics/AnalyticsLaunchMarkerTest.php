<?php

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\AnalyticsErasure;
use App\Domain\Analytics\Attribution\LaunchMarker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * T3 step 4 (design 4.3, closing C9): an app_open's campaign / store claim is believed only when the user's sign-in
 * was such a launch as the server read it from Telegram's signed initData. campaign_id comes from that sign-in, never
 * from the body; the envelope's start_param is ignored. Also: the privacy erasure takes the attribution with it.
 */
class AnalyticsLaunchMarkerTest extends TestCase
{
    use AttributionFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTelegramBot();
        config(['analytics.enabled' => true, 'analytics.attribution.enabled' => true]);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $envelope
     */
    private function appOpen(User $user, array $props, array $envelope = []): object
    {
        $uid = (string) Str::uuid();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/analytics/events', array_merge([
            'session_id' => (string) Str::uuid(),
            'platform' => 'ios',
            'events' => [['uid' => $uid, 'name' => 'app_open', 'at' => now()->getTimestampMs(), 'props' => $props]],
        ], $envelope))->assertStatus(202)->assertJsonPath('data.accepted', 1);

        return DB::table('analytics_events')->where('event_uid', $uid)->sole();
    }

    private function signedInUser(int $telegramId, ?string $signed = null, ?string $body = null): User
    {
        $this->telegramLogin($telegramId, $signed, $body)->assertOk();

        return User::where('telegram_id', (string) $telegramId)->sole();
    }

    public function test_a_campaign_claim_is_kept_only_after_a_sign_in_that_verified_it(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');

        // No verified launch: the claim (and whatever the envelope says) is stored as unknown, no campaign id
        $forger = $this->signedInUser(7500001, signed: null, body: 'c_tg_ads_1');
        $row = $this->appOpen($forger, ['start_kind' => 'campaign', 'campaign_code' => 'tg_ads_1'], ['start_param' => 'c_tg_ads_1']);
        $this->assertSame(['start_kind' => 'unknown'], json_decode((string) $row->props, true));
        $this->assertNull($row->campaign_id);

        // Launched by the signed link: kept, and the id is the sign-in's (the body's code names another campaign)
        $this->makeCampaign('other_one');
        $real = $this->signedInUser(7500002, signed: 'c_tg_ads_1');
        $row = $this->appOpen($real, ['start_kind' => 'campaign', 'campaign_code' => 'other_one'], ['start_param' => 'c_other_one']);
        $this->assertSame(['start_kind' => 'campaign'], json_decode((string) $row->props, true));
        $this->assertSame($campaign->id, (int) $row->campaign_id);

        // A claim of another kind than the verified one is not it
        $row = $this->appOpen($real, ['start_kind' => 'store']);
        $this->assertSame(['start_kind' => 'unknown'], json_decode((string) $row->props, true));
        $this->assertNull($row->campaign_id);
    }

    public function test_a_store_claim_needs_a_verified_store_launch_and_other_kinds_are_stored_as_sent(): void
    {
        $store = $this->makeLinkStore();
        $user = $this->signedInUser(7500010, signed: 's_' . $store->uuid);

        $row = $this->appOpen($user, ['start_kind' => 'store']);
        $this->assertSame(['start_kind' => 'store'], json_decode((string) $row->props, true));
        $this->assertNull($row->campaign_id);

        $plain = $this->signedInUser(7500011);
        $this->assertSame(['start_kind' => 'unknown'], json_decode((string) $this->appOpen($plain, ['start_kind' => 'store'])->props, true));
        // referral, invite and none drive no report: kept as the app sent them, never with a campaign id
        foreach (['referral', 'invite', 'none'] as $kind) {
            $row = $this->appOpen($plain, ['start_kind' => $kind], ['start_param' => 'c_whatever_1']);
            $this->assertSame(['start_kind' => $kind], json_decode((string) $row->props, true));
            $this->assertNull($row->campaign_id);
        }
    }

    public function test_with_attribution_off_no_claim_is_believed(): void
    {
        $this->makeCampaign('tg_ads_1');
        $user = $this->signedInUser(7500020, signed: 'c_tg_ads_1');
        $this->assertNotNull(LaunchMarker::get((int) $user->id));

        // Switched off afterwards: a marker left in the cache is not read
        config(['analytics.attribution.enabled' => false]);
        $row = $this->appOpen($user, ['start_kind' => 'campaign']);
        $this->assertSame(['start_kind' => 'unknown'], json_decode((string) $row->props, true));
        $this->assertNull($row->campaign_id);
    }

    public function test_the_privacy_erasure_removes_the_attribution_the_parked_link_and_the_marker(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');
        $user = $this->signedInUser(7500030, signed: 'c_tg_ads_1');
        $other = $this->signedInUser(7500031, signed: 'c_tg_ads_1');
        $this->appOpen($user, ['start_kind' => 'campaign']);
        DB::table('pending_attributions')->insert([
            ['telegram_id' => '7500030', 'campaign_id' => $campaign->id, 'created_at' => now(), 'expires_at' => now()->addDays(30)],
            ['telegram_id' => '7500031', 'campaign_id' => $campaign->id, 'created_at' => now(), 'expires_at' => now()->addDays(30)],
        ]);

        $erasure = app(AnalyticsErasure::class);
        $this->assertSame(3, $erasure->count((int) $user->id), 'one event, the first touch, the parked link');
        $this->assertSame(3, $erasure->forget((int) $user->id));

        $this->assertSame(0, DB::table('user_attributions')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('pending_attributions')->where('telegram_id', '7500030')->count());
        $this->assertSame(0, DB::table('analytics_events')->where('user_id', $user->id)->count());
        $this->assertNull(LaunchMarker::get((int) $user->id));
        $this->assertSame(0, $erasure->count((int) $user->id));

        // Nobody else's
        $this->assertSame(1, DB::table('user_attributions')->where('user_id', $other->id)->count());
        $this->assertSame(1, DB::table('pending_attributions')->where('telegram_id', '7500031')->count());
        $this->assertNotNull(LaunchMarker::get((int) $other->id));
        // The account itself stays
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    /** B-S1: the marker is one-shot: the session's first matching app_open takes it, a replayed claim is not believed */
    public function test_a_verified_launch_is_believed_once(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');
        $user = $this->signedInUser(7500040, signed: 'c_tg_ads_1');

        $first = $this->appOpen($user, ['start_kind' => 'campaign']);
        $this->assertSame($campaign->id, (int) $first->campaign_id);
        $this->assertNull(LaunchMarker::get((int) $user->id), 'consumed');

        $replay = $this->appOpen($user, ['start_kind' => 'campaign']);
        $this->assertSame(['start_kind' => 'unknown'], json_decode((string) $replay->props, true));
        $this->assertNull($replay->campaign_id);

        // Two claims in one batch: one launch, one believed
        $store = $this->makeLinkStore();
        $user = $this->signedInUser(7500040, signed: 's_' . $store->uuid);
        $uids = [(string) Str::uuid(), (string) Str::uuid()];
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/analytics/events', [
            'session_id' => (string) Str::uuid(),
            'platform' => 'ios',
            'events' => array_map(fn (string $uid) => ['uid' => $uid, 'name' => 'app_open', 'at' => now()->getTimestampMs(), 'props' => ['start_kind' => 'store']], $uids),
        ])->assertStatus(202)->assertJsonPath('data.accepted', 2);
        $kinds = DB::table('analytics_events')->whereIn('event_uid', $uids)->pluck('props')->map(fn ($props) => json_decode((string) $props, true)['start_kind'])->sort()->values()->all();
        $this->assertSame(['store', 'unknown'], $kinds);

        // The next verified launch is believed again
        $user = $this->signedInUser(7500040, signed: 'c_tg_ads_1');
        $this->assertSame($campaign->id, (int) $this->appOpen($user, ['start_kind' => 'campaign'])->campaign_id);
    }
}
