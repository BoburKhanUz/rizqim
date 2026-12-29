<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Contracts\CourierNotifier;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Courier\Tracking\GeoStore;
use App\Enums\DeviceApp;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\TokenService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ArrayGeo;

/**
 * Phase 7, K1-S1: a store with the courier app on, couriers signed in on phones, and the calls of the app. Every
 * request goes through the real routes with a real device token (a shift and a sync are bound to the token's device).
 */
trait CourierAppFixtures
{
    use HooksFixtures;

    private int $seq = 0;

    /** Where the couriers are: the default suite has no Redis */
    protected ArrayGeo $geo;

    protected function setUpCourierApp(array $settings = []): void
    {
        $this->setUpLifecycleStore();
        $this->app->instance(GeoStore::class, $this->geo = new ArrayGeo());
        $this->courierApp(true);
        // Signed in with their phone: a customer who can read a delivery code (ConfirmationMode)
        $this->customer->forceFill(['phone_verified_at' => now()])->save();
        $this->branch->update(['address' => 'Chilonzor 9', 'phone' => '+998712000001']);
        if ($settings !== []) {
            $this->settings($settings);
        }
    }

    protected function settings(array $settings): void
    {
        $row = CourierSettings::forStore($this->store->id);
        $row->fill($settings)->save();
    }

    /** @return array{device: Device, token: string, user: User} */
    protected function phone(User $user, string $version = '1.0.0+1'): array
    {
        $device = Device::create(['user_id' => $user->id, 'store_id' => $user->store_id, 'branch_id' => $user->branch_id, 'type' => DeviceType::COURIER->value,
            'app' => DeviceApp::COURIER->value, 'name' => 'Phone', 'platform' => 'android', 'app_version' => $version, 'last_seen_at' => now()])->refresh();

        return ['device' => $device, 'user' => $user, 'token' => app(TokenService::class)->createDeviceToken($user, $device, TokenService::ACCESS_TOKEN_NAME, ['*'], now()->addDays(30))->plainTextToken];
    }

    protected function api(array $phone, string $method, string $path, array $body = [], array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($phone['token'])->json($method, "/api/v1/courier/{$path}", $body, $headers + ['Idempotency-Key' => (string) Str::uuid()]);
    }

    protected function startShift(array $phone, array $body = []): TestResponse
    {
        return $this->api($phone, 'POST', 'shift/start', $body + ['device_uuid' => $phone['device']->uuid, 'notifications_enabled' => true]);
    }

    protected function shiftOf(User $user): ?CourierShift
    {
        return CourierShift::query()->where('courier_id', $user->id)->orderByDesc('id')->first();
    }

    protected function deliveryOf(Order $order): ?Delivery
    {
        return Delivery::query()->where('order_id', $order->id)->first();
    }

    /** An order handed to $courier by the manager, and its delivery. */
    protected function assigned(?User $courier = null, array $attributes = [], OrderStatus $from = OrderStatus::READY): Delivery
    {
        $order = $this->deliveryOrder($from, $attributes);
        $this->assign($order, $courier ?? $this->courier);

        return $this->deliveryOf($order) ?? $this->fail('The assignment made no delivery');
    }

    /** An op of POST /courier/sync. $at: when the courier pressed, by the phone's clock (now when null). */
    protected function op(string $type, Delivery|string $delivery, array $payload = [], ?Carbon $at = null, bool $offline = false, array $more = []): array
    {
        return $more + [
            'op_id' => (string) Str::uuid7(),
            'seq' => ++$this->seq,
            'type' => $type,
            'delivery_uuid' => $delivery instanceof Delivery ? $delivery->uuid : $delivery,
            'occurred_at' => ($at ?? now())->copy()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'offline' => $offline,
            'payload' => $payload + ($type === 'delivered' ? ['cash_collected' => true] : []),
        ];
    }

    protected function sync(array $phone, array $ops, ?Carbon $sentAt = null): TestResponse
    {
        return $this->api($phone, 'POST', 'sync', [
            'device_uuid' => $phone['device']->uuid,
            'sent_at' => ($sentAt ?? now())->copy()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'ops' => $ops,
        ]);
    }

    /** One op, its result; the answer must be the 200 of a well-formed batch. */
    protected function act(array $phone, string $type, Delivery|string $delivery, array $payload = [], ?Carbon $at = null, bool $offline = false): array
    {
        return $this->sync($phone, [$this->op($type, $delivery, $payload, $at, $offline)])->assertOk()->json('data.results.0');
    }

    /** Moves the delivery of $phone's courier on to $state with real ops, waiting where the rules ask for it. */
    protected function bring(array $phone, Delivery $delivery, string $state): Delivery
    {
        if ($state === 'offered') {
            return $delivery->refresh();
        }
        $this->api($phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();
        foreach (['picked_up' => ['picked_up'], 'at_customer' => ['picked_up', 'arrived'], 'failed' => ['picked_up', 'arrived', 'failed'], 'returned' => ['picked_up', 'arrived', 'failed', 'returned']][$state] ?? [] as $op) {
            $this->travel(['failed' => 601, 'returned' => 1201][$op] ?? 5)->seconds();
            $result = $this->act($phone, $op, $delivery, $op === 'failed' ? ['reason' => 'absent'] : []);
            $this->assertSame('applied', $result['status'], $op . ': ' . json_encode($result));
        }

        return $delivery->refresh();
    }

    /**
     * Binds a CourierNotifier that only writes down what it is told: "event:delivery or courier[:who]".
     *
     * @return \ArrayObject<int, string>
     */
    protected function notifier(): \ArrayObject
    {
        $told = new \ArrayObject();
        $this->app->instance(CourierNotifier::class, new class($told) implements CourierNotifier
        {
            /** @param \ArrayObject<int, string> $told */
            public function __construct(private \ArrayObject $told) {}

            public function offered(Delivery $delivery, bool $reminder = false): void { $this->told[] = "offered:{$delivery->id}:{$delivery->courier_id}"; }

            public function assigned(Delivery $delivery): void { $this->told[] = "assigned:{$delivery->id}:{$delivery->courier_id}"; }

            public function released(Delivery $delivery, User $from): void { $this->told[] = "released:{$delivery->id}:{$from->id}"; }

            public function canceled(Delivery $delivery): void { $this->told[] = "canceled:{$delivery->id}:{$delivery->courier_id}"; }

            public function reassigned(Delivery $delivery, User $from): void { $this->told[] = "reassigned:{$delivery->id}:{$from->id}"; }

            public function shiftEnded(CourierShift $shift): void { $this->told[] = "shiftEnded:{$shift->courier_id}:{$shift->end_reason?->value}"; }

            public function sessionRevoked(User $courier): void { $this->told[] = "sessionRevoked:{$courier->id}"; }

            public function locationLost(CourierShift $shift): void { $this->told[] = "locationLost:{$shift->courier_id}"; }

            public function courierSilent(CourierShift $shift): void { $this->told[] = "courierSilent:{$shift->courier_id}"; }

            public function deliveryFailed(Delivery $delivery): void { $this->told[] = "deliveryFailed:{$delivery->id}"; }

            public function syncIssue(CourierSyncIssue $issue): void { $this->told[] = "syncIssue:{$issue->delivery_id}:{$issue->reason->value}"; }

            public function needsReassign(CourierShift $shift): void { $this->told[] = "needsReassign:{$shift->courier_id}"; }

            public function shiftOverHours(CourierShift $shift): void { $this->told[] = "shiftOverHours:{$shift->courier_id}"; }

            public function offersExhausted(Delivery $delivery): void { $this->told[] = "offersExhausted:{$delivery->id}"; }
        });

        return $told;
    }

    /** @return list<string> "reason:type" of the open issues of the delivery */
    protected function issues(Delivery $delivery): array
    {
        return CourierSyncIssue::query()->where('delivery_id', $delivery->id)->open()->orderBy('id')->get()
            ->map(fn (CourierSyncIssue $issue) => $issue->reason->value . ':' . $issue->type->value)->all();
    }

    /** @return list<string> the journal of the delivery */
    protected function events(Delivery $delivery): array
    {
        return DeliveryEvent::query()->where('delivery_id', $delivery->id)->orderBy('id')->get()->map(fn (DeliveryEvent $e) => $e->type->value)->all();
    }
}
