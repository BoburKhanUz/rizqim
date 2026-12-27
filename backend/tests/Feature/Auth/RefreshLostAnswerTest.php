<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\GenerateAuthTokenAction;
use App\Domain\Account\Deletion\AccountEraser;
use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Admin\Customers\UserBlocking;
use App\Services\Auth\DeviceService;
use App\Services\Auth\TokenService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * A refresh whose answer was lost, on a person's own phone app (docs/AUTH.md, 2): whether the answer arrived is shown
 * by use, not by time. The spent token may be repeated for days while nothing of the pair issued for it was used; once
 * the refresh token or the access token of that pair was used, it is a replay and the family ends. Every other client
 * keeps the 30 seconds and the one repeat (tests/Feature/AuthRefreshTokenTest.php too).
 */
class RefreshLostAnswerTest extends TestCase
{
    use AccessFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        // The bounds are counted in seconds and minutes: a busy machine must not move them
        $this->freezeSecond();
    }

    /**
     * @return array{refresh: string, access: string, uuid: string}
     */
    private function signIn(DeviceType $type = DeviceType::COURIER, ?User $user = null): array
    {
        $user ??= $this->customer;
        $issued = app(TokenService::class)->issuePair($user, app(DeviceService::class)->register($user, ['type' => $type->value]));

        return ['refresh' => $issued->refreshToken, 'access' => $issued->accessToken, 'uuid' => $issued->device->uuid];
    }

    private function refresh(string $token, string $uuid): TestResponse
    {
        $this->withBearer(null);

        return $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $token, 'device_uuid' => $uuid]);
    }

    /**
     * @return array{refresh: string, access: string, uuid: string}
     */
    private function refreshed(string $token, string $uuid): array
    {
        $data = $this->refresh($token, $uuid)->assertOk()->json('data');

        return ['refresh' => $data['refresh_token'], 'access' => $data['token'], 'uuid' => $uuid];
    }

    private function assertReplay(string $token, string $uuid): void
    {
        $this->refresh($token, $uuid)->assertUnauthorized()->assertJsonPath('data.reason', 'refresh_reused');
        $this->assertNothingLives();
    }

    private function assertNothingLives(): void
    {
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
        $this->assertSame(0, PersonalAccessToken::where('name', TokenService::ACCESS_TOKEN_NAME)->count());
    }

    /**
     * @return array<string, array{DeviceType}>
     */
    public static function phones(): array
    {
        return ['customer' => [DeviceType::CUSTOMER_MOBILE], 'courier' => [DeviceType::COURIER], 'partner' => [DeviceType::PARTNER_MOBILE]];
    }

    #[DataProvider('phones')]
    public function test_a_phone_may_repeat_hours_later_while_nothing_of_the_new_pair_was_used(DeviceType $type): void
    {
        $phone = $this->signIn($type);
        $lost = $this->refreshed($phone['refresh'], $phone['uuid']);

        $this->travel(5)->hours();
        $got = $this->refreshed($phone['refresh'], $phone['uuid']);

        // The pair that was never received is over, the new one works, in the same family
        $this->assertNotNull(RefreshToken::where('token_hash', TokenService::hash($lost['refresh']))->value('revoked_at'));
        $this->assertNull(PersonalAccessToken::findToken($lost['access']));
        $this->assertSame(1, RefreshToken::distinct('family_id')->count('family_id'));
        $this->bearerJson('GET', '/api/v1/user', $got['access'])->assertOk();
        $this->refreshed($got['refresh'], $phone['uuid']);
    }

    public function test_a_token_is_repeated_ten_times_and_no_more(): void
    {
        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);

        for ($i = 1; $i <= 10; $i++) {
            $this->travel(1)->hours();
            $last = $this->refreshed($phone['refresh'], $phone['uuid']);
            $this->assertSame(1, RefreshToken::whereNull('revoked_at')->whereNull('used_at')->count(), "repeat {$i}");
            $this->assertSame(1, PersonalAccessToken::where('name', TokenService::ACCESS_TOKEN_NAME)->count(), "repeat {$i}");
        }

        $this->travel(1)->hours();
        $this->assertReplay($phone['refresh'], $phone['uuid']);
        $this->refresh($last['refresh'], $phone['uuid'])->assertUnauthorized();
    }

    public function test_the_repeats_start_anew_with_the_next_token(): void
    {
        config(['auth.tokens.refresh_repeat_max' => 1]);
        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        $next = $this->refreshed($phone['refresh'], $phone['uuid']);

        $this->refreshed($next['refresh'], $phone['uuid']);
        $this->travel(2)->days();
        $this->refreshed($next['refresh'], $phone['uuid']);
    }

    public function test_three_days_after_it_was_spent_it_is_a_replay(): void
    {
        $early = $this->signIn();
        $late = $this->signIn(DeviceType::COURIER, $this->courier);
        $this->refreshed($early['refresh'], $early['uuid']);
        $this->refreshed($late['refresh'], $late['uuid']);

        $this->travel(3 * 24 * 60 - 1)->minutes();
        $got = $this->refreshed($early['refresh'], $early['uuid']);

        // A repeat does not extend the time: it counts from the moment the token was spent
        $this->travel(2)->minutes();
        $this->refresh($early['refresh'], $early['uuid'])->assertUnauthorized()->assertJsonPath('data.reason', 'refresh_reused');
        $this->refresh($got['refresh'], $early['uuid'])->assertUnauthorized();
        $this->assertReplay($late['refresh'], $late['uuid']);
    }

    public function test_the_time_is_a_setting_and_zero_is_the_old_rule(): void
    {
        config(['auth.tokens.refresh_repeat_days' => 0]);
        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->travel(10)->seconds();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->assertReplay($phone['refresh'], $phone['uuid']);

        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->travel(31)->seconds();
        $this->assertReplay($phone['refresh'], $phone['uuid']);
    }

    public function test_without_the_record_of_use_the_old_rule_holds(): void
    {
        // sanctum.last_used_at = false: Sanctum writes no use at all, so nothing shows whether the pair arrived
        config(['sanctum.last_used_at' => false]);
        $phone = $this->signIn();
        $new = $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->bearerJson('GET', '/api/v1/user', $new['access'])->assertOk();

        $this->travel(31)->seconds();
        $this->assertReplay($phone['refresh'], $phone['uuid']);
    }

    public function test_a_web_session_keeps_the_thirty_seconds_and_one_repeat(): void
    {
        $web = $this->signIn(DeviceType::WEB, $this->owner);
        $this->refreshed($web['refresh'], $web['uuid']);
        $this->travel(29)->seconds();
        $this->refreshed($web['refresh'], $web['uuid']);
        $this->assertReplay($web['refresh'], $web['uuid']);

        $web = $this->signIn(DeviceType::WEB, $this->owner);
        $this->refreshed($web['refresh'], $web['uuid']);
        $this->travel(31)->seconds();
        $this->assertReplay($web['refresh'], $web['uuid']);

        // Inside the 30 seconds too, once the new refresh token was used
        $web = $this->signIn(DeviceType::WEB, $this->owner);
        $new = $this->refreshed($web['refresh'], $web['uuid']);
        $this->refreshed($new['refresh'], $web['uuid']);
        $this->assertReplay($web['refresh'], $web['uuid']);
    }

    public function test_once_the_new_refresh_token_was_used_the_old_one_is_a_replay(): void
    {
        $phone = $this->signIn();
        $new = $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->refreshed($new['refresh'], $phone['uuid']);

        $this->assertReplay($phone['refresh'], $phone['uuid']);
    }

    /**
     * What a used access token looks like: every request that authenticated with it, whatever it was answered.
     *
     * @return array<string, array{string, string, array<string, mixed>, int}>
     */
    public static function uses(): array
    {
        return [
            'answered' => ['GET', '/api/v1/user', [], 200],
            'refused by role (403)' => ['GET', '/api/v1/owner/devices', [], 403],
            'refused by validation (422)' => ['POST', '/api/v1/devices', [], 422],
            'too many requests (429)' => ['GET', '/api/v1/user', [], 429],
            'web socket authorisation' => ['POST', '/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-user.1'], 0],
            'an error report (no auth middleware)' => ['POST', '/api/v1/client-errors', [], 0],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('uses')]
    public function test_once_the_new_access_token_was_used_the_old_token_is_a_replay(string $method, string $uri, array $body, int $status): void
    {
        $phone = $this->signIn();
        $new = $this->refreshed($phone['refresh'], $phone['uuid']);
        if ($status === 429) {
            // One bucket for everybody, and somebody else has emptied it
            RateLimiter::for('api', fn () => Limit::perMinute(1)->by('all'));
            $this->bearerJson('GET', '/api/v1/user', $this->signIn(DeviceType::COURIER, $this->courier)['access'])->assertOk();
            RefreshToken::where('user_id', $this->courier->id)->delete();
            PersonalAccessToken::where('tokenable_id', $this->courier->id)->delete();
        }

        $response = $this->bearerJson($method, $uri, $new['access'], $body);
        $this->assertNotContains($response->status(), [401, 404, 405, 500]);
        if ($status !== 0) {
            $response->assertStatus($status);
        }

        // Also inside the 30 seconds: use decides, not time
        $this->assertReplay($phone['refresh'], $phone['uuid']);
    }

    public function test_the_daily_cleaning_neither_ends_nor_widens_the_rule(): void
    {
        $lost = $this->signIn();
        $lostPair = $this->refreshed($lost['refresh'], $lost['uuid']);
        $used = $this->signIn(DeviceType::COURIER, $this->courier);
        $usedPair = $this->refreshed($used['refresh'], $used['uuid']);
        $this->bearerJson('GET', '/api/v1/user', $usedPair['access'])->assertOk();

        foreach (range(1, 2) as $day) {
            $this->travel(1)->days();
            $this->artisan('auth:prune-tokens', ['--hours' => 24])->assertSuccessful();
        }

        // The use outlives nothing: its row is gone, and a row that is gone is not "never used"
        $this->assertNull(PersonalAccessToken::findToken($usedPair['access']));
        $this->refresh($used['refresh'], $used['uuid'])->assertUnauthorized()->assertJsonPath('data.reason', 'refresh_reused');
        $this->refresh($usedPair['refresh'], $used['uuid'])->assertUnauthorized();

        // The never used one stays for as long as its refresh token lives, expired as it is
        $this->assertNotNull(PersonalAccessToken::findToken($lostPair['access']));
        $this->bearerJson('GET', '/api/v1/user', $lostPair['access'])->assertUnauthorized();
        $got = $this->refreshed($lost['refresh'], $lost['uuid']);
        $this->bearerJson('GET', '/api/v1/user', $got['access'])->assertOk();
    }

    public function test_the_cleaning_by_age_keeps_the_never_used_access_token_too(): void
    {
        // SANCTUM_TOKEN_EXPIRATION below the life of a refresh token: the second DELETE of the command is the one that
        // meets the row (the first goes by the row's own expires_at, here still ahead)
        config(['sanctum.expiration' => 60, 'auth.tokens.access_ttl' => 7 * 24 * 60]);
        $lost = $this->signIn();
        $lostPair = $this->refreshed($lost['refresh'], $lost['uuid']);
        $used = $this->signIn(DeviceType::COURIER, $this->courier);
        $this->bearerJson('GET', '/api/v1/user', $used['access'])->assertOk();

        $this->travel(2)->days();
        $this->artisan('auth:prune-tokens')->expectsOutputToContain('Deleted 0 expired and 1 aged access tokens')->assertSuccessful();

        $this->assertNull(PersonalAccessToken::findToken($used['access']));
        $this->assertNotNull(PersonalAccessToken::findToken($lostPair['access']));
        $this->refreshed($lost['refresh'], $lost['uuid']);
    }

    public function test_a_sign_in_to_the_mini_app_does_not_end_the_rule(): void
    {
        $phone = $this->signIn();
        $lost = $this->refreshed($phone['refresh'], $phone['uuid']);

        // The same person opens the Mini App: it cleans away the account's old tokens, not the phone's proof
        $this->travel(1)->hours();
        app(GenerateAuthTokenAction::class)->execute($this->customer);

        $this->assertNotNull(PersonalAccessToken::findToken($lost['access']));
        $this->refreshed($phone['refresh'], $phone['uuid']);
    }

    public function test_the_cleaning_deletes_a_never_used_access_token_once_its_refresh_token_is_over(): void
    {
        $revoked = $this->signIn();
        RefreshToken::query()->update(['revoked_at' => now()]);
        $this->signIn(DeviceType::COURIER, $this->courier);

        $this->travel(3)->days();
        $this->artisan('auth:prune-tokens')->assertSuccessful();
        $this->assertNull(PersonalAccessToken::findToken($revoked['access']));
        $this->assertSame(1, PersonalAccessToken::count());

        $this->travel(28)->days();
        $this->artisan('auth:prune-tokens')->assertSuccessful();
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_theft_a_copy_used_after_the_phone_used_the_new_pair_ends_the_family(): void
    {
        $phone = $this->signIn();
        $new = $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->bearerJson('GET', '/api/v1/user', $new['access'])->assertOk();
        $next = $this->refreshed($new['refresh'], $phone['uuid']);

        $this->travel(2)->hours();
        $this->assertReplay($phone['refresh'], $phone['uuid']);
        $this->bearerJson('GET', '/api/v1/user', $next['access'])->assertUnauthorized();
    }

    public function test_theft_a_copy_used_before_the_phone_used_the_new_pair_ends_with_the_phones_next_refresh(): void
    {
        $phone = $this->signIn();
        $received = $this->refreshed($phone['refresh'], $phone['uuid']);

        $this->travel(2)->hours();
        $thief = $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->bearerJson('GET', '/api/v1/user', $thief['access'])->assertOk();
        $thiefNext = $this->refreshed($thief['refresh'], $phone['uuid']);

        // The phone wakes up with the pair it did receive
        $this->bearerJson('GET', '/api/v1/user', $received['access'])->assertUnauthorized();
        $this->refresh($received['refresh'], $phone['uuid'])->assertUnauthorized();
        $this->assertNothingLives();
        $this->bearerJson('GET', '/api/v1/user', $thiefNext['access'])->assertUnauthorized();
        $this->refresh($thiefNext['refresh'], $phone['uuid'])->assertUnauthorized();
    }

    public function test_theft_a_thief_who_used_the_pair_ends_with_the_phones_own_repeat(): void
    {
        // The phone never received the answer; a thief repeated first and used what they got
        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        $thief = $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->bearerJson('GET', '/api/v1/user', $thief['access'])->assertOk();

        $this->travel(1)->hours();
        $this->assertReplay($phone['refresh'], $phone['uuid']);
    }

    public function test_from_another_device_it_is_a_replay(): void
    {
        $phone = $this->signIn();
        $other = $this->signIn(DeviceType::COURIER, $this->courier);
        $this->refreshed($phone['refresh'], $phone['uuid']);

        $this->refresh($phone['refresh'], $other['uuid'])->assertUnauthorized()->assertJsonPath('data.reason', 'refresh_reused');
        $this->assertSame(0, RefreshToken::where('user_id', $this->customer->id)->whereNull('revoked_at')->count());
        $this->refreshed($other['refresh'], $other['uuid']);
    }

    public function test_a_blocked_account_gets_nothing_by_repeating_nor_after_it_is_unblocked(): void
    {
        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        $member = User::factory()->create(['role' => UserRole::SUPER_ADMIN]);
        app(UserBlocking::class)->block($this->customer->refresh(), $member, 'sinov');

        $this->travel(1)->hours();
        $this->refresh($phone['refresh'], $phone['uuid'])->assertUnauthorized();
        $this->assertNothingLives();
        app(UserBlocking::class)->unblock($this->customer->refresh());
        $this->refresh($phone['refresh'], $phone['uuid'])->assertUnauthorized();
        $this->assertNothingLives();
    }

    public function test_an_account_blocked_with_its_tokens_left_is_refused_and_nothing_is_issued(): void
    {
        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        DB::table('users')->where('id', $this->customer->id)->update(['blocked_at' => now()]);

        $this->refresh($phone['refresh'], $phone['uuid'])->assertForbidden()->assertJsonPath('data.reason', 'account_blocked');
        $this->assertSame(2, RefreshToken::count());
        $this->assertSame(0, (int) RefreshToken::where('token_hash', TokenService::hash($phone['refresh']))->value('grace_uses'));
    }

    public function test_a_revoked_device_and_a_platform_account_get_nothing(): void
    {
        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        app(DeviceService::class)->revoke(Device::where('uuid', $phone['uuid'])->sole(), $this->customer);
        $this->refresh($phone['refresh'], $phone['uuid'])->assertUnauthorized();
        $this->assertNothingLives();

        // Only the devices row is marked: the refusal does not hang on the tokens being revoked with it
        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        Device::where('uuid', $phone['uuid'])->update(['revoked_at' => now()]);
        $this->assertReplay($phone['refresh'], $phone['uuid']);

        $phone = $this->signIn(DeviceType::PARTNER_MOBILE, $this->owner);
        $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->owner->forceFill(['role' => UserRole::SUPER_ADMIN, 'store_id' => null])->save();
        $this->assertReplay($phone['refresh'], $phone['uuid']);
    }

    public function test_an_erased_account_and_a_signed_out_phone_get_nothing(): void
    {
        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        app(AccountEraser::class)->sweepTokens([$this->customer->id]);
        $this->refresh($phone['refresh'], $phone['uuid'])->assertUnauthorized()->assertJsonPath('data.reason', 'refresh_invalid');
        $this->assertSame(0, RefreshToken::count());

        // Signing out with the spent token (the answer was lost, the access token ran out) ends the pair nobody got
        $phone = $this->signIn();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->withBearer(null)->postJson('/api/v1/auth/logout', ['refresh_token' => $phone['refresh']])->assertOk();
        $this->assertNothingLives();
        $this->refresh($phone['refresh'], $phone['uuid'])->assertUnauthorized();
        $this->assertNothingLives();
    }

    public function test_an_expired_chain_gets_nothing(): void
    {
        // The spent token itself ran out since
        $phone = $this->signIn();
        $this->travel(29)->days();
        $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->travel(2)->days();
        $this->assertReplay($phone['refresh'], $phone['uuid']);

        // The pair issued for it ran out: received or not, that session would be over
        config(['auth.tokens.refresh_ttl_days' => 1]);
        $phone = $this->signIn();
        RefreshToken::where('token_hash', TokenService::hash($phone['refresh']))->update(['expires_at' => now()->addDays(30)]);
        $this->refreshed($phone['refresh'], $phone['uuid']);
        $this->travel(2)->days();
        $this->assertReplay($phone['refresh'], $phone['uuid']);
    }

    public function test_a_request_of_a_phone_costs_what_it_did(): void
    {
        $phone = $this->signIn();
        $statements = function () use ($phone): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->bearerJson('GET', '/api/v1/user', $phone['access'])->assertOk();
            DB::disableQueryLog();

            return array_column(DB::getQueryLog(), 'query');
        };

        // Settings the process reads once are not the request's: another person's request has them read
        $this->bearerJson('GET', '/api/v1/user', $this->signIn(DeviceType::COURIER, $this->makeCustomer())['access'])->assertOk();
        $first = $statements();
        $second = $statements();

        // The first use is Sanctum's own last_used_at write, as before; no statement was added for the rule
        $this->assertCount(1, array_filter($first, fn (string $sql) => str_starts_with($sql, 'update')));
        $this->assertCount(count($first) - 1, $second);
        $this->assertSame([], array_filter([...$first, ...$second], fn (string $sql) => str_contains($sql, 'refresh_tokens')));
    }
}
