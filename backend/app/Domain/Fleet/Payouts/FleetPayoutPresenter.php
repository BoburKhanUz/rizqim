<?php

namespace App\Domain\Fleet\Payouts;

use App\Domain\Fleet\Enums\FleetPayoutState;
use App\Domain\Fleet\Models\FleetPayout;
use App\Domain\Fleet\Models\FleetPayoutList;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;

/** Lists of payouts as the admin API shows them. */
final class FleetPayoutPresenter
{
    private const PERSON = 'array{id: int, name: string}';

    public const ROW = 'array{id: int, period_from: string, period_to: string, state: \App\Domain\Fleet\Enums\FleetPayoutState, state_label: string, couriers: int, paid_couriers: int, amount: string, paid_amount: string, '
        . 'created_by: ' . self::PERSON . ', created_at: string}';

    public const PAYOUT = 'array{courier: ' . self::PERSON . ', amount: string, deliveries: int, failed_trips: int, paid_at: string|null, paid_by: ' . self::PERSON . '|null, paid_way: string|null, paid_ref: string|null}';

    public const CARD = 'array{id: int, period_from: string, period_to: string, state: \App\Domain\Fleet\Enums\FleetPayoutState, state_label: string, couriers: int, paid_couriers: int, amount: string, paid_amount: string, '
        . 'created_by: ' . self::PERSON . ', created_at: string, approved_by: ' . self::PERSON . '|null, approved_at: string|null, rejected_by: ' . self::PERSON . '|null, reject_reason: string|null, can_approve: bool, payouts: list<' . self::PAYOUT . '>}';

    /**
     * @param  Collection<int, FleetPayoutList>  $lists  with maker and payouts loaded
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $lists): array
    {
        return array_values($lists->map(fn (FleetPayoutList $list) => $this->row($list))->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function card(FleetPayoutList $list, User $viewer): array
    {
        $list->load(['maker:id,name', 'decider:id,name', 'payouts' => fn ($payouts) => $payouts->orderBy('id'), 'payouts.courier:id,name', 'payouts.payer:id,name']);
        $approved = $list->state === FleetPayoutState::APPROVED;
        $rejected = $list->state === FleetPayoutState::REJECTED;

        return $this->row($list) + [
            'approved_by' => $approved ? self::person($list->decider) : null,
            'approved_at' => $approved ? $list->decided_at?->toIso8601String() : null,
            'rejected_by' => $rejected ? self::person($list->decider) : null,
            'reject_reason' => $list->reject_reason,
            // Two people, always
            'can_approve' => $list->state === FleetPayoutState::PENDING && $list->created_by !== (int) $viewer->id,
            'payouts' => array_values($list->payouts->map(fn (FleetPayout $payout) => [
                'courier' => self::person($payout->courier),
                'amount' => Money::of($payout->amount)->toString(),
                'deliveries' => $payout->deliveries,
                'failed_trips' => $payout->failed_trips,
                'paid_at' => $payout->paid_at?->toIso8601String(),
                'paid_by' => self::person($payout->payer),
                'paid_way' => $payout->paid_way,
                'paid_ref' => $payout->paid_ref,
            ])->all()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(FleetPayoutList $list): array
    {
        $paid = $list->payouts->whereNotNull('paid_at');

        return [
            'id' => (int) $list->id,
            'period_from' => $list->period_from,
            'period_to' => $list->period_to,
            'state' => $list->state->value,
            'state_label' => $list->state->label(),
            'couriers' => $list->payouts->count(),
            'paid_couriers' => $paid->count(),
            'amount' => Money::sum(...$list->payouts->pluck('amount'))->toString(),
            'paid_amount' => Money::sum(...$paid->pluck('amount'))->toString(),
            'created_by' => self::person($list->maker),
            'created_at' => $list->created_at->toIso8601String(),
        ];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private static function person(?User $user): ?array
    {
        return $user === null ? null : ['id' => (int) $user->id, 'name' => (string) $user->name];
    }
}
