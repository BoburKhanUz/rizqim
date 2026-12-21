<?php

namespace Tests\Feature\Analytics;

use App\Enums\UserRole;
use App\Models\PendingAttribution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * T3 step 4 (design 4.2): the bot path. A new customer shares a contact with the bot BEFORE the Mini App opens, so the
 * users row is created by the bot (TelegramMessageHandler::linkContact): /start with a campaign or store link parks
 * it (pending_attributions, first touch, 30 days), and the contact share writes the first-touch row.
 */
class AttributionBotTest extends TestCase
{
    use AttributionFixtures;
    use RefreshDatabase;

    private const SECRET = 'attribution-bot-test-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTelegramBot();
        config([
            'services.telegram.webhook_secret' => self::SECRET,
            'services.telegram.webapp_url' => 'https://app.example.uz/',
            'analytics.attribution.enabled' => true,
        ]);
        Http::fake(['*' => Http::response(['ok' => true])]);
    }

    private function start(int $fromId, string $payload, ?int $chatId = null): TestResponse
    {
        return $this->postJson('/api/v1/telegram/webhook', ['update_id' => 1, 'message' => [
            'message_id' => 1,
            'from' => ['id' => $fromId, 'first_name' => 'Vali'],
            'chat' => ['id' => $chatId ?? $fromId, 'type' => ($chatId ?? $fromId) < 0 ? 'group' : 'private'],
            'text' => trim('/start ' . $payload),
        ]], ['X-Telegram-Bot-Api-Secret-Token' => self::SECRET]);
    }

    private function shareContact(int $fromId): TestResponse
    {
        return $this->postJson('/api/v1/telegram/webhook', ['update_id' => 2, 'message' => [
            'message_id' => 2,
            'from' => ['id' => $fromId, 'first_name' => 'Vali'],
            'chat' => ['id' => $fromId, 'type' => 'private'],
            'contact' => ['phone_number' => '998901234567', 'first_name' => 'Vali', 'user_id' => $fromId],
        ]], ['X-Telegram-Bot-Api-Secret-Token' => self::SECRET]);
    }

    /**
     * The Mini App URLs of the buttons the bot sent.
     *
     * @return list<string>
     */
    private function buttonUrls(): array
    {
        $urls = [];
        foreach (Http::recorded() as [$request]) {
            $markup = $request->data()['reply_markup'] ?? null;
            $markup = is_string($markup) ? json_decode($markup, true) : $markup;
            foreach ($markup['inline_keyboard'] ?? [] as $row) {
                foreach ($row as $button) {
                    if (isset($button['web_app']['url'])) {
                        $urls[] = (string) $button['web_app']['url'];
                    }
                }
            }
        }

        return $urls;
    }

    public function test_start_with_a_campaign_link_parks_it_and_the_first_one_stays(): void
    {
        $first = $this->makeCampaign('first_one');
        $this->makeCampaign('second_one');

        $this->start(7400001, 'c_first_one')->assertOk()->assertJsonPath('status', 'request_contact_sent');

        $pending = DB::table('pending_attributions')->where('telegram_id', '7400001')->sole();
        $this->assertSame($first->id, (int) $pending->campaign_id);
        $this->assertNull($pending->store_id);
        $this->assertEqualsWithDelta(30 * 86400, strtotime($pending->expires_at) - strtotime($pending->created_at), 2);
        $this->assertSame(0, DB::table('users')->where('telegram_id', '7400001')->count(), '/start creates no account');

        // First touch: a second link does not replace an unexpired one
        $this->travel(1)->days();
        $this->start(7400001, 'c_second_one')->assertOk();
        $this->assertSame($first->id, (int) DB::table('pending_attributions')->where('telegram_id', '7400001')->sole()->campaign_id);
        $this->assertSame((string) $pending->created_at, (string) DB::table('pending_attributions')->where('telegram_id', '7400001')->value('created_at'));
    }

    public function test_an_expired_parked_link_is_replaced_and_pruned(): void
    {
        $old = $this->makeCampaign('old_one');
        $new = $this->makeCampaign('new_one');
        DB::table('pending_attributions')->insert(['telegram_id' => '7400010', 'campaign_id' => $old->id, 'created_at' => now()->subDays(31), 'expires_at' => now()->subDay()]);
        DB::table('pending_attributions')->insert(['telegram_id' => '7400011', 'campaign_id' => $old->id, 'created_at' => now()->subDays(31), 'expires_at' => now()->subDay()]);

        $this->start(7400010, 'c_new_one')->assertOk();
        $this->assertSame($new->id, (int) DB::table('pending_attributions')->where('telegram_id', '7400010')->sole()->campaign_id);

        // The daily model:prune takes the expired ones
        $this->assertSame(1, (new PendingAttribution())->pruneAll());
        $this->assertSame(['7400010'], DB::table('pending_attributions')->pluck('telegram_id')->all());
    }

    public function test_an_unknown_or_switched_off_code_parks_nothing_and_the_reply_is_the_same(): void
    {
        $this->makeCampaign('off_one', ['is_active' => false]);
        $this->makeCampaign('live_one');

        $statuses = [
            $this->start(7400020, 'c_nosuch_code')->assertOk()->json('status'),
            $this->start(7400021, 'c_off_one')->assertOk()->json('status'),
            $this->start(7400022, 'c_live_one')->assertOk()->json('status'),
        ];

        $this->assertSame(['request_contact_sent', 'request_contact_sent', 'request_contact_sent'], $statuses);
        $this->assertSame(['7400022'], DB::table('pending_attributions')->pluck('telegram_id')->all());
    }

    public function test_the_contact_share_creates_the_account_and_its_first_touch(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');
        $this->start(7400030, 'c_tg_ads_1')->assertOk();
        $parkedAt = (string) DB::table('pending_attributions')->where('telegram_id', '7400030')->value('created_at');

        $this->travel(2)->hours();
        $this->shareContact(7400030)->assertOk()->assertJsonPath('status', 'contact_linked');

        $user = User::where('telegram_id', '7400030')->sole();
        $this->assertSame(UserRole::CUSTOMER, $user->role);
        $row = DB::table('user_attributions')->where('user_id', $user->id)->sole();
        $this->assertSame($campaign->id, (int) $row->campaign_id);
        $this->assertSame(1, (int) $row->start_kind);
        $this->assertSame(2, (int) $row->source, 'bot contact share');
        $this->assertSame($parkedAt, (string) $row->first_seen_at, 'when the link was first opened');
        $this->assertSame(0, DB::table('pending_attributions')->count(), 'consumed');

        // The Mini App sign-in that follows, even by another campaign's link, does not overwrite it
        $other = $this->makeCampaign('other_one');
        $this->telegramLogin(7400030, signed: 'c_other_one')->assertOk()->assertJsonPath('data.user.id', $user->id);
        $this->assertSame($campaign->id, (int) DB::table('user_attributions')->where('user_id', $user->id)->sole()->campaign_id);
        $this->assertSame(0, DB::table('user_attributions')->where('campaign_id', $other->id)->count());
    }

    public function test_a_contact_share_without_a_parked_link_leaves_no_row(): void
    {
        $this->shareContact(7400040)->assertOk()->assertJsonPath('status', 'contact_linked');

        $this->assertDatabaseHas('users', ['telegram_id' => '7400040']);
        $this->assertSame(0, DB::table('user_attributions')->count(), 'organic: the absence of a row');
    }

    public function test_someone_who_already_has_an_account_is_not_parked(): void
    {
        $this->makeCampaign('tg_ads_1');
        User::create(['name' => 'Bor', 'telegram_id' => '7400050', 'phone' => '+998901112233', 'role' => UserRole::CUSTOMER]);

        $this->start(7400050, 'c_tg_ads_1')->assertOk()->assertJsonPath('status', 'welcome_sent');

        $this->assertSame(0, DB::table('pending_attributions')->count());
        $this->assertSame(0, DB::table('user_attributions')->count());
    }

    public function test_a_store_link_parks_the_store_and_the_buttons_open_its_page(): void
    {
        $store = $this->makeLinkStore();

        $this->start(7400060, 's_' . $store->uuid)->assertOk()->assertJsonPath('status', 'request_contact_sent');
        $this->assertSame($store->id, (int) DB::table('pending_attributions')->where('telegram_id', '7400060')->sole()->store_id);

        $this->shareContact(7400060)->assertOk();
        $row = DB::table('user_attributions')->sole();
        $this->assertSame($store->id, (int) $row->store_id);
        $this->assertNull($row->campaign_id);
        $this->assertSame(3, (int) $row->start_kind);
        $this->assertSame(['https://app.example.uz/store/' . $store->uuid], $this->buttonUrls(), 'after the contact: the store page');

        // A customer who has a phone already: the welcome button opens the store too
        Http::fake(['*' => Http::response(['ok' => true])]);
        $this->start(7400060, 's_' . $store->uuid)->assertOk()->assertJsonPath('status', 'welcome_sent');
        $this->assertContains('https://app.example.uz/store/' . $store->uuid, $this->buttonUrls());

        // A store's own campaign leads to the same page
        $this->makeCampaign('r1_abcde', ['store_id' => $store->id]);
        $this->start(7400060, 'c_r1_abcde')->assertOk()->assertJsonPath('status', 'welcome_sent');
        $this->assertSame(1, DB::table('user_attributions')->count());
    }

    public function test_the_group_binding_store_link_and_invites_work_as_before_and_are_never_parked(): void
    {
        $store = $this->makeLinkStore('Guruh Oshxona');
        User::create(['name' => 'Ega', 'telegram_id' => '7400070', 'store_id' => $store->id, 'role' => UserRole::OWNER]);
        $invited = User::create(['name' => 'Kassir', 'telegram_id' => 'temp_x1', 'store_id' => $store->id, 'role' => UserRole::CASHIER]);
        $invited->forceFill(['telegram_invite_token' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d'])->save();

        $this->start(7400070, 'store_' . $store->uuid, -100777)->assertOk()->assertJsonPath('status', 'store_linked');
        $this->assertSame('-100777', (string) $store->fresh()->telegram_admin_chat_id);

        $this->start(7400071, 'invite_9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d')->assertOk()->assertJsonPath('status', 'employee_linked');
        $this->assertSame('7400071', (string) $invited->fresh()->telegram_id);

        $this->assertSame(0, DB::table('pending_attributions')->count());
        $this->assertSame(0, DB::table('user_attributions')->count());
    }

    public function test_with_attribution_off_start_and_the_contact_share_write_nothing(): void
    {
        config(['analytics.attribution.enabled' => false]);
        $this->makeCampaign('tg_ads_1');
        $store = $this->makeLinkStore();

        $this->start(7400080, 'c_tg_ads_1')->assertOk()->assertJsonPath('status', 'request_contact_sent');
        $this->start(7400081, 's_' . $store->uuid)->assertOk()->assertJsonPath('status', 'request_contact_sent');
        $this->assertSame(0, DB::table('pending_attributions')->count());

        DB::enableQueryLog();
        $this->shareContact(7400080)->assertOk()->assertJsonPath('status', 'contact_linked');
        $touching = array_filter(DB::getQueryLog(), fn (array $q) => preg_match('/"(campaigns|user_attributions|pending_attributions)"/', $q['query']) === 1);
        DB::disableQueryLog();

        $this->assertSame([], $touching);
        $this->assertDatabaseHas('users', ['telegram_id' => '7400080']);
        $this->assertSame(0, DB::table('user_attributions')->count());
    }

    /** A13: a campaign or store link sent in a group chat is nobody's launch: nothing parked, nothing answered */
    public function test_a_campaign_or_store_link_in_a_group_chat_is_ignored(): void
    {
        $this->makeCampaign('tg_ads_1');
        $store = $this->makeLinkStore();

        $this->start(7400090, 'c_tg_ads_1', -100888)->assertOk()->assertJsonPath('status', 'ignored');
        $this->start(7400090, 's_' . $store->uuid, -100888)->assertOk()->assertJsonPath('status', 'ignored');

        $this->assertSame(0, DB::table('pending_attributions')->count());
        Http::assertNothingSent();
        $this->assertNull($store->fresh()->telegram_admin_chat_id, 'not the group-binding link');
    }

    /** A5: the parked link is checked again at the contact share */
    public function test_a_parked_link_of_a_campaign_switched_off_since_attributes_nothing_at_the_contact_share(): void
    {
        $campaign = $this->makeCampaign('tg_ads_1');
        $store = $this->makeLinkStore();
        $this->start(7400100, 'c_tg_ads_1')->assertOk();
        $this->start(7400101, 's_' . $store->uuid)->assertOk();
        $this->assertSame(2, DB::table('pending_attributions')->count());

        app(\App\Services\Admin\Marketing\Campaigns::class)->update($campaign, ['is_active' => false]);
        $store->update(['is_active' => false]);
        Http::fake(['*' => Http::response(['ok' => true])]);
        $this->shareContact(7400100)->assertOk()->assertJsonPath('status', 'contact_linked');
        $this->shareContact(7400101)->assertOk()->assertJsonPath('status', 'contact_linked');

        $this->assertSame(2, User::whereIn('telegram_id', ['7400100', '7400101'])->count());
        $this->assertSame(0, DB::table('user_attributions')->count());
        $this->assertSame(0, DB::table('pending_attributions')->count());
        foreach ($this->buttonUrls() as $url) {
            $this->assertStringNotContainsString('/store/', $url);
        }
    }
}
