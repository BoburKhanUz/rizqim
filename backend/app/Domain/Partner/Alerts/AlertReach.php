<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\Enums\OrderAlertMode;
use App\Domain\Partner\Models\OrderAlert;
use App\Models\Device;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4): who hears the alarm of a branch at which step, as things stand now. One rule for
 * the pushes (AlertEngine) and for the open app (AlertSound, `ring` of GET /staff/alerts).
 */
final readonly class AlertReach
{
    /**
     * @param  array<int, OrderAlertMode>  $modes  user id => ring or escalation; "off" and "not at work" are left out
     * @param  Collection<int, Device>  $first  the phones of those on `ring`
     * @param  Collection<int, Device>  $everyone  and with those on `escalation`
     * @param  bool  $ready  one of $everyone counts as ready (AlertAudience::isReady)
     * @param  bool  $linkedOnly  none does, but the alarm was heard on a linked phone that rings here
     */
    public function __construct(
        public array $modes,
        public Collection $first,
        public Collection $everyone,
        public bool $ready,
        public bool $linkedOnly = false,
    ) {}

    /**
     * The phones that ring at $tier.
     *
     * @return Collection<int, Device>
     */
    public function phones(int $tier): Collection
    {
        return $tier >= 2 ? $this->everyone : $this->first;
    }

    /** Whether the person is one of those who ring at $tier, whatever their phone can receive. */
    public function hears(int $userId, int $tier): bool
    {
        $mode = $this->modes[$userId] ?? null;

        return $mode === OrderAlertMode::RING || ($mode === OrderAlertMode::ESCALATION && $tier >= 2);
    }

    /**
     * Whether anybody's phone in this store may sound: a phone of another store's account rings but does not count
     * (isReady says why), nor does one whose app said it cannot ring.
     */
    public function anybody(): bool
    {
        return $this->everyone->contains(fn (Device $phone) => $phone->alert_blocked_at === null && isset($this->modes[(int) $phone->user_id]));
    }

    /**
     * The step of the escalation a ring at $at does: never back, at least the second where nobody is on `ring` with a
     * phone or no phone rings for certain, and what the clock says.
     */
    public function tier(OrderAlert $alert, CarbonInterface $at): int
    {
        $elapsed = max(0, (int) $alert->started_at->diffInSeconds($at));
        $tier = max((int) $alert->tier, 1, $this->first->isEmpty() || !($this->ready || $this->linkedOnly) ? 2 : 1);
        foreach ($this->thresholds() as $step => $after) {
            $tier = $elapsed >= $after ? max($tier, $step) : $tier;
        }

        return $tier;
    }

    /**
     * With nothing but linked phones the SMS comes with the second step: somebody is rung but has to change accounts
     * before they can answer, so sooner than usual, and not as soon as where nobody is (an SMS for every order).
     *
     * @return array<int, int> tier => seconds since the alert started
     */
    public function thresholds(): array
    {
        return [
            2 => (int) config('partner.alerts.escalate_after_s'),
            3 => (int) config(match (true) {
                $this->ready => 'partner.alerts.sms_after_s',
                $this->linkedOnly => 'partner.alerts.escalate_after_s',
                default => 'partner.alerts.no_ready_phone_sms_after_s',
            }),
            4 => (int) config('partner.alerts.center_after_s'),
        ];
    }
}
