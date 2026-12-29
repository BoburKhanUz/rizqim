import 'dart:async';

import 'package:pos_data/pos_data.dart';

import 'messages.dart';

/// Prints the kitchen tickets of an order's lines on this till's printers; answers the stations a ticket went to the
/// printer for (`null`: the general kitchen printer).
typedef LanTicketPrinter = Future<Set<int?>> Function(
  PosOrder order,
  List<PosOrderItem> items,
);

/// L review 2 #1: the kitchen tickets of what a waiter sent over the LAN, while the branch has no internet. No server
/// asks a till for them then, so the hub prints them itself:
///
/// * **The till is offline** ([takes]): the operation is queued with `printed_on_lan: true` and its tickets print at
///   once ([applied]). When the queue reaches the server it asks no till for the stations this hub prints on (another
///   till's cable: it asks that till).
/// * **The start of an outage:** the till still thinks it is online: the operation goes to the server, which asks the
///   printing till. Still in the queue after [takeOverAfter]: the hub prints and keeps the operation's id and stations
///   on disk (the till's [SyncStore], [docKey]); the request the server makes later names the operation
///   (`source_key`), and the till confirms it without printing again ([printed]).
class LanKitchenTickets {
  LanKitchenTickets({
    required this.offline,
    required this.print,
    required this.canPrint,
    this.takeOverAfter = const Duration(seconds: 8),
    this.capacity = 300,
  });

  final PosOffline offline;
  final LanTicketPrinter print;

  /// Whether this till has a kitchen printer at all.
  final bool Function() canPrint;

  /// How long an operation may sit in the queue of a till that thinks it is online.
  final Duration takeOverAfter;

  /// How many printed operation-and-station pairs are kept on disk.
  final int capacity;

  static const String docKey = 'lan.kitchen_tickets';

  final Map<String, Timer> _watch = <String, Timer>{};
  final List<Future<void>> _running = <Future<void>>[];
  bool _disposed = false;

  /// The hub prints this operation's tickets now (it is offline): asked before the operation is queued.
  bool takes(LanRemoteOp op) =>
      !_disposed &&
      _sends(op) &&
      !offline.connectivity.state.online &&
      canPrint();

  /// The operation is in the queue: its tickets print ([taken]), or wait for the server's answer.
  Future<void> applied(LanRemoteOp op, {required bool taken}) async {
    if (_disposed || !_sends(op) || !canPrint()) return;
    if (taken) {
      await _track(_printNow(op));
      return;
    }
    _watch.remove(op.opId)?.cancel();
    _watch[op.opId] = Timer(takeOverAfter, () {
      _watch.remove(op.opId);
      final bool waiting = offline.store.pending.any(
        (SyncOperation o) => o.opId == op.opId,
      );
      if (_disposed || !waiting || !canPrint()) return;
      unawaited(_track(_printNow(op)));
    });
  }

  /// The ticket of the operation [opId] for [stationId] came out of this till's printer over the LAN.
  bool printed(String opId, int? stationId) =>
      _printedKeys().contains(_key(opId, stationId));

  /// Started prints are finished (tests).
  Future<void> idle() async {
    while (_running.isNotEmpty) {
      await _running.removeAt(0);
    }
  }

  static bool _sends(LanRemoteOp op) => switch (op.type) {
    LanOpType.orderOpen || LanOpType.orderRound => op.payload['send'] == true,
    LanOpType.orderSend || LanOpType.orderCourseSend => true,
    _ => false,
  };

  Future<void> _track(Future<void> work) {
    _running.add(work);
    return work;
  }

  Future<void> _printNow(LanRemoteOp op) async {
    final String? ref = op.order;
    final SyncOperation? queued = offline.store.find(op.opId);
    final Map<String, Object?>? json = ref == null
        ? null
        : offline.book.order(ref);
    if (queued == null || json == null) return;
    try {
      // The lines this very operation sent carry its time (as the kitchen's events: PosOfflineLanApplier)
      final PosOrder order = PosOrder.fromJson(PosJson(json));
      final List<PosOrderItem> items = <PosOrderItem>[
        for (final PosOrderItem i in order.items)
          if (!i.isVoid &&
              (i.sentAt?.isAtSameMomentAs(queued.occurredAt) ?? false))
            i,
      ];
      if (items.isEmpty) return;
      final Set<int?> stations = await print(order, items);
      if (stations.isNotEmpty) await _record(op.opId, stations);
    } on Object {
      // Never the waiter's work: the printer's own banner says what did not come out
    }
  }

  static String _key(String opId, int? stationId) => '$opId:${stationId ?? 0}';

  List<String> _printedKeys() {
    final Object? value = offline.store.doc(docKey)?.value;
    return <String>[
      if (value is List)
        for (final Object? e in value)
          if (e is String) e,
    ];
  }

  Future<void> _record(String opId, Set<int?> stations) async {
    final List<String> keys = _printedKeys()
      ..addAll(<String>[for (final int? s in stations) _key(opId, s)]);
    if (keys.length > capacity) keys.removeRange(0, keys.length - capacity);
    try {
      await offline.store.putDoc(docKey, keys);
    } on Object {
      // The disk refused: the paper is out already
    }
  }

  void dispose() {
    _disposed = true;
    for (final Timer t in _watch.values) {
      t.cancel();
    }
    _watch.clear();
  }
}
