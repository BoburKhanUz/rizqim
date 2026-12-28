<?php

namespace App\Domain\Partner\Alerts\Jobs;

use App\Domain\Partner\Alerts\AlertAudience;
use App\Domain\Partner\Alerts\AlertEngine;
use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\Alerts\Push\AlertPusher;
use App\Domain\Partner\Alerts\Push\AlertTexts;
use App\Domain\Partner\Enums\OrderAlertChannel;
use App\Domain\Partner\Enums\OrderAlertDeliveryStatus;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Models\Device;
use App\Models\Order;
use App\Services\Push\PushContent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4, 4.5): one ring to one phone. First the row (its unique key alert + device + seq is
 * the claim: run twice, the phone rings once), committed while the alert's row is share-locked, so that whoever closes
 * the alert either finds this phone among those that rang, or is found here. Then the push, outside any transaction.
 *
 * A ring whose time is over is never sent: it is written `dropped`, and the ring that is due now goes out instead.
 */
class SendAlertRing extends AlertJob
{
    public function __construct(
        public int $alertId,
        public int $deviceId,
        public int $userId,
        public int $tier,
        public int $seq,
    ) {
        $this->toAlarmQueue();
    }

    public function handle(AlertPusher $pusher, OrderAlerts $alerts, AlertEngine $engine): void
    {
        $late = false;
        $claim = $this->claim($this->seq, $this->tier, $late);
        if ($late) {
            // The worker fell behind, and may stay so: the phone rings now, with the number that counts now, not when
            // another job has waited as long as this one did
            $engine->step($this->alertId);
            $ring = $engine->ringOf($this->alertId, $this->deviceId);
            $claim = $ring !== null ? $this->claim($ring['seq'], $ring['tier']) : null;
        }
        if ($claim === null) {
            return;
        }
        [$row, $phone, $content] = $claim;

        $outcome = $pusher->send($phone, $content);
        OrderAlertDelivery::query()->whereKey($row->id)->update(['provider_status' => OrderAlertDeliveryStatus::of($outcome->status)->value]);

        // Answered while the push was on its way: its stop may have overtaken the ring
        if (OrderAlert::query()->whereKey($this->alertId)->ringing()->doesntExist()) {
            $alerts->dispatch(new SendAlertStop($this->alertId, $this->deviceId));
        }
    }

    /**
     * The row of ring $seq to this phone, written `dropped` when it must not go out. $late: only because its time is
     * over, while the alert still rings.
     *
     * A phone whose row was deleted a moment ago (an erased account's) rings no more: its foreign key refuses the row, and
     * there is nothing to send or to write down.
     *
     * @return array{OrderAlertDelivery, Device, PushContent}|null what to send; null: nothing
     */
    private function claim(int $seq, int $tier, bool &$late = false): ?array
    {
        try {
            return $this->claimed($seq, $tier, $late);
        } catch (QueryException $e) {
            if ((string) $e->getCode() !== '23503') { // foreign_key_violation
                throw $e;
            }

            return null;
        }
    }

    /**
     * @return array{OrderAlertDelivery, Device, PushContent}|null
     */
    private function claimed(int $seq, int $tier, bool &$late): ?array
    {
        return DB::transaction(function () use ($seq, $tier, &$late) {
            $alert = OrderAlert::query()->whereKey($this->alertId)->sharedLock()->first();
            if ($alert === null) {
                return null;
            }
            $now = now();
            $phone = AlertAudience::phones()->whereKey($this->deviceId)->where('user_id', $this->userId)->first();
            $order = Order::query()->with(['store', 'branch'])->find($alert->order_id);

            $rings = $alert->state->isOpen() && $phone !== null && $order !== null && !$this->isMuted();
            $inTime = $seq === (int) $alert->rings_sent && $alert->next_ring_at !== null && $now->lessThan($alert->next_ring_at);

            $row = OrderAlertDelivery::query()->createOrFirst(
                ['alert_id' => $alert->id, 'device_id' => $this->deviceId, 'seq' => $seq],
                [
                    'store_id' => $alert->store_id,
                    'user_id' => $this->userId,
                    'channel' => OrderAlertChannel::PUSH,
                    'tier' => $tier,
                    'sent_at' => $rings && $inTime ? $now : null,
                    'provider_status' => $rings && $inTime ? null : OrderAlertDeliveryStatus::DROPPED,
                    'created_at' => $now,
                ],
            );
            if (!$rings || !$row->wasRecentlyCreated) {
                return null;
            }
            $late = !$inTime;

            return $inTime ? [$row, $phone, AlertTexts::ring($alert, $order, $seq, $now)] : null;
        });
    }

    private function isMuted(): bool
    {
        return OrderAlertDelivery::query()->where('alert_id', $this->alertId)->where('device_id', $this->deviceId)->where('seq', OrderAlertDelivery::MUTE_SEQ)->exists();
    }
}
