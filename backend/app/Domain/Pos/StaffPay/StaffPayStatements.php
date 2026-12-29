<?php

namespace App\Domain\Pos\StaffPay;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Shifts\CashMovementType;
use App\Domain\Pos\Shifts\ShiftService;
use App\Domain\Staff\FormerStaff;
use App\Domain\Staff\StoreWorker;
use App\Models\Branch;
use App\Models\PosShift;
use App\Models\StaffPayRule;
use App\Models\StaffPayStatement;
use App\Models\StaffPayStatementLine;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * P6-23: a branch's pay statements ("Hisob-kitob"). One per pay period (the branch's PayPeriod around a chosen
 * date); periods of a branch never overlap.
 *
 *  - draft: computed from the rules and the period's work and sales (StaffPayMetrics, StaffPayCalculator), and
 *    recomputed on demand; a line per person with a rule and any work, sales or events in the period, whoever has
 *    left the store since too, by the role they had (FormerStaff; somebody who worked without a rule is a warning, as are sessions left open); a manual adjustment with a reason survives a
 *    recompute;
 *  - close: recomputed one last time and frozen (the components and metrics are kept as they were);
 *  - reopen (to a draft, with a reason) while no line is paid;
 *  - a closed line is paid once: from an open till shift of the branch (a `wage` cash movement, category payroll, on
 *    that shift, through ShiftService: the drawer must hold it; POST with an Idempotency-Key), or marked paid another
 *    way (bank transfer, card); when every line with money to pay is paid the statement is `paid`.
 *
 * One person has one line, also with a second account after they left and came back (FormerStaff::people).
 *
 * One whose role changed in the period is paid each day by the role of that day (RoleParts): the line has the parts of
 * each role, with its days in their text.
 *
 * Somebody who left (or was away before coming back) has no rule for the days they were not on the staff: a guarantee per
 * period is owed for the others only.
 *
 * payable = gross − advances (wage money given from the till in the period) − tips_paid + adjustment. Review P6 wave 2
 * (S1/C1): `tips_paid` is the tips given to the person from the till in the period (wage movements of category tips),
 * taken off only when the line pays the `tips` part (the tips are in its gross); on a line without it they were the
 * guest's tips, not a wage, and stay 0. Every action is audited.
 */
final class StaffPayStatements
{
    public function __construct(
        private readonly StaffPaySettings $settings,
        private readonly StaffPayRules $rules,
        private readonly StaffPayMetrics $metrics,
        private readonly StaffPayCalculator $calculator,
        private readonly ShiftService $shifts,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * A draft for the branch's pay period holding $date.
     *
     * @throws PosActionException 409 statement_exists | statement_overlaps
     */
    public function create(Branch $branch, string $date, User $actor): StaffPayStatement
    {
        $period = $this->settings->period($branch);
        [$from, $to] = $period->range($date);

        $existing = StaffPayStatement::query()->where('branch_id', $branch->id)->where('period_from', '<=', $to)->where('period_to', '>=', $from)->first();
        if ($existing !== null) {
            $same = $existing->period_from->toDateString() === $from && $existing->period_to->toDateString() === $to;
            throw PosActionException::conflict(
                $same ? 'statement_exists' : 'statement_overlaps',
                $same ? 'Bu davr uchun hisob-kitob allaqachon bor.' : "Bu davr boshqa hisob-kitob davri bilan ustma-ust tushadi.",
                ['statement_uuid' => $existing->uuid],
            );
        }

        try {
            $statement = DB::transaction(function () use ($branch, $period, $from, $to, $actor) {
                $statement = StaffPayStatement::create([
                    'store_id' => $branch->store_id,
                    'branch_id' => $branch->id,
                    'period' => $period->value,
                    'period_from' => $from,
                    'period_to' => $to,
                    'status' => StatementStatus::DRAFT->value,
                    'created_by' => $actor->id,
                ]);
                $this->fill($statement, $branch);
                $this->audit->record('staff_pay.statement_created', $statement, [], [
                    'period' => $period->value, 'from' => $from, 'to' => $to, 'payable_total' => $statement->payable_total,
                ], ['branch_name' => $branch->name], ['actor' => $actor]);

                return $statement;
            });
        } catch (UniqueConstraintViolationException) {
            throw PosActionException::conflict('statement_exists', 'Bu davr uchun hisob-kitob allaqachon bor.');
        }

        return $statement;
    }

    /**
     * @throws PosActionException 409 statement_not_draft
     */
    public function recompute(StaffPayStatement $statement, User $actor): StaffPayStatement
    {
        return DB::transaction(function () use ($statement, $actor) {
            $statement = $this->locked($statement);
            $this->assertDraft($statement);
            $this->fill($statement, Branch::findOrFail($statement->branch_id));
            $this->audit->record('staff_pay.statement_recomputed', $statement, [], ['payable_total' => $statement->payable_total], [], ['actor' => $actor]);

            return $statement;
        });
    }

    /**
     * @throws PosActionException 409 statement_not_draft
     */
    public function close(StaffPayStatement $statement, User $actor): StaffPayStatement
    {
        return DB::transaction(function () use ($statement, $actor) {
            $statement = $this->locked($statement);
            $this->assertDraft($statement);
            $this->fill($statement, Branch::findOrFail($statement->branch_id));
            $statement->forceFill(['status' => StatementStatus::CLOSED->value, 'closed_at' => now(), 'closed_by' => $actor->id])->save();
            $this->settle($statement);
            $this->audit->record('staff_pay.statement_closed', $statement, ['status' => StatementStatus::DRAFT->value], [
                'status' => $statement->status->value, 'gross_total' => $statement->gross_total, 'payable_total' => $statement->payable_total,
            ], [], ['actor' => $actor]);

            return $statement;
        });
    }

    /**
     * @throws PosActionException 409 statement_not_closed | statement_has_payments
     */
    public function reopen(StaffPayStatement $statement, string $reason, User $actor): StaffPayStatement
    {
        return DB::transaction(function () use ($statement, $reason, $actor) {
            $statement = $this->locked($statement);
            if ($statement->status !== StatementStatus::CLOSED) {
                throw PosActionException::conflict('statement_not_closed', 'Faqat yopilgan hisob-kitob qayta ochiladi.');
            }
            if ($statement->lines()->whereNotNull('paid_at')->exists()) {
                throw PosActionException::conflict('statement_has_payments', "To'langan qatori bor hisob-kitob qayta ochilmaydi.");
            }
            $statement->forceFill(['status' => StatementStatus::DRAFT->value, 'closed_at' => null, 'closed_by' => null])->save();
            $this->audit->record('staff_pay.statement_reopened', $statement, ['status' => StatementStatus::CLOSED->value], ['status' => StatementStatus::DRAFT->value], ['reason' => $reason], ['actor' => $actor]);

            return $statement;
        });
    }

    /**
     * @throws PosActionException 409 statement_not_draft
     */
    public function delete(StaffPayStatement $statement, User $actor): void
    {
        DB::transaction(function () use ($statement, $actor) {
            $statement = $this->locked($statement);
            $this->assertDraft($statement);
            $this->audit->record('staff_pay.statement_deleted', $statement, [
                'from' => $statement->period_from->toDateString(), 'to' => $statement->period_to->toDateString(), 'payable_total' => $statement->payable_total,
            ], [], [], ['actor' => $actor]);
            $statement->delete();
        });
    }

    /**
     * A manual adjustment of a draft line (+ or −, so'm), with its reason.
     *
     * @throws PosActionException 409 statement_not_draft, 422 adjustment_reason_required
     */
    public function adjust(StaffPayStatementLine $line, Money $adjustment, ?string $reason, User $actor): StaffPayStatementLine
    {
        if (!$adjustment->isZero() && blank($reason)) {
            throw PosActionException::invalid('adjustment_reason_required', "Tuzatish sababini yozing.");
        }

        return DB::transaction(function () use ($line, $adjustment, $reason, $actor) {
            $statement = $this->locked(StaffPayStatement::findOrFail($line->statement_id));
            $this->assertDraft($statement);
            $line = StaffPayStatementLine::query()->lockForUpdate()->findOrFail($line->id);
            $before = ['adjustment' => $line->adjustment, 'adjustment_reason' => $line->adjustment_reason];
            $line->forceFill([
                'adjustment' => $adjustment->toString(),
                'adjustment_reason' => $adjustment->isZero() ? null : $reason,
                'payable' => self::payable($line->gross, $line->advances, $line->tips_paid, $adjustment),
            ])->save();
            $this->totals($statement);
            $this->audit->record('staff_pay.line_adjusted', $statement, $before, [
                'adjustment' => $line->adjustment, 'adjustment_reason' => $line->adjustment_reason,
            ], ['staff_name' => $line->user_name, 'user_id' => $line->user_id], ['actor' => $actor]);

            return $line;
        });
    }

    /**
     * Pays a line of a closed statement: from an open till shift of the branch (a wage cash movement, category payroll),
     * or marked paid another way.
     *
     * @throws PosActionException
     */
    public function pay(StaffPayStatementLine $line, string $method, ?PosShift $shift, ?string $note, User $actor, ?Closure $applied = null): StaffPayStatementLine
    {
        return DB::transaction(function () use ($line, $method, $shift, $note, $actor, $applied) {
            $statement = $this->locked(StaffPayStatement::findOrFail($line->statement_id));
            if ($statement->status === StatementStatus::DRAFT) {
                throw PosActionException::conflict('statement_not_closed', "Avval hisob-kitobni yoping, keyin to'lang.");
            }
            $line = StaffPayStatementLine::query()->lockForUpdate()->findOrFail($line->id);
            if ($line->paid_at !== null) {
                throw PosActionException::conflict('line_already_paid', "Bu xodimga allaqachon to'langan.");
            }
            $payable = Money::of($line->payable);

            $movementId = null;
            if ($method === 'cash_drawer') {
                if (!$payable->isPositive()) {
                    throw PosActionException::invalid('nothing_to_pay', "To'lanadigan summa yo'q.");
                }
                if ($shift === null || (int) $shift->branch_id !== (int) $statement->branch_id) {
                    throw PosActionException::invalid('shift_not_found', 'Filialning ochiq smenasini tanlang.');
                }
                $movement = $this->shifts->addMovement(
                    $actor,
                    $shift,
                    CashMovementType::WAGE,
                    'payroll',
                    $payable,
                    trim('Ish haqi ' . $statement->period_from->format('d.m') . '–' . $statement->period_to->format('d.m.Y') . ($note !== null && $note !== '' ? ": {$note}" : '')),
                    $line->user_id !== null ? (int) $line->user_id : null,
                    null,
                    null,
                    statementName: (string) $line->user_name,
                );
                $movementId = $movement->id;
            }

            $line->forceFill([
                'paid_at' => now(),
                'paid_by' => $actor->id,
                'paid_method' => $method,
                'paid_note' => $note,
                'cash_movement_id' => $movementId,
            ])->save();
            $this->settle($statement);
            $this->audit->record('staff_pay.line_paid', $statement, [], [
                'user_id' => $line->user_id, 'amount' => $line->payable, 'method' => $method, 'shift_uuid' => $shift?->uuid,
            ], ['staff_name' => $line->user_name, 'note' => $note], ['actor' => $actor]);

            if ($applied) {
                $applied();
            }

            return $line;
        });
    }

    /**
     * (Re)computes the lines of a draft from the rules and the period's metrics.
     */
    private function fill(StaffPayStatement $statement, Branch $branch): void
    {
        $from = $statement->period_from->toDateString();
        $to = $statement->period_to->toDateString();
        $dates = self::dates($from, $to);
        $rules = $this->rules->forBranch($branch, $to);
        $metrics = $this->metrics->collect($branch, $from, $to);

        // The branch's staff, and whoever worked here in the period: bound to another branch now, or gone from the store
        $workers = FormerStaff::people((int) $branch->store_id, [
            ...$this->rules->staff($branch)->pluck('id')->all(), ...array_keys($metrics['days']), ...array_keys($metrics['uncounted_sessions']),
        ], $branch);

        $existing = $statement->lines()->get()->keyBy('user_id');
        $kept = [];
        $warnings = [];
        foreach ($workers as $user) {
            $personDays = $metrics['days'][$user->id] ?? [];
            $uncounted = (int) ($metrics['uncounted_sessions'][$user->id] ?? 0);
            // The last of their paid roles by the last day of work in the period (somebody who has left, or was somebody else
            // since); none of them: an owner, say, who sells too
            $role = null;
            foreach ($personDays !== [] ? array_keys($personDays) : ($uncounted > 0 ? [$to] : []) as $date) {
                foreach ($user->stintsOn((string) $date) as $job => $stint) {
                    if (in_array($stint['role'], StaffPayRules::roles(), true) && ($role === null || [$date, $job] > $role[1])) {
                        $role = [$stint['role'], [$date, $job]];
                    }
                }
            }
            if ($role === null) {
                continue;
            }
            [$role] = $role;

            $days = [];
            $employed = array_fill_keys($user->employedDays($dates, array_keys($personDays)), true);
            foreach ($dates as $date) {
                array_push($days, ...RoleParts::ofDay($user, $rules, $date, $personDays[$date] ?? null, $metrics['parts'][$user->id][$date] ?? [], isset($employed[$date])));
            }
            $anyRule = array_filter($days, fn (array $day) => $day['rule'] !== null) !== [];
            if ($uncounted > 0) {
                $warnings[] = ['type' => 'open_sessions', 'user_id' => (int) $user->id, 'name' => $user->name, 'count' => $uncounted];
            }
            // Also of somebody with a line: one of their roles in the period has none, and its days pay nothing
            $unruled = count(array_unique(array_column($days, 'role'))) > 1 && array_filter($days, fn (array $day) => $day['rule'] === null && $day['worked']) !== [];
            if (!$anyRule || $unruled) {
                $warnings[] = ['type' => 'no_rule', 'user_id' => (int) $user->id, 'name' => $user->name];
            }
            if (!$anyRule) {
                continue;
            }

            $result = $this->calculator->calculate($days, count($dates));
            $advances = $metrics['advances'][$user->id] ?? Money::zero();
            $tipsPaid = self::tipsPaid($days, $metrics['tip_payouts'][$user->id] ?? Money::zero());
            $line = $existing->get($user->id) ?? new StaffPayStatementLine(['statement_id' => $statement->id, 'user_id' => $user->id]);
            // A correction a manager wrote on the line of the account they had before goes with them
            $lines = array_filter(array_map(fn (int $account) => $existing->get($account), $user->accounts));
            $adjustment = Money::sum('0', ...array_map(fn (StaffPayStatementLine $one) => $one->adjustment ?? '0', array_values($lines)));
            $reasons = array_unique(array_filter(array_map(fn (StaffPayStatementLine $one) => $one->adjustment_reason, $lines)));
            $line->forceFill([
                'adjustment_reason' => $reasons !== [] ? mb_substr(implode('; ', $reasons), 0, 500) : null,
                'user_name' => $user->name,
                'role' => $role->value,
                'metrics' => self::summary($days, $personDays, $uncounted, $rules, $user),
                'components' => $result['components'],
                'gross' => $result['gross'],
                'advances' => $advances->toString(),
                'tips_paid' => $tipsPaid->toString(),
                'adjustment' => $adjustment->toString(),
                'payable' => self::payable($result['gross'], $advances, $tipsPaid, $adjustment),
            ])->save();
            $kept[] = $line->id;
        }

        $statement->lines()->whereNotIn('id', $kept)->delete();
        $statement->forceFill(['warnings' => $warnings, 'computed_at' => now(), 'version' => (int) $statement->version + 1]);
        $this->totals($statement);
    }

    /**
     * The tips given to the person from the till that this line pays again, and so takes off: nothing when no day's rule
     * pays tips, all of them when every day's does. When only some do (the role or the rule changed), the tips of the
     * other days were the guests' and no wage: what was given is theirs first.
     *
     * @param  list<array{rule: array{uuid: string, components: list<array<string, mixed>>}|null, tips: Money}>  $days
     */
    private static function tipsPaid(array $days, Money $given): Money
    {
        $pays = fn (array $day) => $day['rule'] !== null && in_array(PayComponentType::TIPS->value, array_column($day['rule']['components'], 'type'), true);
        if (array_filter($days, $pays) === []) {
            return Money::zero();
        }
        $notInWage = Money::sum('0', ...array_map(fn (array $day) => $day['tips'], array_values(array_filter($days, fn (array $day) => !$pays($day)))));

        return Money::max(Money::zero(), $given->minus($notInWage));
    }

    /**
     * @param  list<array<string, mixed>>  $days
     * @param  array<string, array<string, mixed>>  $personDays
     * @param  Collection<int, StaffPayRule>  $rules
     * @return array<string, mixed>
     */
    private static function summary(array $days, array $personDays, int $uncounted, Collection $rules, StoreWorker $user): array
    {
        $minutes = array_sum(array_column($days, 'minutes'));
        $events = 0;
        foreach ($days as $day) {
            $events += array_sum($day['events']);
        }

        return [
            'shifts' => count(array_filter($days, fn ($day) => $day['worked'])),
            'minutes' => $minutes,
            'bills' => array_sum(array_map(fn ($day) => (int) ($day['bills'] ?? 0), $personDays)),
            'sales' => Money::sum(...array_column($days, 'sales'))->toString(),
            'service_charge' => Money::sum(...array_column($days, 'service_charge'))->toString(),
            'events' => $events,
            'tips' => Money::sum(...array_column($days, 'tips'))->toString(),
            'uncounted_sessions' => $uncounted,
            'rules' => array_values(array_unique(array_filter(array_map(fn ($day) => $day['rule']['uuid'] ?? null, $days)))),
            'own_rule' => $rules->contains(fn (StaffPayRule $rule) => in_array($rule->subject, array_map(fn (int $account) => 'user:' . $account, $user->accounts), true)),
        ];
    }

    /**
     * gross − advances − tips paid from the till + adjustment.
     */
    private static function payable(Money|string $gross, Money|string $advances, Money|string $tipsPaid, Money|string $adjustment): string
    {
        return Money::of($gross)->minus($advances)->minus($tipsPaid)->plus($adjustment)->toString();
    }

    private function totals(StaffPayStatement $statement): void
    {
        $lines = $statement->lines()->get(['gross', 'payable']);
        $statement->forceFill([
            'gross_total' => Money::sum(...$lines->pluck('gross')->all())->toString(),
            'payable_total' => Money::sum(...$lines->pluck('payable')->all())->toString(),
        ])->save();
    }

    /**
     * paid_total, and `paid` once every line with money to pay is paid.
     */
    private function settle(StaffPayStatement $statement): void
    {
        $lines = $statement->lines()->get(['payable', 'paid_at']);
        $paid = Money::sum(...$lines->whereNotNull('paid_at')->pluck('payable')->all());
        $open = $lines->filter(fn (StaffPayStatementLine $line) => $line->paid_at === null && Money::of($line->payable)->isPositive())->count();
        $statement->forceFill([
            'paid_total' => $paid->toString(),
            'status' => $open === 0 && $lines->whereNotNull('paid_at')->isNotEmpty() ? StatementStatus::PAID->value : $statement->status->value,
        ])->save();
    }

    private function locked(StaffPayStatement $statement): StaffPayStatement
    {
        return StaffPayStatement::query()->lockForUpdate()->findOrFail($statement->id);
    }

    /**
     * @throws PosActionException
     */
    private function assertDraft(StaffPayStatement $statement): void
    {
        if ($statement->status !== StatementStatus::DRAFT) {
            throw PosActionException::conflict('statement_not_draft', "Hisob-kitob yopilgan: o'zgartirish uchun avval qayta oching.");
        }
    }

    /**
     * @return list<string>
     */
    private static function dates(string $from, string $to): array
    {
        $dates = [];
        for ($day = CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC'); $day->format('Y-m-d') <= $to; $day = $day->addDay()) {
            $dates[] = $day->format('Y-m-d');
        }

        return $dates;
    }
}
