// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/courier_decline_request.dart';
import '../models/courier_locations_request.dart';
import '../models/courier_shift_start_request.dart';
import '../models/courier_sync_request.dart';
import '../models/delivery_scope.dart';
import '../models/get_v1_courier_cash_response.dart';
import '../models/get_v1_courier_deliveries_response.dart';
import '../models/get_v1_courier_deliveries_uuid_response.dart';
import '../models/get_v1_courier_earnings_response.dart';
import '../models/get_v1_courier_me_response.dart';
import '../models/post_v1_courier_deliveries_uuid_accept_response.dart';
import '../models/post_v1_courier_deliveries_uuid_decline_response.dart';
import '../models/post_v1_courier_locations_response.dart';
import '../models/post_v1_courier_shift_end_response.dart';
import '../models/post_v1_courier_shift_start_response.dart';
import '../models/post_v1_courier_sync_response.dart';

part 'courier_app_api.g.dart';

@RestApi()
abstract class CourierAppApi {
  factory CourierAppApi(Dio dio, {String? baseUrl}) = _CourierAppApi;

  /// Pulim: the courier's cash account.
  ///
  /// What the caller owes the store (`balance`; below zero the store owes them), the cash worth of the food they carry.
  /// (`held`), their `limit`, what the store may give back now (`max_payout`), and the account's lines, newest first,.
  /// 50 a page (`cursor` from `next_cursor`). Read live: refresh it on `courier.cash_changed`.
  ///
  /// [cursor] - next_cursor of the previous page.
  @GET('/v1/courier/cash')
  Future<GetV1CourierCashResponse> courierCashCash({
    @Query('cursor') String? cursor,
  });

  /// Yetkazishlar: the courier's deliveries.
  ///
  /// `scope=active` (default): every delivery of the caller that is neither final nor released, and the cancelled ones.
  /// whose food is still out (`flags.return_pending`: bring it back; it leaves the list when the food is back), in the.
  /// order they are to be done (`sequence`), with `rev` (the caller's revision; `next_cursor` is null). A delivery.
  /// given to another courier on the way stays in the former courier's list too (`handover.role` to) until the new one.
  /// confirms. Conditional: send the last ETag in If-None-Match.
  ///
  /// `scope=history`: final deliveries by the day they ended (`times.ended_at`), newest first, days `from`..`to` of the.
  /// store's time zone (left out: the last 30; 90 at most), 50 a page (`cursor` from `next_cursor`); `customer` and.
  /// `dropoff` are null there and `rev` is null.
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
  @GET('/v1/courier/deliveries')
  Future<GetV1CourierDeliveriesResponse> courierDeliveryIndex({
    @Query('scope') DeliveryScope? scope,
    @Query('from') DateTime? from,
    @Query('to') DateTime? to,
    @Query('cursor') String? cursor,
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// Yetkazish: one delivery.
  ///
  /// The delivery as it is now. An offer shows the branch, the address and the money, never the customer (`customer` is.
  /// null until it is accepted). Once cancelled `customer` and `dropoff` are both null; once delivered, from two hours.
  /// after `times.ended_at`. `fail`: only while failed (`can_return_at`: when the food may be brought back), and kept.
  /// when it is cancelled after that. `flags.return_pending`: the order was cancelled while the food is with the courier.
  /// (bring it back).
  ///
  /// `flags.handover_pending`: reassigned on the way; the new courier confirms with a picked_up op. Until then.
  /// `handover` names the other courier: `role` from (the caller is the new one: take the food from them) or to (the.
  /// caller is the former one: hand it to them; `customer` and `dropoff` are null).
  @GET('/v1/courier/deliveries/{uuid}')
  Future<GetV1CourierDeliveriesUuidResponse> courierDeliveryShow({
    @Path('uuid') required String uuid,
  });

  /// Qabul qilish: accept an offer.
  ///
  /// No body. offered → accepted; already accepted by the caller: the same answer. Only `state` and `version` come.
  /// back (the stored answer of the Idempotency-Key holds no personal data): read the delivery again. 409.
  /// `offer_expired`: the offer ran out; 409 `not_assigned`: the order is no longer the caller's.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/courier/deliveries/{uuid}/accept')
  Future<PostV1CourierDeliveriesUuidAcceptResponse> courierDeliveryAccept({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
  });

  /// Rad etish: decline an offer or an accepted order.
  ///
  /// Before the pickup only. An order that was offered automatically goes on to the next courier; one that staff gave.
  /// to the caller by hand goes back to the store. It is never offered to the caller again. `note` is required with.
  /// reason other. `data` is an empty object. 403 `decline_disabled`: the store switched declining off; 409.
  /// `already_picked_up`; 409 `not_assigned`.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/courier/deliveries/{uuid}/decline')
  Future<PostV1CourierDeliveriesUuidDeclineResponse> courierDeliveryDecline({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required CourierDeclineRequest body,
  });

  /// Daromadim: the courier's earnings.
  ///
  /// What the caller earned with the deliveries of the days `from`..`to` of the store's time zone (left out: the last 30;.
  /// 90 at most: 422), how many they were and the cash they collected, and the same by day (the days with a delivery,.
  /// oldest first).
  ///
  /// [from] - The first day (YYYY-MM-DD, the store's time zone). Left out: 30 days up to `to`.
  ///
  /// [to] - The last day, included; at most 90 days after `from`. Left out: today.
  @GET('/v1/courier/earnings')
  Future<GetV1CourierEarningsResponse> courierCashEarnings({
    @Query('from') DateTime? from,
    @Query('to') DateTime? to,
  });

  /// Joylashuv: the phone's points and its signal.
  ///
  /// Not the session: `Authorization: Bearer <ingest.token>` of GET /courier/me or POST /courier/shift/start, good for.
  /// this route alone and for as long as the shift is open on that phone. The body may be packed (`Content-Encoding:.
  /// gzip`), at most 16 KB either way. No Idempotency-Key: a batch sent twice does no harm.
  ///
  /// Only the newest good point is kept, for three minutes; there is no history. Left out without a word (they are not in `accepted`): a.
  /// point older than `gps.max_age_s`, rougher than 100 m, one that would need more than 150 km/h, a mock one. Every batch, an.
  /// empty one too, is the phone's signal. The answer sets the pace: `upload_s` and `sample_s` from now on (longer when.
  /// the server is busy); a `rev` other than the last one: read the deliveries again (null: nothing known); `shift: ended`: stop, as after a 401.
  ///
  /// 401 `ingest_invalid`: the shift ended, moved to another phone, or tracking was switched off: stop and forget the.
  /// token; GET /courier/me says what now. 413 and 422: drop the batch. 429 and 503 (nginx's own too: `error` instead of `data.reason`): keep.
  /// the points and send them with the next batch at the usual pace.
  @POST('/v1/courier/locations')
  Future<PostV1CourierLocationsResponse> courierLocationStore({
    @Body() required CourierLocationsRequest body,
  });

  /// Men: the courier, their shift and the store's settings.
  ///
  /// What the app reads first and after every reconnect. `shift`: the open shift or null; `this_device: false`: it is.
  /// open on another phone (or on this one before a reinstall): this one works after a takeover.
  /// (POST /courier/shift/start with `takeover: true`). `settings`: what the app.
  /// needs of the store's courier settings (`decline_reasons` and `fail_reasons` are codes; the app holds the texts).
  /// `cash`: what the courier owes the store (`balance`, below zero: the store owes them), the cash worth of the food they carry.
  /// (`held`) and their limit; null while the server keeps no courier's cash. `ingest` (the token of.
  /// POST /courier/locations) and `gps` (how often to look and to send) are null while the store's couriers are not tracked, and `ingest` off shift: the app then tracks nothing. `release`: `state` ok | update_available |.
  /// update_required with the latest version and its download address. `rev`: the caller's revision (the same one.
  /// GET /courier/deliveries carries). Conditional: send the last ETag in If-None-Match. `server_time`: when this.
  /// answer was made; a 304 brings none and the app keeps the last one, so the clock skew is worked out of the answer.
  /// of POST /courier/sync, which is never conditional.
  ///
  /// 426 `app_outdated` (`current`, `minimum`, `url`, `courier`: whose token it is) when the app is below the minimum version: only here, on.
  /// sign-in and on POST /courier/shift/start, never on sync or the lists.
  ///
  /// [ifNoneMatch] - Optional: the ETag of the last 200 answer. While nothing it depends on has changed the answer is 304 with no body: keep the last body and the time it was received.
  @GET('/v1/courier/me')
  Future<GetV1CourierMeResponse> courierMe({
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// Smenani tugatish: end the shift.
  ///
  /// No body. Already ended: the same answer. 409 `active_deliveries` while a delivery is on the way (picked up, at.
  /// the customer, or failed and not brought back): `deliveries[]` names them (`uuid`, `order_code`, `state`).
  /// Offers and accepted orders that were not picked up go back to the store. 409 `cash_in_hand` (`balance`): K2,.
  /// only when the store set end_shift_with_cash to block.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/courier/shift/end')
  Future<PostV1CourierShiftEndResponse> courierShiftEnd({
    @Header('Idempotency-Key') required String idempotencyKey,
  });

  /// Smenani boshlash: start the shift.
  ///
  /// Opens the courier's shift on this device (`device_uuid`). Already open on this device: the same answer. Open.
  /// on another device: 409 `shift_on_other_device` with `takeover: true`; sent again with `takeover: true` (a new.
  /// Idempotency-Key) the shift moves here and the other device is signed out of it. `ingest` and `gps`: as in.
  /// GET /courier/me.
  ///
  /// Refusals (ShiftStartRefusal): 422 `notifications_required` (only when the app says `notifications_enabled: false`.
  /// and the store offers deliveries; left out = unknown, not refused); 422 `tracking_required` (only when the app says.
  /// `location_enabled: false`, the store's couriers are tracked and it requires it; from K3-S5 on); 426.
  /// `app_outdated`. A blocked account is a 401 here as on every route.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/courier/shift/start')
  Future<PostV1CourierShiftStartResponse> courierShiftStart({
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required CourierShiftStartRequest body,
  });

  /// Sinxronlash: send delivery actions.
  ///
  /// The only way the app changes a delivery after the accept: picked_up, arrived, delivered, failed, returned, one.
  /// or many, in the order they happened. Always 200 for a well-formed batch from the shift's device; `results[]`.
  /// answers every op in the order sent:.
  ///
  /// - `applied`: done. `duplicate`: already done, by this `op_id` or by another client (the Mini App, staff): reads.
  ///   as done.
  /// - `rejected`: final for this `op_id` (a refused code, code lock or cash limit is decided once more when the op.
  ///   comes back with `offline: true`), with `reason`: not_assigned, order_canceled, not_ready, invalid_state,.
  ///   too_old, cash_limit (`data.due`), confirmation_required, code_invalid (`data.attempts_left`), code_locked,.
  ///   cash_required, wait_required (`data.wait_s`). To try again the app makes a new `op_id`.
  /// - `retry`: a passing failure, nothing stored: send the same `op_id` again. The later ops of that delivery in.
  ///   the batch come back `retry` unapplied; other deliveries go on.
  ///
  /// An `op_id` sent again answers what was stored for it, `data` included. `server_time` is the server's clock.
  /// when it answered: the app works its own skew out of it (there is no clock_skew status).
  ///
  /// `delivery`: the delivery as it is now, or null when it is no longer the caller's (and for `retry`). An op sent.
  /// with `offline: true` is never refused for a wrong or a missing code or for the cash limit: it is applied and marked.
  /// for the staff (`flags.disputed`); online a missing code is `confirmation_required`. No Idempotency-Key: the.
  /// `op_id` is the key. An `op_id` that another courier of the store has used is `not_assigned`: never their stored.
  /// answer.
  ///
  /// The device. `device_uuid` must be the device of the caller's token: 403 `device_invalid` (the app signs in again).
  /// While the caller's shift is open on another device: 403 `device_mismatch` with `takeover: true` (the app offers.
  /// POST /courier/shift/start with `takeover: true` and sends the same batch after it). Either way nothing is applied.
  /// and the app keeps its queue. No open shift is needed: a queue sent after the shift ended, or by a courier who.
  /// works without one, is applied to every delivery that is or was the caller's.
  ///
  /// 422: a malformed batch, nothing is applied. 413 `payload_too_large`: over 64 KB (nginx).
  @POST('/v1/courier/sync')
  Future<PostV1CourierSyncResponse> courierSyncSync({
    @Body() required CourierSyncRequest body,
  });
}
