<?php

namespace App\Domain\Pos\Kitchen\Tickets;

use App\Enums\DeviceType;
use App\Enums\ProductKind;
use App\Models\Branch;
use App\Models\Device;
use App\Models\KitchenStation;
use App\Models\Printer;
use App\Models\Product;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Where each station of a branch hears of its dishes (docs/POS_SPEC.md 2.11, L review 2 #1): a kitchen screen, a printer
 * and the till that prints on it, both, or neither. The till says it when an online order is accepted, and the till and
 * the panel warn of a station with neither. The dishes without a station are the group with `station_id` null; it is
 * listed when the branch has no active station, when a printer takes them (the general one, or a station's:
 * KitchenPrinters), and when nothing does but the menu has such dishes (LR review C1). `printer_id` names the printer:
 * the till prints the null group's own tickets on that one.
 */
class KitchenOutput
{
    public const STATION = 'array{station_id: int|null, name: string|null, screen: bool, printer: string|null, printer_id: int|null, till: array{uuid: string, name: string|null}|null}';

    public const SHAPE = 'array{stations: list<' . self::STATION . '>}';

    /**
     * @return array{stations: list<array{station_id: int|null, name: string|null, screen: bool, printer: string|null, printer_id: int|null, till: array{uuid: string, name: string|null}|null}>}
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
        if ($stations === [] || $printers->printerFor($branch, null) !== null || $this->hasDishesWithoutStation($branch)) {
            $stations[] = $this->row($branch, $printers, null, null, $screen);
        }

        return ['stations' => array_values($stations)];
    }

    /**
     * A dish on the menu that no active station of the branch cooks (KitchenStationRouter: its own route, else its
     * category's). A combo is not one: its parts are.
     */
    private function hasDishesWithoutStation(Branch $branch): bool
    {
        $routed = fn (string $column) => fn (Builder $query) => $query->select(DB::raw(1))
            ->from('kitchen_station_routes')
            ->join('kitchen_stations', 'kitchen_stations.id', '=', 'kitchen_station_routes.station_id')
            ->where('kitchen_station_routes.branch_id', $branch->id)
            ->where('kitchen_stations.branch_id', $branch->id)
            ->where('kitchen_stations.is_active', true)
            ->whereColumn("kitchen_station_routes.{$column}", $column === 'product_id' ? 'products.id' : 'products.category_id');

        return Product::query()
            ->where('store_id', $branch->store_id)
            ->where('status', 'active')
            ->where('kind', ProductKind::DISH->value)
            ->whereNotExists($routed('product_id'))
            ->whereNotExists($routed('category_id'))
            ->whereNotExists(fn (Builder $query) => $query->select(DB::raw(1))->from('combos')->whereColumn('combos.product_id', 'products.id'))
            ->exists();
    }

    /**
     * @return array{station_id: int|null, name: string|null, screen: bool, printer: string|null, printer_id: int|null, till: array{uuid: string, name: string|null}|null}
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
            'printer_id' => $printer !== null ? (int) $printer->id : null,
            'till' => $till !== null ? ['uuid' => (string) $till->uuid, 'name' => $till->name] : null,
        ];
    }
}
