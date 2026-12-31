<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Enums\BranchPauseReason;
use App\Domain\Partner\Enums\OrderAlertAckReason;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Domain\Partner\Enums\OrderAlertChannel;
use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\BranchPause;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Partner\Models\PartnerAlertSettings;
use App\Enums\BranchStatus;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Features\Features;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Feature\OrderLifecycleFixtures;

/**
 * Phase 8, H0: a store with its staff and orders (OrderLifecycleFixtures), the partner_app flag, alerts and phones.
 */
trait PartnerFixtures
{
    use OrderLifecycleFixtures;

    protected function partnerApp(bool $on, ?Store $store = null): void
    {
        $feature = Feature::for($store ?? $this->store);
        $on ? $feature->activate(Features::PARTNER_APP) : $feature->deactivate(Features::PARTNER_APP);
    }

    protected function alert(array $over = [], ?Order $order = null): OrderAlert
    {
        $order ??= $this->makeOrder(OrderStatus::NEW);
        // acked() may have read the clock a second before this: an alert never starts after it closed (order_alerts_times_check)
        $started = min(now(), $over['closed_at'] ?? now());

        return OrderAlert::create($over + [
            'store_id' => $order->store_id, 'branch_id' => $order->branch_id, 'order_id' => $order->id, 'kind' => OrderAlertKind::ACCEPT,
            'state' => OrderAlertState::RINGING, 'started_at' => $started, 'phone_ring_at' => now(), 'ring_until' => now()->addMinutes(10), 'next_ring_at' => now(),
        ])->refresh();
    }

    /** The attributes of an alert that was answered (kind accept). */
    protected function acked(array $over = []): array
    {
        return $over + [
            'state' => OrderAlertState::ACKED, 'next_ring_at' => null, 'closed_at' => now(), 'acked_at' => now(), 'acked_by' => $this->manager->id,
            'ack_via' => OrderAlertAckVia::PARTNER_APP, 'ack_reason' => OrderAlertAckReason::ACCEPTED,
        ];
    }

    protected function phone(User $user, DeviceType $type = DeviceType::PARTNER_MOBILE, ?string $token = 'fcm-test'): Device
    {
        return Device::create([
            'user_id' => $user->id, 'store_id' => $user->store_id, 'type' => $type, 'name' => 'Telefon', 'platform' => 'android',
            'push_token' => $token !== null ? "{$token}-{$type->value}-{$user->id}" : null,
        ])->refresh();
    }

    protected function ring(OrderAlert $alert, Device $phone, array $over = []): OrderAlertDelivery
    {
        return OrderAlertDelivery::create($over + [
            'store_id' => $alert->store_id, 'alert_id' => $alert->id, 'user_id' => $phone->user_id, 'device_id' => $phone->id,
            'channel' => OrderAlertChannel::PUSH, 'tier' => 1, 'seq' => 1, 'sent_at' => now(),
        ])->refresh();
    }

    /** H2: an open pause of a branch, which says `temporarily_closed` meanwhile. $over ended_at and end_reason: one that is over. */
    protected function pauseOf(Branch $branch, array $over = []): BranchPause
    {
        if (!isset($over['ended_at'])) {
            $branch->forceFill(['status' => BranchStatus::TEMPORARILY_CLOSED])->save();
        }

        return BranchPause::create($over + [
            'store_id' => $branch->store_id, 'branch_id' => $branch->id, 'started_at' => now(), 'until' => now()->addMinutes(30), 'reason' => BranchPauseReason::MINUTES,
            'created_by' => $this->owner->id, 'previous_status' => BranchStatus::ACTIVE,
        ])->refresh();
    }

    /** H2: a branch's SMS settings with these confirmed numbers, in places 1 and 2. */
    protected function smsPhones(Branch $branch, string ...$phones): PartnerAlertSettings
    {
        $rows = array_map(fn (int $i, string $phone) => ['n' => $i + 1, 'phone' => $phone, 'verified_at' => now()->toIso8601String()], array_keys($phones), $phones);

        return PartnerAlertSettings::create(['store_id' => $branch->store_id, 'branch_id' => $branch->id, 'sms_extra_phones' => $rows])->refresh();
    }

    /**
     * $write is refused by the database with $sqlState; the failed statement is rolled back to a savepoint so the
     * test's transaction goes on.
     */
    protected function assertRefused(string $sqlState, \Closure $write, string $what = ''): void
    {
        try {
            DB::transaction(fn () => $write());
        } catch (QueryException $e) {
            $this->assertSame($sqlState, (string) $e->getCode(), $what . ': ' . $e->getMessage());

            return;
        }
        $this->fail("The database accepted what it must refuse ({$sqlState}): {$what}");
    }
}
