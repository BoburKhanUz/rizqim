<?php

namespace App\Domain\Fleet\Payouts;

use App\Domain\Fleet\Models\FleetPayout;
use App\Models\User;
use App\Services\Admin\Export\ExportCells;
use App\Services\Admin\Export\ExportDataset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One week's list of courier payouts: a row a courier. */
class FleetPayoutsExport extends ExportDataset
{
    public function key(): string
    {
        return 'delivery_payouts';
    }

    public function sheet(): string
    {
        return "To'lovlar";
    }

    public function label(): string
    {
        return "Yetkazish: kuryerlarga to'lovlar";
    }

    public function rules(): array
    {
        return ['list_id' => 'required|integer|min:1|max:999999999999999999'];
    }

    public function headers(): array
    {
        return ['Hafta boshi', 'Hafta oxiri', 'Kuryer', 'Telefon', "Summa (so'm)", 'Yetkazilgan', 'Mijoz olmagan', "To'langan vaqti", "To'lov yo'li", "To'lov raqami", 'Kim belgilagan'];
    }

    public function query(array $filters, User $viewer): Builder
    {
        return FleetPayout::query()->where('list_id', (int) $filters['list_id']);
    }

    public function keyColumn(): string
    {
        return 'fleet_payouts.id';
    }

    public function with(): array
    {
        return ['list', 'courier:id,name,phone', 'payer:id,name'];
    }

    public function row(Model $record, ExportCells $cells): array
    {
        /** @var FleetPayout $payout */
        $payout = $record;

        return [
            $payout->list->period_from,
            $payout->list->period_to,
            $cells->text($payout->courier?->name),
            $cells->phone($payout->courier?->phone),
            $cells->money($payout->amount),
            $payout->deliveries,
            $payout->failed_trips,
            $cells->time($payout->paid_at),
            ['card' => 'Kartaga', 'bank' => 'Bank hisobiga'][$payout->paid_way] ?? null,
            $cells->text($payout->paid_ref),
            $cells->text($payout->payer?->name),
        ];
    }
}
