<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\BranchStatus;
use App\Enums\DeviceType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Branch;
use App\Models\Device;
use App\Models\PosAppRelease;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Auth\SmsSessionProof;
use App\Services\Auth\TokenService;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Pennant\Feature;
use Tests\Feature\AccessFixtures;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H1-S2 (docs/PHASE8_PLAN.md 5.3, 6.2): GET /staff/app/bootstrap.
 */
class AppBootstrapTest extends TestCase
{
    use AccessFixtures;
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-15T08:00:00.250Z');
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
    }

    /** @return array<string, mixed> */
    private function bootstrap(User $user): array
    {
        $this->app['auth']->forgetGuards();
        $json = $this->actingAs($user, 'sanctum')->getJson('/api/v1/staff/app/bootstrap')->assertOk()->json();
        PartnerContract::assertMatches('app.bootstrap', $json);

        return $json['data'];
    }

    private function ready(Device $phone, bool $blocked = false): Device
    {
        $phone->forceFill(['alert_ready_at' => now(), 'alert_blocked_at' => $blocked ? now() : null])->save();

        return $phone;
    }

    /** @return array<int, bool> branch id => alert_ready */
    private function readiness(User $user): array
    {
        return array_column($this->bootstrap($user)['branches'], 'alert_ready', 'id');
    }

    public function test_the_owner_sees_every_branch_a_manager_their_own(): void
    {
        $this->otherBranch->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
        $this->makeBranch($this->makeStore('Other'), 'Far');
        $owner = $this->bootstrap($this->owner);
        $this->assertSame(['id' => $this->owner->id, 'name' => $this->owner->name, 'role' => 'owner', 'branch_id' => null], $owner['user']);
        $this->assertSame(['id' => $this->store->id, 'name' => 'Lifecycle Burger', 'timezone' => 'Asia/Tashkent'], $owner['store']);
        $this->assertSame([
            ['id' => $this->branch->id, 'name' => 'Main Branch', 'status' => 'active', 'alert_ready' => false],
            ['id' => $this->otherBranch->id, 'name' => 'Second Branch', 'status' => 'temporarily_closed', 'alert_ready' => false],
        ], $owner['branches']);
        $this->assertSame('2027-01-15T08:00:00.250Z', $owner['server_time']);
        $this->assertSame(['courier_app' => false], $owner['features']);

        $manager = $this->bootstrap($this->manager);
        $this->assertSame([$this->branch->id], array_column($manager['branches'], 'id'));
        $this->assertSame([$this->branch->id, 'manager'], [$manager['user']['branch_id'], $manager['user']['role']]);
        $this->assertSame([$this->branch->id, $this->otherBranch->id], array_column($this->bootstrap($this->makeStaff(UserRole::MANAGER))['branches'], 'id'), 'a manager of the whole store');
    }

    public function test_the_permissions_are_the_effective_ones_of_the_store(): void
    {
        $this->assertContains('orders.cancel', $this->bootstrap($this->manager)['permissions']);
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::ORDERS_CANCEL, false);
        $permissions = $this->bootstrap($this->manager)['permissions'];
        $this->assertNotContains('orders.cancel', $permissions);
        $this->assertSame(array_map(fn (Permission $permission) => $permission->value, app(PermissionService::class)->permissionsFor($this->manager)), $permissions);
        Feature::for($this->store)->activate(Features::COURIER_APP);
        $this->assertSame(['courier_app' => true], $this->bootstrap($this->manager)['features']);
    }

    public function test_only_the_owner_and_the_managers(): void
    {
        foreach ([UserRole::CASHIER, UserRole::WAITER, UserRole::COOK, UserRole::COURIER, UserRole::HOSTESS] as $role) {
            $refused = $this->actingAs($this->makeStaff($role, $this->branch), 'sanctum')->getJson('/api/v1/staff/app/bootstrap')->assertStatus(403);
            $this->assertSame(PartnerContract::response('app.bootstrap.403.role_not_supported'), $refused->json(), $role->value);
        }
    }

    /**
     * Plan 1: the app is the owner's and the managers'. A cashier or a waiter has orders.manage, so the list of the
     * alarms would tell their app what its first request refuses; everywhere else they read it as before.
     */
    public function test_the_list_of_alarms_refuses_in_the_app_whom_the_app_refuses(): void
    {
        $alert = $this->alert();
        $list = function (User $user, ?DeviceType $type): \Illuminate\Testing\TestResponse {
            $this->app['auth']->forgetGuards();
            $token = $type !== null
                ? app(TokenService::class)->createDeviceToken($user, $this->phone($user, $type), 'test', ['*'], null)->plainTextToken
                : $user->createToken('test')->plainTextToken;

            return $this->bearerJson('GET', '/api/v1/staff/alerts', $token);
        };
        foreach ([UserRole::CASHIER, UserRole::WAITER] as $role) {
            $person = $this->makeStaff($role, $this->branch);
            $refused = $list($person, DeviceType::PARTNER_MOBILE)->assertStatus(403);
            $this->assertSame(PartnerContract::response('app.bootstrap.403.role_not_supported'), $refused->json(), $role->value);
            $this->assertNull($refused->headers->get('ETag'));
            foreach ([DeviceType::WEB, null] as $elsewhere) {
                $this->assertSame([$alert->id], $list($person, $elsewhere)->assertOk()->json('data.alerts.*.id'), "{$role->value}, " . ($elsewhere->value ?? 'the Mini App'));
            }
        }
        foreach ([$this->owner, $this->manager] as $person) {
            $this->assertSame([$alert->id], $list($person, DeviceType::PARTNER_MOBILE)->assertOk()->json('data.alerts.*.id'));
        }
    }

    public function test_a_branch_is_ready_when_a_phone_that_would_ring_was_heard(): void
    {
        [$main, $second] = [$this->branch->id, $this->otherBranch->id];
        $this->phone($this->manager);
        $this->assertSame([$main => false, $second => false], $this->readiness($this->owner), 'a phone that was never tested');
        $phone = $this->ready(Device::where('user_id', $this->manager->id)->sole());
        $this->assertSame([$main => true, $second => false], $this->readiness($this->owner));
        $this->ready($phone, blocked: true);
        $this->assertSame([$main => false, $second => false], $this->readiness($this->owner), 'the app says it cannot ring');
        $this->ready($phone);
        $phone->update(['push_token' => null]);
        $this->assertSame([$main => false, $second => false], $this->readiness($this->owner), 'no push reaches it');

        // The owner's phone rings for every branch
        $this->ready($this->phone($this->owner));
        $this->assertSame([$main => true, $second => true], $this->readiness($this->owner));
        OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->owner->id, 'branch_id' => $second, 'mode' => 'off']);
        $this->assertSame([$main => true, $second => false], $this->readiness($this->owner), 'switched off for that branch');
        OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->owner->id, 'branch_id' => null, 'away_until' => now()->addHour()]);
        $this->assertSame([$main => false, $second => false], $this->readiness($this->owner), 'not at work');
        $this->assertSame('2027-01-15T09:00:00.000Z', $this->bootstrap($this->owner)['alert']['away_until']);
        $this->travel(2)->hours();
        $this->assertNull($this->bootstrap($this->owner)['alert']['away_until']);
    }

    public function test_alert_ready_is_of_the_phone_that_asks(): void
    {
        $ask = function (Device $phone): bool {
            $token = app(TokenService::class)->createDeviceToken($this->manager, $phone, 'partner', ['*'], null)->plainTextToken;

            return $this->bearerJson('GET', '/api/v1/staff/app/bootstrap', $token)->assertOk()->json('data.alert.ready');
        };
        $here = $this->phone($this->manager);
        $there = $this->ready($this->phone($this->manager, DeviceType::PARTNER_MOBILE, 'second'));
        $this->assertSame([false, true], [$ask($here), $ask($there)]);
        $this->assertTrue($ask($this->ready($here)));
        $this->assertFalse($ask($this->ready($here, blocked: true)));
        // A sign-in without a phone of the partner app has nothing that could ring
        $this->assertFalse($this->bootstrap($this->manager)['alert']['ready']);
        $this->assertFalse($ask($this->ready($this->phone($this->manager, DeviceType::WEB, 'other'))));
    }

    public function test_the_other_stores_whose_alarms_ring_on_this_phone(): void
    {
        [$mine, $theirs] = ['+998901112233', '+998904445566'];
        $proven = fn (User $user, string $number, string $via = User::PHONE_VIA_SMS) => DB::table('users')->where('id', $user->id)
            ->update(['phone' => $number, 'phone_verified_at' => now()->subDay(), 'phone_verified_via' => $via]);
        $stores = [];
        foreach (['Osh Markazi', 'Bayroqsiz', 'Kuryer joyi', 'Bloklangan', 'Kassir joyi'] as $name) {
            $stores[$name] = $this->makeStore($name);
            $this->partnerApp($name !== 'Bayroqsiz', $stores[$name]);
        }
        foreach (['Osh Markazi' => UserRole::MANAGER, 'Bayroqsiz' => UserRole::OWNER, 'Kuryer joyi' => UserRole::COURIER, 'Bloklangan' => UserRole::OWNER, 'Kassir joyi' => UserRole::CASHIER] as $name => $role) {
            $proven($this->makeStaff($role, null, $stores[$name]), $mine);
        }
        DB::table('users')->where('store_id', $stores['Bloklangan']->id)->update(['blocked_at' => now()]);
        $proven($this->owner, $mine);
        $proven($this->manager, $theirs);

        $phones = [];
        foreach ([$this->owner, $this->manager] as $person) {
            $phones[$person->id] = $this->signedInWithTheCode($person->refresh());
        }
        $linked = fn (User $person) => $this->bearerJson('GET', '/api/v1/staff/app/bootstrap', $phones[$person->id])->assertOk()->json('data.linked_stores');
        $osh = [['id' => $stores['Osh Markazi']->id, 'name' => 'Osh Markazi']];

        $this->assertSame($osh, $linked($this->owner));
        $this->assertSame([], $linked($this->manager), 'another number');
        $this->assertSame([], $this->bootstrap($this->owner)['linked_stores'], 'a sign-in without a phone: nothing can ring');
        config(['partner.alerts.ring_linked_accounts' => false]);
        $this->assertSame([], $linked($this->owner), 'then nothing of them rings here');
        config(['partner.alerts.ring_linked_accounts' => true]);
        $this->assertSame($osh, $linked($this->owner));
        // Whoever wrote the number on the account, the code sent to it opened this phone's session
        $proven($this->owner, $mine, User::PHONE_VIA_VOUCHED);
        $this->assertSame($osh, $linked($this->owner));
        DB::table('users')->where('id', $this->owner->id)->update(['phone_verified_at' => null, 'phone_verified_via' => null]);
        $this->assertSame([], $linked($this->owner), 'a number nobody proved links nothing');
    }

    /** Which store rings here is the ring's own rule (LinkedPhones): asked by what an order placed there really does. */
    public function test_a_linked_store_is_named_exactly_when_its_orders_ring_here(): void
    {
        $there = $this->makeStore('Osh Markazi');
        [$first, $second] = [$this->makeBranch($there, 'A'), $this->makeBranch($there, 'B')];
        $this->partnerApp(true, $there);
        $proven = fn (User $user) => tap($user, fn () => DB::table('users')->where('id', $user->id)->update(['phone' => '+998901112233', 'phone_verified_at' => now()->subDay(), 'phone_verified_via' => User::PHONE_VIA_SMS]))->refresh();
        $me = $proven($this->owner);
        $token = $this->signedInWithTheCode($me);
        $people = [
            'owner' => $proven($this->makeStaff(UserRole::OWNER, null, $there)),
            'manager of one branch' => $proven($this->makeStaff(UserRole::MANAGER, $first, $there)),
        ];
        $set = fn (User $user, ?Branch $branch, ?string $mode, bool $away = false) => OrderAlertSubscription::create(
            ['store_id' => $user->store_id, 'user_id' => $user->id, 'branch_id' => $branch?->id, 'mode' => $mode, 'away_until' => $away ? now()->addHour() : null],
        );
        $audience = app(\App\Domain\Partner\Alerts\AlertAudience::class);
        $states = [
            'the role\'s default' => fn (User $user) => null,
            'off' => fn (User $user) => $set($user, null, 'off'),
            'off, but one branch rings' => fn (User $user) => [$set($user, null, 'off'), $set($user, $first, 'ring')],
            'off in one branch' => fn (User $user) => $set($user, $first, 'off'),
            'not at work' => fn (User $user) => $set($user, null, 'ring', away: true),
            'off here, where I am signed in' => fn () => $set($me, null, 'off'),
        ];
        foreach ($people as $who => $account) {
            User::query()->whereIn('id', array_map(fn (User $user) => $user->id, $people))->update(['blocked_at' => now()]);
            User::query()->whereKey($account->id)->update(['blocked_at' => null]);
            foreach ($states as $state => $write) {
                OrderAlertSubscription::query()->delete();
                $write($account);
                $rings = false;
                foreach ([$first, $second] as $branch) {
                    $staff = $audience->staff($there->id, $branch->id);
                    $on = $staff->only(array_keys($audience->modes($staff, $there->id, $branch->id)));
                    $rings = $rings || $audience->phonesOf($on)->isNotEmpty();
                }
                $named = array_column($this->bearerJson('GET', '/api/v1/staff/app/bootstrap', $token)->assertOk()->json('data.linked_stores'), 'name');
                $this->assertSame($rings ? ['Osh Markazi'] : [], $named, "{$who}: {$state}");
            }
        }
    }

    /** What one more branch or one more person costs: nothing. */
    public function test_the_number_of_queries_grows_with_neither_the_branches_nor_the_people(): void
    {
        $asked = function (): array {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->owner->refresh(), 'sanctum');
            $this->getJson('/api/v1/staff/app/bootstrap')->assertOk(); // the caches of the store's settings are warm
            $cached = 0;
            Event::listen([CacheHit::class, CacheMissed::class], function () use (&$cached) {
                $cached++;
            });
            DB::flushQueryLog();
            DB::enableQueryLog();
            $branches = $this->getJson('/api/v1/staff/app/bootstrap')->assertOk()->json('data.branches');
            DB::disableQueryLog();
            Event::forget(CacheHit::class);
            Event::forget(CacheMissed::class);

            return ['branches' => count($branches), 'ready' => count(array_filter(array_column($branches, 'alert_ready'))), 'queries' => count(DB::getQueryLog()), 'cached' => $cached];
        };
        $this->ready($this->phone($this->manager));
        $few = $asked();
        $this->assertSame([2, 1], [$few['branches'], $few['ready']]);

        for ($i = 0; $i < 10; $i++) {
            $branch = $this->makeBranch($this->store, "Filial {$i}");
            foreach ([UserRole::MANAGER, UserRole::CASHIER, UserRole::WAITER] as $role) {
                $person = $this->makeStaff($role, $branch);
                if ($role !== UserRole::WAITER && $i < 8) {
                    $this->ready($this->phone($person));
                }
            }
        }
        $many = $asked();
        $this->assertSame([12, 9], [$many['branches'], $many['ready']], 'a cashier\'s phone does not count');
        $this->assertSame($few['queries'], $many['queries']);
        // The branches; who is there, their phones, what they chose: once each for the whole store
        $this->assertLessThanOrEqual(12, $many['queries']);
        // A person's right is asked once, not once per branch
        $this->assertLessThanOrEqual($few['cached'] + 16, $many['cached']);
    }

    /** `alert_ready` is worked out for the whole store at once: branch by branch it is what the alarm itself would find. */
    public function test_every_branch_is_as_ready_as_its_alarm_finds_it(): void
    {
        $branches = [$this->branch, $this->otherBranch, $this->makeBranch($this->store, 'Third')];
        app(PermissionService::class)->setOverride($this->store, UserRole::CASHIER, Permission::ORDERS_MANAGE, false);
        $people = [
            $this->owner, $this->manager, $this->makeStaff(UserRole::MANAGER), $this->makeStaff(UserRole::MANAGER, $this->otherBranch), $this->makeStaff(UserRole::CASHIER, $this->branch),
            $this->makeStaff(UserRole::WAITER, $branches[2]), $this->makeStaff(UserRole::COOK, $branches[2]), $this->courier,
        ];
        $audience = app(\App\Domain\Partner\Alerts\AlertAudience::class);
        mt_srand(8);
        $seen = [];
        for ($round = 0; $round < 40; $round++) {
            Device::query()->whereIn('user_id', array_map(fn (User $user) => $user->id, $people))->delete();
            OrderAlertSubscription::query()->delete();
            foreach ($people as $person) {
                $person->forceFill(['blocked_at' => mt_rand(0, 9) === 0 ? now() : null])->save();
                if ($person->is($this->owner)) {
                    $person->forceFill(['blocked_at' => null])->save();
                }
                if (mt_rand(0, 2) === 0) {
                    $this->phone($person, DeviceType::PARTNER_MOBILE, mt_rand(0, 4) === 0 ? null : 't')
                        ->forceFill(['alert_ready_at' => mt_rand(0, 3) === 0 ? null : now(), 'alert_blocked_at' => mt_rand(0, 4) === 0 ? now() : null])->save();
                }
                foreach ([null, ...$branches] as $branch) {
                    if (mt_rand(0, 4) === 0) {
                        OrderAlertSubscription::create([
                            'store_id' => $this->store->id, 'user_id' => $person->id, 'branch_id' => $branch?->id, 'mode' => ['ring', 'escalation', 'off'][mt_rand(0, 2)],
                            'away_until' => $branch === null && mt_rand(0, 2) === 0 ? now()->addHour() : null,
                        ]);
                    }
                }
            }
            $expected = [];
            foreach ($branches as $branch) {
                $staff = $audience->staff($this->store->id, $branch->id);
                $on = array_keys($audience->modes($staff, $this->store->id, $branch->id));
                $expected[$branch->id] = Device::query()->whereIn('user_id', $on)->where('type', DeviceType::PARTNER_MOBILE->value)->whereNotNull('push_token')
                    ->whereNotNull('alert_ready_at')->whereNull('alert_blocked_at')->exists();
                $seen[(int) $expected[$branch->id]] = true;
            }
            $this->assertSame($expected, $this->readiness($this->owner), "round {$round}");
        }
        $this->assertCount(2, $seen);
    }

    /** A session of the partner app opened with the SMS code, as PhoneLoginController leaves it; the access token. */
    private function signedInWithTheCode(User $user): string
    {
        $phone = $this->phone($user);
        $pair = app(TokenService::class)->issuePair($user, $phone);
        app(SmsSessionProof::class)->record($user, $phone, (string) $user->phone);

        return $pair->accessToken;
    }

    public function test_the_version_policy_is_the_release_registrys(): void
    {
        $none = ['min_build' => null, 'latest_build' => null, 'update_url' => null];
        $this->release(1, ['app' => 'cashier', 'is_minimum' => true]);
        $this->assertSame($none, $this->bootstrap($this->owner)['app'], 'a till\'s release is not this app\'s');

        $this->release(12, ['version' => '1.0.0', 'is_minimum' => true, 'minimum_from' => now()->addDay()]);
        $this->release(15, ['version' => '1.2.0']);
        $url = 'https://rizqim.uz/app/partner-15.apk';
        $this->assertSame(['min_build' => null, 'latest_build' => 15, 'update_url' => $url], $this->bootstrap($this->owner)['app'], 'the minimum starts tomorrow');
        $this->travel(2)->days();
        $this->assertSame(['min_build' => 12, 'latest_build' => 15, 'update_url' => $url], $this->bootstrap($this->owner)['app']);
        PosAppRelease::where('build', 15)->update(['withdrawn_at' => now()]);
        $this->assertSame(['min_build' => 12, 'latest_build' => 12, 'update_url' => 'https://rizqim.uz/app/partner-12.apk'], $this->bootstrap($this->owner)['app']);
        PosAppRelease::where('build', 12)->update(['withdrawn_at' => now()]);
        $this->assertSame($none, $this->bootstrap($this->owner)['app']);
    }

    public function test_a_minimum_announced_for_later_takes_nothing_from_the_one_in_force(): void
    {
        $this->release(10, ['is_minimum' => true, 'minimum_from' => now()->subDays(30)]);
        $this->release(12, ['is_minimum' => true, 'minimum_from' => null]);
        $this->release(20, ['version' => '2.0.0', 'is_minimum' => true, 'minimum_from' => now()->addDays(14)]);
        $min = fn () => $this->bootstrap($this->owner)['app']['min_build'];
        $this->assertSame(12, $min(), 'an app below 12 stays closed until 20 comes into force');
        PosAppRelease::where('build', 12)->update(['withdrawn_at' => now()]);
        $this->assertSame(10, $min());
        $this->travel(15)->days();
        $this->assertSame(20, $min());
    }

    public function test_an_old_app_is_never_refused_by_the_server(): void
    {
        $this->release(99, ['version' => '9.0.0', 'is_minimum' => true, 'minimum_from' => now()->subDay()]);
        $order = $this->makeOrder(\App\Enums\OrderStatus::NEW);
        $old = ['X-Rizqim-App' => 'partner', 'X-Rizqim-App-Version' => '1.0.0+1'];
        $this->actingAs($this->manager, 'sanctum');
        $this->withHeaders($old)->getJson('/api/v1/staff/app/bootstrap')->assertOk()->assertJsonPath('data.app.min_build', 99);
        $this->withHeaders($old)->getJson('/api/v1/staff/alerts')->assertOk();
        $this->withHeaders($old)->getJson('/api/v1/staff/orders')->assertOk();
        $this->withHeaders($old)->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'accepted'])->assertOk();
    }

    /** @param  array<string, mixed>  $over */
    private function release(int $build, array $over = []): PosAppRelease
    {
        return PosAppRelease::forceCreate($over + [
            'app' => 'partner', 'platform' => 'android', 'version' => '1.0.0', 'build' => $build, 'file_url' => "https://rizqim.uz/app/partner-{$build}.apk",
            'sha256' => hash('sha256', (string) $build), 'size_bytes' => 25_000_000, 'released_at' => now()->subDay(), 'is_minimum' => false,
        ]);
    }
}
