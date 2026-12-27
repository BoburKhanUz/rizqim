<?php

namespace App\Domain\Pos\Accounts;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalIssuer;
use App\Domain\Fiscal\FiscalLineBuilder;
use App\Domain\Fiscal\FiscalPayment;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Pos\Booking\BookingDepositService;
use App\Domain\Pos\Contracts\CustomerAccountLedger;
use App\Domain\Pos\Contracts\PosTender;
use App\Enums\UserRole;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountEntry;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Customer accounts (nasiya, research report R18 and §5 "sotuv → kredit"). The debt (`balance`) moves only here, under
 * the account's row lock, each move an entry with the balance after it:
 *
 *  - charge (CustomerAccountLedger, called by P3-18 when a bill is closed on credit with PosTender::ACCOUNT): refused
 *    for an unknown or blocked account, an account of another store (or of a branch the approving manager does not
 *    work in) and above the credit limit; the approving manager is recorded; one charge per bill (a retry of the same
 *    bill and amount is a no-op). The full SALE receipt is P3-18's, issued when the bill closes;
 *  - repayment: money received (cash, card, QR) with a CREDIT receipt (no fiscal sign or QR; VM 943); never more than
 *    the debt;
 *  - adjustment: a manager's correction with a note (a written-off debt).
 *
 * The owner hears on Telegram about each credit of at least config('pos_bookings.credit_alert_threshold') and about
 * every repayment.
 *
 * P6-44: a corporate account's charge also checks its member and limits (CorporateAccounts) and records the member and
 * the business day; it needs a manager's approval only when the account's `charge_approval` is on (approvalRequired).
 */
class CustomerAccountService implements CustomerAccountLedger
{
    public const MAX_AMOUNT = '999999999.99';

    public function __construct(
        protected AuditLogger $audit,
        protected PosOwnerAlerts $alerts,
        protected CorporateAccounts $corporate,
    ) {}

    /**
     * P6-44: a corporate account's charge needs a manager's approval only when its `charge_approval` is on; nasiya
     * always does. Unknown (or another store's) accounts answer true: the charge refuses them anyway.
     */
    public function approvalRequired(string $accountUuid, int $storeId): bool
    {
        $account = CustomerAccount::where('uuid', $accountUuid)->where('store_id', $storeId)->first(['id', 'kind', 'charge_approval']);

        return $account === null || !$account->isCorporate() || $account->charge_approval;
    }

    public function charge(string $accountUuid, Money $amount, string $billUuid, int $approvedByUserId, ?string $memberCode = null, ?string $memberPhone = null): void
    {
        if (!$amount->isPositive() || $amount->isGreaterThan(self::MAX_AMOUNT)) {
            throw new CustomerAccountException("Nasiya summasi noto'g'ri.", 'invalid_amount');
        }

        $approver = User::find($approvedByUserId);
        if ($approver === null || $approver->store_id === null) {
            throw new CustomerAccountException('Tasdiqlagan menejer topilmadi.', 'approver_unknown');
        }

        $entry = DB::transaction(function () use ($accountUuid, $amount, $billUuid, $approver, $memberCode, $memberPhone) {
            $account = CustomerAccount::where('uuid', $accountUuid)->lockForUpdate()->first();

            // Tenant check: the contract carries no store, the approving manager's store is the bill's store
            if ($account === null || (int) $account->store_id !== (int) $approver->store_id) {
                throw new CustomerAccountException('Nasiya hisobi topilmadi.', 'account_not_found', 404);
            }
            if ($account->branch_id !== null && $approver->role !== UserRole::OWNER && $approver->branch_id !== null
                && (int) $approver->branch_id !== (int) $account->branch_id) {
                throw new CustomerAccountException('Bu nasiya hisobi boshqa filialniki.', 'account_other_branch', 403);
            }

            $existing = CustomerAccountEntry::where('customer_account_id', $account->id)
                ->where('type', CustomerAccountEntryType::CHARGE->value)
                ->where('bill_uuid', $billUuid)
                ->first();
            if ($existing !== null) {
                if (Money::of($existing->amount)->equals($amount)) {
                    return null; // the same bill again (a retried close)
                }

                throw new CustomerAccountException('Bu schyot nasiyaga allaqachon boshqa summada yozilgan.', 'already_charged', 409);
            }

            if ($account->is_blocked) {
                throw new CustomerAccountException("\"{$account->name}\" nasiya hisobi bloklangan.", 'account_blocked');
            }

            // P6-44: a corporate account's member, daily, meals and monthly limits, by the bill's business day
            $member = null;
            $businessDate = null;
            if ($account->isCorporate()) {
                $businessDate = $this->corporate->businessDateOf($billUuid, $account);
                $member = $this->corporate->memberOf($account, $memberCode, $memberPhone);
                $this->corporate->assertCanCharge($account, $member, $amount, $businessDate, $billUuid);
            }

            $balance = Money::of($account->balance)->plus($amount);
            if ($account->credit_limit !== null && $balance->isGreaterThan($account->credit_limit)) {
                $room = Money::max(Money::zero(), Money::of($account->credit_limit)->minus($account->balance));
                throw new CustomerAccountException(
                    $account->isCorporate()
                        ? "Korxona hisobining kredit limiti yetmaydi: limit {$account->credit_limit} so'm, qarz {$account->balance} so'm, yana ko'pi bilan {$room->toString()} so'm yozish mumkin."
                        : "Nasiya limiti yetmaydi: limit {$account->credit_limit} so'm, qarz {$account->balance} so'm, yana ko'pi bilan {$room->toString()} so'm yozish mumkin.",
                    $account->isCorporate() ? 'account_credit_limit' : 'credit_limit_exceeded',
                    422,
                    ['credit_limit' => $account->credit_limit, 'balance' => $account->balance, 'available' => $room->toString()],
                );
            }

            $actor = auth()->user();
            $entry = $this->record($account, CustomerAccountEntryType::CHARGE, $amount, [
                'bill_uuid' => $billUuid,
                'user_id' => $actor instanceof User ? $actor->id : $approver->id,
                'approved_by' => $approver->id,
                'branch_id' => $approver->branch_id ?? $account->branch_id,
                'member_id' => $member?->id,
                'business_date' => $businessDate,
            ]);

            $this->audit->record('customer_account.charged', $account, [], [], array_filter([
                'entry_uuid' => $entry->uuid,
                'amount' => $amount->toString(),
                'bill_uuid' => $billUuid,
                'approved_by' => $approver->id,
                'member_uuid' => $member?->uuid,
                'business_date' => $businessDate,
            ], fn ($value) => $value !== null), ['store_id' => (int) $account->store_id, 'branch_id' => $entry->branch_id !== null ? (int) $entry->branch_id : null]);

            return [$account, $entry];
        });

        if ($entry === null) {
            return;
        }

        [$account] = $entry;
        // P6-44: a corporate lunch is routine (the monthly statement shows them), only nasiya is announced
        if (!$account->isCorporate() && $amount->isGreaterThanOrEqualTo((string) config('pos_bookings.credit_alert_threshold', '0'))) {
            $this->alerts->send((int) $account->store_id, '💳 Nasiyaga yozildi: ' . PosOwnerAlerts::sum($amount)
                . "\nMijoz: {$account->name}" . ($account->group_name ? " ({$account->group_name})" : '')
                . "\nJami qarz: " . PosOwnerAlerts::sum($account->balance)
                . "\nTasdiqladi: {$approver->name}");
        }
    }

    /**
     * Review P3-35 (CustomerAccountLedger): the bill's nasiya part refunded at the till: the debt goes down by
     * `amount` with an adjustment keyed by the bill and the refund (`reference`; the same one again is a no-op). Never more than
     * the bill was charged less what was reversed before. Review C7: never refused because the debt was repaid already
     * (a refund is never blocked): the balance may go below zero — the customer's (company's) credit, "Ortiqcha to'lov"
     * in the statement and the account card, used by the next charges.
     */
    public function reverse(string $accountUuid, Money $amount, string $billUuid, string $reference, int $approvedByUserId): void
    {
        if (!$amount->isPositive() || $amount->isGreaterThan(self::MAX_AMOUNT)) {
            throw new CustomerAccountException("Qaytariladigan summa noto'g'ri.", 'invalid_amount');
        }
        $approver = User::find($approvedByUserId);

        DB::transaction(function () use ($accountUuid, $amount, $billUuid, $reference, $approver) {
            $account = CustomerAccount::where('uuid', $accountUuid)->lockForUpdate()->first();
            if ($account === null || ($approver !== null && (int) $account->store_id !== (int) $approver->store_id)) {
                throw new CustomerAccountException('Nasiya hisobi topilmadi.', 'account_not_found', 404);
            }
            $key = mb_substr("bill-reversal:{$billUuid}:{$reference}", 0, 255);
            if (CustomerAccountEntry::where('customer_account_id', $account->id)->where('idempotency_key', $key)->exists()) {
                return; // the same refund again
            }

            $charge = CustomerAccountEntry::where('customer_account_id', $account->id)
                ->where('type', CustomerAccountEntryType::CHARGE->value)
                ->where('bill_uuid', $billUuid)
                ->first();
            $reversed = Money::of(CustomerAccountEntry::where('customer_account_id', $account->id)
                ->where('type', CustomerAccountEntryType::ADJUSTMENT->value)
                ->where('idempotency_key', 'like', "bill-reversal:{$billUuid}:%")
                ->sum('amount'))->negated();
            $left = $charge !== null ? Money::of($charge->amount)->minus($reversed) : Money::zero();
            if ($amount->isGreaterThan($left)) {
                throw new CustomerAccountException("Bu schyot nasiyaga {$left->toString()} so'm yozilgan: undan ko'pini qaytarib bo'lmaydi.", 'reverse_exceeds_charge', 409, ['left' => $left->toString()]);
            }
            $actor = auth()->user();
            $entry = $this->record($account, CustomerAccountEntryType::ADJUSTMENT, $amount->negated(), [
                'note' => "Kassada qaytarildi: schyotning nasiya qismi",
                'idempotency_key' => $key,
                'user_id' => $actor instanceof User ? $actor->id : $approver?->id,
                'approved_by' => $approver?->id,
                'branch_id' => $charge->branch_id ?? $account->branch_id,
                // P6-44: the refund gives the member's day back (the same business day as the charge)
                'member_id' => $charge?->member_id,
                'business_date' => $charge?->business_date?->toDateString(),
            ]);

            $this->audit->record('customer_account.charge_reversed', $account, [], [], [
                'entry_uuid' => $entry->uuid,
                'amount' => $amount->toString(),
                'bill_uuid' => $billUuid,
                'approved_by' => $approver?->id,
            ], ['store_id' => (int) $account->store_id, 'branch_id' => $entry->branch_id !== null ? (int) $entry->branch_id : null]);

            $this->alerts->send((int) $account->store_id, "↩️ Nasiya qaytarildi: " . PosOwnerAlerts::sum($amount)
                . "\nMijoz: {$account->name}"
                . (Money::of($account->balance)->isNegative() ? "\nOrtiqcha to'lov: " . PosOwnerAlerts::sum(Money::of($account->balance)->abs()) : "\nQolgan qarz: " . PosOwnerAlerts::sum($account->balance))
                . ($approver !== null ? "\nTasdiqladi: {$approver->name}" : ''));
        });
    }

    /**
     * Audit au1 F1: the shift open on the terminal, locked for a money write (PosShift::lockForMoney); none (or no
     * terminal: a normal sign-in has no drawer) refuses a CASH repayment with 409 `repayment_needs_shift`. A repayment
     * is not a sale: the guest's bill is never held up by this, and card and QR repayments need no shift.
     */
    private function drawerShift(CustomerAccount $account, ?int $deviceId): int
    {
        $shiftId = $deviceId === null ? null : \App\Models\PosShift::where('device_id', $deviceId)
            ->where('store_id', $account->store_id)
            ->where('status', \App\Domain\Pos\Shifts\ShiftStatus::OPEN->value)
            ->value('id');
        $shift = $shiftId !== null ? \App\Models\PosShift::lockForMoney((int) $shiftId) : null;
        // Read again under the lock: a Z that closed it meanwhile is seen
        if ($shift === null || !$shift->isOpen()) {
            throw new CustomerAccountException("Naqd qarz to'lovini kassada oling: naqd pul ochiq smenali kassada qabul qilinadi.", 'repayment_needs_shift', 409);
        }

        return (int) $shift->id;
    }

    /**
     * Money received against the debt, with its CREDIT receipt. Idempotent by `key` (the request's Idempotency-Key).
     */
    public function repay(CustomerAccount $account, Money $amount, PosTender $tender, ?string $cardType, ?string $transactionId, ?string $note, ?string $key, User $actor, ?int $deviceId, ?int $branchId): CustomerAccountEntry
    {
        if (!in_array($tender, [PosTender::CASH, PosTender::CARD, PosTender::QR], true)) {
            throw new CustomerAccountException("Qarz faqat naqd, karta yoki QR bilan to'lanadi.", 'invalid_tender');
        }
        if (!$amount->isPositive() || $amount->isGreaterThan(self::MAX_AMOUNT)) {
            throw new CustomerAccountException("To'lov summasi noto'g'ri.", 'invalid_amount');
        }

        $store = Store::findOrFail($account->store_id);
        // Built before the money is recorded: a fiscal setup problem refuses the repayment
        $line = app(FiscalLineBuilder::class)->forCharge($store, 'credit', $amount);

        $entry = DB::transaction(function () use ($account, $amount, $tender, $cardType, $transactionId, $note, $key, $actor, $deviceId, $branchId) {
            // The retry of a repayment already taken is answered with it, whatever happened to the shift since
            if ($key !== null && ($existing = CustomerAccountEntry::where('customer_account_id', $account->id)->where('idempotency_key', $key)->first())) {
                return $existing;
            }
            // Audit au1 F1: cash goes into a drawer, so a cash repayment is taken on a terminal with its shift open
            // and belongs to that shift (ShiftReport::repayments); the row lock keeps a closing Z from missing it.
            // The shift first, then the account: the order a payment on credit takes them in (PaymentService)
            $shiftId = $tender === PosTender::CASH ? $this->drawerShift($account, $deviceId) : null;

            $account = CustomerAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();

            if ($key !== null && ($existing = CustomerAccountEntry::where('customer_account_id', $account->id)->where('idempotency_key', $key)->first())) {
                return $existing;
            }

            if ($amount->isGreaterThan($account->balance)) {
                throw new CustomerAccountException(
                    "To'lov qarzdan ko'p: qarz {$account->balance} so'm.",
                    'more_than_debt',
                    422,
                    ['balance' => $account->balance],
                );
            }

            $entry = $this->record($account, CustomerAccountEntryType::REPAYMENT, $amount->negated(), [
                'tender' => $tender->value,
                'card_type' => $tender === PosTender::CARD ? $cardType : null,
                'transaction_id' => $tender !== PosTender::CASH ? $transactionId : null,
                'note' => $note,
                'idempotency_key' => $key,
                'device_id' => $deviceId,
                'shift_id' => $shiftId,
                'user_id' => $actor->id,
                'branch_id' => $branchId,
            ]);

            $this->audit->record('customer_account.repaid', $account, [], [], [
                'entry_uuid' => $entry->uuid,
                'amount' => $amount->toString(),
                'tender' => $tender->value,
            ], ['actor' => $actor]);

            $this->alerts->send((int) $account->store_id, "✅ Nasiya to'landi: " . PosOwnerAlerts::sum($amount)
                . " ({$tender->value})\nMijoz: {$account->name}\nQolgan qarz: " . PosOwnerAlerts::sum($account->balance)
                . "\nQabul qildi: {$actor->name}");

            return $entry;
        });

        if ($entry->fiscal_receipt_uuid === null) {
            try {
                $result = app(FiscalIssuer::class)->issue(new FiscalDocument(
                    FiscalReceiptType::CREDIT,
                    (int) $account->store_id,
                    $entry->branch_id !== null ? (int) $entry->branch_id : null,
                    $deviceId,
                    [$line],
                    [new FiscalPayment(BookingDepositService::formOf((string) $entry->tender), $amount, cardType: $entry->card_type, transactionId: $entry->transaction_id)],
                    $amount,
                    "customer_account_entry:{$entry->uuid}:credit",
                    null,
                    'customer_account_entry',
                    (int) $entry->id,
                ));
                $entry->forceFill(['fiscal_receipt_uuid' => $result->receiptUuid, 'fiscal_status' => $result->status])->save();
            } catch (Throwable $e) {
                // The money is recorded; the receipt shows as fiscal_status `error` (P3-11 retries a `pending` one)
                report($e);
                Log::warning("Customer account repayment {$entry->uuid}: the credit receipt failed: {$e->getMessage()}");
                $entry->forceFill(['fiscal_status' => 'error'])->save();
            }
        }

        return $entry->refresh();
    }

    /**
     * A manager's correction: `amount` > 0 adds to the debt, < 0 takes from it (a write-off). A write-off never takes
     * the debt below zero; adding is always allowed (it also corrects an overpayment left by a refund, review C7).
     */
    public function adjust(CustomerAccount $account, Money $amount, string $note, User $actor, ?int $deviceId, ?int $branchId): CustomerAccountEntry
    {
        if ($amount->isZero() || $amount->abs()->isGreaterThan(self::MAX_AMOUNT)) {
            throw new CustomerAccountException("Tuzatish summasi noto'g'ri.", 'invalid_amount');
        }

        return DB::transaction(function () use ($account, $amount, $note, $actor, $deviceId, $branchId) {
            $account = CustomerAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            if ($amount->isNegative() && Money::of($account->balance)->plus($amount)->isNegative()) {
                throw new CustomerAccountException("Tuzatishdan keyin qarz manfiy bo'lib qoladi: qarz {$account->balance} so'm.", 'more_than_debt');
            }

            $entry = $this->record($account, CustomerAccountEntryType::ADJUSTMENT, $amount, [
                'note' => $note,
                'device_id' => $deviceId,
                'user_id' => $actor->id,
                'approved_by' => $actor->id,
                'branch_id' => $branchId,
            ]);

            $this->audit->record('customer_account.adjusted', $account, [], [], [
                'entry_uuid' => $entry->uuid,
                'amount' => $amount->toString(),
                'note' => $note,
            ], ['actor' => $actor]);

            return $entry;
        });
    }

    /**
     * Writes the entry and moves the locked account's balance by `amount`.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function record(CustomerAccount $account, CustomerAccountEntryType $type, Money $amount, array $attributes): CustomerAccountEntry
    {
        $balance = Money::of($account->balance)->plus($amount);
        $account->forceFill(['balance' => $balance->toString()])->save();

        return CustomerAccountEntry::create($attributes + [
            'customer_account_id' => $account->id,
            'store_id' => $account->store_id,
            'type' => $type,
            'amount' => $amount->toString(),
            'balance_after' => $balance->toString(),
        ]);
    }
}
