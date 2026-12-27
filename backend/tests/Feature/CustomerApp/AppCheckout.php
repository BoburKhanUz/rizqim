<?php

namespace Tests\Feature\CustomerApp;

use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Phase 9, C0-S2: checkout as the two hosts of one client do it. The Mini App's token has no device; the app's token
 * is bound to a customer_mobile device whose install the account has known since a given time.
 */
trait AppCheckout
{
    protected function miniAppToken(User $user): string
    {
        return $user->createToken('miniapp')->plainTextToken;
    }

    protected function appToken(User $user, ?\DateTimeInterface $knownSince = null): string
    {
        $knownSince ??= now()->subDays(30);
        $device = Device::create(['user_id' => $user->id, 'type' => DeviceType::CUSTOMER_MOBILE, 'name' => 'Pixel 8']);
        DeviceAccountLink::create([
            'user_id' => $user->id, 'device_id' => $device->id, 'device_uuid_hash' => hash('sha256', (string) Str::uuid()),
            'first_seen_at' => $knownSince, 'last_seen_at' => now(),
        ]);
        $token = $user->createToken('device-access');
        $token->accessToken->forceFill(['device_id' => $device->id])->save();

        return $token->plainTextToken;
    }

    /**
     * A request with this token and nothing left of the one before.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    protected function with(string $token, string $method, string $uri, array $body = [], array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, '/api/v1' . $uri, $body, ['Authorization' => "Bearer {$token}"] + $headers);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function cart(array $overrides = []): array
    {
        return array_merge([
            'store_id' => $this->store->id,
            'type' => 'pickup',
            'branch_id' => $this->branch->id,
            'payment_method' => 'cash',
            'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 1]],
            'expected_total' => '50000.00',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function place(string $token, ?string $key, array $overrides = []): TestResponse
    {
        return $this->with($token, 'POST', '/orders', $this->cart($overrides), $key === null ? [] : ['Idempotency-Key' => $key]);
    }

    protected function attempt(string $token, string $key): TestResponse
    {
        return $this->with($token, 'GET', "/checkout/attempts/{$key}");
    }
}
