<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\Alerts\Jobs\AlertJob;
use App\Domain\Partner\Alerts\Jobs\RingOrderAlert;
use App\Domain\Partner\Alerts\Jobs\SendAlertReminder;
use App\Domain\Partner\Alerts\Jobs\SendAlertRing;
use App\Domain\Partner\Alerts\Jobs\SendAlertSms;
use App\Domain\Partner\Enums\OrderAlertChannel;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Events\OrderAlertOpened;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Models\Device;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4): one step of a ringing alert, every 30 seconds and at every threshold of the
 * escalation. By the clock alone, never by what a phone answered:
 *
 *   tier 0  the till alone, its first 15 seconds (4.6)
 *   tier 1  the phones of the people on `ring`
 *   tier 2  90 s: and of those on `escalation`; one reminder in the store's Telegram group
 *   tier 3  180 s: SMS to the owner, the branch's own numbers and its managers (AlertAudience::smsRecipients)
 *   tier 4  300 s: the control centre's list (UnseenPaidOrdersSource reads the clock itself)
 *           600 s: expired
 *
 * Tier 2 comes at once where nobody is on `ring` with a phone (the only one is "not at work"), or nobody has a ready
 * phone at all; in the second case tier 3 comes at 30 s.
 *
 * A step is one short transaction under the alert's lock: it reads the order again (and closes the alert itself when
 * the order moved and the closing listener failed), takes the next number and the next time, and commits. The pushes,
 * the reminder and the SMS are jobs that leave after the commit, so no call to a provider ever holds the row; the next
 * step leaves first, so that a queue that goes away in the middle costs one ring and not the alarm. A step run twice, by
 * two workers or after a restart, finds the next time not come yet and does nothing.
 */
class AlertEngine
{
    /** A step this early is put back to its time; earlier, it is one too many: the due one is waiting already */
    private const EARLY_S = 5;

    /** Between a ring and a threshold that falls right after it */
    private const MIN_GAP_S = 5;

    public function __construct(
        private readonly OrderAlerts $alerts,
        private readonly AlertAudience $audience,
    ) {}

    /**
     * @return CarbonInterface|null when it ran a little early (the clocks of two servers differ): the time to run it
     *                              again. Null: done, or not needed.
     */
    public function step(int $alertId): ?CarbonInterface
    {
        return DB::transaction(function () use ($alertId) {
            $alert = OrderAlert::query()->whereKey($alertId)->lockForUpdate()->first();
            if ($alert === null || !$alert->state->isOpen()) {
                return null;
            }
            $order = Order::query()->find($alert->order_id);

            // The order comes first, due or not: this is also how a closing listener that failed is made good
            $outcome = OrderOutcome::of($alert, $order) ?? ($this->alerts->isOn((int) $alert->store_id) ? null : OrderOutcome::void());
            if ($outcome !== null || $order === null) {
                $this->alerts->apply($alert, $outcome ?? OrderOutcome::void(), $order);

                return null;
            }
            $now = now();
            if ($now->greaterThanOrEqualTo($alert->ring_until)) {
                $this->alerts->close($alert, OrderAlertState::EXPIRED, $order);

                return null;
            }
            $next = $alert->next_ring_at;
            if ($next === null || $now->lessThan($next)) {
                return $next !== null && $now->copy()->addSeconds(self::EARLY_S)->greaterThanOrEqualTo($next) ? $next : null;
            }
            $this->ring($alert, $order, $now);

            return null;
        });
    }

    /**
     * The number the alert rings with now on this phone; null: not on this one (any more), or the alert is over.
     *
     * @return array{seq: int, tier: int}|null
     */
    public function ringOf(int $alertId, int $deviceId): ?array
    {
        $alert = OrderAlert::query()->whereKey($alertId)->ringing()->first();
        if ($alert === null || (int) $alert->rings_sent === 0) {
            return null;
        }

        return $this->reach($alert)->phones((int) $alert->tier)->contains('id', $deviceId) ? ['seq' => (int) $alert->rings_sent, 'tier' => (int) $alert->tier] : null;
    }

    private function ring(OrderAlert $alert, Order $order, CarbonInterface $now): void
    {
        $reach = $this->reach($alert);
        $tier = $reach->tier($alert, $now);
        $seq = (int) $alert->rings_sent + 1;
        // The phones start, or more of them do
        $more = (int) $alert->tier === 0 || ((int) $alert->tier < 2 && $tier >= 2);
        $alert->fill([
            'rings_sent' => $seq,
            'next_ring_at' => $this->next($alert, $now, $tier, $reach->thresholds()),
            // Not for a repeat: the panel's and the till's ETag stay valid
            'version' => $alert->version + ($tier !== (int) $alert->tier ? 1 : 0),
            'tier' => $tier,
        ])->save();
        if ($alert->wasChanged('version')) {
            $this->alerts->listChanged($alert);
        }

        $jobs = [(new RingOrderAlert((int) $alert->id))->delay($alert->next_ring_at), ...$this->rings($alert, $reach->phones($tier), $tier, $seq)];
        if ($tier >= 2) {
            array_push($jobs, ...$this->reminder($alert, $order));
        }
        if ($tier >= 3) {
            array_push($jobs, ...$this->sms($alert));
        }
        // An open app that missed the first hint still rings on time, and so does that of a person of the second step
        $this->alerts->afterCommit($jobs, $more ? new OrderAlertOpened($alert, (string) $order->uuid) : null);
    }

    private function reach(OrderAlert $alert): AlertReach
    {
        return $this->audience->reach((int) $alert->store_id, $alert->branch_id);
    }

    /**
     * @param  array<int, int>  $steps
     */
    private function next(OrderAlert $alert, CarbonInterface $now, int $tier, array $steps): CarbonInterface
    {
        $next = $now->copy()->addSeconds(max(1, (int) config('partner.alerts.repeat_s')));
        foreach ($steps as $step => $after) {
            if ($step > $tier) {
                $next = $next->min($alert->started_at->copy()->addSeconds($after)->max($now->copy()->addSeconds(self::MIN_GAP_S)));
            }
        }

        return $next->min($alert->ring_until);
    }

    /**
     * @param  Collection<int, Device>  $phones
     * @return list<AlertJob>
     */
    private function rings(OrderAlert $alert, Collection $phones, int $tier, int $seq): array
    {
        $muted = OrderAlertDelivery::query()->where('alert_id', $alert->id)->where('seq', OrderAlertDelivery::MUTE_SEQ)->pluck('device_id')->all();

        return $phones->reject(fn (Device $phone) => in_array($phone->id, $muted, true))
            ->map(fn (Device $phone) => new SendAlertRing((int) $alert->id, (int) $phone->id, (int) $phone->user_id, $tier, $seq))
            ->values()->all();
    }

    /**
     * Asked for again by every later step until its row is there: a worker that died between the commit and the queue
     * costs 30 seconds, not the reminder. The row's unique key keeps it at one.
     *
     * @return list<AlertJob>
     */
    private function reminder(OrderAlert $alert, Order $order): array
    {
        if (blank($order->store?->telegram_admin_chat_id)
            || OrderAlertDelivery::query()->where('alert_id', $alert->id)->where('channel', OrderAlertChannel::TELEGRAM->value)->exists()) {
            return [];
        }

        return [new SendAlertReminder((int) $alert->id)];
    }

    /**
     * @return list<AlertJob>
     */
    private function sms(OrderAlert $alert): array
    {
        $done = OrderAlertDelivery::query()->where('alert_id', $alert->id)->where('channel', OrderAlertChannel::SMS->value)->get(['user_id', 'extra_phone_no']);
        $left = (int) config('partner.alerts.sms.max_recipients') - $done->count();
        if ($left <= 0) {
            return [];
        }

        return $this->audience->smsRecipients((int) $alert->store_id, $alert->branch_id)
            ->reject(fn (SmsRecipient $one) => $done->contains(fn (OrderAlertDelivery $row) => $one->is($row->user_id, $row->extra_phone_no)))
            ->take($left)
            ->map(fn (SmsRecipient $one) => new SendAlertSms((int) $alert->id, $one->userId, $one->extraPhoneNo))
            ->values()->all();
    }
}
