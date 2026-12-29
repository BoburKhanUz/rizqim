<?php

namespace App\Domain\Courier\Cash;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Events\CourierCashChanged;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Phase 7, K2-S3 (docs/PHASE7_PLAN.md 5.4, docs/PHASE7_K2_PLAN.md 2.1): the accounts and their journal. The only writer of
 * `courier_cash_accounts` and `courier_cash_entries`: every line is written under the lock of its account, numbered without
 * a gap, and the balance is the sum of the lines.
 *
 * Lock order: order, delivery, account(s) in ascending courier id, `courier_shifts`, `pos_shifts`. A courier's money never
 * makes anybody wait: quickly() gives up after WAIT.
 */
class CashAccounts
{
    /** The longest wait for one lock */
    public const WAIT = '500ms';

    public const BUSY_TEXT = "Kuryer hisobi band: birozdan keyin qayta urinib ko'ring.";

    /** SQLSTATE: lock not available (lock_timeout), deadlock, serialization failure */
    private const CONTENTION = ['55P03', '40P01', '40001'];

    /** Set for the rest of a transaction in which an account was waited for in vain */
    private const WAITED = 'courier_cash.waited';

    public function __construct(private readonly CashGlance $glance) {}

    /**
     * $work in a transaction (inside another one: a savepoint) whose every wait for a lock ends after WAIT. The
     * lock_timeout of whoever called is put back: a SET LOCAL made in a savepoint that is released would otherwise last until
     * the outer transaction ends (PaymeCashbox::withLockTimeout). What $work locked stays locked until that commit. A failure
     * is rolled back to the savepoint and thrown on, the outer transaction stays usable.
     *
     * One move asks for the account up to three times (before a pickup, when the food changes hands, when it is delivered). Got once,
     * it is held until the commit; waited for in vain once, the rest of that transaction does not wait again (AccountWasBusy):
     * the end of an order is late by one WAIT at the most.
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public function quickly(\Closure $work): mixed
    {
        $this->glance->forget();
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return DB::transaction($work);
        }
        $inside = DB::transactionLevel() > 0;
        try {
            return DB::transaction(function () use ($work, $inside) {
                $now = DB::selectOne("SELECT current_setting('lock_timeout') AS value, current_setting('" . self::WAITED . "', true) AS waited");
                if ($inside && $now->waited === '1') {
                    throw new AccountWasBusy('A courier\'s account was in use a moment ago');
                }
                // Printed as a plain interval: `0`, `7s`, `1500ms`
                $before = (string) $now->value;
                if (preg_match('/^[0-9]{1,9}(us|ms|s|min|h|d)?$/', $before) !== 1) {
                    throw new \UnexpectedValueException("Not a lock_timeout: {$before}");
                }
                DB::statement("SET LOCAL lock_timeout = '" . self::WAIT . "'");
                $result = $work();
                DB::statement("SET LOCAL lock_timeout = '{$before}'");

                return $result;
            });
        } catch (Throwable $e) {
            if ($inside && self::isContention($e) && !$e instanceof AccountWasBusy) {
                // In the caller's transaction, which this ends with; a savepoint of theirs that is rolled back forgets it
                DB::statement('SET LOCAL ' . self::WAITED . " = '1'");
            }

            throw $e;
        }
    }

    /**
     * quickly(), with a lock somebody else kept said as the refusal `busy` (409).
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     *
     * @throws OrderTransitionException
     */
    public function quicklyOrBusy(\Closure $work): mixed
    {
        try {
            return $this->quickly($work);
        } catch (Throwable $e) {
            throw self::isContention($e) ? new OrderTransitionException(self::BUSY_TEXT, 409, CourierCashBook::BUSY) : $e;
        }
    }

    /** Whether the database gave up on a lock. A deadlock inside a savepoint comes wrapped (RevisionPostgresConnection). */
    public static function isContention(Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof AccountWasBusy) {
                return true;
            }
            if ($cause instanceof \PDOException && in_array((string) ($cause->errorInfo[0] ?? $cause->getCode()), self::CONTENTION, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The accounts of these couriers, locked until the commit, the lower courier id first. $make: a courier without one gets
     * it (else they are left out). Inside quickly().
     *
     * @param  list<int|null>  $courierIds
     * @return array<int, CourierCashAccount> by courier id
     */
    public function lock(int $storeId, array $courierIds, bool $make = true): array
    {
        $ids = array_values(array_unique(array_filter($courierIds, fn (?int $id) => $id !== null)));
        sort($ids);
        $locked = [];
        foreach ($ids as $courierId) {
            $account = $this->locked($storeId, $courierId);
            if ($account === null && $make) {
                $this->make($storeId, $courierId);
                $account = $this->locked($storeId, $courierId);
            }
            if ($account !== null) {
                $locked[$courierId] = $account;
            }
        }

        return $locked;
    }

    public function find(int $storeId, int $courierId): ?CourierCashAccount
    {
        return CourierCashAccount::query()->where('store_id', $storeId)->where('courier_id', $courierId)->first();
    }

    /** The row of a courier who has none. Two at once make one. */
    public function make(int $storeId, int $courierId): void
    {
        CourierCashAccount::query()->insertOrIgnore(['store_id' => $storeId, 'courier_id' => $courierId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * One line, and the balance with it. $account was locked by lock().
     *
     * @param  array{branch_id?: int|null, order_id?: int|null, delivery_id?: int|null, handover_id?: int|null, issue_id?: int|null, food_no?: int|null, reverses_id?: int|null, note?: string|null}  $about
     * @param  int  $performedBy  always somebody: an erased account keeps its name by it (AccountEraser::hasStaffHistory)
     */
    public function write(CourierCashAccount $account, CashEntryType $type, Money $amount, int $performedBy, array $about = []): CourierCashEntry
    {
        if ($type->sign() !== null && $amount->compareTo(0) !== $type->sign()) {
            throw new \LogicException("An entry `{$type->value}` of {$amount->toString()}");
        }
        $after = Money::of($account->balance)->plus($amount);
        $entry = CourierCashEntry::create([
            'store_id' => $account->store_id,
            'courier_id' => $account->courier_id,
            'seq' => $account->entries_count + 1,
            'type' => $type,
            'amount' => $amount->toString(),
            'balance_before' => $account->balance,
            'balance_after' => $after->toString(),
            'performed_by' => $performedBy,
        ] + ['note' => self::note($about['note'] ?? null)] + $about);
        $account->update(['balance' => $after->toString(), 'entries_count' => $account->entries_count + 1]);

        return $entry;
    }

    /** Says that an account or a limit changed: once per operation that wrote, after its commit. */
    public function changed(int $storeId, int $courierId): void
    {
        DB::afterCommit(fn () => rescue(fn () => event(CourierCashChanged::of($storeId, $courierId))));
    }

    /** A note as the 255 characters of its column; null: nothing was said. */
    public static function note(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : mb_substr($note, 0, 255);
    }

    private function locked(int $storeId, int $courierId): ?CourierCashAccount
    {
        return CourierCashAccount::query()->where('store_id', $storeId)->where('courier_id', $courierId)
            ->lock(DB::connection()->getDriverName() === 'pgsql' ? 'for no key update' : true)->first();
    }
}
