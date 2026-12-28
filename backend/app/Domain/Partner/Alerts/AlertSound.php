<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\Enums\OrderAlertMode;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4, 5.3): for which open alarms the caller's app sounds while it is open (`ring` of GET
 * /staff/alerts). The rule of the pushes (AlertReach), asked for the moment the phones may ring: the person's choice for
 * the branch, "not at work", the step the escalation has reached, a mute on this very phone.
 *
 * Two answers are the app's alone, both towards sounding. A phone no push can reach sounds by its person's choice. And
 * where no phone of anybody else's may sound, the choice "off" is not looked at: whoever has the app open is the only
 * one who can hear the order.
 */
class AlertSound
{
    public function __construct(private readonly AlertAudience $audience) {}

    /**
     * @param  Collection<int, OrderAlert>  $alerts  open ones of $user's store
     * @return array{array<int, bool>, CarbonInterface|null} alert id => sounds; and when that changes by the clock alone
     */
    public function of(User $user, ?int $deviceId, Collection $alerts): array
    {
        if ($alerts->isEmpty()) {
            return [[], null];
        }
        $muted = $deviceId === null ? [] : OrderAlertDelivery::query()->where('device_id', $deviceId)->where('seq', OrderAlertDelivery::MUTE_SEQ)
            ->whereIn('alert_id', $alerts->map(fn (OrderAlert $alert) => $alert->id)->values()->all())->pluck('alert_id')->all();
        $now = now();
        $rings = [];
        $until = $this->audience->awayUntil($alerts->map(fn (OrderAlert $alert) => (int) $alert->store_id)->firstOrFail());
        foreach ($alerts->groupBy(fn (OrderAlert $alert) => (string) $alert->branch_id) as $ofBranch) {
            $first = $ofBranch->firstOrFail();
            $reach = $this->audience->reach((int) $first->store_id, $first->branch_id);
            $mode = $reach->modes[(int) $user->id] ?? null;
            foreach ($ofBranch as $alert) {
                $tier = $reach->tier($alert, $alert->phone_ring_at->max($now));
                $sounds = $reach->hears((int) $user->id, $tier) || ($mode === null && !$reach->anybody());
                $rings[(int) $alert->id] = $sounds && !in_array($alert->id, $muted, true);
                if ($mode === OrderAlertMode::ESCALATION && $tier < 2) {
                    $second = $alert->started_at->copy()->addSeconds($reach->thresholds()[2]);
                    $until = $until?->min($second) ?? $second;
                }
            }
        }

        return [$rings, $until];
    }
}
