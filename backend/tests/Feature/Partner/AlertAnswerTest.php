<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\AlertEngine;
use App\Domain\Partner\Alerts\Jobs\RingOrderAlert;
use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Events\OrderAlertClosed;
use App\Domain\Partner\Events\OrderAlertOpened;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Enums\CancelReason;
use App\Enums\DeviceType;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Events\OrderCreated;
use App\Events\PaymentPaid;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Admin\Orders\Attention\UnseenPaidOrdersSource;
use App\Services\Auth\TokenService;
use App\Services\Order\OrderStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\AccessFixtures;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H0-S1 (docs/PHASE8_PLAN.md 4.3): what opens an alert, who answers it from where, and that no order ever waits
 * for the alarm or fails with it.
 */
class AlertAnswerTest extends TestCase
{
    use \Tests\Feature\AcceptsUnpaidOrders;
    use AccessFixtures;
    use AlertEngineFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.webhook_secret' => 'alert-secret']);
        $this->setUpAlarm();
    }

    // --- opening ----------------------------------------------------------------------------------------------------

    public function test_only_what_waits_for_the_store_opens_an_alert(): void
    {
        $this->assertSame(OrderAlertKind::ACCEPT, $this->alertOf($this->placed())?->kind);
        $this->assertSame(OrderAlertKind::ACCEPT, $this->alertOf($this->placed(['payment_method' => 'keshbek']))?->kind);
        $this->assertNull($this->alertOf($this->placed(['payment_method' => 'click'])), 'not paid yet: nothing to do for the store');
        $this->assertNull($this->alertOf($this->placed(['channel' => OrderChannel::POS_TAKEAWAY])), 'an order of the till');

        // Paid: accepted by itself, somebody must see it
        $paid = $this->paidOnline();
        $alert = $this->alertOf($paid);
        $this->assertSame([OrderStatus::ACCEPTED, OrderAlertKind::SEEN, OrderAlertState::RINGING], [$paid->status, $alert?->kind, $alert?->state]);
        // A replayed payment opens no second one, nor the same again
        event(new PaymentPaid(Payment::query()->where('order_id', $paid->id)->firstOrFail(), true));
        event(new OrderCreated($paid));
        $this->assertSame(1, OrderAlert::query()->where('order_id', $paid->id)->count());
        // A store without the app
        $this->partnerApp(false);
        $this->assertNull($this->alertOf($this->placed()));
        $this->assertNull($this->alertOf($this->paidOnline()));
    }

    public function test_an_order_a_person_accepted_before_it_was_paid_never_rings(): void
    {
        $order = $this->placed(['payment_method' => 'click']);
        $this->acceptUnpaid($order, $this->manager);
        $this->pay($order);
        $this->assertSame([PaymentStatus::PAID, null], [$order->refresh()->payment_status, $this->alertOf($order)]);
        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->assertNull($this->alertOf($order), 'nor through the sweep');
    }

    public function test_a_paid_order_has_no_till_first_and_says_so_in_its_push(): void
    {
        $this->ready($this->manager);
        $this->till();
        $order = $this->paidOnline();
        $alert = $this->alertOf($order);
        $this->assertTrue($alert->phone_ring_at->equalTo($alert->started_at));
        [$push] = $this->pushes('ring');
        $this->assertSame(['seen', "To'langan buyurtma #{$order->short_code}"], [$push['data']['kind'], $push['data']['title']]);
    }

    // --- closing ----------------------------------------------------------------------------------------------------

    public function test_accepting_from_every_place_closes_it_and_says_from_where(): void
    {
        config(['partner.alerts.pos_first_delay_s' => 0]); // the till of this test is on: the phones ring at once all the same
        $phone = $this->ready($this->manager);
        $web = $this->phone($this->manager, DeviceType::WEB);
        $terminal = $this->pairTerminal($this->owner, $this->branch);
        $cashier = $this->givePin($this->makeStaff(UserRole::CASHIER, $this->branch));
        $pin = $this->bearerJson('POST', "/api/v1/devices/{$terminal['device']->uuid}/staff-session", $terminal['token'], ['user_id' => $cashier->id, 'pin' => '4831'])->assertSuccessful()->json('data.token');
        $token = fn ($device) => app(TokenService::class)->createDeviceToken($this->manager, $device, 'device-access', ['*'], null)->plainTextToken;
        $status = fn (string $bearer) => fn (Order $order) => $this->bearerJson('POST', "/api/v1/staff/orders/{$order->uuid}/status", $bearer, ['status' => 'accepted']);

        $places = [
            'partner_app' => $status($token($phone)),
            'web' => $status($token($web)),
            'miniapp' => $status($this->manager->createToken('mobile-api')->plainTextToken),
            'pos' => fn (Order $order) => $this->withBearer($pin)->postJson("/api/v1/pos/orders/{$order->uuid}/accept", [], ['Idempotency-Key' => (string) Str::uuid()]),
            'telegram' => fn (Order $order) => $this->telegram($order, 'accept'),
        ];
        foreach ($places as $via => $accept) {
            $order = $this->placed();
            $alert = $this->alertOf($order);
            $rings = OrderAlertDelivery::query()->where('alert_id', $alert->id)->rings()->count();
            $this->assertGreaterThan(0, $rings, $via);
            $stops = count($this->pushes('stop'));
            $response = $accept($order);
            $this->assertTrue($response->isOk(), "{$via}: {$response->status()} " . substr((string) $response->getContent(), 0, 300));

            $alert->refresh();
            $person = $via === 'pos' ? $cashier : $this->manager;
            $this->assertSame([OrderAlertState::ACKED, 'accepted', $via, $person->id, null], [$alert->state, $alert->ack_reason?->value, $alert->ack_via?->value, $alert->acked_by, $alert->next_ring_at], $via);
            $stop = array_slice($this->pushes('stop'), $stops);
            $this->assertCount($rings, $stop, $via);
            $this->assertSame(['accepted', "#{$order->short_code}", "{$person->name} qabul qildi"], [$stop[0]['data']['reason'], $stop[0]['data']['title'], $stop[0]['data']['body']], $via);
            // Nothing rings any more
            app(AlertEngine::class)->step($alert->id);
            $this->assertSame(1, $alert->refresh()->rings_sent);
        }
    }

    public function test_every_way_an_alert_ends(): void
    {
        $this->ready($this->manager);
        $service = app(OrderStatusService::class);
        $ends = [
            // accept
            'the store rejects' => [$this->placed(...), fn (Order $order) => $this->setStatus($order, $this->manager, 'rejected')->assertOk(), ['acked', 'rejected', $this->manager->id]],
            'the customer cancels' => [$this->placed(...), fn (Order $order) => $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/cancel")->assertOk(), ['void', null, null]],
            'the system accepts' => [$this->placed(...), fn (Order $order) => $service->transition($order, OrderStatus::ACCEPTED, null), ['acked', 'accepted', null]],
            'the system cancels' => [$this->placed(...), fn (Order $order) => $service->transition($order, OrderStatus::CANCELED, null, ['cancel_reason' => CancelReason::cases()[0]]), ['void', null, null]],
            // seen
            'a person moves it on' => [$this->paidOnline(...), fn (Order $order) => $this->setStatus($order, $this->manager, 'preparing')->assertOk(), ['acked', 'seen', $this->manager->id]],
        ];
        foreach ($ends as $what => [$make, $end, $expected]) {
            $order = $make();
            $this->assertSame(OrderAlertState::RINGING, $this->alertOf($order)?->state, $what);
            $end($order->refresh());
            $alert = $this->alertOf($order);
            $this->assertSame($expected, [$alert->state->value, $alert->ack_reason?->value, $alert->acked_by], $what);
            $this->assertNotNull($alert->closed_at, $what);
        }
        $this->assertSame('system', OrderAlert::query()->whereNotNull('acked_at')->whereNull('acked_by')->sole()->ack_via?->value);
        $this->assertCount(count($ends), $this->pushes('stop'));
    }

    public function test_the_centre_stepping_in_is_no_answer_of_the_store(): void
    {
        $member = User::factory()->create(['role' => UserRole::PLATFORM->value]);
        $order = $this->placed();
        app(OrderStatusService::class)->transition($order, OrderStatus::CANCELED, null, ['cancel_reason' => CancelReason::cases()[0]]);
        OrderStatusHistory::query()->where('order_id', $order->id)->where('status', 'canceled')->update(['user_id' => $member->id]);
        $alert = $this->alertOf($order);
        $this->assertSame([OrderAlertState::VOID, null], [$alert->state, $alert->acked_at]);

        // Seen by its history alone, as a ring that finds it does
        $order = $this->placed();
        $order->update(['status' => OrderStatus::ACCEPTED]);
        OrderStatusHistory::create(['order_id' => $order->id, 'status' => 'accepted', 'user_id' => $member->id]);
        app(AlertEngine::class)->step($this->alertOf($order)->id);
        $this->assertSame(OrderAlertState::VOID, $this->alertOf($order)->state);
    }

    public function test_a_late_answer_is_written_and_the_alert_stays_expired(): void
    {
        $order = $this->placed();
        $this->runTo(700);
        $alert = $this->alertOf($order);
        $this->assertSame([OrderAlertState::EXPIRED, null], [$alert->state, $alert->acked_at]);
        $version = $alert->version;
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
        $alert->refresh();
        $this->assertSame([OrderAlertState::EXPIRED, '08:11:40', '08:10:00', $this->manager->id, $version + 1], [
            $alert->state, $alert->acked_at?->format('H:i:s'), $alert->closed_at?->format('H:i:s'), $alert->acked_by, $alert->version,
        ]);
    }

    public function test_an_answer_written_by_a_clock_that_is_behind_is_never_before_the_start(): void
    {
        $order = $this->placed();
        $order->update(['status' => OrderStatus::ACCEPTED]);
        $row = OrderStatusHistory::create(['order_id' => $order->id, 'status' => 'accepted', 'user_id' => $this->manager->id]);
        $row->forceFill(['created_at' => now()->subSeconds(40)])->save();
        app(OrderAlerts::class)->settle($this->alertOf($order)->id);
        $alert = $this->alertOf($order);
        $this->assertSame([OrderAlertState::ACKED, true], [$alert->state, $alert->acked_at->equalTo($alert->started_at)]);
    }

    // --- an order never pays for the alarm ----------------------------------------------------------------------------

    #[\Tests\Concerns\AsSchemaOwner]
    public function test_an_order_is_placed_paid_and_accepted_with_the_alarms_tables_gone(): void
    {
        DB::transaction(fn () => Schema::rename('order_alerts', 'order_alerts_gone'));
        $order = $this->checkout($this->customer, 1, 'cash', 'delivery');
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
        $this->assertSame(OrderStatus::ACCEPTED, $order->refresh()->status);
        $paid = $this->placed(['payment_method' => 'click']);
        $this->pay($paid);
        $this->assertSame([OrderStatus::ACCEPTED, PaymentStatus::PAID], [$paid->refresh()->status, $paid->payment_status]);
        Schema::rename('order_alerts_gone', 'order_alerts');
    }

    public function test_a_closing_listener_that_failed_is_made_good_by_the_next_ring(): void
    {
        $phone = $this->ready($this->manager);
        $order = $this->placed();
        $this->mock(OrderAlerts::class)->shouldIgnoreMissing(); // the listener does nothing at all
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
        $this->app->forgetInstance(OrderAlerts::class);
        $this->assertSame(OrderAlertState::RINGING, $this->alertOf($order)->state);

        $this->runTo(30);
        $alert = $this->alertOf($order);
        $this->assertSame([OrderAlertState::ACKED, 'accepted', 'unknown', $this->manager->id], [$alert->state, $alert->ack_reason?->value, $alert->ack_via?->value, $alert->acked_by]);
        $this->assertSame([$phone->push_token => [1]], $this->rung());
        $this->assertCount(1, $this->pushes('stop'));
    }

    // --- the sweep ----------------------------------------------------------------------------------------------------

    public function test_the_sweep_opens_what_a_listener_missed_and_only_that(): void
    {
        $silent = fn (array $over = [], OrderStatus $status = OrderStatus::NEW) => $this->makeOrder($status, $over); // no event: the process died after the commit
        $missed = $silent();
        $paid = $silent(['payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value], OrderStatus::ACCEPTED);
        OrderStatusHistory::create(['order_id' => $paid->id, 'status' => 'accepted', 'user_id' => null]);
        $unpaid = $silent(['payment_method' => 'click']);
        $pos = $silent(['channel' => OrderChannel::POS_TAKEAWAY]);
        // Paid, but its automatic acceptance failed: the money is in and the store has to decide (OrderSla::awaitsStore)
        $stuck = $silent(['payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value]);
        $stuck->forceFill(['created_at' => now()->subMinutes(20)])->save();
        $old = $silent();
        $old->forceFill(['created_at' => now()->subMinutes(11)])->save();
        $other = $this->makeStore('Without the app');
        $foreign = $silent(['store_id' => $other->id, 'branch_id' => $this->makeBranch($other, 'B')->id]);

        Carbon::setTestNow($this->start->copy()->addSeconds(3));
        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->assertSame(0, OrderAlert::query()->count(), 'a checkout of this very moment is still its listener\'s');

        Carbon::setTestNow($this->start->copy()->addSeconds(60));
        for ($i = 0; $i < 2; $i++) {
            $this->artisan('alerts:sweep')->assertSuccessful();
            $this->assertSame([[$missed->id, 'accept'], [$paid->id, 'seen'], [$stuck->id, 'accept']], OrderAlert::query()->orderBy('order_id')->get()->map(fn (OrderAlert $alert) => [$alert->order_id, $alert->kind->value])->all());
        }
        foreach ([$unpaid, $pos, $old, $foreign] as $order) {
            $this->assertNull($this->alertOf($order));
        }
    }

    public function test_the_sweep_rings_on_what_lost_its_job(): void
    {
        $phone = $this->ready($this->manager);
        $order = $this->placed();
        $this->assertSame([$phone->push_token => [1]], $this->rung());
        // The queue was lost: nothing of 30 s and 60 s ever ran
        Carbon::setTestNow($this->start->copy()->addSeconds(35));
        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->assertSame([$phone->push_token => [1]], $this->rung(), 'five seconds late: its job may only be waiting');
        Carbon::setTestNow($this->start->copy()->addSeconds(61));
        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->assertSame([$phone->push_token => [1, 2]], $this->rung(), 'one ring, not one for each missed');
        // An alert whose time passed meanwhile expires
        Carbon::setTestNow($this->start->copy()->addSeconds(1000));
        $this->artisan('alerts:sweep')->assertSuccessful();
        $this->assertSame(OrderAlertState::EXPIRED, $this->alertOf($order)->state);
    }

    public function test_the_row_is_written_before_its_job_and_the_jobs_go_to_the_alarms_queue(): void
    {
        config(['partner.alerts.queue' => 'alerts']);
        Bus::fake([RingOrderAlert::class]);
        $order = $this->placed();
        $alert = $this->alertOf($order);
        Bus::assertDispatched(RingOrderAlert::class, fn (RingOrderAlert $job) => $job->alertId === $alert->id && $job->queue === 'alerts');
        // The placing was rolled back: neither
        try {
            DB::transaction(function () {
                $this->placed();
                throw new \RuntimeException('rolled back');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(1, OrderAlert::query()->count());
        Bus::assertDispatchedTimes(RingOrderAlert::class, 1);
    }

    public function test_a_queue_that_is_down_costs_the_order_nothing(): void
    {
        config(['queue.default' => 'redis', 'database.redis.default.host' => '127.0.0.1', 'database.redis.default.port' => 1]);
        $order = $this->makeOrder(OrderStatus::NEW);
        app(OrderAlerts::class)->orderCreated($order);
        $this->assertSame(OrderAlertState::RINGING, $this->alertOf($order)?->state, 'the sweep finds it');
        app(OrderAlerts::class)->orderMoved($order, \App\Domain\Partner\Enums\OrderAlertAckVia::UNKNOWN);
        config(['queue.default' => 'sync']);
    }

    // --- the answers of the API ----------------------------------------------------------------------------------------

    public function test_seen_from_the_app_is_answered_once_and_everyone_hears_who_it_was(): void
    {
        $phone = $this->ready($this->manager);
        Event::fake([OrderAlertOpened::class, OrderAlertClosed::class]);
        $order = $this->paidOnline();
        $alert = $this->alertOf($order);
        $token = app(TokenService::class)->createDeviceToken($this->manager, $phone, 'device-access', ['*'], null)->plainTextToken;

        $first = $this->bearerJson('POST', "/api/v1/staff/alerts/{$alert->id}/ack", $token)->assertOk()->json();
        PartnerContract::assertMatches('alerts.ack', $first);
        $this->assertSame([$order->uuid, 'acked', 'seen', 'partner_app', ['id' => $this->manager->id, 'name' => $this->manager->name], $alert->version + 1], [
            $first['data']['order_uuid'], $first['data']['state'], $first['data']['ack_reason'], $first['data']['ack_via'], $first['data']['acked_by'], $first['data']['version'],
        ]);
        Event::assertDispatchedTimes(OrderAlertClosed::class, 1);
        $this->assertSame(["{$this->manager->name} ko'rdi"], array_map(fn (array $m) => $m['data']['body'], $this->pushes('stop')));

        // Another person a moment later: who was first, nothing written
        $again = $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/staff/alerts/{$alert->id}/ack")->assertOk()->json();
        $this->assertSame($first, $again);
        // The order itself has not moved
        $this->assertSame(OrderStatus::ACCEPTED, $order->refresh()->status);
    }

    public function test_an_order_that_waits_for_a_decision_cannot_be_just_seen(): void
    {
        $order = $this->placed();
        $alert = $this->alertOf($order);
        $refused = $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/alerts/{$alert->id}/ack")->assertStatus(422)->json();
        $this->assertSame(PartnerContract::response('alerts.ack.422.decision_required'), $refused);
        $this->assertSame(OrderAlertState::RINGING, $alert->refresh()->state);
        $this->runTo(600);
        $this->postJson("/api/v1/staff/alerts/{$alert->id}/ack")->assertStatus(422); // expired, still undecided

        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
        $this->postJson("/api/v1/staff/alerts/{$alert->id}/ack")->assertOk()->assertJsonPath('data.ack_reason', 'accepted')->assertJsonPath('data.state', 'expired');

        // Cancelled by the customer: 200, nothing is written
        $order = $this->placed();
        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/cancel")->assertOk();
        $void = $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/alerts/{$this->alertOf($order)->id}/ack")->assertOk()->json();
        PartnerContract::assertMatches('alerts.ack.void', $void);
        $this->assertSame(['void', null, null, null, null], [$void['data']['state'], $void['data']['acked_at'], $void['data']['acked_by'], $void['data']['ack_via'], $void['data']['ack_reason']]);
    }

    public function test_seen_from_a_till_or_the_kitchen(): void
    {
        $order = $this->paidOnline();
        $terminal = $this->pairTerminal($this->owner, $this->branch, DeviceType::KDS);
        $cook = $this->givePin($this->makeStaff(UserRole::COOK, $this->branch));
        $session = $this->bearerJson('POST', "/api/v1/devices/{$terminal['device']->uuid}/staff-session", $terminal['token'], ['user_id' => $cook->id, 'pin' => '4831'])->assertSuccessful()->json('data.token');

        $ack = fn (Order $order) => $this->bearerJson('POST', "/api/v1/pos/order-alerts/{$order->uuid}/ack", $session);
        $body = $ack($order)->assertOk()->json();
        PartnerContract::assertMatches('pos_alerts.ack', $body);
        $this->assertSame(['pos', $cook->id], [$body['data']['ack_via'], $body['data']['acked_by']['id']]);

        $this->assertSame(PartnerContract::response('pos_alerts.ack.404.not_found'), $ack($this->paidOnline(['branch_id' => $this->otherBranch->id]))->assertNotFound()->json(), 'another branch');
        $this->assertSame(PartnerContract::response('pos_alerts.ack.404.not_found'), $ack($this->makeOrder(OrderStatus::ACCEPTED))->assertNotFound()->json(), 'no alert');
        $this->assertSame(PartnerContract::response('pos_alerts.ack.422.decision_required'), $ack($this->placed())->assertStatus(422)->json());
    }

    public function test_the_list_shows_what_rings_in_the_callers_branches(): void
    {
        $this->till();
        $first = $this->placed();
        Carbon::setTestNow($this->start->copy()->addSeconds(1));
        $second = $this->placed(['branch_id' => $this->otherBranch->id, 'order_type' => 'pickup']);
        $paid = $this->paidOnline();
        $closed = $this->placed();
        $this->setStatus($closed, $this->manager, 'accepted')->assertOk();
        $foreignStore = $this->makeStore('Other');
        $this->partnerApp(true, $foreignStore);
        $foreign = $this->placed(['store_id' => $foreignStore->id, 'branch_id' => $this->makeBranch($foreignStore, 'B')->id]);

        $list = fn (User $user, string $query = '') => $this->actingAs($user, 'sanctum')->getJson('/api/v1/staff/alerts' . $query);
        $uuids = fn ($response) => array_column($response->assertOk()->json('data.alerts'), 'order_uuid');
        $all = $list($this->owner);
        PartnerContract::assertMatches('alerts.list', $all->json());
        $this->assertSame([$first->uuid, $second->uuid, $paid->uuid], $uuids($all));
        $row = $all->json('data.alerts.0');
        $this->assertSame(['delivery', false, 0, '2027-01-15T08:00:00.000Z', '2027-01-15T08:00:15.000Z', '2027-01-15T08:10:00.000Z'], [$row['type'], $row['paid'], $row['tier'], $row['started_at'], $row['phone_ring_at'], $row['ring_until']]);
        $this->assertTrue($all->json('data.alerts.2.paid'));
        $this->assertSame('2027-01-15T08:00:01.000Z', $all->json('data.server_time'));

        $this->assertSame([$first->uuid, $paid->uuid], $uuids($list($this->manager)), 'bound to a branch');
        $this->assertSame([$second->uuid], $uuids($list($this->owner, "?branch_id={$this->otherBranch->id}")));
        foreach ([[$this->manager, $this->otherBranch->id], [$this->owner, $foreign->branch_id], [$this->owner, 999999]] as [$user, $branchId]) {
            $this->assertSame(PartnerContract::response('alerts.list.404.not_found'), $list($user, "?branch_id={$branchId}")->assertNotFound()->json());
        }
        // Nobody else's alert can be answered or muted either
        $notFound = PartnerContract::response('alerts.ack.404.not_found');
        $phone = $this->ready($this->manager);
        foreach ([$foreign, $second] as $order) {
            $id = $this->alertOf($order)->id;
            $this->assertSame($notFound, $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/alerts/{$id}/ack")->assertNotFound()->json());
            $this->assertSame($notFound, $this->postJson("/api/v1/staff/alerts/{$id}/mute", ['device_uuid' => $phone->uuid])->assertNotFound()->json());
        }
    }

    public function test_the_lists_etag_holds_through_repeats_and_changes_with_what_it_shows(): void
    {
        $this->ready($this->manager);
        $this->till();
        $order = $this->placed();
        $this->actingAs($this->owner, 'sanctum');
        $etag = fn () => (string) $this->getJson('/api/v1/staff/alerts')->assertOk()->headers->get('ETag');
        $first = $etag();
        $this->assertNotSame('', $first);
        $this->runTo(15);
        $second = $etag();
        $this->assertNotSame($first, $second, 'the phones started: tier 0 to 1');
        $this->runTo(60);
        $this->withHeaders(['If-None-Match' => $second])->getJson('/api/v1/staff/alerts')->assertStatus(304);
        $this->flushHeaders();
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
        $this->actingAs($this->owner, 'sanctum');
        $this->assertNotSame($second, $etag());
    }

    /** An order without a branch belongs to no branch's token: the store-wide list must change with it all the same. */
    public function test_the_etag_of_a_store_wide_list_changes_with_an_alert_without_a_branch(): void
    {
        $this->actingAs($this->owner, 'sanctum');
        foreach (['with branches', 'without any'] as $case) {
            if ($case === 'without any') {
                $store = $this->makeStore('Filialsiz');
                $this->partnerApp(true, $store);
                $this->actingAs($this->makeStaff(UserRole::OWNER, null, $store), 'sanctum');
            } else {
                $store = $this->store;
            }
            $read = function (?string $etag = null) {
                $this->flushHeaders();

                return $this->withHeaders($etag !== null ? ['If-None-Match' => $etag] : [])->getJson('/api/v1/staff/alerts');
            };
            $empty = (string) $read()->assertOk()->assertJsonPath('data.alerts', [])->headers->get('ETag');
            $read($empty)->assertStatus(304);

            $alert = $this->alertOf($order = $this->placed(['store_id' => $store->id, 'branch_id' => null]));
            $this->assertNull($alert?->branch_id);
            $listed = $read($empty);
            $this->assertSame(200, $listed->getStatusCode(), $case);
            $listed->assertJsonPath('data.alerts.0.id', $alert->id);
            $etag = (string) $listed->headers->get('ETag');
            $read($etag)->assertStatus(304);

            app(OrderAlerts::class)->see($alert->id, $this->owner, \App\Domain\Partner\Enums\OrderAlertAckVia::UNKNOWN);
            $order->update(['status' => OrderStatus::CANCELED]);
            app(OrderAlerts::class)->settle($alert->id);
            $read($etag)->assertOk()->assertJsonPath('data.alerts', []);
        }
    }

    public function test_the_centre_lists_the_paid_orders_nobody_has_seen(): void
    {
        $order = $this->paidOnline();
        $source = fn () => app(UnseenPaidOrdersSource::class)->collect(10);
        $this->runTo(299);
        $this->assertSame(['count' => 0, 'items' => []], $source());
        $this->runTo(300);
        $this->assertSame([1, "#{$order->short_code} · Lifecycle Burger"], [$source()['count'], $source()['items'][0]->title]);
        $this->runTo(4000);
        $this->assertSame(1, $source()['count'], 'expired and still unseen');
        $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/staff/alerts/{$this->alertOf($order)->id}/ack")->assertOk()->assertJsonPath('data.state', 'expired');
        $this->assertSame(0, $source()['count'], 'a late answer is an answer');

        $this->start = now();
        $moved = $this->paidOnline();
        $this->runTo(301);
        $this->assertSame(1, $source()['count']);
        Order::withoutEvents(fn () => $moved->update(['status' => OrderStatus::PREPARING]));
        $this->assertSame(0, $source()['count'], 'the kitchen has it');
    }

    // --- helpers --------------------------------------------------------------------------------------------------------

    private function paidOnline(array $over = []): Order
    {
        $order = $this->placed(['payment_method' => 'click'] + $over);
        $this->pay($order);

        return $order->refresh();
    }

    private function pay(Order $order): void
    {
        event(new PaymentPaid(Payment::create(['order_id' => $order->id, 'provider' => 'click', 'amount' => 50000, 'status' => PaymentStatus::PAID, 'paid_at' => now()])));
    }

    private function telegram(Order $order, string $action): \Illuminate\Testing\TestResponse
    {
        $this->withBearer(null);
        $token = Str::random(32);
        TelegramAction::create(['order_id' => $order->id, 'action' => $action, 'token' => $token, 'expires_at' => now()->addHour()]);

        return $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'callback_query' => [
            'id' => 'cb', 'from' => ['id' => (int) $this->manager->telegram_id, 'first_name' => 'Staff'],
            'message' => ['message_id' => 7, 'chat' => ['id' => (int) $this->manager->telegram_id]], 'data' => $token,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'alert-secret']);
    }
}
