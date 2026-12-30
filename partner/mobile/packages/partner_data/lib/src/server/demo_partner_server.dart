import 'package:rizqim_api/rizqim_api.dart';

import '../alerts/alert_models.dart';
import '../alerts/time_fix.dart';
import 'partner_server.dart';

/// The server of wave H0, made up on the phone from the plan's shapes (docs/PHASE8_PLAN.md 6.2, 6.3), for the time
/// before rows H0-S0 and H0-S1 exist and for tests. It keeps the plan's rules that a screen can run into: a code is
/// needed to sign in, `ack` refuses an alert that needs a decision, a receipt batch holds at most 50 items, "away"
/// refuses the last listener and more than seven days, the test alert is limited to six an hour.
///
/// It sends nothing: no push leaves it. [testPayload], [ringPayload] and [stopPayload] give the `data` of 6.3 for
/// the app to hand to the phone's own alert code, journalled as `local` and never counted as a delivery.
class DemoPartnerServer implements PartnerServer {
  DemoPartnerServer({DateTime Function()? clock, this.code = '11111'})
    : _clock = clock ?? DateTime.now;

  final DateTime Function() _clock;

  /// The only code [verifyCode] takes.
  final String code;

  /// Open alerts, by id. Tests and the demo fill it with [open].
  final Map<int, OpenAlert> alerts = <int, OpenAlert>{};
  final List<String> calls = <String>[];
  final List<ReceiptItem> receipts = <ReceiptItem>[];
  final Set<int> muted = <int>{};
  final List<DateTime> _tests = <DateTime>[];
  List<AlertSubscription> _subscriptions = const <AlertSubscription>[];

  /// Set to make the next call fail (once): no connection, a server error.
  ApiException? failNext;

  /// Nobody else listens for the person's branches: "away" is refused.
  bool lastListener = false;
  String? pushToken;
  DateTime? awayUntil;
  DateTime? testConfirmedAt;
  bool? channelEnabled;
  String? _codeSentTo;
  String? _deviceUuid;
  int _testSeq = 0;
  int _nextId = 1;
  final Map<int, int> _seq = <int, int>{};

  @override
  bool get isFake => true;

  @override
  String? get deviceUuid => _deviceUuid;

  @override
  Future<void> sendCode(String phone) async {
    _enter('sendCode');
    _codeSentTo = _phone(phone);
  }

  @override
  Future<PartnerSignIn> verifyCode({
    required String phone,
    required String code,
    required PartnerDevice device,
  }) async {
    _enter('verifyCode');
    if (_codeSentTo != _phone(phone) || code != this.code) {
      throw const ApiException(
        message: "Kod noto'g'ri yoki muddati o'tgan.",
        statusCode: 422,
        reason: 'code_invalid',
      );
    }
    _codeSentTo = null;
    pushToken = device.pushToken ?? pushToken;
    // an install keeps its uuid over sign-ins, as on the server
    _deviceUuid = device.uuid ?? _deviceUuid ?? fakeDeviceUuid;
    return PartnerSignIn(
      deviceUuid: _deviceUuid!,
      userName: 'Sinov menejeri',
      role: 'manager',
      storeName: "Sinov restorani",
      branchId: 1,
    );
  }

  @override
  Future<PartnerSignIn> selectAccount({
    required String selectionToken,
    required int userId,
    required PartnerDevice device,
  }) async {
    _enter('selectAccount');
    throw const ApiException(
      message: 'Tanlov eskirgan. Qaytadan kiring.',
      statusCode: 422,
      reason: PhoneLoginReason.selectionInvalid,
    );
  }

  @override
  Future<void> signOut() async {
    calls.add('signOut');
    _deviceUuid = null;
    pushToken = null;
  }

  @override
  Future<void> registerPushToken(String token) async {
    _enter('registerPushToken', signedIn: true);
    pushToken = token;
  }

  @override
  Future<List<OpenAlert>> openAlerts({required int branchId}) async {
    _enter('openAlerts', signedIn: true);
    return <OpenAlert>[
      for (final OpenAlert alert in alerts.values)
        if ((alert.branchId ?? branchId) == branchId &&
            alert.state == 'ringing')
          alert,
    ];
  }

  @override
  Future<void> ack(int alertId) async {
    _enter('ack', signedIn: true);
    final OpenAlert alert = _alert(alertId);
    if (alert.needsDecision) {
      throw const ApiException(
        message: 'Buyurtmani qabul qiling yoki rad eting.',
        statusCode: 422,
        reason: PartnerReason.decisionRequired,
      );
    }
    // a repeat answers 200 too
    alerts[alertId] = _with(alert, state: 'acked');
  }

  @override
  Future<void> mute(int alertId) async {
    _enter('mute', signedIn: true);
    _alert(alertId);
    muted.add(alertId);
  }

  @override
  Future<int?> requestTest() async {
    _enter('requestTest', signedIn: true);
    final DateTime now = _clock();
    _tests.removeWhere(
      (DateTime at) => now.difference(at) >= const Duration(hours: 1),
    );
    if (_tests.length >= 6) {
      throw const ApiException(
        message: "Juda ko'p urinish. Keyinroq urinib ko'ring.",
        statusCode: 429,
        retryAfter: Duration(minutes: 10),
      );
    }
    _tests.add(now);
    return pushToken == null ? 0 : 1;
  }

  @override
  Future<void> confirmTest() async {
    _enter('confirmTest', signedIn: true);
    testConfirmedAt = _clock();
  }

  @override
  Future<ServerTime?> sendReceipts({
    required bool channelEnabled,
    required List<ReceiptItem> items,
  }) async {
    _enter('sendReceipts', signedIn: true);
    if (items.length > PartnerServer.maxReceiptItems) {
      throw const ApiException(
        message: "Ma'lumot noto'g'ri.",
        statusCode: 422,
        errors: <String, List<String>>{
          'items': <String>['50 tadan oshmasin.'],
        },
      );
    }
    this.channelEnabled = channelEnabled;
    for (final ReceiptItem item in items) {
      // the server's unique key (alert, device, seq): a repeated batch changes nothing
      final bool known = receipts.any(
        (ReceiptItem r) => r.alertId == item.alertId && r.seq == item.seq,
      );
      if (!known) receipts.add(item);
    }
    return ServerTime(_clock().toUtc(), ServerTime.field);
  }

  @override
  Future<List<AlertSubscription>> subscriptions() async {
    _enter('subscriptions', signedIn: true);
    return _subscriptions;
  }

  @override
  Future<List<AlertSubscription>> saveSubscriptions(
    List<AlertSubscription> subscriptions,
  ) async {
    _enter('saveSubscriptions', signedIn: true);
    if (lastListener &&
        subscriptions.any((AlertSubscription s) => s.mode == 'off')) {
      throw _lastListener;
    }
    _subscriptions = List<AlertSubscription>.unmodifiable(subscriptions);
    return _subscriptions;
  }

  @override
  Future<void> setAway(DateTime? until) async {
    _enter('setAway', signedIn: true);
    if (until != null) {
      if (until.difference(_clock()) > const Duration(days: 7)) {
        throw const ApiException(
          message: "Eng uzoq muddat 7 kun.",
          statusCode: 422,
          errors: <String, List<String>>{
            'until': <String>['Eng uzoq muddat 7 kun.'],
          },
        );
      }
      if (lastListener) throw _lastListener;
    }
    awayUntil = until;
  }

  @override
  Future<DateTime?> setAwayFor(Duration length) async {
    await setAway(_clock().add(length));
    return awayUntil;
  }

  /// Opens an alert as a new paid order would (tests, the demo).
  OpenAlert open({
    String kind = 'accept',
    int? branchId = 1,
    String shortCode = 'A12',
  }) {
    final int id = _nextId++;
    final DateTime now = _clock();
    return alerts[id] = OpenAlert(
      id: id,
      orderUuid: '00000000-0000-4000-8000-${id.toString().padLeft(12, '0')}',
      shortCode: shortCode,
      storeId: 1,
      branchId: branchId,
      kind: kind,
      state: 'ringing',
      tier: 0,
      type: 'delivery',
      paid: true,
      version: 1,
      startedAt: now,
      ringUntil: now.add(const Duration(minutes: 10)),
    );
  }

  /// The `data` of the next `ring` push for [alert] (6.3), with the next `seq`.
  Map<String, String> ringPayload(OpenAlert alert) {
    final int seq = _seq[alert.id] = (_seq[alert.id] ?? 0) + 1;
    return <String, String>{
      'type': 'order_alert',
      'event': 'ring',
      'alert_id': '${alert.id}',
      'seq': '$seq',
      'order_uuid': alert.orderUuid,
      'short_code': alert.shortCode,
      'store_id': '${alert.storeId}',
      'branch_id': '${alert.branchId ?? ''}',
      'kind': alert.kind,
      'title': 'Yangi buyurtma #${alert.shortCode}',
      'body': 'Sinov filiali · yetkazish',
      'sent_at': _clock().toUtc().toIso8601String(),
    };
  }

  /// The `data` of the `stop` push for [alert]: a staff member's first name, never a customer's.
  Map<String, String> stopPayload(OpenAlert alert, {String by = 'Ali'}) =>
      <String, String>{
        'type': 'order_alert',
        'event': 'stop',
        'alert_id': '${alert.id}',
        'reason': 'accepted',
        'title': '#${alert.shortCode}',
        'body': '#${alert.shortCode}: $by qabul qildi',
      };

  /// The `data` of the next `test` push.
  Map<String, String> testPayload() => <String, String>{
    'type': 'order_alert',
    'event': 'test',
    'seq': '${++_testSeq}',
    'title': 'Sinov signali',
    'body': 'Eshitilsa, ilovada "Eshitdim" ni bosing',
  };

  void _enter(String call, {bool signedIn = false}) {
    calls.add(call);
    final ApiException? failure = failNext;
    if (failure != null) {
      failNext = null;
      throw failure;
    }
    if (signedIn && _deviceUuid == null) {
      throw const ApiException(message: 'Kirilmagan.', statusCode: 401);
    }
  }

  OpenAlert _alert(int id) =>
      alerts[id] ??
      (throw const ApiException(message: 'Topilmadi.', statusCode: 404));

  String _phone(String phone) =>
      PhoneLoginDevice.normalizePhone(phone) ??
      (throw const ApiException(
        message: "Telefon raqami noto'g'ri.",
        statusCode: 422,
        errors: <String, List<String>>{
          'phone': <String>["Telefon raqami noto'g'ri."],
        },
      ));

  OpenAlert _with(OpenAlert a, {required String state}) => OpenAlert(
    id: a.id,
    orderUuid: a.orderUuid,
    shortCode: a.shortCode,
    storeId: a.storeId,
    branchId: a.branchId,
    kind: a.kind,
    state: state,
    tier: a.tier,
    type: a.type,
    paid: a.paid,
    version: a.version + 1,
    startedAt: a.startedAt,
    ringUntil: a.ringUntil,
  );

  static const ApiException _lastListener = ApiException(
    message: "Sizdan boshqa signal oluvchi yo'q.",
    statusCode: 409,
    reason: PartnerReason.lastListener,
  );

  /// The made-up install: all zeros, so it can never be taken for a real device.
  static const String fakeDeviceUuid = '00000000-0000-4000-8000-000000000000';
}
