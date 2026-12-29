import 'dart:async';

import 'package:pos_data/pos_data.dart';

import 'messages.dart';

/// Prints the kitchen tickets of an order's lines on this till's printers, but for the stations [printed] already;
/// answers the stations a ticket went to the printer for (`null`: the general kitchen printer).
typedef LanTicketPrinter = Future<Set<int?>> Function(
  PosOrder order,
  List<PosOrderItem> items,
  Set<int?> printed,
);

/// L review 2 #1: the kitchen tickets of what a waiter sent over the LAN, while the branch has no internet. No server
/// asks a till for them then, so the hub prints them itself:
///
/// * **The till is offline** ([takes]): the operation is queued with `printed_on_lan: true` and its tickets print at
///   once ([applied]). When the queue reaches the server it asks no till for the stations this hub prints on (another
///   till's cable: it asks that till).
/// * **The start of an outage:** the till still thinks it is online: the operation goes to the server, which asks the
///   printing till. Still in the queue after [takeOverAfter] (a send on its way is waited for: its answer may say the
///   server has it): the hub prints and keeps the operation's id and stations on disk (the till's [SyncStore],
///   [docKey]). It tells the server with the batch ([printedTickets], LR review C2), so no other till is asked; a
///   request the server made before names the operation (`source_key`), and the till confirms it without printing again
///   ([printed]).
/// * **An answer lost at the start of an outage** (LR review C5): the phone repeats its online request here with the same
///   id. What this till printed for the server's request of it ([remember]) does not come out again.
///
/// Not covered: the server took the operation, its answer was lost, and ANOTHER till printed for the server in those
/// seconds: nobody here can know it, and the hub prints too (a dish asked for twice rather than never).
class LanKitchenTickets {
  LanKitchenTickets({
    required this.offline,
    required this.print,
    required this.canPrint,
    this.takeOverAfter = const Duration(seconds: 8),
    this.capacity = 300,
  }) {
    offline.printedTickets = printedTickets;
  }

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
  final Set<String> _asked = <String>{};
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
      unawaited(_takeOver(op));
    });
  }

  Future<void> _takeOver(LanRemoteOp op) async {
    // On its way to the server right now: printed here as well as there if it is not waited for. The sender's own
    // timeouts end it
    while (!_disposed && offline.sender.syncing) {
      await offline.sender.changes.first.then<void>(
        (_) {},
        onError: (Object _) => _disposed = true,
      );
    }
    final bool waiting = offline.store.pending.any(
      (SyncOperation o) => o.opId == op.opId,
    );
    if (_disposed || !waiting || !canPrint()) return;
    // (nothing between the look above and this: a send that starts now waits for the print, [printedTickets])
    await _track(_printNow(op));
  }

  /// `printed_tickets` of a batch: the stations these operations' tickets came out for here. A print that is starting is
  /// waited for, for a moment: the batch never waits for a printer.
  Future<List<Map<String, Object?>>> printedTickets(List<String> opIds) async {
    if (_running.isNotEmpty) {
      try {
        await Future.wait(_running.toList())
            .timeout(const Duration(seconds: 3));
      } on Object {
        // The batch goes without it
      }
    }
    return <Map<String, Object?>>[
      for (final String id in opIds)
        if (_stationsOf(_keys, id) case final Set<int?> stations
            when stations.isNotEmpty)
          <String, Object?>{'op_id': id, 'stations': stations.toList()},
    ];
  }

  /// The ticket the server asked this till for is on paper ([key]: the `source_key` of its request): the same request
  /// repeated over the LAN prints nothing more. Kept while the till runs: the repeat comes within seconds.
  void remember(String key, int? stationId) => _asked.add(_key(key, stationId));

  /// The ticket of the operation [opId] for [stationId] came out of this till's printer over the LAN.
  bool printed(String opId, int? stationId) =>
      _keys.contains(_key(opId, stationId));

  /// Started prints are finished (tests).
  Future<void> idle() async {
    while (_running.isNotEmpty) {
      final Future<void> work = _running.first;
      await work;
      _running.remove(work);
    }
  }

  static bool _sends(LanRemoteOp op) => switch (op.type) {
    LanOpType.orderOpen || LanOpType.orderRound => op.payload['send'] == true,
    LanOpType.orderSend || LanOpType.orderCourseSend => true,
    _ => false,
  };

  Future<void> _track(Future<void> work) {
    _running.add(work);
    return work.whenComplete(() => _running.remove(work));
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
      final Set<int?> stations = await print(
        order,
        items,
        _stationsOf(<String>[..._keys, ..._asked], op.opId),
      );
      if (stations.isNotEmpty) await _record(op.opId, stations);
    } on Object {
      // Never the waiter's work: the printer's own banner says what did not come out
    }
  }

  static String _key(String opId, int? stationId) => '$opId:${stationId ?? 0}';

  static Set<int?> _stationsOf(List<String> keys, String opId) => <int?>{
    for (final String k in keys)
      if (k.startsWith('$opId:'))
        switch (int.tryParse(k.substring(opId.length + 1))) {
          0 || null => null,
          final int station => station,
        },
  };

  /// What this hub printed, as on the disk (read once: two prints that end together both stay).
  late final List<String> _keys = <String>[
    if (offline.store.doc(docKey)?.value case final List<Object?> value)
      for (final Object? e in value)
        if (e is String) e,
  ];

  Future<void> _record(String opId, Set<int?> stations) async {
    _keys.addAll(<String>[for (final int? s in stations) _key(opId, s)]);
    if (_keys.length > capacity) _keys.removeRange(0, _keys.length - capacity);
    try {
      await offline.store.putDoc(docKey, List<String>.of(_keys));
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
