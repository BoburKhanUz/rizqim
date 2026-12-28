<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\Alerts\Jobs\SendAlertTest;
use App\Domain\Partner\Enums\OrderAlertChannel;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.5, 4.7): what a person does with their own phone: tests the alarm, says it was heard,
 * mutes one alert, reports what arrived.
 */
class AlertPhones
{
    public function __construct(private readonly OrderAlerts $alerts) {}

    /** An active phone of the person's with the partner app; null: not theirs (403 device_mismatch). */
    public function own(User $user, string $uuid): ?Device
    {
        return Device::query()->active()->where('uuid', $uuid)->where('user_id', $user->id)->where('type', DeviceType::PARTNER_MOBILE->value)->first();
    }

    /**
     * A test alarm to every phone of the person's that a push can reach.
     *
     * @return array{0: CarbonInterface, 1: int} when, on how many phones
     */
    public function test(User $user): array
    {
        $at = now()->startOfSecond()->addSeconds((int) config('partner.alerts.test.delay_s'));
        $phones = AlertAudience::phones()->where('user_id', $user->id)->orderBy('id')->pluck('id');
        foreach ($phones as $id) {
            if (!$this->alerts->dispatch((new SendAlertTest((int) $id, (int) $user->id))->delay($at))) {
                break; // the queue is gone: it is asked once, not once per phone
            }
        }

        return [$at, $phones->count()];
    }

    /** "Eshitdim": the alarm rings here, whatever was reported before. */
    public function confirm(Device $phone): CarbonInterface
    {
        $now = now()->startOfSecond();
        $phone->forceFill(['alert_ready_at' => $now, 'alert_blocked_at' => null])->save();

        return $now;
    }

    /** No more rings of this alert on this phone; on a closed one there is nothing to do. */
    public function mute(OrderAlert $alert, Device $phone, User $user): void
    {
        DB::transaction(function () use ($alert, $phone, $user) {
            $alert = OrderAlert::query()->whereKey($alert->id)->sharedLock()->first();
            if ($alert === null || !$alert->state->isOpen()) {
                return;
            }
            $muted = OrderAlertDelivery::query()->createOrFirst(
                ['alert_id' => $alert->id, 'device_id' => $phone->id, 'seq' => OrderAlertDelivery::MUTE_SEQ],
                [
                    'store_id' => $alert->store_id, 'user_id' => $user->id, 'channel' => OrderAlertChannel::PUSH, 'tier' => $alert->tier,
                    'muted_at' => now(), 'created_at' => now(),
                ],
            );
            if ($muted->wasRecentlyCreated) {
                $this->alerts->soundChanged($alert); // `ring` of this phone's list
            }
        });
    }

    /**
     * What the phone got. Only a ring this phone was really sent, in the caller's store (RLS: a linked account's phone
     * reports nothing, 5.3); the first report of a ring stays.
     *
     * @param  list<array{alert_id: int|string, seq: int|string, received_at: string, clock: string, shown: bool, priority: string, dnd: bool}>  $items
     */
    public function receipts(User $user, Device $phone, bool $channelEnabled, array $items): void
    {
        // The first time it was found blocked stays: how long it has been so
        if ($channelEnabled !== ($phone->alert_blocked_at === null)) {
            $phone->forceFill(['alert_blocked_at' => $channelEnabled ? null : now()->startOfSecond()])->save();
        }
        foreach ($items as $item) {
            OrderAlertDelivery::query()->rings()->sent()
                ->where('store_id', $user->store_id)
                ->where('alert_id', (int) $item['alert_id'])->where('device_id', $phone->id)->where('seq', (int) $item['seq'])
                ->whereNull('received_at')
                ->update([
                    'received_at' => Carbon::parse($item['received_at'])->utc()->format('Y-m-d H:i:s.v'),
                    'received_clock' => $item['clock'],
                    'shown' => (bool) $item['shown'],
                    'priority_delivered' => $item['priority'],
                    'dnd' => (bool) $item['dnd'],
                ]);
        }
    }
}
