<?php

namespace App\Domain\Pos\Kitchen\Tickets;

use App\Domain\Pos\Lan\BranchLan;
use App\Domain\Pos\Setup\PosBootstrap;
use App\Domain\Pos\Setup\PosSettings;
use App\Enums\DeviceApp;
use App\Enums\DeviceType;
use App\Enums\PrinterPurpose;
use App\Models\Branch;
use App\Models\Device;
use App\Models\KitchenStation;
use App\Models\Printer;
use Illuminate\Support\Collection;

/**
 * Which printer a station's ticket comes out of, and which till prints it (L review 2 #1). As the cashier app picks one
 * (CashierPrinting.kitchenPrinterFor): the station's own active kitchen printer, else the general one (without a
 * station), else none. A dish without a station, in a kitchen where every station has its own printer and there is no
 * general one, comes out of the first of them (LR review C1: somebody in the kitchen must read of it). A printer on a
 * till's cable (or built into it) is that till's alone; one that was disconnected from RIZQIM prints nothing. The till:
 * the one the printer belongs to, else the branch's printing till ("chop etuvchi kassa"), else its LAN hub, so two tills
 * never both print one ticket.
 *
 * One instance reads a branch's printers and tills once (one change, one listing).
 */
class KitchenPrinters
{
    /** @var array<int, Collection<int, Printer>> */
    private array $printers = [];

    /** @var array<int, Device|null> branch id => the till that prints what no till's own cable carries */
    private array $printingTill = [];

    /** @var array<int, Printer|null> branch id => the printer of the dishes without a station when there is no general one */
    private array $standIn = [];

    /**
     * The printer of a station's tickets: of the whole branch, or ($device) of those that terminal can use.
     */
    public function printerFor(Branch $branch, ?int $stationId, ?Device $device = null): ?Printer
    {
        $usable = $this->of($branch)->filter(fn (Printer $printer) => $device === null || self::reaches($printer, $device));

        $printer = ($stationId !== null ? $usable->firstWhere('station_id', $stationId) : null)
            ?? $usable->first(fn (Printer $printer) => $printer->station_id === null);
        if ($printer !== null || $stationId !== null) {
            return $printer;
        }
        $standIn = $this->standIn($branch);

        // One printer for the whole branch, so two tills never disagree about it: the kitchen_output's null row names it
        return $standIn !== null && ($device === null || self::reaches($standIn, $device)) ? $standIn : null;
    }

    /**
     * The first kitchen printer, when every active station has its own and none is general; else null.
     */
    private function standIn(Branch $branch): ?Printer
    {
        $id = (int) $branch->id;
        if (!array_key_exists($id, $this->standIn)) {
            $printers = $this->of($branch);
            $stations = $printers->contains(fn (Printer $printer) => $printer->station_id === null)
                ? []
                : KitchenStation::query()->where('branch_id', $id)->where('is_active', true)->pluck('id')->map(fn ($station) => (int) $station)->all();
            $printing = $printers->pluck('station_id')->map(fn ($station) => (int) $station)->all();
            $this->standIn[$id] = $stations !== [] && array_diff($stations, $printing) === []
                ? $printers->first(fn (Printer $printer) => in_array((int) $printer->station_id, $stations, true))
                : null;
        }

        return $this->standIn[$id];
    }

    /**
     * The till that prints on $printer; null: the branch has none. A till paired without a branch is asked for no ticket
     * (KitchenTicketInbox lists a branch's), so a printer on its cable prints only what that till sells itself.
     */
    public function tillOf(Branch $branch, Printer $printer): ?Device
    {
        if ($printer->device !== null) {
            return $printer->device->branch_id !== null ? $printer->device : null;
        }

        return $this->printingTill($branch);
    }

    /**
     * Whether a terminal can print on it (as the bootstrap's `printers`).
     */
    public static function reaches(Printer $printer, Device $device): bool
    {
        return !$printer->connection->isDeviceBound() || (int) $printer->device_id === (int) $device->id;
    }

    /**
     * @return Collection<int, Printer>
     */
    private function of(Branch $branch): Collection
    {
        return $this->printers[(int) $branch->id] ??= Printer::query()
            ->with('device')
            ->where('branch_id', $branch->id)
            ->where('purpose', PrinterPurpose::KITCHEN->value)
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            // On the cable of a till that is gone
            ->reject(fn (Printer $printer) => $printer->connection->isDeviceBound() && ($printer->device === null || $printer->device->revoked_at !== null))
            ->each(function (Printer $printer) {
                if ($printer->device?->revoked_at !== null) {
                    $printer->setRelation('device', null);
                }
            })
            ->values()
            ->toBase();
    }

    private function printingTill(Branch $branch): ?Device
    {
        $id = (int) $branch->id;
        if (!array_key_exists($id, $this->printingTill)) {
            $uuid = PosBootstrap::activePrintingDevice($branch, PosSettings::resolve($branch->pos_settings)['printing_device_id']);
            $till = $uuid !== null ? Device::query()->where('uuid', $uuid)->where('type', DeviceType::POS->value)->first() : null;
            // A waiter's phone chosen by mistake prints nothing
            $this->printingTill[$id] = $till !== null && $till->app !== DeviceApp::WAITER ? $till : app(BranchLan::class)->hubOf($branch);
        }

        return $this->printingTill[$id];
    }
}
