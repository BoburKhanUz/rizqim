<?php

namespace App\Console\Commands;

use App\Domain\Courier\Staff\OpenCash;
use App\Domain\Courier\Staff\StoreSwitchedOff;
use App\Features\Features;
use App\Models\Store;
use Illuminate\Console\Command;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md, K1 "Jonli yetkazishlar bilan o'chirish"): after `courier_app` was switched off for
 * a store with couriers out. Shows what it would do; --apply does it. Orders are not touched, and neither is a courier's
 * balance (K2, I-12): the cash that is not settled is only listed.
 */
class CourierReconcileCommand extends Command
{
    protected $signature = 'courier:reconcile {store : The store id} {--apply : Write the changes (without it: only show them)}';

    protected $description = 'Bring the deliveries of a store whose courier app was switched off in line with their orders and end its shifts';

    public function handle(StoreSwitchedOff $store, OpenCash $cash): int
    {
        $id = (string) $this->argument('store');
        $row = ctype_digit($id) ? Store::query()->find((int) $id) : null;
        if ($row === null) {
            $this->error("No store {$id}.");

            return self::FAILURE;
        }
        // With the app on, the deliveries and shifts are alive: ending them would throw working couriers out
        if (Features::enabledFor(Features::COURIER_APP, (int) $row->id)) {
            $this->error("The courier app is on in store {$id}: switch the flag `courier_app` off first.");

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $done = $store->reconcile((int) $row->id, $apply);
        foreach ($done['changes'] as $change) {
            $this->line("#{$change['order']}: {$change['from']} -> {$change['to']}");
        }
        $this->info(count($done['changes']) . ' delivery row(s) ' . ($apply ? 'changed' : 'to change') . ", {$done['shifts']} open shift(s) " . ($apply ? 'ended' : 'to end') . '.');
        foreach ($cash->inStore((int) $row->id) as $courier) {
            $this->line("cash not settled, left as it is: courier {$courier['courier_id']}, balance {$courier['balance']}, held {$courier['held']}");
        }
        if (!$apply) {
            $this->warn('Dry run: nothing was written. Run it again with --apply.');
        }

        return self::SUCCESS;
    }
}
