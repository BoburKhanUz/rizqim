// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/delivery_state.dart';
import '../models/dispatch_issue_resolve_request.dart';
import '../models/dispatch_override_confirm_request.dart';
import '../models/dispatch_pickup_request.dart';
import '../models/dispatch_reassign_request.dart';
import '../models/dispatch_release_request.dart';
import '../models/dispatch_resolve_failure_request.dart';
import '../models/dispatch_returned_request.dart';
import '../models/dispatch_settings_request.dart';
import '../models/get_v1_dispatch_couriers_live_response.dart';
import '../models/get_v1_dispatch_deliveries_response.dart';
import '../models/get_v1_dispatch_issues_response.dart';
import '../models/get_v1_dispatch_settings_response.dart';
import '../models/post_v1_dispatch_couriers_id_shift_end_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_override_confirm_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_pickup_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_reassign_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_release_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_resolve_failure_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_returned_response.dart';
import '../models/post_v1_dispatch_issues_uuid_resolve_response.dart';
import '../models/put_v1_dispatch_settings_response.dart';

part 'dispatch_api.g.dart';

@RestApi()
abstract class DispatchApi {
  factory DispatchApi(Dio dio, {String? baseUrl}) = _DispatchApi;

  /// Kuryerlar: who is on shift.
  ///
  /// Everyone who may deliver in the caller's store (branch). `online`: on shift in K1; with tracking (K3) also a.
  /// signal in the last minutes, and then `last_seen_s` and `position` (`lat`, `lng`, `age_s`) are filled.
  /// `needs_reassign`: blocked or signed out with a delivery on the way. Permission: orders.assign_courier.
  @GET('/v1/dispatch/couriers/live')
  Future<GetV1DispatchCouriersLiveResponse> dispatchCourierLive();

  /// Smenani yopish: end a courier's shift.
  ///
  /// No body; `end_reason` becomes forced; what was not picked up goes to the next courier or back to the store.
  /// Already ended: the same answer. 409 `active_deliveries` while a delivery.
  /// of the courier is on the way (`deliveries[]`): hand it to somebody else or resolve it first. 404 `not_found`:.
  /// not a courier of the caller's store. Permission: orders.assign_courier.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/couriers/{id}/shift/end')
  Future<PostV1DispatchCouriersIdShiftEndResponse> dispatchCourierEndShift({
    @Path('id') required String id,
    @Header('Idempotency-Key') required String idempotencyKey,
  });

  /// Yetkazishlar: the store's deliveries.
  ///
  /// Left without `state`: every delivery that is not final (released ones included: they wait for a courier).
  /// `held=1`: those whose goods a courier still holds. `order_uuid`: the delivery of that order, final or not (at most.
  /// one; an empty list when it has none, or the order is another store's or branch's). `handover` while a hand-over on the way is not confirmed: the.
  /// former courier, who holds the food (`role` from). Newest first, 50 a page. Permission: orders.assign_courier.
  ///
  /// [state] - One state; left out: every delivery that is not final.
  ///
  /// [branchId] - A branch of the store (a branch-bound caller: their own only).
  ///
  /// [held] - 1: only the deliveries whose goods a courier still holds (5.4).
  ///
  /// [orderUuid] - The delivery of one order, final or not: at most one row.
  ///
  /// [cursor] - next_cursor of the previous page.
  @GET('/v1/dispatch/deliveries')
  Future<GetV1DispatchDeliveriesResponse> dispatchDeliveryIndex({
    @Query('state') DeliveryState? state,
    @Query('branch_id') int? branchId,
    @Query('held') bool? held,
    @Query('order_uuid') String? orderUuid,
    @Query('cursor') String? cursor,
  });

  /// Kodsiz topshirish: hand over without the code.
  ///
  /// Marks the order delivered although the customer's code was not given (lost, locked after five wrong tries):.
  /// `reason` is kept in the audit log. 409 `final_state`. Permission: orders.assign_courier.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/deliveries/{uuid}/override-confirm')
  Future<PostV1DispatchDeliveriesUuidOverrideConfirmResponse>
  dispatchDeliveryOverrideConfirm({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchOverrideConfirmRequest body,
  });

  /// Olib ketdi: mark picked up for the courier.
  ///
  /// The order goes on the way as if the courier had pressed it. 409 `invalid_state`: nobody has it, or it left already. 409 `not_ready`: the store asks for a finished.
  /// kitchen first. 409 `cash_limit` (`due`, `assign_first`): K2; `override_limit: true` passes it for a holder of.
  /// courier_cash.manage (wave K1: there is no limit, `override_limit` is ignored). Permission: orders.assign_courier.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/deliveries/{uuid}/pickup')
  Future<PostV1DispatchDeliveriesUuidPickupResponse> dispatchDeliveryPickup({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() DispatchPickupRequest? body,
  });

  /// Boshqa kuryerga berish: reassign.
  ///
  /// Hands the delivery to `courier_id`. Before the pickup it is a new offer (or assignment) to them; on the way.
  /// (picked up, at the customer, failed) it is a hand-over: `flags.handover_pending` until the new courier confirms.
  /// 422 `courier_unavailable`: not assignable staff of the store or branch, blocked, at the store's max_active, or.
  /// a courier who declined this order. 409 `final_state`, `version_conflict`. Permission: orders.assign_courier.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/deliveries/{uuid}/reassign')
  Future<PostV1DispatchDeliveriesUuidReassignResponse>
  dispatchDeliveryReassign({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchReassignRequest body,
  });

  /// Kuryerni bo'shatish: release.
  ///
  /// Takes the order off its courier before the pickup; it waits for a new one (`released`). 409 `already_picked_up`:.
  /// reassign instead. 409 `final_state`. Released already: the same answer. Permission: orders.assign_courier.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/deliveries/{uuid}/release')
  Future<PostV1DispatchDeliveriesUuidReleaseResponse> dispatchDeliveryRelease({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() DispatchReleaseRequest? body,
  });

  /// Yetkazib bo'lmadi: decide about a failed delivery.
  ///
  /// `decision` retry: the courier goes again (back to picked_up); needs orders.assign_courier. cancel: the order.
  /// is cancelled with `cancel_reason` (left out: the one that matches the fail reason) and the food comes back.
  /// (`flags.return_pending`); needs orders.cancel. The route lets a holder of either in; the decision's own.
  /// permission is checked next (403 without). 409 `not_failed`. 409 `already_returned` for retry once the food is.
  /// back at the store (`times.returned_at`): the order is on its way and cannot go back to waiting for a pickup, so.
  /// the staff cancel it and, when the customer still wants it, make a new order.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/deliveries/{uuid}/resolve-failure')
  Future<PostV1DispatchDeliveriesUuidResolveFailureResponse>
  dispatchDeliveryResolveFailure({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchResolveFailureRequest body,
  });

  /// Ovqat qaytdi: the food came back.
  ///
  /// After a failure or a cancellation on the way. `result` received: the store has the food.
  /// (`times.returned_at`, `flags.return_pending` cleared). lost: it did not come back; needs courier_cash.manage.
  /// and a `note` (K2; in wave K1 `lost` is always 422 `decision_not_allowed`). 409 `invalid_state`: nothing to.
  /// bring back. Permission: orders.assign_courier.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/deliveries/{uuid}/returned')
  Future<PostV1DispatchDeliveriesUuidReturnedResponse>
  dispatchDeliveryReturned({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchReturnedRequest body,
  });

  /// Muammolar: sync issues.
  ///
  /// The open ones, oldest first (`resolved=1`: the resolved, newest first), 50 a page. `type`: the action that raised.
  /// it; `reason`: too_old, not_assigned, order_canceled, unpaid_online, code_mismatch; `decisions`: what may be.
  /// decided about this one. Permission: orders.cancel.
  ///
  /// [resolved] - 0 (default): open issues; 1: resolved ones, newest first.
  ///
  /// [cursor] - next_cursor of the previous page.
  @GET('/v1/dispatch/issues')
  Future<GetV1DispatchIssuesResponse> dispatchIssueIndex({
    @Query('resolved') bool? resolved,
    @Query('cursor') String? cursor,
  });

  /// Muammoni hal qilish: resolve an issue.
  ///
  /// `decision` must be one of the issue's `decisions` (422 `decision_not_allowed` with them). mark_delivered.
  /// delivers the order (an ordinary move, with everything that follows); dismiss only closes the issue; cash_kept.
  /// and cash_returned say what became of the cash of a cancelled order. 409 `already_resolved`; 404 `not_found`.
  /// Permission: orders.cancel.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/issues/{uuid}/resolve')
  Future<PostV1DispatchIssuesUuidResolveResponse> dispatchIssueResolve({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchIssueResolveRequest body,
  });

  /// Sozlamalar: the courier settings.
  ///
  /// A store that never saved them reads the defaults. Permission: staff.manage.
  @GET('/v1/dispatch/settings')
  Future<GetV1DispatchSettingsResponse> dispatchSettingsShow();

  /// Sozlamalarni o'zgartirish: change the courier settings.
  ///
  /// Any subset of the fields; the answer is the whole object. A change applies to deliveries assigned after it.
  /// (a delivery keeps the confirmation and pay mode it was picked up with). Audited. Permission: staff.manage.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @PUT('/v1/dispatch/settings')
  Future<PutV1DispatchSettingsResponse> dispatchSettingsUpdate({
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() DispatchSettingsRequest? body,
  });
}
