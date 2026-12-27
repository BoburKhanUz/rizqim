/// The events of a task push (docs/PHASE7_PLAN.md 7.4; `packages/api-spec/fixtures/courier/push.*.json`).
enum TaskPushKind {
  offer('offer'),
  assigned('assigned'),
  released('released'),
  canceled('canceled'),
  reassigned('reassigned'),
  returnFood('return_food'),
  cashReceived('cash_received'),
  cashPaidOut('cash_paid_out'),
  shiftEnded('shift_ended'),
  locationLost('location_lost'),
  sessionRevoked('session_revoked'),

  /// An event a newer server sends and this build does not know: shown, and a tap opens the list.
  unknown('');

  const TaskPushKind(this.event);

  final String event;
}

/// Where a tap on a push leads. The shell maps these to its routes.
enum PushOpens {
  /// The delivery [TaskPush.deliveryUuid].
  delivery,

  /// The list of deliveries.
  list,
  cash,
  shift,

  /// The session is gone: the sign-in screen.
  signIn,
}

/// The `data` block of a task push. It carries ids and a state only: no name, no phone, no address, no code.
class TaskPush {
  const TaskPush({
    required this.kind,
    required this.event,
    this.deliveryUuid,
    this.orderUuid,
    this.expiresAt,
  });

  final TaskPushKind kind;

  /// The event as the server wrote it.
  final String event;
  final String? deliveryUuid;
  final String? orderUuid;

  /// An offer's end.
  final DateTime? expiresAt;

  static final RegExp _uuid = RegExp(
    r'^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$',
  );
  static final RegExp _word = RegExp(r'^[a-z][a-z0-9_]{0,31}$');

  /// The keys that go on with a notification as its tap payload: nothing else of a push is kept.
  static const List<String> payloadKeys = <String>[
    'type',
    'event',
    'delivery_uuid',
    'order_uuid',
    'expires_at',
  ];

  /// Reads [data] when its `type` is [type]; `null` for any other push and for one without a readable event. An id
  /// that is not a UUID and a time that is not a time are dropped, not trusted.
  static TaskPush? parse(Map<String, Object?> data, {required String type}) {
    if (data['type'] != type) return null;
    final Object? event = data['event'];
    if (event is! String || !_word.hasMatch(event)) return null;
    String? uuid(String key) {
      final Object? value = data[key];
      return value is String && _uuid.hasMatch(value)
          ? value.toLowerCase()
          : null;
    }

    final Object? expires = data['expires_at'];
    return TaskPush(
      kind: TaskPushKind.values.firstWhere(
        (TaskPushKind k) => k.event == event,
        orElse: () => TaskPushKind.unknown,
      ),
      event: event,
      deliveryUuid: uuid('delivery_uuid'),
      orderUuid: uuid('order_uuid'),
      expiresAt: expires is String ? DateTime.tryParse(expires)?.toUtc() : null,
    );
  }

  /// The notification tag: one notification a delivery (a repeat or a later event replaces it), one an event
  /// otherwise.
  String get tag =>
      deliveryUuid != null ? 'delivery-$deliveryUuid' : 'event-$event';

  /// The delivery is no longer offered to or carried by this courier.
  bool get endsDelivery =>
      kind == TaskPushKind.released ||
      kind == TaskPushKind.canceled ||
      kind == TaskPushKind.reassigned;

  PushOpens get opens => switch (kind) {
    TaskPushKind.offer ||
    TaskPushKind.assigned ||
    // a canceled order may leave food to bring back
    TaskPushKind.canceled ||
    TaskPushKind.returnFood =>
      deliveryUuid != null ? PushOpens.delivery : PushOpens.list,
    TaskPushKind.released ||
    TaskPushKind.reassigned ||
    TaskPushKind.unknown => PushOpens.list,
    TaskPushKind.cashReceived || TaskPushKind.cashPaidOut => PushOpens.cash,
    TaskPushKind.shiftEnded || TaskPushKind.locationLost => PushOpens.shift,
    TaskPushKind.sessionRevoked => PushOpens.signIn,
  };

  /// What stays with a notification for its tap.
  static Map<String, String> payloadOf(Map<String, String> data) =>
      <String, String>{
        for (final String key in payloadKeys)
          if (data[key] != null) key: data[key]!,
      };
}
