<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\AlertAudience;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\Store;
use App\Models\User;
use App\Services\Auth\DeviceService;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 5.3): a phone signed in to the same person's account in another store rings for this one
 * too. A phone number is what ties the two, so whose number it is decides who hears another store's orders: only a
 * session that a code sent to that number opened counts (SmsSessionProof), whoever wrote the number on the accounts.
 */
class AlertLinkedAccountsTest extends TestCase
{
    use AccessFixtures;
    use AlertEngineFixtures;
    use RefreshDatabase;

    private const NUMBER = '+998901112233';

    private Store $other;

    private Branch $theirBranch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAlarm();
        $this->provenPhone($this->manager, self::NUMBER);
        $this->other = $this->makeStore("Qo'shni");
        $this->theirBranch = $this->makeBranch($this->other, 'B');
        $this->partnerApp(true, $this->other);
    }

    /** How many rings an order placed now in $store sends, per push token. */
    private function ringsOf(?Store $store = null, ?Branch $branch = null): array
    {
        $before = count($this->pushes('ring'));
        $this->placed($store !== null ? ['store_id' => $store->id, 'branch_id' => $branch?->id] : []);

        return array_column(array_slice($this->pushes('ring'), $before), 'token');
    }

    private function staffOfOther(UserRole $role, ?string $via): User
    {
        $user = $this->makeStaff($role, $this->theirBranch, $this->other);

        return match ($via) {
            User::PHONE_VIA_SMS => $this->provenPhone($user, self::NUMBER),
            User::PHONE_VIA_VOUCHED => tap($user, function (User $user) {
                app(StaffPhoneLoginService::class)->vouch($user, self::NUMBER);
                // Long ago: a sign-in of today is later than that
                $user->refresh()->forceFill(['phone_verified_at' => $this->start->copy()->subDay()])->save();
                $this->assertSame(User::PHONE_VIA_VOUCHED, $user->phone_verified_via);
            }),
            default => tap($user)->update(['phone' => self::NUMBER]),
        };
    }

    /** The reviewer's sequence: an owner writes a rival's number on their own waiter, and the waiter registers "a phone". */
    public function test_a_vouched_number_never_brings_another_stores_orders(): void
    {
        $waiter = $this->staffOfOther(UserRole::WAITER, User::PHONE_VIA_VOUCHED);
        $this->assertNotNull(StaffPhoneLoginService::loginPhone($waiter), 'a login phone all the same');
        $this->bearerJson('POST', '/api/v1/devices', $waiter->createToken('app')->plainTextToken, ['type' => 'partner_mobile', 'name' => 'Telefon', 'push_token' => 'spy'])->assertSuccessful();
        $this->assertSame($waiter->id, Device::query()->where('push_token', 'spy')->sole()->user_id);
        $this->assertSame([], $this->ringsOf());

        // Nor when the waiter asked for the alarm at home, is a manager there, or holds a session of a real sign-in
        OrderAlertSubscription::create(['store_id' => $this->other->id, 'user_id' => $waiter->id, 'mode' => 'ring']);
        $this->assertSame([], $this->ringsOf());
        $waiter->forceFill(['role' => UserRole::MANAGER])->save();
        $this->assertSame([], $this->ringsOf());
        app(TokenService::class)->issuePair($waiter, app(DeviceService::class)->register($waiter, ['type' => 'partner_mobile', 'push_token' => 'spy-telegram']));
        $this->assertSame([], $this->ringsOf());

        // Nor through a code sent to the waiter's own number, before the rival's was written over it past every service
        DB::table('users')->where('id', $waiter->id)->update(['phone' => '+998907776655']);
        $this->signedInByPhone($waiter->refresh(), 'spy-session');
        DB::table('users')->where('id', $waiter->id)->update(['phone' => self::NUMBER]);
        $this->assertNotNull(Device::query()->where('push_token', 'spy-session')->sole()->sms_proof);
        $this->assertSame([], $this->ringsOf());

        // Nor the other way round. This asserted that the holder's phone rings for the store that wrote the number down,
        // "whatever the number opens to them": so any store could make a stranger's phone ring with its own orders. The
        // holder never signed in to that account, and the sign-in there was with another number
        $this->signedInByPhone($this->manager, 'holder', 50);
        $this->assertEqualsCanonicalizing(['spy', 'spy-telegram', 'spy-session'], $this->ringsOf($this->other, $this->theirBranch));
        $this->assertSame(['holder'], $this->ringsOf());
        $this->assertSame(0, OrderAlertDelivery::query()->where('store_id', $this->store->id)->where('user_id', $waiter->id)->count());
    }

    /** The probe of the review: the panel's own route, no table touched by hand. */
    public function test_a_store_cannot_make_a_strangers_phone_ring_by_writing_their_number_down(): void
    {
        DB::table('users')->where('id', $this->manager->id)->update(['phone_verified_via' => User::PHONE_VIA_VOUCHED]);
        $this->signedInByPhone($this->manager->refresh(), 'holder', 50);
        $owner = $this->makeStaff(UserRole::OWNER, $this->theirBranch, $this->other);
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/owner/staff', ['name' => 'Soxta', 'role' => 'manager', 'branch_id' => $this->theirBranch->id, 'phone' => self::NUMBER])->assertSuccessful();
        $account = User::query()->where('store_id', $this->other->id)->where('phone', self::NUMBER)->sole();
        $this->assertNotNull(StaffPhoneLoginService::loginPhone($account));
        $this->app['auth']->forgetGuards();
        $this->assertSame([], $this->ringsOf($this->other, $this->theirBranch));

        // The holder signs in to that account once, on any phone: they do work there
        $this->signedInByPhone($account, 'once', -5);
        Carbon::setTestNow(now()->addMinutes(10));
        $this->assertEqualsCanonicalizing(['once', 'holder'], $this->ringsOf($this->other, $this->theirBranch));
        Device::query()->where('user_id', $account->id)->update(['revoked_at' => now(), 'sms_proof' => null]);
        $this->assertSame(['holder'], $this->ringsOf($this->other, $this->theirBranch), 'that they did stays known without the phone they did it on');

        // Another number written on the account afterwards: its holder never signed in there
        app(StaffPhoneLoginService::class)->vouch($account->refresh(), '+998907776655');
        $stranger = $this->provenPhone($this->makeStaff(UserRole::MANAGER, $this->branch), '+998907776655');
        $this->signedInByPhone($stranger, 'stranger', -5);
        $this->assertSame([], $this->ringsOf($this->other, $this->theirBranch));
    }

    /** Whoever wrote the numbers down: a sign-in with the code to each of the two accounts ties them. */
    public function test_a_vouched_number_links_once_its_holder_signed_in_with_the_code(): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_VOUCHED);
        DB::table('users')->where('id', $this->manager->id)->update(['phone_verified_via' => User::PHONE_VIA_VOUCHED]);
        $this->assertSame([], $this->ringsOf());
        $this->signedInByPhone($linked, 'linked');
        $this->assertSame([], $this->ringsOf(), 'this store wrote the number down, and nobody ever signed in here with it');
        $this->signedInByPhone($this->manager->refresh(), 'here', 50);
        $this->assertEqualsCanonicalizing(['here', 'linked'], $this->ringsOf());
        // A number nobody verified is no login phone: the code would not open this account
        DB::table('users')->where('id', $this->manager->id)->update(['phone_verified_at' => null, 'phone_verified_via' => null]);
        $this->assertSame(['here'], $this->ringsOf());
    }

    /** @return array<string, array{string}> */
    public static function newBeginnings(): array
    {
        return array_combine($ways = ['left and came back', 'moved to another store', 'another number and back', 'no number and back', 'typed in the profile and vouched'], array_map(fn (string $way) => [$way], $ways));
    }

    /**
     * That the holder once signed in with a code is known of the account, the number and the job it was then: a job or a
     * number written anew needs a sign-in of its own, though it is the same number on the same row.
     */
    #[DataProvider('newBeginnings')]
    public function test_what_a_code_once_proved_ends_with_the_job_or_the_number(string $way): void
    {
        $account = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_VOUCHED);
        $this->signedInByPhone($this->manager, 'holder', 50);
        $old = $this->signedInByPhone($account, 'old-phone', 40);
        $this->assertContains('holder', $this->ringsOf($this->other, $this->theirBranch));
        $this->assertContains('old-phone', $this->ringsOf());
        $vouch = fn (?string $number) => app(StaffPhoneLoginService::class)->vouch($account->refresh(), $number);
        $hire = fn (Store $store, Branch $branch) => $account->refresh()->forceFill(['role' => UserRole::MANAGER, 'store_id' => $store->id, 'branch_id' => $branch->id])->save();

        if ($way === 'left and came back') {
            $account->refresh()->retireFromStore();
            $this->assertNull($account->fresh()->phone_sms_proof);
            $hire($this->other, $this->theirBranch);
            $vouch(self::NUMBER);
        } elseif ($way === 'moved to another store') {
            $third = $this->makeStore('Uchinchi');
            $this->partnerApp(true, $third);
            $hire($third, $branch = $this->makeBranch($third, 'C'));
            [$this->other, $this->theirBranch] = [$third, $branch];
        } elseif ($way === 'typed in the profile and vouched') {
            // PUT /me: a number typed there is not verified (User::booted); the owner's form then vouches for it
            $account->refresh()->update(['phone' => '+998907776655']);
            $account->update(['phone' => self::NUMBER]);
            $vouch(self::NUMBER);
        } else {
            $vouch($way === 'no number and back' ? null : '+998907776655');
            $vouch(self::NUMBER);
        }
        $account->refresh();
        $this->assertSame([self::NUMBER, User::PHONE_VIA_VOUCHED], [StaffPhoneLoginService::loginPhone($account), $account->phone_verified_via], 'a login phone as before');
        $this->assertNull($account->phone_sms_proof);
        $this->assertNotContains('holder', $this->ringsOf($this->other, $this->theirBranch), "a phone of the number's holder in another store");
        // The proof of the phone itself (devices.sms_proof): its session is over, or the number was verified after it. A row
        // moved as it is (nothing in the app does that) keeps both, and the phone is still in the hands of the number's holder
        Device::query()->whereKey($old->id)->update(['push_token' => 'old-phone']);
        $this->assertSame($way === 'moved to another store', in_array('old-phone', $this->ringsOf(), true));

        Carbon::setTestNow(now()->addMinutes(10));
        $this->signedInByPhone($account, 'fresh', 1);
        $this->assertContains('holder', $this->ringsOf($this->other, $this->theirBranch), 'the holder signed in to the new job');
        $this->assertContains('fresh', $this->ringsOf());
    }

    /** The account left the store while its code was being typed: nothing is written on it. */
    public function test_a_code_proves_nothing_for_an_account_that_no_longer_has_the_number(): void
    {
        $account = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_VOUCHED);
        $stale = $account->fresh();
        foreach ([fn () => app(StaffPhoneLoginService::class)->vouch($account, '+998907776655'), fn () => $account->refresh()->retireFromStore()] as $change) {
            $change();
            app(\App\Services\Auth\SmsSessionProof::class)->record($stale, null, self::NUMBER);
            $this->assertNull($account->fresh()->phone_sms_proof);
        }
    }

    /** The first refresh token of a session is pruned after a month; the session, and what opened it, go on. */
    public function test_the_link_lasts_as_long_as_the_session(): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_SMS);
        $phone = $this->signedInByPhone($linked, 'code');
        $family = RefreshToken::query()->where('device_id', $phone->id)->sole()->family_id;
        $token = $this->lastSignIn['refresh_token'];
        for ($month = 1; $month <= 9; $month++) {
            Carbon::setTestNow(now()->addDays(28));
            $token = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $token, 'device_uuid' => $phone->uuid])->assertOk()->json('data.refresh_token');
            $this->artisan('auth:prune-tokens')->assertSuccessful();
            $this->assertSame(['code'], $this->ringsOf(), "month {$month}");
        }
        $this->assertSame([$family], RefreshToken::query()->where('device_id', $phone->id)->distinct()->pluck('family_id')->all());
        $this->assertTrue(RefreshToken::query()->where('device_id', $phone->id)->min('created_at') > $this->start->copy()->addMonths(7)->toDateTimeString(), 'the first ones are gone');
        // Not renewed for a month: the session is over, and so is the link
        Carbon::setTestNow(now()->addDays(31));
        $this->assertSame([], $this->ringsOf());
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function endings(): array
    {
        $ends = [
            'another number' => ['phone' => '+998935554433'],
            'no number' => ['phone' => null, 'phone_verified_at' => null, 'phone_verified_via' => null],
            'a number not verified any more' => ['phone_verified_at' => null, 'phone_verified_via' => null],
            'blocked' => ['blocked_at' => '2027-01-15 07:59:00'],
            'left the store' => ['store_id' => null, 'branch_id' => null],
            'a customer now' => ['role' => 'customer'],
        ];
        $cases = [];
        foreach ($ends as $name => $change) {
            $cases["{$name}: the account on the phone"] = ['phone', $change];
            $cases["{$name}: the account of the store"] = ['store', $change];
        }

        return $cases;
    }

    /**
     * Straight in the table, so that no service ends the session on the way: the link itself has to see it.
     *
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('endings')]
    public function test_the_link_ends_at_once_with_either_account(string $side, array $change): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_SMS);
        $this->signedInByPhone($linked, 'code');
        $this->assertSame(['code'], $this->ringsOf());
        DB::table('users')->where('id', $side === 'phone' ? $linked->id : $this->manager->id)->update($change);
        $this->assertSame([], $this->ringsOf());
        $this->assertNotNull(Device::query()->where('push_token', 'code')->sole()->sms_proof, 'the session itself goes on');
    }

    /** One phone, two stores: whichever account the person picks for the code, the other store's orders ring too. */
    public function test_a_switch_of_accounts_on_the_same_phone_keeps_the_other_store(): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_VOUCHED);
        // Both hold the number, so each sign-in goes through the selection ticket
        foreach ([$this->manager, $linked, $this->manager, $linked] as $turn => $account) {
            $phone = $this->signedInByPhone($account, 'one-phone', 60 - $turn);
            $this->assertSame($account->id, $phone->user_id);
            $this->assertSame(['one-phone'], $this->ringsOf());
            // The other store wrote the number down: from the first sign-in to its account on
            $this->assertSame($turn === 0 ? [] : ['one-phone'], $this->ringsOf($this->other, $this->theirBranch));
        }
    }

    public function test_a_session_from_before_the_proof_was_kept_links_at_the_next_sign_in(): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_SMS);
        $phone = $this->signedInByPhone($linked, 'code');
        $phone->forceFill(['sms_proof' => null, 'sms_proof_at' => null])->save();
        $this->assertSame([], $this->ringsOf());
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $this->lastSignIn['refresh_token'], 'device_uuid' => $phone->uuid])->assertOk();
        $this->assertSame([], $this->ringsOf(), 'a renewal proves nothing');
        $this->signedInByPhone($linked, 'code', 5);
        $this->assertSame(['code'], $this->ringsOf());
    }

    /** What is kept names no number, not even the same one twice, and never leaves the server. */
    public function test_the_proof_holds_no_phone_number(): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_SMS);
        $proofs = [];
        foreach (['first' => 120, 'second' => 60] as $token => $minutesAgo) {
            $phone = $this->signedInByPhone($linked, $token, $minutesAgo);
            $proofs[] = $phone->sms_proof;
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $phone->sms_proof);
            $this->assertArrayNotHasKey('sms_proof', $phone->toArray());
            $this->assertArrayNotHasKey('sms_proof_at', $phone->toArray());
        }
        $this->assertNotSame($proofs[0], $proofs[1]);
        $this->assertNotContains(hash('sha256', self::NUMBER), $proofs);
    }

    /** The questions a ring asks grow with the numbers on two accounts, never with the phones. */
    public function test_a_ring_asks_a_bounded_number_of_questions(): void
    {
        [$people, $tokens] = [[], []];
        foreach (range(1, 5) as $i) {
            $number = "+99890700000{$i}";
            $people[$i] = $this->provenPhone($this->makeStaff(UserRole::MANAGER, $this->branch), $number);
            $there = $this->provenPhone($this->makeStaff(UserRole::MANAGER, $this->theirBranch, $this->other), $number);
            foreach (['a', 'b'] as $k => $n) {
                // An hour apart: one address may ask for a few codes at a time
                $this->signedInByPhone($there, $tokens[] = "linked-{$i}{$n}", 60 * (12 - 2 * $i - $k));
            }
        }
        $audience = app(AlertAudience::class);
        $ask = function (array $of) use ($audience): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $phones = $audience->phonesOf(new Collection($of));
            DB::disableQueryLog();

            return [$phones->pluck('push_token')->sort()->values()->all(), count(DB::getQueryLog())];
        };
        [$rung, $five] = $ask($people);
        $this->assertSame($tokens, $rung);
        [, $one] = $ask([$people[1]]);
        [, $none] = $ask([$this->owner->refresh()]);
        // Their own phones; the numbers that are on another account; the accounts of each such number with their stores
        // and branches; the phones, their sessions, the settings
        $this->assertSame(['ten phones of five people' => 5 + 3 * 5, 'two phones of one' => 5 + 3], ['ten phones of five people' => $five, 'two phones of one' => $one]);
        $this->assertLessThanOrEqual(2, $none, 'nobody of them works elsewhere');
    }

    /** GET /staff/app/bootstrap names a store by the alarm's own rule: a vouched number counts once its holder signed in there. */
    public function test_the_app_names_the_linked_store_of_a_vouched_number(): void
    {
        $there = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_VOUCHED);
        $named = function (string $accessToken): array {
            $this->app['auth']->forgetGuards();

            return $this->bearerJson('GET', '/api/v1/staff/app/bootstrap', $accessToken)->assertOk()->json('data.linked_stores');
        };
        $phone = app(DeviceService::class)->register($this->manager, ['type' => 'partner_mobile', 'push_token' => 'telegram']);
        $this->assertSame([], $named(app(TokenService::class)->issuePair($this->manager, $phone)->accessToken), 'Telegram opened this session');

        $phone = $this->signedInByPhone($this->manager, 'code');
        $renewed = fn (): string => app(TokenService::class)->createDeviceToken($this->manager, $phone, 'partner', ['*'], null)->plainTextToken;
        // A third store, where the number is proved: only it is named and rings
        $third = $this->makeStore('Uchinchi');
        $this->partnerApp(true, $third);
        $this->provenPhone($this->makeStaff(UserRole::MANAGER, $thirdBranch = $this->makeBranch($third, 'C'), $third), self::NUMBER);
        $this->assertSame([['id' => $third->id, 'name' => 'Uchinchi']], $named($renewed()), 'the other store only wrote the number down');
        $this->assertSame([[], ['code']], [$this->ringsOf($this->other, $this->theirBranch), $this->ringsOf($third, $thirdBranch)]);
        User::query()->where('store_id', $third->id)->update(['blocked_at' => now()]);
        $this->signedInByPhone($there, 'there', 50);
        Device::query()->where('push_token', 'there')->update(['revoked_at' => now()]);
        $this->assertSame([['id' => $this->other->id, 'name' => "Qo'shni"]], $named($renewed()));
        // Exactly what rings
        $this->assertSame(['code'], $this->ringsOf($this->other, $this->theirBranch));
        $phone->forceFill(['sms_proof' => null])->save();
        $this->assertSame([], $named($renewed()), 'a session from before the proof was kept');
        $this->assertSame([], $this->ringsOf($this->other, $this->theirBranch));
    }

    public function test_only_a_phone_whose_session_the_sms_code_opened_rings_for_the_other_store(): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_SMS);

        // POST /devices with any token of the account (the Mini App's, say)
        $this->bearerJson('POST', '/api/v1/devices', $linked->createToken('app')->plainTextToken, ['type' => 'partner_mobile', 'name' => 'Telefon', 'push_token' => 'free'])->assertSuccessful();
        $this->assertSame([], $this->ringsOf());
        // A sign-in with a device that Telegram proved, not the number (TelegramAuthController)
        app(TokenService::class)->issuePair($linked, app(DeviceService::class)->register($linked, ['type' => 'partner_mobile', 'push_token' => 'telegram']));
        $this->assertSame([], $this->ringsOf());

        $phone = $this->signedInByPhone($linked, 'code');
        $this->assertSame(['code'], $this->ringsOf());

        // The session renews itself every quarter of an hour and stays what it was
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $this->lastSignIn['refresh_token'], 'device_uuid' => $phone->uuid])->assertOk();
        $this->assertSame(['code'], $this->ringsOf());

        // Telegram opens the next session on the same install: the code's is over
        Carbon::setTestNow(now()->addMinutes(5));
        app(TokenService::class)->issuePair($linked, $phone);
        $this->assertSame([], $this->ringsOf());
        $this->signedInByPhone($linked, 'again', 2);
        $this->assertSame(['again'], $this->ringsOf());

        // The number was proven anew (it may have changed hands): a session from before says nothing about it
        $linked->forceFill(['phone_verified_at' => now()])->save();
        $this->assertSame([], $this->ringsOf());
    }

    public function test_an_ended_session_rings_no_more(): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_SMS);
        $phone = $this->signedInByPhone($linked, 'code');
        $this->assertSame(['code'], $this->ringsOf());
        // Signed out, and the row given a token again without a sign-in
        app(TokenService::class)->revokeUserDevice($linked, $phone);
        $phone->refresh()->update(['push_token' => 'back']);
        $this->assertSame([], $this->ringsOf());
    }

    /** The app answers a waiter 403 role_not_supported: their account carries no alarm, whatever rows it has. */
    public function test_a_linked_account_counts_by_its_role_and_its_choice(): void
    {
        $account = $this->staffOfOther(UserRole::WAITER, User::PHONE_VIA_SMS);
        $this->signedInByPhone($account, 'there');
        $row = OrderAlertSubscription::create(['store_id' => $this->other->id, 'user_id' => $account->id, 'mode' => 'ring']);
        foreach ([UserRole::WAITER, UserRole::CASHIER] as $role) {
            $account->forceFill(['role' => $role])->save();
            $this->assertSame([], $this->ringsOf(), "{$role->value}: asked for it before the app was the owner's and the managers' alone");
        }
        $account->forceFill(['role' => UserRole::MANAGER])->save();
        $this->assertSame(['there'], $this->ringsOf());
        $row->update(['branch_id' => $this->theirBranch->id, 'mode' => 'off']);
        $this->assertSame([], $this->ringsOf(), 'off for their branch');
        $row->delete();
        $this->assertSame(['there'], $this->ringsOf(), 'a manager is on by themselves');
        $account->forceFill(['role' => UserRole::OWNER])->save();
        $this->assertSame(['there'], $this->ringsOf(), 'and so is an owner');
    }

    /** Who hears a branch at all is counted by the store's own people: a linked phone never lets the last one leave. */
    public function test_a_linked_phone_is_no_listener_of_the_branch(): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_SMS);
        $this->signedInByPhone($linked, 'linked');
        $this->assertSame([], app(AlertAudience::class)->listeners($this->store->id, $this->branch->id));
        $this->ready($this->owner, 'own');
        $this->assertSame([$this->owner->id], app(AlertAudience::class)->listeners($this->store->id, $this->branch->id));
    }

    /** The manager's phone lives in the other store's account; what they have here is switched off, or gone. */
    public function test_a_person_with_a_link_is_no_ready_listener_when_their_own_phones_are_off(): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_SMS);
        $this->signedInByPhone($linked, 'linked')->forceFill(['alert_ready_at' => now()])->save();
        $audience = app(AlertAudience::class);
        $here = [$this->store->id, $this->branch->id];
        $own = $this->ready($this->manager, 'own');
        $this->assertSame([$this->manager->id], $audience->ringing(...$here));

        // The app said the alarm cannot ring on the phone of this account
        $own->forceFill(['alert_blocked_at' => now()])->save();
        $this->assertContains('linked', $this->ringsOf(), 'the link is active');
        $this->assertSame([], $audience->ringing(...$here));
        // Signed out of this account
        $own->forceFill(['push_token' => null])->save();
        $this->assertSame(['linked'], $this->ringsOf());
        $this->assertSame([], $audience->ringing(...$here));
        $this->assertSame([], $audience->listeners(...$here));
        // Off here: the link brings nothing back
        OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->manager->id, 'mode' => 'off']);
        $this->assertSame([], $this->ringsOf());
    }

    /**
     * Plan 4.4: a linked phone rings, but the order cannot be answered on it, so the branch is not ready by it alone. The
     * person has to change accounts first: they get the 90 seconds of the second step, not the 30 of a branch where
     * nothing rings (that was an SMS for nearly every order, from the store's cap and the platform's).
     */
    public function test_a_linked_phone_alone_does_not_make_the_branch_ready(): void
    {
        $linked = $this->staffOfOther(UserRole::MANAGER, User::PHONE_VIA_SMS);
        $linkedPhone = tap($this->signedInByPhone($linked, 'linked'))->forceFill(['alert_ready_at' => now()]);
        $linkedPhone->save();
        $ready = function (): bool {
            $this->app['auth']->forgetGuards();

            return array_column($this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/staff/app/bootstrap')->assertOk()->json('data.branches'), 'alert_ready', 'id')[$this->branch->id];
        };

        $order = $this->placed();
        $this->assertSame(['linked' => [1]], $this->rung(), 'it rings from the first step all the same');
        $this->assertSame([1, false], [$this->alertOf($order)->tier, $ready()]);
        $this->runTo(89);
        $this->assertSame([[], []], [$this->sms, $this->reminders()]);
        $this->runTo(90);
        $this->assertSame([3, 1], [$this->alertOf($order)->tier, count($this->reminders())]);
        $this->assertSame([$this->manager->phone], array_column($this->sms, 0));
        $this->setStatus($order, $this->owner, 'accepted')->assertOk();

        // The other app said it cannot ring, or the test alarm was never heard there: nothing rings for certain
        foreach (['alert_blocked_at' => [now(), null], 'alert_ready_at' => [null, now()]] as $column => [$broken, $fine]) {
            $this->start = now();
            $linkedPhone->forceFill([$column => $broken])->save();
            $order = $this->placed();
            $this->assertSame(2, $this->alertOf($order)->tier);
            $sent = count($this->sms);
            $this->runTo(29);
            $this->assertCount($sent, $this->sms);
            $this->runTo(30);
            $this->assertCount($sent + 1, $this->sms);
            $this->setStatus($order, $this->owner, 'accepted')->assertOk();
            $linkedPhone->forceFill([$column => $fine])->save();
        }

        // One phone of the branch's own people where the alarm was heard: the usual steps, the linked phone rings too
        $this->start = now();
        $this->ready($this->manager, 'own');
        $order = $this->placed();
        $this->assertSame([1, true], [$this->alertOf($order)->tier, $ready()]);
        $sent = count($this->sms);
        $this->runTo(179);
        $this->assertCount($sent, $this->sms);
        $this->runTo(180);
        $this->assertCount($sent + 1, $this->sms);
    }

    /** The SMS and the reminder go to the store's own: the number of another store's account brings nobody in. */
    public function test_the_sms_goes_to_the_stores_own_people_only(): void
    {
        $this->staffOfOther(UserRole::OWNER, User::PHONE_VIA_SMS);
        $foreign = $this->staffOfOther(UserRole::OWNER, null);
        $foreign->update(['phone' => '+998909998877']);
        $this->placed();
        $this->runTo(300);
        $this->assertSame([self::NUMBER], array_column($this->sms, 0));
        $this->assertSame([$this->manager->id], OrderAlertDelivery::query()->where('channel', 'sms')->pluck('user_id')->all());
    }
}
