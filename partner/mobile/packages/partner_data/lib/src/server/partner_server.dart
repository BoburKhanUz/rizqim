import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart';

import '../alerts/alert_models.dart';
import '../alerts/time_fix.dart';

/// Who signed in, as far as wave H0 needs it. The phone number is not kept.
class PartnerSignIn {
  const PartnerSignIn({
    required this.deviceUuid,
    required this.userName,
    required this.role,
    this.storeName,
    this.branchId,
  });

  /// The uuid the server gave this install: what `alerts:field-test {device_uuid}` is run with.
  final String deviceUuid;
  final String userName;
  final String role;
  final String? storeName;
  final int? branchId;
}

/// This install, as a sign-in describes it to the server (`device` of `POST /auth/phone/verify`).
class PartnerDevice {
  const PartnerDevice({this.uuid, this.name, this.appVersion, this.pushToken});

  /// The uuid of an earlier sign-in on this phone; `null` on a new install.
  final String? uuid;
  final String? name;
  final String? appVersion;
  final String? pushToken;
}

/// Refusal codes (`data.reason`) of the alert routes that the app acts on.
abstract final class PartnerReason {
  /// `POST /staff/alerts/{id}/ack` on an alert of kind `accept`: the order needs a decision, not a glance.
  static const String decisionRequired = 'decision_required';

  /// `PUT /me/order-alert-away` and `PUT /me/order-alert-subscriptions`: nobody else would hear the alarms of a
  /// branch ([branchesOf] names them). Nothing was changed.
  static const String lastListener = 'last_listener';

  /// The names of the branches of a [lastListener] refusal (`data.branches`), to show with its message; empty when
  /// the answer named none.
  static List<String> branchesOf(ApiException refusal) {
    final Object? cause = refusal.cause;
    final Object? body = cause is DioException ? cause.response?.data : null;
    final Object? data = body is Map ? body['data'] : null;
    final Object? rows = data is Map ? data['branches'] : null;
    return <String>[
      if (rows is List)
        for (final Object? row in rows)
          if (row is Map && row['name'] is String) row['name']! as String,
    ];
  }
}

/// Everything the partner app asks of the server in wave H0, behind one interface (docs/PHASE8_PLAN.md 6.2): the
/// real calls ([HttpPartnerServer]) and the stand-in used until rows H0-S0 and H0-S1 exist ([DemoPartnerServer])
/// are interchangeable, and no screen knows which one it has. Every failure is an [ApiException] (`reason` holds
/// `data.reason`).
abstract interface class PartnerServer {
  /// `true`: answers are made up on the phone. Shown on the screen, so nobody takes a fake for a delivery.
  bool get isFake;

  /// The uuid of this install when somebody is signed in.
  String? get deviceUuid;

  /// `POST /auth/phone/send-code`.
  Future<void> sendCode(String phone);

  /// `POST /auth/phone/verify` as a store staff account, bound to this install. A phone with several accounts
  /// throws [AccountSelectionRequiredException]; finish with [selectAccount].
  Future<PartnerSignIn> verifyCode({
    required String phone,
    required String code,
    required PartnerDevice device,
  });

  /// `POST /auth/phone/select-account`.
  Future<PartnerSignIn> selectAccount({
    required String selectionToken,
    required int userId,
    required PartnerDevice device,
  });

  /// Signs out on the server and on the phone. Never throws: with no connection the phone is still signed out.
  Future<void> signOut();

  /// `PUT /devices/{uuid}/push-token`: where the server sends this install's alerts.
  Future<void> registerPushToken(String token);

  /// `GET /staff/alerts?branch_id=`.
  Future<List<OpenAlert>> openAlerts({required int branchId});

  /// `POST /staff/alerts/{id}/ack` ("Ko'rdim"). 422 [PartnerReason.decisionRequired] for kind `accept`.
  Future<void> ack(int alertId);

  /// `POST /staff/alerts/{id}/mute`: the server stops repeating this alert to this install.
  Future<void> mute(int alertId);

  /// `POST /staff/alerts/test`: the server sends `event = test` to the person's installs 15 s later. Answers how
  /// many (`devices`): 0 means that nothing will ring, no install has a push token; `null` when it did not say.
  Future<int?> requestTest();

  /// `POST /staff/alerts/test/confirm`: "I heard it" (the server marks the install ready for alerts).
  Future<void> confirmTest();

  /// `POST /staff/alerts/receipts`, at most [maxReceiptItems] a call; an empty list is allowed (it reports
  /// [channelEnabled] and asks the time). [channelEnabled] `false` tells the server the alarm cannot ring on this
  /// phone: notifications or the channel are off, or the channel was lowered or lost its sound.
  ///
  /// Answers the server's time: the answer's `data.server_time` when it has one, else its HTTP `Date` header;
  /// `null` when the answer carried neither. The phone's clock is never trusted, so this is what receipt times
  /// are corrected with ([TimeFix]).
  Future<ServerTime?> sendReceipts({
    required bool channelEnabled,
    required List<ReceiptItem> items,
  });

  /// `GET /me/order-alert-subscriptions`.
  Future<List<AlertSubscription>> subscriptions();

  /// `PUT /me/order-alert-subscriptions`; answers the stored list. 409 [PartnerReason.lastListener] when a branch
  /// would be left with nobody to hear its alarms.
  Future<List<AlertSubscription>> saveSubscriptions(
    List<AlertSubscription> subscriptions,
  );

  /// `PUT /me/order-alert-away` ("Ishda emasman"): [until] `null` ends it. 409 [PartnerReason.lastListener].
  Future<void> setAway(DateTime? until);

  /// The same for [length] from now, by the server's clock: right on a phone whose clock is wrong. Counted in
  /// minutes, a part of one as a whole one; seven days at most. Answers until when.
  Future<DateTime?> setAwayFor(Duration length);

  static const int maxReceiptItems = 50;
}
