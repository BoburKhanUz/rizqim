<?php

namespace App\Domain\Staff;

use App\Domain\Courier\Earnings\StoreEarnings;
use App\Domain\Pos\Setup\PosModule;
use App\Domain\Pos\Setup\PosModules;
use App\Domain\Pos\Shifts\BusinessDay;
use App\Domain\Pos\StaffPay\StaffPayMetrics;
use App\Domain\Pos\StaffPay\StaffPayRules;
use App\Domain\Pos\StaffPay\StatementStatus;
use App\Models\Branch;
use App\Models\StaffPayStatement;
use App\Models\StaffPayStatementLine;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * What a store still owes one of its people for their work, as somebody about to take them off the staff list has to know
 * it. It holds nothing back: their pay goes on after they have left (FormerStaff).
 */
final class UnpaidWork
{
    public const SHAPE = 'array{statements: string, not_counted_from: string|null, courier_earnings: string}';

    /** How far back work is looked for in a branch that has never closed a statement: two pay periods and a little */
    private const LOOK_BACK_DAYS = 62;

    public function __construct(
        private readonly PosModules $modules,
        private readonly StaffPayMetrics $metrics,
        private readonly StaffPayRules $rules,
        private readonly StoreEarnings $earnings,
    ) {}

    /**
     * `statements`: what the closed pay statements say and nobody has paid. `not_counted_from`: the first day of work, paid
     * by some rule, that is on no closed statement yet; null: none. `courier_earnings`: what they earned by delivering and
     * nobody has marked as paid (StoreEarnings).
     *
     * @return array{statements: string, not_counted_from: string|null, courier_earnings: string}
     */
    public function of(User $employee): array
    {
        $storeId = (int) $employee->store_id;
        $worker = FormerStaff::people($storeId, [(int) $employee->id])[(int) $employee->id] ?? null;
        $accounts = $worker->accounts ?? [(int) $employee->id];
        $unpaid = StaffPayStatementLine::query()->whereIn('user_id', $accounts)->whereNull('paid_at')->where('payable', '>', 0)
            ->whereHas('statement', fn ($query) => $query->where('store_id', $storeId)->where('status', '<>', StatementStatus::DRAFT->value))->pluck('payable')->all();

        $days = [];
        foreach ($worker !== null ? Branch::query()->where('store_id', $storeId)->orderBy('id')->get() : [] as $branch) {
            $days[] = $this->firstNotCounted($branch, $worker);
        }
        $days = array_filter($days);

        return ['statements' => Money::sum('0', ...$unpaid)->toString(), 'not_counted_from' => $days !== [] ? min($days) : null,
            'courier_earnings' => Money::sum('0', ...array_map(fn (int $account) => $this->earnings->unpaid($storeId, $account), $accounts))->toString()];
    }

    private function firstNotCounted(Branch $branch, StoreWorker $worker): ?string
    {
        $today = BusinessDay::of($branch);
        $rules = $this->modules->enabled($branch, PosModule::STAFF_PAY) ? $this->rules->forBranch($branch, $today) : null;
        if ($rules === null || $rules->isEmpty()) {
            return null;
        }
        $from = CarbonImmutable::parse($today)->subDays(self::LOOK_BACK_DAYS)->toDateString();
        $counted = StaffPayStatement::query()->where('branch_id', $branch->id)->where('status', '<>', StatementStatus::DRAFT->value)->where('period_to', '>=', $from)
            ->get(['period_from', 'period_to'])->map(fn (StaffPayStatement $statement) => [$statement->period_from->toDateString(), $statement->period_to->toDateString()]);
        $worked = array_keys($this->metrics->collect($branch, $from, $today)['days'][$worker->id] ?? []);
        sort($worked);
        foreach ($worked as $day) {
            if (!$counted->contains(fn (array $period) => $period[0] <= $day && $day <= $period[1]) && StaffPayRules::anyEffective($rules, $worker, $day)) {
                return $day;
            }
        }

        return null;
    }
}
