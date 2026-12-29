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
use App\Models\Printer;
use Illuminate\Support\Collection;

/**
 * Which printer a station's ticket comes out of, and which till prints it (L review 2 #1). As the cashier app picks one
 * (CashierPrinting.kitchenPrinterFor): the station's own active kitchen printer, else the general one (without a
 * station), else none. A printer on a till's cable (or built into it) is that till's alone; one that was disconnected
 * from RIZQIM prints nothing. The till: the one the printer belongs to, else the branch's printing till ("chop etuvchi
 * kassa"), else its LAN hub, so two tills never both print one ticket.
 *
 * One instance reads a branch's printers and tills once (one change, one listing).
 */
class KitchenPrinters
{
    /** @var array<int, Collection<int, Printer>> */
    private array $printers = [];

    /** @var array<int, Device|null> branch id => the till that prints what no till's own cable carries */
    private array $printingTill = [];

    /**
     * The printer of a station's tickets: of the whole branch, or ($device) of those that terminal can use.
     */
    public function printerFor(Branch $branch, ?int $stationId, ?Device $device = null): ?Printer
    {
        $usable = $this->of($branch)->filter(fn (Printer $printer) => $device === null || self::reaches($printer, $device));

        return ($stationId !== null ? $usable->firstWhere('station_id', $stationId) : null)
            ?? $usable->first(fn (Printer $printer) => $printer->station_id === null);
    }

    /**
     * The till that prints on $printer; null: the branch has none.
     */
    public function tillOf(Branch $branch, Printer $printer): ?Device
    {
        return $printer->device ?? $this->printingTill($branch);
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
