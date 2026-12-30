<?php

namespace App\Http\Controllers\Api\V1\PosBilling;

use App\Domain\Pos\Billing\BillFiscalizer;
use App\Domain\Pos\Billing\BillPrintRequests;
use App\Domain\Pos\Billing\BillPresenter;
use App\Domain\Pos\Billing\BillService;
use App\Domain\Pos\Billing\BillSplitter;
use App\Domain\Pos\Billing\BillStatus;
use App\Domain\Pos\Billing\OrderCloser;
use App\Domain\Pos\Billing\PaymentService;
use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Contracts\PosTender;
use App\Domain\Pos\Setup\PosModule;
use App\Domain\Pos\Setup\PosModules;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\PosRefund;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * P3-18: an order's bills (schyot), splitting, printing, payments and closing (POS_SPEC 2.9; docs/API.md "Schyot,
 * to'lov va smena"). Business rules: BillService, PaymentService, BillFiscalizer, OrderCloser.
 */
#[Group('POS: billing', "Kassa: schyot, bo'lish, to'lov, qaytarish, smena, X/Z va menejer tasdig'i (P3-18).")]
#[HeaderParameter('Idempotency-Key', description: "Required on every change: a new UUID per action, the same one when retrying it (428 without).", type: 'string')]
class PosBillController extends PosBillingController
{
    private const STATE = 'array{order: ' . BillPresenter::ORDER . ', bills: list<' . BillPresenter::BILL . '>, refunds: list<' . BillPresenter::REFUND . '>}';

    /**
     * An order's bills
     *
     * The order's billing state (`billed_amount`, `paid_amount`, `unbilled_amount`: what no bill carries yet, e.g. a
     * round added after the bill was printed; `fiscal_pending`: a bill is paid but its receipt is not issued yet,
     * "fiskal kutmoqda"; `bills_out_of_date`: the order changed after its open bills were made: bill again), its bills
     * (void ones only with `all=1`) with their lines, charges, per-guest amount and payments, and its refunds. Needs
     * orders.view in the order's branch.
     */
    #[QueryParameter('all', description: 'Include voided bills.', type: 'boolean', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::STATE . '}')]
    public function index(Request $request, BillPresenter $presenter, string $uuid): JsonResponse
    {
        $user = $this->staff($request);
        $order = $this->order($user, $uuid);

        return $this->success($this->state($order, $presenter, $request->boolean('all')));
    }

    /**
     * Make or split the bill
     *
     * Bills what is left to bill of the order (bills already being paid stay; other open or printed bills are voided
     * and made again). `mode`: `single` (one bill), `equal` (`parts` bills with the same total; the remainder tiyin on
     * the first), `items` (`bills`: each with its `items` — `order_item_id` and `quantity`, fractions too, e.g. 0.5 of
     * 1.5 kg; every line left must be given out in full; optional `guests` for the per-guest amount). The discount and
     * the charges (room fee, minimum spend top-up, service charge, place fee) are shared in proportion; all shares are
     * exact to the tiyin. `by_guest` (P6-24, the guest_split module, 403 `module_disabled`): one bill per guest
     * (`seat_no` of the lines, lowest first, `seat_no` on the bill); a line with no seat is shared equally among those
     * guests (the remainder on the first guest's bill); 422 `no_seat_lines` when no line has a guest number.
     * `version`: the order's (409 `version_conflict` when stale). One bill: orders.manage or
     * pos.take_payment; splitting: pos.take_payment (403 `permission_denied`). A waiter bills only their own orders
     * (another waiter's: a manager's `approval_token` for orders.manage, else 403 `approval_required`). 409
     * `nothing_to_bill`, `order_closed`,
     * `not_pos_order`, `banquet_settle_first` (an in-progress banquet event's order: billed by POST
     * /pos/banquets/{uuid}/settle only; `event_uuid`); 422 `items_not_covered`, `bill_empty`, `item_not_billable`, `parts_invalid`.
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . self::STATE . '}')]
    public function store(Request $request, BillService $bills, BillPresenter $presenter, string $uuid): JsonResponse
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        $data = $request->validate([
            'version' => 'required|integer|min:0|max:2147483647',
            'mode' => ['required', 'string', Rule::in(['single', 'equal', 'items', 'by_guest'])],
            'parts' => 'required_if:mode,equal|nullable|integer|min:1|max:' . BillSplitter::MAX_PARTS,
            'bills' => 'required_if:mode,items|nullable|array|min:1|max:' . BillSplitter::MAX_PARTS,
            'bills.*.items' => 'required|array|min:1|max:200',
            'bills.*.items.*.order_item_id' => 'required|integer|min:1|max:999999999999',
            'bills.*.items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999', 'regex:/^\d+(\.\d{1,3})?$/'],
            'bills.*.guests' => 'nullable|integer|min:1|max:500',
            'approval_token' => 'nullable|string|max:100',
        ]);
        $order = $this->order($user, $uuid);
        // P6-24: splitting by guest is a new flow of the guest_split module (single, equal and items never ask)
        if ($data['mode'] === 'by_guest' && $order->branch_id !== null) {
            app(PosModules::class)->assertEnabled(Branch::findOrFail($order->branch_id), PosModule::GUEST_SPLIT);
        }

        $bills->create(
            $user,
            $order,
            $data['mode'],
            (int) ($data['parts'] ?? 1),
            array_map(fn (array $bill) => [
                'items' => array_map(fn (array $item) => ['order_item_id' => (int) $item['order_item_id'], 'quantity' => (string) $item['quantity']], $bill['items']),
                'guests' => isset($bill['guests']) ? (int) $bill['guests'] : null,
            ], $data['mode'] === 'items' ? (array) $data['bills'] : []),
            (int) $data['version'],
            $this->terminal($user),
            $this->applied($request),
            $data['approval_token'] ?? null,
        );

        return $this->success($this->state($order->refresh(), $presenter, false), 'Schyot tayyor.', 201);
    }

    /**
     * Print the bill
     *
     * Returns the bill to print ("Bu fiskal chek emas" is the template's). The first print hands it to the guest and
     * locks the order (`bill_locked_at`: voids and discounts need a manager from then on); printing again is a copy:
     * `copy: true`, print "NUSXA"; it needs pos.reprint_bill or a manager's `approval_token` (403 `approval_required`).
     * An open bill made before the order changed: 409 `order_changed` (bill again). Optional `version` (409 when
     * stale). Needs orders.manage or pos.take_payment.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{bill: ' . BillPresenter::BILL . ', copy: bool, order: ' . BillPresenter::ORDER . '}}')]
    public function print(Request $request, BillService $bills, BillPresenter $presenter, string $uuid): JsonResponse
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        $data = $request->validate([
            'version' => 'nullable|integer|min:0|max:2147483647',
            'approval_token' => 'nullable|string|max:100',
        ]);
        [$bill] = $this->bill($user, $uuid);

        $result = $bills->print($user, $bill, $data['approval_token'] ?? null, $this->terminal($user), isset($data['version']) ? (int) $data['version'] : null, $this->applied($request));

        return $this->success([
            'bill' => $presenter->bill($result['bill']),
            'copy' => $result['copy'],
            'order' => $presenter->order(Order::findOrFail($result['bill']->order_id)),
        ], $result['copy'] ? 'Schyot nusxasi.' : 'Schyot chiqarildi.');
    }

    /**
     * Ask the till to print the bill again
     *
     * The waiter app's "Schyotni qayta chiqarish" (P6 stage A): the branch's printing till prints the bill as a pre-check
     * ("Bu fiskal chek emas", marked "NUSXA") on the branch's bill printer; it hears `bill.print_requested`
     * (`reprint: true`) on `pos-branch.{id}`. It needs pos.reprint_bill or a manager's `approval_token` for
     * it (403 `approval_required`), like a copy printed at the till, and is audited as `pos.bill_reprinted` with the
     * requester. Never fiscal; the bill's copy count does not move. A voided bill: 409 `bill_void`. A waiter asks for
     * their own orders only (another waiter's: a manager's approval). Answers who prints: `printer_id` (null: that
     * till's own receipt printer), `target_device` (null: every till of the branch).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{request_id: string, printer_id: int|null, target_device: string|null}}')]
    public function printRequest(Request $request, string $uuid): JsonResponse
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        $data = $request->validate([
            'approval_token' => 'nullable|string|max:100',
        ]);
        [$bill] = $this->bill($user, $uuid);

        $result = app(BillPrintRequests::class)->reprint($user, $bill, $data['approval_token'] ?? null, $this->terminal($user));

        return $this->success($result, 'Schyot qayta chiqarishga yuborildi.');
    }

    /**
     * Take payment for a bill
     *
     * One or more `tenders` (a mixed payment), each with the `amount` it pays of the bill: `cash` (optional
     * `tendered_amount`: what the guest gave, the change is worked out), `card` (a separate bank terminal:
     * `card_type` — uzcard, humo, visa, mastercard, unionpay, mir, other — and the terminal's `transaction_id` are
     * required; P6-16: in "faqat terminal" mode `transaction_id` is the terminal's RRN, and `card_last4` — the card's
     * last four digits from the slip — is optional, 422 `card_last4_invalid` when it is not four digits; both go on the
     * receipt's card payment), `qr` (optional `reference`), `prepayment` (the booking's deposit, at most what is left of it, once
     * per bill), `account` (nasiya: `account_uuid`; needs customer_accounts.manage or a manager's `approval_token`;
     * once per bill; P6-44: a corporate account takes `member_code` — the talon — or `member_phone`, needs the
     * approval only when its `charge_approval` is on, and is refused over its limits: 422 `member_required`,
     * `member_inactive`, `member_daily_limit`, `member_meals_used`, `account_monthly_limit`, `account_credit_limit`,
     * 404 `member_not_found`), `voucher` (P6-43: a gift certificate, `voucher_code` as printed or scanned; at most its
     * balance; the sale receipt shows the part as prepayment: 422 `voucher_code_required`, 404 `voucher_not_found`,
     * 409 `voucher_insufficient`, `voucher_blocked`, `voucher_expired`, `voucher_used`, `voucher_already_on_bill`;
     * online only). Payments may come in several requests; together they never exceed the bill (422 `overpayment`).
     * The money lands in the open shift of the terminal (or `shift_uuid`; 409 `shift_not_open`). An in-progress
     * banquet event's order is paid on its settlement bill only (409 `banquet_settle_first` with `event_uuid`). When the bill is
     * covered, its sale receipt is asked for: the bill is `paid` once the receipt is issued (`fiscal.status`), and the
     * order is closed (delivered, paid, table free) once all its bills are. P6-22: a cash, card or QR tender may
     * carry `tip_amount` (choy puli, on top of what it pays; cash: `tendered_amount` must cover both) or, for cash,
     * `tip_from_change` (the change, or `tip_amount` of it, left as the tip); `tip_staff_id`: whom the tips go to
     * (personal mode; else the order's waiter) — someone other than the order's waiter must be of the branch's tip
     * roles (422 `tip_staff_not_eligible`; waiters by default) and needs tips.manage or a manager's
     * `tip_approval_token` for it (403 `approval_required`, data.permission tips.manage), all before any money is
     * taken. Tips are never on the receipt nor part of the bill (`tips_amount`
     * on the bill); they need the `tips` module (403 module_disabled); 422 `tip_tender_invalid`, `tip_invalid`,
     * `tip_from_change_invalid`, `tip_staff_not_found`. A receipt not issued yet leaves the bill
     * "fiskal kutmoqda" (`fiscal.status` pending or failed): retry with `.../fiscal-retry`. A line without MXIK: 422
     * `mxik_missing` before any money is taken. Optional `version`. Needs pos.take_payment.
     *
     * A bill whose `total` is 0 (a 100% discount) is settled with `tenders: []`: no payment and no fiscal receipt
     * (`fiscal.status` = `not_required`), the bill is `paid`, the order closes, the shift's X/Z shows it under
     * `discounts.complimentary`. `tenders: []` on a bill with something to pay: 422 `tenders_required`; a tender on a zero
     * bill: 422 `nothing_to_pay`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{bill: ' . BillPresenter::BILL . ', order: ' . BillPresenter::ORDER . '}}')]
    public function pay(Request $request, PaymentService $payments, BillPresenter $presenter, string $uuid): JsonResponse
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        $data = $request->validate([
            // Present, and empty only for a bill with nothing to pay (a 100% discount: settled as complimentary)
            'tenders' => 'present|array|max:10',
            'tenders.*.tender' => ['required', 'string', Rule::in(array_map(fn (PosTender $tender) => $tender->value, PosTender::cases()))],
            'tenders.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'tenders.*.tendered_amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'tenders.*.card_type' => 'nullable|string|max:16',
            'tenders.*.transaction_id' => 'nullable|string|max:64',
            'tenders.*.card_last4' => 'nullable|string|max:4',
            'tenders.*.reference' => 'nullable|string|max:100',
            'tenders.*.account_uuid' => 'nullable|uuid',
            // P6-43: the gift certificate spent (`voucher` tender)
            'tenders.*.voucher_code' => 'nullable|string|max:32',
            // P6-44: a corporate account's member: the talon code or the phone
            'tenders.*.member_code' => 'nullable|string|max:32',
            'tenders.*.member_phone' => 'nullable|string|max:32',
            // P6-22: a tip on top of the tender, or the cash change left as one
            'tenders.*.tip_amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'tenders.*.tip_from_change' => 'nullable|boolean',
            'tip_staff_id' => 'nullable|integer|min:1|max:999999999999999999',
            'tip_approval_token' => 'nullable|string|max:100',
            'approval_token' => 'nullable|string|max:100',
            'shift_uuid' => 'nullable|uuid',
            'version' => 'nullable|integer|min:0|max:2147483647',
        ]);
        [$bill] = $this->bill($user, $uuid);

        $bill = $payments->pay(
            $user,
            $bill,
            array_map(fn (array $tender) => array_map(fn ($value) => is_scalar($value) ? (string) $value : null, $tender), $data['tenders'] ?? []),
            $data['approval_token'] ?? null,
            $data['shift_uuid'] ?? null,
            isset($data['version']) ? (int) $data['version'] : null,
            $this->terminal($user),
            $this->applied($request),
            tipStaffId: isset($data['tip_staff_id']) ? (int) $data['tip_staff_id'] : null,
            tipApprovalToken: $data['tip_approval_token'] ?? null,
        );

        return $this->success([
            'bill' => $presenter->bill($bill),
            'order' => $presenter->order(Order::findOrFail($bill->order_id)),
        ], $bill->status === BillStatus::PAID ? "To'landi." : "To'lov qabul qilindi.");
    }

    /**
     * Ask again for a bill's receipt
     *
     * For a bill whose payments cover it but whose sale receipt is not issued ("fiskal kutmoqda": pending or failed):
     * asks the fiscal provider again (same receipt, never a second one; P3-35: a receipt the provider refused is sent
     * again too); issued: the bill is paid and the order closed when every bill is. Needs pos.take_payment.
     *
     * With fiscal.refused_ways_out on the receipt goes with today's fiscal data of the menu (MXIK, package code, unit,
     * VAT); its total, payments and time are those of the sale. 409, nothing sent: `tax_regime_changed` (`stored`,
     * `current`: the owner says yes in the panel), `sale_changed` (the bill's total is not the receipt's).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{bill: ' . BillPresenter::BILL . ', order: ' . BillPresenter::ORDER . '}}')]
    #[ApiDocResponse(409, 'tax_regime_changed, sale_changed (fiscal.refused_ways_out)', type: 'array{success: false, message: string, data: array{reason: string, stored?: string, current?: string}}')]
    public function fiscalRetry(Request $request, BillFiscalizer $fiscalizer, BillPresenter $presenter, string $uuid): JsonResponse
    {
        $user = $this->staff($request);
        [$bill] = $this->bill($user, $uuid);

        $bill = $fiscalizer->retry($bill, $user);

        return $this->success([
            'bill' => $presenter->bill($bill),
            'order' => $presenter->order(Order::findOrFail($bill->order_id)),
        ]);
    }

    /**
     * Close a paid order
     *
     * Closes the order when everything on it is on paid bills (receipts issued): delivered, paid, table free. Payments
     * close it by themselves; this is for a close that was interrupted, and asks again for receipts still pending
     * first. Calling it on a closed order returns it. Not settled yet: 409 `order_not_settled` (with what is left).
     * Needs pos.take_payment.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::STATE . '}')]
    public function close(Request $request, BillFiscalizer $fiscalizer, OrderCloser $closer, BillPresenter $presenter, string $uuid): JsonResponse
    {
        $user = $this->staff($request);
        $this->requireIdempotencyKey($request);
        $order = $this->order($user, $uuid);

        if ($order->closed_at === null) {
            OrderBill::where('order_id', $order->id)->whereNotNull('shift_id')
                ->whereNotIn('status', [BillStatus::PAID->value, BillStatus::VOID->value])
                ->get()
                ->each(fn (OrderBill $bill) => $fiscalizer->issue($bill, $user));

            $closed = DB::transaction(function () use ($order, $closer, $user, $request) {
                $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($order->closed_at !== null) {
                    return true;
                }
                $closed = $closer->closeIfSettled($order, $user);
                if ($closed) {
                    $this->idempotency->markApplied($request);
                }

                return $closed;
            });

            if (!$closed) {
                $state = $presenter->order($order->refresh());
                throw PosActionException::conflict('order_not_settled', "Buyurtma hali to'liq to'lanmagan yoki fiskal chek kutilmoqda.", [
                    'unbilled_amount' => $state['unbilled_amount'],
                    'fiscal_pending' => $state['fiscal_pending'],
                ]);
            }
        }

        return $this->success($this->state($order->refresh(), $presenter, false), 'Buyurtma yopildi.');
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Order $order, BillPresenter $presenter, bool $all): array
    {
        $bills = OrderBill::where('order_id', $order->id)
            ->when(!$all, fn ($query) => $query->current())
            ->orderBy('number')
            ->get();

        return [
            'order' => $presenter->order($order),
            'bills' => $bills->map(fn (OrderBill $bill) => $presenter->bill($bill, $order))->values()->all(),
            'refunds' => PosRefund::where('order_id', $order->id)->orderBy('id')->get()
                ->map(fn (PosRefund $refund) => $presenter->refund($refund))->values()->all(),
        ];
    }
}
