// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/delete_v1_owner_batch_plans_id_response.dart';
import '../models/get_v1_owner_batch_plans_response.dart';
import '../models/get_v1_owner_batch_writeoffs_response.dart';
import '../models/get_v1_owner_batch_yield_response.dart';
import '../models/get_v1_owner_batches_response.dart';
import '../models/post_v1_owner_batch_plans_response.dart';
import '../models/post_v1_owner_batches_id_adjust_response.dart';
import '../models/post_v1_owner_batches_id_close_response.dart';
import '../models/post_v1_owner_batches_id_reopen_response.dart';
import '../models/post_v1_owner_batches_id_write_off_response.dart';
import '../models/post_v1_owner_batches_response.dart';
import '../models/v1_owner_batch_plans_request_body.dart';
import '../models/v1_owner_batches_id_adjust_request_body.dart';
import '../models/v1_owner_batches_id_close_request_body.dart';
import '../models/v1_owner_batches_id_write_off_request_body.dart';
import '../models/v1_owner_batches_request_body.dart';

part 'owner_batches_api.g.dart';

@RestApi()
abstract class OwnerBatchesApi {
  factory OwnerBatchesApi(Dio dio, {String? baseUrl}) = _OwnerBatchesApi;

  /// A branch's planned batches.
  ///
  /// P6-15, module `batches`: the "keyingi partiya HH:MM" plans still `planned` (a plan whose time has passed is.
  /// `overdue` and no longer shown to guests), earliest first, and `modules` (`batches`, `batch_writeoff`: which of the.
  /// batch features the branch's format has, so a screen shows the write-off button only where it works). Branch-bound.
  /// staff always get their own branch.
  ///
  /// [branchId] - Required unless the caller is bound to a branch.
  @GET('/v1/owner/batch-plans')
  Future<GetV1OwnerBatchPlansResponse> batchPlanIndex({
    @Query('branch_id') int? branchId,
  });

  /// Plan the next batch.
  ///
  /// `time` is "HH:MM" today in the store's time zone (it must not have passed), or `planned_at` an ISO moment (at most.
  /// 36 hours ahead). `product_variant_id` null: the plan serves every variant. Where the dish is "tugadi", the till and.
  /// the Mini App then show "keyingi partiya 12:30". Opening a batch of that dish finishes the plan.
  @POST('/v1/owner/batch-plans')
  Future<PostV1OwnerBatchPlansResponse> batchPlanStore({
    @Body() required V1OwnerBatchPlansRequestBody body,
  });

  /// Cancel a planned batch.
  ///
  /// The time is no longer shown to guests. A plan already started (its batch opened) stays as it is.
  @DELETE('/v1/owner/batch-plans/{id}')
  Future<DeleteV1OwnerBatchPlansIdResponse> batchPlanDestroy({
    @Path('id') required int id,
  });

  /// Written-off portions.
  ///
  /// P6-15, module `batch_writeoff`: the branch's write-offs (newest first) between two business days (`from`, `to`,.
  /// YYYY-MM-DD; default today), with who wrote off, why and on which shift. `reasons` is the list of reasons with.
  /// their Uzbek labels for a picker. Needs batches.manage or reports.view.
  ///
  /// [branchId] - Required unless the caller is bound to a branch.
  ///
  /// [from] - First business day, YYYY-MM-DD (default: today).
  ///
  /// [to] - Last business day, YYYY-MM-DD (default: from).
  @GET('/v1/owner/batch-writeoffs')
  Future<GetV1OwnerBatchWriteoffsResponse> batchWriteOffIndex({
    @Query('branch_id') int? branchId,
    @Query('from') String? from,
    @Query('to') String? to,
  });

  /// Yield report (hosil hisoboti).
  ///
  /// P6-15, module `batches`: for the batches started between two business days (`from`, `to`, YYYY-MM-DD; default.
  /// today; at most 93 days) what came out of them (`sold`, `written_off`) and what an open one still holds (`left`),.
  /// per batch (`batches`) and per day and dish (`days`); `write_offs` adds the written-off portions by reason and.
  /// `in_sets` the portions of dishes sold inside a kompleks. `produced` is the number guessed when the batch was.
  /// opened; it, `variance` and the percents are data only and are shown to nobody. Quantities are numbers in the batch's unit.
  /// (portions, kg); percents are strings. Needs reports.view or batches.manage.
  ///
  /// [branchId] - Required unless the caller is bound to a branch.
  ///
  /// [from] - First business day, YYYY-MM-DD (default: today).
  ///
  /// [to] - Last business day, YYYY-MM-DD (default: from).
  @GET('/v1/owner/batch-yield')
  Future<GetV1OwnerBatchYieldResponse> batchYieldShow({
    @Query('branch_id') int? branchId,
    @Query('from') String? from,
    @Query('to') String? to,
  });

  /// A branch's batches.
  ///
  /// Open batches first, oldest first (with what is left; a dish may have several), then the latest closed ones.
  /// Branch-bound staff always get their own branch. `last_yields`: what the last pot of each dish really gave.
  /// (`actual`: sold and written off), to start a new pot's number with; only pots that ended empty and sold something.
  ///
  /// [branchId] - Required unless the caller is bound to a branch.
  ///
  /// [includeClosed] - Also the last 50 closed batches.
  @GET('/v1/owner/batches')
  Future<GetV1OwnerBatchesResponse> batchIndex({
    @Query('branch_id') int? branchId,
    @Query('include_closed') bool? includeClosed,
  });

  /// Open a batch.
  ///
  /// What the branch cooked of a product (`product_variant_id` null: the batch serves every variant, each using its.
  /// `batch_consumption` per unit, e.g. 0.7 for a "0.7 porsiya"). One pot is one cooking: a second one opens also while.
  /// the first still has food. Opening closes the dish's empty batches (less left than its smallest portion) and those of.
  /// an earlier business day started more than 12 hours ago (their counts stay). Send an Idempotency-Key so a retry does.
  /// not open the same pot twice; without one, the same person's same pot within 60 seconds, nothing sold from it yet, is.
  /// answered with the first one.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/owner/batches')
  Future<PostV1OwnerBatchesResponse> batchStore({
    @Body() required V1OwnerBatchesRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Correct a batch.
  ///
  /// `quantity_left`: what is left now (a recount; it may be more than was written, `quantity_produced` stays). `add`:.
  /// kept for installed apps (produced and left both grow; a new pot is a new batch). One of them is required.
  @POST('/v1/owner/batches/{id}/adjust')
  Future<PostV1OwnerBatchesIdAdjustResponse> batchAdjust({
    @Path('id') required int id,
    @Body() V1OwnerBatchesIdAdjustRequestBody? body,
  });

  /// Close a batch.
  ///
  /// `empty: true` ("Tugadi"): the pot is empty whatever its count says: `quantity_left` becomes 0 and the batch closes.
  /// in one step, nothing is written off. Without it the count stays. A batch-tracked product without another open.
  /// batch is "tugadi" until a new one opens. Closing a closed batch is a no-op.
  @POST('/v1/owner/batches/{id}/close')
  Future<PostV1OwnerBatchesIdCloseResponse> batchClose({
    @Path('id') required int id,
    @Body() V1OwnerBatchesIdCloseRequestBody? body,
  });

  /// Reopen a batch closed by mistake.
  ///
  /// Undoes "Tugadi" or a closing of the same batch: it is sold from again with the count it had then, plus what canceled.
  /// orders gave back to it since. Not a batch of an earlier business day started more than 12 hours ago (422 `errors.batch`). Reopening an.
  /// open batch is a no-op. Audited (`menu.batch_reopened`).
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/owner/batches/{id}/reopen')
  Future<PostV1OwnerBatchesIdReopenResponse> batchReopen({
    @Path('id') required int id,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Write off unsold portions.
  ///
  /// P6-15, module `batch_writeoff`: takes `quantity` off what the batch still holds, with a `reason` (unsold, spoiled,.
  /// staff_meal, dropped, expired, other; `other` needs a `note`). More than what is left: 422. `close` also closes.
  /// the batch (the end-of-day "write off the rest"). Done from a terminal, it belongs to that terminal's open shift.
  /// and is listed on its Z report; from the panel it appears in the reports only. Send an Idempotency-Key so a retry.
  /// does not write the same portions off twice. Audited (`menu.batch_written_off`, with `approved_by` when a manager.
  /// approved it). Needs batches.manage; P6-19: on a terminal (staff PIN session) a cashier without it sends a manager's.
  /// `approval_token` for batches.manage (`POST /pos/approvals`; one use, 60 seconds, this terminal only), else 403.
  /// `approval_required` (`data.permission`). A refused write-off (422) does not use the token up.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/owner/batches/{id}/write-off')
  Future<PostV1OwnerBatchesIdWriteOffResponse> batchWriteOff({
    @Path('id') required int id,
    @Body() required V1OwnerBatchesIdWriteOffRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });
}
