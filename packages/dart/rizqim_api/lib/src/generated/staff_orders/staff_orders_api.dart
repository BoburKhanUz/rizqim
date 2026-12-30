// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_staff_orders_response.dart';
import '../models/get_v1_staff_orders_uuid_response.dart';
import '../models/post_v1_staff_orders_uuid_cash_refunded_response.dart';
import '../models/post_v1_staff_orders_uuid_status_response.dart';
import '../models/scope.dart';
import '../models/type4.dart';
import '../models/v1_staff_orders_uuid_status_request_body.dart';

part 'staff_orders_api.g.dart';

@RestApi()
abstract class StaffOrdersApi {
  factory StaffOrdersApi(Dio dio, {String? baseUrl}) = _StaffOrdersApi;

  /// Branch orders for staff (board).
  ///
  /// The orders of the caller's branches, newest first, keyset-paginated: send `meta.next_cursor` back as `cursor`.
  /// (with the same filters) until it is null. Filters: `branch_id` (one branch; another branch the caller does not.
  /// work in is 403, another store's 404), `scope` (`active`: still in progress, `history`: delivered, cancelled,.
  /// rejected, refunded), `status` (comma-separated), `type`, `channel`, `date` or `from`/`to` (days in the store's.
  /// time zone, at most 93 days), `q` (the start of the order number, with or without `ORD-`; the order with exactly.
  /// this number opens the first page, whatever its age). Needs orders.view (owner, manager, cashier, waiter, cook).
  /// Contact details and the address only for orders.manage. P2-30: `waiting_seconds` as on the kitchen tickets (from.
  /// acceptance, or creation, to now or to when it became ready).
  ///
  /// [branchId] - One branch of the store; omit for every branch the caller works in.
  ///
  /// [scope] - `active` (in progress) or `history` (finished).
  ///
  /// [status] - Comma-separated order statuses, e.g. `new,accepted`.
  ///
  /// [type] - delivery, pickup or dine_in.
  ///
  /// [channel] - telegram, mobile, pos_hall, pos_takeaway or aggregator.
  ///
  /// [date] - One day (Y-m-d, store time zone); same as from=to=date.
  ///
  /// [from] - First day (Y-m-d, store time zone), inclusive.
  ///
  /// [to] - Last day (Y-m-d, store time zone), inclusive.
  ///
  /// [q] - Start of the order number (short code) as people read it, in any case, 1-20 characters: `ORD-AB12CD`, `ordab12`, `ab12` and `#ORD-AB12CD` all find ORD-AB12CD.
  ///
  /// [perPage] - Page size, 1-100 (larger values are capped).
  ///
  /// [cursor] - `meta.next_cursor` of the previous page.
  ///
  /// [ifNoneMatch] - Optional: the ETag of the last 200 answer. While nothing it depends on has changed the answer is 304 with no body: keep the last body and the time it was received.
  @GET('/v1/staff/orders')
  Future<GetV1StaffOrdersResponse> staffOrderIndex({
    @Query('per_page') int? perPage = 30,
    @Query('branch_id') int? branchId,
    @Query('scope') Scope? scope,
    @Query('status') String? status,
    @Query('type') Type4? type,
    @Query('channel') String? channel,
    @Query('date') String? date,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('q') String? q,
    @Query('cursor') String? cursor,
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// One order for staff (detail).
  ///
  /// Items with modifiers, weights and kitchen state, notes, every timestamp and the status history. 404 for an order.
  /// of another store or of a branch the caller does not work in. Owner decision 4: `refund_by` is `store_own_account`.
  /// once a refund of money paid into the store's own provider account was recorded (the store gives it back from its.
  /// own cabinet: RIZQIM holds none of it), `store_cash` for the cash of its till (L wave; `refund_due`: how much is.
  /// still to be given back, `can_mark_cash_refunded`: this person may record it here), else null; `refund_returned` whether that refund is done (the provider's.
  /// cancel arrived, or a RIZQIM team member recorded the store's refund: show "refunded", never "refund it" again),.
  /// null when there is no such refund. `till_refund_due`: money a till took for the order (an online pickup paid at the till,.
  /// cancelled since) goes back at the till, on its bill: what is left of it ("0.00": all of it went back); null: no such.
  /// money. Phase 8: `accepted_by`: the member of the store's staff who accepted the order.
  /// (null: nobody yet, or not one of them), and `next_statuses`: what this person may set now (draw a button.
  /// for each; empty: none) with POST /staff/orders/{uuid}/status, `courier_assigned` with POST.
  /// /orders/{uuid}/assign-courier; both only in a store with the partner app.
  ///
  /// [ifNoneMatch] - Optional: the ETag of the last 200 answer. While nothing it depends on has changed the answer is 304 with no body: keep the last body and the time it was received.
  @GET('/v1/staff/orders/{uuid}')
  Future<GetV1StaffOrdersUuidResponse> staffOrderShow({
    @Path('uuid') required String uuid,
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// The cash was given back (a store without a till).
  ///
  /// L wave: records that the store handed the customer the cash of this marketplace order (`refund_by: store_cash`,.
  /// `refund_due` above zero; shown when `can_mark_cash_refunded`), once and for the whole sum; the customer is told. A.
  /// branch with a till pays from its open shift instead (POST /pos/order-refunds/{uuid}/pay): 409 `use_till`. 409.
  /// `already_returned`, `nothing_to_return`, `till_money` (a till took it: it goes back on its bill). Needs pos.refund; not for a staff PIN session. Answers the order's detail.
  @POST('/v1/staff/orders/{uuid}/cash-refunded')
  Future<PostV1StaffOrdersUuidCashRefundedResponse> staffOrderCashRefunded({
    @Path('uuid') required String uuid,
  });

  /// Change an order's status (staff).
  ///
  /// By permission (docs/AUTH.md §6): orders.manage (owner, manager, cashier, waiter) accepts, starts, marks ready and.
  /// hands over (pickup, hall: delivered); a cook (kitchen.manage) only starts cooking (accepted → preparing) and marks.
  /// ready (preparing → ready); cancelling or rejecting needs orders.cancel and a `reason`. The order's state machine.
  /// decides what can follow what (422 otherwise). Couriers are assigned with POST /orders/{uuid}/assign-courier.
  /// Marking an order ready marks all its lines ready in the kitchen. The same status again answers 200 unchanged.
  /// P2-30: `on_the_way` (the assigned courier picked the order up: courier_assigned → on_the_way) with.
  /// orders.assign_courier; an order without an assigned courier is a 422 (assign one first).
  /// Delivery stage 1, in a store with `self_delivery`: `on_the_way` of a `ready` delivery order without a courier with.
  /// orders.manage: whoever asks carries it (they become its `courier`) and marks it `delivered` too. Draw it by.
  /// `can_send_out` (no such key without the flag). Somebody else has taken it: the unchanged 200, whose message names.
  /// them; a courier was assigned meanwhile: 409 `stale`, whose message names the courier.
  /// A POS order (pos_hall, pos_takeaway) is only moved through the kitchen here (accepted, preparing, ready): it ends.
  /// at the till (POST /pos/orders/{uuid}/close or /cancel), so `delivered`, `canceled`, `rejected` and `on_the_way`.
  /// are a 422 with `data.reason` `pos_order`.
  /// An online order nobody has paid yet (`awaits_payment`) cannot be accepted: 422 with `data.reason` `awaiting_payment`.
  /// Phase 8: `expect_status` (optional): the status the person saw when they decided. The order has another one by.
  /// now: 409 with `data.reason` `stale` and the `status` it has, nothing changed. The status it already has asked for.
  /// again is still the unchanged 200. Left out: nothing is compared.
  /// `refund` and `paid_amount` (optional, only read when cancelling or rejecting): the two fields of the cancel preview.
  /// the person was shown. Other money by now (a payment landed): 409 `stale` with the new preview in `data.preview`,.
  /// nothing changed: show it and let the person decide again. Left out: not compared.
  @POST('/v1/staff/orders/{uuid}/status')
  Future<PostV1StaffOrdersUuidStatusResponse> staffOrderUpdateStatus({
    @Path('uuid') required String uuid,
    @Body() required V1StaffOrdersUuidStatusRequestBody body,
  });
}
