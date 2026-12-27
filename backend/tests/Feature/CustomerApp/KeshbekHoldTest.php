<?php

namespace Tests\Feature\CustomerApp;

use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\SignInNotice;
use App\Domain\CustomerApp\Identity\SignInNotices;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\Auth\CustomerApp\CustomerAppFlow;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * Phase 9, C0-S2 (plan 3.1, H5) and the review of it (m4): whose keshbek waits a day in the customer app, through the
 * real sign-in. It guards one thing: whoever got into somebody's account with an SMS code (a stolen or resold number).
 */
class KeshbekHoldTest extends TestCase
{
    use AppCheckout;
    use CustomerAppFlow;
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    private const CHAT = '700200300';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpCustomerApp();
        $this->travelTo(now()->startOfSecond());
        // The sessions here last for days without a renewal
        config(['auth.tokens.access_ttl' => 60 * 24 * 10]);
    }

    private function rich(int $userId): void
    {
        User::findOrFail($userId)->forceFill(['balance' => '900000.00'])->save();
    }

    private function preview(string $token): mixed
    {
        return $this->with($token, 'POST', '/orders/preview', collect($this->cart())->except(['payment_method', 'expected_total'])->all())->assertOk()->json('data');
    }

    /** The preview and the order say the same */
    private function assertNotHeld(string $token): void
    {
        $this->assertArrayNotHasKey('keshbek_held_until', $this->preview($token));
        $this->place($token, (string) Str::uuid(), ['payment_method' => 'keshbek'])->assertCreated();
    }

    private function assertHeldUntil(\DateTimeInterface $until, string $token): void
    {
        $this->assertSame(Carbon::instance($until)->toIso8601String(), $this->preview($token)['keshbek_held_until'] ?? null);
        $before = Order::count();
        $this->place($token, (string) Str::uuid(), ['payment_method' => 'keshbek'])->assertStatus(400)
            ->assertExactJson(CustomerContractTest::fixture('order.400.new_device_hold.json'));
        $this->assertSame($before, Order::count());
    }

    // Whom it does not hold

    public function test_a_new_account_is_not_held_on_the_install_it_was_opened_on(): void
    {
        $new = $this->verify()->assertOk()->assertJsonPath('data.is_new_user', true)->json('data');
        $this->rich($new['user']['id']);
        $this->assertNotHeld($new['token']);

        // Signed in again there (no sign-out): the same known install, though the holder gets a notice of it
        $this->travel(5)->minutes();
        $again = $this->verify()->assertOk()->json('data');
        $this->assertSame($new['device']['uuid'], $again['device']['uuid']);
        $this->assertSame(1, SignInNotice::count());
        $this->assertNotHeld($again['token']);

        // Another install of the account is a new device as ever, and so is this one after a sign-out
        $other = $this->signInAsMine(uuid: self::OTHER_DEVICE);
        $this->assertHeldUntil(now()->addDay(), $other['token']);
        $this->as($again['token'], 'POST', '/auth/logout')->assertOk();
        $this->travel(1)->minutes();
        $this->assertHeldUntil(now()->addDay(), $this->signInAsMine()['token']);
    }

    public function test_a_sign_in_the_holder_approved_in_telegram_is_not_held(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $this->rich($holder->id);

        $session = $this->signInWithTelegram(self::CHAT);
        $this->assertNotHeld($session['token']);

        // "It was me" of the Mini App changes nothing, nor does the end of the notice
        $notice = SignInNotice::sole();
        $this->as($this->miniAppToken($holder), 'POST', "/me/sign-in-notice/{$notice->public_id}/answer", ['answer' => 'me'])->assertOk();
        $this->assertNotHeld($session['token']);
        SignInNotice::query()->delete();
        $this->assertNotHeld($session['token']);

        // Signed out, and in again with a new approval
        $this->as($session['token'], 'POST', '/auth/logout')->assertOk();
        $session = $this->signInWithTelegram(self::CHAT);
        $this->assertNotHeld($session['token']);

        // "Not me" in the bot after all: no session is left, so nothing pays
        $this->assertTrue(app(SignInNotices::class)->pressNotMe(SignInNotice::latest('id')->firstOrFail()->public_id, self::CHAT));
        $this->place($session['token'], (string) Str::uuid(), ['payment_method' => 'keshbek'])->assertStatus(401);
        $this->assertSame([], DeviceAccountLink::whereNull('revoked_at')->pluck('id')->all());
    }

    public function test_the_mini_app_is_never_told_of_a_hold(): void
    {
        $this->rich($this->customer->id);
        $this->assertNotHeld($this->miniAppToken($this->customer));
    }

    // The thief: has the SMS codes of the number, and phones of their own

    public function test_whoever_has_only_the_sms_codes_waits_a_day_whatever_they_try(): void
    {
        $holder = $this->customer();
        $this->rich($holder->id);
        $own = $this->signInAsMine();
        $this->travel(3)->days();
        $this->assertNotHeld($own['token']);

        // In on their own phone: the holder's trusted install lends them nothing
        $thief = $this->signInAsMine(uuid: self::OTHER_DEVICE);
        $until = now()->addDay();
        $this->assertHeldUntil($until, $thief['token']);
        // The code again on the same phone, a renewed session: the time neither starts anew nor gets shorter
        $this->travel(2)->hours();
        $thief = $this->verify(device: $this->device(self::OTHER_DEVICE))->assertOk()->json('data');
        $this->assertHeldUntil($until, $thief['token']);
        $thief = $this->anonymous('/auth/refresh', ['refresh_token' => $thief['refresh_token'], 'device_uuid' => $thief['device']['uuid']])->assertOk()->json('data');
        $this->assertHeldUntil($until, $thief['token']);

        // A second phone of theirs answers "it was me" for the first, or the first for itself
        $second = $this->signInAsMine(uuid: self::THIRD_DEVICE);
        foreach (SignInNotice::where('device_id', Device::where('uuid', $thief['device']['uuid'])->value('id'))->pluck('public_id') as $notice) {
            foreach ([$thief, $second] as $session) {
                $this->as($session['token'], 'POST', "/me/sign-in-notice/{$notice}/answer", ['answer' => 'me'])->assertNotFound();
            }
        }
        $this->assertHeldUntil($until, $thief['token']);

        // Out and in again, or by a spent token: a new device, a whole day
        $this->travel(20)->hours();
        $this->anonymous('/auth/logout', ['refresh_token' => $thief['refresh_token']])->assertOk();
        $thief = $this->signInAsMine(uuid: self::OTHER_DEVICE);
        $this->assertHeldUntil(now()->addDay(), $thief['token']);

        // The holder hears of it and ends it
        $this->as($own['token'], 'POST', '/me/sign-in-notice/' . $this->as($own['token'], 'GET', '/me/sign-in-notice')->json('data.notice.id') . '/answer', ['answer' => 'not_me'])->assertOk();
        $this->place($thief['token'], (string) Str::uuid(), ['payment_method' => 'keshbek'])->assertStatus(401);
        $this->assertHeldUntil(now()->addDay(), $this->signInAsMine(uuid: self::OTHER_DEVICE)['token']);
    }

    public function test_the_thief_of_a_just_opened_account_waits_as_well(): void
    {
        // The account was opened a moment ago on its holder's phone
        $new = $this->verify()->assertOk()->json('data');
        $this->rich($new['user']['id']);
        $thief = $this->signInAsMine(uuid: self::OTHER_DEVICE);

        $this->assertHeldUntil(now()->addDay(), $thief['token']);
        $this->assertNotHeld($new['token']);
    }

    /** @return array<string, array{bool}> */
    public static function ways(): array
    {
        return ['"not mine"' => [false], '"I cannot reach Telegram"' => [true]];
    }

    #[DataProvider('ways')]
    public function test_a_new_account_instead_of_the_holders_reaches_none_of_its_keshbek(bool $telegram): void
    {
        $holder = $this->customer(telegramId: $telegram ? self::CHAT : null);
        $this->rich($holder->id);
        $step = $this->verify()->assertStatus(202)->json('data');
        $new = ($telegram ? $this->anonymous('/auth/phone/approval/decline', ['approval_token' => $step['approval_token']])
            : $this->anonymous('/auth/phone/claim', ['claim_token' => $step['claim_token'], 'answer' => 'not_mine']))->assertOk()->json('data');

        // Not held, and nothing to spend
        $this->assertNotSame($holder->id, $new['user']['id']);
        $this->assertArrayNotHasKey('keshbek_held_until', $this->preview($new['token']));
        $refused = $this->place($new['token'], (string) Str::uuid(), ['payment_method' => 'keshbek'])->assertStatus(400);
        $this->assertNotSame('new_device_hold', $refused->json('data.reason'));
        $this->assertSame([0, '900000.00'], [Order::count(), (string) DB::table('users')->where('id', $holder->id)->value('balance')]);
    }

    public function test_an_approval_vouches_for_the_install_it_was_given_for_and_no_other(): void
    {
        $holder = $this->customer(telegramId: self::CHAT);
        $this->rich($holder->id);
        $approved = $this->signInWithTelegram(self::CHAT);
        // The Telegram is gone from the account later: SMS alone opens it
        $holder->refresh()->forceFill(['telegram_id' => null])->save();
        $thief = $this->signInAsMine(uuid: self::OTHER_DEVICE);

        $this->assertHeldUntil(now()->addDay(), $thief['token']);
        $this->assertNotHeld($approved['token']);
        // The approved install itself, signed out and opened by SMS alone
        $this->as($approved['token'], 'POST', '/auth/logout')->assertOk();
        $this->assertHeldUntil(now()->addDay(), $this->signInAsMine()['token']);
    }

    // An install that lost its link

    /** @return array<string, array{string}> */
    public static function staleToken(): array
    {
        return ['a refresh' => ['/auth/refresh'], 'a sign-out' => ['/auth/logout']];
    }

    #[DataProvider('staleToken')]
    public function test_a_token_of_an_older_session_takes_nothing_from_the_one_alive_on_the_device(string $uri): void
    {
        $holder = $this->customer();
        $this->rich($holder->id);
        $old = $this->signInAsMine();
        $next = $this->anonymous('/auth/refresh', ['refresh_token' => $old['refresh_token'], 'device_uuid' => $old['device']['uuid']])->assertOk()->json('data');
        $this->as($next['token'], 'GET', '/user')->assertOk();
        $this->travel(2)->days();
        // Signed in again on the same install
        $session = $this->verify()->assertOk()->json('data');
        $this->assertSame($old['device']['uuid'], $session['device']['uuid']);

        $this->anonymous($uri, ['refresh_token' => $old['refresh_token'], 'device_uuid' => $old['device']['uuid']]);

        $this->as($session['token'], 'GET', '/user')->assertOk();
        $this->assertNotHeld($session['token']);
        $this->assertNull(DeviceAccountLink::sole()->revoked_at);

        // The same with a token of the session that is alive: a copy of it is somewhere. It ends, and the install is new
        $renewed = $this->anonymous('/auth/refresh', ['refresh_token' => $session['refresh_token'], 'device_uuid' => $old['device']['uuid']])->assertOk()->json('data');
        $this->as($renewed['token'], 'GET', '/user')->assertOk();
        $this->travel(1)->days();
        $this->anonymous($uri, ['refresh_token' => $session['refresh_token'], 'device_uuid' => $old['device']['uuid']]);
        $this->assertNotNull(DeviceAccountLink::sole()->revoked_at);
        $this->verify()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
    }

    public function test_an_install_whose_link_is_lost_waits_a_day_and_not_for_ever(): void
    {
        $this->rich($this->customer->id);
        $token = $this->appToken($this->customer);
        $lost = now();
        DeviceAccountLink::query()->update(['revoked_at' => $lost]);
        $this->travel(10)->hours();
        $this->assertHeldUntil($lost->copy()->addDay(), $token);
        $this->travel(14)->hours();
        $this->assertNotHeld($token);

        // No link at all: from the day the install came
        DeviceAccountLink::query()->delete();
        $device = Device::latest('id')->firstOrFail();
        $device->forceFill(['created_at' => now()->subHours(23)])->save();
        $this->assertHeldUntil(now()->addHour(), $token);
        $this->travel(1)->hours();
        $this->assertNotHeld($token);
    }

    /** As every column the running code writes (review M1): taken back, it stays */
    #[AsSchemaOwner]
    public function test_the_migration_taken_back_or_run_again_stops_no_sign_in(): void
    {
        $migration = require database_path('migrations/2027_01_10_100300_add_vouched_to_device_account_links_table.php');
        foreach (['down', 'up', 'up'] as $n => $step) {
            $migration->{$step}();
            $this->verify("+99890123450{$n}")->assertOk();
        }
        $this->assertSame([true, true, true], DeviceAccountLink::pluck('vouched')->all());
    }
}
