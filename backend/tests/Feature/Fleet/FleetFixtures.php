<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Enums\FleetOffer;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Domain\Fleet\Models\FleetShift;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Courier\CourierAppFixtures;

/** Two stores (one with the courier app, one without), a RIZQIM courier signed in on a phone, and orders RIZQIM brings. */
trait FleetFixtures
{
    use CourierAppFixtures;

    protected Store $other;

    protected Branch $elsewhere;

    protected User $otherOwner;

    protected User $rizqim;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    protected array $rizqimPhone;

    private int $people = 0;

    protected function setUpFleet(): void
    {
        $this->setUpCourierApp();
        config(['fleet.enabled' => true]);
        $this->other = $this->makeStore("Boshqa do'kon");
        $this->elsewhere = $this->makeBranch($this->other, 'Boshqa filial');
        $this->otherOwner = $this->makeStaff(UserRole::OWNER, null, $this->other);
        $this->rizqim = $this->fleetCourier();
        $this->rizqimPhone = $this->phone($this->rizqim);
    }

    protected function fleetCourier(bool $approved = true, ?string $phone = null): User
    {
        $courier = app(FleetCouriers::class)->register('Sardor Aliyev', $phone ?? '+99893' . str_pad((string) (1000000 + ++$this->people), 7, '0', STR_PAD_LEFT), '1');
        if ($approved) {
            app(FleetCouriers::class)->approve($courier, null);
        }

        return $courier->refresh();
    }

    /** A paid order RIZQIM brings; of the store without the courier app when $elsewhere. */
    protected function rizqimOrder(OrderStatus $status = OrderStatus::PREPARING, bool $elsewhere = false, array $attributes = []): Order
    {
        $order = $this->deliveryOrder($status, $attributes + ['payment_method' => 'click', 'payment_status' => 'paid', 'notes' => "Qo'ng'iroq qilmang"]
            + ($elsewhere ? ['store_id' => $this->other->id, 'branch_id' => $this->elsewhere->id] : []));
        $order->forceFill(['delivery_by' => FleetAssignments::BY_RIZQIM])->save();

        return $order->refresh();
    }

    /** The courier's own routes. */
    protected function fleet(array $phone, string $method, string $path, array $body = [], array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($phone['token'])->json($method, "/api/v1/fleet/courier/{$path}", $body, $headers + ['Idempotency-Key' => (string) Str::uuid()]);
    }

    protected function work(?array $phone = null, array $body = []): TestResponse
    {
        $phone ??= $this->rizqimPhone;

        return $this->fleet($phone, 'POST', 'shift/start', $body + ['device_uuid' => $phone['device']->uuid, 'notifications_enabled' => true]);
    }

    protected function fleetSync(array $phone, array $ops): TestResponse
    {
        return $this->fleet($phone, 'POST', 'sync', ['device_uuid' => $phone['device']->uuid, 'sent_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'), 'ops' => $ops]);
    }

    /** One op and its result. */
    protected function did(array $phone, string $type, Delivery $delivery, array $payload = [], bool $offline = false): array
    {
        return $this->fleetSync($phone, [$this->op($type, $delivery, $payload, null, $offline)])->assertOk()->json('data.results.0');
    }

    protected function offer(Order $order, ?User $courier = null, int $seconds = 40): FleetOffer
    {
        return app(FleetAssignments::class)->offer($order, $courier ?? $this->rizqim, $seconds);
    }

    /** An order offered to the courier of $phone, who is on shift, and accepted. */
    protected function taken(?Order $order = null, ?array $phone = null): Delivery
    {
        $phone ??= $this->rizqimPhone;
        $this->work($phone)->assertOk();
        $order ??= $this->rizqimOrder();
        $this->assertSame(FleetOffer::OFFERED, $this->offer($order, $phone['user']));
        $delivery = $this->deliveryOf($order) ?? $this->fail('no delivery');
        $this->fleet($phone, 'POST', "deliveries/{$delivery->uuid}/accept")->assertOk();

        return $delivery->refresh();
    }

    /** $delivery brought on by its courier's ops, waiting where the rules ask for it. */
    protected function carried(Delivery $delivery, string $state, ?array $phone = null): Delivery
    {
        foreach (['picked_up' => ['picked_up'], 'at_customer' => ['picked_up', 'arrived'], 'delivered' => ['picked_up', 'arrived', 'delivered'],
            'failed' => ['picked_up', 'arrived', 'failed'], 'returned' => ['picked_up', 'arrived', 'failed', 'returned']][$state] as $op) {
            $this->travel(['failed' => 601, 'returned' => 1201][$op] ?? 5)->seconds();
            $result = $this->did($phone ?? $this->rizqimPhone, $op, $delivery, $op === 'failed' ? ['reason' => 'absent'] : []);
            $this->assertSame('applied', $result['status'], $op . ': ' . json_encode($result));
        }

        return $delivery->refresh();
    }

    /** @return list<string> the states of the delivery's rows in fleet_assignments, oldest first */
    protected function mirrored(Delivery $delivery): array
    {
        return FleetAssignment::query()->where('delivery_uuid', $delivery->uuid)->orderBy('id')->get()->map(fn (FleetAssignment $row) => $row->state->value)->all();
    }

    protected function fleetShift(?User $courier = null): ?FleetShift
    {
        return FleetShift::query()->where('courier_id', ($courier ?? $this->rizqim)->id)->orderByDesc('id')->first();
    }
}
