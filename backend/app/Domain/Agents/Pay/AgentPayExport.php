<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\Enums\AgentPayoutState;
use App\Domain\Agents\Pay\Models\AgentPayout;
use App\Models\User;
use App\Services\Admin\Export\ExportCells;
use App\Services\Admin\Export\ExportDataset;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** What the field agents were paid by one list, or for the lists of one month: a row an agent and contract, with all the act needs. */
class AgentPayExport extends ExportDataset
{
    public function key(): string
    {
        return 'agent_pay';
    }

    public function sheet(): string
    {
        return "To'lovlar";
    }

    public function label(): string
    {
        return "Agentlar: to'lovlar";
    }

    public function rules(): array
    {
        return ['list_id' => 'required_without:month|nullable|integer|min:1|max:999999999999999999', 'month' => ['required_without:list_id', 'nullable', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/']];
    }

    public function headers(): array
    {
        return ['Davr boshi', 'Davr oxiri', "Ro'yxat holati", 'Agent', 'Telefon', 'Shartnoma turi', 'Shartnoma raqami', 'Shartnoma boshlangan', 'Ochilgan joylar', "Ochilgan joylar haqi (so'm)", "Buyurtmalardan (so'm)",
            "Kafolat farqi (so'm)", "Tuzatish (so'm)", "Jami haq (so'm)", "Daromad solig'i (%)", "Daromad solig'i (so'm)", "Agentga (so'm)", 'Ijtimoiy soliq (%)', "Ijtimoiy soliq (so'm)", "RIZQIMdan jami (so'm)",
            "To'langan vaqti", "To'lov yo'li", "To'lov raqami", 'Kim belgilagan'];
    }

    /** Of a month: every list whose days are in it, but for the rejected, whose lines are in another. */
    public function query(array $filters, User $viewer): Builder
    {
        return AgentPayout::query()
            ->when($filters['list_id'] ?? null, fn (Builder $query, int|string $list) => $query->where('list_id', (int) $list))
            ->when($filters['month'] ?? null, fn (Builder $query, string $month) => $query->whereHas('list', fn (Builder $lists) => $lists->where('state', '!=', AgentPayoutState::REJECTED->value)
                ->whereBetween('period_from', [$month . '-01', CarbonImmutable::parse($month . '-01')->endOfMonth()->toDateString()])));
    }

    public function keyColumn(): string
    {
        return 'agent_payouts.id';
    }

    public function with(): array
    {
        return ['list', 'agent:id,user_id,phone', 'agent.user:id,name', 'contract', 'payer:id,name'];
    }

    public function row(Model $record, ExportCells $cells): array
    {
        /** @var AgentPayout $payout */
        $payout = $record;

        return [
            $payout->list->period_from,
            $payout->list->period_to,
            $payout->list->state->label(),
            $cells->text($payout->agent->user->name),
            $cells->phone($payout->agent->phone),
            $payout->contract->kind->label(),
            $cells->text($payout->contract->number),
            $payout->contract->starts_on,
            $payout->openings,
            $cells->money($payout->opening_sum),
            $cells->money($payout->share_sum),
            $cells->money($payout->floor_sum),
            $cells->money($payout->correction_sum),
            $cells->money($payout->gross),
            $cells->money($payout->tax_percent),
            $cells->money($payout->tax),
            $cells->money($payout->net),
            $cells->money($payout->social_percent),
            $cells->money($payout->social),
            $cells->money(Money::sum($payout->gross, $payout->social)),
            $cells->time($payout->paid_at),
            $payout->way?->label(),
            $cells->text($payout->ref),
            $cells->text($payout->payer?->name),
        ];
    }
}
