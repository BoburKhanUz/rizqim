<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Events\OrderAlertOpened;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4, 5.3): `ring` of GET /staff/alerts, whether the caller's open app sounds for the
 * alarm. It is the engine's rule: at every step the phones that got the push are those whose app was told to sound, and
 * no app stays silent where nobody else hears it.
 */
class AlertSoundTest extends TestCase
{
    use AccessFixtures;
    use AlertEngineFixtures;
    use RefreshDatabase;

    private User $second;

    /** @var array<string, string> user and phone => the token of that sign-in */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAlarm();
        $this->second = $this->makeStaff(UserRole::MANAGER, $this->branch);
    }

    /** What $user chose, for one branch or for all of them. */
    private function choose(User $user, ?string $mode, ?Branch $branch = null, ?Carbon $away = null): void
    {
        OrderAlertSubscription::query()->updateOrCreate(
            ['store_id' => $user->store_id, 'user_id' => $user->id, 'branch_id' => $branch?->id],
            ['mode' => $mode, 'away_until' => $away],
        );
    }

    private function open(User $user, ?Device $phone = null, ?string $etag = null): TestResponse
    {
        $token = $this->tokens["{$user->id}/{$phone?->id}"] ??= $phone !== null
            ? app(TokenService::class)->createDeviceToken($user, $phone, 'test', ['*'], null)->plainTextToken
            : $user->createToken('test')->plainTextToken;

        return $this->withBearer($token)->withHeaders($etag !== null ? ['If-None-Match' => $etag] : [])->getJson('/api/v1/staff/alerts');
    }

    private function sounds(User $user, Order $order, ?Device $phone = null): bool
    {
        $row = collect($this->open($user, $phone)->assertOk()->json('data.alerts'))->firstWhere('order_uuid', $order->uuid);
        $this->assertNotNull($row, 'silent or not, the alarm stays on the list');
        $this->assertIsBool($row['ring'] ?? null);

        return $row['ring'];
    }

    /**
     * The open apps of $phones agree with the last pushes of the order's alarm.
     *
     * @param  array<string, Device>  $phones  by name
     * @param  list<string>  $expected  the names of those that ring
     */
    private function assertAgree(array $phones, Order $order, array $expected, string $when): void
    {
        $alert = $this->alertOf($order);
        $tokens = collect($this->pushes('ring'))->filter(fn (array $m) => $m['data']['alert_id'] === (string) $alert->id && (int) $m['data']['seq'] === $alert->rings_sent)->pluck('token')->all();
        $pushed = array_keys(array_filter($phones, fn (Device $phone) => in_array($phone->push_token, $tokens, true)));
        $open = array_keys(array_filter($phones, fn (Device $phone) => $this->sounds($phone->user()->firstOrFail(), $order, $phone)));
        $this->assertSame($expected, $pushed, "{$when}: the pushes");
        $this->assertSame($expected, $open, "{$when}: the open apps");
    }

    public function test_the_open_app_and_the_push_agree_at_every_step(): void
    {
        $away = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $off = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $phones = [
            'ring' => $this->ready($this->manager), 'escalation' => $this->ready($this->second), 'owner' => $this->ready($this->owner),
            'away' => $this->ready($away), 'off' => $this->ready($off),
        ];
        $this->choose($this->second, 'escalation');
        $this->choose($away, 'ring', null, now()->addHour());
        $this->choose($off, 'off');

        $order = $this->placed();
        $this->assertAgree($phones, $order, ['ring'], '0 s');
        $this->runTo(60);
        $this->assertAgree($phones, $order, ['ring'], '60 s');
        $this->runTo(90);
        $this->assertAgree($phones, $order, ['ring', 'escalation', 'owner'], '90 s, the second step');
        $this->runTo(400);
        $this->assertAgree($phones, $order, ['ring', 'escalation', 'owner'], '400 s');

        // Back at work: from the next ring on
        $this->choose($away, 'ring');
        $this->runTo(430);
        $this->assertAgree($phones, $order, ['ring', 'escalation', 'owner', 'away'], '430 s');
    }

    /** With a till the phones wait 15 seconds: `ring` says who will sound then, `phone_ring_at` when. */
    public function test_while_the_till_goes_first_it_tells_who_rings_next(): void
    {
        $phones = ['manager' => $this->ready($this->manager), 'owner' => $this->ready($this->owner)];
        $this->till();
        $order = $this->placed();
        $this->runTo(5);
        $this->assertSame([], $this->pushes());
        $this->assertSame([true, false], [$this->sounds($this->manager, $order, $phones['manager']), $this->sounds($this->owner, $order, $phones['owner'])]);
        $this->runTo(15);
        $this->assertAgree($phones, $order, ['manager'], '15 s');
    }

    public function test_a_branchs_own_choice_wins_and_each_alarm_is_judged_by_its_branch(): void
    {
        $phones = ['owner' => $this->ready($this->owner), 'manager' => $this->ready($this->manager), 'there' => $this->ready($this->makeStaff(UserRole::MANAGER, $this->otherBranch))];
        $this->choose($this->owner, 'ring');
        $this->choose($this->owner, 'off', $this->otherBranch);
        $here = $this->placed();
        $there = $this->placed(['branch_id' => $this->otherBranch->id]);
        $nowhere = $this->placed(['branch_id' => null]);
        $rings = array_column($this->open($this->owner, $phones['owner'])->assertOk()->json('data.alerts'), 'ring', 'order_uuid');
        $this->assertSame([$here->uuid => true, $there->uuid => false, $nowhere->uuid => true], $rings);
        $this->assertAgree(['owner' => $phones['owner'], 'manager' => $phones['manager']], $here, ['owner', 'manager'], 'here');
        $this->assertAgree(['there' => $phones['there']], $there, ['there'], 'there');
        $this->assertAgree(['owner' => $phones['owner']], $nowhere, ['owner'], 'no branch');
    }

    /** Nobody on `ring` can hear it, or no phone is known to ring: those of the second step sound at once, as they are pushed at once. */
    public function test_the_second_step_comes_at_once_where_the_first_has_nobody(): void
    {
        $phones = ['manager' => $this->ready($this->manager), 'owner' => $this->ready($this->owner)];
        $this->choose($this->manager, null, null, now()->addHour());
        $this->choose($this->owner, 'escalation');
        $order = $this->placed();
        $this->assertAgree($phones, $order, ['owner'], 'the only one on ring is not at work');

        $this->choose($this->manager, 'ring');
        Device::query()->update(['alert_ready_at' => null]);
        $order = $this->placed();
        $this->assertAgree($phones, $order, ['manager', 'owner'], 'no phone was ever tested');
    }

    /** A muted phone is quiet, in the app and by push; the person's other phone rings on. */
    public function test_a_muted_phone_is_told_so_and_the_persons_other_phone_is_not(): void
    {
        $phone = $this->ready($this->manager);
        $other = $this->ready($this->manager, 'other');
        $order = $this->placed();
        $etag = (string) $this->open($this->manager, $phone)->assertOk()->headers->get('ETag');
        $this->bearerJson('POST', "/api/v1/staff/alerts/{$this->alertOf($order)->id}/mute", $this->tokens["{$this->manager->id}/{$phone->id}"], ['device_uuid' => $phone->uuid])->assertOk();
        $this->assertFalse($this->open($this->manager, $phone, $etag)->assertOk()->json('data.alerts.0.ring'), 'and no 304 with the answer of before');
        $this->runTo(30);
        $this->assertAgree(['muted' => $phone, 'other' => $other], $order, ['other'], 'the next ring');
    }

    /** Away or off, the app that is open sounds where no phone of anybody else's can: a silent alarm is the worst answer. */
    public function test_the_only_listener_is_never_silenced(): void
    {
        $phone = $this->ready($this->manager);
        $this->choose($this->manager, null, null, now()->addHour());
        $order = $this->placed();
        $this->assertSame([], $this->pushes('ring'), 'nobody has a phone the engine may ring');
        $this->assertTrue($this->sounds($this->manager, $order, $phone));
        $this->choose($this->manager, 'off');
        $this->assertTrue($this->sounds($this->manager, $order, $phone));

        // Somebody hears it: the choice counts again
        $listener = $this->ready($this->owner);
        $this->assertFalse($this->sounds($this->manager, $order, $phone));
        // Their app cannot ring (its channel is off), or the phone is only a linked one of another store: not heard
        $listener->forceFill(['alert_blocked_at' => now()])->save();
        $this->assertTrue($this->sounds($this->manager, $order, $phone));
        $listener->forceFill(['alert_blocked_at' => null, 'push_token' => null])->save();
        $this->assertTrue($this->sounds($this->manager, $order, $phone));
    }

    /** A cashier has orders.manage and so may read the list, but the alarm is not theirs, and their phone hears it for nobody. */
    public function test_a_role_the_app_does_not_serve_is_no_listener(): void
    {
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $theirs = $this->ready($cashier);
        $this->choose($cashier, 'ring');
        $phone = $this->ready($this->manager);
        $order = $this->placed();
        $this->assertAgree(['manager' => $phone], $order, ['manager'], 'the manager');
        $this->assertFalse($this->sounds($cashier, $order, null), 'the web panel of the cashier');
        $this->choose($this->manager, 'off');
        $this->assertTrue($this->sounds($this->manager, $order, $phone), 'the cashier\'s phone is not somebody who hears it');
        $this->assertNotNull($theirs->push_token);
    }

    /** A phone whose sign-in lost its push token (no Google services, permission refused) is not left out of its own app. */
    public function test_a_phone_no_push_can_reach_sounds_by_its_persons_choice(): void
    {
        $silent = $this->phone($this->manager, DeviceType::PARTNER_MOBILE, null);
        $second = $this->phone($this->second, DeviceType::PARTNER_MOBILE, null);
        $this->choose($this->second, 'escalation');
        $this->ready($this->owner);
        $this->choose($this->owner, 'ring');
        $order = $this->placed();
        $this->assertSame([true, false], [$this->sounds($this->manager, $order, $silent), $this->sounds($this->second, $order, $second)]);
        $this->runTo(90);
        $this->assertTrue($this->sounds($this->second, $order, $second));
        $this->assertTrue($this->sounds($this->manager, $order), 'and the web panel, which has no phone');
    }

    /** A phone of a linked account rings for this store by push; the list of its own account holds that store's alarms alone. */
    public function test_another_stores_alarm_is_judged_in_its_own_store(): void
    {
        $other = $this->makeStore("Qo'shni");
        $branch = $this->makeBranch($other, 'B');
        $this->partnerApp(true, $other);
        $this->provenPhone($this->manager, '+998901112233');
        $account = $this->provenPhone($this->makeStaff(UserRole::MANAGER, $branch, $other), '+998901112233');
        $phone = $this->signedInByPhone($account, 'linked');
        $order = $this->placed();
        $this->assertSame(['linked'], array_column($this->pushes('ring'), 'token'));
        $this->open($account, $phone)->assertOk()->assertJsonPath('data.alerts', []);

        // Off here, on there: each store by its own rows, and the linked phone does not count as somebody who hears it
        $this->choose($this->manager, 'off');
        $this->assertTrue($this->sounds($this->manager, $order));
        $theirs = $this->placed(['store_id' => $other->id, 'branch_id' => $branch->id]);
        $this->assertTrue($this->sounds($account, $theirs, $phone));
    }

    /** The answer changes with a colleague's choice, a phone, the hour: a 304 may not keep the old one. */
    public function test_the_etag_does_not_outlive_the_answer(): void
    {
        $manager = $this->ready($this->manager);
        $owner = $this->ready($this->owner);
        $this->placed();
        $read = fn (?string $etag = null) => $this->open($this->owner, $owner, $etag);
        $last = $read();
        $changes = [
            'their own choice' => [fn () => $this->choose($this->owner, 'ring'), true],
            'and back' => [fn () => $this->choose($this->owner, 'escalation'), false],
            'the colleague is not at work' => [fn () => $this->choose($this->manager, null, null, now()->addMinutes(5)), true],
            'the colleague is back' => [fn () => OrderAlertSubscription::query()->where('user_id', $this->manager->id)->delete(), false],
            "the colleague's phone is gone" => [fn () => $manager->forceFill(['revoked_at' => now()])->save(), true],
        ];
        foreach ($changes as $what => [$change, $ring]) {
            $etag = (string) $last->assertOk()->headers->get('ETag');
            $read($etag)->assertStatus(304);
            $change();
            $last = $read($etag);
            $this->assertSame(200, $last->getStatusCode(), $what);
            $this->assertSame($ring, $last->json('data.alerts.0.ring'), $what);
        }
    }

    /** No worker takes the step (the alarm has to survive that too): the clock alone ends the old answer. */
    public function test_by_the_clock_alone_the_second_step_sounds_and_not_at_work_ends(): void
    {
        $this->ready($this->manager);
        $owner = $this->ready($this->owner);
        $away = $this->ready($this->second);
        $this->choose($this->second, 'ring', null, now()->addSeconds(40));
        $this->placed();
        $first = $this->open($this->owner, $owner)->assertOk()->assertJsonPath('data.alerts.0.ring', false);
        $second = $this->open($this->second, $away)->assertOk()->assertJsonPath('data.alerts.0.ring', false);

        Carbon::setTestNow($this->start->copy()->addSeconds(39));
        $this->open($this->owner, $owner, (string) $first->headers->get('ETag'))->assertStatus(304);
        // A colleague's hour is over: everybody's answer is worked out again
        Carbon::setTestNow($this->start->copy()->addSeconds(41));
        $this->open($this->second, $away, (string) $second->headers->get('ETag'))->assertOk()->assertJsonPath('data.alerts.0.ring', true);
        $first = $this->open($this->owner, $owner, (string) $first->headers->get('ETag'))->assertOk()->assertJsonPath('data.alerts.0.ring', false);
        Carbon::setTestNow($this->start->copy()->addSeconds(89));
        $this->open($this->owner, $owner, (string) $first->headers->get('ETag'))->assertStatus(304);
        Carbon::setTestNow($this->start->copy()->addSeconds(90));
        $this->open($this->owner, $owner, (string) $first->headers->get('ETag'))->assertOk()->assertJsonPath('data.alerts.0.ring', true);
    }

    /** The second step makes more apps sound: the live hint tells them, not their next poll. */
    public function test_the_live_hint_comes_again_with_the_second_step_and_not_with_a_repeat(): void
    {
        Event::fake([OrderAlertOpened::class]);
        $this->ready($this->manager);
        $this->placed();
        $sent = fn () => Event::dispatched(OrderAlertOpened::class)->count();
        $opened = $sent();
        $this->runTo(89);
        $this->assertSame($opened, $sent());
        $this->runTo(90);
        $this->assertSame($opened + 1, $sent());
        $this->runTo(400);
        $this->assertSame($opened + 1, $sent());
    }

    /** One screen of alarms costs one look at the people of each branch, however many ring there. */
    public function test_the_queries_do_not_grow_with_the_alarms(): void
    {
        $this->ready($this->manager);
        $owner = $this->ready($this->owner);
        $count = function () use ($owner): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->open($this->owner, $owner)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->placed();
        $count();
        $one = $count();
        foreach (range(1, 6) as $i) {
            $this->placed();
        }
        $this->assertSame(7, OrderAlert::query()->ringing()->count());
        $this->assertLessThanOrEqual($one, $count());
    }
}
