// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/alert_device_request.dart';
import '../models/alert_receipts_request.dart';
import '../models/branch_pause_request.dart';
import '../models/confirm_sms_phone_request.dart';
import '../models/delete_v1_owner_branches_id_pause_response.dart';
import '../models/delete_v1_partner_alert_settings_sms_phones_n_response.dart';
import '../models/get_v1_me_order_alert_subscriptions_response.dart';
import '../models/get_v1_partner_alert_settings_response.dart';
import '../models/get_v1_partner_today_response.dart';
import '../models/get_v1_staff_alerts_response.dart';
import '../models/get_v1_staff_app_bootstrap_response.dart';
import '../models/get_v1_staff_orders_uuid_cancel_preview_response.dart';
import '../models/order_alert_away_request.dart';
import '../models/order_alert_subscriptions_request.dart';
import '../models/post_v1_owner_branches_id_pause_response.dart';
import '../models/post_v1_partner_alert_settings_sms_phones_confirm_response.dart';
import '../models/post_v1_partner_alert_settings_sms_phones_response.dart';
import '../models/post_v1_pos_order_alerts_order_uuid_ack_response.dart';
import '../models/post_v1_staff_alerts_id_ack_response.dart';
import '../models/post_v1_staff_alerts_id_mute_response.dart';
import '../models/post_v1_staff_alerts_receipts_response.dart';
import '../models/post_v1_staff_alerts_test_confirm_response.dart';
import '../models/post_v1_staff_alerts_test_response.dart';
import '../models/put_v1_me_order_alert_away_response.dart';
import '../models/put_v1_me_order_alert_subscriptions_response.dart';
import '../models/put_v1_partner_alert_settings_response.dart';
import '../models/sms_phone_request.dart';
import '../models/status7.dart';
import '../models/update_alert_settings_request.dart';

part 'partner_app_api.g.dart';

@RestApi()
abstract class PartnerAppApi {
  factory PartnerAppApi(Dio dio, {String? baseUrl}) = _PartnerAppApi;

  /// Ishda emasman: no alarms on the caller's phones until a moment.
  ///
  /// `minutes` from now by the server's clock, or `until` a moment; exactly one of the two, at most seven days.
  /// `until` null: back at work. 409 `last_listener`: in the branches of `branches` nobody else would be left who hears.
  /// the alarm (close the branch or hand it over first); nothing changes.
  @PUT('/v1/me/order-alert-away')
  Future<PutV1MeOrderAlertAwayResponse> myOrderAlertAway({
    @Body() OrderAlertAwayRequest? body,
  });

  /// Obuna: whose alarms the caller gets.
  ///
  /// Only what the caller changed; a branch that is not here follows the row with `branch_id` null, and that one, when.
  /// it is not here or its `mode` is null, the default of the role: a manager `ring`; an owner `escalation` when a.
  /// manager of the branch has the partner app, else `ring`; anybody else none, whatever an old row says. `away_until`: null, or "not at work" until then.
  @GET('/v1/me/order-alert-subscriptions')
  Future<GetV1MeOrderAlertSubscriptionsResponse> myOrderAlertSubscriptions();

  /// Obunani saqlash: replace the caller's list.
  ///
  /// The whole list: a branch left out, or with `mode` null, goes back to the default. `away_until` is not touched. 422.
  /// `validation`: a branch twice, or one that is not a branch of the caller's. 409 `last_listener`: with this list the.
  /// caller would stop being the last person who hears the alarms of `branches` (on `ring` or `escalation`, not away,.
  /// with a phone that has a push token); nothing changes. Not refused where nobody hears them already. 403.
  /// `role_not_supported`: `ring` or `escalation` for anybody but the owner and a manager; the app is theirs, and nobody.
  /// else could answer the alarm there.
  @PUT('/v1/me/order-alert-subscriptions')
  Future<PutV1MeOrderAlertSubscriptionsResponse>
  myOrderAlertUpdateSubscriptions({
    @Body() required OrderAlertSubscriptionsRequest body,
  });

  /// Pauza: close a branch to new marketplace orders until a moment.
  ///
  /// `minutes`, or `until_close` (the end of the working hours the branch is in now, after midnight too); exactly one.
  /// of the two. `status` becomes `temporarily_closed`; at `until` the branch opens by itself (within a minute). The.
  /// hall, the till and orders already placed go on. Already paused: the new `until` replaces the old one, longer or.
  /// shorter. A status set by hand meanwhile (PATCH /owner/branches/{id}) ends the pause and stands. 409.
  /// `branch_not_open`: closed by hand already. 422 `no_closing_time` (round the clock), `outside_hours`: only with.
  /// `until_close`. 404 `not_found`: also another branch's for a branch-bound caller.
  @POST('/v1/owner/branches/{id}/pause')
  Future<PostV1OwnerBranchesIdPauseResponse> branchPausePause({
    @Path('id') required String id,
    @Body() BranchPauseRequest? body,
  });

  /// Pauzani tugatish: open the branch now.
  ///
  /// Puts back the status the branch had. Not paused (any more): 200, nothing changes, `pause` is null and `status` says.
  /// how the branch is; a branch closed by hand stays closed.
  @DELETE('/v1/owner/branches/{id}/pause')
  Future<DeleteV1OwnerBranchesIdPauseResponse> branchPauseResume({
    @Path('id') required String id,
  });

  /// SMS sozlamasi: does the alarm of a branch send SMS, and to whom besides the owner and the managers.
  ///
  /// Nothing changed yet: `sms_enabled` true, no numbers. 404 `not_found`: another store's branch, or another branch's.
  /// for a branch-bound caller.
  ///
  /// [branchId] - The settings are a branch's: always named, also where the store has one.
  @GET('/v1/partner/alert-settings')
  Future<GetV1PartnerAlertSettingsResponse> alertSettingsShow({
    @Query('branch_id') required int branchId,
  });

  /// SMS ni yoqish yoki o'chirish: the owner's.
  ///
  /// The numbers stay. How many SMS a store and the platform may send is RIZQIM's and not settable.
  @PUT('/v1/partner/alert-settings')
  Future<PutV1PartnerAlertSettingsResponse> alertSettingsUpdate({
    @Body() required UpdateAlertSettingsRequest body,
  });

  /// Qo'shimcha raqam, 1-qadam: send a code to it.
  ///
  /// Nothing is saved before the code comes back (POST .../confirm). The same request again after `resend_in`: another.
  /// code; the one before still works until it expires. The code signs nobody in. 409 `phone_limit`: two numbers.
  /// already; `phone_exists`: this one is there. 429 (with Retry-After): one code a minute and five an hour per person.
  /// and per number, ten a day per store. 503 `sms_failed`: the SMS did not leave.
  @POST('/v1/partner/alert-settings/sms-phones')
  Future<PostV1PartnerAlertSettingsSmsPhonesResponse> alertSettingsSendCode({
    @Body() required SmsPhoneRequest body,
  });

  /// Qo'shimcha raqam, 2-qadam: the code its owner received.
  ///
  /// From here on the branch's SMS go to it too. The number is there already: 200, whatever the code (a repeat whose.
  /// first answer was lost). 422 `code_invalid`: try again; `code_expired`: over after five minutes or five tries, ask.
  /// for a new one. 409 `phone_limit`: two numbers were added meanwhile.
  @POST('/v1/partner/alert-settings/sms-phones/confirm')
  Future<PostV1PartnerAlertSettingsSmsPhonesConfirmResponse>
  alertSettingsConfirm({@Body() required ConfirmSmsPhoneRequest body});

  /// Qo'shimcha raqamni o'chirish.
  ///
  /// `n` of the number. Gone already: 200, nothing changes. The other number keeps its own `n`.
  ///
  /// [branchId] - The settings are a branch's: always named, also where the store has one.
  @DELETE('/v1/partner/alert-settings/sms-phones/{n}')
  Future<DeleteV1PartnerAlertSettingsSmsPhonesNResponse> alertSettingsRemove({
    @Path('n') required String n,
    @Query('branch_id') required int branchId,
  });

  /// Bugun: today's orders, revenue and alarm.
  ///
  /// The store's calendar day. The figures of GET /owner/reports/sales of that day (`summary`) under the same names, to.
  /// the tiyin: orders by the day they were placed, `revenue` the total of the delivered ones, `canceled_count` with the.
  /// rejected ones. The till's own business day (GET /owner/reports/day) is another figure. `alarm.missed_count`: nobody.
  /// answered, or later than five minutes. At most a minute old (`computed_at`). 404 `not_found`: another store's.
  /// branch, or another branch's for a branch-bound caller.
  ///
  /// [branchId] - One branch of the caller's; left out: the whole store (a branch-bound caller: their branch).
  @GET('/v1/partner/today')
  Future<GetV1PartnerTodayResponse> partnerTodayShow({
    @Query('branch_id') int? branchId,
  });

  /// Ko'rdim (kassa, oshxona ekrani): answer the alert of a paid order from a terminal.
  ///
  /// No body; an Idempotency-Key is accepted, not needed. The same as POST /staff/alerts/{id}/ack, by the order: a terminal knows the order, not the alert.
  /// `ack_via` is `pos`. 404 `not_found`: no such order in the caller's store and branch, or it has no alert (a POS.
  /// order, or one from before the store had the partner app). 422 `decision_required`: accept or reject the order.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/pos/order-alerts/{order_uuid}/ack')
  Future<PostV1PosOrderAlertsOrderUuidAckResponse> posOrderAlertAck({
    @Path('order_uuid') required String orderUuid,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Ochiq signallar: the alerts that ring now.
  ///
  /// `ring`: whether the caller's open app sounds for the alarm, by the rule of the pushes: their choice for the branch.
  /// (`off`, `escalation` before the second step) and "not at work" are false, so is a phone that muted this alert;.
  /// nobody else's phone may sound: true all the same. False never hides an alarm: it stays on the list, without a.
  /// sound. True counts from `phone_ring_at` on. A mode, a colleague's phone or a step of the escalation changes it, with.
  /// a new ETag; `alert.opened` comes again when the second step begins.
  ///
  /// State `ringing` only, the oldest first; the caller's branches, or `branch_id` alone (404 `not_found`: not a branch.
  /// of the caller's). `kind` accept: the order waits for a decision (POST /staff/orders/{uuid}/status); seen: paid.
  /// online, somebody must see it (POST /staff/alerts/{id}/ack). Conditional: send the last ETag in If-None-Match. 403.
  /// `role_not_supported`: asked from the partner app by a cashier or a waiter, whose app it is not (GET.
  /// /staff/app/bootstrap refuses them too); from the web panel and the Mini App they read it by orders.manage.
  ///
  /// [branchId] - One branch of the caller's; left out: all of them.
  ///
  /// [ifNoneMatch] - Optional: the ETag of the last 200 answer. While nothing it depends on has changed the answer is 304 with no body: keep the last body and the time it was received.
  @GET('/v1/staff/alerts')
  Future<GetV1StaffAlertsResponse> orderAlertIndex({
    @Query('branch_id') int? branchId,
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// Qabul jurnali: which rings this phone got.
  ///
  /// For measuring, and `channel_enabled`: false marks the phone as not ready, true takes that mark away. At most 50.
  /// items, none is allowed. An item of an alert the server does not know, or of a ring this phone was never sent, is.
  /// skipped; the same item again changes nothing (the first report of a ring stays). `server_time`: from it the phone.
  /// works out how far its own clock is off. 403 `device_mismatch`: not an active phone of the caller's with the.
  /// partner app.
  @POST('/v1/staff/alerts/receipts')
  Future<PostV1StaffAlertsReceiptsResponse> orderAlertReceipts({
    @Body() required AlertReceiptsRequest body,
  });

  /// Signalni sinash: a test alarm on the caller's own phones.
  ///
  /// No body. Sent 15 seconds later, so that the person can lock the phone. `devices`: how many phones it goes to; 0:.
  /// none has a push token. Six an hour per person (429, Retry-After).
  @POST('/v1/staff/alerts/test')
  Future<PostV1StaffAlertsTestResponse> orderAlertTest();

  /// Eshitdim: the test alarm was heard on this phone.
  ///
  /// The phone counts as ready from now on. 403 `device_mismatch`: not an active phone of the caller's with the.
  /// partner app.
  @POST('/v1/staff/alerts/test/confirm')
  Future<PostV1StaffAlertsTestConfirmResponse> orderAlertConfirmTest({
    @Body() required AlertDeviceRequest body,
  });

  /// Ko'rdim: answer an alert of kind `seen`.
  ///
  /// No body. Every phone goes quiet. Already answered: 200 with who did it first, nothing changes. `expired`: the.
  /// late answer is written, the state stays. `void`: 200, nothing is written (the `ack_*` fields are null). 422.
  /// `decision_required`: kind `accept` that nobody decided yet; only accepting or rejecting the order answers it.
  @POST('/v1/staff/alerts/{id}/ack')
  Future<PostV1StaffAlertsIdAckResponse> orderAlertAck({
    @Path('id') required String id,
  });

  /// Ovozni o'chirish: no more rings of this alert on this phone.
  ///
  /// The other phones ring on and the escalation goes on. Works before the phone's first ring too, and on an alert.
  /// that is closed (nothing changes). `data` is an empty object. 403 `device_mismatch`: not an active phone of the.
  /// caller's with the partner app.
  @POST('/v1/staff/alerts/{id}/mute')
  Future<PostV1StaffAlertsIdMuteResponse> orderAlertMute({
    @Path('id') required String id,
    @Body() required AlertDeviceRequest body,
  });

  /// Ilova boshlanishi: who is signed in, where, and whether an alarm would be heard.
  ///
  /// The first request after signing in and after each return to the app. `branches`: those the caller works in, each.
  /// with `alert_ready` (false: a new order rings on no phone of the store's own accounts where the test alarm was.
  /// heard, so it escalates at once; a phone linked from another store does not count). `linked_stores`: other stores of.
  /// the same person whose alarms ring on this phone too. `alert.ready`: the phone this sign-in is on. `app`: below.
  /// `min_build` (the highest minimum in force) the app closes its other screens; the server refuses no version, on no.
  /// route. 403 `role_not_supported`: not the owner or a manager.
  @GET('/v1/staff/app/bootstrap')
  Future<GetV1StaffAppBootstrapResponse> partnerAppBootstrap();

  /// Bekor qilishdan oldin: what cancelling the order would do with its money.
  ///
  /// Writes nothing. Show `text`; offer `reasons`; with `hold_required` make the person hold the button. `refund`: the.
  /// way back that asks most of the store, `refunds`: every one with its amount. Send `status` back as `expect_status`.
  /// and `refund` and `paid_amount` as they are with POST /staff/orders/{uuid}/status: 409 `stale` when the order or its.
  /// money moved since. `allowed` false: `text` says why, there is nothing to press. 404.
  /// `not_found`: also another store's order, or another branch's for a branch-bound caller.
  ///
  /// [status] - The status that would be asked for: `rejected` for a new order the store does not take, else `canceled`.
  @GET('/v1/staff/orders/{uuid}/cancel-preview')
  Future<GetV1StaffOrdersUuidCancelPreviewResponse> partnerOrderCancelPreview({
    @Path('uuid') required String uuid,
    @Query('status') required Status7 status,
  });
}
