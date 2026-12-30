// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_owner_fiscal_bank_reports_response.dart';
import '../models/get_v1_owner_fiscal_ofd_marketplace_response.dart';
import '../models/get_v1_owner_fiscal_readiness_response.dart';
import '../models/get_v1_owner_fiscal_receipts_response.dart';
import '../models/get_v1_owner_fiscal_receipts_uuid_rebuild_preview_response.dart';
import '../models/get_v1_owner_fiscal_receipts_uuid_response.dart';
import '../models/get_v1_owner_fiscal_settings_response.dart';
import '../models/get_v1_owner_fiscal_terminal_flow_response.dart';
import '../models/get_v1_owner_fiscal_uzqr_response.dart';
import '../models/payment_form.dart';
import '../models/post_v1_owner_fiscal_receipts_uuid_manual_response.dart';
import '../models/post_v1_owner_fiscal_receipts_uuid_retry_response.dart';
import '../models/put_v1_owner_branches_branch_terminal_flow_response.dart';
import '../models/put_v1_owner_fiscal_bank_reports_uuid_response.dart';
import '../models/put_v1_owner_fiscal_devices_uuid_response.dart';
import '../models/put_v1_owner_fiscal_settings_response.dart';
import '../models/put_v1_owner_fiscal_uzqr_tills_uuid_response.dart';
import '../models/status6.dart';
import '../models/type6.dart';
import '../models/v1_owner_branches_branch_terminal_flow_request_body.dart';
import '../models/v1_owner_fiscal_bank_reports_uuid_request_body.dart';
import '../models/v1_owner_fiscal_devices_uuid_request_body.dart';
import '../models/v1_owner_fiscal_receipts_uuid_retry_request_body.dart';
import '../models/v1_owner_fiscal_settings_request_body.dart';
import '../models/v1_owner_fiscal_uzqr_tills_uuid_request_body.dart';

part 'owner_fiscal_api.g.dart';

@RestApi()
abstract class OwnerFiscalApi {
  factory OwnerFiscalApi(Dio dio, {String? baseUrl}) = _OwnerFiscalApi;

  /// Change a branch's card flow.
  ///
  /// Send only what changes: `card_mode` terminal_only | smart_kassa | none (null: not chosen), `checklist`.
  /// {old_kassa_unused, bank_terminal_mode, scanner_2d: bool} (ticking records who and when, unticking clears it),.
  /// `difference_threshold` (so'm, 0–100000000: a bank terminal total further than this from the Z's card total.
  /// alerts the owner; 0: any difference), `ask_bank_total` (the till asks for the bank terminal's day total at the.
  /// Z), `shared_terminal` (the branch's tills share one bank terminal, or a till runs several shifts a day, settled.
  /// once per business day: one bank report covers every shift of that day — enter the day's total at the last Z).
  /// Audited. settings.manage; 403 `module_disabled` without the terminal_card_flow module.
  @PUT('/v1/owner/branches/{branch}/terminal-flow')
  Future<PutV1OwnerBranchesBranchTerminalFlowResponse> terminalFlowUpdate({
    @Path('branch') required int branch,
    @Body() V1OwnerBranchesBranchTerminalFlowRequestBody? body,
  });

  /// Bank terminal reports.
  ///
  /// The bank terminal day totals entered at the Z (or after it), newest business day first: the branches the caller.
  /// sees (`branch_id` narrows to one), a business day range (`from`, `to`, YYYY-MM-DD), `over_threshold=1` for the.
  /// mismatches only (an alerted report stays one after a correction); at most `limit` (50, up to 200). A shared.
  /// terminal's report covers several shifts (`shared`, `shifts`; `final` once all are closed). finance.view or.
  /// reports.view.
  ///
  /// [branchId] - Filial.
  ///
  /// [from] - Business day from (YYYY-MM-DD).
  ///
  /// [to] - Business day to (YYYY-MM-DD).
  ///
  /// [overThreshold] - Only the mismatches.
  @GET('/v1/owner/fiscal/bank-reports')
  Future<GetV1OwnerFiscalBankReportsResponse> terminalFlowReports({
    @Query('branch_id') int? branchId,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('over_threshold') bool? overThreshold,
    @Query('limit') int? limit,
  });

  /// Enter or correct a shift's bank terminal report.
  ///
  /// As the till's PUT /pos/shifts/{uuid}/bank-report (same body), from the panel: for a shift whose Z went without.
  /// it, or to correct it. Audited (the replaced entry stays in `history`); a final difference above the threshold.
  /// alerts the owner, and a correction never clears an alert. An open shift: finance.manage or pos.close_shift (the.
  /// latter sees the comparison only once final); a closed one: finance.manage only (403 `bank_report_locked`).
  /// 403 `module_disabled` without the terminal_card_flow module on the shift's branch.
  @PUT('/v1/owner/fiscal/bank-reports/{uuid}')
  Future<PutV1OwnerFiscalBankReportsUuidResponse> terminalFlowEnter({
    @Path('uuid') required String uuid,
    @Body() V1OwnerFiscalBankReportsUuidRequestBody? body,
  });

  /// Mark a till as a smart kassa.
  ///
  /// `smart_kassa`: this POS terminal is an Android smart kassa (Sunmi P2/P3...): in fiscal mode its receipts go to.
  /// the store's `smart_kassa_driver` (the provider's virtual kassa bound to it); `fiscal_kassa_id`: the id the.
  /// provider knows that kassa by (null clears it): 6–32 latin letters, digits and dashes (stored upper case), used.
  /// by no other active device of the store and no active smart kassa anywhere, and — on a smart kassa — a kassa of.
  /// the store's STIR at the provider (422 `fiscal_kassa_id` otherwise; the store needs its STIR first).
  /// `kassa_status`: what the provider says about it (null when the driver cannot say). Audited. settings.manage; a terminal of another branch the caller does not manage: 404;.
  /// 403 `module_disabled` without the terminal_card_flow module on the till's branch.
  @PUT('/v1/owner/fiscal/devices/{uuid}')
  Future<PutV1OwnerFiscalDevicesUuidResponse> terminalFlowUpdateDevice({
    @Path('uuid') required String uuid,
    @Body() V1OwnerFiscalDevicesUuidRequestBody? body,
  });

  /// OFD marketplace readiness (the store's card).
  ///
  /// `available` false (and `card` null) while RIZQIM's own marketplace receipts are switched off on the platform:.
  /// the page then shows nothing. Otherwise `card`: `enabled` (the RIZQIM team switched this store on), `ready` (new.
  /// online orders paid into the platform's account take RIZQIM's receipt), `commissioner_tin` (RIZQIM's TIN, which.
  /// the restaurant registers as its komissioner on my.soliq.uz), `komitent` (registered | manual | missing | null:.
  /// not checked yet, with a sentence), `local` (what the store's own data says: its TIN / PINFL — a PINFL masked —,.
  /// products and charges without an MXIK or a package code) and `last_check` (the last check the team ran against.
  /// the tax committee's catalogue: VAT payer status and MXIK / package code problems; null when none in 30 days).
  /// Read-only. menu.view or settings.manage.
  @GET('/v1/owner/fiscal/ofd-marketplace')
  Future<GetV1OwnerFiscalOfdMarketplaceResponse> ofdMarketplaceCardShow();

  /// Fiscal readiness.
  ///
  /// What blocks selling in fiscal mode: products without a valid MXIK code (they cannot be put on a POS order.
  /// while fiscal mode is on) and charges without one. menu.view or settings.manage.
  @GET('/v1/owner/fiscal/readiness')
  Future<GetV1OwnerFiscalReadinessResponse> fiscalSettingsReadiness();

  /// Fiscal receipts.
  ///
  /// Newest first, paginated. Filters: `status`, `type`, `payment_form`, `from`/`to` (days of the store's.
  /// timezone), `branch_id`, `subject_type` with `subject_id` (e.g. the receipts of one order), `tender_changed`: only.
  /// the sale receipts whose payment type was put right at the till after they were registered (`tender_marks`: what the.
  /// receipt says and what was paid; a registered receipt cannot be corrected here: the accountant decides).
  ///
  /// [status] - pending | issued | failed | withdrawn (fiscal.refused_ways_out).
  ///
  /// [type] - sale | refund | advance | credit.
  ///
  /// [paymentForm] - cash | card | qr | mixed.
  ///
  /// [branchId] - Filial.
  ///
  /// [subjectType] - Chek nimaga tegishli: order, order_bill, booking_payment ...
  ///
  /// [subjectId] - subject_type bilan birga.
  ///
  /// [from] - YYYY-MM-DD (restoran vaqti).
  ///
  /// [to] - YYYY-MM-DD (restoran vaqti).
  ///
  /// [tenderChanged] - true: faqat to'lov turi keyin o'zgartirilgan sotuv cheklari (hisobchi uchun).
  ///
  /// [perPage] - 1–100, standart 25.
  ///
  /// [page] - Sahifa raqami, 1 dan (Laravel sahifalari).
  @GET('/v1/owner/fiscal/receipts')
  Future<GetV1OwnerFiscalReceiptsResponse> fiscalReceiptIndex({
    @Query('status') Status6? status,
    @Query('type') Type6? type,
    @Query('payment_form') PaymentForm? paymentForm,
    @Query('branch_id') int? branchId,
    @Query('subject_type') String? subjectType,
    @Query('subject_id') int? subjectId,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('tender_changed') bool? tenderChanged,
    @Query('per_page') int? perPage,
    @Query('page') int? page,
  });

  /// A fiscal receipt.
  ///
  /// Another store's receipt: 404; another branch's (for branch-bound staff): 403.
  @GET('/v1/owner/fiscal/receipts/{uuid}')
  Future<GetV1OwnerFiscalReceiptsUuidResponse> fiscalReceiptShow({
    @Path('uuid') required String uuid,
  });

  /// Mark a receipt as made on another device.
  ///
  /// pos.refund: the owner, and a manager for their own branch (while the owner lets managers: else 403 `owner_only`);.
  /// never from a terminal PIN session. The provider is asked first. The receipt becomes issued (driver `external`,.
  /// provider `manual`) and is never sent; its bill is paid and the order closes. With `photo`: multipart. 409.
  /// `already_issued` (the provider holds ours: it is recorded), `may_be_registered` (send again with.
  /// `confirm_may_be_registered`), `receipt_already_used` (this terminal and number are another sale's),.
  /// `receipt_withdrawn`, `receipt_busy`, `bill_void`; 422 `amount_mismatch`, `issued_at_invalid`,.
  /// `original_receipt_invalid` (a refund's receipt before its sale's).
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  ///
  /// [terminal] - The other device: its terminal (fiscal module) number and the receipt's number on it.
  ///
  /// [sign] - The fiscal sign, when the paper shows one.
  ///
  /// [photo] - Maximum file size: 10240 kilobytes.
  ///
  /// [confirmMayBeRegistered] - The second yes after 409 `may_be_registered`: our own receipt may be registered too.
  @MultiPart()
  @POST('/v1/owner/fiscal/receipts/{uuid}/manual')
  Future<PostV1OwnerFiscalReceiptsUuidManualResponse> fiscalManualMarkStore({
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
  });

  /// The photo of a receipt made on another device.
  ///
  /// As it was uploaded with the mark (private storage), for who may mark: pos.refund, a manager for their own branch.
  /// 404 when the receipt has none (`manual_mark.has_photo` on its card).
  @GET('/v1/owner/fiscal/receipts/{uuid}/manual/photo')
  Future<dynamic> fiscalManualMarkPhoto({@Path('uuid') required String uuid});

  /// A refused receipt with its fiscal data put right (preview).
  ///
  /// settings.manage. The receipt's lines as stored and as a retry would send them today: a bill's from the menu, a.
  /// refund's from the registered sale receipt (`product_id` null). Nothing is sent or changed, and the provider is not.
  /// asked: when it turns out to hold the receipt after all, the retry records that one, with its old lines.
  /// `can_rebuild` false (`new_lines` null): `blocked_reason` says why (`already_issued`, `receipt_withdrawn`,.
  /// `platform_receipt`, `receipt_busy`, `may_be_registered`, `sale_changed`, `mxik_missing`, `invalid_document`,.
  /// `original_receipt_invalid`; `not_rebuildable`: not the receipt of a bill or a refund; `only_unanswered`: the.
  /// provider did not refuse it, only did not answer), and a retry sends the same lines (`sale_changed` with another.
  /// total: it answers 409).
  ///
  /// `new_lines` and `vat_total.new` keep the tax regime of the day of the sale (`tax_regime.stored`; a refund: its.
  /// sale's), and the retry sends them so without asking. `current_regime_vat_total`: the VAT with.
  /// `accept_regime_change: true`, in the store's regime of today (`tax_regime.current`); null: there is nothing to.
  /// choose (a refund, or lines that cannot be made). Another store's receipt: 404.
  @GET('/v1/owner/fiscal/receipts/{uuid}/rebuild-preview')
  Future<GetV1OwnerFiscalReceiptsUuidRebuildPreviewResponse>
  fiscalRebuildPreviewShow({@Path('uuid') required String uuid});

  /// Retry a receipt now.
  ///
  /// settings.manage. A pending or failed receipt is sent to the provider at once (a failed one becomes pending.
  /// first); the answer is the receipt afterwards. An issued receipt, or one recorded from Payme/Click: 422; one whose.
  /// sale was given back whole: 422 `receipt_withdrawn`.
  ///
  /// With fiscal.refused_ways_out on the refused receipt of a bill or a refund goes with its fiscal data of today (the.
  /// rebuild-preview shows them) unless the provider may hold the first one; the message says why when they could not be.
  /// taken. The tax regime stays that of the day of the sale; `accept_regime_change: true` sends a sale in the store's.
  /// regime of today (ignored for a refund). 409, nothing sent: `sale_changed`: the bill's total is not the receipt's.
  @POST('/v1/owner/fiscal/receipts/{uuid}/retry')
  Future<PostV1OwnerFiscalReceiptsUuidRetryResponse> fiscalReceiptRetry({
    @Path('uuid') required String uuid,
    @Body() V1OwnerFiscalReceiptsUuidRetryRequestBody? body,
  });

  /// Fiscal settings.
  ///
  /// The store's TIN and tax regime, and its fiscal settings with every default filled in. `active_driver` is where.
  /// receipts go now (`null` while fiscal mode is off: receipts are recorded as "fiskal emas"); P6-16:.
  /// `smart_kassa_driver` is where a smart kassa's receipts go in fiscal mode.
  @GET('/v1/owner/fiscal/settings')
  Future<GetV1OwnerFiscalSettingsResponse> fiscalSettingsShow();

  /// Update fiscal settings.
  ///
  /// Each field is optional (left out = kept). `tin` 9 digits; `tax_regime` vat (12%) | vat_simplified (6%) |.
  /// turnover (no VAT). `fiscal_settings.charges.<charge>` sets the receipt line of a charge (room_fee, place_fee,.
  /// min_spend_topup, service_charge, deposit, booking_fee, credit, delivery): `mxik` 17 digits, `package_code`.
  /// digits; a null field goes back to the default. `deposit_refund_receipt` / `retained_deposit_receipt`: whether a.
  /// booking deposit given back / kept gets a receipt (null: the default). P6-16: `smart_kassa_driver` — the driver.
  /// of POS terminals flagged smart kassa (the provider's virtual kassa bound to the device; null: `driver`). Turning.
  /// `enabled` on needs the TIN and the tax regime.
  @PUT('/v1/owner/fiscal/settings')
  Future<PutV1OwnerFiscalSettingsResponse> fiscalSettingsUpdate({
    @Body() V1OwnerFiscalSettingsRequestBody? body,
  });

  /// Card flow of the branches.
  ///
  /// Every branch the caller sees (`branch_id` narrows to one): whether its format has the terminal_card_flow module.
  /// (`module_enabled`), its setup — `card_mode` (terminal_only: a bank terminal its TXKM switched to "faqat.
  ///      * terminal"; smart_kassa: Rizqim on an Android smart kassa, receipts through the provider's virtual kassa; none;.
  /// null: not chosen), the installation `checklist` (old kassa not used for sales, bank terminal mode set, 2D.
  /// scanner present) with who ticked each and when, `difference_threshold`, `ask_bank_total` — and its POS tills.
  /// with their smart kassa flag. `fiscal`: the store's fiscal mode and where a smart kassa's receipts go.
  /// settings.manage.
  ///
  /// [branchId] - Filial.
  @GET('/v1/owner/fiscal/terminal-flow')
  Future<GetV1OwnerFiscalTerminalFlowResponse> terminalFlowIndex({
    @Query('branch_id') int? branchId,
  });

  /// UzQR credentials.
  ///
  /// The store's UzQR driver (`fiscal_settings.uzqr.driver`; null: UzQR not offered), its STIR (`tin`, set in the.
  /// fiscal settings) and its POS tills (`branch_id` narrows to one; a branch-bound caller: theirs) with whether each.
  /// has its UzQR API key (`has_api_key`, `api_key_last4`, `api_key_set_at`) and whether it can make a UzQR now.
  /// (`ready`; else `message` says why). The key itself is never returned. settings.manage.
  ///
  /// [branchId] - Filial.
  @GET('/v1/owner/fiscal/uzqr')
  Future<GetV1OwnerFiscalUzqrResponse> uzQrSettingsIndex({
    @Query('branch_id') int? branchId,
  });

  /// Set a till's UzQR API key.
  ///
  /// `api_key`: the key the restaurant created for this till's dynamic QR in uzqr.uz (shown there once): 8–512.
  /// printable characters without spaces. Left out, null, empty or masked (`••••1234`, `****`): the stored key is.
  /// kept. `remove_api_key: true` clears it (the till then offers the other methods; also on a revoked till, to wipe.
  /// its key). A QR made with the key keeps its own copy: its status, cancel, refunds and receipt link go on with it.
  /// after a removal or a new key. Never returned: the answer has `has_api_key` and `api_key_last4`. Audited.
  /// settings.manage on the till's branch; a till of another store, or setting a key on a revoked one: 404.
  @PUT('/v1/owner/fiscal/uzqr/tills/{uuid}')
  Future<PutV1OwnerFiscalUzqrTillsUuidResponse> uzQrSettingsUpdateTill({
    @Path('uuid') required String uuid,
    @Body() V1OwnerFiscalUzqrTillsUuidRequestBody? body,
  });
}
