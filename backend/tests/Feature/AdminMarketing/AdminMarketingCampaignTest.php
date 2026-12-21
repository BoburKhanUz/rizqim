<?php

namespace Tests\Feature\AdminMarketing;

use Illuminate\Support\Facades\Log;
use App\Services\Admin\Marketing\CampaignLinks;
use App\Enums\AdminPermission;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Admin\AdminPermissionService;
use App\Services\Admin\Marketing\Campaigns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T3 step 4: Marketing -> Kampaniyalar: permissions, codes (typed, generated, unique, never changed), links, QR
 * images, switching off (no delete), counts without any customer data, reasons and audit.
 */
class AdminMarketingCampaignTest extends TestCase
{
    use RefreshDatabase;
    use AdminMarketingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        config(['services.telegram.bot_username' => 'rizqim_test_bot', 'services.telegram.miniapp_short_name' => null, 'services.site.url' => 'https://rizqim.uz']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeCampaign(string $code = 'tg_ads_1', array $attributes = []): Campaign
    {
        return Campaign::create(array_merge(['code' => $code, 'name' => 'Bahor', 'channel' => 'telegram_ads', 'starts_at' => now()->subDay(), 'is_active' => true], $attributes));
    }

    private function attribute(User $user, Campaign $campaign): void
    {
        DB::table('user_attributions')->insert(['user_id' => $user->id, 'campaign_id' => $campaign->id, 'store_id' => $campaign->store_id, 'start_kind' => 1, 'source' => 1, 'first_seen_at' => now(), 'created_at' => now()]);
    }

    public function test_permissions_viewer_reads_sales_reads_after_a_grant_and_nobody_without_manage_writes(): void
    {
        $campaign = $this->makeCampaign();
        $viewer = $this->confirmedSession($this->makeMember(PlatformRole::VIEWER));
        $finance = $this->signIn($this->makeMember(PlatformRole::FINANCE));

        $this->adminJson('GET', '/marketing/campaigns', $viewer)->assertOk()->assertJsonPath('data.data.0.id', $campaign->id);
        $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}", $viewer)->assertOk();
        $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}/qr", $viewer)->assertOk();

        $this->adminJson('POST', '/marketing/campaigns', $viewer, ['name' => 'Yangi', 'channel' => 'flyer', 'reason' => 'Sinov'])->assertForbidden();
        $this->adminJson('PATCH', "/marketing/campaigns/{$campaign->id}", $viewer, ['name' => 'Boshqa', 'reason' => 'Sinov'])->assertForbidden();
        $this->adminJson('POST', "/marketing/campaigns/{$campaign->id}/deactivate", $viewer, ['reason' => 'Sinov'])->assertForbidden();
        $this->adminJson('POST', "/marketing/campaigns/{$campaign->id}/activate", $viewer, ['reason' => 'Sinov'])->assertForbidden();
        $this->assertSame(1, Campaign::count());
        $this->assertTrue($campaign->refresh()->is_active);

        $this->adminJson('GET', '/marketing/campaigns', $finance)->assertForbidden();

        // Sales: only what it is granted
        $sales = $this->makeMember(PlatformRole::SALES);
        $service = app(AdminPermissionService::class);
        $service->setOverride(PlatformRole::SALES, AdminPermission::MARKETING_VIEW, false, $this->makeMember());
        $token = $this->signIn($sales);
        $this->adminJson('GET', '/marketing/campaigns', $token)->assertForbidden();
        $service->setOverride(PlatformRole::SALES, AdminPermission::MARKETING_VIEW, true, $this->makeMember());
        $service->setOverride(PlatformRole::SALES, AdminPermission::MARKETING_MANAGE, false, $this->makeMember());
        $this->adminJson('GET', '/marketing/campaigns', $token)->assertOk();
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Yangi', 'channel' => 'flyer', 'reason' => 'Sinov'])->assertForbidden();

        // No way to delete a campaign
        $this->adminJson('DELETE', "/marketing/campaigns/{$campaign->id}", $this->confirmedSession($this->makeMember()), ['reason' => 'Sinov'])->assertStatus(405);
    }

    public function test_create_with_a_typed_code_answers_links_and_is_audited(): void
    {
        $member = $this->makeMember();
        $token = $this->signIn($member);

        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Bahor', 'channel' => 'instagram', 'code' => 'bahor_2027'])
            ->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Bahor', 'channel' => 'instagram', 'code' => 'bad-code', 'reason' => 'Sinov'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Bahor', 'channel' => 'tiktok', 'reason' => 'Sinov'])
            ->assertStatus(422)->assertJsonValidationErrors('channel');

        $response = $this->adminJson('POST', '/marketing/campaigns', $token, [
            'name' => 'Bahor aksiyasi', 'channel' => 'instagram', 'code' => 'Bahor_2027', 'cost' => '1500000', 'notes' => 'Reels', 'reason' => 'Bahor',
        ])->assertCreated();

        $response->assertJsonPath('data.code', 'bahor_2027')
            ->assertJsonPath('data.channel', 'instagram')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.store', null)
            ->assertJsonPath('data.cost', '1500000.00')
            ->assertJsonPath('data.links.miniapp', 'https://t.me/rizqim_test_bot?startapp=c_bahor_2027')
            ->assertJsonPath('data.links.bot', 'https://t.me/rizqim_test_bot?start=c_bahor_2027')
            ->assertJsonPath('data.links.landing', 'https://rizqim.uz/?utm_source=instagram&utm_medium=campaign&utm_campaign=bahor_2027')
            ->assertJsonPath('data.counts', ['signups' => 0, 'with_phone' => 0, 'pending' => 0])
            ->assertJsonPath('data.collecting', false);

        $campaign = Campaign::where('code', 'bahor_2027')->sole();
        $this->assertSame($member->id, $campaign->created_by);
        $audit = AuditLog::where('action', 'admin.marketing.campaigns.created')->sole();
        $this->assertSame($member->id, (int) $audit->user_id);
        $this->assertSame('Bahor', $audit->payload_json['reason']);
        $this->assertSame('bahor_2027', $audit->after['campaign']);

        // Codes are never reused, also in another letter case
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Yana', 'channel' => 'flyer', 'code' => 'BAHOR_2027', 'reason' => 'Sinov'])
            ->assertStatus(422)->assertJsonPath('code', 'code_taken');
        $this->assertSame(1, Campaign::count());
        $this->assertSame(1, AuditLog::where('action', 'admin.marketing.campaigns.created')->count(), 'a refused write is not recorded as done');

        // The Mini App short name, once the owner sets it
        config(['services.telegram.miniapp_short_name' => 'app']);
        $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}", $token)->assertOk()
            ->assertJsonPath('data.links.miniapp', 'https://t.me/rizqim_test_bot/app?startapp=c_bahor_2027');
    }

    public function test_a_code_is_generated_when_absent_and_a_stores_campaign_carries_its_store(): void
    {
        $token = $this->signIn($this->makeMember());

        $code = $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Flayer', 'channel' => 'flyer', 'reason' => 'Sinov'])
            ->assertCreated()->json('data.code');
        $this->assertMatchesRegularExpression('/^k_[a-z0-9]{8}$/', $code);

        $response = $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Stol QR', 'channel' => 'store_qr', 'store_id' => $this->store->id, 'reason' => 'Sinov'])
            ->assertCreated()->assertJsonPath('data.store.id', $this->store->id);
        $this->assertMatchesRegularExpression('/^r' . base_convert((string) $this->store->id, 10, 36) . '_[a-z0-9]{5}$/', $response->json('data.code'));

        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Xato', 'channel' => 'flyer', 'store_id' => 999999, 'reason' => 'Sinov'])
            ->assertStatus(422)->assertJsonValidationErrors('store_id');
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Xato', 'channel' => 'flyer', 'starts_at' => '2027-03-10T00:00:00+05:00', 'ends_at' => '2027-03-01T00:00:00+05:00', 'reason' => 'Sinov'])
            ->assertStatus(422)->assertJsonPath('code', 'invalid_schedule');

        $this->adminJson('GET', '/marketing/campaigns?store_id=' . $this->store->id, $token)->assertOk()->assertJsonCount(1, 'data.data');
        $this->adminJson('GET', '/marketing/campaigns?channel=flyer', $token)->assertOk()->assertJsonCount(1, 'data.data');
        $this->adminJson('GET', '/marketing/campaigns?search=stol', $token)->assertOk()->assertJsonCount(1, 'data.data');
    }

    public function test_the_code_and_the_store_never_change_and_an_update_is_audited(): void
    {
        $campaign = $this->makeCampaign();
        $token = $this->signIn($this->makeMember());

        $this->adminJson('PATCH', "/marketing/campaigns/{$campaign->id}", $token, ['code' => 'other_code', 'reason' => 'Sinov'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->adminJson('PATCH', "/marketing/campaigns/{$campaign->id}", $token, ['store_id' => $this->store->id, 'reason' => 'Sinov'])
            ->assertStatus(422)->assertJsonValidationErrors('store_id');
        $this->adminJson('PATCH', "/marketing/campaigns/{$campaign->id}", $token, ['name' => 'Yoz'])
            ->assertStatus(422)->assertJsonValidationErrors('reason');

        $this->adminJson('PATCH', "/marketing/campaigns/{$campaign->id}", $token, [
            'name' => 'Yoz', 'channel' => 'influencer', 'ends_at' => now()->addMonth()->toIso8601String(), 'cost' => '250000.50', 'notes' => null, 'reason' => 'Nomi',
        ])->assertOk()->assertJsonPath('data.name', 'Yoz')->assertJsonPath('data.channel', 'influencer')->assertJsonPath('data.cost', '250000.50')->assertJsonPath('data.code', 'tg_ads_1');

        $campaign->refresh();
        $this->assertSame('tg_ads_1', $campaign->code);
        $this->assertNull($campaign->store_id);
        $audit = AuditLog::where('action', 'admin.marketing.campaigns.updated')->sole();
        $this->assertSame('Bahor', $audit->before['name']);
        $this->assertSame('Yoz', $audit->after['name']);

        // The same again changes nothing: no second entry
        $this->adminJson('PATCH', "/marketing/campaigns/{$campaign->id}", $token, ['name' => 'Yoz', 'reason' => 'Yana'])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'admin.marketing.campaigns.updated')->count());

        $this->adminJson('PATCH', '/marketing/campaigns/999999', $token, ['name' => 'Yoz', 'reason' => 'Sinov'])->assertStatus(404)->assertJsonPath('code', 'not_found');
    }

    public function test_switching_off_stops_attribution_at_once_and_on_again_restores_it(): void
    {
        $campaign = $this->makeCampaign();
        $token = $this->signIn($this->makeMember());
        // Warm the 60 s code cache the sign-in and the bot read
        $this->assertSame($campaign->id, Campaigns::activeByCode('tg_ads_1')['id'] ?? null);

        $this->adminJson('POST', "/marketing/campaigns/{$campaign->id}/deactivate", $token, [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->adminJson('POST', "/marketing/campaigns/{$campaign->id}/deactivate", $token, ['reason' => 'Tugadi'])
            ->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.status', 'inactive');
        $this->assertNull(Campaigns::activeByCode('tg_ads_1'));
        $this->assertSame(1, AuditLog::where('action', 'admin.marketing.campaigns.deactivated')->count());
        $this->assertDatabaseHas('campaigns', ['id' => $campaign->id]); // never deleted

        $this->adminJson('GET', '/marketing/campaigns?status=active', $token)->assertOk()->assertJsonCount(0, 'data.data');
        $this->adminJson('GET', '/marketing/campaigns?status=inactive', $token)->assertOk()->assertJsonCount(1, 'data.data');

        $this->adminJson('POST', "/marketing/campaigns/{$campaign->id}/activate", $token, ['reason' => 'Davom'])->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame($campaign->id, Campaigns::activeByCode('tg_ads_1')['id'] ?? null);
        $this->assertSame(1, AuditLog::where('action', 'admin.marketing.campaigns.activated')->count());
    }

    public function test_counts_are_numbers_only_and_say_whether_collection_is_on(): void
    {
        $campaign = $this->makeCampaign();
        $this->customer->forceFill(['phone' => '+998901234567', 'telegram_id' => '7600001'])->save();
        $other = $this->otherCustomer();
        $this->attribute($this->customer, $campaign);
        $this->attribute($other, $campaign);
        DB::table('pending_attributions')->insert([
            ['telegram_id' => '7600009', 'campaign_id' => $campaign->id, 'created_at' => now(), 'expires_at' => now()->addDays(30)],
            ['telegram_id' => '7600010', 'campaign_id' => $campaign->id, 'created_at' => now()->subDays(40), 'expires_at' => now()->subDays(10)],
        ]);
        $token = $this->signIn($this->makeMember());

        $list = $this->adminJson('GET', '/marketing/campaigns', $token)->assertOk()
            ->assertJsonPath('data.data.0.signups', 2)
            ->assertJsonPath('data.collecting', false)
            ->assertJsonPath('data.channels.store_qr', 'Restoran QR kodi');
        config(['analytics.attribution.enabled' => true]);
        $card = $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}", $token)->assertOk()
            ->assertJsonPath('data.counts', ['signups' => 2, 'with_phone' => $other->phone !== null ? 2 : 1, 'pending' => 1])
            ->assertJsonPath('data.collecting', true);

        // No customer in either answer
        foreach ([$list->getContent(), $card->getContent()] as $body) {
            $this->assertStringNotContainsString('998901234567', $body);
            $this->assertStringNotContainsString('7600001', $body);
            $this->assertStringNotContainsString('7600009', $body);
            $this->assertStringNotContainsString('user_id', $body);
            $this->assertStringNotContainsString('telegram_id', $body);
        }
    }

    public function test_the_qr_code_is_a_valid_svg_or_png_of_the_chosen_link(): void
    {
        $campaign = $this->makeCampaign();
        $token = $this->signIn($this->makeMember(PlatformRole::VIEWER));

        $svg = $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}/qr", $token)->assertOk();
        $this->assertStringStartsWith('image/svg+xml', (string) $svg->headers->get('Content-Type'));
        $xml = simplexml_load_string($svg->getContent());
        $this->assertNotFalse($xml);
        $this->assertSame('svg', $xml->getName());

        $png = $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}/qr?target=bot&format=png", $token)->assertOk();
        $this->assertSame('image/png', $png->headers->get('Content-Type'));
        $size = getimagesizefromstring($png->getContent());
        $this->assertNotFalse($size);
        $this->assertSame(IMAGETYPE_PNG, $size[2]);
        $this->assertSame($size[0], $size[1]);
        $this->assertGreaterThan(200, $size[0]);

        $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}/qr?target=landing", $token)->assertOk();
        $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}/qr?format=gif", $token)->assertStatus(422)->assertJsonValidationErrors('format');
        $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}/qr?target=sms", $token)->assertStatus(422)->assertJsonValidationErrors('target');
        $this->adminJson('GET', '/marketing/campaigns/999999/qr', $token)->assertStatus(404);

        // No bot username: the Telegram links do not exist, the site link does
        config(['services.telegram.bot_username' => null]);
        $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}/qr", $token)->assertStatus(422)->assertJsonPath('code', 'link_unavailable');
        $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}/qr?target=landing", $token)->assertOk();
        $this->adminJson('GET', "/marketing/campaigns/{$campaign->id}", $token)->assertOk()->assertJsonPath('data.links.miniapp', null)->assertJsonPath('data.links.bot', null);
    }

    // ---- T3-B1 review fixes ----

    /** A9: `r<store id>_...` is the stores' namespace: RIZQIM's own campaign cannot be typed into it */
    public function test_a_typed_code_in_the_stores_namespace_is_refused(): void
    {
        $token = $this->signIn($this->makeMember());
        $own = 'r' . base_convert((string) $this->store->id, 10, 36);

        foreach (['r1_abcde', 'rzz9_promo', $own . '_abcde'] as $code) {
            $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Xato', 'channel' => 'flyer', 'code' => $code, 'reason' => 'Sinov'])
                ->assertStatus(422)->assertJsonPath('code', 'code_reserved');
        }
        // Another store's prefix for this store's campaign
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Xato', 'channel' => 'flyer', 'code' => $own . 'z_abcde', 'store_id' => $this->store->id, 'reason' => 'Sinov'])
            ->assertStatus(422)->assertJsonPath('code', 'code_reserved');

        // The whole `r<letters and digits>_` shape is reserved (a store id in base 36 can spell a word)
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Ramazon', 'channel' => 'flyer', 'code' => 'ramazon_2027', 'reason' => 'Sinov'])
            ->assertStatus(422)->assertJsonPath('code', 'code_reserved');
        $this->assertSame(0, Campaign::count());
        // Not the namespace: the "r" is not the first character, or no "_" closes the block
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Ramazon', 'channel' => 'flyer', 'code' => 'bahor_r1_x', 'reason' => 'Sinov'])->assertCreated();
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Reklama', 'channel' => 'flyer', 'code' => 'reklama', 'reason' => 'Sinov'])->assertCreated();
        // The store's own prefix for the store's campaign is its namespace
        $this->adminJson('POST', '/marketing/campaigns', $token, ['name' => 'Stol', 'channel' => 'store_qr', 'code' => $own . '_stol1', 'store_id' => $this->store->id, 'reason' => 'Sinov'])->assertCreated();
    }

    /** B-S2: campaigns.id is a 4-byte integer: a bigger id is "no such campaign", never a database error */
    public function test_an_id_beyond_the_column_is_not_found(): void
    {
        $token = $this->signIn($this->makeMember());

        foreach (['99999999999', '2147483648'] as $id) {
            $this->adminJson('GET', "/marketing/campaigns/{$id}", $token)->assertStatus(404)->assertJsonPath('code', 'not_found');
            $this->adminJson('GET', "/marketing/campaigns/{$id}/qr", $token)->assertStatus(404)->assertJsonPath('code', 'not_found');
            $this->adminJson('PATCH', "/marketing/campaigns/{$id}", $token, ['name' => 'Boshqa', 'reason' => 'Sinov'])->assertStatus(404)->assertJsonPath('code', 'not_found');
            $this->adminJson('POST', "/marketing/campaigns/{$id}/activate", $token, ['reason' => 'Sinov'])->assertStatus(404)->assertJsonPath('code', 'not_found');
            $this->adminJson('POST', "/marketing/campaigns/{$id}/deactivate", $token, ['reason' => 'Sinov'])->assertStatus(404)->assertJsonPath('code', 'not_found');
        }
    }

    /** A10: a short name Telegram would not accept is left out of the link and said in the log, once */
    public function test_an_invalid_mini_app_short_name_is_logged_once(): void
    {
        $campaign = $this->makeCampaign();
        config(['services.telegram.miniapp_short_name' => 'my app!']);
        Log::shouldReceive('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'TELEGRAM_MINIAPP_SHORT_NAME'));

        $links = app(CampaignLinks::class);
        $this->assertSame('https://t.me/rizqim_test_bot?startapp=c_tg_ads_1', $links->forCampaign($campaign)['miniapp']);
        $this->assertSame('https://t.me/rizqim_test_bot?startapp=c_tg_ads_1', $links->forCampaign($campaign)['miniapp']);
        // Not set at all is the documented default: nothing to say
        config(['services.telegram.miniapp_short_name' => '']);
        $links->forCampaign($campaign);
    }
}
