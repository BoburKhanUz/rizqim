<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Cash\NullCashBook;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K2-S7: a courier with something open at a store. The account rows are written directly; what is asked of the
 * money goes through the bound CourierCashBook. While that is the NullCashBook (K2-S3 keeps the couriers' cash, in parallel)
 * a small double answers from the same rows by the contract's words; once the real book is bound, the tests run on it.
 */
trait OpenCashFixtures
{
    /** The courier's balance at a store (theirs, by default): above zero they owe it, below zero it owes them. */
    protected function balance(User $courier, string $balance, ?int $storeId = null): CourierCashAccount
    {
        return CourierCashAccount::query()->updateOrCreate(['store_id' => $storeId ?? $courier->store_id, 'courier_id' => $courier->id], ['balance' => $balance]);
    }

    protected function useCashBook(): void
    {
        if (!app(CourierCashBook::class) instanceof NullCashBook) {
            return;
        }
        $this->app->instance(CourierCashBook::class, new class implements CourierCashBook
        {
            public function active(): bool { return true; }

            public function beforePickup(Order $order, Delivery $delivery, int $courierId, ?DeliveryOp $op, bool $override): void {}

            public function moved(Delivery $delivery, ?int $from, ?int $to): void {}

            public function delivered(Order $order, Delivery $delivery, ?User $actor, bool $writtenOff = false): void {}

            public function closedUnseen(Delivery $delivery, int $holder, string $amount): void
            {
                if (Money::of($amount)->isZero()) {
                    return;
                }
                $delivery->update(['cash_booking' => CashBooking::REVIEW]);
                CourierSyncIssue::create(['store_id' => $delivery->store_id, 'branch_id' => $delivery->branch_id, 'courier_id' => $holder, 'delivery_id' => $delivery->id,
                    'type' => CourierOpType::DELIVERED, 'reason' => CourierIssueReason::CASH_UNSETTLED, 'payload' => ['amount' => $amount]]);
            }

            public function lost(Delivery $delivery, User $staff, ?string $note): void {}

            public function settledIssue(CourierSyncIssue $issue, CourierIssueDecision $decision, User $staff): void {}

            public function summary(int $storeId, int $courierId): ?array { return null; }

            public function dueAtPickup(Order $order, Delivery $delivery, int $courierId): string { return '0.00'; }

            public function outstanding(int $courierId, ?int $storeId = null): ?array
            {
                $of = fn (string $table) => DB::table($table)->when($storeId !== null, fn ($query) => $query->where('store_id', $storeId));
                $balance = Money::of((string) $of('courier_cash_accounts')->where('courier_id', $courierId)->sum('balance'));
                $held = Money::of((string) $of('deliveries')->where('cash_held_by', $courierId)->sum('cash_held_amount'))
                    ->plus((string) $of('deliveries')->where('courier_id', $courierId)->where('cash_booking', CashBooking::DUE->value)->sum('cash_to_collect'));

                return $balance->isZero() && $held->isZero() ? null : ['balance' => $balance->toString(), 'held' => $held->toString()];
            }

            public function balances(int $storeId, array $courierIds): array
            {
                $balances = DB::table('courier_cash_accounts')->where('store_id', $storeId)->whereIn('courier_id', $courierIds)->pluck('balance', 'courier_id');
                $answer = [];
                foreach ($courierIds as $id) {
                    $answer[$id] = Money::of($balances[$id] ?? '0')->toString();
                }

                return $answer;
            }
        });
    }
}
