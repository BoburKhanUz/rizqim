// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_pos_bill_print_requests_response.dart';
import '../models/get_v1_pos_courier_cash_response.dart';
import '../models/get_v1_pos_fiscal_receipts_uuid_response.dart';
import '../models/get_v1_pos_order_refunds_response.dart';
import '../models/get_v1_pos_orders_uuid_bills_response.dart';
import '../models/get_v1_pos_shifts_current_response.dart';
import '../models/get_v1_pos_shifts_response.dart';
import '../models/get_v1_pos_shifts_uuid_courier_cash_response.dart';
import '../models/get_v1_pos_shifts_uuid_response.dart';
import '../models/get_v1_pos_shifts_uuid_x_report_response.dart';
import '../models/pos_courier_cash_payout_request.dart';
import '../models/pos_courier_cash_receive_request.dart';
import '../models/post_v1_pos_approvals_response.dart';
import '../models/post_v1_pos_bill_print_requests_request_id_printed_response.dart';
import '../models/post_v1_pos_bills_uuid_fiscal_manual_response.dart';
import '../models/post_v1_pos_bills_uuid_fiscal_retry_response.dart';
import '../models/post_v1_pos_bills_uuid_payments_response.dart';
import '../models/post_v1_pos_bills_uuid_print_request_response.dart';
import '../models/post_v1_pos_bills_uuid_print_response.dart';
import '../models/post_v1_pos_courier_cash_courier_id_payout_response.dart';
import '../models/post_v1_pos_courier_cash_courier_id_receive_response.dart';
import '../models/post_v1_pos_order_refunds_uuid_pay_response.dart';
import '../models/post_v1_pos_orders_uuid_bills_response.dart';
import '../models/post_v1_pos_orders_uuid_close_response.dart';
import '../models/post_v1_pos_payments_uuid_tender_response.dart';
import '../models/post_v1_pos_refunds_response.dart';
import '../models/post_v1_pos_shifts_response.dart';
import '../models/post_v1_pos_shifts_uuid_cash_movements_response.dart';
import '../models/post_v1_pos_shifts_uuid_close_response.dart';
import '../models/put_v1_pos_shifts_uuid_bank_report_response.dart';
import '../models/put_v1_pos_shifts_uuid_opening_response.dart';
import '../models/v1_pos_approvals_request_body.dart';
import '../models/v1_pos_bills_uuid_payments_request_body.dart';
import '../models/v1_pos_bills_uuid_print_request_body.dart';
import '../models/v1_pos_bills_uuid_print_request_request_body.dart';
import '../models/v1_pos_order_refunds_uuid_pay_request_body.dart';
import '../models/v1_pos_orders_uuid_bills_request_body.dart';
import '../models/v1_pos_payments_uuid_tender_request_body.dart';
import '../models/v1_pos_refunds_request_body.dart';
import '../models/v1_pos_shifts_request_body.dart';
import '../models/v1_pos_shifts_uuid_bank_report_request_body.dart';
import '../models/v1_pos_shifts_uuid_cash_movements_request_body.dart';
import '../models/v1_pos_shifts_uuid_close_request_body.dart';
import '../models/v1_pos_shifts_uuid_opening_request_body.dart';

part 'pos_billing_api.g.dart';

@RestApi()
abstract class PosBillingApi {
  factory PosBillingApi(Dio dio, {String? baseUrl}) = _PosBillingApi;

  /// Manager approval (PIN on the terminal).
  ///
  /// The staff member signed in on the terminal (a staff PIN session) lacks a permission for an action (a void after.
  /// the bill, a discount, a reprint, a refund, cash out, nasiya...): a manager types their own staff id (or staff.
  /// code) and PIN on that terminal. The answer is a one-time `token` for that one `permission` on that terminal,.
  /// valid 60 seconds: send it as `approval_token` with the action. The PIN check and lockout are the sign-in's.
  /// (wrong PIN 422 `pin_invalid`, locked 429 `pin_locked` with Retry-After); a manager without the permission 403.
  /// `approver_not_allowed`. Only from a staff PIN session on a terminal (422 `terminal_required` otherwise). Both.
  /// people are in the audit log (`pos.approval_granted`, and `pos.approval_used` when the action consumes it).
  /// Wave L: `action` names what the manager is asked for when the permission's name would mislead (now.
  /// `pos.shift_opening_corrected`); it only goes to the audit log, one not known here is left out. `pos.fiscal_manual_mark`.
  /// (fiscal.refused_ways_out; with permission pos.refund) also needs `bill_uuid`: the token is then good for marking.
  /// that bill's receipt and for nothing else (422 without the bill, 404 for one that is not of this branch).
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/pos/approvals')
  Future<PostV1PosApprovalsResponse> posApprovalStore({
    @Body() required V1PosApprovalsRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Outstanding bill print requests.
  ///
  /// The `bill.print_requested` requests of the last hour this till has not printed yet (named to it, or to no till),.
  /// oldest first, at most 20: each with the event's fields, the order (as GET /pos/orders/{uuid}) and its bills (as GET.
  /// /pos/orders/{uuid}/bills), so a till without a staff session (PIN screen) prints the pre-check too. Only open.
  /// orders and bills that are neither void nor paid. The till reads it on start, after reconnecting, on unlock and when.
  /// a broadcast arrives while nobody is signed in, then claims each request before printing it.
  /// (POST /pos/bill-print-requests/{request_id}/printed). A POS terminal's own token; a terminal without a branch gets.
  /// an empty list.
  @GET('/v1/pos/bill-print-requests')
  Future<GetV1PosBillPrintRequestsResponse> posBillPrintRequestIndex();

  /// Claim a bill print request.
  ///
  /// The till takes the request before it prints the pre-check: `claimed: true` — this till prints it (the first to.
  /// claim, or it claimed it before), `false` — another till of the branch took it (nothing to print). Once claimed it.
  /// leaves every till's outstanding list. An unknown request of the branch: 404 `request_not_found` (the till prints.
  /// it anyway). A POS terminal's own token.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/pos/bill-print-requests/{requestId}/printed')
  Future<PostV1PosBillPrintRequestsRequestIdPrintedResponse>
  posBillPrintRequestPrinted({
    @Path('requestId') required String requestId,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Mark a bill's receipt as made on another device.
  ///
  /// For a bill whose money is taken and whose receipt is not issued (also one our own check refused, that has no.
  /// receipt yet). pos.refund, or a manager's `approval_token` (403 `approval_required`): POST /pos/approvals with.
  /// `permission` pos.refund, `action` `pos.fiscal_manual_mark` and this bill's `bill_uuid`; the token is good for this.
  /// bill's mark alone (any other: 403 `approval_invalid`) and stays unused when the mark is refused. While only the.
  /// owner may mark: 403 `owner_only`. The provider is asked first. The receipt becomes issued, the bill paid, the order.
  /// closes. With `photo`: multipart. 409 `already_issued` (the provider holds ours: it is recorded and the bill paid),.
  /// `may_be_registered` (send again with `confirm_may_be_registered` and a new key), `receipt_already_used`,.
  /// `receipt_withdrawn`, `receipt_busy`, `bill_not_covered`, `bill_void`; 422 `amount_mismatch`, `issued_at_invalid`.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  ///
  /// [photo] - Maximum file size: 10240 kilobytes.
  @MultiPart()
  @POST('/v1/pos/bills/{uuid}/fiscal-manual')
  Future<PostV1PosBillsUuidFiscalManualResponse> posBillFiscalManualStore({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Part(name: 'terminal') required String terminal,
    @Part(name: 'number') required String number,
    @Part(name: 'issued_at') required DateTime issuedAt,
    @Part(name: 'amount') required String amount,
    @Part(name: 'reason') required String reason,
    @Part(name: 'sign') String? sign,
    @Part(name: 'photo') File? photo,
    @Part(name: 'confirm_may_be_registered') bool? confirmMayBeRegistered,
    @Part(name: 'approval_token') String? approvalToken,
  });

  /// Ask again for a bill's receipt.
  ///
  /// For a bill whose payments cover it but whose sale receipt is not issued ("fiskal kutmoqda": pending or failed):.
  /// asks the fiscal provider again (same receipt, never a second one; P3-35: a receipt the provider refused is sent.
  /// again too); issued: the bill is paid and the order closed when every bill is. Needs pos.take_payment.
  ///
  /// With fiscal.refused_ways_out on a refused receipt goes with today's fiscal data of the menu (MXIK, package code,.
  /// unit, a product's VAT rate); its total, payments, time and tax regime are those of the sale. 409, nothing sent:.
  /// `sale_changed` (the bill's total is not the receipt's).
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/pos/bills/{uuid}/fiscal-retry')
  Future<PostV1PosBillsUuidFiscalRetryResponse> posBillFiscalRetry({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Take payment for a bill.
  ///
  /// One or more `tenders` (a mixed payment), each with the `amount` it pays of the bill: `cash` (optional.
  /// `tendered_amount`: what the guest gave, the change is worked out), `card` (a separate bank terminal:.
  /// `card_type` — uzcard, humo, visa, mastercard, unionpay, mir, other — and the terminal's `transaction_id` are.
  /// required; P6-16: in "faqat terminal" mode `transaction_id` is the terminal's RRN, and `card_last4` — the card's.
  /// last four digits from the slip — is optional, 422 `card_last4_invalid` when it is not four digits; both go on the.
  /// receipt's card payment), `qr` (optional `reference`), `prepayment` (the booking's deposit, at most what is left of it, once.
  /// per bill), `account` (nasiya: `account_uuid`; needs customer_accounts.manage or a manager's `approval_token`;.
  /// once per bill; P6-44: a corporate account takes `member_code` — the talon — or `member_phone`, needs the.
  /// approval only when its `charge_approval` is on, and is refused over its limits: 422 `member_required`,.
  /// `member_inactive`, `member_daily_limit`, `member_meals_used`, `account_monthly_limit`, `account_credit_limit`,.
  /// 404 `member_not_found`), `voucher` (P6-43: a gift certificate, `voucher_code` as printed or scanned; at most its.
  /// balance; the sale receipt shows the part as prepayment: 422 `voucher_code_required`, 404 `voucher_not_found`,.
  /// 409 `voucher_insufficient`, `voucher_blocked`, `voucher_expired`, `voucher_used`, `voucher_already_on_bill`;.
  /// online only). Payments may come in several requests; together they never exceed the bill (422 `overpayment`).
  /// The money lands in the open shift of the terminal (or `shift_uuid`; 409 `shift_not_open`). An in-progress.
  /// banquet event's order is paid on its settlement bill only (409 `banquet_settle_first` with `event_uuid`). When the bill is.
  /// covered, its sale receipt is asked for: the bill is `paid` once the receipt is issued (`fiscal.status`), and the.
  /// order is closed (delivered, paid, table free) once all its bills are. P6-22: a cash, card or QR tender may.
  /// carry `tip_amount` (choy puli, on top of what it pays; cash: `tendered_amount` must cover both) or, for cash,.
  /// `tip_from_change` (the change, or `tip_amount` of it, left as the tip); `tip_staff_id`: whom the tips go to.
  /// (personal mode; else the order's waiter) — someone other than the order's waiter must be of the branch's tip.
  /// roles (422 `tip_staff_not_eligible`; waiters by default) and needs tips.manage or a manager's.
  /// `tip_approval_token` for it (403 `approval_required`, data.permission tips.manage), all before any money is.
  /// taken. Tips are never on the receipt nor part of the bill (`tips_amount`.
  /// on the bill); they need the `tips` module (403 module_disabled); 422 `tip_tender_invalid`, `tip_invalid`,.
  /// `tip_from_change_invalid`, `tip_staff_not_found`. A receipt not issued yet leaves the bill.
  /// "fiskal kutmoqda" (`fiscal.status` pending or failed): retry with `.../fiscal-retry`. A line without MXIK: 422.
  /// `mxik_missing` before any money is taken. Optional `version`. Needs pos.take_payment.
  ///
  /// A bill whose `total` is 0 (a 100% discount) is settled with `tenders: []`: no payment and no fiscal receipt.
  /// (`fiscal.status` = `not_required`), the bill is `paid`, the order closes, the shift's X/Z shows it under.
  /// `discounts.complimentary`. `tenders: []` on a bill with something to pay: 422 `tenders_required`; a tender on a zero.
  /// bill: 422 `nothing_to_pay`.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/bills/{uuid}/payments')
  Future<PostV1PosBillsUuidPaymentsResponse> posBillPay({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosBillsUuidPaymentsRequestBody body,
  });

  /// Print the bill.
  ///
  /// Returns the bill to print ("Bu fiskal chek emas" is the template's). The first print hands it to the guest and.
  /// locks the order (`bill_locked_at`: voids and discounts need a manager from then on); printing again is a copy:.
  /// `copy: true`, print "NUSXA"; it needs pos.reprint_bill or a manager's `approval_token` (403 `approval_required`).
  /// An open bill made before the order changed: 409 `order_changed` (bill again). Optional `version` (409 when.
  /// stale). Needs orders.manage or pos.take_payment.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/bills/{uuid}/print')
  Future<PostV1PosBillsUuidPrintResponse> posBillPrint({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() V1PosBillsUuidPrintRequestBody? body,
  });

  /// Ask the till to print the bill again.
  ///
  /// The waiter app's "Schyotni qayta chiqarish" (P6 stage A): the branch's printing till prints the bill as a pre-check.
  /// ("Bu fiskal chek emas", marked "NUSXA") on the branch's bill printer; it hears `bill.print_requested`.
  /// (`reprint: true`) on `pos-branch.{id}`. It needs pos.reprint_bill or a manager's `approval_token` for.
  /// it (403 `approval_required`), like a copy printed at the till, and is audited as `pos.bill_reprinted` with the.
  /// requester. Never fiscal; the bill's copy count does not move. A voided bill: 409 `bill_void`. A waiter asks for.
  /// their own orders only (another waiter's: a manager's approval). Answers who prints: `printer_id` (null: that.
  /// till's own receipt printer), `target_device` (null: every till of the branch).
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/bills/{uuid}/print-request')
  Future<PostV1PosBillsUuidPrintRequestResponse> posBillPrintRequest({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() V1PosBillsUuidPrintRequestRequestBody? body,
  });

  /// Couriers' cash.
  ///
  /// The accounts of the store's couriers: what each owes, may pay in (`max_receivable`, `due_orders`) or be paid.
  /// (`max_payout`). Needs pos.cash_in_out, pos.open_shift or pos.close_shift, and a store with the courier app (403.
  /// `courier_app_off`; `features.courier_app` of the bootstrap says it beforehand).
  @GET('/v1/pos/courier-cash')
  Future<GetV1PosCourierCashResponse> posCourierCashIndex();

  /// Pay a courier back.
  ///
  /// From the drawer of the open shift `shift_uuid`, as one `cash_out` movement of the category `courier`. 422.
  /// `exceeds_credit` (`max`); 409 `not_enough_cash` (`expected_cash`), `shift_closed`, `busy`; 404 as for receiving. Needs.
  /// pos.cash_in_out, or a manager's `approval_token` for it (403 `approval_required`).
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/courier-cash/{courier_id}/payout')
  Future<PostV1PosCourierCashCourierIdPayoutResponse> posCourierCashPayout({
    @Path('courier_id') required String courierId,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required PosCourierCashPayoutRequest body,
  });

  /// Receive a courier's cash.
  ///
  /// Into the drawer of the open shift `shift_uuid`, as one `cash_in` movement of the category `courier`. 422 `exceeds_due`.
  /// (`max`), `nothing_to_hand_over`, `self_receive`; 409 `shift_closed`, `busy` (try again with the same key); 404 for.
  /// another store's courier or another branch's shift. Needs pos.cash_in_out, or a manager's `approval_token` for it.
  /// (403 `approval_required`).
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/courier-cash/{courier_id}/receive')
  Future<PostV1PosCourierCashCourierIdReceiveResponse> posCourierCashReceive({
    @Path('courier_id') required String courierId,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required PosCourierCashReceiveRequest body,
  });

  /// A receipt for the till.
  ///
  /// The receipt as registered (fiscal sign, receipt number, QR link, fiscal module id `terminal_id`, `non_fiscal`,.
  /// `issued_at`, type, payment form, lines and payments as sent), to print it or a copy. The same object comes back.
  /// in `fiscal.receipt` of a bill payment, a refund, a deposit and a nasiya repayment. Needs pos.take_payment in the.
  /// receipt's branch (a terminal PIN session: its terminal's branch); another store's or branch's receipt: 404.
  @GET('/v1/pos/fiscal-receipts/{uuid}')
  Future<GetV1PosFiscalReceiptsUuidResponse> posFiscalReceiptShow({
    @Path('uuid') required String uuid,
  });

  /// Cash to give back to customers.
  ///
  /// The marketplace orders of the caller's branches paid in cash whose refund was decided and whose money was not given.
  /// back yet, the longest waiting first (at most 100). `amount`: what the customer gets now. `customer_name` only for.
  /// orders.manage. `bill_refund: true`: a till took the order's money (an online pickup paid at the till, cancelled since):.
  /// it is given back on the order's bill (POST /pos/refunds, today's shift), `pay` answers 409 `till_money` for it; no key.
  /// otherwise. Needs pos.cash_in_out, pos.open_shift or pos.close_shift.
  @GET('/v1/pos/order-refunds')
  Future<GetV1PosOrderRefundsResponse> posOrderRefundIndex();

  /// Give an order's cash back.
  ///
  /// `amount` (the sum the list showed) leaves the drawer of the open shift `shift_uuid` as one `cash_out` movement of the.
  /// category `order_refund` with the order's number, and the refund is recorded as given back; the customer is told. 409.
  /// `amount_changed` (`amount`: the sum now), `already_returned`, `nothing_to_return`, `not_enough_cash` (`expected_cash`),.
  /// `shift_closed`, `till_money` (the money is given back on the order's bill); 404 for another store's or branch's order or shift. Needs pos.cash_in_out, or a manager's.
  /// `approval_token` for it (403 `approval_required`).
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/order-refunds/{uuid}/pay')
  Future<PostV1PosOrderRefundsUuidPayResponse> posOrderRefundPay({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosOrderRefundsUuidPayRequestBody body,
  });

  /// An order's bills.
  ///
  /// The order's billing state (`billed_amount`, `paid_amount`, `unbilled_amount`: what no bill carries yet, e.g. a.
  /// round added after the bill was printed; `fiscal_pending`: a bill is paid but its receipt is not issued yet,.
  /// "fiskal kutmoqda"; `bills_out_of_date`: the order changed after its open bills were made: bill again), its bills.
  /// (void ones only with `all=1`) with their lines, charges, per-guest amount and payments, and its refunds. Needs.
  /// orders.view in the order's branch.
  ///
  /// [all] - Include voided bills.
  ///
  /// [ifNoneMatch] - Optional: the ETag of the last 200 answer. While nothing it depends on has changed the answer is 304 with no body: keep the last body and the time it was received.
  @GET('/v1/pos/orders/{uuid}/bills')
  Future<GetV1PosOrdersUuidBillsResponse> posBillIndex({
    @Path('uuid') required String uuid,
    @Query('all') bool? all,
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// Make or split the bill.
  ///
  /// Bills what is left to bill of the order (bills already being paid stay; other open or printed bills are voided.
  /// and made again). `mode`: `single` (one bill), `equal` (`parts` bills with the same total; the remainder tiyin on.
  /// the first), `items` (`bills`: each with its `items` — `order_item_id` and `quantity`, fractions too, e.g. 0.5 of.
  /// 1.5 kg; every line left must be given out in full; optional `guests` for the per-guest amount). The discount and.
  /// the charges (room fee, minimum spend top-up, service charge, place fee) are shared in proportion; all shares are.
  /// exact to the tiyin. `by_guest` (P6-24, the guest_split module, 403 `module_disabled`): one bill per guest.
  /// (`seat_no` of the lines, lowest first, `seat_no` on the bill); a line with no seat is shared equally among those.
  /// guests (the remainder on the first guest's bill); 422 `no_seat_lines` when no line has a guest number.
  /// `version`: the order's (409 `version_conflict` when stale). One bill: orders.manage or.
  /// pos.take_payment; splitting: pos.take_payment (403 `permission_denied`). A waiter bills only their own orders.
  /// (another waiter's: a manager's `approval_token` for orders.manage, else 403 `approval_required`). 409.
  /// `nothing_to_bill`, `order_closed`,.
  /// `not_pos_order`, `banquet_settle_first` (an in-progress banquet event's order: billed by POST.
  /// /pos/banquets/{uuid}/settle only; `event_uuid`); 422 `items_not_covered`, `bill_empty`, `item_not_billable`, `parts_invalid`.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/orders/{uuid}/bills')
  Future<PostV1PosOrdersUuidBillsResponse> posBillStore({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosOrdersUuidBillsRequestBody body,
  });

  /// Close a paid order.
  ///
  /// Closes the order when everything on it is on paid bills (receipts issued): delivered, paid, table free. Payments.
  /// close it by themselves; this is for a close that was interrupted, and asks again for receipts still pending.
  /// first. Calling it on a closed order returns it. Not settled yet: 409 `order_not_settled` (with what is left).
  /// Needs pos.take_payment.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/orders/{uuid}/close')
  Future<PostV1PosOrdersUuidCloseResponse> posBillClose({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
  });

  /// Change a payment's type.
  ///
  /// A payment of a paid bill entered as the wrong type is moved to the one it was made with, while the shift that took.
  /// it is open on this terminal (or `shift_uuid`). `from` is the type the till shows (409 `tender_already_changed` with.
  /// the present `tender` when somebody changed it meanwhile); `to` is cash, card (with `card_type` and `transaction_id`,.
  /// optional `card_last4`) or qr (a QR or a transfer confirmed by hand, optional `reference`). Only the type changes: not.
  /// the order, the bill, the sum or the stock. The X, the Z, the drawer, the card totals and the payment's tip follow.
  ///
  /// Refused: 409 `tender_change_shift_closed`, 409 `tender_change_other_till` (another till's open shift), 422.
  /// `tender_change_unsupported` (a deposit, nasiya, keshbek, a certificate), 422 `tender_change_provider` (confirmed by a.
  /// payment provider), 422 `tender_same`, 409 `bill_not_fiscalized` (the bill is not paid yet), 409 `payment_refunded`,.
  /// 409 `payment_partly_refunded` (a part went back by its own way), 409 `tips_paid_out` / `tips_period_closed`.
  /// `reason` is required; needs pos.refund, or a manager's `approval_token` for it (403 `approval_required`). The.
  /// registered sale receipt is not corrected: the payment's `registered_tender` says what it holds, and the owner's.
  /// list of receipts marks it for the accountant.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/payments/{uuid}/tender')
  Future<PostV1PosPaymentsUuidTenderResponse> posPaymentTenderStore({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosPaymentsUuidTenderRequestBody body,
  });

  /// Refund a payment.
  ///
  /// Gives back `amount` of a payment (`payment_uuid`) of a paid bill out of the open shift of this terminal (or.
  /// `shift_uuid`). The payment may be of an earlier, closed shift: that shift and its Z stay as they are, and the refund.
  /// stands in this one's X/Z under `refunds.late` with the bill's number and date. 409 `refund_outside_shift` when the.
  /// payment's own shift is still open on another till (refund it there), 422 `refund_tender_invalid` for one that.
  /// is not a bill's, 422 `refund_exceeds_payment` beyond what is left of it, 409 `bill_not_fiscalized` before the sale.
  /// receipt is issued, 409 `shift_closed` when the shift closed meanwhile. 409 `not_enough_cash` (`expected_cash`) when.
  /// the drawer should hold less: ask the cashier, and send the same body with `cash_short_ok: true` to give it anyway.
  /// `method: "cash"` gives a card payment (or a QR confirmed by hand) back in cash; 422 `refund_method_invalid` for any.
  /// other tender. `reason` is required. Needs pos.refund, or a manager's `approval_token` for it (403 `approval_required`).
  /// Cash leaves the drawer; P3-35: a deposit part (`prepayment`) goes back to the booking's deposit (409.
  /// `reverse_exceeds_applied`), a nasiya part (`account`) comes off the customer's debt (409 `reverse_exceeds_charge`,.
  /// `more_than_debt` when it was repaid); neither moves cash. A REFUND receipt naming the sale receipt is asked for.
  /// (`fiscal`; its payment marked `prepayment` / `credit` for those parts); the owner is told in Telegram.
  ///
  /// A payment on a bill that is NOT paid yet (a part payment) is reversed by the same request: `amount` must be the.
  /// whole payment (422 `reversal_must_be_full`, `left`), the money goes back by its tender, no REFUND receipt is asked.
  /// for (`fiscal.status` = `not_required`: there is no sale receipt), the bill left without a payment becomes `void`.
  /// and the order may be billed again, changed or cancelled.
  ///
  /// A bill all paid whose sale receipt never came (`fiscal.refused_ways_out` on; else 409 `bill_not_fiscalized`): the.
  /// money goes back at once. `fiscal.status` = `waiting_sale`: the REFUND receipt follows the sale's by itself. `withdrawn`:.
  /// all of the money is back and the sale was never registered, so neither receipt is sent; the bill is `void` and the.
  /// order may be billed again or cancelled, or, when the shift that sold it is closed, the order is closed as refunded.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/refunds')
  Future<PostV1PosRefundsResponse> posRefundStore({
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosRefundsRequestBody body,
  });

  /// Shifts of a branch.
  ///
  /// Newest first: the caller's branches (`branch_id` narrows to one), optionally by `status` and business day.
  /// range (`from`, `to`, YYYY-MM-DD), at most `limit` (50, up to 200). For the web panel's shift and Z list too.
  /// Needs pos.close_shift or reports.view.
  ///
  /// [status] - open or closed.
  ///
  /// [from] - Business day from (YYYY-MM-DD).
  ///
  /// [to] - Business day to (YYYY-MM-DD).
  @GET('/v1/pos/shifts')
  Future<GetV1PosShiftsResponse> posShiftIndex({
    @Query('branch_id') int? branchId,
    @Query('status') String? status,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('limit') int? limit,
  });

  /// Open a shift.
  ///
  /// On this terminal (a staff PIN session on a terminal paired to a branch; 422 `terminal_required` otherwise),.
  /// with the `opening_cash` in the drawer. One open shift per terminal (409 `shift_already_open`). Its business day.
  /// follows the branch's day start (05:00 by default: 02:00 still belongs to the day before). Needs pos.open_shift.
  /// Wave L: `opening_check` tells the sum against the last count of the drawer (null: its first shift). A difference.
  /// is never refused; `opening_reason` (owner: handed to the owner, change: change brought, other: see `note`) says.
  /// why, and the Z message and the panel show both.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/shifts')
  Future<PostV1PosShiftsResponse> posShiftStore({
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosShiftsRequestBody body,
  });

  /// The open shift.
  ///
  /// A terminal (staff PIN session): its open shift with its X report so far, or `shift: null`. P3-26: a normal.
  /// sign-in (the owner or a manager in the web panel or the Mini App) gets the branch's open shifts: `branch_id`.
  /// (default: the caller's own branch; an owner without one names it, else every branch they see is listed in.
  /// `shifts`); `shift`/`report` is then the most recently opened of them. `shifts`: every open shift with its X.
  /// report (a terminal: just its own). Another store's branch: 404; one the caller does not work in: 403. Needs.
  /// pos.open_shift, pos.close_shift, pos.take_payment or (P3-35, read-only) reports.view. Wave L: `last_close`, on a.
  /// terminal: the last close of its drawer with the cash counted (null: none yet, or a normal sign-in), for the.
  /// opening form.
  ///
  /// [branchId] - A normal sign-in: the branch (default: the caller's own; an owner without one: every branch).
  @GET('/v1/pos/shifts/current')
  Future<GetV1PosShiftsCurrentResponse> posShiftCurrent({
    @Query('branch_id') int? branchId,
  });

  /// One shift (with its Z report).
  ///
  /// The shift and, once closed, its Z report as it was at closing (`summary`). Needs pos.close_shift or.
  /// reports.view.
  @GET('/v1/pos/shifts/{uuid}')
  Future<GetV1PosShiftsUuidResponse> posShiftShow({
    @Path('uuid') required String uuid,
  });

  /// Bank terminal's day total of a shift.
  ///
  /// The bank terminal's settlement (day) total, compared with the card money Rizqim recorded in the shift: card.
  /// payments of bills, card booking deposits and nasiya repayments taken on the till, less card refunds and card.
  /// deposit refunds (`rizqim_total`, `rizqim_breakdown`). `difference` = bank − Rizqim; above the branch's.
  /// `difference_threshold` (`over_threshold`) the owner is alerted and the Z shows it. `source`: `manual` (default:.
  /// `bank_total` typed from the slip, optional `bank_count`), `import` (`transactions`: [{rrn, amount}] from the.
  /// bank's report, up to 2000: the total is their sum and each is matched to Rizqim's card payments by RRN —.
  /// `unmatched.bank` / `unmatched.rizqim`), `provider` (a smart kassa whose kassa is the store's: the provider's own.
  /// card total; 409 `provider_report_unavailable` when there is none, or on a shared terminal). A branch with.
  /// `shared_terminal` keeps one report per business day covering every shift of that day (`shared`, `shifts`):.
  /// enter the day's total at the last Z. While a covered shift is still open the comparison is provisional and the.
  /// till gets Rizqim's side, the threshold and the difference as null (`final`: false); the owner is alerted only.
  /// once all are closed, and an alert is never cleared by a correction (`history`). Works on an open shift (compared.
  /// again at its close); after the shift's Z only finance.manage corrects it (403 `bank_report_locked`); a new entry.
  /// replaces the earlier one (audited). Needs pos.close_shift; 403 `module_disabled` without the.
  /// terminal_card_flow module.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @PUT('/v1/pos/shifts/{uuid}/bank-report')
  Future<PutV1PosShiftsUuidBankReportResponse> posBankTerminalUpdate({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() V1PosShiftsUuidBankReportRequestBody? body,
  });

  /// Cash in or out of the drawer.
  ///
  /// `type`: `cash_in`, `cash_out`, `wage` (paid to an employee: `employee_id` required) or `purchase` (bazaar.
  /// shopping); `category` from the type's list (cash_in: change_fund, owner, other; cash_out: collection, owner,.
  /// supplies, utilities, other; wage: daily_wage, advance, bonus; purchase: bazaar, meat, bread, supplies, other);.
  /// `other` needs a `note`. Money out never exceeds the expected cash (409 `not_enough_cash`). Needs pos.cash_in_out.
  /// (a cashier's by default since P3-37), or a manager's `approval_token` for it (403 `approval_required`). The shift.
  /// must be open (409 `shift_closed`). P3-37: one movement out (cash_out, wage, purchase) of at least the branch's.
  /// `pos_settings.alerts.cash_out_amount` alerts the owner.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/shifts/{uuid}/cash-movements')
  Future<PostV1PosShiftsUuidCashMovementsResponse> posShiftCashMovement({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosShiftsUuidCashMovementsRequestBody body,
  });

  /// Close the shift (Z).
  ///
  /// `counted_breakdown`: the cash counted, banknote => count (200000, 100000, 50000, 20000, 10000, 5000, 2000, 1000,.
  /// 500, 200, 100); the difference to the expected cash is kept. Refused while POS orders are open (409.
  /// `shift_has_open_orders`: the ones opened in this shift, or any of the branch when it is the last open shift) or.
  /// a sale's receipt is pending (409 `shift_has_pending_receipts`), unless `force: true` with a `reason` by someone.
  /// with orders.cancel (or a manager's `approval_token` for it): open orders then wait for the next shift. With.
  /// `can_accept: true` in the 409 `shift_has_pending_receipts` the money is all in and only receipts are missing.
  /// (`unreceipted`: {sales, refunds}, each {count, amount}): whoever closes may send the same request with.
  /// `accept_unreceipted: true`, without a reason or a manager; the receipts are made later. `accepted_count` (the.
  /// counts shown, sales and refunds together): when more are missing by now, the 409 comes again with the new numbers. The Z.
  /// report is kept in `summary`, numbered per branch (`z_number`) and sent to the owner in Telegram. P6-16: an.
  /// optional `bank_terminal` {`total` — the bank terminal's day total from its settlement slip, `count`,.
  /// `terminal_ref`, `note`} is compared with the shift's card money after the Z is written (`bank_terminal` of the.
  /// answer; a difference above the branch's threshold alerts the owner); it never keeps the shift from closing and is.
  /// ignored while the branch's format has no terminal_card_flow. Needs pos.close_shift.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/shifts/{uuid}/close')
  Future<PostV1PosShiftsUuidCloseResponse> posShiftClose({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosShiftsUuidCloseRequestBody body,
  });

  /// The couriers' block of a shift.
  ///
  /// Beside the X or Z report, which does not wait for it: what the shift received from couriers and paid back, what was paid in.
  /// for food not delivered yet, and who still owes. 404: another branch's shift. Needs pos.close_shift or reports.view.
  @GET('/v1/pos/shifts/{uuid}/courier-cash')
  Future<GetV1PosShiftsUuidCourierCashResponse> posCourierCashShiftSummary({
    @Path('uuid') required String uuid,
  });

  /// Correct the opening cash.
  ///
  /// Wave L: a sum typed wrong at the opening, while the shift is open (409 `shift_closed` after): `opening_cash`.
  /// replaces it, the expected cash follows, and the audit log keeps the old and the new sum with who approved it.
  /// `opening_reason` and `note` as at the opening: they replace what was said there. Needs pos.open_shift and.
  /// orders.cancel, or a manager's `approval_token` for orders.cancel (403 `approval_required`).
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @PUT('/v1/pos/shifts/{uuid}/opening')
  Future<PutV1PosShiftsUuidOpeningResponse> posShiftCorrectOpening({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosShiftsUuidOpeningRequestBody body,
  });

  /// X report.
  ///
  /// The shift's report now, without closing it: takings by tender (`by_tender`, `cards` by card type), by channel,.
  /// by waiter (with the service charge their bills brought), discounts, voided lines, refunds, deposits taken and.
  /// applied, sales on credit and repayments, the drawer's movements and the expected cash. A closed shift: as at its.
  /// close. Needs pos.close_shift or reports.view.
  @GET('/v1/pos/shifts/{uuid}/x-report')
  Future<GetV1PosShiftsUuidXReportResponse> posShiftXReport({
    @Path('uuid') required String uuid,
  });
}
