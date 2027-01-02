<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\AgentSettings;
use App\Domain\Agents\Enums\AgentContractKind;
use App\Support\Money;

/**
 * The sums of one payout (the columns of agent_payouts): the same for a list that is made, for the one that would be made and for
 * "the next payment" of the agents' app.
 */
final class AgentPayoutSums
{
    /** Over agent_entries grouped by agent and contract: what of() takes */
    public const SELECT = "count(*) FILTER (WHERE kind = 'opening' AND amount > 0) - count(*) FILTER (WHERE kind = 'opening' AND amount < 0) AS openings,"
        . " coalesce(sum(amount) FILTER (WHERE kind = 'opening'), 0) AS opening_sum, coalesce(sum(amount) FILTER (WHERE kind = 'share'), 0) AS share_sum,"
        . " coalesce(sum(amount) FILTER (WHERE kind = 'floor'), 0) AS floor_sum, coalesce(sum(amount) FILTER (WHERE kind = 'correction'), 0) AS correction_sum";

    /**
     * With the taxes of today, each half up to whole so'm. Of a civil-law contract while one of the two per cents is not typed: `tax`,
     * `net` and `social` are null, and no list may be made of it (AgentReason::TAX_UNSET). A `gross` of nothing or less is no payout.
     *
     * @param  object{openings: int|string, opening_sum: string, share_sum: string, floor_sum: string, correction_sum: string}  $sums  a row of SELECT
     * @return array{openings: int, opening_sum: string, share_sum: string, floor_sum: string, correction_sum: string, gross: string, tax_percent: string|null, tax: string|null, net: string|null, social_percent: string|null, social: string|null}
     */
    public static function of(AgentContractKind $kind, object $sums): array
    {
        $parts = array_map(fn (string $sum) => Money::of($sum), [
            'opening_sum' => $sums->opening_sum, 'share_sum' => $sums->share_sum, 'floor_sum' => $sums->floor_sum, 'correction_sum' => $sums->correction_sum,
        ]);
        $gross = Money::sum(...array_values($parts));
        $taxed = $kind === AgentContractKind::GPX;
        $income = $taxed ? AgentSettings::taxPercent() : null;
        $social = $taxed ? AgentSettings::socialPercent() : null;
        $known = !$taxed || ($income !== null && $social !== null);
        $of = fn (?string $percent): Money => $gross->isPositive() ? $gross->percent($percent ?? '0', 0) : Money::zero();

        return [
            'openings' => (int) $sums->openings,
            ...array_map(fn (Money $sum) => $sum->toString(), $parts),
            'gross' => $gross->toString(),
            'tax_percent' => $known ? $income : null,
            'tax' => $known ? $of($income)->toString() : null,
            'net' => $known ? $gross->minus($of($income))->toString() : null,
            'social_percent' => $known ? $social : null,
            'social' => $known ? $of($social)->toString() : null,
        ];
    }
}
