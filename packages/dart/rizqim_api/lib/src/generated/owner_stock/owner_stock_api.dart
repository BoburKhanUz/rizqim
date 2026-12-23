// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_owner_stock_balances_response.dart';
import '../models/get_v1_owner_stock_movements_response.dart';
import '../models/get_v1_owner_stock_purchases_response.dart';
import '../models/get_v1_owner_stock_receipts_response.dart';
import '../models/get_v1_owner_stock_receipts_uuid_response.dart';
import '../models/post_v1_owner_stock_receipts_response.dart';
import '../models/post_v1_owner_stock_receipts_uuid_void_response.dart';
import '../models/v1_owner_stock_receipts_request_body.dart';
import '../models/v1_owner_stock_receipts_uuid_void_request_body.dart';

part 'owner_stock_api.g.dart';

@RestApi()
abstract class OwnerStockApi {
  factory OwnerStockApi(Dio dio, {String? baseUrl}) = _OwnerStockApi;

  /// Qoldiq: balances of a branch.
  ///
  /// `balances[]`: every active raw ingredient with a base unit, and any other one the branch's ledger holds, by.
  /// name: `ingredient_id`, `name`, `base_unit` (kg | l | piece), `archived`, `quantity` (6 decimals, may be.
  /// negative), `negative`, `moved` (false: never moved here, quantity 0), `last_in_at`, `last_movement_at`. With a.
  /// cost permission also `avg_cost` (so'm per base unit, 4 decimals; null: not priced yet) and `value` (quantity x.
  /// average, 2 decimals; a minus is worth 0; null without an average). `summary`: `count`, `negative`, and with a.
  /// cost permission `value` (the sum) and `unpriced` (ingredients on the shelf without an average).
  ///
  /// [branchId] - The branch (a branch-bound caller: their own).
  ///
  /// [only] - negative: below zero only; moved: only those the ledger holds.
  ///
  /// [search] - Part of the name.
  @GET('/v1/owner/stock/balances')
  Future<GetV1OwnerStockBalancesResponse> stockBalances({
    @Query('branch_id') int? branchId,
    @Query('only') String? only,
    @Query('search') String? search,
  });

  /// Harakatlar: the ledger of a branch.
  ///
  /// Newest first, cursor pages (`cursor` from `next_cursor`, `per_page` 1–200, default 50). `ingredient_id`: one.
  /// ingredient's history; `kind`: in | sale | batch_open | return | adjust | waste; `from` / `to`: days of the.
  /// store's time zone by the posting time, at most 93 days apart. Each row: `id`, `ingredient_id`,.
  /// `ingredient_name`, `base_unit`, `kind`, `kind_label`, `quantity` (signed: + in, − out), `quantity_after` (the.
  /// balance after it), `occurred_at` (the sale, the qozon's start, the receipt), `posted_at`, `source_type`.
  /// (order_item | menu_batch | receipt), `source_id`, `source_uuid` (the order's, batch's or receipt's), `source_label`,.
  /// `created_by_name`, `note`. With a cost permission also `unit_cost`, `amount`, `avg_cost_after`.
  /// `next_cursor` is also repeated at the top level as `meta.next_cursor`.
  ///
  /// [branchId] - The branch (a branch-bound caller: their own).
  ///
  /// [ingredientId] - One ingredient only.
  ///
  /// [kind] - in | sale | batch_open | return | adjust | waste.
  ///
  /// [from] - First day (YYYY-MM-DD).
  ///
  /// [to] - Last day (YYYY-MM-DD), included.
  ///
  /// [cursor] - next_cursor of the previous page.
  ///
  /// [perPage] - 1–200, default 50.
  @GET('/v1/owner/stock/movements')
  Future<GetV1OwnerStockMovementsResponse> stockMovements({
    @Query('branch_id') int? branchId,
    @Query('ingredient_id') int? ingredientId,
    @Query('kind') String? kind,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('cursor') String? cursor,
    @Query('per_page') int? perPage,
  });

  /// Bozorlik chiqimlari: the shopping expenses of a branch.
  ///
  /// The cash the cashiers took from the drawer for shopping (shift cash movements of type purchase, categories.
  /// bazaar, meat, bread, other; not supplies), those nothing was received for first, then the newest first, at most.
  /// 300. `from` / `to`: days of the store's time zone, at most 93 apart (default: the last 7 days). Each: `uuid`.
  /// (pass it as `cash_movement_uuid` of a receipt), `category`, `note`, `created_at`, `user_name`, `receipts` (its.
  /// live receipts), `received`, `suggested_ingredient_id` (meat, bread: the ingredient last received under such an.
  /// expense). With a cost permission also `amount`, `received_amount` (the sum of its live receipts) and.
  /// `remaining_amount` (may be negative). The expense itself is never changed.
  ///
  /// [branchId] - The branch (a branch-bound caller: their own).
  ///
  /// [from] - First day (YYYY-MM-DD).
  ///
  /// [to] - Last day (YYYY-MM-DD), included.
  @GET('/v1/owner/stock/purchases')
  Future<GetV1OwnerStockPurchasesResponse> stockReceiptPurchases({
    @Query('branch_id') int? branchId,
    @Query('from') String? from,
    @Query('to') String? to,
  });

  /// Kirimlar: the receipts of a branch.
  ///
  /// Newest first, cursor pages (`cursor` from `next_cursor`, `per_page` 1–200, default 50); `from` / `to`: days of.
  /// the store's time zone, at most 93 apart; `voided`: 1 only voided, 0 only live. Each: `uuid`, `branch_id`,.
  /// `received_at`, `note`, `created_by_name`, `cash_movement_uuid` and `cash_movement_category` (the bozorlik expense.
  /// it was entered from), `voided_at`, `voided_by_name`, `void_reason`, `lines[]` (`ingredient_id`, `name`,.
  /// `base_unit`, `quantity` in the base unit). With a cost permission also `total_amount` and per line `amount`,.
  /// `unit_cost`. `next_cursor` is also repeated at the top level as `meta.next_cursor`.
  ///
  /// [branchId] - The branch (a branch-bound caller: their own).
  ///
  /// [from] - First day (YYYY-MM-DD).
  ///
  /// [to] - Last day (YYYY-MM-DD), included.
  ///
  /// [voided] - 1: voided only; 0: live only.
  ///
  /// [cursor] - next_cursor of the previous page.
  ///
  /// [perPage] - 1–200, default 50.
  @GET('/v1/owner/stock/receipts')
  Future<GetV1OwnerStockReceiptsResponse> stockReceiptIndex({
    @Query('branch_id') int? branchId,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('voided') bool? voided,
    @Query('cursor') String? cursor,
    @Query('per_page') int? perPage,
  });

  /// Kirim qilish: enter a receipt.
  ///
  /// `lines[]` (1–50): `ingredient_id` (a raw, active ingredient with a base unit), `quantity` (a decimal string.
  /// above zero), `unit` (g | kg | ml | l | piece, of the ingredient's family; converted to the base unit, which.
  /// must come out with at most 6 decimals and at most 100 000 base units), `amount` (optional: what was PAID for.
  /// the line in so'm, above zero, at most 2 decimals; empty: an opening balance or a gift, the average is not.
  /// changed). The server computes the unit price; a priced line also sets the ingredient's price (journal source.
  /// `receipt`). From a caller without a cost permission the price is taken only when the ingredient has none yet.
  /// or the new one is within 3 times of it; otherwise it is held (the stock and the branch's average still move,.
  /// the answer is the same, the audit row says `price_held`). `cash_movement_uuid` (optional): the branch's bozorlik expense (GET /owner/stock/purchases) the.
  /// goods were bought with; the sum of the lines may be below or above it. `note` (optional).
  ///
  /// The key (`Idempotency-Key` header, or `idempotency_key` in the body) is a new UUID per receipt and the same one.
  /// on a retry: a retry answers the first receipt (200, `replayed` true) and writes nothing. Without one: 428.
  ///
  /// 422 `price_jump`: a line's unit price is more than 3 times, or less than a third of, the known one.
  /// (`data.lines[]`: `index`, `ingredient_id`, `name`, and with a cost permission `current_price`, `new_price`;.
  /// without one, "known" is only the last sum the caller typed themselves in a receipt that is not voided);.
  /// send the same body again with `confirm` true. Other 422: field errors (`lines`, `lines.N.ingredient_id`,.
  /// `lines.N.quantity`, `lines.N.unit`, `lines.N.amount`, `cash_movement_uuid`, `idempotency_key`). 409.
  /// `stock_busy`: the ledger is busy, try again; 409 `idempotency_key_reused`.
  ///
  /// Answers the receipt (as GET /owner/stock/receipts/{uuid}) with `replayed`.
  ///
  /// [idempotencyKey] - A new UUID per receipt, the same one when retrying it (or `idempotency_key` in the body). 428 without either.
  @POST('/v1/owner/stock/receipts')
  Future<PostV1OwnerStockReceiptsResponse> stockReceiptStore({
    @Body() required V1OwnerStockReceiptsRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// One receipt.
  ///
  /// The row of GET /owner/stock/receipts. Another store's receipt: 404; another branch's for a branch-bound caller: 403.
  @GET('/v1/owner/stock/receipts/{uuid}')
  Future<GetV1OwnerStockReceiptsUuidResponse> stockReceiptShow({
    @Path('uuid') required String uuid,
  });

  /// Void a receipt.
  ///
  /// `reason` is required. Posts the reversal of every line (the balance may go below zero: shown, never refused),.
  /// marks the receipt voided, and where the ingredient's price is this receipt's puts back the newest price that.
  /// was typed by hand or written by a receipt that is not voided. Safe to repeat: a receipt already voided answers 200 with `already` true and writes nothing (an.
  /// Idempotency-Key is accepted and not needed). 409 `stock_busy`: try again.
  ///
  /// [idempotencyKey] - Optional: the void is safe to repeat without it.
  @POST('/v1/owner/stock/receipts/{uuid}/void')
  Future<PostV1OwnerStockReceiptsUuidVoidResponse> stockReceiptVoid({
    @Path('uuid') required String uuid,
    @Body() required V1OwnerStockReceiptsUuidVoidRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });
}
