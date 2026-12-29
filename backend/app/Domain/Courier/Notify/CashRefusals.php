<?php

namespace App\Domain\Courier\Notify;

use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K2-S5: the pickups the cash limit refused in this request (CourierCash::askTheLimit). The refusal undoes its own
 * transaction, so there is no commit to wait for: the staff are told once everything around it is over, whichever way it
 * ended. Never while a row is locked, never in the way of the answer. Scoped (CourierServiceProvider).
 */
class CashRefusals
{
    /** @var array<string, array{int, int}> order and courier */
    private array $waiting = [];

    public function add(int $orderId, int $courierId): void
    {
        $this->waiting["{$orderId}:{$courierId}"] = [$orderId, $courierId];
        if (DB::transactionLevel() === 0) {
            $this->tell();
        }
    }

    /** After every rollback, of a savepoint too: an outer transaction may still commit, or be rolled back itself (then this comes again). */
    public function rolledBack(): void
    {
        if ($this->waiting !== []) {
            rescue(fn () => DB::afterCommit(fn () => $this->tell()));
        }
    }

    private function tell(): void
    {
        [$waiting, $this->waiting] = [$this->waiting, []];
        foreach ($waiting as [$orderId, $courierId]) {
            rescue(fn () => app(CashNotices::class)->refused($orderId, $courierId));
        }
    }
}
