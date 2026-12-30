<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Pos\Accounts\PosOwnerAlerts;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K2-S7 (docs/PHASE7_K2_PLAN.md section 5, I-12, I-13): what is still open between couriers and stores, asked when
 * somebody or something leaves: a courier the store's staff, an account RIZQIM, a store the courier app. Whatever the
 * store's flag says. Which couriers and which stores are asked about is read here; the money itself is the
 * CourierCashBook's word alone.
 *
 * Not for a tenant request: it reads across stores (an account's deletion, the control centre).
 */
class OpenCash
{
    public function __construct(private readonly CourierCashBook $book) {}

    /**
     * The stores a person has something open with, one line each: a debt to one store and a credit at another never cancel out.
     *
     * @return list<array{store_id: int, balance: string, held: string}>
     */
    public function ofCourier(int $courierId): array
    {
        // The person's rows at every store: whoever asks about their account may be bound to one of them, or to another
        return TenantRls::asApp(function () use ($courierId) {
            $stores = DB::table('courier_cash_accounts')->where('courier_id', $courierId)->pluck('store_id')
                ->merge(DB::table('deliveries')->where('cash_held_by', $courierId)->distinct()->pluck('store_id'))
                ->merge(DB::table('deliveries')->where('cash_booking', CashBooking::DUE->value)->where('courier_id', $courierId)->distinct()->pluck('store_id'))
                ->map(fn ($id) => (int) $id)->unique()->sort()->values();

            $open = [];
            foreach ($stores as $storeId) {
                $cash = app(TenantContext::class)->runAs($storeId, fn () => $this->book->outstanding($courierId, $storeId));
                if ($cash !== null) {
                    $open[] = ['store_id' => $storeId, 'balance' => $cash['balance'], 'held' => $cash['held']];
                }
            }

            return $open;
        });
    }

    /**
     * The couriers whose cash the store has not settled: an account that is not zero (either way), or the cash of a delivered
     * order that is not in it yet (`cash_booking = due`, counted in `balance` by CourierCashBook::outstanding). Food on the way alone does not count: its order goes on
     * without the app. A former or blocked courier counts like any other.
     *
     * @return list<array{courier_id: int, name: string, balance: string, held: string}>
     */
    public function inStore(int $storeId): array
    {
        $unsettled = $this->unsettled([$storeId])[$storeId];
        $names = $unsettled === [] ? collect() : DB::table('users')->whereIn('id', $unsettled)->pluck('name', 'id');

        return array_map(function (int $id) use ($storeId, $names) {
            $cash = $this->book->outstanding($id, $storeId) ?? ['balance' => '0.00', 'held' => '0.00'];

            return ['courier_id' => $id, 'name' => (string) ($names[$id] ?? "Kuryer {$id}"), 'balance' => $cash['balance'], 'held' => $cash['held']];
        }, $unsettled);
    }

    /**
     * How many couriers inStore() would name, for a page of stores.
     *
     * @param  list<int>  $storeIds
     * @return array<int, int>
     */
    public function counts(array $storeIds): array
    {
        return array_map(fn (array $couriers) => count($couriers), $this->unsettled($storeIds));
    }

    /**
     * A store owes the person: more than the goods they still hold are worth.
     *
     * @param  array{balance: string, held: string, ...}  $cash
     */
    public static function isCredit(array $cash): bool
    {
        return self::net($cash)->isNegative();
    }

    /**
     * What the person owes the store with the goods in their hands counted (section 5, question 2); below zero: the store owes them.
     *
     * @param  array{balance: string, held: string, ...}  $cash
     */
    public static function net(array $cash): Money
    {
        return Money::of($cash['balance'])->plus($cash['held']);
    }

    /**
     * The two sums in a sentence's words: "kuryer do'konga 70 000 so'm qarz, kuryer qo'lida 50 000 so'mlik buyurtma bor".
     *
     * @param  array{balance: string, held: string, ...}  $cash
     */
    public static function words(array $cash): string
    {
        $balance = Money::of($cash['balance']);
        $parts = [];
        if (!$balance->isZero()) {
            $parts[] = $balance->isPositive() ? "kuryer restoranga " . PosOwnerAlerts::sum($balance) . ' qarz' : "restoran kuryerga " . PosOwnerAlerts::sum($balance->abs()) . ' qarz';
        }
        if (!Money::of($cash['held'])->isZero()) {
            // The goods in their hands alone: cash that is not booked yet is in the balance
            $parts[] = "kuryer qo'lida " . PosOwnerAlerts::sum($cash['held']) . 'lik buyurtma bor';
        }

        return implode(', ', $parts);
    }

    /**
     * What the store does about them before the courier can be taken off its staff. Food in hand comes first: what became of it
     * decides whether there is a debt. With the app off there is no page for either (403 `courier_app_off`): the order itself can still
     * be ended, the cash only by RIZQIM's support.
     *
     * @param  array{balance: string, held: string, ...}  $cash
     */
    public static function whatToDo(array $cash, bool $appOn): string
    {
        if (Money::of($cash['held'])->isZero()) {
            return $appOn ? "Avval hisobni yoping, keyin xodimni o'chiring."
                : "Kuryer ilovasi o'chirilgan, hisobni bu yerda yopib bo'lmaydi: RIZQIM yordamiga yozing.";
        }

        return $appOn
            ? "Avval «Kuryerlar» sahifasida shu buyurtma ovqati nima bo'lganini belgilang (restoranga qaytdi yoki yo'qoldi) va hisobni yoping, keyin xodimni o'chiring."
            : "Avval shu buyurtmani yakunlang, keyin xodimni o'chiring. Buyurtma allaqachon bekor qilingan bo'lsa, RIZQIM yordamiga yozing: kuryer ilovasi o'chirilgan paytda uni bu yerda yopib bo'lmaydi.";
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<int, list<int>> courier ids by store, in id order
     */
    private function unsettled(array $storeIds): array
    {
        $by = fn ($query) => $query->whereIn('store_id', $storeIds)->distinct()->get(['store_id', 'courier_id'])
            ->groupBy('store_id')->map(fn ($rows) => $rows->pluck('courier_id')->map(fn ($id) => (int) $id)->all());
        $accounts = $by(DB::table('courier_cash_accounts'));
        $due = $by(DB::table('deliveries')->where('cash_booking', CashBooking::DUE->value)->whereNotNull('courier_id'));

        $found = [];
        foreach ($storeIds as $storeId) {
            $ids = $accounts[$storeId] ?? [];
            $open = $ids === [] ? [] : array_keys(array_filter($this->book->balances($storeId, $ids), fn (string $balance) => !Money::of($balance)->isZero()));
            $open = array_values(array_unique([...$open, ...($due[$storeId] ?? [])]));
            sort($open);
            $found[$storeId] = $open;
        }

        return $found;
    }
}
