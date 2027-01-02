<?php

namespace App\Domain\Account\Deletion;

use App\Domain\Analytics\AnalyticsErasure;
use App\Domain\ClientErrors\ClientErrorErasure;
use App\Domain\Courier\Tracking\CourierSignals;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\KeshbekTransfer;
use App\Models\OrderRefundRequest;
use App\Models\RefreshToken;
use App\Models\StoreRating;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\TokenService;
use App\Support\Money;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Phase 9, C0-S3 (plan 3.1 "Hisobni o'chirish", owner decision): carries out a deletion request whose wait is over.
 * Called by the daily job (ErasePendingAccounts), one request at a time.
 *
 * What goes and what stays, column by column, is ErasureInventory (ERASED / KEPT), and
 * tests/Feature/Account/Deletion/AccountErasureInventoryTest compares it with the schema: a new column that names a
 * user or holds a customer's personal data fails that test until it is listed there and, when it must go, handled
 * here. In short: the person goes (name, phone, Telegram, photo, addresses, devices, sessions, settings, statistics,
 * the address and note on their orders); the orders, payments, fiscal receipts, reviews, complaints and money rows
 * stay under the users row, which stays too and names nobody.
 *
 * All or nothing: ONE transaction, begun by locking the users row and the request (the same lock a cancellation and
 * a second request take, so "taken back" and "erased" cannot both win). A failure anywhere (a missing marker key, a
 * database error, a killed worker) leaves the account exactly as it was, still pending and still cancellable, and
 * the next run starts over. Nothing outside the database is written before the commit; after it only things that
 * may be repeated (the tokens are swept once more, see sweepTokens()).
 *
 * The order of the steps matters:
 * 1. the marker (ErasedAccountMarkers::leaveFor) while the phone is still on the row;
 * 2. the keshbek: a positive balance is forfeited NOW, not at the request (a customer who came back during the wait
 *    lost nothing), with a KeshbekTransfer record (reason `forfeit`, no receiver). A debt is not forgiven: it stays on
 *    the row and the marker points at it;
 * 3. statistics (AnalyticsErasure needs the Telegram id that step 9 clears) and error samples;
 * 4. sessions, tokens and devices; what the account owned; the personal fields of its orders; reviews lose their
 *    author; friends lose their referrer;
 * 5. the users row; the request is closed (`done`).
 *
 * After the independent review (owner decisions):
 * - not erased, request closed: an account support blocked (the block must not be washed out by signing up again);
 * - held with no limit: an own order that still owes the customer money (operations are told after
 *   account_deletion.postpone_days); held at most postpone_days: an unfinished order, a refund request the store has
 *   not decided, an open complaint. K2 (owner decision of 28.12.2026): a store that owes this former courier holds it without
 *   a limit too; what the courier owes a store holds it for postpone_days from the day that store's owner was told, then the debt and the name stay in the store's
 *   records. The stores' owners are told (tellStores). A held erasure is carried out on a new day announced two days ahead (erase());
 * - a row with staff history (a former cashier, waiter or courier, hasStaffHistory) is erased like any other except
 *   users.name: the store's shift, cash and pay records name the row, and "who was at the till" must stay readable;
 *   the courier app's shifts and deliveries count like the till's (docs/PHASE7_PLAN.md section 6). What of a former
 *   courier no record needs goes with the account: their Telegram cards, the points they stood at, their own words;
 *   and of a former manager their alarm settings and what their phones were rung with (partner app). Having answered an
 *   alarm keeps no name, as having accepted an order never did: neither is a money or a duty record;
 * - users.referred_by stays on the erased row (an id): a refund of its order still takes the referrer's bonus back;
 * - locks: the account's row and its referred friends' rows in id order, in one statement, as the referral grant
 *   takes a customer and its referrer (LedgerService::lockCustomerAndReferrer): the two cannot deadlock.
 *
 * Tenancy: a customer has rows at many stores. This runs as the login role, outside any tenant (the scheduler), and
 * every statement is a query-builder statement on the table itself (no model scope), wrapped in TenantRls::asApp so
 * that it reaches every store's rows whatever the caller is.
 */
final class AccountEraser
{
    public const ERASED = 'erased';

    public const POSTPONED = 'postponed';

    public const CANCELED = 'canceled';

    public const SKIPPED = 'skipped';

    /** keshbek_transfers.reason: a balance lost with the account that held it (from_user_id, no receiver) */
    public const REASON_FORFEIT = 'forfeit';

    /** A held erasure got its real day and the person was told (erase()) */
    public const SCHEDULED = 'scheduled';

    /** Internal to erase(): the first pass reached the erasure and needs the staff-history answer */
    private const NEEDS_HISTORY = 'needs_history';

    /** Why a request the daily job closed without erasing was closed (audit `account.deletion_canceled`, `why`) */
    public const WHY_BLOCKED = 'blocked';

    public function __construct(
        private readonly AccountDeletion $deletion,
        private readonly ErasedAccountMarkers $markers,
    ) {}

    /**
     * Carries out a request that is pending and due. The outcome:
     * - ERASED;
     * - POSTPONED: held back. By money owed to the customer or that may still have to go back to them
     *   (AccountDeletion::moneyHold), or owed to the former courier (AccountDeletion::courierCash): for as long as it is so, without a limit — operations are told after account_deletion.postpone_days (HeldDeletionsSource). By an
     *   unfinished order that was not paid with real money, a waiting refund request of a keshbek order or an open complaint: at most postpone_days past the first due day. By a
     *   courier's debt: postpone_days past the notice to the store (AccountDeletion::lastDayOfDebt);
     * - SCHEDULED: a held erasure got its real day (execute_after), DeletionNotices::NOTICE_DAYS ahead, and the
     *   person was told that day: when nothing holds it any more, or two days before the limit of a soft hold. An
     *   erasure that was held is never carried out on the day it was first announced for;
     * - CANCELED: the person became staff or was blocked during the wait;
     * - SKIPPED: not pending any more, or not due.
     *
     * The slow staff-history questions (unindexedStaffHistory: whole-table reads) are asked between two
     * transactions, never while the account's row is locked: the first pass decides everything else and stops at the
     * erasure itself; the second erases, checking again under the lock only what can have changed since.
     *
     * Money that becomes owed while the erasure runs (third review): the owed orders, and the courier's cash, are read once
     * more as the last statement before the commit, and if one is there now the whole erasure is rolled back (OwedMoneyAppeared) and
     * the outcome is POSTPONED. What is left: an order whose cancellation commits after that last read. It waits on
     * the order row the eraser has just stripped, so it commits right after the erasure, onto a nameless account;
     * only the order side could close that (it would have to lock the customer's users row first).
     *
     * @throws MarkerKeyMissing|\Throwable the account is untouched and still pending
     */
    public function erase(AccountDeletionRequest $request): string
    {
        $requestId = (int) $request->getKey();
        $userId = (int) $request->user_id;

        try {
            $outcome = TenantRls::asApp(fn () => DB::transaction(fn () => $this->eraseLocked($requestId, $userId, null)));
            if ($outcome === self::NEEDS_HISTORY) {
                $stamp = self::staffStamp($userId);
                $history = ['stamp' => $stamp, 'worked' => $this->indexedStaffHistory($userId) || $this->unindexedStaffHistory($userId)];
                $outcome = TenantRls::asApp(fn () => DB::transaction(fn () => $this->eraseLocked($requestId, $userId, $history)));
            }
        } catch (OwedMoneyAppeared) {
            // Rolled back whole: nothing of the account was touched. The next run meets the owed order at its first
            // check and holds the erasure by the usual rule (a new day, announced two days ahead, once it is paid)
            return self::POSTPONED;
        }
        if ($outcome === self::ERASED) {
            $this->sweepTokens([$userId]);
            // Phase 7, K3: where a former courier was last seen (a day at most, outside the database)
            app(CourierSignals::class)->forgetCourier($userId);
        }

        return $outcome;
    }

    /**
     * The daily sweep: keshbek that reached an erased row after its erasure (a refund the store approved later gives
     * it back to the balance) is forfeited like the rest, with its own record. Returns how many rows it was.
     */
    public function forfeitLateKeshbek(): int
    {
        $forfeited = 0;
        $ids = DB::table('account_deletion_requests as r')->join('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.state', AccountDeletionRequest::DONE)->whereNotNull('u.erased_at')->where('u.balance', '>', 0)
            ->orderBy('r.id')->pluck('r.id');
        foreach ($ids as $requestId) {
            $forfeited += DB::transaction(function () use ($requestId) {
                $request = AccountDeletionRequest::query()->whereKey($requestId)->firstOrFail();
                DB::table('users')->where('id', $request->user_id)->lockForUpdate()->first();
                $amount = $this->forfeit((int) $request->user_id);
                if ($amount->isZero()) {
                    return 0;
                }
                DB::table('account_deletion_requests')->where('id', $requestId)->update([
                    'keshbek_forfeited' => Money::of($request->keshbek_forfeited)->plus($amount)->toString(), 'updated_at' => now(),
                ]);

                return 1;
            });
        }

        return $forfeited;
    }

    /**
     * Tokens of erased accounts: a sign-in that read the row just before the erasure committed may have minted one
     * afterwards. Such a token names a row without a person; it is deleted here, right after each erasure and again
     * by every daily run for the accounts erased in the last days. (The Sanctum check refuses it meanwhile once the
     * integrator's line is in: AccountDeletion's report.)
     *
     * @param  list<int>  $userIds
     */
    public function sweepTokens(array $userIds): int
    {
        if ($userIds === []) {
            return 0;
        }

        // Revoked first: a refresh of such a token in progress would add a pair the two DELETEs do not see
        TokenService::revokeRefreshTokens(RefreshToken::whereIn('user_id', $userIds));

        return (int) DB::table('personal_access_tokens')->where('tokenable_type', (new User())->getMorphClass())->whereIn('tokenable_id', $userIds)->delete()
            + (int) DB::table('refresh_tokens')->whereIn('user_id', $userIds)->delete();
    }

    /** Everything ever forfeited (the forfeit records' sum) */
    public static function forfeitedTotal(): Money
    {
        return Money::of((string) DB::table('keshbek_transfers')->where('reason', self::REASON_FORFEIT)->sum('amount'));
    }

    /**
     * What left the keshbek ledger without a receiver: forfeits (positive: a balance that went to zero) and debts
     * written off (negative: a debt that went to zero, ErasedAccountMarkers::writeOff). The sum of users.balance fell
     * by exactly this, so the keshbek reconciliation must subtract it as a movement (the integrator's line in the
     * C0-S3 report). By `reason`, not by "no receiver": keshbek_transfers.to_user_id is ON DELETE SET NULL, so an
     * ordinary transfer whose receiver row was deleted later has no receiver either.
     */
    public static function leftTheLedgerTotal(): Money
    {
        return Money::of((string) DB::table('keshbek_transfers')
            ->whereIn('reason', [self::REASON_FORFEIT, ErasedAccountMarkers::REASON_DEBT_WRITTEN_OFF])->sum('amount'));
    }

    /**
     * Review M4: did this users row ever work at a store — a till order it opened, a delivery, a clock-in, a tip, a
     * shift, a cash movement, a payment it took, a refund it made? The questions User::hasHistory asks about staff,
     * here at every store (a retired row has no store any more). Such a row keeps users.name when it is erased.
     */
    public function hasStaffHistory(int $userId): bool
    {
        return $this->indexedStaffHistory($userId) || $this->unindexedStaffHistory($userId);
    }

    /** The questions with an index: cheap, asked again under the account's row lock */
    private function indexedStaffHistory(int $userId): bool
    {
        $pos = [OrderChannel::POS_HALL->value, OrderChannel::POS_TAKEAWAY->value];

        return TenantRls::asApp(fn () => DB::table('orders')->where('user_id', $userId)->whereIn('channel', $pos)->exists()
            || DB::table('orders')->where('courier_id', $userId)->exists()
            || DB::table('staff_work_sessions')->where('user_id', $userId)->exists()
            || DB::table('pos_tips')->where('staff_id', $userId)->exists()
            || DB::table('banquet_event_staff')->where('user_id', $userId)->exists()
            // Phase 7 (K1), the courier app: a shift without a delivery, a delivery that somebody else finished, the food
            // (and its money) in their hands, an assignment or a decision about money made for the store
            || DB::table('courier_shifts')->where('courier_id', $userId)->exists()
            || DB::table('deliveries')->where('courier_id', $userId)->exists()
            || DB::table('deliveries')->where('cash_held_by', $userId)->exists()
            || DB::table('deliveries')->where('assigned_by', $userId)->exists()
            || DB::table('courier_sync_issues')->where('resolved_by', $userId)->exists()
            // Who wrote a receipt of another device down, whose PIN allowed it, who put a refused receipt right
            || DB::table('fiscal_manual_marks')->where('marked_by', $userId)->exists()
            || DB::table('fiscal_manual_marks')->where('approved_by', $userId)->exists()
            || DB::table('fiscal_receipt_revisions')->where('replaced_by_user', $userId)->exists()
            // K2: what a courier and a store owe each other stays readable by name, and who counted the cash (every
            // hand-over has its entry, and the entry its `performed_by`)
            || DB::table('courier_cash_accounts')->where('courier_id', $userId)->exists()
            || DB::table('courier_cash_entries')->where('performed_by', $userId)->exists());
    }

    /**
     * The questions that read their tables whole (no index on the actor column; they are the stores' hot till
     * tables and get none for this). Asked once per erasure, outside every transaction (erase()). A row can only
     * come to be named there by working as staff, which changes the row itself (role, store, updated_at:
     * staffStamp), so under the lock the answer stands while the stamp does.
     */
    private function unindexedStaffHistory(int $userId): bool
    {
        return TenantRls::asApp(fn () => DB::table('orders')->where('waiter_id', $userId)->exists()
            || DB::table('pos_shifts')->where(fn ($query) => $query->where('opened_by', $userId)->orWhere('closed_by', $userId))->exists()
            || DB::table('cash_movements')->where('user_id', $userId)->exists()
            || DB::table('payments')->where('received_by', $userId)->exists()
            || DB::table('pos_refunds')->where('user_id', $userId)->exists()
            // What they were paid by: a line of a pay statement, a share of the tip pool
            || DB::table('staff_pay_statement_lines')->where('user_id', $userId)->exists()
            || DB::table('pos_tip_distribution_lines')->where('staff_id', $userId)->exists());
    }

    /** What changes on a users row when it becomes (or stops being) staff */
    private static function staffStamp(int $userId): string
    {
        $row = DB::table('users')->where('id', $userId)->first(['role', 'store_id', 'branch_id', 'updated_at']);

        return $row === null ? '' : implode('|', [(string) $row->role, (string) $row->store_id, (string) $row->branch_id, (string) $row->updated_at]);
    }

    /**
     * What is open of the account's that holds an erasure with a limit: unfinished orders, refund requests the store
     * has not decided, complaints nobody closed, stores this former courier owes ($debt). Ids by kind, empty kinds left
     * out (the audit of an erasure that went ahead over them names them).
     *
     * @param  list<array{store_id: int, balance: string, held: string}>  $debt
     * @return array<string, list<int>>
     */
    private function openMatters(int $userId, array $debt): array
    {
        $finished = array_map(fn (OrderStatus $status) => $status->value, AccountDeletion::FINISHED);
        $ids = fn ($query) => $query->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_filter([
            'orders' => $ids(AccountDeletion::ownOrders($userId)->whereNotIn('status', $finished)),
            'refund_requests' => $ids(DB::table('order_refund_requests')->where('status', OrderRefundRequest::PENDING)
                ->whereIn('order_id', AccountDeletion::ownOrders($userId)->select('id'))),
            'complaints' => AccountDeletion::openComplaintIds($userId),
            'courier_debt_stores' => array_column($debt, 'store_id'),
        ], fn (array $list) => $list !== []);
    }

    /**
     * @param  array{stamp: string, worked: bool}|null  $history  the staff-history answer erase() got outside the
     *                                                             lock; null on the first pass, which then stops at the erasure
     */
    private function eraseLocked(int $requestId, int $userId, ?array $history): string
    {
        // The account and the friends it referred, in id order in one statement (the friends' rows are updated below)
        $friends = DB::table('users')->where('referred_by', $userId)->pluck('id')->all();
        DB::table('users')->whereIn('id', [$userId, ...$friends])->orderBy('id')->lockForUpdate()->pluck('id');
        $user = User::query()->whereKey($userId)->first();
        $request = AccountDeletionRequest::query()->whereKey($requestId)->lockForUpdate()->first();
        $now = now();
        if ($user === null || $request === null || !$request->isPending() || $request->execute_after->greaterThan($now)) {
            return self::SKIPPED;
        }
        if (AccountDeletion::isStaffAccount($user)) {
            // Accepted a store's invite during the wait: the store's records name the row now
            $this->deletion->close($request, $user, 'account.deletion_canceled', ['by' => 'system', 'why' => AccountDeletionException::STAFF_ACCOUNT]);

            return self::CANCELED;
        }
        if ($user->isBlocked()) {
            // Review M2: support blocked the account during the wait. Erasing it would free the phone and the
            // Telegram account to sign up again, unblocked: the row stays as it is, and unblocking is support's call
            $this->deletion->close($request, $user, 'account.deletion_canceled', ['by' => 'system', 'why' => self::WHY_BLOCKED]);

            return self::CANCELED;
        }

        // Phase 7, K2: what is open with the stores this person carried for. Their owners hear of it whatever else holds
        // the erasure, and whenever it comes up (a late booking or charge, another store)
        $cash = AccountDeletion::courierCash($userId);
        $this->tellStores($request, $user, $cash);

        // Money owed to the customer (or that may still have to go back), or to the former courier: never erased over, no limit (owner decisions). Whatever
        // was announced is void
        if (AccountDeletion::moneyHold($userId) !== null || $cash['credit'] !== []) {
            $request->forceFill(['postponed_from' => $request->postponed_from ?? $request->execute_after, 'final_notice_at' => null])->save();

            return self::POSTPONED;
        }

        $open = $this->openMatters($userId, $cash['debt']);
        // How long what is open may hold it: a debt for its store's own time, from the day the store was told (just now, at
        // the latest); everything else from the day the erasure was first due
        $limit = AccountDeletion::lastDayOfDebt($request, $cash['debt']);
        if ($limit === null || (count($open) > 1 && AccountDeletion::lastDayOfHold($request)->greaterThan($limit))) {
            $limit = AccountDeletion::lastDayOfHold($request);
        }
        $notice = $now->copy()->addDays(DeletionNotices::NOTICE_DAYS);
        // A debt that came up after the day was announced: that store has its time too
        $again = $cash['debt'] !== [] && $request->final_notice_at !== null && $notice->lessThan($limit);
        if ($again || ($request->final_notice_at === null && ($request->postponed_from !== null || $open !== []))) {
            // Held, now or before, and its real day not announced yet
            $firstDue = $request->postponed_from ?? $request->execute_after->copy();
            if ($open !== [] && $notice->lessThan($limit)) {
                $request->forceFill(['postponed_from' => $firstDue, 'final_notice_at' => null])->save();

                return self::POSTPONED;
            }
            // Nothing holds it any more, or the limit is two days away: the real day is fixed and the person is told
            $request->forceFill([
                'postponed_from' => $firstDue,
                'execute_after' => $open !== [] && $limit->greaterThan($notice) ? $limit : $notice,
                'final_notice_at' => $now,
            ])->save();
            app(DeletionNotices::class)->rescheduled($user, $request);

            return self::SCHEDULED;
        }

        // The erasure itself. The slow staff-history answer comes from outside the lock (erase()); under it, only
        // what can have changed: the indexed questions, and the slow ones again if the row changed meanwhile
        if ($history === null) {
            return self::NEEDS_HISTORY;
        }
        $keepName = $this->indexedStaffHistory($userId)
            || ($history['stamp'] === self::staffStamp($userId) ? $history['worked'] : $this->unindexedStaffHistory($userId));

        $this->markers->leaveFor($user, $request->phone_hmac);
        $forfeited = $this->forfeit($userId);

        app(AnalyticsErasure::class)->forget($userId);
        app(ClientErrorErasure::class)->forget($userId);

        $this->endSessions($userId, $user);
        $this->deleteOwned($userId, $user);
        $this->eraseDevices($userId);
        $this->stripOrders($userId);
        $this->stripDeliveries($userId);
        $this->unlinkOthers($userId);
        $this->blankUser($userId, $keepName);
        if (!$keepName) {
            // The name a store knew them by stays with their work and its pay (as users.name does), or goes
            DB::table('staff_departures')->where('user_id', $userId)->delete();
        }

        $request->forceFill(['state' => AccountDeletionRequest::DONE, 'done_at' => $now, 'phone_hmac' => null, 'keshbek_forfeited' => $forfeited->toString()])->save();
        // open_at_erasure: what was still open when the limit ran out (ids only), for whoever handles it afterwards
        $meta = ['request_id' => $requestId, 'via' => $request->via, 'name_kept' => $keepName] + ($open !== [] ? ['open_at_erasure' => $open] : []);
        app(AuditLogger::class)->record('account.erased', $user, [], [], $meta, ['actor' => null, 'device' => null, 'store_id' => null, 'branch_id' => null, 'ip' => null]);

        // The last statements before the commit: an order that became owed since the first check stops everything, and so
        // does a store that owes the courier now, or one they did not owe then
        $late = AccountDeletion::courierCash($userId);
        if (AccountDeletion::moneyHold($userId) !== null || $late['credit'] !== []
            || array_diff(array_column($late['debt'], 'store_id'), array_column($cash['debt'], 'store_id')) !== []) {
            throw new OwedMoneyAppeared();
        }

        return self::ERASED;
    }

    /**
     * The owner of each store with something open is told, once per request of a debt and once of a credit: whatever else holds
     * the erasure already, and whenever it comes up. The entry in the store's journal and the message go together: the
     * message leaves after the commit, in the daytime.
     *
     * @param  array{credit: list<array{store_id: int, balance: string, held: string}>, debt: list<array{store_id: int, balance: string, held: string}>}  $cash
     */
    private function tellStores(AccountDeletionRequest $request, User $user, array $cash): void
    {
        if ($cash['credit'] === [] && $cash['debt'] === []) {
            return;
        }
        $told = AccountDeletion::toldStores($request);
        $delay = DeletionNotices::untilDaytime();
        foreach ($cash as $kind => $stores) {
            foreach ($stores as $open) {
                if (isset($told["{$kind}:{$open['store_id']}"])) {
                    continue;
                }
                $said = ['request_id' => (int) $request->getKey(), 'kind' => $kind, 'notice_at' => now()->addSeconds($delay)->toIso8601ZuluString(), 'balance' => $open['balance'], 'held' => $open['held']];
                app(AuditLogger::class)->record(AccountDeletion::AUDIT_COURIER_CASH, $user, [], [], $said, ['actor' => null, 'device' => null, 'store_id' => $open['store_id'], 'branch_id' => null, 'ip' => null]);
                $job = (new SendCourierCashNotice((int) $request->getKey(), $open['store_id']))->afterCommit();
                dispatch($delay > 0 ? $job->delay($delay) : $job);
            }
        }
    }

    /** A positive balance goes to zero with a forfeit record; returns what was forfeited. The caller holds the row's lock. */
    private function forfeit(int $userId): Money
    {
        $balance = Money::of((string) DB::table('users')->where('id', $userId)->value('balance'));
        if (!$balance->isPositive()) {
            return Money::zero();
        }
        DB::table('users')->where('id', $userId)->update(['balance' => '0.00']);
        KeshbekTransfer::create(['from_user_id' => $userId, 'to_user_id' => null, 'amount' => $balance->toString(), 'reason' => self::REASON_FORFEIT]);

        return $balance;
    }

    /** The account's row is locked (eraseLocked): a refresh gives way to it, so none adds a pair meanwhile */
    private function endSessions(int $userId, User $user): void
    {
        DB::table('personal_access_tokens')->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $userId)->delete();
        DB::table('refresh_tokens')->where('user_id', $userId)->delete();
        DB::table('sessions')->where('user_id', $userId)->delete();
    }

    /** What belonged to the account alone */
    private function deleteOwned(int $userId, User $user): void
    {
        DB::table('addresses')->where('user_id', $userId)->delete();
        // The customer app's own (Phase 9, C0-S1): the devices the account signed in on, its sign-in notices
        DB::table('device_account_links')->where('user_id', $userId)->delete();
        DB::table('sign_in_notices')->where('user_id', $userId)->delete();
        DB::table('phone_proof_handovers')->where('user_id', $userId)->orWhere('taken_by_user_id', $userId)->delete();
        DB::table('notification_preferences')->where('user_id', $userId)->delete();
        // Phase 8, the partner app (somebody who worked at a store): how they wanted to hear its orders, and what was rung
        // on their phones and whether it was heard. Before the devices, which these rows name. That an alert was answered,
        // and by which row, stays with the order (order_alerts)
        DB::table('order_alert_subscriptions')->where('user_id', $userId)->delete();
        DB::table('order_alert_deliveries')->where('user_id', $userId)->delete();
        DB::table('area_demand_requests')->where('user_id', $userId)->delete();
        DB::table('notification_logs')->where('user_id', $userId)->delete();
        DB::table('store_broadcast_recipients')->where('user_id', $userId)->delete();
        DB::table('idempotency_keys')->where('actor_type', 'user')->where('actor_id', $userId)->delete();
        if (filled($user->phone)) {
            // Codes of the number, except one somebody is typing right now (it dies in five minutes with whoever asked)
            DB::table('phone_verifications')->where('phone', $user->phone)
                ->where(fn ($query) => $query->whereNotNull('verified_at')->orWhere('expires_at', '<=', now()))->delete();
            // What they agreed to with RIZQIM's field agent stays with the restaurant; whether the agents' app is on today or not.
            // Another version: the copy on the agent's phone must not write them back
            DB::table('agent_places')->where('owner_phone', $user->phone)->increment('version', 1, ['owner_phone' => null, 'owner_name' => null, 'updated_at' => now()]);
            DB::table('agent_places')->where('work->staff->phone', $user->phone)->increment('version', 1, ['work->staff' => ['self' => false, 'name' => null, 'phone' => null], 'updated_at' => now()]);
            // Phase 8, H2: the number as somebody a store's alarm sends SMS to (kept whole there, account or not)
            foreach (DB::table('partner_alert_settings')->whereJsonContains('sms_extra_phones', [['phone' => $user->phone]])->orderBy('id')->lockForUpdate()->get(['id', 'sms_extra_phones']) as $row) {
                $left = array_values(array_filter((array) json_decode((string) $row->sms_extra_phones, true), fn (array $extra) => $extra['phone'] !== $user->phone));
                DB::table('partner_alert_settings')->where('id', $row->id)->update(['sms_extra_phones' => json_encode($left), 'updated_at' => now()]);
            }
        }
    }

    /**
     * The account's devices (the phones the app ran on). A device row that a journal names (audit_logs.device_id and
     * the money tables are NO ACTION) cannot be deleted: it is detached and emptied instead, and names no one.
     */
    private function eraseDevices(int $userId): void
    {
        foreach (DB::table('devices')->where('user_id', $userId)->orderBy('id')->pluck('id') as $deviceId) {
            try {
                // Its own transaction level (a savepoint): a refusal must not abort the erasure's transaction
                DB::transaction(fn () => DB::table('devices')->where('id', $deviceId)->delete());
            } catch (QueryException $e) {
                if (!in_array((string) $e->getCode(), ['23503', '23001'], true)) {
                    throw $e;
                }
                DB::table('devices')->where('id', $deviceId)->update([
                    'user_id' => null, 'name' => 'erased', 'push_token' => null, 'platform' => null, 'app_version' => null,
                    'uuid' => (string) Str::uuid(), 'revoked_at' => now(), 'updated_at' => now(),
                    // Phase 8: which number opened its last session (a keyed hash), whether its alarm was heard
                    'sms_proof' => null, 'sms_proof_at' => null, 'alert_ready_at' => null, 'alert_blocked_at' => null,
                ]);
            }
        }
    }

    /**
     * The account's own orders at every store stay, without what names the person or where they live: the delivery
     * address with its coordinates, the note, the free text of a cancellation and of the status history.
     */
    private function stripOrders(int $userId): void
    {
        $own = fn () => AccountDeletion::ownOrders($userId)->select('id');

        DB::table('order_status_logs')->whereIn('order_id', $own())->whereNotNull('comment')->update(['comment' => null]);
        DB::table('order_status_histories')->whereIn('order_id', $own())->whereNotNull('notes')->update(['notes' => null]);
        DB::table('orders')->whereIn('id', $own())->update(['shipping_address' => null, 'notes' => null, 'cancel_note' => null, 'address_id' => null]);
    }

    /**
     * Phase 7 (K1), the courier app. Two people are in these rows: the customer of the order, and the courier (who may
     * have left the store and delete the customer account they were left with, or be both). Of either, the points where
     * the courier stood (the customer's door; pruned after 30 days otherwise) and what was typed about the delivery go;
     * who carried it, when, how far from the door and for how much is the store's duty and money record and stays.
     */
    private function stripDeliveries(int $userId): void
    {
        // The cards the bot sent to this person as a courier: their Telegram chat id
        DB::table('telegram_order_messages')->where('user_id', $userId)->delete();

        $ofOrders = fn () => DB::table('deliveries')->whereIn('order_id', AccountDeletion::ownOrders($userId)->select('id'))->select('id');
        $points = ['arrived_lat' => null, 'arrived_lng' => null, 'done_lat' => null, 'done_lng' => null, 'fail_note' => null];
        // After stripOrders(): a courier's action locks the order first and its delivery after it, and so does this
        DB::table('deliveries')->whereIn('order_id', AccountDeletion::ownOrders($userId)->select('id'))->update($points);
        DB::table('deliveries')->where('courier_id', $userId)->update($points);

        // Two statements a table, each by its own index (delivery_id; courier_id)
        foreach ([fn ($query) => $query->whereIn('delivery_id', $ofOrders()), fn ($query) => $query->where('courier_id', $userId)] as $whose) {
            $whose(DB::table('delivery_declines'))->whereNotNull('note')->update(['note' => null]);
            // The one key of the payloads that holds words (the rest: states, reasons, counts, ids)
            $whose(DB::table('delivery_events'))->whereRaw("payload->>'note' IS NOT NULL")->update(['payload' => DB::raw("payload - 'note'")]);
            $whose(DB::table('courier_sync_issues'))->whereRaw("payload->>'note' IS NOT NULL")->update(['payload' => DB::raw("payload - 'note'")]);
            // K2: the journal is append only and its trigger lets exactly this through; every figure of it stays, a debt too
            $whose(DB::table('courier_cash_entries'))->whereNotNull('note')->update(['note' => null]);
        }
        DB::table('courier_cash_handovers')->where('courier_id', $userId)->whereNotNull('note')->update(['note' => null]);
    }

    /** Rows of other tables that pointed at the person */
    private function unlinkOthers(int $userId): void
    {
        // Reviews stay as written (e-commerce law: never altered), under the nameless author (StoreRating::DELETED_AUTHOR)
        DB::table('store_ratings')->where('user_id', $userId)->update(['user_id' => null]);
        // Friends: nobody earns a bonus for an account that is gone
        DB::table('users')->where('referred_by', $userId)->update(['referred_by' => null]);
    }

    /**
     * The users row stays for the rows that name it and holds nothing of the person any more. $keepName: a row with
     * staff history keeps its name (review M4) and nothing else.
     */
    private function blankUser(int $userId, bool $keepName): void
    {
        DB::table('users')->where('id', $userId)->update(($keepName ? [] : ['name' => StoreRating::DELETED_AUTHOR]) + [
            'email' => null, 'email_verified_at' => null,
            // Opens nothing: a hash of a random string nobody holds
            'password' => Hash::make(Str::random(40)),
            'remember_token' => null,
            'telegram_id' => null, 'telegram_username' => null, 'telegram_photo_url' => null, 'telegram_invite_token' => null,
            'phone' => null, 'phone_verified_at' => null, 'phone_verified_via' => null, 'phone_sms_proof' => null,
            'address' => null,
            // referred_by stays (review, minor 4): an id; LedgerService::clawBackReferralReward needs it when one of
            // this row's orders is refunded later
            'pin_hash' => null, 'pin_set_at' => null, 'staff_code' => null, 'branch_id' => null,
            'app_authentication_secret' => null, 'app_authentication_recovery_codes' => null,
            'two_factor_confirmed_at' => null, 'two_factor_last_timestep' => null, 'two_factor_setup_allowed_until' => null,
            'blocked_reason' => null,
            'deletion_requested_at' => null,
            'erased_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
