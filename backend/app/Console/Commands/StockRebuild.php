<?php

namespace App\Console\Commands;

use App\Domain\Pos\Stock\StockBalances;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Wave A2 (ombor daftari): `stock:rebuild --store=ID` replays a store's stock ledger (stock_movements, in id order)
 * and makes ingredient_stocks what the replay says. The balances are kept beside the ledger by its one writer, so a
 * run normally changes nothing; it is the repair after a row of ingredient_stocks was changed by hand, and the
 * check that the balance math holds (`--check` writes nothing and exits with 1 when a row differs).
 *
 * Holds the store's ledger lock while it runs: a stock-in of that store waits (and is asked to retry after three
 * seconds), the sweeper's posting waits. Nothing on the sale path waits for it. The ledger itself is never changed.
 */
class StockRebuild extends Command
{
    protected $signature = 'stock:rebuild
        {--store= : the store (id) whose balances are rebuilt}
        {--check : only compare, write nothing; exit code 1 when a balance differs from the ledger}';

    protected $description = 'Rebuild a store\'s ingredient balances (ingredient_stocks) from its stock ledger';

    public function handle(StockBalances $balances): int
    {
        $store = $this->option('store');
        if ($store === null || preg_match('/^[1-9]\d{0,17}$/', (string) $store) !== 1) {
            $this->error('Name the store: --store=ID');

            return self::INVALID;
        }
        $storeId = (int) $store;
        if (!DB::table('stores')->where('id', $storeId)->exists()) {
            $this->error("No such store: {$storeId}");

            return self::INVALID;
        }

        $check = (bool) $this->option('check');
        $done = $balances->rebuild($storeId, !$check);
        $this->line("store {$storeId}: {$done['rows']} balance row(s), {$done['changed']} " . ($check ? 'differ from the ledger' : 'rewritten'));

        return $check && $done['changed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
