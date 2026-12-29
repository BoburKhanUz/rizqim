<?php

namespace Tests\Feature\Partner;

use App\Domain\ClientErrors\ClientErrorApp;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\DeviceApp;
use App\Enums\DeviceType;
use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Events\OrderCreated;
use App\Features\Features;
use App\Jobs\SendPushNotification;
use App\Models\ClientErrorGroup;
use App\Models\Device;
use App\Services\Admin\Attention\AttentionSource;
use App\Services\Admin\Orders\Attention\UnseenPaidOrdersSource;
use App\Services\Notifications\NotificationMessage;
use App\Services\Notifications\NotificationRouter;
use App\Services\Push\OrderPushMessages;
use App\Services\Push\PushContent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\Feature\PushFixtures;
use Tests\TestCase;

/**
 * Phase 8, H0-S0 (docs/PHASE8_PLAN.md 3, 6.1): what the wave adds to shared code: the flag, the message type, the apps, the
 * device types of a message, the centre's source, the queue and the schedule; and that a store without the flag (every
 * store today) gets exactly the messages it got. The alarm itself: AlertEngineTest, AlertAnswerTest.
 */
class HooksTest extends TestCase
{
    use PartnerFixtures;
    use PushFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    public function test_the_flag_is_off_for_every_store_and_kept_out_of_the_clients_features(): void
    {
        $this->assertSame('partner_app', Features::PARTNER_APP);
        $this->assertFalse(\Laravel\Pennant\Feature::for($this->store)->active(Features::PARTNER_APP));
        $this->assertFalse(Features::FLAGS[Features::PARTNER_APP]['default']);
        $this->assertFalse(Features::FLAGS[Features::PARTNER_APP]['client']);
    }

    public function test_the_order_alert_is_a_push_to_the_partner_app_that_nobody_can_switch_off(): void
    {
        $type = NotificationType::ORDER_ALERT;
        $this->assertSame('order_alert', $type->value);
        $this->assertSame([NotificationChannel::PUSH], $type->channels());
        $this->assertSame([DeviceType::PARTNER_MOBILE], $type->deviceTypes());
        $this->assertTrue($type->defaultEnabled(NotificationChannel::PUSH));
        $this->assertNotSame('', $type->label() . $type->description());
        // Its settings are the subscriptions: it is in nobody's list of preferences, and cannot be put there
        foreach (UserRole::cases() as $role) {
            $this->assertNotContains($type, NotificationType::forRole($role), $role->value);
        }
        $shown = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/me/notification-preferences')->assertOk()->json('data.preferences');
        $this->assertSame(['order_updates', 'staff_new_order', 'courier_tasks', 'pos_alerts'], array_column($shown, 'type'));
        $this->putJson('/api/v1/me/notification-preferences', ['preferences' => ['order_alert' => ['push' => false]]])->assertStatus(422);
    }

    public function test_the_partner_app_is_a_personal_install_and_never_a_terminal(): void
    {
        $this->assertSame('partner', DeviceApp::PARTNER->value);
        $this->assertSame(DeviceType::PARTNER_MOBILE, DeviceApp::PARTNER->deviceType());
        $this->assertFalse(DeviceApp::PARTNER->deviceType()->isTerminal());

        $code = $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/v1/owner/devices/pairing-codes', ['type' => 'pos', 'branch_id' => $this->branch->id])->assertCreated()->json('data.code');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/devices/pair', ['code' => $code, 'app' => 'partner', 'name' => 'Till'])->assertCreated();
        $device = Device::query()->latest('id')->firstOrFail();
        $this->assertSame([DeviceType::POS, null], [$device->type, $device->app]);
    }

    public function test_the_partner_app_reports_its_errors_through_the_user_endpoint_only(): void
    {
        $app = ClientErrorApp::PARTNER_MOBILE;
        $this->assertSame('partner_mobile', $app->value);
        $this->assertNotSame('', $app->label());
        $this->assertContains($app, ClientErrorApp::web());
        $this->assertNotContains($app, ClientErrorApp::pos());

        $report = ['app' => 'partner_mobile', 'type' => 'StateError', 'message' => 'Jurnal ochilmadi', 'release' => '1.0.0+1', 'platform' => 'android 14'];
        $this->actingAs($this->manager, 'sanctum')->postJson('/api/v1/client-errors', ['reports' => [$report]])
            ->assertStatus(202)->assertJsonPath('data.accepted', 1);
        $this->assertSame('partner_mobile', ClientErrorGroup::query()->sole()->app);
    }

    public function test_a_message_may_name_the_device_types_it_goes_to_and_without_them_goes_where_it_went(): void
    {
        $this->setUpPush();
        Bus::fake();
        $devices = [];
        foreach ([DeviceType::PARTNER_MOBILE, DeviceType::COURIER, DeviceType::WEB, DeviceType::CUSTOMER_MOBILE] as $type) {
            $devices[$type->value] = $this->phone($this->manager, $type)->id;
        }
        $sent = function (?array $types) {
            $before = Bus::dispatched(SendPushNotification::class)->count();
            $used = app(NotificationRouter::class)->send($this->manager, new NotificationMessage(NotificationType::STAFF_NEW_ORDER, push: new PushContent('Salom', 'Matn'), deviceTypes: $types));

            return [Bus::dispatched(SendPushNotification::class)->slice($before)->map(fn (SendPushNotification $job) => $job->deviceId)->sort()->values()->all(), $used];
        };
        $ids = fn (string ...$types) => collect($types)->map(fn (string $type) => $devices[$type])->sort()->values()->all();

        $this->assertNull((new NotificationMessage(NotificationType::STAFF_NEW_ORDER))->deviceTypes);
        $this->assertSame([$ids('partner_mobile', 'courier', 'web'), [NotificationChannel::PUSH]], $sent(null), 'as before');
        $this->assertSame([$ids('web'), [NotificationChannel::PUSH]], $sent([DeviceType::WEB]));
        // Only narrower than the type's own list, never wider; an empty list is nobody, not everybody
        $this->assertSame([$ids('web'), [NotificationChannel::PUSH]], $sent([DeviceType::WEB, DeviceType::CUSTOMER_MOBILE]));
        $this->assertSame([[], []], $sent([DeviceType::CUSTOMER_MOBILE]));
        $this->assertSame([[], []], $sent([]));
    }

    /**
     * Plan 3: with the flag off today's `staff_new_order` push is the same byte for byte, to the same phones, and no
     * alert is written. With it on, a person whom the alarm rings on a phone gets it in the browser only; everyone else
     * as before.
     */
    public function test_a_new_order_sends_the_same_push_to_the_same_phones_unless_the_alarm_rings_there(): void
    {
        $this->setUpPush();
        $this->fakeFirebase();
        $partner = $this->phone($this->manager, DeviceType::PARTNER_MOBILE, 'a');
        $partner->forceFill(['alert_ready_at' => now()])->save();
        $web = $this->phone($this->manager, DeviceType::WEB, 'b');
        $courier = $this->phone($this->manager, DeviceType::COURIER, 'c');
        $this->phone($this->owner, DeviceType::PARTNER_MOBILE, 'd');
        $second = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $secondWeb = $this->phone($second, DeviceType::WEB, 'e');
        $secondCourier = $this->phone($second, DeviceType::COURIER, 'f');
        $this->phone($second, DeviceType::PARTNER_MOBILE, null); // no token: no alarm there either

        $newOrder = function (array $expected): void {
            Bus::fake([SendPushNotification::class]);
            $order = $this->makeOrder(OrderStatus::NEW);
            event(new OrderCreated($order));

            $jobs = Bus::dispatched(SendPushNotification::class);
            $this->assertEqualsCanonicalizing(array_map(fn (Device $device) => $device->id, $expected), $jobs->map(fn (SendPushNotification $job) => $job->deviceId)->all());
            $content = serialize(app(OrderPushMessages::class)->forNewOrder($order->refresh()));
            foreach ($jobs as $job) {
                $this->assertSame($content, serialize($job->content));
                $this->assertSame([
                    'title' => 'Yangi buyurtma',
                    'type' => 'staff_new_order',
                    'queue' => null,
                ], ['title' => $job->content->title, 'type' => $job->content->data['type'], 'queue' => $job->queue]);
            }
        };
        $everyone = [$partner, $web, $courier, $secondWeb, $secondCourier];
        $newOrder($everyone);
        $this->assertSame(0, OrderAlert::query()->count());

        $this->partnerApp(true);
        $newOrder([$web, $secondWeb, $secondCourier]);
        $this->assertSame(1, OrderAlert::query()->count());

        $this->partnerApp(false);
        $newOrder($everyone);
        $this->assertSame(1, OrderAlert::query()->count());
    }

    /**
     * Plan 3: today's push is replaced for those only whom the alarm really rings for this order; nobody ends with
     * neither.
     */
    public function test_whoever_the_alarm_does_not_ring_keeps_todays_push(): void
    {
        $this->setUpPush();
        $this->fakeFirebase();
        $this->partnerApp(true);
        $phone = $this->phone($this->manager, DeviceType::PARTNER_MOBILE, 'a');
        $pushed = function (array $over = []): bool {
            Bus::fake([SendPushNotification::class]);
            event(new OrderCreated($this->makeOrder(OrderStatus::NEW, $over)));

            return Bus::dispatched(SendPushNotification::class)->isNotEmpty();
        };
        $this->assertTrue($pushed(), 'nobody ever heard the alarm on this phone');
        $phone->forceFill(['alert_ready_at' => now()])->save();
        $this->assertFalse($pushed(), 'the alarm rings there');
        $phone->forceFill(['alert_blocked_at' => now()])->save();
        $this->assertTrue($pushed(), 'its channel is switched off');
        $phone->forceFill(['alert_blocked_at' => null])->save();

        $row = OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->manager->id, 'mode' => 'off']);
        $this->assertTrue($pushed(), 'off');
        $row->update(['mode' => 'escalation']);
        $this->assertTrue($pushed(), 'on escalation: nothing rings for the first 90 seconds');
        $row->update(['mode' => 'ring', 'away_until' => now()->addHour()]);
        $this->assertTrue($pushed(), 'not at work');
        $row->update(['away_until' => null]);
        $this->assertFalse($pushed());
        $branch = OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->manager->id, 'branch_id' => $this->branch->id, 'mode' => 'off']);
        $this->assertTrue($pushed(), 'off for this branch');
        $branch->delete();

        $this->assertFalse($pushed(['payment_method' => 'click']), 'not paid yet: not the store\'s order, nobody hears of it');
        $this->assertFalse($pushed());
        // May not act on orders (the owner took it from the managers): the alarm leaves them out
        \App\Models\RolePermissionOverride::create(['store_id' => $this->store->id, 'role' => UserRole::MANAGER->value, 'permission' => \App\Enums\Permission::ORDERS_MANAGE->value, 'allowed' => false]);
        app()->forgetInstance(\App\Services\Auth\PermissionService::class);
        $this->assertTrue($pushed(), 'no permission');
    }

    /** Laravel finds the listeners in the order the disk lists the files, another one on every machine. */
    public function test_the_push_knows_of_the_alarm_whatever_the_order_of_the_listeners(): void
    {
        $this->setUpPush();
        $this->fakeFirebase();
        $this->partnerApp(true);
        $this->phone($this->manager, DeviceType::PARTNER_MOBILE, 'a')->forceFill(['alert_ready_at' => now()])->save();
        foreach (['as found', 'the other way round'] as $which) {
            Bus::fake([SendPushNotification::class]);
            event(new OrderCreated($order = $this->makeOrder(OrderStatus::NEW)));
            Bus::assertNotDispatched(SendPushNotification::class);
            $this->assertSame(1, OrderAlert::query()->where('order_id', $order->id)->count(), $which);

            $listeners = app('events')->getRawListeners()[OrderCreated::class];
            app('events')->forget(OrderCreated::class);
            foreach (array_reverse($listeners) as $listener) {
                app('events')->listen(OrderCreated::class, $listener);
            }
        }
    }

    /** The alarm's tables cannot be read, or the alert could not be opened: today's push goes out. */
    public function test_a_broken_alarm_leaves_todays_push(): void
    {
        $this->setUpPush();
        $this->fakeFirebase();
        $this->partnerApp(true);
        $this->phone($this->manager, DeviceType::PARTNER_MOBILE, 'a')->forceFill(['alert_ready_at' => now()])->save();
        $this->mock(\App\Domain\Partner\Alerts\AlertAudience::class)->shouldReceive('staff')->andThrow(new \RuntimeException('gone'));
        Bus::fake([SendPushNotification::class]);
        event(new OrderCreated($this->makeOrder(OrderStatus::NEW)));
        Bus::assertDispatchedTimes(SendPushNotification::class, 1);
    }

    /**
     * The proof that nothing changes for a store without the flag: an order placed, paid and moved to its end asks the
     * alarm's tables nothing, writes nothing there and queues none of its jobs.
     */
    public function test_without_the_flag_an_orders_life_never_touches_the_alarm(): void
    {
        $this->partnerApp(true, $this->makeStore('Another store')); // the flag is a store's own
        $queries = [];
        \Illuminate\Support\Facades\DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        $order = $this->checkout($this->customer, 1, 'cash', 'pickup');
        foreach (['accepted', 'preparing', 'ready'] as $status) {
            $this->setStatus($order, $this->manager, $status)->assertOk();
        }
        $canceled = $this->checkout($this->customer, 1, 'cash', 'pickup');
        $this->setStatus($canceled, $this->manager, 'rejected')->assertOk();
        $this->assertNotSame([], $queries);
        $this->assertSame([], array_values(preg_grep('/order_alert/', $queries)));
        $this->assertSame(0, OrderAlert::query()->count());
    }

    public function test_the_centre_has_the_source_of_unseen_paid_orders(): void
    {
        $sources = array_map(fn (AttentionSource $source) => $source::class, iterator_to_array(app()->tagged(AttentionSource::TAG)));
        $this->assertContains(UnseenPaidOrdersSource::class, $sources);
        $this->assertSame(['count' => 0, 'items' => []], app(UnseenPaidOrdersSource::class)->collect(10));
    }

    public function test_the_alarm_jobs_go_to_the_default_queue_unless_the_setting_names_another(): void
    {
        $load = function (?string $value): string {
            $before = [$_ENV['PARTNER_ALERTS_QUEUE'] ?? null, $_SERVER['PARTNER_ALERTS_QUEUE'] ?? null];
            unset($_ENV['PARTNER_ALERTS_QUEUE'], $_SERVER['PARTNER_ALERTS_QUEUE']);
            if ($value !== null) {
                $_ENV['PARTNER_ALERTS_QUEUE'] = $_SERVER['PARTNER_ALERTS_QUEUE'] = $value;
            }
            try {
                return (require config_path('partner.php'))['alerts']['queue'];
            } finally {
                unset($_ENV['PARTNER_ALERTS_QUEUE'], $_SERVER['PARTNER_ALERTS_QUEUE']);
                if ($before[0] !== null) {
                    $_ENV['PARTNER_ALERTS_QUEUE'] = $before[0];
                }
                if ($before[1] !== null) {
                    $_SERVER['PARTNER_ALERTS_QUEUE'] = $before[1];
                }
            }
        };
        $this->assertSame('default', $load(null));
        $this->assertSame('default', $load(''));
        $this->assertSame('default', $load('  '));
        $this->assertSame('alerts', $load('alerts'));

        // The worker of the compose file reads `alerts` first, and everything it read before
        $compose = (string) file_get_contents(base_path('../docker-compose.yml'));
        $this->assertStringContainsString('"--queue=alerts,default,broadcasts"', $compose);
        $this->assertStringContainsString('PARTNER_ALERTS_QUEUE=default', (string) file_get_contents(base_path('.env.example')));
    }

    public function test_the_numbers_of_the_plan(): void
    {
        $alerts = config('partner.alerts');
        $this->assertSame([30, 90, 180, 300, 600], [$alerts['repeat_s'], $alerts['escalate_after_s'], $alerts['sms_after_s'], $alerts['center_after_s'], $alerts['expire_after_s']]);
        $this->assertSame([15, 180, 30], [$alerts['pos_first_delay_s'], $alerts['pos_seen_within_s'], $alerts['no_ready_phone_sms_after_s']]);
        $this->assertSame([30, 60, 120], [$alerts['ring_ttl_s'], $alerts['stop_ttl_s'], $alerts['sms']['ttl_s']]);
        $this->assertSame([20, 200, 3], [$alerts['sms']['store_daily_limit'], $alerts['sms']['platform_hourly_limit'], $alerts['sms']['max_recipients']]);
        $this->assertSame([15, 6, 50, 7], [$alerts['test']['delay_s'], $alerts['test']['per_hour'], $alerts['receipts']['max_items'], $alerts['away']['max_days']]);
        $this->assertSame([30, 180, true], [$alerts['retention']['deliveries_days'], $alerts['retention']['alerts_days'], $alerts['ring_linked_accounts']]);
        // H2
        $this->assertSame([180, 2, 10, 60], [config('partner.pause.retention_days'), config('partner.sms_phones.max'), config('partner.sms_phones.codes_per_store_daily'), config('partner.today.cache_s')]);
    }

    public function test_the_sweep_runs_every_minute_and_the_prune_every_night(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy(fn ($event) => trim((string) preg_replace('/^.*artisan(\'|")?\s+/', '', (string) $event->command)));
        $this->assertSame('* * * * *', $events['alerts:sweep']->expression);
        $this->assertSame('27 3 * * *', $events['alerts:prune']->expression);
        $this->assertTrue($events['alerts:sweep']->withoutOverlapping);
        $this->artisan('alerts:sweep')->assertSuccessful();
        // H2
        $this->assertSame('* * * * *', $events['branches:end-pauses']->expression);
        $this->assertTrue($events['branches:end-pauses']->withoutOverlapping);
        $this->artisan('branches:end-pauses')->assertSuccessful();
    }
}
