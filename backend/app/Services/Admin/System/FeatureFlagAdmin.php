<?php

namespace App\Services\Admin\System;

use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Domain\Courier\Staff\CashOutstandingException;
use App\Domain\Courier\Staff\OpenCash;
use App\Domain\Courier\Staff\OwnerCashNotice;
use App\Domain\Courier\Staff\StoreSwitchedOff;
use App\Domain\Delivery\DeliveryPricing;
use App\Features\Features;
use App\Models\Store;
use App\Services\Admin\Customers\CustomerFormat;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

/**
 * P4-31 Tizim → Funksiyalar: the feature flags of App\Features\Features (Laravel Pennant, per store), as the old
 * superadmin page "Feature flaglar" switched them: on or off for one store, or the store back to the defaults (its
 * stored values forgotten). The flags themselves and their defaults live in code.
 *
 * Reads look at Pennant's `features` table directly, so listing never stores a value (Pennant remembers the default
 * the first time a store is checked; such a row is shown as `stored`, the same as a switch).
 */
final class FeatureFlagAdmin
{
    public const FLAG = 'array{name: string, label: string, description: string, default: bool, stores_on: int, stores_off: int, stores_total: int}';

    public const STORE_ROW = 'array{store: array{id: int, name: string, status: string|null}, flags: array<string, array{active: bool, stored: bool}>, courier_app: array{live_deliveries: int, open_shifts: int, cash_outstanding: int}|null, warning?: string}';

    /** Who has unsettled cash with the store: `balance` what they owe it (below zero: it owes them), `held` the goods in their hands */
    public const COURIER_CASH = 'array{courier_id: int, name: string, balance: string, held: string}';

    /** partner_app is on while the alarm shares the ordinary queue */
    public const SHARED_ALARM_QUEUE = "Diqqat: buyurtma signali hozir umumiy navbatda (default) ishlaydi. Navbat 30 soniyadan ko'p kechiksa, signal o'z vaqtida chalinmaydi. Serverdagi `queue` xizmati `alerts` navbatini o'qiyotganini tekshirib, backend/.env da PARTNER_ALERTS_QUEUE=alerts qo'ying.";

    public function __construct(private readonly DeliveryPricing $pricing) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function flags(): array
    {
        $total = Store::query()->count();
        $prefix = $this->scopePrefix();
        $stored = DB::table('features')->whereIn('name', Features::names())->where('scope', 'like', $prefix . '%')
            ->groupBy('name', 'value')->selectRaw('name, value, count(*) as total')->get();

        $rows = [];
        $defaults = Features::defaults();
        foreach (Features::FLAGS as $name => $definition) {
            $default = $defaults[$name] ?? false;
            $on = (int) $stored->where('name', $name)->filter(fn ($row) => $this->decode($row->value))->sum('total');
            $off = (int) $stored->where('name', $name)->reject(fn ($row) => $this->decode($row->value))->sum('total');
            $unstored = max(0, $total - $on - $off);
            $rows[] = [
                'name' => $name,
                'label' => $definition['label'],
                'description' => $definition['description'],
                'default' => $default,
                'stores_on' => min($total, $on + ($default ? $unstored : 0)),
                'stores_off' => min($total, $off + ($default ? 0 : $unstored)),
                'stores_total' => $total,
            ];
        }

        return $rows;
    }

    public function exists(string $flag): bool
    {
        return array_key_exists($flag, Features::FLAGS);
    }

    /**
     * Stores (by name, `q`) with every flag's value for them.
     *
     * @return LengthAwarePaginator<int, Store>
     */
    public function storePage(?string $q, int $perPage): LengthAwarePaginator
    {
        return Store::query()
            ->when(filled($q), fn ($query) => $query->where('name', 'ilike', '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $q) . '%'))
            ->orderBy('name')->orderBy('id')
            ->paginate($perPage, ['id', 'name', 'status']);
    }

    /**
     * @param  iterable<Store>  $stores
     * @return list<array<string, mixed>>
     */
    public function storeRows(iterable $stores): array
    {
        $stores = collect($stores);
        $scopes = $stores->mapWithKeys(fn (Store $store) => [(int) $store->id => Feature::serializeScope($store)]);
        $stored = DB::table('features')->whereIn('name', Features::names())->whereIn('scope', $scopes->values()->all())->get(['name', 'scope', 'value']);

        // Phase 7 (K1): what a store's couriers have in hand, shown before the switch goes off (and what is left after)
        $couriers = StoreSwitchedOff::counts(array_values($stores->map(fn (Store $store) => (int) $store->id)->all()));

        $rows = $stores->map(function (Store $store) use ($scopes, $stored, $couriers) {
            $flags = [];
            foreach (Features::FLAGS as $name => $definition) {
                $row = $stored->first(fn ($row) => $row->name === $name && $row->scope === $scopes[(int) $store->id]);
                $flags[$name] = ['active' => $row !== null ? $this->decode($row->value) : $definition['default'], 'stored' => $row !== null];
            }

            return [
                'store' => ['id' => (int) $store->id, 'name' => (string) $store->name, 'status' => $store->status->value],
                'flags' => $flags,
                'courier_app' => $flags[Features::COURIER_APP]['active'] || array_sum($couriers[(int) $store->id]) > 0 ? $couriers[(int) $store->id] : null,
            ];
        })->values()->all();

        $off = array_filter($rows, fn (array $row) => !$row['flags'][Features::DELIVERY_BY_DISTANCE]['active']);
        $fees = $this->pricing->feesWithoutFlag(array_values(array_map(fn (array $row) => $row['store']['id'], $off)));

        return array_map(function (array $row) use ($fees) {
            $id = $row['store']['id'];
            $warnings = [
                ...($row['flags'][Features::PARTNER_APP]['active'] && config('partner.alerts.queue') === 'default' ? [self::SHARED_ALARM_QUEUE] : []),
                ...(array_key_exists($id, $fees) ? [self::notByDistance($fees[$id])] : []),
            ];

            return $row + ($warnings !== [] ? ['warning' => implode(' ', $warnings)] : []);
        }, $rows);
    }

    /** The store chose prices by the kilometre and the flag is off: what its customers pay instead (null: the zones' prices) */
    private static function notByDistance(?Money $fee): string
    {
        return "Diqqat: bu restoran yetkazishni kilometr bo'yicha narxlaydi, bu funksiya esa o'chiq. Hozir " . match (true) {
            $fee === null => 'xaritadagi hududlar narxi amal qiladi.',
            $fee->isPositive() => 'har bir yetkazish ' . CustomerFormat::words($fee) . ' turadi, masofadan qat\'i nazar.',
            default => "yetkazish hamma uchun BEPUL: restoranning umumiy yetkazish narxi 0 so'm.",
        };
    }

    /**
     * Switches one flag for one store. Answers its value before, and the unsettled cash the courier app was switched off over
     * ($force).
     *
     * @return array{before: bool, cash: list<array{courier_id: int, name: string, balance: string, held: string}>}
     *
     * @throws CashOutstandingException the courier app is not switched off while a courier's cash is not settled
     */
    public function set(Store $store, string $flag, bool $active, bool $force = false): array
    {
        $before = $this->valueFor($store, $flag);
        $switch = fn () => $active ? Feature::for($store)->activate($flag) : Feature::for($store)->deactivate($flag);
        $cash = $flag === Features::COURIER_APP ? $this->switchCourierApp($store, $active, $force, $switch) : [];
        if ($flag !== Features::COURIER_APP) {
            $switch();
        }
        if ($flag === Features::COURIER_GPS && !$active) {
            app(CourierShifts::class)->untrackStore((int) $store->id);
        }

        return ['before' => $before, 'cash' => $cash];
    }

    /**
     * Forgets every stored flag value of the store (it follows the defaults again). Answers the flags that had one, and the
     * unsettled cash the courier app was switched off over ($force).
     *
     * @return array{had: list<string>, cash: list<array{courier_id: int, name: string, balance: string, held: string}>}
     *
     * @throws CashOutstandingException as set()
     */
    public function reset(Store $store, bool $force = false): array
    {
        $had = DB::table('features')->whereIn('name', Features::names())->where('scope', Feature::serializeScope($store))->pluck('name')->map(fn ($name) => (string) $name)->sort()->values()->all();
        $cash = [];
        if ($had !== []) {
            $forget = fn () => Feature::for($store)->forget(Features::names());
            if (in_array(Features::COURIER_APP, $had, true)) {
                $cash = $this->switchCourierApp($store, (bool) (Features::defaults()[Features::COURIER_APP] ?? false), $force, $forget);
            } else {
                $forget();
            }
            // K3: the default is off: nobody of the store is tracked any more
            if (in_array(Features::COURIER_GPS, $had, true)) {
                app(CourierShifts::class)->untrackStore((int) $store->id);
            }
        }

        return ['had' => $had, 'cash' => $cash];
    }

    /**
     * Phase 7: the courier app goes off (K1) with the store's shifts and their keys; the orders stay with their couriers. After
     * the flag: a shift started before this looks is ended, and none is started once the flag is off.
     *
     * K2 (I-12; owner decision of 28.12.2026): not while a courier's cash is not settled, unless forced. Then the store's owners
     * get the list, and the balances stay as they are: nothing is written to them while the app is off. The accounts are locked
     * from the question to the switch, so no hand-over or booking slips in between; an order that is being delivered at that very
     * moment, whose move read the flag before the switch, is still booked after it (as every move of K1 is finished).
     *
     * On again: the deliveries catch up with their orders (StoreSwitchedOff::switchedOn).
     *
     * @param  callable(): mixed  $switch
     * @return list<array{courier_id: int, name: string, balance: string, held: string}> what it was switched off over
     *
     * @throws CashOutstandingException
     */
    private function switchCourierApp(Store $store, bool $active, bool $force, callable $switch): array
    {
        $storeId = (int) $store->id;
        $before = $this->valueFor($store, Features::COURIER_APP);
        if ($active) {
            $switch();
            if (!$before) {
                app(StoreSwitchedOff::class)->switchedOn($storeId);
            }

            return [];
        }

        $cash = DB::transaction(function () use ($storeId, $before, $force, $switch) {
            CourierCashAccount::query()->where('store_id', $storeId)->orderBy('courier_id')->lockForUpdate()->pluck('id');
            // Off already: there is nothing left to refuse
            $cash = $before ? app(OpenCash::class)->inStore($storeId) : [];
            if ($cash !== [] && !$force) {
                throw new CashOutstandingException($cash);
            }
            $switch();

            return $cash;
        });
        app(CourierShifts::class)->signOutStore($storeId);
        if ($cash !== []) {
            // The switch stands whatever becomes of the message; the list is in the audit entry too
            rescue(fn () => app(OwnerCashNotice::class)->switchedOff($storeId, $cash));
        }

        return $cash;
    }

    public function valueFor(Store $store, string $flag): bool
    {
        $value = DB::table('features')->where('name', $flag)->where('scope', Feature::serializeScope($store))->value('value');

        return $value !== null ? $this->decode($value) : (bool) (Features::FLAGS[$flag]['default'] ?? false);
    }

    private function decode(mixed $value): bool
    {
        return json_decode((string) $value, true) === true;
    }

    private function scopePrefix(): string
    {
        // "App\Models\Store|12" without the id (backslashes are LIKE's escape character in PostgreSQL)
        return str_replace('\\', '\\\\', Store::class) . '|';
    }
}
