// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_owner_finance_ledger_response.dart';
import '../models/get_v1_owner_finance_statement_response.dart';
import '../models/get_v1_owner_finance_wallet_response.dart';
import '../models/get_v1_owner_payments_response.dart';
import '../models/get_v1_owner_payouts_response.dart';
import '../models/statement_format.dart';
import '../models/status5.dart';

part 'owner_finance_history_api.g.dart';

@RestApi()
abstract class OwnerFinanceHistoryApi {
  factory OwnerFinanceHistoryApi(Dio dio, {String? baseUrl}) =
      _OwnerFinanceHistoryApi;

  /// Debt ledger.
  ///
  /// The store's debt balance movements (store_transactions): commission (debt up), top-up (debt down),.
  /// subscription invoices and their voids, refunds and adjustments. A positive `amount` raises the debt. A referral.
  /// bonus is the platform's own cost and never listed (owner decision 3); one charged to the store before that (a.
  /// `commission` row with the note "Referral cashback reward cost ...") still is. `rizqim_delivery` is there when RIZQIM's.
  /// couriers are on or the store has a `delivery_service` row: only then is the type worth offering as a filter.
  ///
  /// [type] - commission | topup | refund | adjustment | subscription | settlement | payout.
  ///
  /// [from] - YYYY-MM-DD (restoran vaqti).
  ///
  /// [to] - YYYY-MM-DD (restoran vaqti).
  ///
  /// [perPage] - 1–100, standart 25.
  ///
  /// [page] - Sahifa raqami, 1 dan (Laravel sahifalari).
  @GET('/v1/owner/finance/ledger')
  Future<GetV1OwnerFinanceLedgerResponse> financeHistoryLedger({
    @Query('type') String? type,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('per_page') int? perPage,
    @Query('page') int? page,
  });

  /// Period statement (Davr akti).
  ///
  /// `from`/`to`: the first and the last day (YYYY-MM-DD) in the store's timezone, both included, at most 366 days.
  /// `accounts.wallet` (what RIZQIM holds for the store: a positive amount raises it) and `accounts.debt` (what the.
  /// store owes RIZQIM: a positive amount raises it): `opening` + every line's `amount` = `closing`, to the tiyin;.
  /// `lines` always lists every line, zeros included; `rows_count` is the ledger rows behind them. `summary`: the.
  /// same movements by meaning (`amount` as the business reads it, `net_effect` on wallet − debt; a payout's.
  /// netting moves both balances and has `net_effect` 0); the `net_effect` values add up to `net.change`. `net` =.
  /// wallet − debt. `info` is for reading only (delivered orders of the period by the day they were delivered; not.
  /// part of the balances: an order and its ledger rows can fall in different periods). `period.is_open`: the last.
  /// day has not ended yet, the closing balance is the balance now. Amounts are decimal strings, exactly as the.
  /// ledger holds them. Informational: not a signed reconciliation act.
  ///
  /// 403 `store_wide_report`: the caller is bound to one branch (checked before the period is read). 409.
  /// `statement_unbalanced`: the ledger does not prove itself for this period; no figures are returned and the.
  /// RIZQIM team is alerted. 422: the period is not valid (two YYYY-MM-DD days, `to` not before `from`, at most 366.
  /// days, `from` not after today in the store's timezone). `period.is_open` stays true for ten minutes after the.
  /// last day ended. At most 30 requests a minute per user.
  ///
  /// [from] - Davr boshi, YYYY-MM-DD (restoran vaqti).
  ///
  /// [to] - Davr oxiri, YYYY-MM-DD (restoran vaqti), shu kun ham kiradi.
  @GET('/v1/owner/finance/statement')
  Future<GetV1OwnerFinanceStatementResponse> statementShow({
    @Query('from') required String from,
    @Query('to') required String to,
  });

  /// Period statement as a file.
  ///
  /// The same statement as `format` = `xlsx` (sheets "Akt", "Hamyon yozuvlari", "Qarz yozuvlari") or `csv` (the same.
  /// tables one after another, UTF-8 with a BOM). The row sheets list every ledger row behind the figures (local.
  /// time, line, type, amount, balances, order code, invoice number, payout request, note with card numbers masked).
  /// Amounts are text exactly as on the screen. Each export is recorded in the store's audit log.
  /// (`finance.statement_exported`). 422 `too_many_rows`: more ledger rows in the period than a file may hold.
  /// (csv: 200 000, xlsx: 100 000) — ask for a shorter one; 422 also for a period or `format` that is not valid.
  /// 403 / 409 as for the statement.
  ///
  /// [from] - Davr boshi, YYYY-MM-DD (restoran vaqti).
  ///
  /// [to] - Davr oxiri, YYYY-MM-DD (restoran vaqti), shu kun ham kiradi.
  ///
  /// [format] - Fayl turi.
  @GET('/v1/owner/finance/statement/export')
  @DioResponseType(ResponseType.stream)
  Stream<String> statementExport({
    @Query('from') required String from,
    @Query('to') required String to,
    @Query('format') required StatementFormat format,
  });

  /// Wallet.
  ///
  /// The store's wallet movements (store_wallet_transactions): customers' online payments settled to the store.
  /// (wallet up) and payouts (wallet down). `rizqim_delivery` as in the ledger.
  ///
  /// [type] - settlement | payout | ...
  ///
  /// [from] - YYYY-MM-DD (restoran vaqti).
  ///
  /// [to] - YYYY-MM-DD (restoran vaqti).
  ///
  /// [perPage] - 1–100, standart 25.
  ///
  /// [page] - Sahifa raqami, 1 dan (Laravel sahifalari).
  @GET('/v1/owner/finance/wallet')
  Future<GetV1OwnerFinanceWalletResponse> financeHistoryWallet({
    @Query('type') String? type,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('per_page') int? perPage,
    @Query('page') int? page,
  });

  /// Online payments.
  ///
  /// Customers' payments for the store's orders through Click, Payme… (the payments table), with the provider's.
  /// transaction id for reconciliation. A branch-bound caller sees their branch's orders only. Raw provider payloads.
  /// are never returned. `fiscal` (P3-14): the fiscal receipt Payme/Click registers for the payment — `status`.
  /// blocked | pending | failed | recorded and problem codes (`mxik_missing`, `store_tin_missing`...); null when.
  /// fiscal receipts are off. `fiscal_status=blocked` lists the payments that need the owner's attention.
  ///
  /// [status] - pending | paid | failed | cancelled | expired | refunded.
  ///
  /// [provider] - click | payme | ...
  ///
  /// [fiscalStatus] - P3-14: blocked | pending | failed | recorded (fiskal chek holati).
  ///
  /// [branchId] - Filial.
  ///
  /// [from] - YYYY-MM-DD (restoran vaqti).
  ///
  /// [to] - YYYY-MM-DD (restoran vaqti).
  ///
  /// [perPage] - 1–100, standart 25.
  ///
  /// [page] - Sahifa raqami, 1 dan (Laravel sahifalari).
  @GET('/v1/owner/payments')
  Future<GetV1OwnerPaymentsResponse> financeHistoryPayments({
    @Query('status') String? status,
    @Query('provider') String? provider,
    @Query('fiscal_status') String? fiscalStatus,
    @Query('branch_id') int? branchId,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('per_page') int? perPage,
    @Query('page') int? page,
  });

  /// Payout requests.
  ///
  /// The store's requests to withdraw from the wallet and how the platform handled them. The card number is masked.
  ///
  /// [status] - pending | completed | rejected.
  ///
  /// [from] - YYYY-MM-DD (restoran vaqti).
  ///
  /// [to] - YYYY-MM-DD (restoran vaqti).
  ///
  /// [perPage] - 1–100, standart 25.
  ///
  /// [page] - Sahifa raqami, 1 dan (Laravel sahifalari).
  @GET('/v1/owner/payouts')
  Future<GetV1OwnerPayoutsResponse> financeHistoryPayouts({
    @Query('status') Status5? status,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('per_page') int? perPage,
    @Query('page') int? page,
  });
}
