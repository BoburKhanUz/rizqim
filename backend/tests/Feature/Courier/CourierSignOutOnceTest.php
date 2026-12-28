<?php

namespace Tests\Feature\Courier;

use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\KnownDevices;
use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Services\Admin\Customers\UserBlocking;
use App\Services\Auth\DeviceService;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * The merge of the courier wave (K1) with the customer app (C0): the end of a session has hooks of both. Each happens
 * once and in this order: sessions revoked, the courier's push addresses taken down (RevokedPhones), the addresses
 * cleared by whoever revoked them (EndedSessionPush only where nobody did); after the commit the shift ends and the
 * `session_revoked` push goes to the addresses taken down. SendSignedOutPush clears nothing: it only sends.
 */
class CourierSignOutOnceTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchMessageFixtures;
    use RefreshDatabase;

    private const TOKEN = 'courier-phone-token-1';

    private const OTHER = 'customer-phone-token-1';

    /** @var array{device: Device, token: string, user: \App\Models\User} */
    private array $phone;

    /** The same person's customer app, on another phone */
    private Device $customerApp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        $this->setUpMessages();
        $this->phone = $this->phone($this->courier);
        $this->phone['device']->update(['push_token' => self::TOKEN]);
        $this->startShift($this->phone)->assertOk();
        $this->customerApp = Device::create(['user_id' => $this->courier->id, 'type' => DeviceType::CUSTOMER_MOBILE->value, 'name' => 'Redmi', 'push_token' => self::OTHER, 'last_seen_at' => now()]);
        app(KnownDevices::class)->remember($this->courier, $this->customerApp, str_repeat('a', 64));
        $this->forgetMessages();
    }

    /** @return int how many statements of $do cleared a push address */
    private function clearing(\Closure $do): int
    {
        $count = 0;
        $on = true;
        DB::listen(function ($query) use (&$count, &$on) {
            $count += $on && str_starts_with($query->sql, 'update "devices"') && str_contains($query->sql, '"push_token" = ?') ? 1 : 0;
        });
        $do();
        $on = false;

        return $count;
    }

    public function test_every_way_out_ends_the_shift_and_tells_the_phone_once(): void
    {
        $ways = [
            'sign-out everywhere' => fn () => $this->bearer('POST', 'auth/logout-all'),
            'the device revoked' => fn () => app(DeviceService::class)->revoke($this->phone['device']->refresh(), $this->manager),
            'blocked' => fn () => app(UserBlocking::class)->block($this->courier->refresh(), $this->owner, 'test'),
            'left the store' => fn () => $this->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/employees/{$this->courier->id}")->assertOk(),
        ];
        foreach ($ways as $way => $out) {
            DB::beginTransaction();
            $told = $this->shiftOf($this->courier);
            $this->assertTrue($told->isOpen(), $way);
            $cleared = $this->clearing($out);
            $this->assertSame(1, $cleared, "{$way}: the push address is cleared by one hook");
            $this->assertNull($this->phone['device']->refresh()->push_token, $way);
            $this->assertTrue($told->refresh()->isOpen(), "{$way}: nothing of the shift before the commit");
            $this->assertSame([], $this->pushesTo(self::TOKEN), "{$way}: nothing leaves before the commit");
            DB::commit();

            $this->assertSame('signed_out', $told->refresh()->end_reason?->value, $way);
            $this->assertSame(['session_revoked'], $this->pushEvents(self::TOKEN), $way);
            $this->assertSame([], $this->pushesTo(self::OTHER), "{$way}: the customer app is no courier's phone");
            // A device revoked by itself leaves the account's other sessions alone
            $everything = $way !== 'the device revoked';
            $this->assertSame($everything ? 0 : 1, DeviceAccountLink::where('user_id', $this->courier->id)->whereNull('revoked_at')->count(), $way);
            $this->assertSame($everything ? null : self::OTHER, $this->customerApp->refresh()->push_token, $way);
            if ($way !== 'left the store') {
                $this->again();
            }
        }
    }

    /** The same person at work again, on a new phone. */
    private function again(): void
    {
        $this->courier->refresh()->forceFill(['blocked_at' => null, 'role' => UserRole::COURIER, 'store_id' => $this->store->id, 'branch_id' => $this->branch->id])->save();
        $this->customerApp->update(['push_token' => self::OTHER]);
        app(KnownDevices::class)->remember($this->courier, $this->customerApp, str_repeat('a', 64));
        $this->phone = $this->phone($this->courier->refresh());
        $this->phone['device']->update(['push_token' => self::TOKEN]);
        $this->startShift($this->phone)->assertOk();
        $this->forgetMessages();
    }

    private function bearer(string $method, string $path): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($this->phone['token'])->json($method, "/api/v1/{$path}")->assertOk();
    }

    public function test_a_sign_in_over_the_cap_ends_the_old_phones_shift_once_and_only_when_it_is_written(): void
    {
        config(['auth.tokens.max_devices_per_user' => 1]);
        $this->customerApp->delete();
        $shift = $this->shiftOf($this->courier);
        $new = ['type' => 'courier', 'name' => 'Yangi', 'platform' => 'android', 'push_token' => 'new-phone-token'];

        // The first attempt dies after the old phone was revoked in it: the retry of a deadlock starts from here too
        $attempts = 0;
        $tokens = app(TokenService::class);
        $failing = $this->partialMock(TokenService::class);
        $failing->shouldReceive('issuePair')->andReturnUsing(function (...$args) use (&$attempts, $tokens) {
            return ++$attempts === 1 ? throw new \RuntimeException('no session') : $tokens->issuePair(...$args);
        });
        try {
            app(DeviceService::class)->signIn($this->courier, $new);
            $this->fail('The first attempt fails');
        } catch (\RuntimeException) {
        }
        $this->assertTrue($shift->refresh()->isOpen());
        $this->assertSame([self::TOKEN, null], [$this->phone['device']->refresh()->push_token, $this->phone['device']->revoked_at]);
        $this->assertSame([], $this->pushEvents(self::TOKEN));

        app(DeviceService::class)->signIn($this->courier, $new);
        $this->assertSame('signed_out', $shift->refresh()->end_reason?->value);
        $this->assertSame(['session_revoked'], $this->pushEvents(self::TOKEN), 'once, for the attempt that was written');
        $this->assertSame(['shift_ended'], $this->pushEvents('new-phone-token'), 'the phone in use now: start the shift again');
    }

    /** The app lost its device id and signs in anew on the same phone: the address is the new session's, nothing locks it. */
    public function test_the_same_phone_signing_in_again_is_not_told_to_sign_in(): void
    {
        config(['auth.tokens.max_devices_per_user' => 1]);
        $this->customerApp->delete();
        app(DeviceService::class)->signIn($this->courier, ['type' => 'courier', 'name' => 'Yangi', 'platform' => 'android', 'push_token' => self::TOKEN]);

        $this->assertFalse($this->shiftOf($this->courier)->isOpen());
        $this->assertSame(['shift_ended'], $this->pushEvents(self::TOKEN));
        $this->assertSame(1, Device::where('push_token', self::TOKEN)->active()->count());
    }

    /** The courier leaves by themselves: the app ends the shift first, and a phone that has just signed out is not told so. */
    public function test_a_plain_sign_out_clears_the_address_once_and_pushes_nothing(): void
    {
        $issued = app(TokenService::class)->issuePair($this->courier, $this->phone['device']->refresh());
        $this->phone['token'] = $issued->accessToken;
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
        $this->forgetMessages();

        $this->app['auth']->forgetGuards();
        $cleared = $this->clearing(fn () => $this->withoutToken()->postJson('/api/v1/auth/logout', ['refresh_token' => $issued->refreshToken])->assertOk());

        $this->assertSame(1, $cleared, 'TokenService clears it, EndedSessionPush finds nothing left to clear');
        $this->assertNull($this->phone['device']->refresh()->push_token);
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->where('user_id', $this->courier->id)->count());
        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $this->courier->id)->where('device_id', $this->phone['device']->id)->count());
        $this->assertSame([], $this->pushEvents(self::TOKEN));
    }
}
