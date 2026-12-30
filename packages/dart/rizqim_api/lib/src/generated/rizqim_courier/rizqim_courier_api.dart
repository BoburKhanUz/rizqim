// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/courier_decline_request.dart';
import '../models/courier_shift_start_request.dart';
import '../models/courier_sync_request.dart';
import '../models/delivery_scope.dart';
import '../models/get_v1_fleet_courier_deliveries_response.dart';
import '../models/get_v1_fleet_courier_deliveries_uuid_response.dart';
import '../models/get_v1_fleet_courier_earnings_response.dart';
import '../models/get_v1_fleet_courier_me_response.dart';
import '../models/post_v1_fleet_courier_deliveries_uuid_accept_response.dart';
import '../models/post_v1_fleet_courier_deliveries_uuid_decline_response.dart';
import '../models/post_v1_fleet_courier_shift_end_response.dart';
import '../models/post_v1_fleet_courier_shift_start_response.dart';
import '../models/post_v1_fleet_courier_sync_response.dart';

part 'rizqim_courier_api.g.dart';

@RestApi()
abstract class RizqimCourierApi {
  factory RizqimCourierApi(Dio dio, {String? baseUrl}) = _RizqimCourierApi;

  /// Yetkazishlar: the courier's deliveries.
  ///
  /// As GET /courier/deliveries (`scope`, `from`, `to`, `cursor`). The days of the history are Tashkent's.
  ///
  /// [scope] - active (default) or history.
  /// | |.
  /// |---|.
  /// | `active` <br/> Everything that is neither final nor released, and the cancelled ones whose food is still out (the default) |.
  /// | `history` <br/> Final deliveries by the day they ended, newest first, without the customer and the address |.
  ///
  /// [from] - History only: the first day (YYYY-MM-DD, the store's time zone). Left out: 30 days up to `to`.
  ///
  /// [to] - History only: the last day, included; at most 90 days after `from`. Left out: today.
  ///
  /// [cursor] - History only: next_cursor of the previous page.
  ///
  /// [ifNoneMatch] - Optional: the ETag of the last 200 answer. While nothing it depends on has changed the answer is 304 with no body: keep the last body and the time it was received.
  @GET('/v1/fleet/courier/deliveries')
  Future<GetV1FleetCourierDeliveriesResponse> fleetDeliveryIndex({
    @Query('scope') DeliveryScope? scope,
    @Query('from') DateTime? from,
    @Query('to') DateTime? to,
    @Query('cursor') String? cursor,
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// Yetkazish: one delivery, as GET /courier/deliveries/{uuid}
  @GET('/v1/fleet/courier/deliveries/{uuid}')
  Future<GetV1FleetCourierDeliveriesUuidResponse> fleetDeliveryShow({
    @Path('uuid') required String uuid,
  });

  /// Qabul qilish: accept an offer, as POST /courier/deliveries/{uuid}/accept.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/fleet/courier/deliveries/{uuid}/accept')
  Future<PostV1FleetCourierDeliveriesUuidAcceptResponse> fleetDeliveryAccept({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
  });

  /// Rad etish: decline an offer or an accepted order before the pickup, as POST /courier/deliveries/{uuid}/decline.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/fleet/courier/deliveries/{uuid}/decline')
  Future<PostV1FleetCourierDeliveriesUuidDeclineResponse> fleetDeliveryDecline({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required CourierDeclineRequest body,
  });

  /// Daromadim: what the courier earned.
  ///
  /// The shape of GET /courier/earnings, of all stores together: the days `from`..`to` in Tashkent (left out: the last 30; 90 at.
  /// most: 422), `total` and `days[].amount` with the trips that ended without a hand-over, `deliveries` without them. A day.
  /// is here when something was earned on it. `cash_collected` is always "0.00". Besides: `paid` and `unpaid`, what of `total` RIZQIM.
  /// has transferred to the courier and what it has not yet (it pays once a week).
  ///
  /// [from] - The first day (YYYY-MM-DD, the store's time zone). Left out: 30 days up to `to`.
  ///
  /// [to] - The last day, included; at most 90 days after `from`. Left out: today.
  @GET('/v1/fleet/courier/earnings')
  Future<GetV1FleetCourierEarningsResponse> fleetCourierEarnings({
    @Query('from') DateTime? from,
    @Query('to') DateTime? to,
  });

  /// Men: the courier, their shift and RIZQIM's settings.
  ///
  /// GET /courier/me for a courier without a store: `courier.store` and `courier.branch` are null, `courier.kind` is `fleet`.
  /// and `courier.state` new | approved. `ingest`, `gps` and `cash` are null: they are not tracked and never take cash. Conditional:.
  /// send the last ETag in If-None-Match.
  ///
  /// [ifNoneMatch] - Optional: the ETag of the last 200 answer. While nothing it depends on has changed the answer is 304 with no body: keep the last body and the time it was received.
  @GET('/v1/fleet/courier/me')
  Future<GetV1FleetCourierMeResponse> fleetCourierMe({
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// Smenani tugatish: end the shift.
  ///
  /// As POST /courier/shift/end: what was not picked up goes back to its store; 409 `active_deliveries` while food is with the.
  /// courier.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/fleet/courier/shift/end')
  Future<PostV1FleetCourierShiftEndResponse> fleetCourierShiftEnd({
    @Header('Idempotency-Key') required String idempotencyKey,
  });

  /// Smenani boshlash: start the shift.
  ///
  /// As POST /courier/shift/start. Refused besides: 409 `store_shift_open`: the same person's shift at a store is open (their.
  /// other account).
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/fleet/courier/shift/start')
  Future<PostV1FleetCourierShiftStartResponse> fleetCourierShiftStart({
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required CourierShiftStartRequest body,
  });

  /// Sinxronlash: send delivery actions.
  ///
  /// As POST /courier/sync: picked_up, arrived, delivered (with `code` where the delivery's `confirmation` asks), failed,.
  /// returned, of one or many stores in one batch. An op of a delivery that never was the caller's is `not_assigned`.
  @POST('/v1/fleet/courier/sync')
  Future<PostV1FleetCourierSyncResponse> fleetDeliverySync({
    @Body() required CourierSyncRequest body,
  });
}
