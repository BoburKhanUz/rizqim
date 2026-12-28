<?php

namespace App\Services\Auth;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Models\Delivery;
use App\Enums\UserRole;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;

/**
 * The staff seats a Telegram id holds in OTHER stores than an invite's, as an invite sees them (audit S1 and its
 * review):
 *
 * - a LIVE seat refuses the invite (InviteRefusedException::ANOTHER_STORE): the store works (it exists and is switched
 *   on, stores.is_active: the rule the Telegram sign-in itself uses for staff) and the person is not blocked there.
 *   Its owner takes the person off the staff list first. A store that only owes money (payment_required,
 *   finance_hold) is switched on: its till works and so does the seat. An OWNER's seat is always live, whatever
 *   became of the store: an invite never takes an owner out of their store.
 * - a STALE seat does not refuse: the store is deleted or switched off (nobody is left to take the person out), or
 *   the person is blocked on that seat (they cannot use it). Without this such a person could never accept an
 *   invite again. A stale seat is released when the invite is applied (release()). Not yet stale: the seat of a blocked
 *   courier who has a delivery that is not over in a store that still works (Phase 7: the owner's delete refuses it too,
 *   Delivery::unfinishedWith). The store gives the order to somebody else or ends it first. Nor the seat of a blocked courier
 *   whose cash that store has not settled (K2, I-13; whatever its flag says: CourierCashBook::outstanding): a release would
 *   take them off the list of those the store still has to square up with. In a store that is gone the account just stays.
 *
 * A seat in the invite's own store is not looked at here (the invite gives that account its role).
 */
final class InviteSeats
{
    public const STORE_INACTIVE = 'store_inactive';

    public const BLOCKED = 'blocked';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The refusal when $telegramId holds a live seat in another store than $invite's, or null.
     */
    public static function refusal(User $invite, string $telegramId): ?InviteRefusedException
    {
        return self::refusalOf(self::others($invite, $telegramId));
    }

    /**
     * @param  Collection<int, User>  $seats
     */
    private static function refusalOf(Collection $seats): ?InviteRefusedException
    {
        $live = $seats->first(fn (User $seat) => self::staleReason($seat) === null);
        if ($live === null) {
            return null;
        }
        // Held by the cash alone: said in its own words, the person is off the list as soon as it is settled
        $cash = $live->role !== UserRole::OWNER && $live->isBlocked() && !Delivery::unfinishedWith($live) ? self::openCash($live) : null;

        return new InviteRefusedException(InviteRefusedException::ANOTHER_STORE, $cash);
    }

    /**
     * Releases the stale seats of $telegramId, for an invite that is being applied. Call it inside the transaction
     * that applies the invite, after the refusal was ruled out: the rows are read again under their locks (FOR
     * UPDATE, in id order), and a seat that is live after all (a store switched back on meanwhile) refuses the invite
     * there and then, with nothing released.
     *
     * A release is the employee delete's own path for a person with history (User::retireFromStore): the customer
     * role; no store, branch, staff code, PIN or session. The users row stays, so everything that names it (orders,
     * shifts, payments, the audit journal) keeps its name; so does a block on it (blocked_at is not touched: the
     * person's new seat is another row, as an invite has always made it). Each release is written to the old
     * store's journal (`staff.seat_released`).
     *
     * @return int seats released
     *
     * @throws InviteRefusedException
     */
    public function release(User $invite, string $telegramId): int
    {
        $seats = self::others($invite, $telegramId, lock: true);
        if ($refusal = self::refusalOf($seats)) {
            throw $refusal;
        }

        foreach ($seats as $seat) {
            $before = ['role' => $seat->role->value, 'store_id' => $seat->store_id, 'branch_id' => $seat->branch_id];
            $context = ['actor' => $seat, 'device' => null, 'store_id' => $seat->store_id, 'branch_id' => $seat->branch_id];
            $meta = [
                'reason' => self::staleReason($seat),
                'staff_name' => $seat->name,
                'invited_to_store_id' => $invite->store_id,
                'invited_role' => $invite->role->value,
            ];

            $seat->retireFromStore();

            $this->audit->record('staff.seat_released', $seat, $before, ['role' => UserRole::CUSTOMER->value, 'store_id' => null, 'branch_id' => null], $meta, $context);
        }

        return $seats->count();
    }

    /**
     * Why the seat does not count, or null for a live one.
     */
    private static function staleReason(User $seat): ?string
    {
        if ($seat->role === UserRole::OWNER) {
            return null;
        }
        // Round 2 review: gone for good only. A soft-deleted store is not found (the model's scope); a suspended or
        // rejected one is closed by the team. A store waiting to be activated (pending, under review: `is_active`
        // false) or switched off for a while still has its staff: that seat is live, an invite elsewhere is refused
        $status = Store::query()->whereKey($seat->store_id)->value('status');
        $status = $status instanceof \BackedEnum ? $status->value : $status;

        $gone = $status === null || in_array($status, [\App\Enums\StoreStatus::SUSPENDED->value, \App\Enums\StoreStatus::REJECTED->value], true);
        if ($seat->blocked_at !== null) {
            // Nobody is left in a store that is gone to sort a delivery or the cash out: it holds nobody back
            return $gone || (!Delivery::unfinishedWith($seat) && self::openCash($seat) === null) ? self::BLOCKED : null;
        }

        return $gone ? self::STORE_INACTIVE : null;
    }

    /**
     * @return array{balance: string, held: string}|null
     */
    private static function openCash(User $seat): ?array
    {
        return app(CourierCashBook::class)->outstanding((int) $seat->id, (int) $seat->store_id);
    }

    /**
     * @return Collection<int, User>
     */
    private static function others(User $invite, string $telegramId, bool $lock = false): Collection
    {
        return User::query()
            ->where('telegram_id', $telegramId)
            ->where('id', '!=', $invite->id)
            ->whereNotNull('store_id')
            ->where('store_id', '!=', $invite->store_id)
            ->where('role', '!=', UserRole::CUSTOMER->value)
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();
    }
}
