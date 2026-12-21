<?php

namespace Tests\Feature\Analytics\Customers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Statement\StatementFixtures;

/**
 * T4 step 13: what the customer rollup tests share — stores (with a timezone), customers and orders placed at chosen
 * Tashkent moments (StatementFixtures::moveTo moves the clock; the ledger rows come from the real LedgerService).
 */
trait CustomerRollupFixtures
{
    use StatementFixtures;

    private int $rollupCustomers = 0;

    protected function rollupStore(string $name, ?string $timezone = null): Store
    {
        $store = $this->v2Store($name);
        if ($timezone !== null) {
            $store->forceFill(['timezone' => $timezone])->save();
        }

        return $store->refresh();
    }

    protected function rollupCustomer(array $attributes = []): User
    {
        $n = ++$this->rollupCustomers;

        return User::create($attributes + ['name' => "Mijoz {$n}", 'phone' => '+99893555' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => bcrypt('x')])->refresh();
    }

    /**
     * An order of $customer at $store placed at $tashkent (the clock stays there), delivered unless told otherwise.
     * No ledger rows.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function placed(Store $store, User $customer, string $tashkent, string $total = '100000.00', array $attributes = []): Order
    {
        $this->moveTo($tashkent);

        return $this->financeOrder($store, $attributes + ['user_id' => $customer->id, 'total_price' => $total, 'status' => OrderStatus::DELIVERED])->refresh();
    }

    /** @return list<array<string, mixed>> the table's rows without computed_at, in key order */
    protected function rows(string $table, array $order): array
    {
        $query = DB::table($table);
        foreach ($order as $column) {
            $query->orderBy($column);
        }

        return $query->get()->map(function (object $row) {
            $row = (array) $row;
            unset($row['computed_at']);

            return $row;
        })->all();
    }

    protected function storeRows(): array
    {
        return [$this->rows('store_customer_stats', ['store_id', 'user_id']), $this->rows('store_cohort_stats', ['store_id', 'cohort_month', 'month_offset'])];
    }

    protected function platformRows(): array
    {
        return [$this->rows('platform_customer_stats', ['user_id']), $this->rows('platform_cohort_stats', ['segment', 'cohort_month', 'month_offset'])];
    }

    /** UTC, as the tables store time */
    protected function utc(string $tashkent): string
    {
        return $this->at($tashkent)->utc()->format('Y-m-d H:i:s');
    }
}
