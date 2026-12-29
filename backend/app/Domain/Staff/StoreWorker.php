<?php

namespace App\Domain\Staff;

use App\Enums\UserRole;

/**
 * One person as one store knows them: at work there now, gone, or gone and back, and the roles they had. Built by
 * FormerStaff.
 *
 * A job is one role held without a break. It ends when the person leaves the store, or (`changed`) when their role is
 * changed and the next job begins at that moment. A day belongs to the job that ended on it, except that the day of a
 * change is of both, before and after its moment (stintsOn).
 *
 * @phpstan-type Job array{until: string, at: int, changed: bool, role: UserRole, account: int, from: string|null}
 * @phpstan-type Stint array{role: UserRole, account: int, from: int|null, to: int|null}
 */
final class StoreWorker
{
    /** @var list<int> every account of theirs in this store, $id among them (FormerStaff::people) */
    public readonly array $accounts;

    /**
     * @param  UserRole|null  $current  their role now; null: they do not work here any more
     * @param  list<Job>  $past  the jobs that ended, the oldest first; `until` is the store's date of the end (a branch's
     *         business day where one is given) and `at` its moment, `account` the users row they had then, `from` the day
     *         that account was made for them, where it is known to be the start of the job
     * @param  string|null  $since  `from` of the job they have now
     * @param  list<int>  $accounts
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?UserRole $current,
        public readonly array $past = [],
        public readonly ?string $since = null,
        array $accounts = [],
    ) {
        $this->accounts = $accounts !== [] ? $accounts : [$id];
    }

    /** They left the store once, whether they are back or not. */
    public function hasLeft(): bool
    {
        return array_filter($this->past, fn (array $job) => !$job['changed']) !== [];
    }

    /**
     * Which of the $dates they were on the store's staff: until the day they left, that day included, and again from the
     * day they were back. Of an account that was given its seat back nobody wrote down when: the first day anything
     * happened on, or all of a period that began after they had left.
     *
     * @param  non-empty-list<string>  $dates  one after another
     * @param  list<string>  $active  the days among them with work, sales or money of theirs
     * @return list<string>
     */
    public function employedDays(array $dates, array $active): array
    {
        $days = [];
        $left = null;
        $changed = false;
        foreach ([...$this->past, ...($this->current !== null ? [['until' => null, 'from' => $this->since, 'changed' => false]] : [])] as $job) {
            $since = $job['from'] ?? $left;
            if ($job['from'] === null && $left !== null && !$changed && $left >= $dates[0]) {
                $after = array_filter($active, fn (string $day) => $day > $left);
                $since = $after !== [] ? min($after) : null;
            }
            foreach ($dates as $date) {
                if (($job['until'] === null || $date <= $job['until']) && ($left === null || ($since !== null && $date > $left && $date >= $since))) {
                    $days[] = $date;
                }
            }
            [$left, $changed] = [$job['until'], $job['changed']];
        }

        return $days;
    }

    /** The role they had on a business date (on the day of a change: the one it began with). */
    public function roleOn(string $date): UserRole
    {
        $stints = $this->stintsOn($date);

        return reset($stints)['role'];
    }

    /**
     * What they were on a business date, by the number of the job: the one that ended on it or after it, else the one they
     * have now, else their last; and on the day of a change each of its roles, `from` and `to` the moments between which
     * it was held (null: before and after this day).
     *
     * @return non-empty-array<int, Stint>
     */
    public function stintsOn(string $date): array
    {
        $index = 0;
        while (isset($this->past[$index]) && $this->past[$index]['until'] < $date) {
            $index++;
        }
        if (!isset($this->past[$index]) && $this->current === null && $this->past !== []) {
            $index = count($this->past) - 1;
        }

        $stints = [];
        $from = null;
        while (true) {
            $job = $this->past[$index] ?? null;
            $next = $job !== null && $job['changed'] && $job['until'] === $date && (isset($this->past[$index + 1]) || $this->current !== null);
            $stints[$index] = ['role' => $job['role'] ?? $this->current ?? UserRole::CUSTOMER, 'account' => $job['account'] ?? $this->id, 'from' => $from, 'to' => $next ? $job['at'] : null];
            if (!$next) {
                return $stints;
            }
            $from = $job['at'];
            $index++;
        }
    }

    /** The number of the job (stintsOn) a moment of a business date falls in; null: a day of several, and no moment to tell by. */
    public function jobAt(string $date, ?int $moment): ?int
    {
        $stints = $this->stintsOn($date);
        foreach ($stints as $index => $stint) {
            if (count($stints) === 1 || ($moment !== null && ($stint['to'] === null || $moment < $stint['to']))) {
                return $index;
            }
        }

        return null;
    }

    /**
     * The role and the account of a job, by its number.
     *
     * @return array{role: UserRole, account: int}
     */
    public function job(int $index): array
    {
        return ['role' => $this->past[$index]['role'] ?? $this->current ?? UserRole::CUSTOMER, 'account' => $this->past[$index]['account'] ?? $this->id];
    }
}
