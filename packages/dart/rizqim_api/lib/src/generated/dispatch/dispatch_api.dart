// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/delivery_state.dart';
import '../models/dispatch_cash_charge_request.dart';
import '../models/dispatch_cash_limit_request.dart';
import '../models/dispatch_cash_non_cash_request.dart';
import '../models/dispatch_cash_payout_request.dart';
import '../models/dispatch_cash_receive_request.dart';
import '../models/dispatch_cash_shortage_request.dart';
import '../models/dispatch_earnings_paid_request.dart';
import '../models/dispatch_earnings_unpaid_request.dart';
import '../models/dispatch_issue_resolve_request.dart';
import '../models/dispatch_override_confirm_request.dart';
import '../models/dispatch_pickup_request.dart';
import '../models/dispatch_reassign_request.dart';
import '../models/dispatch_release_request.dart';
import '../models/dispatch_resolve_failure_request.dart';
import '../models/dispatch_returned_request.dart';
import '../models/dispatch_settings_request.dart';
import '../models/get_v1_dispatch_cash_courier_id_entries_response.dart';
import '../models/get_v1_dispatch_cash_response.dart';
import '../models/get_v1_dispatch_couriers_live_response.dart';
import '../models/get_v1_dispatch_deliveries_response.dart';
import '../models/get_v1_dispatch_earnings_response.dart';
import '../models/get_v1_dispatch_issues_response.dart';
import '../models/get_v1_dispatch_settings_response.dart';
import '../models/post_v1_dispatch_cash_courier_id_charge_response.dart';
import '../models/post_v1_dispatch_cash_courier_id_non_cash_response.dart';
import '../models/post_v1_dispatch_cash_courier_id_payout_response.dart';
import '../models/post_v1_dispatch_cash_courier_id_receive_response.dart';
import '../models/post_v1_dispatch_cash_courier_id_shortage_response.dart';
import '../models/post_v1_dispatch_couriers_id_shift_end_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_override_confirm_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_pickup_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_reassign_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_release_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_resolve_failure_response.dart';
import '../models/post_v1_dispatch_deliveries_uuid_returned_response.dart';
import '../models/post_v1_dispatch_earnings_courier_id_paid_response.dart';
import '../models/post_v1_dispatch_earnings_courier_id_unpaid_response.dart';
import '../models/post_v1_dispatch_issues_uuid_resolve_response.dart';
import '../models/put_v1_dispatch_cash_courier_id_limit_response.dart';
import '../models/put_v1_dispatch_settings_response.dart';

part 'dispatch_api.g.dart';

@RestApi()
abstract class DispatchApi {
  factory DispatchApi(Dio dio, {String? baseUrl}) = _DispatchApi;

  /// Kuryerlar puli: the accounts.
  ///
  /// Everybody who may deliver in the store, and a former or blocked courier (`active: false`) with something still.
  /// open. `max_receivable`: the most that can be received now (the debt, the food carried and `due_orders`);.
  /// `max_payout`: the most that can be given back; `due_orders`: the orders the courier has to pay in for before the.
  /// pickup, with what is still missing for each. Permission: courier_cash.manage.
  @GET('/v1/dispatch/cash')
  Future<GetV1DispatchCashResponse> dispatchCashIndex();

  /// Qarz yozish: charge a courier by hand.
  ///
  /// `amount` more is owed, for a reason somebody answers for: food that nobody's line says was lost, a mistake put right. With.
  /// `order_uuid` it is that order's one correction: 409 `already_charged` when the order has a charge, or a `non-cash`,.
  /// already. A wrong charge is taken back with `shortage`; a second one for the same order goes without `order_uuid`. 409.
  /// `busy`. 404 `not_found`: no such courier of the store, or an order this courier never carried in it. Permission:.
  /// courier_cash.manage.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/cash/{courier_id}/charge')
  Future<PostV1DispatchCashCourierIdChargeResponse> dispatchCashCharge({
    @Path('courier_id') required String courierId,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchCashChargeRequest body,
  });

  /// Kuryer puli tarixi: the lines of an account.
  ///
  /// Newest first, 50 a page (`cursor` from `next_cursor`). Permission: courier_cash.manage.
  ///
  /// [cursor] - next_cursor of the previous page.
  @GET('/v1/dispatch/cash/{courier_id}/entries')
  Future<GetV1DispatchCashCourierIdEntriesResponse> dispatchCashEntries({
    @Path('courier_id') required String courierId,
    @Query('cursor') String? cursor,
  });

  /// Kuryer limiti: set a courier's own limit.
  ///
  /// Counts from the next pickup on; food that is out already stays out. `limit`: the one that holds now (the courier's.
  /// own, or the store's after null). 409 `busy`: the account is in use, nothing was written, try again with the same key.
  /// Permission: staff.manage.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @PUT('/v1/dispatch/cash/{courier_id}/limit')
  Future<PutV1DispatchCashCourierIdLimitResponse> dispatchCashLimit({
    @Path('courier_id') required String courierId,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchCashLimitRequest body,
  });

  /// Mijoz o'tkazma bilan to'lagan: the order's cash was not cash.
  ///
  /// Takes the whole cash of a delivered order off the courier's account, once. 422 `not_collected`: that order's cash is.
  /// not on this account. 409 `already_reversed`, `busy`. 404: no such order of the store. Permission:.
  /// courier_cash.manage.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/cash/{courier_id}/non-cash')
  Future<PostV1DispatchCashCourierIdNonCashResponse> dispatchCashNonCash({
    @Path('courier_id') required String courierId,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchCashNonCashRequest body,
  });

  /// Pulni qaytardim: pay the courier back.
  ///
  /// What the courier paid in for food that came back, or earned from it. 422 `exceeds_credit` (`max`): more than the.
  /// store owes them, or the food they carry is worth. 409 `busy`. Permission: courier_cash.manage.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/cash/{courier_id}/payout')
  Future<PostV1DispatchCashCourierIdPayoutResponse> dispatchCashPayout({
    @Path('courier_id') required String courierId,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchCashPayoutRequest body,
  });

  /// Pulni oldim: receive the courier's cash.
  ///
  /// 422 `exceeds_due` (`max`): more than the courier can owe; `nothing_to_hand_over`: they owe nothing; `self_receive`:.
  /// nobody receives their own cash. 409 `busy`: the account is in use, try again with the same key. Permission:.
  /// courier_cash.manage.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/cash/{courier_id}/receive')
  Future<PostV1DispatchCashCourierIdReceiveResponse> dispatchCashReceive({
    @Path('courier_id') required String courierId,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchCashReceiveRequest body,
  });

  /// Kamomadni yopish: write a debt off.
  ///
  /// The store gives up `amount` of what the courier owes. 422 `exceeds_balance` (`max`). 409 `busy`. Permission:.
  /// courier_cash.manage.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/cash/{courier_id}/shortage')
  Future<PostV1DispatchCashCourierIdShortageResponse> dispatchCashShortage({
    @Path('courier_id') required String courierId,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchCashShortageRequest body,
  });

  /// Kuryerlar: who is on shift.
  ///
  /// Everyone who may deliver in the caller's store (branch). `online`: on shift in K1; with tracking (K3) also a.
  /// signal in the last minutes, and then `last_seen_s` and `position` (`lat`, `lng`, `age_s`) are filled.
  /// `needs_reassign`: blocked or signed out with a delivery on the way. `over_hours`: the shift is past its.
  /// most hours (that number) and open only for the orders in hand. `cash_balance` (K2: what the courier owes the.
  /// store; below zero the store owes them) is there for a holder of courier_cash.manage only. Permission: orders.assign_courier.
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
  /// `held=1`: those whose goods a courier still holds (final ones too: cancelled, or `delivered` with another food of the.
  /// order still out). `order_uuid`: the delivery of that order, final or not (at most.
  /// one; an empty list when it has none, or the order is another store's or branch's). `handover` while a hand-over on the way is not confirmed: the.
  /// former courier, who holds the food (`role` from); of a final delivery, whoever still holds food if it is not its courier. Newest first, 50 a page. Permission: orders.assign_courier.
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
  /// kitchen first. 409 `cash_limit` (K2): the courier pays `due` in first (`courier_id`; `assign_first` is true only on an.
  /// order route that would have chosen the courier itself). `override_limit: true` passes it and needs.
  /// courier_cash.manage (403 without); while the server keeps no courier's cash there is no limit and it is ignored.
  /// 409 `busy`: the courier's account is in use, try again. Permission: orders.assign_courier.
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
  /// Once the staff have said what became of the food (`returned`: received or lost), the next food is taken from the store,.
  /// by the same courier too: `picked_up` with `flags.handover_pending` and no `handover`, and the limit is asked at that pickup.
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
  /// (403 without) and a `note`; its worth in cash goes to the courier's account (422 `decision_not_allowed` while the.
  /// server keeps no courier's cash). 409 `invalid_state`: nothing to bring back. 409 `busy`: the courier's account is in.
  /// use, try again. Permission: orders.assign_courier.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/deliveries/{uuid}/returned')
  Future<PostV1DispatchDeliveriesUuidReturnedResponse>
  dispatchDeliveryReturned({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchReturnedRequest body,
  });

  /// Kuryerlar haqi: what each courier earned.
  ///
  /// For the days `from`..`to` of the store's time zone (left out: the last 30; 90 at most: 422): the store's couriers, with nothing earned.
  /// too, whoever else delivered or earned something then, and whoever has anything not paid from any day; former couriers too.
  /// (`active: false`). `total`: the very sum the courier reads.
  /// (GET /courier/earnings) = `in_cash_account` (delivery fees the courier keeps, settled in their cash account) + `paid`.
  /// + `unpaid`. `unpaid_all`: not paid, of any day. `payments`: the "paid" marks of these days, each of which can be undone.
  /// (POST /dispatch/earnings/{courier_id}/unpaid). `without_pay`: how many of `deliveries` brought no pay; `app_off`: how many more were.
  /// delivered while the store had no courier app, where no pay is written. `pay_mode`: what the store pays by now. Permission: courier_cash.manage.
  ///
  /// [from] - The first day (YYYY-MM-DD, the store's time zone). Left out: 30 days up to `to`.
  ///
  /// [to] - The last day, included; at most 90 days after `from`. Left out: today.
  @GET('/v1/dispatch/earnings')
  Future<GetV1DispatchEarningsResponse> dispatchEarningsIndex({
    @Query('from') DateTime? from,
    @Query('to') DateTime? to,
  });

  /// Haq to'landi: mark the days' earnings paid.
  ///
  /// Says that the store has paid them; no money moves and no till is asked. `amount` is the days' `unpaid` as it was seen: 409.
  /// `earnings_changed` (`unpaid`: what it is now) when it is another sum by now, 409 `already_paid` when nothing is left. An.
  /// earning is paid once, whatever is sent. 422 `self_pay`: nobody marks their own. 404 `not_found`: nobody who ever earned here.
  /// Permission: courier_cash.manage.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/earnings/{courier_id}/paid')
  Future<PostV1DispatchEarningsCourierIdPaidResponse> dispatchEarningsPaid({
    @Path('courier_id') required String courierId,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchEarningsPaidRequest body,
  });

  /// Belgini bekor qilish: a "paid" mark put by mistake.
  ///
  /// Takes one mark off (`paid_at` and `amount` of one of the courier's `payments`): what it named is owed again and can be marked.
  /// paid once more. No money moves and no till shift changes, open or closed: cash that came back goes into the open shift as a.
  /// `cash_in`. 409 `not_paid`: the mark is gone already; 409 `earnings_changed` (`paid`: what it is) when the sum is another one.
  /// 422 `self_pay`: nobody undoes their own. 404 `not_found`: nobody who ever earned here. Audited with the reason. Permission:.
  /// courier_cash.manage.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/dispatch/earnings/{courier_id}/unpaid')
  Future<PostV1DispatchEarningsCourierIdUnpaidResponse> dispatchEarningsUnpaid({
    @Path('courier_id') required String courierId,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required DispatchEarningsUnpaidRequest body,
  });

  /// Muammolar: sync issues.
  ///
  /// The open ones, oldest first (`resolved=1`: the resolved, newest first), 50 a page. `type`: the action that raised.
  /// it; `reason`: too_old, not_assigned, order_canceled, unpaid_online, code_mismatch, and of the couriers' cash (K2).
  /// over_limit, cash_unsettled, lost_then_delivered (more may come); `decisions`: what may be.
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
  /// delivers the order (an ordinary move, with everything that follows); dismiss only closes the issue; cash_kept (the.
  /// courier has it for the store), cash_returned (to the customer) and cash_settled (with the store, outside the system).
  /// say what became of the cash, and need courier_cash.manage once the server keeps the couriers' cash (403 without).
  /// `lost_then_delivered`: booked as the lost food, found. dismiss: so it was; cash_kept and cash_returned: it was another.
  /// food, and the loss is owed again.
  /// 409 `already_resolved`, `busy`; 404 `not_found`. Permission: orders.cancel.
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
  /// A store that never saved them reads the defaults. `courier_gps` is there, and true, only while the couriers of the store.
  /// are tracked (read only): `tracking_required` and `track_idle` change nothing in any other store. Permission: staff.manage.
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
