<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Dispatch\OrderDispatcher;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Shifts\ShiftKey;
use App\Domain\CustomerApp\Identity\AppSessions;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Review of the courier wave, point 1: the ends of a session nobody asked for (a refresh family revoked or run out) and the
 * courier's own plain sign-out, with the courier app on. The app does not end the shift before it signs out: the server
 * does, when the last live session of the shift's phone is over, or the store goes on assigning to a phone nobody reads.
 * None of them takes an order the courier has accepted: the shift waits for the staff (`needs_reassign`).
 */
class CourierSessionEndTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchMessageFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    private const PUSH = 'courier-phone-token';

    /** @var array{device: Device, token: string, user: \App\Models\User} */
    private array $phone;

    /** The refresh token the phone holds */
    private string $refresh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCourierApp();
        $this->setUpMessages();
        $this->phone = $this->phone($this->courier);
        $this->phone['device']->update(['push_token' => self::PUSH]);
        $this->signIn();
        $this->startShift($this->phone)->assertOk();
        $this->forgetMessages();
    }

    private function signIn(): void
    {
        $issued = app(TokenService::class)->issuePair($this->courier, $this->phone['device']->refresh());
        [$this->phone['token'], $this->refresh] = [$issued->accessToken, $issued->refreshToken];
    }

    private function auth(string $path, array $body, ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return ($token !== null ? $this->withToken($token) : $this->withoutToken())->postJson("/api/v1/auth/{$path}", $body);
    }

    private function renew(string $token, ?string $uuid = null): TestResponse
    {
        return $this->auth('refresh', ['refresh_token' => $token, 'device_uuid' => $uuid ?? $this->phone['device']->uuid]);
    }

    /** The phone renews its pair and uses the new one: the token before is spent for good. @return string the spent one */
    private function spend(): string
    {
        $spent = $this->refresh;
        $next = $this->renew($spent)->assertOk()->json('data');
        [$this->phone['token'], $this->refresh] = [$next['token'], $next['refresh_token']];
        $this->api($this->phone, 'GET', 'me')->assertOk();

        return $spent;
    }

    /** @return array<string, array{string}> */
    public static function ends(): array
    {
        return array_combine($ends = ['logout', 'logout by refresh token', 'logout by a spent token', 'reused', 'foreign device', 'expired', 'others closed'], array_map(fn (string $end) => [$end], $ends));
    }

    private function finish(string $end): void
    {
        match ($end) {
            'logout' => $this->auth('logout', [], $this->phone['token'])->assertOk(),
            'logout by refresh token' => $this->auth('logout', ['refresh_token' => $this->refresh])->assertOk(),
            'logout by a spent token' => $this->auth('logout', ['refresh_token' => $this->spend()])->assertOk(),
            'reused' => $this->renew($this->spend())->assertStatus(401)->assertJsonPath('data.reason', 'refresh_reused'),
            'foreign device' => $this->renew($this->refresh, (string) \Illuminate\Support\Str::uuid())->assertStatus(401)->assertJsonPath('data.reason', 'refresh_invalid'),
            'expired' => [
                RefreshToken::query()->where('user_id', $this->courier->id)->update(['expires_at' => now()->subMinute()]),
                DB::table('personal_access_tokens')->where('tokenable_id', $this->courier->id)->update(['expires_at' => now()->subMinute()]),
                $this->renew($this->refresh)->assertStatus(401)->assertJsonPath('data.reason', 'refresh_expired'),
            ],
            // Their customer app on another phone changes the account's phone: every other install is signed out
            'others closed' => AppSessions::closeOthers($this->courier, Device::create(['user_id' => $this->courier->id, 'type' => DeviceType::CUSTOMER_MOBILE->value, 'name' => 'Redmi', 'last_seen_at' => now()])),
        };
        $this->app['auth']->forgetGuards();
    }

    /** @return array{on_shift: bool, needs_reassign: bool} the courier's row of the store's list */
    private function row(): array
    {
        $row = collect($this->dispatch($this->manager, 'GET', 'couriers/live')->assertOk()->json('data'))->firstWhere('courier.id', $this->courier->id);

        return ['on_shift' => $row['on_shift'], 'needs_reassign' => $row['needs_reassign']];
    }

    #[DataProvider('ends')]
    public function test_the_shift_ends_with_the_last_session_of_its_phone(string $end): void
    {
        $offered = $this->assigned();
        $this->assertSame(['on_shift' => true, 'needs_reassign' => false], $this->row());
        $told = $this->notifier();

        $this->finish($end);

        // Whom would the system send with the next order?
        $this->assertNull(app(OrderDispatcher::class)->choose($this->deliveryOrder(OrderStatus::READY)));
        $shift = $this->shiftOf($this->courier);
        $this->assertSame('signed_out', $shift->end_reason?->value);
        $this->assertNull(app(ShiftKey::class)->get($shift->id));
        $this->assertSame(['on_shift' => false, 'needs_reassign' => false], $this->row());
        $this->assertSame([OrderStatus::READY, null], [$offered->order->refresh()->status, $offered->order->courier_id]);
        $this->assertSame(1, count(array_keys($told->getArrayCopy(), "shiftEnded:{$this->courier->id}:signed_out", true)));
        $this->assertNull($this->phone['device']->refresh()->push_token);
    }

    #[DataProvider('ends')]
    public function test_with_food_on_the_way_the_shift_waits_for_the_staff_who_are_told_once(string $end): void
    {
        $out = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $told = $this->notifier();

        $this->finish($end);
        // The app signs out as well once it hears 401; the sweep runs
        $this->auth('logout', ['refresh_token' => $this->refresh]);
        $this->artisan('courier:shifts-sweep')->assertSuccessful();

        $shift = $this->shiftOf($this->courier);
        $this->assertSame([null, true], [$shift->ended_at, $shift->needs_reassign]);
        $this->assertSame(['on_shift' => true, 'needs_reassign' => true], $this->row());
        $this->assertSame(['picked_up', $this->courier->id], [$out->refresh()->state->value, $out->courier_id]);
        $this->assertSame(1, count(array_keys($told->getArrayCopy(), "needsReassign:{$this->courier->id}", true)));

        $this->setStatus($out->order, $this->owner, 'delivered')->assertOk();
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
    }

    /** The food of an accepted order may be in the courier's hands already, `picked_up` unsent on the phone. */
    #[DataProvider('ends')]
    public function test_an_accepted_order_stays_with_the_courier_and_an_offer_goes_on_at_once(string $end): void
    {
        $accepted = $this->bring($this->phone, $this->assigned(), 'accepted');
        $offered = $this->assigned();
        // Passed on by the system only when the system chose: by hand the staff choose again
        $offered->update(['assigned_by' => null]);
        $next = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->startShift($this->phone($next))->assertOk();
        $told = $this->notifier();

        $this->finish($end);
        $this->auth('logout', ['refresh_token' => $this->refresh]);
        $this->artisan('courier:shifts-sweep')->assertSuccessful();

        $this->assertSame(['accepted', $this->courier->id], [$accepted->refresh()->state->value, $accepted->courier_id]);
        $this->assertSame([OrderStatus::COURIER_ASSIGNED, $this->courier->id], [$accepted->order->refresh()->status, $accepted->order->courier_id]);
        $this->assertSame(['offered', $next->id], [$offered->refresh()->state->value, $offered->courier_id]);
        $shift = $this->shiftOf($this->courier);
        $this->assertSame([null, true], [$shift->ended_at, $shift->needs_reassign]);
        $this->assertSame(['on_shift' => true, 'needs_reassign' => true], $this->row());
        $this->assertSame($next->id, app(OrderDispatcher::class)->choose($this->deliveryOrder(OrderStatus::READY))?->id);
        $this->assertNull(app(ShiftKey::class)->get($shift->id));
        $this->assertSame(1, count(array_keys($told->getArrayCopy(), "needsReassign:{$this->courier->id}", true)));
        $this->assertNotContains("shiftEnded:{$this->courier->id}:signed_out", $told->getArrayCopy());
    }

    /** @return array<string, array{UserRole}> */
    public static function partners(): array
    {
        return ['the courier themself' => [UserRole::COURIER], 'a manager who delivers' => [UserRole::MANAGER], 'an owner who delivers' => [UserRole::OWNER]];
    }

    /**
     * Phase 8: one person, the courier app on one phone and the partner app on another, with an alarm of their own. A
     * family that is revoked (TokenService::revokeFamily) takes what its own phone held and nothing of the other's.
     */
    #[DataProvider('partners')]
    public function test_a_family_ends_only_what_its_own_phone_held(UserRole $role): void
    {
        $this->courier->forceFill(['role' => $role])->save();
        $partner = Device::create(['user_id' => $this->courier->id, 'store_id' => $this->store->id, 'type' => DeviceType::PARTNER_MOBILE->value, 'name' => 'Hamkor', 'push_token' => 'partner-token', 'last_seen_at' => now()])->refresh();
        $alarm = OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->courier->id, 'mode' => 'ring']);
        $rows = fn () => [$alarm->fresh()?->getAttributes(), RefreshToken::query()->where('user_id', $this->courier->id)->whereNull('used_at')->whereNull('revoked_at')->orderBy('id')->pluck('device_id')->all()];
        $settings = $alarm->fresh()?->getAttributes();
        $courierPhone = (int) $this->phone['device']->id;
        $told = $this->notifier();

        foreach (['refresh' => 401, 'logout' => 200] as $path => $status) {
            // The partner phone's: a copy of its spent token turns up
            $partner->update(['push_token' => 'partner-token']);
            $spent = app(TokenService::class)->issuePair($this->courier, $partner->refresh())->refreshToken;
            $next = $this->renew($spent, $partner->uuid)->assertOk()->json('data.token');
            $this->app['auth']->forgetGuards();
            $this->withToken($next)->getJson('/api/v1/user')->assertOk();
            $this->assertSame([$settings, [$courierPhone, (int) $partner->id]], $rows());

            $this->auth($path, ['refresh_token' => $spent, 'device_uuid' => $partner->uuid])->assertStatus($status);
            $this->assertNull($partner->refresh()->push_token, $path);
            $this->assertSame([$settings, [$courierPhone]], $rows(), $path);
            $shift = $this->shiftOf($this->courier);
            $this->assertSame([true, false], [$shift->isOpen(), $shift->needs_reassign], $path);
            $this->assertNotNull(app(ShiftKey::class)->get($shift->id));
            $this->assertSame(self::PUSH, $this->phone['device']->refresh()->push_token);
            $this->assertSame([], $told->getArrayCopy(), $path);
        }

        // The courier phone's: the shift ends, the alarm rings on
        $partner->update(['push_token' => 'partner-token']);
        app(TokenService::class)->issuePair($this->courier, $partner->refresh());
        $this->finish('reused');
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
        $this->assertNull($this->phone['device']->refresh()->push_token);
        $this->assertSame('partner-token', $partner->refresh()->push_token);
        $this->assertSame([$settings, [(int) $partner->id]], $rows());
        $this->assertSame(1, count(array_keys($told->getArrayCopy(), "shiftEnded:{$this->courier->id}:signed_out", true)));
    }

    /** @return array<string, array{string}> */
    public static function decisions(): array
    {
        return ['reassigned' => ['reassigned'], 'released' => ['released'], 'canceled' => ['canceled'], 'delivered' => ['delivered']];
    }

    #[DataProvider('decisions')]
    public function test_the_waiting_shift_ends_with_its_last_order(string $decision): void
    {
        [$first, $last] = [$this->bring($this->phone, $this->assigned(), 'accepted'), $this->bring($this->phone, $this->assigned(), 'accepted')];
        $next = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->finish('reused');
        $told = $this->notifier();
        $decide = fn (Delivery $delivery) => match ($decision) {
            'reassigned' => $this->dispatchAssign($delivery->order, $next, $this->manager),
            'released' => $this->statuses()->releaseCourier($delivery->order, $this->manager),
            'canceled' => $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk(),
            'delivered' => [$this->setStatus($delivery->order, $this->owner, 'on_the_way')->assertOk(), $this->setStatus($delivery->order, $this->owner, 'delivered')->assertOk()],
        };

        $decide($first);
        $this->assertSame([true, true], [$this->shiftOf($this->courier)->isOpen(), $this->shiftOf($this->courier)->needs_reassign]);
        $this->assertSame('accepted', $last->refresh()->state->value);
        $decide($last);
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
        $this->assertSame(1, count(array_keys($told->getArrayCopy(), "shiftEnded:{$this->courier->id}:signed_out", true)));
    }

    public function test_the_courier_signs_in_again_and_goes_on(): void
    {
        $accepted = $this->bring($this->phone, $this->assigned(), 'accepted');
        $told = $this->notifier();
        $this->finish('reused');

        // The action that waited on the phone, then the shift again: the mark goes as it goes for food on the way
        $this->signIn();
        $this->assertSame('applied', $this->act($this->phone, 'picked_up', $accepted, offline: true)['status']);
        $this->assertTrue($this->shiftOf($this->courier)->needs_reassign);
        $this->startShift($this->phone)->assertOk()->assertJsonPath('data.shift.needs_reassign', false);
        $this->assertSame($this->courier->id, app(OrderDispatcher::class)->choose($this->deliveryOrder(OrderStatus::READY))?->id);
        $this->assertSame('applied', $this->act($this->phone, 'arrived', $accepted)['status']);
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $accepted)['status']);
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());

        // Out again with another order: told again
        $this->bring($this->phone, $this->assigned(), 'accepted');
        $this->finish('logout');
        $this->assertSame(2, count(array_keys($told->getArrayCopy(), "needsReassign:{$this->courier->id}", true)));
    }

    /** The accept commits between the read of the offers and the lock of this one. */
    public function test_an_offer_accepted_in_between_stays(): void
    {
        $delivery = $this->assigned();
        $accepted = false;
        Delivery::retrieved(function (Delivery $read) use (&$accepted, $delivery) {
            if (!$accepted && $read->id === $delivery->id && !RefreshToken::query()->whereNull('revoked_at')->exists()) {
                $accepted = true;
                Delivery::query()->whereKey($delivery->id)->toBase()->update(['state' => 'accepted', 'accepted_at' => now(), 'offer_expires_at' => null]);
            }
        });

        $this->finish('logout');

        $this->assertTrue($accepted);
        $this->assertSame(['accepted', $this->courier->id], [$delivery->refresh()->state->value, $delivery->courier_id]);
        $this->assertTrue($this->shiftOf($this->courier)->needs_reassign);
    }

    public function test_the_store_is_told_which_orders_wait(): void
    {
        $this->manager->update(['telegram_id' => '5001']);
        $accepted = $this->bring($this->phone, $this->assigned(), 'accepted');
        $out = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->forgetMessages();
        $this->finish('reused');
        $this->finish('logout by refresh token');

        $texts = collect($this->telegram('sendMessage', '5001'))->pluck('text')->filter(fn (string $text) => str_contains($text, 'Kuryer chiqib ketdi'))->values();
        $this->assertCount(1, $texts);
        $this->assertStringContainsString("#{$accepted->order->short_code}", $texts[0]);
        $this->assertStringContainsString("#{$out->order->short_code}", $texts[0]);
    }

    /** A copy of the token was used: the phone that still has the app is told, and not to "start the shift again". */
    public function test_a_phone_signed_out_by_a_stolen_token_is_told_so_and_one_that_signed_out_itself_is_not(): void
    {
        $this->finish('reused');
        $this->assertSame(['session_revoked'], $this->pushEvents(self::PUSH));

        $this->phone['device']->update(['push_token' => self::PUSH]);
        $this->signIn();
        $this->startShift($this->phone)->assertOk();
        $this->forgetMessages();
        $this->finish('logout');
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
        $this->assertSame([], $this->pushEvents(self::PUSH));
    }

    public function test_a_session_that_goes_on_keeps_the_shift(): void
    {
        $first = $this->refresh;
        // An ordinary refresh
        $this->spend();
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());

        // The answer of a refresh was lost: the phone repeats the spent token two days later
        $spent = $this->refresh;
        $this->renew($spent)->assertOk();
        $this->travel(2)->days();
        CourierShift::query()->update(['started_at' => now()]);
        $this->artisan('courier:shifts-sweep')->assertSuccessful();
        $next = $this->renew($spent)->assertOk()->json('data');
        [$this->phone['token'], $this->refresh] = [$next['token'], $next['refresh_token']];
        $this->artisan('courier:shifts-sweep')->assertSuccessful();
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());

        // Signed in anew on the same phone: a token of the session before says nothing about this one
        $this->signIn();
        $this->renew($first)->assertStatus(401);
        $this->auth('logout', ['refresh_token' => $first])->assertOk();
        $this->artisan('courier:shifts-sweep')->assertSuccessful();
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());
        $this->assertSame(self::PUSH, $this->phone['device']->refresh()->push_token);
        $this->renew($this->refresh)->assertOk();
    }

    public function test_the_phone_the_shift_was_taken_from_ends_nothing(): void
    {
        $old = $this->phone;
        $new = $this->phone($this->courier);
        $this->startShift($new, ['takeover' => true])->assertOk();

        $this->finish('reused');
        $this->auth('logout', [], $old['token']);

        $shift = $this->shiftOf($this->courier);
        $this->assertSame([true, $new['device']->id], [$shift->isOpen(), $shift->device_id]);
        $this->assertNotNull(app(ShiftKey::class)->get($shift->id));
    }

    /** The take-over commits between the read of the old phone's shift and its end: the shift goes on, with its orders. */
    public function test_a_take_over_that_comes_in_between_keeps_the_shift_and_its_orders(): void
    {
        $offered = $this->assigned();
        $new = $this->phone($this->courier);
        RefreshToken::query()->where('device_id', $this->phone['device']->id)->update(['revoked_at' => now()]);
        DB::table('personal_access_tokens')->where('device_id', $this->phone['device']->id)->delete();
        $moved = false;
        CourierShift::retrieved(function () use (&$moved, $new) {
            if (!$moved) {
                $moved = true;
                $this->startShift($new, ['takeover' => true])->assertOk();
            }
        });

        app(CourierShifts::class)->signOutDevice((int) $this->phone['device']->id);

        $this->assertTrue($moved);
        $shift = $this->shiftOf($this->courier);
        $this->assertSame([true, false, $new['device']->id], [$shift->isOpen(), $shift->needs_reassign, $shift->device_id]);
        $this->assertSame(['offered', $this->courier->id], [$offered->refresh()->state->value, $offered->courier_id]);
        $this->assertSame($new['device']->id, app(ShiftKey::class)->get($shift->id)['device_id'] ?? null);
    }

    /** Switched off until its tokens ran out: no request says so, the sweep looks. */
    public function test_the_sweep_ends_the_shift_of_a_phone_with_no_session_left(): void
    {
        $offered = $this->assigned();
        DB::table('personal_access_tokens')->update(['expires_at' => now()->subMinute()]);
        $this->artisan('courier:shifts-sweep')->assertSuccessful();
        $this->assertTrue($this->shiftOf($this->courier)->isOpen(), 'its refresh token still works: a phone asleep');

        RefreshToken::query()->update(['expires_at' => now()->subMinute()]);
        $this->artisan('courier:shifts-sweep')->assertSuccessful();
        $this->assertSame('signed_out', $this->shiftOf($this->courier)->end_reason?->value);
        $this->assertNull($offered->order->refresh()->courier_id);
    }

    public function test_the_sweep_leaves_accepted_orders_where_they_are(): void
    {
        $accepted = $this->bring($this->phone, $this->assigned(), 'accepted');
        $told = $this->notifier();
        DB::table('personal_access_tokens')->update(['expires_at' => now()->subMinute()]);
        RefreshToken::query()->update(['expires_at' => now()->subMinute()]);
        $this->artisan('courier:shifts-sweep')->assertSuccessful();
        // The 16 hours of a shift do not take them either
        $this->travel(17)->hours();
        $this->artisan('courier:shifts-sweep')->assertSuccessful();

        $this->assertSame(['accepted', $this->courier->id], [$accepted->refresh()->state->value, $accepted->courier_id]);
        $this->assertSame([true, true], [$this->shiftOf($this->courier)->isOpen(), $this->shiftOf($this->courier)->needs_reassign]);
        $this->assertSame(["needsReassign:{$this->courier->id}"], array_values(array_filter($told->getArrayCopy(), fn (string $what) => !str_starts_with($what, 'sessionRevoked'))));
    }

    public function test_the_sweep_leaves_the_store_that_switched_the_app_off_alone(): void
    {
        $this->courierApp(false);
        RefreshToken::query()->update(['revoked_at' => now()]);
        DB::table('personal_access_tokens')->delete();
        $this->artisan('courier:shifts-sweep')->assertSuccessful();
        $this->assertTrue($this->shiftOf($this->courier)->isOpen());
    }
}
