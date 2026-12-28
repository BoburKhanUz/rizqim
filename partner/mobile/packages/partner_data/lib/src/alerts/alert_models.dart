import '../models/enums.dart';
import '../models/json.dart';
import '../models/order.dart' show PersonRef;

/// An open alert, one row of `GET /staff/alerts?branch_id=` (docs/PHASE8_PLAN.md 6.2). No customer field exists in
/// the shape, and none is read.
class OpenAlert {
  const OpenAlert({
    required this.id,
    required this.orderUuid,
    required this.shortCode,
    required this.storeId,
    this.branchId,
    required this.kind,
    required this.state,
    required this.tier,
    this.ring = true,
    required this.type,
    required this.paid,
    required this.version,
    this.startedAt,
    this.phoneRingAt,
    this.ringUntil,
  });

  /// `null` when [json] is not a row of the plan's shape: a list with one bad row keeps its good ones.
  static OpenAlert? tryParse(Object? json) {
    if (json is! Map) return null;
    final Object? id = json['id'];
    final Object? order = json['order_uuid'];
    if (id is! num || order is! String || order.isEmpty) return null;
    return OpenAlert(
      id: id.toInt(),
      orderUuid: order,
      shortCode: _text(json['short_code']),
      storeId: _int(json['store_id']),
      branchId: _intOrNull(json['branch_id']),
      kind: _text(json['kind']),
      state: _text(json['state']),
      tier: _int(json['tier']),
      // Only a plain "no" makes a phone silent: a missing or an odd value rings
      ring: json['ring'] != false,
      type: _text(json['type']),
      paid: json['paid'] == true,
      version: _int(json['version']),
      startedAt: timeOf(json['started_at']),
      phoneRingAt: timeOf(json['phone_ring_at']),
      ringUntil: timeOf(json['ring_until']),
    );
  }

  final int id;
  final String orderUuid;
  final String shortCode;
  final int storeId;

  /// `null`: an order without a branch, which every branch of the store hears.
  final int? branchId;

  /// `accept` (the order waits for a decision) or `seen` (it only has to be seen).
  final String kind;

  /// `ringing`, `acked`, `void`, `expired`.
  final String state;
  final int tier;

  /// Whether this person's open app sounds for it, by the server's rule for the pushes (docs/PHASE8_PLAN.md 4.4, 5.3):
  /// their choice for the branch, "not at work", how far the escalation is, a mute on this phone. `false`: it waits, and
  /// nothing sounds here. An older server does not say: `true`.
  final bool ring;

  /// The order's type (`delivery`, `pickup`, ...), as the server names it.
  final String type;
  final bool paid;
  final int version;
  final DateTime? startedAt;

  /// When the phones start (the till goes first): an open app rings from then on, by the server's clock.
  final DateTime? phoneRingAt;
  final DateTime? ringUntil;

  AlertKind get kindOf => AlertKind.parse(kind);
  AlertState get stateOf => AlertState.parse(state);

  bool get needsDecision => kind == 'accept';

  @override
  String toString() => 'OpenAlert($id, $kind, $state)';
}

/// One row of `GET/PUT /me/order-alert-subscriptions`: how the signed-in person is alerted for a branch.
class AlertSubscription {
  const AlertSubscription({this.branchId, this.mode});

  static AlertSubscription? tryParse(Object? json) {
    if (json is! Map) return null;
    final Object? branch = json['branch_id'];
    final Object? mode = json['mode'];
    if (branch != null && branch is! num) return null;
    if (mode != null && !modes.contains(mode)) return null;
    return AlertSubscription(
      branchId: (branch as num?)?.toInt(),
      mode: mode as String?,
    );
  }

  static const Set<String> modes = <String>{'ring', 'escalation', 'off'};

  /// `null`: every branch of the person's scope.
  final int? branchId;

  /// `ring`, `escalation`, `off`; `null`: the server's default for the role.
  final String? mode;

  Map<String, Object?> toJson() => <String, Object?>{
    'branch_id': branchId,
    'mode': mode,
  };

  @override
  bool operator ==(Object other) =>
      other is AlertSubscription &&
      other.branchId == branchId &&
      other.mode == mode;

  @override
  int get hashCode => Object.hash(branchId, mode);
}

/// One item of `POST /staff/alerts/receipts`: `{alert_id, seq, received_at, clock, shown, priority, dnd}`. Ids,
/// counters and a time; nothing else leaves the phone.
class ReceiptItem {
  const ReceiptItem({
    required this.alertId,
    required this.seq,
    required this.receivedAt,
    this.corrected = false,
    required this.shown,
    required this.priority,
    required this.dnd,
  });

  final int alertId;
  final int seq;
  final DateTime receivedAt;

  /// `true`: [receivedAt] is the server's own time, worked out from the phone's count since boot (`TimeFix`).
  /// `false`: it is the phone's wall clock, which may be wrong by any amount; the server must not measure a
  /// delivery time with it.
  final bool corrected;
  final bool shown;

  /// `high`, `normal`, `unknown`: as FCM delivered it.
  final String priority;
  final bool dnd;

  Map<String, Object?> toJson() => <String, Object?>{
    'alert_id': alertId,
    'seq': seq,
    'received_at': receivedAt.toUtc().toIso8601String(),
    'clock': corrected ? 'corrected' : 'phone',
    'shown': shown,
    'priority': priority,
    'dnd': dnd,
  };
}

String _text(Object? value) => value is String ? value : '';

int _int(Object? value) => _intOrNull(value) ?? 0;

int? _intOrNull(Object? value) => value is num ? value.toInt() : null;

/// The answer of `POST /staff/alerts/{id}/ack` ("Ko'rdim").
class AlertAck {
  const AlertAck({
    required this.alertId,
    required this.orderUuid,
    required this.state,
    required this.version,
    this.at,
    this.by,
  });

  factory AlertAck.fromJson(Json j) => AlertAck(
    alertId: intOf(j['id']) ?? 0,
    orderUuid: stringOf(j['order_uuid']) ?? '',
    state: AlertState.parse(j['state']),
    version: intOf(j['version']) ?? 0,
    at: timeOf(j['acked_at']),
    by: PersonRef.tryParse(j['acked_by']),
  );

  final int alertId;
  final String orderUuid;

  /// `acked`; `expired`: too late, still written; `voided`: the order was cancelled, nothing was written.
  final AlertState state;
  final int version;
  final DateTime? at;

  /// Who was first; `null`: nobody of the store (the system, or a void alarm).
  final PersonRef? by;
}

/// The alarm of this account: what the person changed, and "not at work".
class AlertPreferences {
  const AlertPreferences({required this.subscriptions, this.awayUntil});

  factory AlertPreferences.fromJson(Json j) => AlertPreferences(
    subscriptions: List<AlertSubscription>.unmodifiable(<AlertSubscription>[
      for (final Json s in jsonListOf(j['subscriptions']))
        ?AlertSubscription.tryParse(s),
    ]),
    awayUntil: timeOf(j['away_until']),
  );

  final List<AlertSubscription> subscriptions;
  final DateTime? awayUntil;
}

/// The answer of `POST /staff/alerts/test`.
class AlarmTest {
  const AlarmTest({required this.sendAt, required this.devices});
  final DateTime? sendAt;

  /// 0: nothing will ring, no phone of the person has a push token.
  final int devices;
}

/// The `data` of a ring push (docs/PHASE8_PLAN.md 6.3): every value is a string.
class RingPush {
  const RingPush({
    required this.alertId,
    required this.seq,
    required this.orderUuid,
    required this.shortCode,
    required this.storeId,
    required this.branchId,
    required this.kind,
    required this.title,
    required this.body,
  });

  /// `null`: not a ring of an order alarm.
  static RingPush? tryParse(Map<Object?, Object?> data) {
    if (data['type'] != 'order_alert' || data['event'] != 'ring') return null;
    final int? id = intOf(data['alert_id']);
    final int? store = intOf(data['store_id']);
    final String? order = stringOf(data['order_uuid']);
    if (id == null || store == null || order == null || order.isEmpty) {
      return null;
    }
    return RingPush(
      alertId: id,
      seq: intOf(data['seq']) ?? 0,
      orderUuid: order,
      shortCode: stringOf(data['short_code']) ?? '',
      storeId: store,
      branchId: intOf(data['branch_id']),
      kind: AlertKind.parse(data['kind']),
      title: stringOf(data['title']) ?? '',
      body: stringOf(data['body']) ?? '',
    );
  }

  final int alertId;
  final int seq;
  final String orderUuid;
  final String shortCode;

  /// May be another store of the same person: `session.storeOf(storeId)`.
  final int storeId;
  final int? branchId;
  final AlertKind kind;
  final String title;
  final String body;
}
