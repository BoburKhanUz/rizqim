<?php

namespace App\Domain\Pos\Kitchen\Tickets;

use App\Enums\DeviceType;
use App\Models\Branch;
use App\Models\Device;
use App\Models\KitchenStation;
use App\Models\Printer;

/**
 * Where each station of a branch hears of its dishes (docs/POS_SPEC.md 2.11, L review 2 #1): a kitchen screen, a printer
 * and the till that prints on it, both, or neither. The till says it when an online order is accepted, and the till and
 * the panel warn of a station with neither. The dishes without a station are the group with `station_id` null; it is
 * listed when the branch has no active station, or a general kitchen printer.
 */
class KitchenOutput
{
    public const STATION = 'array{station_id: int|null, name: string|null, screen: bool, printer: string|null, till: array{uuid: string, name: string|null}|null}';

    public const SHAPE = 'array{stations: list<' . self::STATION . '>}';

    /**
     * @return array{stations: list<array{station_id: int|null, name: string|null, screen: bool, printer: string|null, till: array{uuid: string, name: string|null}|null}>}
     */
    public function of(Branch $branch): array
    {
        $printers = new KitchenPrinters();
        $screen = Device::query()
            ->where('store_id', $branch->store_id)
            ->where('type', DeviceType::KDS->value)
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->where('branch_id', $branch->id)->orWhereNull('branch_id'))
            ->exists();

        $stations = KitchenStation::query()->where('branch_id', $branch->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (KitchenStation $station) => $this->row($branch, $printers, (int) $station->id, (string) $station->name, $screen && $station->show_on_kds))
            ->all();
        if ($stations === [] || $printers->printerFor($branch, null) !== null) {
            $stations[] = $this->row($branch, $printers, null, null, $screen);
        }

        return ['stations' => array_values($stations)];
    }

    /**
     * @return array{station_id: int|null, name: string|null, screen: bool, printer: string|null, till: array{uuid: string, name: string|null}|null}
     */
    private function row(Branch $branch, KitchenPrinters $printers, ?int $id, ?string $name, bool $screen): array
    {
        $printer = $printers->printerFor($branch, $id);
        $till = $printer instanceof Printer ? $printers->tillOf($branch, $printer) : null;

        return [
            'station_id' => $id,
            'name' => $name,
            'screen' => $screen,
            'printer' => $printer?->name,
            'till' => $till !== null ? ['uuid' => (string) $till->uuid, 'name' => $till->name] : null,
        ];
    }
}
