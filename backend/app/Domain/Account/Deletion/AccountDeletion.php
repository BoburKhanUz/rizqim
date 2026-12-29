<?php

namespace App\Domain\Account\Deletion;

use App\Domain\Courier\Staff\OpenCash;
use App\Domain\Pos\Billing\TillMoney;
use App\Enums\OrderChannel;
use App\Enums\ComplaintSupportStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PhoneOtpService;
use App\Services\Auth\TokenService;
use App\Services\Payment\Paylov\PaylovPayments;
use App\Services\Payment\StoreOwnRefund;
use App\Support\Money;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Phase 9, C0-S3 (plan 3.1 "Hisobni o'chirish", contract 6.1): a customer asks for their account to be deleted, waits
 * 14 days and may take the request back until the daily job (ErasePendingAccounts) has erased the account.
 *
 * - Who may ask: a customer account only. A staff account (any other role, a store on the row, a RIZQIM team member)
 *   is refused (`staff_account`): the store's records name it. A person's own customer row is another users row and
 *   may go; their staff row is not touched by it. An order of the account's own (the Mini App's or the mobile app's)
 *   that is not finished, or still owes the customer money, refuses the request too (`active_orders`), at whichever store it is.
 * - Proof: the SMS code sent to the phone the account PROVED (POST /me/deletion/code); an account without a proved
 *   phone (a Telegram account) confirms with a Mini App sign-in of the last 5 minutes. A positive keshbek balance
 *   needs `forfeit_keshbek: true`: it is lost on the day of the erasure, not now.
 * - The request closes every session, refresh token and push token at once (TokenService::revokeAllForUser) and
 *   marks the users row (deletion_requested_at). Nothing else changes during the wait: signing in and reading work,
 *   writes are refused by RefuseWhilePendingDeletion, the balance stays. Taking the request back restores everything
 *   but the sessions.
 * - Two requests at once: both take the users row's lock; the second finds the pending row and answers it. The
 *   partial unique index (one pending row per account) is the database's own refusal.
 *
 * A customer is not bound to a store: these run as the login role, outside any tenant (the customer routes are not
 * tenant routes). The reads of orders name every store's rows on purpose and are wrapped in TenantRls::asApp, so they
 * stay complete if a caller is ever tenant-bound.
 */
final class AccountDeletion
{
    /** users.phone_verified_via values that mean the holder proved the phone: an SMS code, or (C0-S1) their own Telegram contact */
    public const PROVED_VIA = [User::PHONE_VIA_SMS, 'telegram'];

    /** Order statuses after which nothing more happens to an order */
    public const FINISHED = [OrderStatus::DELIVERED, OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED];

    public function waitDays(): int
    {
        return max(1, (int) config('account_deletion.wait_days', 14));
    }

    /** The account's pending request, if any */
    public function pending(int $userId): ?AccountDeletionRequest
    {
        return AccountDeletionRequest::query()->where('user_id', $userId)->where('state', AccountDeletionRequest::PENDING)->first();
    }

    /** `state` of a request whose day has passed and whose erasure is held back: it has no date to show */
    public const HELD = 'held';

    /** `held_reason`: money is still to be returned to the customer (an order that owes them, an undecided refund request) */
    public const HELD_REFUND_DUE = 'refund_due';

    /** `held_reason`: an order of the account is not finished */
    public const HELD_OPEN_ORDER = 'open_order';

    /** `held_reason`: a complaint of the account is not closed */
    public const HELD_OPEN_COMPLAINT = 'open_complaint';

    /**
     * `held_reason` (Phase 7 K2; owner decision of 28.12.2026): a store owes this former
     * courier money (their account there is below zero). Like `refund_due`: held until it is paid, without a limit, no date.
     */
    public const HELD_COURIER_CREDIT = 'courier_credit';

    /**
     * `held_reason` (as above): this former courier owes a store money. A hold with a limit: account_deletion.postpone_days
     * (30) from the day that store's owner was told of the debt (lastDayOfDebt), whatever held the erasure before; then the
     * account is erased, and the debt and the name stay in the store's records (ErasureInventory). The only held reason that may come
     * with a date: `execute_after`, the last day of the hold.
     */
    public const HELD_COURIER_DEBT = 'courier_debt';

    /** `held_reason`: nothing holds it any more; the night's job fixes the new day (two days ahead) and tells the person */
    public const HELD_NEW_DATE_PENDING = 'new_date_pending';

    /**
     * The `deletion` field of a sign-in answer and of GET /user (contract 6.1): null, or the pending state. One
     * indexed read, and only for an account that is marked.
     *
     * C0-I1: an erasure that is held back (its day passed, something still stands) is answered as `held` with a
     * general `held_reason` and WITHOUT `execute_after`: the date on the row has passed and is nobody's day any
     * more. The real day comes back, two days ahead, when the night's job fixes it (AccountEraser::SCHEDULED).
     *
     * @return array{state: string, execute_after?: string, held_reason?: string}|null
     */
    public function signInState(User $user): ?array
    {
        if ($user->getAttribute('deletion_requested_at') === null) {
            return null;
        }
        $request = $this->pending((int) $user->getKey());

        return $request === null ? null : self::shown($request);
    }

    /**
     * GET /me/deletion.
     *
     * @return array{state: string, execute_after?: string, held_reason?: string, keshbek_at_stake?: string}
     */
    public function state(User $user): array
    {
        $request = $this->pending((int) $user->getKey());
        if ($request === null) {
            return ['state' => 'none'];
        }

        return self::shown($request) + ['keshbek_at_stake' => self::atStake($this->balance((int) $user->getKey()))->toString()];
    }

    /**
     * A pending request as the account sees it: `pending` with its day, or `held` with the general reason.
     *
     * @return array{state: string, execute_after?: string, held_reason?: string}
     */
    public static function shown(AccountDeletionRequest $request): array
    {
        // Held: the eraser met something on a due day (postponed_from) and has not announced a new day since
        if ($request->postponed_from === null || $request->final_notice_at !== null) {
            return ['state' => AccountDeletionRequest::PENDING, 'execute_after' => $request->executeAfterIso()];
        }

        $reason = self::heldReason((int) $request->user_id);
        // K2: a courier's debt alone holds it, to a day that is known once the store was told (by the night's job). Not said
        // in the last days before it: that job is about to announce the real one, never sooner than NOTICE_DAYS ahead
        $limit = $reason === self::HELD_COURIER_DEBT ? self::lastDayOfDebt($request, self::courierCash((int) $request->user_id)['debt']) : null;
        $dated = $limit !== null && $limit->greaterThan(now()->addDays(DeletionNotices::NOTICE_DAYS));

        return ['state' => self::HELD, 'held_reason' => $reason] + ($dated ? ['execute_after' => $limit->toIso8601ZuluString()] : []);
    }

    /**
     * An entry of a store's own journal: its owner is told that a former courier it has something open with asked to be deleted.
     * `payload_json`: request_id, kind (credit | debt), notice_at (when the message leaves, in the daytime), the sums; no name.
     */
    public const AUDIT_COURIER_CASH = 'account.deletion_courier_cash';

    /**
     * What stores were told for this request: "debt:<store id>" or "credit:<store id>" => when. The journal is the memory of
     * it (found by the account, an indexed read): a store is told once of each, and a debt's time runs from here.
     *
     * @return array<string, Carbon>
     */
    public static function toldStores(AccountDeletionRequest $request): array
    {
        // Entries of several stores, whoever asks
        $entries = TenantRls::asApp(fn () => DB::table('audit_logs')->where('model_type', (new User())->getMorphClass())->where('model_id', $request->user_id)
            ->where('action', self::AUDIT_COURIER_CASH)->orderByDesc('id')->get(['store_id', 'payload_json']));
        $told = [];
        foreach ($entries as $entry) {
            $said = (array) json_decode((string) $entry->payload_json, true);
            if ((int) ($said['request_id'] ?? 0) === (int) $request->getKey()) {
                $told["{$said['kind']}:{$entry->store_id}"] = Carbon::parse((string) $said['notice_at']);
            }
        }

        return $told;
    }

    /**
     * The day these debts hold the erasure to at the latest: account_deletion.postpone_days after the LAST of these stores was
     * told, so each had its whole time, also when the debt came up late in another hold or after a credit. Null: one of them
     * has not been told yet (its time has not begun), or there is no debt.
     *
     * @param  list<array{store_id: int, balance: string, held: string}>  $debts
     */
    public static function lastDayOfDebt(AccountDeletionRequest $request, array $debts): ?Carbon
    {
        $told = $debts === [] ? [] : self::toldStores($request);
        $last = null;
        foreach ($debts as $debt) {
            $at = $told["debt:{$debt['store_id']}"] ?? null;
            if ($at === null) {
                return null;
            }
            $last = $last === null || $at->greaterThan($last) ? $at : $last;
        }

        return $last?->copy()->addDays(max(0, (int) config('account_deletion.postpone_days', 30)));
    }

    /** The day an open order, refund request or complaint holds the erasure to at the latest: account_deletion.postpone_days after the day the erasure was first due */
    public static function lastDayOfHold(AccountDeletionRequest $request): Carbon
    {
        return ($request->postponed_from ?? $request->execute_after)->copy()->addDays(max(0, (int) config('account_deletion.postpone_days', 30)));
    }

    /**
     * K2-S7 (owner decision of 28.12.2026): what is open between this former courier and stores, store by store. One a store
     * owes them at (OpenCash::isCredit) holds the erasure without a limit, like owedOrder(); any other holds it as an open
     * order does. Read again and again within one erasure, and the answer can differ.
     *
     * @phpstan-impure
     *
     * @return array{credit: list<array{store_id: int, balance: string, held: string}>, debt: list<array{store_id: int, balance: string, held: string}>}
     */
    public static function courierCash(int $userId): array
    {
        $cash = ['credit' => [], 'debt' => []];
        foreach (app(OpenCash::class)->ofCourier($userId) as $open) {
            $cash[OpenCash::isCredit($open) ? 'credit' : 'debt'][] = $open;
        }

        return $cash;
    }

    /**
     * What holds the erasure NOW, in the eraser's own order (AccountEraser::eraseLocked), named generally: never an
     * order's number or a complaint's text. Read only for a held request.
     */
    private static function heldReason(int $userId): string
    {
        $cash = self::courierCash($userId);

        return match (true) {
            self::owedOrder($userId) !== null => self::HELD_REFUND_DUE,
            $cash['credit'] !== [] => self::HELD_COURIER_CREDIT,
            self::hasUnfinishedOrders($userId) => self::HELD_OPEN_ORDER,
            // Through the customer's orders at every store (the eraser reads it the same way)
            TenantRls::asApp(fn () => DB::table('order_refund_requests')->where('status', OrderRefundRequest::PENDING)
                ->whereIn('order_id', self::ownOrders($userId)->select('id'))->exists()) => self::HELD_REFUND_DUE,
            self::hasOpenComplaint($userId) => self::HELD_OPEN_COMPLAINT,
            $cash['debt'] !== [] => self::HELD_COURIER_DEBT,
            default => self::HELD_NEW_DATE_PENDING,
        };
    }

    /**
     * POST /me/deletion/code: an SMS code to the phone the account proved.
     *
     * @throws AccountDeletionException
     */
    public function sendCode(User $user): void
    {
        if ($this->standing($user) !== null) {
            // Already asked: nothing to confirm, no SMS is spent
            return;
        }
        $this->refuseBlocked($user);
        if (!self::hasProvedPhone($user)) {
            throw AccountDeletionException::phoneNotVerified();
        }

        $sent = app(PhoneOtpService::class)->send((string) $user->phone);
        if ($sent['rate_limited']) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 60]);
        }
        if (!$sent['sent']) {
            throw AccountDeletionException::smsFailed();
        }
    }

    /**
     * POST /me/deletion. $token is the token the request came with (null: none to look at).
     *
     * With $via = VIA_ADMIN support asks on the person's behalf (account-deletion:request): no code, everything else
     * the same. $behalf then goes to the audit entry (who asked and why), which names no actor.
     *
     * @param  array<string, mixed>  $behalf
     *
     * @throws AccountDeletionException
     */
    public function request(User $user, ?string $code, bool $forfeitKeshbek, ?PersonalAccessToken $token, ?string $via = null, array $behalf = []): AccountDeletionRequest
    {
        $userId = (int) $user->getKey();
        if (($pending = $this->standing($user)) !== null) {
            return $pending;
        }
        $this->refuseBlocked($user);
        // Before the code is checked: a refusal here must not spend it
        $this->requireKeshbekConfirmation($userId, $forfeitKeshbek);
        $via ??= $token !== null && $token->getAttribute('device_id') !== null ? AccountDeletionRequest::VIA_APP : AccountDeletionRequest::VIA_MINIAPP;
        if ($via !== AccountDeletionRequest::VIA_ADMIN) {
            $this->requireProof($user, $code, $token);
        }

        try {
            return DB::transaction(function () use ($userId, $forfeitKeshbek, $via, $behalf) {
                // The account's lock: a second request, a cancellation and the daily job all wait here
                $locked = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
                if (($pending = $this->standing($locked)) !== null) {
                    return $pending;
                }
                $this->refuseBlocked($locked);
                $this->requireKeshbekConfirmation($userId, $forfeitKeshbek);

                $now = now();
                $request = AccountDeletionRequest::query()->create([
                    'user_id' => $userId, 'via' => $via, 'state' => AccountDeletionRequest::PENDING,
                    'requested_at' => $now, 'execute_after' => $now->copy()->addDays($this->waitDays()),
                ]);
                if (self::hasProvedPhone($locked)) {
                    $this->keepPhoneKey($locked, (string) $locked->phone);
                }
                DB::table('users')->where('id', $userId)->update(['deletion_requested_at' => $now]);
                app(TokenService::class)->revokeAllForUser($locked);
                // C0-I1: every install of the customer app is new to the account again: signing in during the wait
                // goes through the confirmation steps, never straight in on a device somebody else may hold
                app(\App\Domain\CustomerApp\Identity\KnownDevices::class)->forgetAll($locked);
                $this->audit('account.deletion_requested', $locked, ['via' => $via, 'execute_after' => $request->executeAfterIso()] + $behalf, $via !== AccountDeletionRequest::VIA_ADMIN);
                // Review M5: the person hears of it in Telegram (queued, sent after the commit): a request made from
                // a session somebody else holds must not pass unnoticed for 14 days
                app(DeletionNotices::class)->requested($locked, $request);

                return $request;
            });
        } catch (UniqueConstraintViolationException) {
            // Two requests at once that both got past the lock's first read: the other one's row is the answer
            return $this->pending($userId) ?? throw AccountDeletionException::notRequested();
        }
    }

    /**
     * POST /me/deletion/cancel: the request is taken back; the balance and everything else are as they were.
     *
     * @throws AccountDeletionException
     */
    public function cancel(User $user): void
    {
        $userId = (int) $user->getKey();
        DB::transaction(function () use ($userId) {
            $locked = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $request = AccountDeletionRequest::query()->where('user_id', $userId)->where('state', AccountDeletionRequest::PENDING)->lockForUpdate()->first();
            if ($request === null) {
                throw AccountDeletionException::notRequested();
            }
            $this->close($request, $locked, 'account.deletion_canceled', ['by' => 'customer']);
        });
    }

    /**
     * Ends a pending request without erasing: canceled, the users row unmarked. The caller holds the account's lock.
     *
     * @param  array<string, mixed>  $meta
     */
    public function close(AccountDeletionRequest $request, User $locked, string $action, array $meta): void
    {
        $request->forceFill(['state' => AccountDeletionRequest::CANCELED, 'canceled_at' => now(), 'phone_hmac' => null])->save();
        DB::table('users')->where('id', $locked->getKey())->update(['deletion_requested_at' => null]);
        $this->audit($action, $locked, $meta);
    }

    /**
     * The marker of a waiting account is written on the day of its erasure, under the phone it then proves. During
     * the wait that proof can go to somebody else ("not mine", or a proof too old to count), and the debt, the ban and
     * the promo uses would be left with no key to find them by. So the pending request keeps the phone's keyed hash:
     * from the request itself, and again when the proof moves (a phone proved during the wait). It is cleared when
     * the request ends. Nothing without a pending request, and nothing without the marker key: such an account
     * leaves a marker under its Telegram id only, or none. The caller holds the account's lock.
     */
    public function keepPhoneKey(User $locked, string $phone): void
    {
        $markers = app(ErasedAccountMarkers::class);
        if ($markers->keyConfigured()) {
            AccountDeletionRequest::query()->where('user_id', $locked->getKey())->where('state', AccountDeletionRequest::PENDING)
                ->update(['phone_hmac' => $markers->hmac($phone)]);
        }
    }

    /**
     * What stops a request: `staff_account`, `active_orders` or null.
     */
    public function blocker(User $user): ?string
    {
        if (self::isStaffAccount($user)) {
            return AccountDeletionException::STAFF_ACCOUNT;
        }

        return self::hasOpenOrders((int) $user->getKey()) ? AccountDeletionException::ACTIVE_ORDERS : null;
    }

    /** Anything but a plain customer row: a store's employee or owner, a courier, a RIZQIM team member */
    public static function isStaffAccount(User $user): bool
    {
        return $user->role !== UserRole::CUSTOMER || $user->store_id !== null || $user->isPlatformAccount();
    }

    /** The holder proved the phone on the row (an SMS code or their own Telegram contact); a typed or vouched number proves nothing */
    public static function hasProvedPhone(User $user): bool
    {
        return filled($user->phone) && $user->phone_verified_at !== null && in_array($user->phone_verified_via, self::PROVED_VIA, true);
    }

    /**
     * The account's own orders (placed as a customer: the Mini App's and the mobile app's; an order a former employee
     * opened at a till carries their id too and is the store's, not theirs), at every store.
     */
    public static function ownOrders(int $userId): Builder
    {
        return DB::table('orders')->where('user_id', $userId)->whereNull('deleted_at')
            ->where(fn (Builder $query) => $query->whereIn('channel', [OrderChannel::TELEGRAM->value, OrderChannel::MOBILE->value])->orWhereNull('channel'));
    }

    /**
     * An own order, at any store, that something still has to happen to: an unfinished one, or one that owes the
     * customer money (owedOrder). While one stands, a request is refused.
     */
    public static function hasOpenOrders(int $userId): bool
    {
        return self::hasUnfinishedOrders($userId) || self::owedOrder($userId) !== null;
    }

    /** An own order that is still on its way (not delivered, cancelled or rejected). Holds a due erasure, with a limit. */
    public static function hasUnfinishedOrders(int $userId): bool
    {
        $finished = array_map(fn (OrderStatus $status) => $status->value, self::FINISHED);

        // Every store's orders of the customer: the login role's read, also if the caller is tenant-bound
        return TenantRls::asApp(fn () => self::ownOrders($userId)->whereNotIn('status', $finished)->exists());
    }

    /**
     * Review M1 and the second review: the oldest own order that still owes the customer money. Somebody must be able to
     * reach this person and pay them back: while one stands the account is NEVER erased, however long it takes (owner
     * decision), and operations are told (HeldDeletionsSource). Its id and uuid, or null. Money is owed by:
     *
     * - an order cancelled or rejected and still `paid`, or one waiting for the store's manager
     *   (orders.store_refund_review_at);
     * - L review, an order in ANY status with a refund by hand that was decided and is not given back in full
     *   (StoreOwnRefund::openByHand: a delivered order keeps its status when a part goes back), whoever owes it;
     * - L review, a payment Paylov is still asked to give back, or one of a finished order Paylov has not confirmed yet
     *   (it is given back once confirmed).
     *
     * L wave: a refund made by hand never changes the payment's status (Click, Uzum and Paynet confirm none), so an order
     * whose whole money was recorded as given back (StoreOwnRefund::allReturned) owes nothing and is left out.
     *
     * A read of the database as it is now: the eraser asks twice in one transaction, and the answer can differ.
     *
     * @phpstan-impure
     *
     * @return object{id: int, uuid: string, short_code: string|null, store_id: int}|null
     */
    public static function owedOrder(int $userId): ?object
    {
        return TenantRls::asApp(function () use ($userId): ?object {
            $closed = [OrderStatus::CANCELED->value, OrderStatus::REJECTED->value];
            $finished = array_map(fn (OrderStatus $status) => $status->value, self::FINISHED);
            $orders = self::ownOrders($userId)->where(fn (Builder $query) => $query
                ->where(fn (Builder $owed) => $owed->whereIn('status', $closed)->where('payment_status', PaymentStatus::PAID->value))
                // Review LR, E1: a till holds a part of it (the order was never `paid`)
                ->orWhere(fn (Builder $till) => TillMoney::owed($till))
                ->orWhereNotNull('store_refund_review_at')
                ->orWhereExists(fn (Builder $payments) => $payments->selectRaw('1')->from('payments')->whereColumn('payments.order_id', 'orders.id')
                    ->where('payments.provider', '<>', 'keshbek')->where(fn (Builder $open) => $open
                        ->where(fn (Builder $byHand) => $byHand->where('payments.status', PaymentStatus::PAID->value)->whereRaw(StoreOwnRefund::OPEN_BY_HAND))
                        ->orWhere(fn (Builder $paylov) => $paylov->where('payments.provider', 'paylov')
                            ->whereIn('payments.status', [PaymentStatus::PAID->value, PaymentStatus::PENDING->value])))))
                ->orderBy('id')->get(['id', 'uuid', 'short_code', 'store_id', 'status', 'payment_status', 'store_refund_review_at']);
            if ($orders->isEmpty()) {
                return null;
            }
            $payments = Payment::query()->whereIn('order_id', $orders->pluck('id'))
                ->get(['id', 'order_id', 'provider', 'provider_transaction_id', 'amount', 'status', 'payload', 'shift_id'])->groupBy('order_id');
            /** @var object{id: int, uuid: string, short_code: string|null, store_id: int}|null $owed */
            $owed = $orders->first(function (object $order) use ($payments, $closed, $finished): bool {
                $own = $payments->get($order->id, collect());

                return $order->store_refund_review_at !== null
                    || (in_array($order->status, $closed, true) && $order->payment_status === PaymentStatus::PAID->value && !StoreOwnRefund::allReturned($own))
                    || $own->contains(fn (Payment $payment) => $payment->provider !== 'keshbek' && (TillMoney::dueOf($payment, OrderStatus::from($order->status))->isPositive()
                        || (!TillMoney::took($payment) && StoreOwnRefund::leftByHand($payment)->isPositive())
                        || PaylovPayments::isBeingRefunded($payment) || (in_array($order->status, $finished, true) && PaylovPayments::isUnconfirmed($payment))));
            });

            return $owed;
        });
    }

    /** `why` of moneyHold(): money is owed (owedOrder) */
    public const MONEY_OWED = 'owed';

    /** `why` of moneyHold(): a refund request nobody decided */
    public const MONEY_UNDECIDED = 'undecided';

    /** `why` of moneyHold(): a paid order nobody finished */
    public const MONEY_UNFINISHED = 'unfinished';

    /**
     * L review: the own order whose real money (not keshbek, which goes with the account) holds the erasure without a limit:
     * one that owes it (owedOrder), one whose refund was asked for and nobody decided, or one paid (or with a payment Paylov
     * has not confirmed) that nobody finished: each can still end in money to give back, and nobody could be paid once the
     * account is erased. A person of RIZQIM ends the last two (HeldDeletionsSource lists them).
     *
     * @phpstan-impure
     *
     * @return array{order: object{id: int, uuid: string, short_code: string|null, store_id: int}, why: string}|null
     */
    public static function moneyHold(int $userId): ?array
    {
        $owed = self::owedOrder($userId);
        if ($owed !== null) {
            return ['order' => $owed, 'why' => self::MONEY_OWED];
        }

        return TenantRls::asApp(function () use ($userId): ?array {
            $columns = ['id', 'uuid', 'short_code', 'store_id'];
            /** @var object{id: int, uuid: string, short_code: string|null, store_id: int}|null $undecided */
            $undecided = self::ownOrders($userId)->whereIn('id', DB::table('order_refund_requests')->where('status', OrderRefundRequest::PENDING)->select('order_id'))
                ->where('payment_method', '<>', 'keshbek')->orderBy('id')->first($columns);
            if ($undecided !== null) {
                return ['order' => $undecided, 'why' => self::MONEY_UNDECIDED];
            }

            $unfinished = self::ownOrders($userId)->whereNotIn('status', array_map(fn (OrderStatus $status) => $status->value, self::FINISHED))->orderBy('id')->get($columns);
            $paid = $unfinished->isEmpty() ? collect() : Payment::query()->whereIn('order_id', $unfinished->pluck('id'))->where('provider', '<>', 'keshbek')
                ->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::PENDING->value])->get(['id', 'order_id', 'provider', 'provider_transaction_id', 'status', 'payload'])
                ->filter(fn (Payment $payment) => $payment->status === PaymentStatus::PAID || PaylovPayments::isUnconfirmed($payment))->pluck('order_id')->all();
            /** @var object{id: int, uuid: string, short_code: string|null, store_id: int}|null $order */
            $order = $unfinished->first(fn (object $order) => in_array((int) $order->id, array_map('intval', $paid), true));

            return $order === null ? null : ['order' => $order, 'why' => self::MONEY_UNFINISHED];
        });
    }

    /**
     * A complaint of the account that nobody has closed: neither the store's side (status) nor support's
     * (support_status) is done with it. It postpones a due erasure (a refund decided on it must find the person),
     * within the same limit as an open order; it does not refuse the request.
     */
    public static function hasOpenComplaint(int $userId): bool
    {
        return self::openComplaintIds($userId) !== [];
    }

    /** @return list<int> the ids of those complaints (what the audit names when an erasure goes ahead over them) */
    public static function openComplaintIds(int $userId): array
    {
        // complaints are not under the tenant policy: a plain read sees every store's
        return DB::table('complaints')->where('user_id', $userId)
            ->where('status', '<>', 'closed')->where('support_status', '<>', ComplaintSupportStatus::RESOLVED->value)
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** What a deletion would forfeit of a balance: the positive part (a debt is not forgiven, it is carried) */
    public static function atStake(Money $balance): Money
    {
        return $balance->isPositive() ? $balance : Money::zero();
    }

    private function balance(int $userId): Money
    {
        return Money::of((string) DB::table('users')->where('id', $userId)->value('balance'));
    }

    /**
     * The request that already waits, looked for BEFORE what refuses a new one (contract 6.1: asking again answers the
     * same state): the unfinished or unpaid order that holds a standing request must not answer it with
     * `active_orders`. Only for a customer row: an account that became staff meanwhile is refused as staff.
     */
    private function standing(User $user): ?AccountDeletionRequest
    {
        return self::isStaffAccount($user) ? null : $this->pending((int) $user->getKey());
    }

    /** The refusal in words that are true: an unfinished order, or money that is still to come back */
    public static function activeOrders(int $userId): AccountDeletionException
    {
        return self::hasUnfinishedOrders($userId) ? AccountDeletionException::activeOrders() : AccountDeletionException::moneyOwed();
    }

    private function refuseBlocked(User $user): void
    {
        match ($this->blocker($user)) {
            AccountDeletionException::STAFF_ACCOUNT => throw AccountDeletionException::staffAccount(),
            AccountDeletionException::ACTIVE_ORDERS => throw self::activeOrders((int) $user->getKey()),
            default => null,
        };
    }

    private function requireKeshbekConfirmation(int $userId, bool $confirmed): void
    {
        $atStake = self::atStake($this->balance($userId));
        if ($atStake->isPositive() && !$confirmed) {
            throw AccountDeletionException::keshbekConfirmationRequired($atStake->toString());
        }
    }

    /**
     * The SMS code for an account with a proved phone; else a Mini App token (no device) minted within the last
     * minutes, which only a fresh Telegram initData gives. A code is spent only by a success.
     */
    private function requireProof(User $user, ?string $code, ?PersonalAccessToken $token): void
    {
        if (self::hasProvedPhone($user)) {
            if (!is_string($code) || $code === '' || app(PhoneOtpService::class)->verify((string) $user->phone, $code) !== null) {
                throw AccountDeletionException::codeInvalid();
            }

            return;
        }

        $minutes = max(1, (int) config('account_deletion.fresh_sign_in_minutes', 5));
        $fresh = $token !== null && $token->getAttribute('device_id') === null
            && $token->created_at !== null && $token->created_at->greaterThanOrEqualTo(now()->subMinutes($minutes));
        if (!$fresh) {
            throw AccountDeletionException::reauthRequired();
        }
    }

    /**
     * The audit journal's row: the account's id and the facts, never a name or a number. No device and no address:
     * a device row named here could not be deleted with the account.
     *
     * @param  array<string, mixed>  $meta
     */
    private function audit(string $action, User $user, array $meta, bool $byThemselves = true): void
    {
        app(AuditLogger::class)->record($action, $user, [], [], $meta, ['actor' => $byThemselves ? $user : null, 'device' => null, 'store_id' => null, 'branch_id' => null, 'ip' => null]);
    }
}
