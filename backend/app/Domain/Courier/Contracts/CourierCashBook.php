<?php

namespace App\Domain\Courier\Contracts;

use App\Domain\Courier\Deliveries\DeliveryOp;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Models\Order;
use App\Models\User;

/**
 * Phase 7, wave K2 (docs/PHASE7_K2_PLAN.md 2.4, docs/PHASE7_PLAN.md 5.3, 5.4): the courier's cash account as the code of
 * wave K1 sees it. K2-S0 wrote this and every call; K2-S3 implements it (App\Domain\Courier\Cash) and changes one bind line of
 * CourierServiceProvider. Until then NullCashBook is bound and no answer, no row and no query differs from wave K1.
 *
 * B: the account's balance (what the courier owes the store). H: the goods in their hands, never stored: the sum of
 * `deliveries.cash_held_amount` over `cash_held_by`, and what the rows with `cash_booking = due` still wait for. L: the
 * limit (the account's, else the store's).
 *
 * Where it runs. Every method but the three readers is called inside the transaction of the move, with the order's row and
 * the delivery's row locked (OrderStatusService::transition or ::locked; DeliveryWriter::of). Lock order: order, delivery
 * (FOR NO KEY UPDATE), account(s) in ascending courier id, `courier_shifts`, `pos_shifts`: every call site below comes
 * before the first lock of a courier's shift. An implementation waits for an account at most 500 ms (SET LOCAL
 * lock_timeout inside a savepoint) and puts the former lock_timeout back.
 *
 * A row whose `courier_kind` is not `own` is nobody's here: every method leaves it alone (7B).
 *
 * The store's flag: the writers are called in a store with the `courier_app` flag only, but moved() and closedUnseen(), which
 * also follow a store that switched it off (StoreSwitchedOff::reconcile). outstanding() and balances() never ask for it.
 */
interface CourierCashBook
{
    /** `reason` of the refusal (409) when another money action holds the account: the caller tries again. POST /courier/sync answers it as `retry` */
    public const BUSY = 'busy';

    /** `reason` of the refusal (409) of a pickup above the limit; its data: `due`, what the courier pays in first (a decimal string) */
    public const CASH_LIMIT = 'cash_limit';

    /**
     * Whether the courier's cash is kept at all. False (NullCashBook): what K2 adds to the routes of K1 stays off, i.e. the second
     * permission of `override_limit`, of `result: lost` and of the `cash_*` decisions, and `cash_balance` in the live list.
     * Reads nothing: a constant of the implementation.
     *
     * Called from: StaffDeliveries::pickup() and returned(), StaffIssues::resolve(), StaffCouriers::live(), RetryCourierCashBookings.
     */
    public function active(): bool;

    /**
     * The food is about to go into $courierId's hands (nothing of it is written yet: $delivery still says who holds it, if
     * anybody). Locks the account of $courierId and of $delivery->cash_held_by, and makes the row of an account that has none.
     * Not looked at: an amount of 0, a courier who holds this food already, a holder of courier_cash.manage.
     *
     * Above the limit:
     *  - an online pickup ($op null, or neither `offline` nor `filled`) is refused: OrderTransitionException(409,
     *    CASH_LIMIT, data `due`), and the whole move is rolled back. The caller adds `assign_first`, `courier_id` and
     *    `delivery_uuid` (null when this move made the delivery: it is rolled back with the move);
     *  - $override (a person with courier_cash.manage, checked by the caller): it passes, one `courier_cash.limit_overridden` audit;
     *  - `offline` or `filled`: the food left already. NEVER refused: one `over_limit` issue.
     *
     * Food that was written off as lost and is handed over by the same courier after all (a `filled` step of a row that is out, no
     * pickup of theirs since the `goods_lost`) is in B already: its goods are not added to what is compared with L, so that nobody is
     * said to be above the limit by the same food twice. What leaves the store after a loss, or is taken over on the way, was cooked
     * again: it is asked about as any other food, also of the courier who lost the first one, and dueAtPickup() says the same.
     *
     * An account that stays locked: OrderTransitionException(409, BUSY), but not for a `filled` step: that one goes on without
     * the check, because its move may be the end of the order (a `delivered` never fails for a courier's money).
     *
     * Called from, always before the row is saved:
     *  - CourierDeliveryTracker::pickUp(): every move of the order to "on its way" (sync, Mini App, Telegram, staff);
     *  - CourierDeliveryTracker::deliver(): a delivery handed over by a courier who does not hold it on paper (the pickup, or the
     *    confirmation of a hand-over, was skipped), as a `filled` step;
     *  - DeliveryMoves::takeOver(): the new courier of a hand-over on the way has the food (CourierSync::pickedUp and confirmHandover);
     *  - DeliveryMoves::tookCancelledFood(): a `picked_up` that came after the cancellation, as a `filled` step.
     * Not from DeliveryAdoption (the app was off: nobody can be refused any more, and it opens no issue): only moved().
     *
     * Not in DeliveryTracker::guard(): that one is also asked without a lock what a screen should not offer
     * (OrderStatusService::deliveryRefuses), and "on its way" must stay on the screen for the staff to read what is due.
     *
     * @throws \App\Services\Order\OrderTransitionException
     */
    public function beforePickup(Order $order, Delivery $delivery, int $courierId, ?DeliveryOp $op, bool $override): void;

    /**
     * `cash_held_by` or `cash_held_amount` of $delivery has just been written: from $from's hands (null: nobody's) into $to's; the same
     * person when only the amount changed. Locks both accounts (beforePickup() may hold them already) until the commit, so
     * that no hand-over or payout counts the goods twice or not at all. Writes no entry. NEVER throws: an account that stays
     * locked is only reported, H is read from the rows.
     *
     * Called from one place, DeliveryWriter::save(), for every change, whoever makes it: a pickup, a take-over, food taken
     * after a cancellation, a hand-over to the customer, a return the staff confirmed, and what DeliveryAdoption finds.
     * Nothing else may write the two columns (tests/Feature/Courier/CashCallSitesTest).
     */
    public function moved(Delivery $delivery, ?int $from, ?int $to): void;

    /**
     * The order was handed over. The row is saved: state delivered, `cash_to_collect` and `pay_mode` as they were at the door,
     * `cash_held_*` empty. Books `collected` (and `fee_kept`; `handover` with source `self` for a holder of courier_cash.manage)
     * in a savepoint and marks the row (`cash_booking`, `cash_booked_at`). NEVER throws: what fails leaves
     * `cash_booking = due`, written before the savepoint, and RetryCourierCashBookings books it, by who the courier was at the door
     * (CashOfDelivery::DUE, on the journal's `delivered` line, which is there already). Nothing to book (no cash, another
     * courier_kind): `cash_booking` stays null.
     *
     * `collected` is the same whatever was lost before. $writtenOff: the food that was delivered (`food_no`) had been written off as lost.
     * Its `goods_lost` is taken back, by an `adjustment` that names it (`reverses_id`), and an issue `lost_then_delivered` asks whether it was
     * found at all, or was another one.
     *
     * No cash is not nothing to book: in the mode `delivery_fee` an order paid online books `fee_kept` alone, with no `collected`
     * before it (the store owes the courier their fee), and its row is `due` and `booked` as any other.
     *
     * The marks go on $delivery itself, the instance passed in, also when the savepoint was rolled back (`due` again, clean):
     * the caller reads `cash_booking` from it right after (the shift's `cash_collected`).
     *
     * Called from CourierDeliveryTracker::deliver() only, before the courier's shift is locked. $actor: who made the move.
     */
    public function delivered(Order $order, Delivery $delivery, ?User $actor, bool $writtenOff = false): void;

    /**
     * While the app was off $holder lost goods worth $amount on paper: the row, saved already, holds nothing any more, and nobody
     * said what became of them. Goods never leave an account without a word (I-12): one `cash_unsettled` issue for $holder in
     * every case, never an entry. An amount of 0: nothing. NEVER throws.
     *
     *  - The row is final (the order ended; also with another courier): `cash_booking = review` too, for the cash of this row is what is
     *    asked about. Decisions: `cash_kept` (booked for $holder), `cash_settled`.
     *  - It is not (the order was let go of, or is another courier's now and has yet to leave): the row goes on, its `cash_booking`
     *    is not touched, and whoever delivers it is booked as ever. StaffIssues offers `cash_settled` alone; what $holder
     *    really owes is a charge by hand (POST /dispatch/cash/{courier_id}/charge). `cash_kept` would take the one `collected` a
     *    delivery has from the courier who delivers it.
     *
     * One open issue per delivery and reason (SyncIssues): a second call joins it. `payload.held` lists every call as
     * {courier_id, amount}, for the row forgets both; where the row is final now, the issue's `courier_id` becomes $holder.
     *
     * Called from DeliveryAdoption::letGo() only: by close(), by release(), and by take() for food nobody has seen leave. When the
     * order is on its way with another courier the goods go over to them on paper instead (moved()), without an issue.
     */
    public function closedUnseen(Delivery $delivery, int $holder, string $amount): void;

    /**
     * The staff say the food did not come back: `goods_lost` for whoever holds it ($delivery->cash_held_by, not courier_id), with an
     * audit; one for every food of the order that was lost. The row is not touched yet: it still says who and how much; the caller
     * empties it next (DeliveryMoves::confirmReturn), in the same transaction, and writes `return_confirmed` with `result: lost` in the
     * journal: by it the next food is told from this one.
     *
     * May refuse with BUSY. An amount of 0 (an order paid online): no entry, the audit alone; what the store wants for that
     * food is a charge by hand.
     *
     * Called from StaffDeliveries::returned() (`result: lost`), the permission courier_cash.manage checked, only while active() and
     * while somebody holds the food: with `cash_held_by` null the caller refuses `lost` itself (409 `invalid_state`).
     *
     * @throws \App\Services\Order\OrderTransitionException
     */
    public function lost(Delivery $delivery, User $staff, ?string $note): void;

    /**
     * An issue is being closed with a decision about cash (CourierIssueDecision::isAboutCash): `cash_kept` books `collected`; all
     * three let go of the goods on paper (through DeliveryWriter::save). The issue's row is locked and not updated yet. May refuse.
     *
     * One case lets go of nothing: `cash_settled` of a `cash_unsettled` whose row is not in `review` (closedUnseen()). The goods
     * $issue->courier_id had are off the paper already, and whoever `cash_held_by` names now is another courier with the food in hand.
     *
     * `cash_kept` and `cash_returned` say that the customer got the food from $issue->courier_id, and where their cash is: with this
     * courier, or back with the customer. What the accounts say otherwise is taken back, on anybody's: the loss of that very food, the
     * cash of the order on another account, a charge by hand for the same sum made while the issue was open. Then `cash_kept` books
     * `collected`, unless it is there. Of a `lost_then_delivered` both say "not the lost one, another": the loss is put back.
     * `cash_kept` of an order with no cash and no fee the courier keeps: 422 `decision_not_allowed`, and the issue stays open.
     *
     * Another courier's other food stays with them on paper (DeliveryFoods::handedOver).
     *
     * Called from StaffIssues::resolve(), the permission courier_cash.manage checked, only while active() and for an issue with an order.
     *
     * @throws \App\Services\Order\OrderTransitionException
     */
    public function settledIssue(CourierSyncIssue $issue, CourierIssueDecision $decision, User $staff): void;

    /**
     * `cash` of GET /courier/me. Null: nothing is kept.
     *
     * Called from CourierController::me().
     *
     * @return array{balance: string, held: string, limit: string}|null
     */
    public function summary(int $storeId, int $courierId): ?array;

    /**
     * What $courierId would have to pay in before this pickup, as things stand (`payment.due_at_pickup`); "0.00": nothing. Locks
     * nothing: beforePickup() has the last word.
     *
     * Called from CashAsks (K2-S5: the staff's notice of a refused pickup, once per notice) and from
     * DeliveryPresenter::shape() for a delivery that somebody has yet to pick up or to take over; once per row of a list,
     * so an implementation must not query per row: it reads the store's settings, accounts and goods once for the request and forgets
     * them whenever it writes or is told of a change (one POST /courier/sync reads, moves and reads again). No method to preload:
     * the first row's call is enough for the rest.
     */
    public function dueAtPickup(Order $order, Delivery $delivery, int $courierId): string;

    /**
     * What is open between a courier and a store ($storeId null: all their stores), whatever the flag says: null when both are zero
     * in every store.
     *
     * `balance`: the account's balance and what the rows with `cash_booking = due` are still to add to it (their cash without the fee
     * the courier keeps): money that is with the courier now, whether or not the booking has worked. `held`: the goods in
     * their hands alone. Not summary()'s split, where the `due` rows are in `held` until they are booked; the sum of the two is the same.
     *
     * Called from CourierShifts::end() (`end_shift_with_cash: block`), which looks at `balance` only. Also OwnerEmployeeController
     * (the owner's delete), CourierWork (another role, by the owner or by an invite; `held` only) and InviteSeats (409 `courier_has_cash`), and OpenCash: an account's deletion and the courier app switched off.
     * SilentCouriers (K3): whether a silent courier has money of the store, for the staff's notice; it changes nothing.
     *
     * @return array{balance: string, held: string}|null
     */
    public function outstanding(int $courierId, ?int $storeId = null): ?array;

    /**
     * The balances of several couriers of a store in one query; "0.00" for one without an account.
     *
     * Called from StaffCouriers::live() (`cash_balance`), only while active() and for a holder of courier_cash.manage.
     *
     * @param  list<int>  $courierIds
     * @return array<int, string>
     */
    public function balances(int $storeId, array $courierIds): array;
}
