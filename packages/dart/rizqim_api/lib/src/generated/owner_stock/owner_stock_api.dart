// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'dart:convert';
import 'dart:io';

import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/delete_v1_owner_stock_imports_id_photos_n_response.dart';
import '../models/delete_v1_owner_stock_imports_id_response.dart';
import '../models/get_v1_owner_stock_balances_response.dart';
import '../models/get_v1_owner_stock_counts_response.dart';
import '../models/get_v1_owner_stock_counts_uuid_response.dart';
import '../models/get_v1_owner_stock_counts_uuid_review_response.dart';
import '../models/get_v1_owner_stock_counts_uuid_variance_response.dart';
import '../models/get_v1_owner_stock_imports_id_response.dart';
import '../models/get_v1_owner_stock_imports_open_response.dart';
import '../models/get_v1_owner_stock_movements_response.dart';
import '../models/get_v1_owner_stock_no_recipe_response.dart';
import '../models/get_v1_owner_stock_purchases_response.dart';
import '../models/get_v1_owner_stock_receipts_response.dart';
import '../models/get_v1_owner_stock_receipts_uuid_response.dart';
import '../models/get_v1_owner_stock_waste_response.dart';
import '../models/get_v1_owner_stock_writeoffs_response.dart';
import '../models/post_v1_owner_stock_counts_response.dart';
import '../models/post_v1_owner_stock_counts_uuid_cancel_response.dart';
import '../models/post_v1_owner_stock_counts_uuid_post_response.dart';
import '../models/post_v1_owner_stock_counts_uuid_reopen_response.dart';
import '../models/post_v1_owner_stock_counts_uuid_submit_response.dart';
import '../models/post_v1_owner_stock_imports_id_apply_response.dart';
import '../models/post_v1_owner_stock_imports_id_photos_n_response.dart';
import '../models/post_v1_owner_stock_imports_response.dart';
import '../models/post_v1_owner_stock_receipts_response.dart';
import '../models/post_v1_owner_stock_receipts_uuid_void_response.dart';
import '../models/post_v1_owner_stock_writeoffs_response.dart';
import '../models/post_v1_owner_stock_writeoffs_uuid_void_response.dart';
import '../models/put_v1_owner_stock_counts_uuid_lines_response.dart';
import '../models/put_v1_owner_stock_thresholds_response.dart';
import '../models/v1_owner_stock_counts_request_body.dart';
import '../models/v1_owner_stock_counts_uuid_cancel_request_body.dart';
import '../models/v1_owner_stock_counts_uuid_lines_request_body.dart';
import '../models/v1_owner_stock_counts_uuid_reopen_request_body.dart';
import '../models/v1_owner_stock_imports_id_apply_request_body.dart';
import '../models/v1_owner_stock_receipts_request_body.dart';
import '../models/v1_owner_stock_receipts_uuid_void_request_body.dart';
import '../models/v1_owner_stock_thresholds_request_body.dart';
import '../models/v1_owner_stock_writeoffs_request_body.dart';
import '../models/v1_owner_stock_writeoffs_uuid_void_request_body.dart';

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
  /// A3 ("kam qoldi"): each row also has `min_quantity` (the branch's threshold in the base unit, null: none set;.
  /// PUT /owner/stock/thresholds), `low` (a threshold is set and quantity <= it; no balance counts as 0) and.
  /// `days_left` (a hint: for how many days what is held lasts at the last 7 days' use, one decimal; null when.
  /// nothing is held or nothing was used). `low` 1: the low ones only. `meta.low_count`: how many of the listed.
  /// ingredients are low, whatever the `low` filter. Evaluated when read: stock leaves the ledger a few.
  /// minutes after the payment, so this is never real time.
  ///
  /// [branchId] - The branch (a branch-bound caller: their own).
  ///
  /// [only] - negative: below zero only; moved: only those the ledger holds.
  ///
  /// [search] - Part of the name.
  ///
  /// [low] - 1: only the ingredients at or below their threshold.
  @GET('/v1/owner/stock/balances')
  Future<GetV1OwnerStockBalancesResponse> stockBalances({
    @Query('branch_id') int? branchId,
    @Query('only') String? only,
    @Query('search') String? search,
    @Query('low') bool? low,
  });

  /// Sanoqlar: the counts of a branch.
  ///
  /// Newest first, cursor pages (`cursor` from `next_cursor`, `per_page` 1–200, default 50). `status`: draft |.
  /// submitted | posted | cancelled. Headers only: `uuid`, `branch_id`, `branch_name`, `status`, `status_label`,.
  /// `note`, `lines_count`, `created_at`, `created_by` ({id, name}), `submitted_at`, `submitted_by`, `counted_at`.
  /// (the instant the count refers to: the server's clock at the submit), `posted_at`, `posted_by`, `cancelled_at`,.
  /// `cancelled_by`, `cancel_reason`, `reopen_reason` (why the approver sent it back). For an approver also.
  /// `differing_lines` (of a posted count: the lines whose count differed from the books; null before).
  /// `next_cursor` is also repeated at the top level as `meta.next_cursor`. Somebody who only counts (no.
  /// approver's stock.adjust) is listed the counts they opened themselves, nobody else's.
  ///
  /// [branchId] - The branch (a branch-bound caller: their own).
  ///
  /// [status] - draft | submitted | posted | cancelled.
  ///
  /// [cursor] - next_cursor of the previous page.
  ///
  /// [perPage] - 1–200, default 50.
  @GET('/v1/owner/stock/counts')
  Future<GetV1OwnerStockCountsResponse> stockCountIndex({
    @Query('branch_id') int? branchId,
    @Query('status') String? status,
    @Query('cursor') String? cursor,
    @Query('per_page') int? perPage,
  });

  /// Yangi sanoq: open a count.
  ///
  /// Opens a draft for the branch; `note` is optional. A branch has ONE open count: while it has a draft or a.
  /// submitted one the answer is 409 `count_open` with `data.uuid` (and `data.status`) of that count. For a caller.
  /// who does not approve and did not open that count the 409 carries the reason only (no `uuid`, no `status`); so.
  /// does a retry with the key of a count such a caller may not read.
  ///
  /// The key (`Idempotency-Key` header, or `idempotency_key` in the body) is a new UUID per count and the same one.
  /// on a retry: a retry answers the first count (200, `replayed` true) and writes nothing. Without one: 428. 409.
  /// `idempotency_key_reused`: the key opened another branch's count.
  ///
  /// [idempotencyKey] - A new UUID per count, the same one when retrying it (or `idempotency_key` in the body). 428 without either.
  @POST('/v1/owner/stock/counts')
  Future<PostV1OwnerStockCountsResponse> stockCountStore({
    @Header('Idempotency-Key') String? idempotencyKey,
    @Body() V1OwnerStockCountsRequestBody? body,
  });

  /// One count.
  ///
  /// `count` (the header of GET /owner/stock/counts), `lines[]` (what was typed, by name: `ingredient_id`, `name`,.
  /// `base_unit`, `quantity` in the base unit) and `ingredients[]` (the pick list: every active raw ingredient with.
  /// a base unit: `id`, `name`, `base_unit`). No balance and no expected quantity, for anybody: the entry page is.
  /// blind. Another store's count: 404; another branch's for a branch-bound caller: 403. For somebody who only.
  /// counts, a count somebody else opened is 404 as well, in any state (here and on lines, submit and cancel).
  @GET('/v1/owner/stock/counts/{uuid}')
  Future<GetV1OwnerStockCountsUuidResponse> stockCountShow({
    @Path('uuid') required String uuid,
  });

  /// Bekor qilish: cancel a count.
  ///
  /// `reason` is required. An approver (the owner or a manager with stock.adjust) cancels any draft or submitted.
  /// count of the branch. Somebody who only counts cancels a DRAFT they opened themselves; their own count in.
  /// another state is 403 `not_own_draft`, somebody else's is 404. A count already cancelled is answered as it is.
  /// (one's own too: a retry is safe); 409 `count_changed` for a posted one.
  @POST('/v1/owner/stock/counts/{uuid}/cancel')
  Future<PostV1OwnerStockCountsUuidCancelResponse> stockCountCancel({
    @Path('uuid') required String uuid,
    @Body() required V1OwnerStockCountsUuidCancelRequestBody body,
  });

  /// Type lines into a draft.
  ///
  /// `lines[]` (at most 500 a call): `ingredient_id` (a raw, active ingredient with a base unit), `quantity` (a.
  /// decimal string, 0 or above: a count of nothing is a count; null: take the line out) and `unit` (g | kg | ml |.
  /// l | piece, of the ingredient's family; converted to the base unit, at most 6 decimals and 100 000 base units).
  /// Each line replaces the count's line of that ingredient; ingredients not named are left as they are, so the page.
  /// saves row by row. A draft only: 409 `count_changed` otherwise. 422: `lines`, `lines.N.ingredient_id`,.
  /// `lines.N.quantity`, `lines.N.unit`. Answers `count` and `lines` as GET /owner/stock/counts/{uuid}.
  ///
  /// Only whoever opened the count and the owner type its lines: 403 `not_own_draft` for an approver who did not.
  /// open it (they send it back with a reason: POST .../reopen). Every change is written to the audit log.
  @PUT('/v1/owner/stock/counts/{uuid}/lines')
  Future<PutV1OwnerStockCountsUuidLinesResponse> stockCountLines({
    @Path('uuid') required String uuid,
    @Body() required V1OwnerStockCountsUuidLinesRequestBody body,
  });

  /// Tasdiqlash: approve (post) a count.
  ///
  /// Posts an `adjust` movement for every line whose count differs from what the books held at `counted_at` and.
  /// freezes the count. The sales paid since the last five-minute sweep are deducted first, so a sale from just.
  /// before the count is not taken twice. The owner or a manager with stock.adjust; 403 `own_count`: a manager does not approve a.
  /// count they opened, sent in or typed a line of (the owner does). Safe to repeat: a count already posted answers 200 with.
  /// `already` true and writes nothing (an Idempotency-Key is accepted and not needed). 409 `count_changed`: the.
  /// count is not submitted (sent back or cancelled meanwhile); 409 `stock_busy`: the ledger is busy, try again.
  ///
  /// [idempotencyKey] - Optional: the approval is safe to repeat without it.
  @POST('/v1/owner/stock/counts/{uuid}/post')
  Future<PostV1OwnerStockCountsUuidPostResponse> stockCountPost({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Qaytarish: send a submitted count back.
  ///
  /// The approver sends the count back to its draft with a `reason` the counter is shown (`reopen_reason`); the.
  /// count's instant is forgotten and the next submit sets a new one. The owner or a manager with stock.adjust.
  /// 409 `count_changed` unless the count is submitted.
  @POST('/v1/owner/stock/counts/{uuid}/reopen')
  Future<PostV1OwnerStockCountsUuidReopenResponse> stockCountReopen({
    @Path('uuid') required String uuid,
    @Body() required V1OwnerStockCountsUuidReopenRequestBody body,
  });

  /// Tekshirish: what approving would do.
  ///
  /// The approver's page of a submitted count: `lines[]` by name with `counted`, `expected` (what the books held at.
  /// `counted_at`: the balance now minus everything that happened after it; computed now, after the sales paid.
  /// since the last five-minute sweep are deducted, so it moves while late sales arrive), `difference` (counted − expected: what the approval will post) and `entered_by` ({id, name}:.
  /// who set the line's figure). `after_count`: the.
  /// `receipts[]` and `writeoffs[]` of the branch entered with a time after the count (`uuid`, `occurred_at`,.
  /// `lines[]`): goods that were already on the shelf when it was counted are counted twice, so send the count back.
  /// or void them. Of a posted count: the frozen figures. Quantities only. The owner or a manager with stock.adjust.
  /// 409 `count_changed` for a draft or a cancelled count.
  @GET('/v1/owner/stock/counts/{uuid}/review')
  Future<GetV1OwnerStockCountsUuidReviewResponse> stockCountReview({
    @Path('uuid') required String uuid,
  });

  /// Yuborish: submit a count for approval.
  ///
  /// The count's instant (`counted_at`) becomes the server's clock now: the approval compares the typed quantities.
  /// with what the books held at that instant, so what is sold or received afterwards stays applied. Nothing is.
  /// posted. Needs at least one line (422 `lines`). A count already submitted is answered as it is; 409.
  /// `count_changed` for a posted or cancelled one.
  ///
  /// Only whoever opened the count and the owner send it in: 403 `not_own_draft` for an approver who did not open.
  /// it (somebody who only counts and did not open it: 404, as everywhere).
  @POST('/v1/owner/stock/counts/{uuid}/submit')
  Future<PostV1OwnerStockCountsUuidSubmitResponse> stockCountSubmit({
    @Path('uuid') required String uuid,
  });

  /// Farq hisoboti: the variance of a posted count.
  ///
  /// Per ingredient, between the previous posted count of that ingredient (C0) and this one (C1), over the.
  /// movements that happened in between: `opening` (the previous count), `receipts`, `theoretical` (what recipes.
  /// say was used: sales and qozons, less returns), `waste` (write-offs and cooked voids), `closing` (this count),.
  /// `actual_usage` = opening + receipts − closing, `variance` = actual_usage − theoretical − waste (above zero:.
  /// "kamomad", more left the shelf than is explained; below: "ortiqcha"), `variance_percent` (of theoretical, one.
  /// decimal; null unless theoretical is above zero). Also `expected`, `counted`, `difference` (the frozen figures.
  /// of the approval) and the flags `first_count` (no previous count: only those three figures, the rest null),.
  /// `negative_before` (the books were below zero: a stock-in was probably never entered), `no_receipts` (a surplus.
  /// without any receipt in the period) and `late_postings` (movements of the period posted after the approval: an.
  /// offline till). Computed when read. With a cost permission (`sees_money`) also `variance_amount` per row.
  /// (variance × the unit cost frozen at the approval; null without a price) and `totals`: `shortage_amount` and.
  /// `surplus_amount`, each on its own, both positive, with `shortage_amount_partial` / `surplus_amount_partial`.
  /// (true when that total lacks a row whose line had no price: show it as "≈ qisman"). The owner or a manager.
  /// with stock.adjust. 409 `count_changed` unless the count is posted.
  @GET('/v1/owner/stock/counts/{uuid}/variance')
  Future<GetV1OwnerStockCountsUuidVarianceResponse> stockCountVariance({
    @Path('uuid') required String uuid,
  });

  /// Start an import.
  ///
  /// multipart/form-data: `photos[]`, 1 to 4 photos of ONE paper in the order of its pages (JPG, PNG or WebP, each at most.
  /// 2 MB and 2600 px on the long side), `branch_id` (a branch-bound caller: their own), `cash_movement_uuid` (optional: the.
  /// branch's bozorlik expense the goods were bought with). Each photo is read on its own; ask GET /owner/stock/imports/{id}.
  /// every 2–3 seconds until `status` is not `reading`. The caller's own open import in the branch, if any, is discarded;.
  /// a colleague's stays as it is. 422 `photos.N`: the same picture twice. 403 `subscription_locked`: the store's subscription.
  /// is unpaid (receipts by hand stay open). Send an Idempotency-Key. 429 `stock_photo_limit`: the day's limit of the store is.
  /// used up; 429 without a reason: ten uploads a minute.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @MultiPart()
  @POST('/v1/owner/stock/imports')
  Future<PostV1OwnerStockImportsResponse> stockImportStore({
    @Part(name: 'photos') required List<File> photos,
    @Header('Idempotency-Key') String? idempotencyKey,
    @Part(name: 'branch_id') int? branchId,
    @Part(name: 'cash_movement_uuid') String? cashMovementUuid,
  });

  /// The caller's open import in a branch.
  ///
  /// The one they started that is being read, waits to be looked at or has failed; `data: null` when there is none. A.
  /// colleague's is never answered here.
  ///
  /// [branchId] - The branch (a branch-bound caller: their own).
  @GET('/v1/owner/stock/imports/open')
  Future<GetV1OwnerStockImportsOpenResponse> stockImportOpen({
    @Query('branch_id') int? branchId,
  });

  /// An import.
  ///
  /// `lines`: what stands on the photos read so far, in the order of the paper; empty once the import is applied or discarded.
  /// `lines_cut`: how many lines more the photos have than were taken (a photo gives 100 at most); one receipt takes.
  /// `lines_max`. `key`: the line's name, new when its photo is taken again.
  /// `box`: where the line is on its photo, as parts of its width and height (approximate; null: not known). `printed`: the.
  /// name as printed; `printed_pack`: "2 × 25 кг", how the quantity was made up. Exactly one of `ingredient` (the store's) and.
  /// `new` (it adds itself when the import is applied) is there.
  ///
  /// `quantity` is in `unit` (`unit_label` for people); `units`: what may be chosen instead, the row's own first. `each`: "1".
  /// when the ingredient is kept in that very unit; else how many kilograms (litres) are in ONE piece or bunch, null when.
  /// nobody knows. `amount`: what was paid for the line. `unit_price`, `last_price`: so'm for one `unit`; `last_price` only.
  /// with `sees_money`.
  ///
  /// `marks` (or `ask`) not empty: a yellow row, something was worked out or guessed; `options`: the other likely readings,.
  /// the one taken first. `ask`: the one thing nobody could work out, `quantity`, or `pack`: how many base units one.
  /// `pack.unit` holds (`pack.each` null; `pack.count` of them came). `leave_out` not null: left out until the person says.
  /// otherwise, because the goods went back (`return`), never came (`nothing`), or cost nothing (`free`). `total`: the sum of.
  /// the lines. `same_as`: a live receipt that seems to be of this very paper: the same number and date, the very.
  /// same picture, or, for a paper without a number, one photographed in the branch within 24 hours with the same total and as.
  /// many lines, or mostly the same lines.
  @GET('/v1/owner/stock/imports/{id}')
  Future<GetV1OwnerStockImportsIdResponse> stockImportShow({
    @Path('id') required int id,
  });

  /// Throw an import away.
  ///
  /// Its pictures are deleted at once. 409 `stock_import_closed`: it is applied already. 403 `stock_import_not_yours`: a.
  /// colleague started it, and only they throw it away while they work here.
  @DELETE('/v1/owner/stock/imports/{id}')
  Future<DeleteV1OwnerStockImportsIdResponse> stockImportDestroy({
    @Path('id') required int id,
  });

  /// Omborga kirim qilish: the list into the stock.
  ///
  /// `lines` (1–100): the lines the person kept, each `key` once, with the ingredient (`ingredient_id`, or `new`: name and.
  /// unit alone, created now with a record in the audit log), `quantity` in `unit`, `amount` (what was paid; may be left out).
  /// and `pack_each`: how many base units one sack or box held (remembered for this printed name), or, for a `unit` the.
  /// ingredient is not kept in, how many kilograms (litres) one piece or bunch weighs (needed then unless remembered). A size.
  /// worked out from the last price (`pack_from_price`) is remembered only when the person says it: another `pack_each`, the.
  /// other of the two `options`, or `pack_confirmed` true. `free` true with no `amount` (or "0"): it came for nothing; a line.
  /// whose `leave_out` is `free` needs one or the other.
  /// `stock_quantity` (optional): what the person saw would go into the stock, in the unit the ingredient is KEPT in (kg, l or.
  /// pieces; for `new` its `base_unit`), whatever `unit` is. When ours is more than 0.5 % away from it: 422 `lines.N.quantity`,.
  /// and nothing is booked.
  /// `paper`: the number, date (tomorrow at the latest, 400 days ago at the earliest) and supplier to keep with the receipt.
  /// 422 `lines.N.key`: the photo was taken again meanwhile, load the import anew.
  ///
  /// One receipt, as POST /owner/stock/receipts makes it: all or nothing. Asked again, or by somebody else meanwhile, answers.
  /// the first result with `already` true and changes nothing.
  ///
  /// 409 `same_paper`: this paper is in the stock already, booked by a colleague meanwhile perhaps; `data.same_as` as in the.
  /// import. To go on all the same, send its `uuid` as `seen_same_as` (also when the import itself showed `same_as`).
  ///
  /// 409 `price_jump`: a unit price more than 3 times, or less than a third of, the known one, on a line whose key is not in.
  /// `seen_jumps` (`data.lines[]`: `key`, `ingredient_id`, `name`, and with a cost permission `current_price`, `new_price`);.
  /// `stock_import_reading`: a photo is still being read; `stock_import_closed`: the import was discarded; `stock_busy`: the.
  /// ledger is busy, try again.
  @POST('/v1/owner/stock/imports/{id}/apply')
  Future<PostV1OwnerStockImportsIdApplyResponse> stockImportApply({
    @Path('id') required int id,
    @Body() required V1OwnerStockImportsIdApplyRequestBody body,
  });

  /// A photo of an import.
  ///
  /// The picture itself (image/jpeg), as the reader got it. 404 once it is deleted: when the import is discarded, or 30.
  /// days after it was made.
  @GET('/v1/owner/stock/imports/{id}/photos/{n}')
  @DioResponseType(ResponseType.stream)
  Stream<String> stockImportPhoto({
    @Path('id') required int id,
    @Path('n') required int n,
  });

  /// Take a photo again.
  ///
  /// multipart/form-data: `photo`, as in POST /owner/stock/imports. Takes the place of photo `n` with its lines, and is read.
  /// anew. 409 `stock_import_closed`: applied or discarded. 429 `stock_photo_limit`: the import has asked for 12 readings;.
  /// 429 without a reason: ten uploads a minute.
  ///
  /// [photo] - Maximum file size: 2048 kilobytes.
  @MultiPart()
  @POST('/v1/owner/stock/imports/{id}/photos/{n}')
  Future<PostV1OwnerStockImportsIdPhotosNResponse> stockImportReplacePhoto({
    @Path('id') required int id,
    @Path('n') required int n,
    @Part(name: 'photo') required File photo,
  });

  /// Leave a photo out.
  ///
  /// Its lines go too. 409 `stock_import_last_photo`: an import has at least one photo; `stock_import_closed`: applied or.
  /// discarded.
  @DELETE('/v1/owner/stock/imports/{id}/photos/{n}')
  Future<DeleteV1OwnerStockImportsIdPhotosNResponse> stockImportRemovePhoto({
    @Path('id') required int id,
    @Path('n') required int n,
  });

  /// Harakatlar: the ledger of a branch.
  ///
  /// Newest first, cursor pages (`cursor` from `next_cursor`, `per_page` 1–200, default 50). `ingredient_id`: one.
  /// ingredient's history; `kind`: in | sale | batch_open | return | adjust | waste; `from` / `to`: days of the.
  /// store's time zone by the posting time, at most 93 days apart. Each row: `id`, `ingredient_id`,.
  /// `ingredient_name`, `base_unit`, `kind`, `kind_label`, `quantity` (signed: + in, − out), `quantity_after` (the.
  /// balance after it), `occurred_at` (the sale, the qozon's start, the receipt), `posted_at`, `source_type`.
  /// (order_item | menu_batch | receipt | count | writeoff), `source_id`, `source_uuid` (the order's, batch's,.
  /// receipt's, count's or write-off's), `source_label` ("Sanoq", "Chiqit: Buzildi", ...),.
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

  /// Retseptsiz taomlar: dishes sold without a recipe.
  ///
  /// `from` / `to`: business days, at most 93 apart (default: the last 30 days). Nothing was deducted for these.
  /// and they have no cost, so the stock and the profit figures miss them.
  ///
  /// `dishes[]`: the sold lines the costing marked "no recipe", by dish, the most sold first:.
  /// `product_variant_id`, `product_name`, `variant_name`, `quantity` (3 decimals), `lines`, `last_sold_at`. With a.
  /// cost permission (`sees_money`) also `revenue` (what they were sold for, before discount). `batches[]`: the.
  /// qozons started in the period that took nothing from the store room and whose dish still has no recipe:.
  /// `product_id`, `product_variant_id`, `product_name`, `variant_name`, `batches`. `store_has_recipes` false:.
  /// nobody wrote a recipe yet, so nothing is listed (write the first recipe in Tannarx).
  ///
  /// stock.view or stock.manage; or the owner or a manager holding costs.view or costs.manage.
  ///
  /// [branchId] - The branch (a branch-bound caller: their own).
  ///
  /// [from] - First day (YYYY-MM-DD).
  ///
  /// [to] - Last day (YYYY-MM-DD), included.
  @GET('/v1/owner/stock/no-recipe')
  Future<GetV1OwnerStockNoRecipeResponse> stockControlNoRecipe({
    @Query('branch_id') int? branchId,
    @Query('from') String? from,
    @Query('to') String? to,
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
  /// it was entered from), `voided_at`, `voided_by_name`, `void_reason`, `document_number`, `document_date`, `supplier`.
  /// (of the paper, when it was entered from a photo; else null), `lines[]` (`ingredient_id`, `name`, `base_unit`,.
  /// `quantity` in the base unit). With a cost permission also `total_amount` and per line `amount`,.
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

  /// Chegaralar: set the "kam qoldi" thresholds of a branch.
  ///
  /// `items[]` (1–200): `ingredient_id`, `min_quantity` (a decimal string above zero; null: clear the threshold) and.
  /// `unit` (g | kg | ml | l | piece, of the ingredient's family; converted to the base unit; not needed to clear).
  /// Only an active raw ingredient with a base unit takes a threshold. Ingredients not named are left as they are.
  /// An ingredient is low when the branch holds its threshold or less (GET /owner/stock/balances: `low`); the.
  /// nightly Telegram report lists them. stock.manage. Audited (`stock.threshold_changed`, old → new).
  ///
  /// Answers `changed[]`: only what changed, in the order sent (`ingredient_id`, `min_quantity` and `previous` in.
  /// the base unit, null: none). 422: `items`, `items.N.ingredient_id`, `items.N.min_quantity`, `items.N.unit`.
  @PUT('/v1/owner/stock/thresholds')
  Future<PutV1OwnerStockThresholdsResponse> stockControlThresholds({
    @Body() required V1OwnerStockThresholdsRequestBody body,
  });

  /// Chiqit hisoboti: the waste of a branch in a period.
  ///
  /// `from` / `to`: days of the store's time zone, at most 93 apart (default: the last 30 days). Two sections that.
  /// are NEVER added together:.
  ///
  /// `ingredients[]` (what left the store room): by reason and ingredient: `reason` (spoiled | expired | dropped |.
  /// staff_meal | other: the manual write-offs that are not voided; voided_cooked: lines that reached the kitchen.
  /// and were voided before payment), `reason_label`, `ingredient_id`, `name`, `base_unit`, `quantity` (base unit,.
  /// above zero).
  ///
  /// `dishes[]` (ready food taken off a qozon; its ingredients left the store room when the qozon was started, so.
  /// nothing is deducted again): by dish and reason: `product_id`, `product_variant_id`, `product_name`,.
  /// `variant_name`, `reason` (unsold | spoiled | staff_meal | dropped | expired | other), `reason_label`,.
  /// `quantity` (3 decimals) and `unit` (portion | kg | l).
  ///
  /// With a cost permission (`sees_money`) also `amount` per row (ingredients: quantity × what a unit was worth.
  /// when written off; dishes: portions × the dish's cost by the recipe and prices in force when the qozon was.
  /// started; null where unknown), `ingredients_amount`, `dishes_amount` (the losses, without `unsold`) and.
  /// `unsold_amount` (the leftovers, on their own). An ingredient row also has `amount_partial`: true when some of.
  /// what the row adds up was written off while the ingredient had no price, so `amount` is the priced part only;.
  /// `ingredients_amount_partial` is true when `ingredients_amount` lacks any such quantity (show the figure as.
  /// approximate: "≈ qisman"). The same for the qozon section: a dish row's `amount_partial` is true when some of.
  /// the write-offs it adds up could not be costed (no recipe, or an ingredient without a price), and.
  /// `dishes_amount_partial` / `unsold_amount_partial` are true when that total lacks any write-off.
  ///
  /// [branchId] - The branch (a branch-bound caller: their own).
  ///
  /// [from] - First day (YYYY-MM-DD).
  ///
  /// [to] - Last day (YYYY-MM-DD), included.
  @GET('/v1/owner/stock/waste')
  Future<GetV1OwnerStockWasteResponse> stockControlWaste({
    @Query('branch_id') int? branchId,
    @Query('from') String? from,
    @Query('to') String? to,
  });

  /// Hisobdan chiqarilganlar: the write-offs of a branch.
  ///
  /// Newest first, cursor pages (`cursor` from `next_cursor`, `per_page` 1–200, default 50); `from` / `to`: days of.
  /// the store's time zone, at most 93 apart; `voided`: 1 only voided, 0 only live. Each: `uuid`, `branch_id`,.
  /// `reason` (spoiled | expired | dropped | staff_meal | other), `reason_label`, `note`, `written_at`,.
  /// `created_by_name`, `voided_at`, `voided_by_name`, `void_reason`, `lines[]` (`ingredient_id`, `name`,.
  /// `base_unit`, `quantity` written off, in the base unit, above zero). With a cost permission also per line.
  /// `amount` (quantity × what a unit was worth then: the branch's average, else the typed price; null without.
  /// either), `total_amount` (the priced lines; null when none is) and `total_amount_partial` (true when some.
  /// line had no price, so `total_amount` is the priced part only). `next_cursor` is also repeated at the top.
  /// level as `meta.next_cursor`.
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
  @GET('/v1/owner/stock/writeoffs')
  Future<GetV1OwnerStockWriteoffsResponse> stockWriteoffIndex({
    @Query('branch_id') int? branchId,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('voided') bool? voided,
    @Query('cursor') String? cursor,
    @Query('per_page') int? perPage,
  });

  /// Hisobdan chiqarish: write ingredients off.
  ///
  /// `reason` (required): spoiled | expired | dropped | staff_meal | other; `note` (optional; required with.
  /// `other`). `lines[]` (1–50): `ingredient_id` (a raw, active ingredient with a base unit), `quantity` (a decimal.
  /// string above zero) and `unit` (g | kg | ml | l | piece, of the ingredient's family; converted to the base unit,.
  /// at most 6 decimals and 100 000 base units). No sum is typed: the server values each line at the branch's.
  /// average (else the typed price). The average itself does not change.
  ///
  /// The key (`Idempotency-Key` header, or `idempotency_key` in the body) is a new UUID per write-off and the same.
  /// one on a retry: a retry answers the first write-off (200, `replayed` true) and writes nothing. Without: 428.
  ///
  /// 422 `large_writeoff`: the lines take more of an ingredient than the branch holds (while it holds any): the.
  /// unit was probably slipped. `data.lines[]`: `index` (the line's place in what was sent) and `name`; send the.
  /// same body again with `confirm` true. Other 422: field errors (`reason`, `note`, `lines`,.
  /// `lines.N.ingredient_id`, `lines.N.quantity`, `lines.N.unit`, `idempotency_key`). 409 `stock_busy`: the ledger.
  /// is busy, try again; 409 `idempotency_key_reused`.
  ///
  /// Answers the write-off (as GET /owner/stock/writeoffs) with `replayed`.
  ///
  /// [idempotencyKey] - A new UUID per write-off, the same one when retrying it (or `idempotency_key` in the body). 428 without either.
  @POST('/v1/owner/stock/writeoffs')
  Future<PostV1OwnerStockWriteoffsResponse> stockWriteoffStore({
    @Body() required V1OwnerStockWriteoffsRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Void a write-off.
  ///
  /// `reason` is required. Posts the exact reversal of every line (the stock comes back; the average is not.
  /// touched) and marks the write-off voided. The owner or a manager with stock.adjust. Safe to repeat: a write-off.
  /// already voided answers 200 with `already` true and writes nothing (an Idempotency-Key is accepted and not.
  /// needed). 409 `stock_busy`: try again.
  ///
  /// [idempotencyKey] - Optional: the void is safe to repeat without it.
  @POST('/v1/owner/stock/writeoffs/{uuid}/void')
  Future<PostV1OwnerStockWriteoffsUuidVoidResponse> stockWriteoffVoid({
    @Path('uuid') required String uuid,
    @Body() required V1OwnerStockWriteoffsUuidVoidRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });
}
