<?php

namespace Tests\Feature\Fleet;

use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\Models\FleetShift;
use App\Models\User;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Stage 2 of docs/PHASE8_COURIERS_PLAN.md, 9: one person, one phone, two accounts. The app that says `fleet` is asked which; an
 * app that does not is answered as before. Two shifts at once are refused both ways.
 */
class FleetSignInTest extends TestCase
{
    use FleetFixtures;
    use RefreshDatabase;

    private const PHONE = '+998931234567';

    /** @var list<string> */
    private array $codes = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.phone_login.sms_to_unknown_phones' => true]);
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $message) {
            preg_match('/\d{6}/', $message, $match);
            $this->codes[] = $match[0];

            return true;
        });
        $this->setUpFleet();
    }

    /** @param array<string, mixed> $more */
    private function signIn(array $more = ['fleet' => true], string $type = 'courier', array $as = ['account' => 'staff']): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->travel(61)->seconds();
        $this->flushHeaders()->postJson('/api/v1/auth/phone/send-code', ['phone' => self::PHONE])->assertOk();

        return $this->postJson('/api/v1/auth/phone/verify', $more + $as + ['phone' => self::PHONE, 'code' => end($this->codes)]
            + ['device' => ['type' => $type, 'uuid' => (string) Str::uuid(), 'name' => 'Telefon', 'platform' => 'android']]);
    }

    private function atTheStoreToo(): User
    {
        app(StaffPhoneLoginService::class)->vouch($this->courier, self::PHONE);

        return $this->courier->refresh();
    }

    public function test_a_rizqim_courier_signs_in_with_an_sms_code(): void
    {
        $courier = $this->fleetCourier(true, self::PHONE);
        $data = $this->signIn()->assertOk()->json('data');
        $this->assertSame([(int) $courier->id, 'fleet_courier', null, null], [$data['user']['id'], $data['user']['role'], $data['store'], $data['device']['store_id']]);
        $this->assertStringStartsWith('rt_', $data['refresh_token']);
        $phone = ['token' => $data['token'], 'device' => (object) ['uuid' => $data['device']['uuid']]];
        $this->fleet($phone, 'GET', 'me')->assertOk()->assertJsonPath('data.courier.name', 'Sardor Aliyev');
        $this->fleet($phone, 'POST', 'shift/start', ['device_uuid' => $data['device']['uuid'], 'notifications_enabled' => true])->assertOk();

        // The refresh as for any app; the new token opens their routes and no store's
        $this->app['auth']->forgetGuards();
        $fresh = $this->flushHeaders()->postJson('/api/v1/auth/refresh', ['refresh_token' => $data['refresh_token'], 'device_uuid' => $data['device']['uuid']])->assertOk()->json('data');
        $this->fleet(['token' => $fresh['token']], 'GET', 'me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($fresh['token'])->getJson('/api/v1/courier/me')->assertStatus(401);
    }

    /** An app that does not know them, a web panel, the customer's app: nobody. */
    public function test_without_fleet_the_account_is_not_there(): void
    {
        $courier = $this->fleetCourier(true, self::PHONE);
        $this->signIn([])->assertStatus(403)->assertJsonPath('data.reason', 'staff_account_not_found');
        $this->signIn(['fleet' => true], 'web')->assertStatus(403)->assertJsonPath('data.reason', 'staff_account_not_found');
        config(['customer_app.enabled' => true]);
        $customer = $this->signIn(['fleet' => true], 'customer_mobile', [])->assertOk()->json('data.user');
        $this->assertSame('customer', $customer['role']);
        $this->assertNotSame((int) $courier->id, $customer['id']);
    }

    public function test_two_accounts_under_one_phone_are_chosen_from(): void
    {
        $fleet = $this->fleetCourier(true, self::PHONE);
        $store = $this->atTheStoreToo();
        // Yesterday's app: straight to the store
        $this->signIn([])->assertOk()->assertJsonPath('data.user.id', $store->id);

        $choice = $this->signIn()->assertStatus(409)->assertJsonPath('data.reason', 'account_selection_required')->json('data');
        $this->assertSame([[$store->id, 'courier', $this->store->name], [$fleet->id, 'fleet_courier', null]], array_map(fn (array $account) => [$account['user_id'], $account['role'], $account['store']['name'] ?? null], $choice['accounts']));
        $this->assertSame('RIZQIM kuryeri', $choice['accounts'][1]['role_label']);
        $pick = fn (string $ticket, int $user, string $type) => $this->postJson('/api/v1/auth/phone/select-account', ['selection_token' => $ticket, 'user_id' => $user, 'device' => ['type' => $type, 'uuid' => (string) Str::uuid(), 'name' => 'Telefon', 'platform' => 'android']]);
        $pick($choice['selection_token'], $fleet->id, 'courier')->assertOk()->assertJsonPath('data.user.id', $fleet->id)->assertJsonPath('data.store', null);
        // Picked for a panel: no
        $again = $this->signIn()->json('data');
        $pick($again['selection_token'], $fleet->id, 'web')->assertStatus(422)->assertJsonPath('data.reason', 'selection_invalid');
    }

    /** New: signed in, told so, and nothing else is open. Blocked: no account. */
    public function test_a_new_one_sees_only_their_state_and_a_blocked_one_nothing(): void
    {
        $courier = $this->fleetCourier(false, self::PHONE);
        $data = $this->signIn()->assertOk()->json('data');
        $phone = ['token' => $data['token']];
        $this->fleet($phone, 'GET', 'me')->assertOk()->assertJsonPath('data.courier.state', 'new')->assertJsonPath('data.shift', null);
        foreach ([['GET', 'deliveries', []], ['POST', 'shift/start', ['device_uuid' => $data['device']['uuid'], 'notifications_enabled' => true]], ['POST', 'sync', []]] as [$method, $path, $body]) {
            $this->fleet($phone, $method, $path, $body)->assertStatus(403)->assertJsonPath('data.reason', 'fleet_not_approved')->assertJsonPath('message', "Arizangiz ko'rib chiqilmoqda. Tasdiqlangach xabar beramiz.");
        }
        app(FleetCouriers::class)->approve($courier, null);
        $this->fleet($phone, 'GET', 'deliveries')->assertOk();
        app(FleetCouriers::class)->block($courier, null, 'Shikoyat');
        $this->fleet($phone, 'GET', 'me')->assertStatus(401);
        $this->signIn()->assertStatus(403)->assertJsonPath('data.reason', 'account_blocked');
        // Applying again is not a way out of a block
        $this->assertSame((int) $courier->id, (int) app(FleetCouriers::class)->register('Boshqa', self::PHONE, '2')->id);
        $this->signIn()->assertStatus(403);
    }

    /** Why they cannot come in is told to whoever has the phone, after the right code: to nobody else, and to no other app. */
    public function test_a_blocked_one_is_told_so_after_the_right_code_only(): void
    {
        $courier = $this->fleetCourier(true, self::PHONE);
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/phone/send-code', ['phone' => self::PHONE])->assertOk();
        $wrong = fn () => $this->postJson('/api/v1/auth/phone/verify', ['fleet' => true, 'account' => 'staff', 'phone' => self::PHONE, 'code' => end($this->codes) === '111111' ? '222222' : '111111',
            'device' => ['type' => 'courier', 'uuid' => (string) Str::uuid(), 'name' => 'Telefon', 'platform' => 'android']]);
        $before = $wrong()->assertStatus(422)->json();
        app(FleetCouriers::class)->block($courier, null, 'Shikoyat');
        $this->travel(61)->seconds();
        $sent = $this->postJson('/api/v1/auth/phone/send-code', ['phone' => self::PHONE])->assertOk();
        $this->assertStringNotContainsString('blocked', (string) $sent->getContent());
        $this->assertSame($before, $wrong()->assertStatus(422)->json());

        $refused = $this->signIn()->assertStatus(403)->assertJsonPath('data', ['reason' => 'account_blocked']);
        $this->assertStringStartsWith('Hisobingiz bloklangan.', $refused->json('message'));
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $courier->id]);
        $this->signIn([])->assertStatus(403)->assertJsonPath('data.reason', 'staff_account_not_found');
        $this->signIn(['fleet' => true], 'web')->assertStatus(403)->assertJsonPath('data.reason', 'staff_account_not_found');
    }

    public function test_a_blocked_one_with_an_account_at_a_store_signs_in_to_that(): void
    {
        app(FleetCouriers::class)->block($this->fleetCourier(true, self::PHONE), null, 'Shikoyat');
        // RIZQIM's couriers are switched off: as if there were none
        config(['fleet.enabled' => false]);
        $this->signIn()->assertStatus(403)->assertJsonPath('data.reason', 'staff_account_not_found');
        config(['fleet.enabled' => true]);

        // The same person at a store: that account, without a question
        $store = $this->atTheStoreToo();
        $this->signIn()->assertOk()->assertJsonPath('data.user.id', $store->id);
    }

    /** Blocked by the support team (users.blocked_at), not in the couriers' list. */
    public function test_an_account_the_support_team_blocked_is_told_so_too(): void
    {
        $this->fleetCourier(true, self::PHONE)->forceFill(['blocked_at' => now()])->save();
        $this->signIn()->assertStatus(403)->assertJsonPath('data.reason', 'account_blocked');
    }

    public function test_one_person_is_on_one_shift(): void
    {
        $fleet = $this->phone($this->fleetCourier(true, self::PHONE));
        $store = $this->phone($this->atTheStoreToo());
        $this->startShift($store)->assertOk();
        $this->work($fleet)->assertStatus(409)->assertJsonPath('data.reason', 'store_shift_open');
        $this->api($store, 'POST', 'shift/end')->assertOk();

        $this->work($fleet)->assertOk();
        $this->startShift($store)->assertStatus(409)->assertJsonPath('data.reason', 'fleet_shift_open');
        $this->fleet($fleet, 'POST', 'shift/end')->assertOk();
        $this->startShift($store)->assertOk();
        $this->assertSame(1, FleetShift::query()->count());
    }

    public function test_the_phone_of_an_account_is_not_changed_by_a_second_application(): void
    {
        $first = $this->fleetCourier(true, self::PHONE);
        $this->assertSame((int) $first->id, (int) app(FleetCouriers::class)->register('Boshqa ism', self::PHONE, '2')->id);
        $this->assertSame('Sardor Aliyev', $first->refresh()->name);
        $this->expectException(\InvalidArgumentException::class);
        app(FleetCouriers::class)->register('Ism', '998931234567', '1');
    }
}
