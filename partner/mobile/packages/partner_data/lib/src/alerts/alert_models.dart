/// An open alert, one row of `GET /staff/alerts?branch_id=` (docs/PHASE8_PLAN.md 6.2). No customer field exists in
/// the shape, and none is read.
class OpenAlert {
  const OpenAlert({
    required this.id,
    required this.orderUuid,
    required this.shortCode,
    required this.storeId,
    required this.branchId,
    required this.kind,
    required this.state,
    required this.tier,
    required this.type,
    required this.paid,
    required this.version,
    this.startedAt,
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
      branchId: _int(json['branch_id']),
      kind: _text(json['kind']),
      state: _text(json['state']),
      tier: _int(json['tier']),
      type: _text(json['type']),
      paid: json['paid'] == true,
      version: _int(json['version']),
      startedAt: _time(json['started_at']),
      ringUntil: _time(json['ring_until']),
    );
  }

  final int id;
  final String orderUuid;
  final String shortCode;
  final int storeId;
  final int branchId;

  /// `accept` (the order waits for a decision) or `seen` (it only has to be seen).
  final String kind;

  /// `ringing`, `acked`, `void`, `expired`.
  final String state;
  final int tier;

  /// The order's type (`delivery`, `pickup`, ...), as the server names it.
  final String type;
  final bool paid;
  final int version;
  final DateTime? startedAt;
  final DateTime? ringUntil;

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

int _int(Object? value) => value is num ? value.toInt() : 0;

DateTime? _time(Object? value) =>
    value is String ? DateTime.tryParse(value) : null;
