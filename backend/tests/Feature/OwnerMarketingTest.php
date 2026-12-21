<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Store;
use App\Models\User;
use App\Services\Store\StoreCampaigns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * T3 step 21: the store's own customer link (`s_<uuid>`), its QR code and its own campaigns (partner web "Marketing").
 * Store-wide and audited; another store's campaign is not found; at most 20 switched on; the counts come from the
 * store's own delivered orders only and name no customer.
 */
class OwnerMarketingTest extends TestCase
{
    use AccessFixtures;
    use RefreshDatabase;

    private Store $otherStore;

    private User $otherOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->otherStore = $this->makeStore('Boshqa Oshxona');
        $this->otherOwner = $this->makeStaff(UserRole::OWNER, null, $this->otherStore);
        config(['services.telegram.bot_username' => 'rizqim_test_bot', 'services.telegram.miniapp_short_name' => null]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(User $user, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'sanctum')->json($method, '/api/v1/owner/marketing' . $uri, $data);
    }

    private function attribute(User $user, Store $store, ?Campaign $campaign = null): void
    {
        DB::table('user_attributions')->insert([
            'user_id' => $user->id, 'campaign_id' => $campaign?->id, 'store_id' => $store->id,
            'start_kind' => $campaign !== null ? 1 : 3, 'source' => 1, 'first_seen_at' => now(), 'created_at' => now(),
        ]);
    }

    private function storeCampaign(Store $store, string $code, array $attributes = []): Campaign
    {
        return Campaign::create(array_merge(['code' => $code, 'name' => 'Stol QR', 'channel' => 'store_qr', 'store_id' => $store->id, 'starts_at' => now()->subDay(), 'is_active' => true], $attributes));
    }

    public function test_the_link_is_the_bare_store_link_with_its_qr_code(): void
    {
        $uuid = (string) $this->store->uuid;

        $this->api($this->owner, 'GET', '/link')->assertOk()
            ->assertJsonPath('data.links.miniapp', "https://t.me/rizqim_test_bot?startapp=s_{$uuid}")
            ->assertJsonPath('data.links.bot', "https://t.me/rizqim_test_bot?start=s_{$uuid}")
            ->assertJsonPath('data.counts', ['signups' => 0, 'customers_ordered' => 0, 'orders' => 0, 'revenue' => '0.00'])
            ->assertJsonPath('data.totals.signups', 0)
            ->assertJsonPath('data.collecting', false);
        // Telegram's limit for a bot start parameter
        $this->assertLessThanOrEqual(64, strlen('s_' . $uuid));

        $svg = $this->api($this->owner, 'GET', '/link/qr')->assertOk();
        $this->assertStringStartsWith('image/svg+xml', (string) $svg->headers->get('Content-Type'));
        $this->assertSame('svg', simplexml_load_string($svg->getContent())->getName());
        $png = $this->api($this->owner, 'GET', '/link/qr', ['format' => 'png'])->assertOk();
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($png->getContent())[2]);
        $this->api($this->owner, 'GET', '/link/qr', ['format' => 'gif'])->assertStatus(422);

        config(['services.telegram.miniapp_short_name' => 'app']);
        $this->api($this->owner, 'GET', '/link')->assertOk()->assertJsonPath('data.links.miniapp', "https://t.me/rizqim_test_bot/app?startapp=s_{$uuid}");

        config(['services.telegram.bot_username' => null]);
        $this->api($this->owner, 'GET', '/link')->assertOk()->assertJsonPath('data.links.miniapp', null);
        $this->api($this->owner, 'GET', '/link/qr')->assertStatus(422)->assertJsonPath('data.reason', 'link_unavailable');
    }

    public function test_store_wide_only_and_by_permission(): void
    {
        $campaign = $this->storeCampaign($this->store, 'r1_aaaaa');
        $this->json('GET', '/api/v1/owner/marketing/link')->assertStatus(401);

        // The fixture's manager is bound to a branch
        foreach ([['GET', '/link'], ['GET', '/link/qr'], ['GET', '/campaigns']] as [$method, $uri]) {
            // B-S5: a refused read says what the T2 period statement says; a refused change keeps `store_wide_only`
            $this->api($this->manager, $method, $uri)->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_report');
            $this->api($this->courier, $method, $uri)->assertStatus(403);
        }
        // With settings.manage (a row written directly: it is not grantable through the API) the controller itself refuses
        \App\Models\RolePermissionOverride::create(['store_id' => $this->store->id, 'role' => 'manager', 'permission' => 'settings.manage', 'allowed' => true]);
        $bound = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $this->api($bound, 'GET', '/campaigns')->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_report');
        $this->api($bound, 'POST', '/campaigns', ['name' => 'Yangi', 'channel' => 'flyer'])->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_only');
        $this->api($bound, 'PATCH', "/campaigns/{$campaign->id}", ['name' => 'Yangi'])->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_only');
        $this->api($bound, 'POST', "/campaigns/{$campaign->id}/deactivate")->assertStatus(403)->assertJsonPath('data.reason', 'store_wide_only');
        $this->api($this->manager, 'POST', '/campaigns', ['name' => 'Yangi', 'channel' => 'flyer'])->assertStatus(403);
        $this->api($this->manager, 'PATCH', "/campaigns/{$campaign->id}", ['name' => 'Yangi'])->assertStatus(403);
        $this->api($this->manager, 'POST', "/campaigns/{$campaign->id}/deactivate")->assertStatus(403);
        $this->api($this->customer, 'GET', '/link')->assertStatus(403);

        // A store-wide manager reads; changing needs settings.manage like every other setting
        $storeWide = $this->makeStaff(UserRole::MANAGER);
        $this->api($storeWide, 'GET', '/campaigns')->assertOk()->assertJsonCount(1, 'data.data');

        $this->assertSame('Stol QR', $campaign->refresh()->name);
        $this->assertTrue($campaign->is_active);
        $this->assertSame(1, Campaign::count());
    }

    public function test_a_campaign_is_created_with_a_server_made_code_changed_switched_off_and_audited(): void
    {
        $this->api($this->owner, 'POST', '/campaigns', ['name' => 'Y', 'channel' => 'flyer'])->assertStatus(422)->assertJsonValidationErrors('name');
        // Telegram ads and the public site are RIZQIM's channels
        $this->api($this->owner, 'POST', '/campaigns', ['name' => 'Reklama', 'channel' => 'telegram_ads'])->assertStatus(422)->assertJsonValidationErrors('channel');
        $this->api($this->owner, 'POST', '/campaigns', ['name' => 'Eski', 'channel' => 'flyer', 'ends_at' => now()->subDay()->toIso8601String()])->assertStatus(422)->assertJsonValidationErrors('ends_at');

        // A code or a store in the body is not read: the server makes the code, the store is the caller's
        $response = $this->api($this->owner, 'POST', '/campaigns', ['name' => 'Stol QR', 'channel' => 'store_qr', 'code' => 'mine_code', 'store_id' => $this->otherStore->id])
            ->assertCreated()->assertJsonPath('data.status', 'active')->assertJsonPath('data.counts.signups', 0);
        $campaign = Campaign::sole();
        $this->assertSame($this->store->id, $campaign->store_id);
        $this->assertSame($this->owner->id, $campaign->created_by);
        $this->assertMatchesRegularExpression('/^r' . base_convert((string) $this->store->id, 10, 36) . '_[a-z0-9]{5}$/', $campaign->code);
        $response->assertJsonPath('data.code', $campaign->code)
            ->assertJsonPath('data.links.miniapp', 'https://t.me/rizqim_test_bot?startapp=c_' . $campaign->code);
        $this->assertArrayNotHasKey('landing', $response->json('data.links'));

        $created = AuditLog::where('action', 'marketing.campaign.created')->sole();
        $this->assertSame($this->owner->id, (int) $created->user_id);
        $this->assertSame($this->store->id, (int) $created->store_id);

        $this->api($this->owner, 'PATCH', "/campaigns/{$campaign->id}", ['name' => 'Peshtaxta QR', 'ends_at' => now()->addMonth()->toIso8601String()])
            ->assertOk()->assertJsonPath('data.name', 'Peshtaxta QR');
        $this->assertSame($campaign->code, $campaign->refresh()->code);
        $this->assertSame(1, AuditLog::where('action', 'marketing.campaign.updated')->count());
        // Nothing changed: nothing recorded
        $this->api($this->owner, 'PATCH', "/campaigns/{$campaign->id}", ['name' => 'Peshtaxta QR'])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'marketing.campaign.updated')->count());

        $this->api($this->owner, 'GET', '/link/qr', ['campaign_id' => $campaign->id])->assertOk();

        $this->api($this->owner, 'POST', "/campaigns/{$campaign->id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.status', 'inactive');
        $this->assertSame(1, AuditLog::where('action', 'marketing.campaign.deactivated')->count());
        $this->assertSame(1, Campaign::count(), 'never deleted');
        $this->api($this->owner, 'DELETE', "/campaigns/{$campaign->id}")->assertStatus(405);
    }

    public function test_another_stores_and_the_platforms_campaigns_are_not_found(): void
    {
        $mine = $this->storeCampaign($this->store, 'r1_mine1');
        $theirs = $this->storeCampaign($this->otherStore, 'r2_their', ['name' => 'Ularniki']);
        $platform = Campaign::create(['code' => 'tg_ads_1', 'name' => 'RIZQIM', 'channel' => 'telegram_ads', 'starts_at' => now()->subDay(), 'is_active' => true]);

        $list = $this->api($this->owner, 'GET', '/campaigns')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $mine->id);
        $this->assertStringNotContainsString('Ularniki', $list->getContent());
        $this->assertStringNotContainsString('r2_their', $list->getContent());
        $this->assertStringNotContainsString('tg_ads_1', $list->getContent());

        foreach ([$theirs, $platform] as $foreign) {
            $this->api($this->owner, 'PATCH', "/campaigns/{$foreign->id}", ['name' => 'Meniki'])->assertStatus(404);
            $this->api($this->owner, 'POST', "/campaigns/{$foreign->id}/deactivate")->assertStatus(404);
            $this->api($this->owner, 'GET', '/link/qr', ['campaign_id' => $foreign->id])->assertStatus(404);
            $this->assertNotSame('Meniki', $foreign->refresh()->name);
            $this->assertTrue($foreign->is_active);
        }
        $this->assertSame(0, AuditLog::where('action', 'like', 'marketing.campaign.%')->count());

        $this->api($this->otherOwner, 'GET', '/campaigns')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $theirs->id);
    }

    public function test_at_most_twenty_campaigns_are_switched_on_at_once(): void
    {
        for ($i = 1; $i <= StoreCampaigns::MAX_ACTIVE - 1; $i++) {
            $this->storeCampaign($this->store, 'r1_n' . str_pad((string) $i, 4, '0', STR_PAD_LEFT));
        }
        // Switched off, ended and another store's do not count
        $this->storeCampaign($this->store, 'r1_off01', ['is_active' => false]);
        $this->storeCampaign($this->store, 'r1_end01', ['ends_at' => now()->subHour()]);
        $this->storeCampaign($this->otherStore, 'r2_other');

        $this->api($this->owner, 'POST', '/campaigns', ['name' => 'Yigirmanchi', 'channel' => 'flyer'])->assertCreated();
        $this->api($this->owner, 'POST', '/campaigns', ['name' => 'Ortiqcha', 'channel' => 'flyer'])
            ->assertStatus(422)->assertJsonPath('data.reason', 'campaign_limit');
        $this->assertSame(StoreCampaigns::MAX_ACTIVE, Campaign::where('store_id', $this->store->id)->where('is_active', true)->whereNull('ends_at')->count());
        $this->api($this->owner, 'GET', '/campaigns')->assertOk()->assertJsonPath('data.limit', 20);

        // Switching one off makes room
        $first = Campaign::where('store_id', $this->store->id)->where('is_active', true)->whereNull('ends_at')->firstOrFail();
        $this->api($this->owner, 'POST', "/campaigns/{$first->id}/deactivate")->assertOk();
        $this->api($this->owner, 'POST', '/campaigns', ['name' => 'Endi sigadi', 'channel' => 'flyer'])->assertCreated();
    }

    public function test_counts_come_from_the_stores_own_delivered_orders_only_and_name_nobody(): void
    {
        config(['analytics.attribution.enabled' => true]);
        $campaign = $this->storeCampaign($this->store, 'r1_count');
        $byLink = $this->makeCustomer(0, ['telegram_id' => '7700001', 'name' => 'Havola Mijoz']);
        $byCampaign = $this->makeCustomer(0, ['telegram_id' => '7700002', 'name' => 'Kampaniya Mijoz']);
        $silent = $this->makeCustomer(0, ['telegram_id' => '7700003']);
        $theirs = $this->makeCustomer(0, ['telegram_id' => '7700004']);
        $this->attribute($byLink, $this->store);
        $this->attribute($byCampaign, $this->store, $campaign);
        $this->attribute($silent, $this->store, $campaign);
        $this->attribute($theirs, $this->otherStore);

        // Own delivered orders count
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $byLink->id, 'total_price' => 40000]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $byLink->id, 'total_price' => 60000.50]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $byCampaign->id, 'total_price' => 25000]);
        // Not delivered, an organic customer's, and anything at or of another store never do
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $byLink->id, 'total_price' => 999000]);
        $this->makeOrder(OrderStatus::NEW, ['user_id' => $byCampaign->id, 'total_price' => 999000]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $this->customer->id, 'total_price' => 999000]);
        $otherBranch = $this->makeBranch($this->otherStore, 'Ularning filiali');
        $this->makeOrder(OrderStatus::DELIVERED, ['store_id' => $this->otherStore->id, 'branch_id' => $otherBranch->id, 'user_id' => $byLink->id, 'total_price' => 777000]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $theirs->id, 'total_price' => 888000]);

        $link = $this->api($this->owner, 'GET', '/link')->assertOk()
            ->assertJsonPath('data.counts', ['signups' => 1, 'customers_ordered' => 1, 'orders' => 2, 'revenue' => '100000.50'])
            ->assertJsonPath('data.totals', ['signups' => 3, 'customers_ordered' => 2, 'orders' => 3, 'revenue' => '125000.50'])
            ->assertJsonPath('data.collecting', true);
        $list = $this->api($this->owner, 'GET', '/campaigns')->assertOk()
            ->assertJsonPath('data.data.0.counts', ['signups' => 2, 'customers_ordered' => 1, 'orders' => 1, 'revenue' => '25000.00']);

        // The other store sees its own one signup and none of this store's money
        $this->api($this->otherOwner, 'GET', '/link')->assertOk()
            ->assertJsonPath('data.totals', ['signups' => 1, 'customers_ordered' => 0, 'orders' => 0, 'revenue' => '0.00']);

        // No customer in any answer: no phone, Telegram id, user id or name
        foreach ([$link->getContent(), $list->getContent()] as $body) {
            $this->assertDoesNotMatchRegularExpression('/\+?998\d{9}/', $body);
            $this->assertStringNotContainsString('telegram_id', $body);
            $this->assertStringNotContainsString('user_id', $body);
            $this->assertStringNotContainsString('7700001', $body);
            $this->assertStringNotContainsString('Mijoz', $body);
        }
    }

    // ---- T3-B1 review fixes ----

    /** A1: an ended campaign brought back by a new end counts against the same limit as a new one */
    public function test_reviving_an_ended_campaign_cannot_pass_the_limit(): void
    {
        for ($i = 1; $i <= StoreCampaigns::MAX_ACTIVE; $i++) {
            $this->storeCampaign($this->store, 'r1_n' . str_pad((string) $i, 4, '0', STR_PAD_LEFT));
        }
        $ended = $this->storeCampaign($this->store, 'r1_end01', ['ends_at' => now()->subHour()]);
        $live = Campaign::where('store_id', $this->store->id)->whereNull('ends_at')->firstOrFail();

        foreach ([now()->addMonth()->toIso8601String(), null] as $endsAt) {
            $this->api($this->owner, 'PATCH', "/campaigns/{$ended->id}", ['ends_at' => $endsAt])
                ->assertStatus(422)->assertJsonPath('data.reason', 'campaign_limit');
        }
        $this->assertTrue($ended->refresh()->ends_at->isPast());
        $this->assertSame(0, AuditLog::where('action', 'marketing.campaign.updated')->count());

        // What does not bring a campaign back is not counted: a rename of the ended one, a new end of a live one
        $this->api($this->owner, 'PATCH', "/campaigns/{$ended->id}", ['name' => 'Eski aksiya'])->assertOk();
        $this->api($this->owner, 'PATCH', "/campaigns/{$live->id}", ['ends_at' => now()->addMonth()->toIso8601String()])->assertOk();

        // Room made: the revival goes through
        $this->api($this->owner, 'POST', "/campaigns/{$live->id}/deactivate")->assertOk();
        $this->api($this->owner, 'PATCH', "/campaigns/{$ended->id}", ['ends_at' => null])->assertOk()->assertJsonPath('data.status', 'active');
    }

    /** B-S2: campaigns.id is a 4-byte integer */
    public function test_an_id_beyond_the_column_is_not_found(): void
    {
        foreach (['99999999999', '2147483648'] as $id) {
            $this->api($this->owner, 'PATCH', "/campaigns/{$id}", ['name' => 'Meniki'])->assertStatus(404);
            $this->api($this->owner, 'POST', "/campaigns/{$id}/deactivate")->assertStatus(404);
            $this->api($this->owner, 'GET', '/link/qr', ['campaign_id' => $id])->assertStatus(422)->assertJsonValidationErrors('campaign_id');
        }
        $this->assertNull(app(StoreCampaigns::class)->find($this->store, 99999999999));
    }

    /** B-S4: a store keeps at most 200 campaigns in all (they are never deleted) */
    public function test_a_store_has_at_most_two_hundred_campaigns_in_all(): void
    {
        $rows = [];
        for ($i = 1; $i <= StoreCampaigns::MAX_TOTAL - 1; $i++) {
            $rows[] = ['uuid' => (string) \Illuminate\Support\Str::uuid(), 'code' => 'r1_t' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'name' => 'Eski', 'channel' => 'flyer', 'store_id' => $this->store->id, 'starts_at' => now()->subYear(), 'is_active' => false, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('campaigns')->insert($rows);
        // Another store's rows are not this store's
        $this->storeCampaign($this->otherStore, 'r2_other');

        $this->api($this->owner, 'POST', '/campaigns', ['name' => 'Oxirgisi', 'channel' => 'flyer'])->assertCreated();
        $this->api($this->owner, 'POST', '/campaigns', ['name' => 'Ortiqcha', 'channel' => 'flyer'])
            ->assertStatus(422)->assertJsonPath('data.reason', 'campaign_total_limit');
        $this->assertSame(StoreCampaigns::MAX_TOTAL, Campaign::where('store_id', $this->store->id)->count());
        $this->api($this->owner, 'GET', '/campaigns')->assertOk()->assertJsonPath('data.total_limit', 200)->assertJsonCount(200, 'data.data');
        $this->api($this->otherOwner, 'POST', '/campaigns', ['name' => 'Ularniki', 'channel' => 'flyer'])->assertCreated();
    }
}
