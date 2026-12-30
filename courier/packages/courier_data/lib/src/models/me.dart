import 'enums.dart';
import 'json.dart';

/// A thing with an id and a name (store, branch).
class NamedRef {
  const NamedRef({required this.id, required this.name});

  factory NamedRef.fromJson(Json j) =>
      NamedRef(id: intOf(j['id']) ?? 0, name: stringOf(j['name']) ?? '');

  final int id;
  final String name;
}

/// `Shift` (7.1).
class Shift {
  const Shift({
    required this.uuid,
    required this.state,
    required this.startedAt,
    required this.endedAt,
    required this.endReason,
    required this.needsReassign,
    required this.thisDevice,
  });

  factory Shift.fromJson(Json j) => Shift(
    uuid: stringOf(j['uuid']) ?? '',
    state: ShiftState.parse(j['state']),
    startedAt: timeOf(j['started_at']),
    endedAt: timeOf(j['ended_at']),
    endReason: j['end_reason'] == null
        ? null
        : ShiftEndReason.parse(j['end_reason']),
    needsReassign: boolOf(j['needs_reassign']),
    // Absent (an older server): the shift is taken to be this phone's; a wrong guess shows up as 403 device_mismatch
    thisDevice: boolOf(j['this_device'], orElse: true),
  );

  final String uuid;
  final ShiftState state;
  final DateTime? startedAt;
  final DateTime? endedAt;
  final ShiftEndReason? endReason;

  /// The session of its phone ended with orders in hand: no new offers, the shift ends with the last of them. The store
  /// may hand them over, or the courier signs in again and goes on (`CourierStore.startShift`).
  final bool needsReassign;

  /// `false`: the shift is open on another phone; the app offers to take it over.
  final bool thisDevice;

  bool get isOpen => state == ShiftState.open;
}

/// K3: the token of `POST /courier/locations`. Parsed already; `null` until then.
class Ingest {
  const Ingest({
    required this.token,
    required this.expiresAt,
    required this.url,
  });

  factory Ingest.fromJson(Json j) => Ingest(
    token: stringOf(j['token']) ?? '',
    expiresAt: timeOf(j['expires_at']),
    url: stringOf(j['url']) ?? '',
  );

  /// Opaque, a day long, and only for the location service: never logged, never written down by this package.
  final String token;
  final DateTime? expiresAt;
  final String url;

  /// Without the token: this text may end up in an error.
  @override
  String toString() => 'Ingest';
}

/// One mode of the location rules (K3).
class GpsMode {
  const GpsMode({
    required this.sampleS,
    required this.minDistanceM,
    required this.uploadS,
  });

  factory GpsMode.fromJson(Json j) => GpsMode(
    sampleS: intOf(j['sample_s']) ?? 0,
    minDistanceM: intOf(j['min_distance_m']) ?? 0,
    uploadS: intOf(j['upload_s']) ?? 0,
  );

  final int sampleS;
  final int minDistanceM;
  final int uploadS;
}

/// `gps` of `GET /courier/me` (K3; fixture `courier.me.tracking`).
class GpsConfig {
  const GpsConfig({
    required this.active,
    required this.idle,
    required this.pausedSampleS,
    required this.pausedHeartbeatS,
    required this.maxBatch,
    required this.maxAgeS,
  });

  factory GpsConfig.fromJson(Json j) => GpsConfig(
    active: GpsMode.fromJson(jsonOf(j['active']) ?? const <String, Object?>{}),
    idle: switch (jsonOf(j['idle'])) {
      final Json i => GpsMode.fromJson(i),
      null => null,
    },
    pausedSampleS: intOf(jsonOf(j['paused'])?['sample_s']) ?? 0,
    pausedHeartbeatS: intOf(jsonOf(j['paused'])?['heartbeat_s']) ?? 0,
    maxBatch: intOf(j['max_batch']) ?? 0,
    maxAgeS: intOf(j['max_age_s']) ?? 0,
  );

  final GpsMode active;
  final GpsMode? idle;

  /// With an order, standing still: how often the phone looks whether the courier has left.
  final int pausedSampleS;

  /// Without an order: one sign of life this often.
  final int pausedHeartbeatS;
  final int maxBatch;
  final int maxAgeS;
}

/// `cash` of `GET /courier/me` (K2). `null` in K1.
class CashSummary {
  const CashSummary({
    required this.balance,
    required this.held,
    required this.limit,
  });

  factory CashSummary.fromJson(Json j) => CashSummary(
    balance: moneyOf(j['balance']) ?? '0.00',
    held: moneyOf(j['held']) ?? '0.00',
    limit: moneyOf(j['limit']) ?? '0.00',
  );

  final String balance;
  final String held;
  final String limit;
}

class ReleaseInfo {
  const ReleaseInfo({
    required this.state,
    required this.latest,
    required this.url,
  });

  factory ReleaseInfo.fromJson(Json j) => ReleaseInfo(
    state: ReleaseState.parse(j['state']),
    latest: stringOf(j['latest']),
    url: stringOf(j['url']),
  );

  final ReleaseState state;
  final String? latest;
  final String? url;
}

/// The store's rules the app needs (`settings` of `GET /courier/me`).
class CourierSettings {
  const CourierSettings({
    required this.offerMode,
    required this.offerTimeoutS,
    required this.declineEnabled,
    required this.declineReasons,
    required this.confirmation,
    required this.failReasons,
    required this.failWaitS,
    required this.failReturnAfterS,
    required this.arrivalRadiusM,
    required this.maxActive,
    required this.trackingRequired,
    required this.endShiftWithCash,
    required this.payMode,
  });

  factory CourierSettings.fromJson(Json j) => CourierSettings(
    offerMode: OfferMode.parse(j['offer_mode']),
    offerTimeoutS: intOf(j['offer_timeout_s']) ?? 180,
    declineEnabled: boolOf(j['decline_enabled']),
    declineReasons: stringsOf(j['decline_reasons']),
    confirmation: ConfirmationMode.parse(j['confirmation']),
    failReasons: stringsOf(j['fail_reasons']),
    failWaitS: intOf(j['fail_wait_s']) ?? 600,
    failReturnAfterS: intOf(j['fail_return_after_s']) ?? 1200,
    arrivalRadiusM: intOf(j['arrival_radius_m']) ?? 150,
    maxActive: intOf(j['max_active']) ?? 0,
    trackingRequired: boolOf(j['tracking_required']),
    endShiftWithCash: EndShiftWithCash.parse(j['end_shift_with_cash']),
    payMode: PayMode.parse(j['pay_mode']),
  );

  final OfferMode offerMode;
  final int offerTimeoutS;
  final bool declineEnabled;

  /// Codes; the texts are the app's (uz/ru/en). A code the app has no text for is shown as "other".
  final List<String> declineReasons;
  final ConfirmationMode confirmation;
  final List<String> failReasons;

  /// Seconds between `arrived` and the earliest `failed` (by `occurred_at`).
  final int failWaitS;

  /// Seconds between `failed` and the earliest `returned`.
  final int failReturnAfterS;
  final int arrivalRadiusM;
  final int maxActive;
  final bool trackingRequired;
  final EndShiftWithCash endShiftWithCash;
  final PayMode payMode;
}

class CourierProfile {
  const CourierProfile({
    required this.id,
    required this.name,
    required this.phone,
    required this.store,
    required this.branch,
    required this.permissions,
    this.isFleet = false,
    this.awaitsApproval = false,
    this.isBlocked = false,
  });

  factory CourierProfile.fromJson(Json j) => CourierProfile(
    id: intOf(j['id']) ?? 0,
    name: stringOf(j['name']) ?? '',
    phone: stringOf(j['phone']),
    store: NamedRef.fromJson(jsonOf(j['store']) ?? const <String, Object?>{}),
    branch: switch (jsonOf(j['branch'])) {
      final Json b => NamedRef.fromJson(b),
      null => null,
    },
    permissions: stringsOf(j['permissions']),
    isFleet: j['kind'] == 'fleet',
    awaitsApproval: j['state'] == 'new',
    isBlocked: j['state'] == 'blocked',
  );

  final int id;
  final String name;
  final String? phone;

  /// Without a store ([isFleet]): id 0, no name.
  final NamedRef store;
  final NamedRef? branch;
  final List<String> permissions;

  /// RIZQIM's own courier: carries the orders of any store, only those paid online (docs/FLEET_API.md).
  final bool isFleet;

  /// RIZQIM has not approved them yet: nothing but `me` answers.
  final bool awaitsApproval;

  /// RIZQIM has blocked them: only the food in their hands is still theirs to bring, then the session ends.
  final bool isBlocked;

  /// May decide a failed delivery (`resolve-failure: cancel`) from the phone.
  bool get canCancelOrders => permissions.contains('orders.cancel');
}

/// `GET /courier/me` (fixtures `courier.me`, `courier.me.no_shift`, `courier.me.tracking`).
class CourierMe {
  CourierMe._({
    required this.raw,
    required this.courier,
    required this.shift,
    required this.ingest,
    required this.settings,
    required this.gps,
    required this.cash,
    required this.release,
    required this.serverTime,
    required this.rev,
  });

  factory CourierMe.fromJson(Json j) => CourierMe._(
    raw: j,
    courier: CourierProfile.fromJson(
      jsonOf(j['courier']) ?? const <String, Object?>{},
    ),
    shift: switch (jsonOf(j['shift'])) {
      final Json s => Shift.fromJson(s),
      null => null,
    },
    ingest: switch (jsonOf(j['ingest'])) {
      final Json i => Ingest.fromJson(i),
      null => null,
    },
    settings: CourierSettings.fromJson(
      jsonOf(j['settings']) ?? const <String, Object?>{},
    ),
    gps: switch (jsonOf(j['gps'])) {
      final Json g => GpsConfig.fromJson(g),
      null => null,
    },
    cash: switch (jsonOf(j['cash'])) {
      final Json c => CashSummary.fromJson(c),
      null => null,
    },
    release: ReleaseInfo.fromJson(
      jsonOf(j['release']) ?? const <String, Object?>{},
    ),
    serverTime: timeOf(j['server_time']),
    rev: stringOf(j['rev']),
  );

  final Json raw;
  final CourierProfile courier;
  final Shift? shift;
  final Ingest? ingest;
  final CourierSettings settings;
  final GpsConfig? gps;
  final CashSummary? cash;
  final ReleaseInfo release;
  final DateTime? serverTime;
  final String? rev;

  Json toJson() => raw;
}

/// `POST /courier/shift/start` (fixture `courier.shift_start`).
class ShiftStartResult {
  const ShiftStartResult({
    required this.shift,
    required this.ingest,
    required this.gps,
  });

  factory ShiftStartResult.fromJson(Json j) => ShiftStartResult(
    shift: Shift.fromJson(jsonOf(j['shift']) ?? const <String, Object?>{}),
    ingest: switch (jsonOf(j['ingest'])) {
      final Json i => Ingest.fromJson(i),
      null => null,
    },
    gps: switch (jsonOf(j['gps'])) {
      final Json g => GpsConfig.fromJson(g),
      null => null,
    },
  );

  final Shift shift;
  final Ingest? ingest;
  final GpsConfig? gps;
}
