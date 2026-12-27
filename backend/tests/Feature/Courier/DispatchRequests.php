<?php

namespace Tests\Feature\Courier;

use App\Enums\DeviceApp;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Phase 7, K1-S2: requests of the store's staff (/dispatch/*), beside the courier's own of CourierAppFixtures.
 */
trait DispatchRequests
{
    protected function dispatch(User $staff, string $method, string $path, array $body = [], array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken();

        return $this->actingAs($staff->refresh(), 'sanctum')->json($method, "/api/v1/dispatch/{$path}", $body, $headers + ['Idempotency-Key' => (string) Str::uuid()]);
    }

    protected function dispatchAssign(Order $order, User $courier, User $staff): Order
    {
        $this->actingAs($staff, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $courier->id])->assertOk();

        return $order->refresh();
    }

    /** The store works with a kitchen display: somebody there says "ready". */
    protected function kitchenDisplay(): Device
    {
        return Device::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'type' => DeviceType::KDS->value, 'app' => DeviceApp::KDS->value,
            'name' => 'Oshxona', 'platform' => 'android', 'last_seen_at' => now()]);
    }

    /** The customer's code is asked for at the door. */
    protected function codeMode(): void
    {
        config(['courier.confirmation.code_key' => 'test-only']);
        $this->settings(['confirmation' => 'code']);
    }
}
