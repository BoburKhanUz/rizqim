<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\AlertEngine;
use App\Domain\Partner\Alerts\Jobs\SendAlertRing;
use App\Domain\Partner\Alerts\Jobs\SendAlertSms;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Events\OrderAlertClosed;
use App\Domain\Partner\Events\OrderAlertOpened;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\Orders\Attention\UnacceptedOrdersSource;
use App\Services\Admin\Orders\OrderSlaSettings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H0-S1 (docs/PHASE8_PLAN.md 4.4, 4.5, 4.6): what rings when, by a clock that stands still.
 */
class AlertEngineTest extends TestCase
{
    use AlertEngineFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAlarm();
    }

    public function test_a_real_checkout_rings_the_managers_phone_at_once_with_the_push_of_the_contract(): void
    {
        $phone = $this->ready($this->manager);
        $order = $this->checkout($this->customer, 1, 'cash', 'delivery');

        $alert = $this->alertOf($order);
        $this->assertNotNull($alert);
        $this->assertSame([OrderAlertKind::ACCEPT, OrderAlertState::RINGING, 1, 1], [$alert->kind, $alert->state, $alert->tier, $alert->rings_sent]);
        $this->assertSame(['2027-01-15 08:00:00', '2027-01-15 08:00:00', '2027-01-15 08:10:00', '2027-01-15 08:00:30'], array_map(
            fn (string $at) => $alert->{$at}->format('Y-m-d H:i:s'), ['started_at', 'phone_ring_at', 'ring_until', 'next_ring_at'],
        ));

        $pushes = $this->pushes();
        $this->assertCount(1, $pushes);
        [$message] = $pushes;
        $fixture = PartnerContract::fixture('push.ring');
        $this->assertSame(['token', 'data', 'android'], array_keys($message), 'data only: no notification, no collapse key');
        $this->assertSame(['priority' => 'HIGH', 'ttl' => '30s'], $message['android']);
        $this->assertSame(array_keys($fixture['data']), array_keys($message['data']));
        $this->assertSame([
            'type' => 'order_alert', 'event' => 'ring', 'alert_id' => (string) $alert->id, 'seq' => '1', 'order_uuid' => $order->uuid, 'short_code' => $order->short_code,
            'store_id' => (string) $this->store->id, 'branch_id' => (string) $order->branch_id, 'kind' => 'accept', 'title' => "Yangi buyurtma #{$order->short_code}",
            'body' => 'Lifecycle Burger, Main Branch: yetkazib berish', 'sent_at' => '2027-01-15T08:00:00.000Z',
        ], $message['data']);

        $row = OrderAlertDelivery::query()->sole();
        $this->assertSame([$phone->id, $this->manager->id, 1, 1, 'sent'], [$row->device_id, $row->user_id, $row->seq, $row->tier, $row->provider_status?->value]);
    }

    public function test_no_text_of_the_alarm_names_a_sum_the_customer_or_an_address(): void
    {
        $this->customer->update(['name' => 'Zebuniso Qodirova']);
        $this->ready($this->manager);
        $this->manager->forceFill(['phone_verified_at' => now()])->save();
        $this->store->update(['name' => str_repeat('Juda uzun nomli ', 12)]);
        $order = $this->checkout($this->customer, 1, 'cash', 'delivery');
        $this->runTo(200);
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();

        $texts = [...$this->reminders(), ...array_column($this->sms, 1)];
        foreach ($this->pushes() as $message) {
            array_push($texts, $message['data']['title'], $message['data']['body']);
            $this->assertLessThanOrEqual(120, mb_strlen($message['data']['title']));
            $this->assertLessThanOrEqual(240, mb_strlen($message['data']['body']));
        }
        $this->assertGreaterThan(16, count($texts));
        foreach ($texts as $text) {
            foreach (['Zebuniso', 'Qodirova', 'Amir Temur', $this->customer->phone, "so'm", 'UZS', '50000', '50 000'] as $secret) {
                $this->assertStringNotContainsStringIgnoringCase($secret, $text);
            }
        }
    }

    public function test_with_a_till_on_the_till_hears_it_first_and_the_phones_after_fifteen_seconds(): void
    {
        Event::fake([OrderAlertOpened::class, OrderAlertClosed::class]);
        $this->ready($this->manager);
        $this->till();
        $order = $this->placed();

        $alert = $this->alertOf($order);
        $this->assertSame([0, 0, '08:00:15', '08:00:15'], [$alert->tier, $alert->rings_sent, $alert->phone_ring_at->format('H:i:s'), $alert->next_ring_at->format('H:i:s')]);
        $this->runTo(14);
        app(AlertEngine::class)->step($alert->id);
        $this->assertSame([], $this->pushes());
        Event::assertDispatchedTimes(OrderAlertOpened::class, 1);

        $this->runTo(15);
        $this->assertSame([[1]], array_values($this->rung()));
        // An open app that missed the first hint is told again when the phones start, and only then
        Event::assertDispatchedTimes(OrderAlertOpened::class, 2);
        $this->runTo(80);
        Event::assertDispatchedTimes(OrderAlertOpened::class, 2);
        $this->assertSame([[1, 2, 3]], array_values($this->rung()));
        $this->assertSame(2, $alert->refresh()->version, 'a repeat is no new version: the ETag of the list holds');
    }

    public function test_an_old_till_without_its_app_counts_and_a_silent_or_foreign_one_does_not(): void
    {
        $delay = function (): int {
            $alert = $this->alertOf($this->placed());

            return (int) $alert->started_at->diffInSeconds($alert->phone_ring_at);
        };
        $till = $this->till(null, now()->subSeconds(181));
        $this->till($this->otherBranch);
        $this->assertSame(0, $delay(), 'switched off, or of another branch');
        $till->update(['last_seen_at' => now()->subSeconds(180)]);
        $this->assertSame(15, $delay());
        $till->update(['app' => null]);
        $this->assertSame(15, $delay(), 'paired before the column existed');
        $till->update(['app' => \App\Enums\DeviceApp::WAITER]);
        $this->assertSame(0, $delay(), "a waiter's phone is no till");
        $till->forceFill(['app' => null, 'revoked_at' => now()])->save();
        $this->assertSame(0, $delay());
    }

    public function test_the_whole_escalation_by_the_clock(): void
    {
        $managers = $this->ready($this->manager, 'm');
        $owners = $this->ready($this->owner, 'o');
        $this->owner->forceFill(['phone_verified_at' => now()])->save();
        $this->manager->forceFill(['phone_verified_at' => now()])->save();
        $order = $this->placed();
        $alert = $this->alertOf($order);

        $this->runTo(89);
        $this->assertSame([$managers->push_token => [1, 2, 3]], $this->rung(), 'the owner is on escalation: a manager has the app');
        $this->assertSame([], $this->reminders());

        $this->runTo(90);
        $this->assertSame([$managers->push_token => [1, 2, 3, 4], $owners->push_token => [4]], $this->rung(), 'one number for every phone');
        $this->assertSame(["⚠️ #{$order->short_code} 90 soniyadan beri javobsiz"], $this->reminders());
        $this->assertSame([], $this->sms);

        $this->runTo(180);
        $text = "RIZQIM: #{$order->short_code} buyurtma 3 daqiqadan beri javobsiz";
        $this->assertSame([[$this->owner->phone, $text, 120], [$this->manager->phone, $text, 120]], $this->sms);

        $this->runTo(599);
        $this->assertSame(range(1, 20), $this->rung()[$managers->push_token]);
        $this->assertSame([4, 20, OrderAlertState::RINGING], [$alert->refresh()->tier, $alert->rings_sent, $alert->state]);
        $this->assertCount(1, $this->reminders(), 'once');
        $this->assertCount(2, $this->sms, 'once each');
        $this->assertSame([], $this->pushes('stop'));

        $this->runTo(600);
        $alert->refresh();
        $this->assertSame([OrderAlertState::EXPIRED, null, null, '08:10:00'], [$alert->state, $alert->next_ring_at, $alert->acked_at, $alert->closed_at?->format('H:i:s')]);
        $stops = $this->pushes('stop');
        $this->assertEqualsCanonicalizing([$managers->push_token, $owners->push_token], array_column($stops, 'token'));
        $this->assertSame(['type' => 'order_alert', 'event' => 'stop', 'alert_id' => (string) $alert->id, 'reason' => 'expired', 'title' => "#{$order->short_code}", 'body' => 'Hech kim javob bermadi'], $stops[0]['data']);
        $this->assertSame(['priority' => 'HIGH', 'ttl' => '60s'], $stops[0]['android']);

        $this->runTo(1200);
        $this->assertCount(20, $this->rung()[$managers->push_token]);
    }

    public function test_a_step_run_twice_or_by_two_workers_or_after_a_restart_rings_once(): void
    {
        $phone = $this->ready($this->manager);
        $alert = $this->alertOf($this->placed());
        $engine = app(AlertEngine::class);
        $engine->step($alert->id);
        $engine->step($alert->id);
        $this->assertSame([$phone->push_token => [1]], $this->rung());

        // The ring's own job a second time (the queue gives a job again when a worker died after the push)
        SendAlertRing::dispatch($alert->id, $phone->id, $this->manager->id, 1, 1);
        $this->assertSame([$phone->push_token => [1]], $this->rung());

        $this->runTo(30);
        $this->assertSame([$phone->push_token => [1, 2]], $this->rung());
        $this->assertSame(2, OrderAlertDelivery::query()->rings()->count());
    }

    public function test_a_ring_that_comes_too_late_or_of_a_closed_alert_is_dropped_and_written_so(): void
    {
        $phone = $this->ready($this->manager);
        $other = $this->ready($this->owner);
        $alert = $this->alertOf($order = $this->placed());
        $this->runTo(30);
        $before = count($this->pushes('ring'));

        SendAlertRing::dispatch($alert->id, $other->id, $this->owner->id, 1, 1); // number 2 went out meanwhile
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
        SendAlertRing::dispatch($alert->id, $other->id, $this->owner->id, 1, 2);
        $this->assertCount($before, $this->pushes('ring'));
        $dropped = OrderAlertDelivery::query()->where('device_id', $other->id)->orderBy('seq')->get();
        $this->assertSame([[1, 'dropped', null], [2, 'dropped', null]], $dropped->map(fn (OrderAlertDelivery $row) => [$row->seq, $row->provider_status?->value, $row->sent_at])->all());
        // It never rang there: no stop goes there
        $this->assertSame([$phone->push_token], array_column($this->pushes('stop'), 'token'));
    }

    public function test_a_ring_answered_while_the_push_was_on_its_way_is_followed_by_its_own_stop(): void
    {
        $phone = $this->ready($this->manager);
        $order = $this->placed();
        $alert = $this->alertOf($order);
        Carbon::setTestNow($this->start->copy()->addSeconds(30));
        $alert->update(['rings_sent' => 2, 'next_ring_at' => now()->addSeconds(30)]);
        $order->update(['status' => OrderStatus::ACCEPTED]);
        // The answer lands while FCM is being called
        $this->app->bind(\App\Domain\Partner\Alerts\Push\AlertPusher::class, fn () => new class(app(\App\Domain\Partner\Alerts\Push\AlertFcmClient::class), $alert->id) extends \App\Domain\Partner\Alerts\Push\AlertPusher
        {
            public function __construct(\App\Domain\Partner\Alerts\Push\AlertFcmClient $fcm, private int $alertId)
            {
                parent::__construct($fcm);
            }

            public function send(\App\Models\Device $device, \App\Services\Push\PushContent $content): \App\Services\Push\PushOutcome
            {
                if ($content->data['event'] === 'ring') {
                    app(\App\Domain\Partner\Alerts\OrderAlerts::class)->settle($this->alertId);
                }

                return parent::send($device, $content);
            }
        });
        SendAlertRing::dispatch($alert->id, $phone->id, $this->manager->id, 1, 2);
        $events = array_map(fn (array $message) => $message['data']['event'], $this->pushes());
        $this->assertSame('stop', end($events), 'the last word is quiet: ' . implode(',', $events));
    }

    public function test_the_only_ring_person_away_escalates_at_once(): void
    {
        $this->ready($this->manager, 'm');
        $owners = $this->ready($this->owner, 'o');
        OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->manager->id, 'away_until' => now()->addHours(2)]);
        $order = $this->placed();
        $this->assertSame([$owners->push_token => [1]], $this->rung(), 'no 90 silent seconds');
        $this->assertSame(2, $this->alertOf($order)->tier);
        $this->assertCount(1, $this->reminders());

        // Away over: the manager is back by themselves, also in an alert that rings already
        OrderAlertSubscription::query()->update(['away_until' => now()->addSeconds(20)]);
        $this->runTo(30);
        $this->assertCount(2, $this->rung());
    }

    public function test_without_a_ready_phone_telegram_comes_at_once_and_the_sms_after_thirty_seconds(): void
    {
        $phone = $this->phone($this->manager); // a token, but nobody ever heard the test alarm on it
        $this->manager->forceFill(['phone_verified_at' => now()])->save();
        $order = $this->placed();
        $this->assertSame([$phone->push_token => [1]], $this->rung(), 'a phone that is not ready is rung all the same');
        $this->assertSame(["⚠️ #{$order->short_code} javob kutmoqda: bu filialda signal chaladigan tayyor telefon yo'q"], $this->reminders());
        $this->assertSame([], $this->sms);
        $this->runTo(30);
        $this->assertSame([[$this->manager->phone, "RIZQIM: #{$order->short_code} buyurtma javob kutmoqda", 120]], $this->sms);

        // A blocked channel is not ready either; nobody with a phone at all neither
        $phone->forceFill(['alert_ready_at' => now(), 'alert_blocked_at' => now()])->save();
        $this->assertSame(2, $this->alertOf($this->placed())->tier);
        $phone->update(['push_token' => null]);
        $this->assertSame([2, 1], [$this->alertOf($last = $this->placed())->tier, $this->alertOf($last)->rings_sent]);
    }

    public function test_who_rings_role_defaults_subscriptions_and_permissions(): void
    {
        $storeWide = $this->makeStaff(UserRole::MANAGER);
        $elsewhere = $this->makeStaff(UserRole::MANAGER, $this->otherBranch);
        $blocked = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $blocked->forceFill(['blocked_at' => now()])->save();
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        foreach ([$this->manager, $storeWide, $elsewhere, $blocked, $cashier, $this->owner, $this->courier] as $person) {
            $this->ready($person, 'p');
        }
        $names = function () {
            $before = count($this->pushes('ring'));
            $this->placed();
            $tokens = array_column(array_slice($this->pushes('ring'), $before), 'token');

            return \App\Models\Device::query()->whereIn('push_token', $tokens)->pluck('user_id')->sort()->values()->all();
        };
        $ids = fn (User ...$people) => collect($people)->map(fn (User $user) => $user->id)->sort()->values()->all();
        $this->assertSame($ids($this->manager, $storeWide), $names(), 'managers ring; the owner is on escalation; the app is not a cashier\'s');

        $set = fn (User $user, ?int $branchId, ?string $mode, ?int $storeId = null) => OrderAlertSubscription::create(
            ['store_id' => $storeId ?? $user->store_id, 'user_id' => $user->id, 'branch_id' => $branchId, 'mode' => $mode],
        );
        $set($this->owner, null, 'off');
        $set($this->owner, $this->branch->id, 'ring'); // the branch's own row wins
        $set($storeWide, null, 'escalation');
        $set($cashier, null, 'ring');
        // A cashier's row of before counts for nothing: the app answers them 403 role_not_supported
        $this->assertSame($ids($this->manager, $this->owner), $names());
    }

    /** A cashier's phone, however ready, is nobody's alarm: the branch escalates as one without a phone. */
    public function test_the_phone_of_a_role_the_app_does_not_serve_does_not_make_the_branch_ready(): void
    {
        $audience = app(\App\Domain\Partner\Alerts\AlertAudience::class);
        foreach ([UserRole::CASHIER, UserRole::WAITER] as $role) {
            $person = $this->makeStaff($role, $this->branch);
            $this->ready($person, $role->value);
            OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $person->id, 'mode' => 'ring']);
        }
        $this->assertSame([[], [], []], [$audience->readyBranches($this->store->id, [$this->branch->id]), $audience->listeners($this->store->id, $this->branch->id), $audience->ringing($this->store->id, $this->branch->id)]);
        $this->assertSame(2, $this->alertOf($this->placed())->tier);
        $this->assertSame([], $this->rung());
        // An owner who chose nothing still rings first: no manager has the app
        $this->ready($this->owner, 'owner');
        $this->assertSame([$this->owner->id], $audience->ringing($this->store->id, $this->branch->id));
    }

    public function test_the_rows_of_a_person_who_moved_to_another_store_are_not_looked_at(): void
    {
        $phone = $this->ready($this->manager);
        $other = $this->makeStore('Other');
        $moved = $this->makeStaff(UserRole::MANAGER, null, $other);
        OrderAlertSubscription::create(['store_id' => $other->id, 'user_id' => $moved->id, 'mode' => 'off', 'away_until' => now()->addDays(3)]);
        $moved->forceFill(['store_id' => $this->store->id])->save();
        $theirs = $this->ready($moved->refresh(), 'moved');
        $this->placed();
        $this->assertEqualsCanonicalizing([$phone->push_token, $theirs->push_token], array_keys($this->rung()));
    }

    public function test_the_phone_signed_in_to_the_same_persons_other_store_rings_too(): void
    {
        $other = $this->makeStore('Ikkinchi');
        $this->provenPhone($this->manager);
        // The number is another account's too: the sign-in by SMS offers both
        $linked = $this->provenPhone($this->makeStaff(UserRole::MANAGER, null, $other), $this->manager->phone);
        $this->partnerApp(true, $other);
        $phone = $this->signedInByPhone($linked, 'linked');
        $phone->forceFill(['alert_ready_at' => now()])->save();
        $unverified = $this->makeStaff(UserRole::MANAGER, null, $other, ['phone' => $this->manager->phone]);
        $this->ready($unverified, 'unverified');

        $order = $this->placed();
        $this->assertSame([$phone->push_token => [1]], $this->rung());
        $this->assertStringContainsString('Lifecycle Burger', $this->pushes('ring')[0]['data']['body']);
        $row = OrderAlertDelivery::query()->rings()->sole();
        $this->assertSame([$this->store->id, $phone->id], [$row->store_id, $row->device_id], "the alert's store, the other store's phone");
        $this->setStatus($order, $this->owner, 'accepted')->assertOk();
        $this->assertSame([$phone->push_token], array_column($this->pushes('stop'), 'token'));

        $rings = function () {
            $before = count($this->pushes('ring'));
            $this->placed();

            return count($this->pushes('ring')) - $before;
        };
        $away = OrderAlertSubscription::create(['store_id' => $other->id, 'user_id' => $linked->id, 'away_until' => now()->addHour()]);
        $this->assertSame(0, $rings(), 'the account it is signed in to is not at work');
        $away->update(['away_until' => null, 'mode' => 'off']);
        $this->assertSame(0, $rings(), 'or switched off');
        $away->update(['mode' => 'escalation']);
        $this->assertSame(1, $rings());
        $linked->forceFill(['blocked_at' => now()])->save();
        $this->assertSame(0, $rings(), 'or blocked');
        $linked->forceFill(['blocked_at' => null])->save();
        config(['partner.alerts.ring_linked_accounts' => false]);
        $this->assertSame(0, $rings());
    }

    public function test_a_muted_phone_is_left_out_and_the_others_ring_on(): void
    {
        $mine = $this->ready($this->manager, 'mine');
        $second = $this->ready($this->makeStaff(UserRole::MANAGER, $this->branch), 'second');
        $alert = $this->alertOf($order = $this->placed());
        OrderAlertDelivery::create(['store_id' => $this->store->id, 'alert_id' => $alert->id, 'user_id' => $this->manager->id, 'device_id' => $mine->id, 'channel' => 'push', 'tier' => 1, 'seq' => 0, 'muted_at' => now()]);
        $this->runTo(60);
        $this->assertSame([$mine->push_token => [1], $second->push_token => [1, 2, 3]], $this->rung());
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
        $this->assertCount(2, $this->pushes('stop'), 'the muted one shows who accepted it');
    }

    public function test_a_dead_token_is_cleared_and_the_phone_is_not_ready_any_more(): void
    {
        $phone = $this->ready($this->manager);
        $this->app->forgetInstance(\App\Services\Push\FcmClient::class);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        $this->fakeFirebase($this->fcmError(404, 'UNREGISTERED'));
        $this->placed();
        $phone->refresh();
        $this->assertSame([null, null], [$phone->push_token, $phone->alert_ready_at]);
        $this->assertSame('invalid_token', OrderAlertDelivery::query()->rings()->sole()->provider_status?->value);
    }

    public function test_the_sms_caps_a_store_a_day_and_the_platform_an_hour(): void
    {
        config(['partner.alerts.sms.store_daily_limit' => 2, 'partner.alerts.sms.platform_hourly_limit' => 4]);
        $people = [$this->owner, $this->manager, ...array_map(fn () => $this->makeStaff(UserRole::MANAGER, $this->branch), range(1, 3))];
        foreach ($people as $person) {
            $person->forceFill(['phone_verified_at' => now()])->save();
        }
        $this->placed();
        $this->runTo(30);
        $this->assertCount(2, $this->sms, 'three people, two a day');
        $this->assertSame($this->owner->phone, $this->sms[0][0]);
        $this->assertSame([3, 1], [$this->deliveries('sms'), OrderAlertDelivery::query()->where('provider_status', 'dropped')->count()]);
        $this->assertSame([], $this->telegramTo('-100999'));

        // The next calendar day of the store (Tashkent: 19:00 UTC) counts anew; the hour's cap is over every store
        $this->start = Carbon::parse('2027-01-15T19:00:00Z');
        Carbon::setTestNow($this->start);
        $this->placed();
        $this->runTo(30);
        $this->assertCount(4, $this->sms);
        $other = $this->makeStore('Other');
        $this->partnerApp(true, $other);
        $branch = $this->makeBranch($other, 'B');
        $two = array_map(fn () => $this->makeStaff(UserRole::OWNER, null, $other), range(1, 3));
        foreach ($two as $person) {
            $person->forceFill(['phone_verified_at' => now()])->save();
        }
        $this->start = now();
        $this->placed(['store_id' => $other->id, 'branch_id' => $branch->id]);
        $this->runTo(30);
        $this->assertCount(6, $this->sms, 'its own day of two');
        $this->assertCount(1, $this->telegramTo('-100999'), 'the operator is told once');
        $this->assertStringContainsString('soatlik SMS chegarasi (4 ta)', $this->telegramTo('-100999')[0]);
    }

    /** An erased account's phone (AccountEraser deletes its row): gone before the job runs, or while it runs. */
    public function test_a_phone_that_was_deleted_a_moment_ago_is_skipped(): void
    {
        [$gone, $going] = [$this->phone($this->manager, token: 'gone'), $this->phone($this->manager, token: 'going')];
        $alert = $this->alert(['rings_sent' => 1, 'tier' => 1, 'next_ring_at' => now()->addSeconds(30)]);
        Device::query()->whereKey($gone->id)->delete();
        SendAlertRing::dispatchSync($alert->id, $gone->id, $this->manager->id, 1, 1);

        DB::listen(function ($query) use ($going) {
            if (str_starts_with($query->sql, 'select * from "stores"') && Device::query()->whereKey($going->id)->exists()) {
                Device::query()->whereKey($going->id)->delete();
            }
        });
        SendAlertRing::dispatchSync($alert->id, $going->id, $this->manager->id, 1, 1);
        $this->assertSame([], $this->pushes());
        $this->assertSame(0, $this->deliveries('push'));
        $this->assertSame(OrderAlertState::RINGING, $alert->refresh()->state);
        // Any other refusal of the database is still a failure
        $this->expectException(QueryException::class);
        SendAlertRing::dispatchSync($alert->id, $this->phone($this->manager, token: 'here')->id, $this->manager->id, 99999, 1);
    }

    public function test_an_sms_is_not_sent_once_the_order_was_answered(): void
    {
        $this->manager->forceFill(['phone_verified_at' => now()])->save();
        $order = $this->placed();
        $alert = $this->alertOf($order);
        // Accepted, but its listener failed: the last look before money is spent
        Order::withoutEvents(fn () => $order->update(['status' => OrderStatus::ACCEPTED]));
        \App\Models\OrderStatusHistory::create(['order_id' => $order->id, 'status' => 'accepted', 'user_id' => $this->manager->id]);
        SendAlertSms::dispatch($alert->id, $this->manager->id);
        $this->assertSame([], $this->sms);
        $this->assertSame(OrderAlertState::ACKED, $alert->refresh()->state);
    }

    public function test_a_cash_order_nobody_answered_for_ten_minutes_is_on_the_operators_list_whatever_the_limit(): void
    {
        $order = $this->placed();
        app(OrderSlaSettings::class)->update([OrderSlaSettings::ACCEPT => 60]);
        $count = fn () => app(UnacceptedOrdersSource::class)->collect(10)['count'];
        $this->runTo(599);
        $this->assertSame(0, $count());
        $this->runTo(600);
        $this->assertSame(1, $count());
        $order->update(['status' => OrderStatus::ACCEPTED]);
        $this->assertSame(0, $count());
    }

    public function test_a_flag_switched_off_in_the_middle_stops_the_ringing_cleanly(): void
    {
        $phone = $this->ready($this->manager);
        $alert = $this->alertOf($this->placed());
        $this->partnerApp(false);
        $this->runTo(30);
        $this->assertSame([OrderAlertState::VOID, null], [$alert->refresh()->state, $alert->acked_at]);
        $this->assertSame([$phone->push_token => [1]], $this->rung());
        $stop = $this->pushes('stop');
        $this->assertSame(['canceled', "Signal to'xtatildi"], [$stop[0]['data']['reason'], $stop[0]['data']['body']]);
        $this->runTo(700);
        $this->assertCount(1, $this->pushes('ring'));
    }
}
