<?php

namespace App\Domain\Staff;

use App\Enums\UserRole;

/**
 * One person as one store knows them: at work there now, gone, or gone and back. Built by FormerStaff.
 */
final class StoreWorker
{
    /**
     * @param  UserRole|null  $current  their role now; null: they do not work here any more
     * @param  list<array{until: string, role: UserRole}>  $past  the jobs that ended, the oldest first; `until` is the store's date they left
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?UserRole $current,
        public readonly array $past = [],
    ) {}

    /** The role they had on a business date: the job that ended on it or after it, else the one they have now, else their last. */
    public function roleOn(string $date): UserRole
    {
        foreach ($this->past as $job) {
            if ($job['until'] >= $date) {
                return $job['role'];
            }
        }

        return $this->current ?? $this->past[array_key_last($this->past)]['role'];
    }
}
