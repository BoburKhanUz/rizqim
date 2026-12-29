import 'dart:async';
import 'dart:math';

import 'package:rizqim_core/rizqim_core.dart' show OrderStatus;

import '../api/partner_api.dart';
import '../api/partner_exception.dart';
import '../models/enums.dart';
import '../models/order.dart';
import 'accept_run.dart';
import 'alarm_store.dart';

/// An order screen that is open: its detail is read again with every read until [close].
class OrderWatch {
  OrderWatch._(this._orders, this.uuid);

  final OrdersRepository _orders;
  final String uuid;

  /// `null`: not read yet, or [missing].
  PartnerOrder? get order => _orders.find(uuid);

  /// The server does not know it (another store's, another branch's).
  bool get missing => _orders._missing.contains(uuid);

  /// Why the last read of it failed; `null`: it did not.
  PartnerException? get problem => _orders._detailProblems[uuid];

  /// Fires for every change of the orders.
  Stream<void> get changes => _orders.changes;

  void close() => _orders._unwatch(this);
}

/// The orders of the store, in memory only: they carry the customer's name, phone and address.
///
/// An answer counts from the moment its request was sent: a list or a detail that was asked for before a newer answer
/// about an order (this phone's own accept, for one) never puts that order back.
class OrdersRepository {
  OrdersRepository(
    this._api,
    this._alarms, {
    required this.requestRead,
    required this.branch,
    required this.me,
    Random? random,
  }) : _random = random ?? Random.secure();

  final PartnerApi _api;
  final AlarmStore _alarms;
  final void Function() requestRead;

  /// The branch chosen in the app; `null`: all.
  final int? Function() branch;

  /// The signed-in person; `null`: the bootstrap did not come yet.
  final int? Function() me;
  final Random _random;

  final Map<String, PartnerOrder> _orders = <String, PartnerOrder>{};

  /// The number of the request (or of the answer to a change) each order is as fresh as.
  final Map<String, int> _asOf = <String, int>{};

  /// In [_orders], but the newest active list lacks it.
  final Set<String> _left = <String>{};
  final Set<OrderWatch> _watches = <OrderWatch>{};
  final Set<String> _missing = <String>{};
  final Map<String, PartnerException> _detailProblems =
      <String, PartnerException>{};
  final Map<String, AcceptRun> _accepting = <String, AcceptRun>{};
  final StreamController<void> _changes = StreamController<void>.broadcast();
  int _seq = 0;
  int _applied = 0;
  bool _loaded = false;
  PartnerException? _problem;
  int _generation = 0;

  Stream<void> get changes => _changes.stream;

  /// `false`: no list came yet since the sign-in ([active] is empty for that reason).
  bool get loaded => _loaded;

  /// Why the last list failed; `null`: it did not.
  PartnerException? get problem => _problem;

  /// Every order that is not finished, of the chosen branch, the newest first.
  List<PartnerOrder> get active {
    final int? only = branch();
    return <PartnerOrder>[
      for (final PartnerOrder o in _orders.values)
        if (!o.isFinished &&
            !_left.contains(o.uuid) &&
            (only == null || o.branchId == only))
          o,
    ]..sort(_newestFirst);
  }

  /// Those of [active] that wait for the store's decision, the one that waits longest first.
  List<PartnerOrder> get newOrders =>
      active.reversed.where((PartnerOrder o) => o.isNew).toList();

  /// New orders the chosen branch hides: those of the other branches and those of none. Their alarms ring all the same,
  /// so a screen has to say that they are there. The one that waits longest first.
  List<PartnerOrder> get newElsewhere {
    final int? only = branch();
    if (only == null) return const <PartnerOrder>[];
    return <PartnerOrder>[
      for (final PartnerOrder o in _orders.values)
        if (o.isNew && !_left.contains(o.uuid) && o.branchId != only) o,
    ]..sort((PartnerOrder a, PartnerOrder b) => _newestFirst(b, a));
  }

  static int _newestFirst(PartnerOrder a, PartnerOrder b) {
    final DateTime? x = a.createdAt, y = b.createdAt;
    final int byTime = x == null || y == null ? 0 : y.compareTo(x);
    return byTime != 0 ? byTime : b.uuid.compareTo(a.uuid);
  }

  /// What is known of an order now, without asking.
  PartnerOrder? find(String uuid) => _orders[uuid];

  // --- reading --------------------------------------------------------------------------------------------------

  /// The detail, from the server.
  Future<PartnerOrder> order(String uuid) async {
    final int request = ++_seq;
    final int generation = _generation;
    try {
      final PartnerOrder o = await _api.order(uuid);
      if (generation != _generation) throw PartnerException.ended;
      _detailProblems.remove(uuid);
      _apply(o, request);
      return _orders[uuid] ?? o;
    } on PartnerException catch (e) {
      if (generation == _generation && _isWatched(uuid)) {
        if (e.statusCode == 404) {
          _missing.add(uuid);
          _orders.remove(uuid);
          _detailProblems.remove(uuid);
        } else {
          _detailProblems[uuid] = e;
        }
        _notify();
      }
      rethrow;
    }
  }

  /// Keeps the order's detail fresh while its screen is open.
  OrderWatch watch(String uuid) {
    final OrderWatch w = OrderWatch._(this, uuid);
    _watches.add(w);
    unawaited(_tryOrder(uuid));
    return w;
  }

  void _unwatch(OrderWatch w) {
    _watches.remove(w);
    if (_isWatched(w.uuid)) return;
    _missing.remove(w.uuid);
    _detailProblems.remove(w.uuid);
  }

  bool _isWatched(String uuid) =>
      _watches.any((OrderWatch w) => w.uuid == uuid);

  Future<void> _tryOrder(String uuid) async {
    try {
      await order(uuid);
    } on PartnerException {
      // The watch shows it; the next read tries again
    }
  }

  /// One page of the orders of [day] (the store's day), the finished ones too. Not kept: a screen that shows several
  /// pages reads them all again with a larger [perPage] (at most 100) when something changed.
  Future<OrderPage> history({
    required DateTime day,
    String? cursor,
    int perPage = 30,
  }) => _api.orders(
    day: day,
    cursor: cursor,
    branchId: branch(),
    perPage: perPage,
  );

  /// Orders whose short code begins with [query], the finished ones too. The text goes as it was typed (a leading `#`
  /// is only how people write a number): the server finds `ORD-1B2C3D` with and without `ORD-`. What cannot be a number
  /// (two dashes, other signs) it refuses with 422.
  Future<OrderPage> search(String query, {String? cursor}) => _api.orders(
    query: query.trim().replaceFirst(RegExp(r'^#\s*'), ''),
    cursor: cursor,
    branchId: branch(),
    perPage: 30,
  );

  /// The read of the refresher: the active orders of every branch and the open screens. Throws what the list threw.
  Future<void> read() async {
    final int request = ++_seq;
    final int generation = _generation;
    final List<PartnerOrder> rows = <PartnerOrder>[];
    try {
      String? cursor;
      // 500 unfinished orders are no restaurant: a cursor that never ends must not hold the alarm up
      for (int page = 0; page < 5; page++) {
        final OrderPage p = await _api.orders(scope: 'active', cursor: cursor);
        rows.addAll(p.orders);
        cursor = p.nextCursor;
        if (cursor == null) break;
      }
    } on PartnerException catch (e) {
      if (generation == _generation) {
        if (e.isForbidden) _takenAway(e);
        _problem = e;
        _notify();
      }
      rethrow;
    }
    if (generation != _generation) throw PartnerException.ended;
    _problem = null;
    _applyList(request, rows);
    await Future.wait(<Future<void>>[
      for (final String uuid in <String>{
        for (final OrderWatch w in _watches) w.uuid,
      })
        _tryOrder(uuid),
    ]);
  }

  void _applyList(int request, List<PartnerOrder> rows) {
    if (request <= _applied) return;
    _applied = request;
    _loaded = true;
    final Set<String> listed = <String>{};
    for (final PartnerOrder o in rows) {
      listed.add(o.uuid);
      if ((_asOf[o.uuid] ?? 0) > request) continue;
      _asOf[o.uuid] = request;
      _left.remove(o.uuid);
      _orders[o.uuid] = o.keepingDetailOf(_orders[o.uuid]);
    }
    for (final String uuid in _orders.keys.toList()) {
      if (listed.contains(uuid) || (_asOf[uuid] ?? 0) > request) continue;
      if (_isWatched(uuid)) {
        _left.add(uuid);
      } else {
        _orders.remove(uuid);
        _left.remove(uuid);
      }
    }
    _asOf.removeWhere(
      (String uuid, int at) => at < request && !_orders.containsKey(uuid),
    );
    _notify();
  }

  void _apply(PartnerOrder o, int asOf) {
    if ((_asOf[o.uuid] ?? 0) > asOf) return;
    _asOf[o.uuid] = asOf;
    _left.remove(o.uuid);
    _missing.remove(o.uuid);
    _orders[o.uuid] = o.keepingDetailOf(_orders[o.uuid]);
    _notify();
  }

  /// The answer to this phone's own change: newer than every read that is still under way. One that comes very late can
  /// be older than what a read has shown since; the server's `updated_at` tells.
  void _applyChange(PartnerOrder o) {
    final DateTime? shown = _orders[o.uuid]?.updatedAt;
    final DateTime? told = o.updatedAt;
    if (shown != null && told != null && shown.isAfter(told)) return;
    _apply(o, ++_seq);
  }

  // --- changing -------------------------------------------------------------------------------------------------

  /// Accepts the order, for a minute if the connection is bad. A second press returns the run that is under way.
  AcceptRun accept(String uuid) {
    final AcceptRun? running = _accepting[uuid];
    if (running != null) return running;
    final int generation = _generation;
    final AcceptRun run = AcceptRun(
      orderUuid: uuid,
      key: _key(),
      send: (String key) => _acceptOnce(uuid, key, generation),
    );
    _accepting[uuid] = run;
    _alarms.deciding(uuid, now: true);
    unawaited(
      run.result.then((AcceptResult r) {
        if (generation != _generation) return;
        _accepting.remove(uuid);
        if (r.outcome == AcceptOutcome.done ||
            r.outcome == AcceptOutcome.byOther ||
            r.outcome == AcceptOutcome.cancelled) {
          _alarms.orderAnswered(uuid);
        }
        _alarms.deciding(uuid, now: false);
        _notify();
        requestRead();
      }),
    );
    _notify();
    return run;
  }

  /// The accept that is under way for the order: a screen opened again finds it.
  AcceptRun? accepting(String uuid) => _accepting[uuid];

  Future<AcceptResult> _acceptOnce(
    String uuid,
    String key,
    int generation,
  ) async {
    try {
      final PartnerOrder o = await _api.setStatus(
        uuid,
        status: OrderStatus.accepted.wire,
        expectStatus: OrderStatus.newOrder.wire,
        key: key,
      );
      if (generation != _generation) throw PartnerException.ended;
      // Also when the minute is over and the run has ended: the screens show it
      _applyChange(o);
      return _accepted(o);
    } on PartnerException catch (e) {
      if (e.isTransient) rethrow;
      if (e.failure != ApiFailure.refused) {
        return const AcceptResult(AcceptOutcome.signedOut);
      }
      if (e.reason != PartnerRefusal.stale) {
        return AcceptResult(AcceptOutcome.refused, error: e);
      }
      if (_isCancelled(e.currentStatus)) {
        return AcceptResult(AcceptOutcome.cancelled, status: e.currentStatus);
      }
      // Further on already (accepted and being cooked): who accepted it is in the detail
      try {
        return _accepted(await order(uuid));
      } on PartnerException catch (e) {
        if (e.isTransient) rethrow;
        return e.failure == ApiFailure.refused
            ? AcceptResult(AcceptOutcome.refused, error: e)
            : const AcceptResult(AcceptOutcome.signedOut);
      }
    }
  }

  AcceptResult _accepted(PartnerOrder o) {
    if (_isCancelled(o.statusCode)) {
      return AcceptResult(
        AcceptOutcome.cancelled,
        status: o.statusCode,
        order: o,
      );
    }
    final PersonRef? by = o.detail?.acceptedBy;
    return AcceptResult(
      by == null || by.id == (me() ?? by.id)
          ? AcceptOutcome.done
          : AcceptOutcome.byOther,
      by: by,
      status: o.statusCode,
      order: o,
    );
  }

  static bool _isCancelled(String? status) =>
      OrderStatus.fromWire(status)?.isCancellation ?? false;

  /// The next step of an accepted order ([PartnerOrder.nextSteps]). Sent once, with the status the person sees: 409
  /// `stale` when it is not that any more.
  Future<PartnerOrder> setStatus(String uuid, OrderStatus to) async {
    if (to.isCancellation || to == OrderStatus.accepted) {
      throw ArgumentError.value(to, 'to', 'accept, reject or cancel');
    }
    final PartnerOrder now = find(uuid) ?? await order(uuid);
    return _change(uuid, status: to.wire, expect: now.statusCode);
  }

  /// Rejects a new order that is not paid. A paid one moves money: [cancelPreview] first, then [cancel].
  Future<PartnerOrder> reject(
    String uuid, {
    required String reason,
    String? note,
  }) async {
    final PartnerOrder now = find(uuid) ?? await order(uuid);
    if (now.isPaid) {
      throw StateError('a paid order: cancelPreview, then cancel');
    }
    return _change(
      uuid,
      status: OrderStatus.rejected.wire,
      expect: OrderStatus.newOrder.wire,
      reason: reason,
      note: note,
    );
  }

  /// What cancelling (or, for a new order, rejecting) would do.
  Future<CancelPreview> cancelPreview(String uuid) async {
    final PartnerOrder now = find(uuid) ?? await order(uuid);
    return _api.cancelPreview(
      uuid,
      rejecting: now.status == OrderStatus.newOrder,
    );
  }

  /// Does what [preview] said. [held]: the person held the button for two seconds; without it nothing that gives money
  /// back is sent ([CancelPreview.holdRequired]). The money of the preview goes with it: when it is another one by now,
  /// 409 `stale` brings the new preview ([CancelPreview.renewedBy]) and nothing was cancelled.
  Future<PartnerOrder> cancel(
    CancelPreview preview, {
    required String reason,
    String? note,
    bool held = false,
  }) async {
    if (!preview.allowed) throw StateError('the server does not allow it');
    if (preview.holdRequired && !held) {
      throw StateError('the button must be held');
    }
    return _change(
      preview.orderUuid,
      status: (preview.rejecting ? OrderStatus.rejected : OrderStatus.canceled)
          .wire,
      expect: preview.statusCode,
      reason: reason,
      note: note,
      // A kind of refund this build does not know has no name to send
      refund: preview.refund == RefundRoute.unknown
          ? null
          : preview.refund.code,
      paidAmount: preview.paidAmount,
    );
  }

  Future<List<CourierOption>> couriers({int? branchId}) =>
      _api.couriers(branchId: branchId);

  /// Gives the order to a courier, with the status the person sees: 409 `stale` when it is not that any more.
  Future<PartnerOrder> assignCourier(
    String uuid, {
    required int courierId,
  }) async {
    final PartnerOrder now = find(uuid) ?? await order(uuid);
    try {
      await _api.assignCourier(uuid, courierId, expectStatus: now.statusCode);
    } on PartnerException catch (e) {
      if (e.failure == ApiFailure.refused) unawaited(_tryOrder(uuid));
      rethrow;
    }
    // The answer has another shape
    return order(uuid);
  }

  /// By order: the change that was refused with 409 `busy`, and its key. Nothing was done with it, and the contract wants
  /// the same change again with the same key.
  final Map<String, (String change, String key)> _busy =
      <String, (String, String)>{};

  Future<PartnerOrder> _change(
    String uuid, {
    required String status,
    required String expect,
    String? reason,
    String? note,
    String? refund,
    String? paidAmount,
  }) async {
    final int generation = _generation;
    final String? text = note?.trim();
    final String change = <String?>[
      status,
      expect,
      reason,
      text,
      refund,
      paidAmount,
    ].join('\n');
    final (String change, String key)? busy = _busy.remove(uuid);
    final String key = busy != null && busy.$1 == change ? busy.$2 : _key();
    try {
      final PartnerOrder o = await _api.setStatus(
        uuid,
        status: status,
        expectStatus: expect,
        reason: reason,
        note: text == null || text.isEmpty ? null : text,
        refund: refund,
        paidAmount: paidAmount,
        key: key,
      );
      if (generation != _generation) throw PartnerException.ended;
      _applyChange(o);
      if (expect == OrderStatus.newOrder.wire) _alarms.orderAnswered(uuid);
      requestRead();
      return _orders[uuid] ?? o;
    } on PartnerException catch (e) {
      // Refused: the screen is behind. No answer: the server may have done it. Either way the truth is read
      if (generation == _generation) {
        if (e.reason == PartnerRefusal.busy) _busy[uuid] = (change, key);
        unawaited(_tryOrder(uuid));
        requestRead();
      }
      rethrow;
    }
  }

  /// A UUID v4, made on the phone.
  String _key() {
    final List<int> b = <int>[
      for (int i = 0; i < 16; i++) _random.nextInt(256),
    ];
    b[6] = b[6] & 0x0f | 0x40;
    b[8] = b[8] & 0x3f | 0x80;
    final String hex = <String>[
      for (final int x in b) x.toRadixString(16).padLeft(2, '0'),
    ].join();
    return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-'
        '${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
  }

  /// The person is gone: no order, no customer stays, no answer that is still under way is let in.
  void clear() {
    _generation++;
    final List<AcceptRun> runs = _accepting.values.toList();
    _accepting.clear();
    for (final AcceptRun r in runs) {
      r.cancel(AcceptOutcome.signedOut);
    }
    _watches.clear();
    _busy.clear();
    _drop();
    _problem = null;
    _notify();
  }

  /// `orders.view` was taken away: the customers' names and phones go. An accept under way goes on: it is another right.
  void _takenAway(PartnerException e) {
    _drop();
    for (final OrderWatch w in _watches) {
      _detailProblems[w.uuid] = e;
    }
  }

  void _drop() {
    _orders.clear();
    _asOf.clear();
    _left.clear();
    _missing.clear();
    _detailProblems.clear();
    _loaded = false;
  }

  /// The chosen branch changed.
  void look() => _notify();

  void _notify() {
    if (!_changes.isClosed) _changes.add(null);
  }

  Future<void> dispose() async {
    clear();
    await _changes.close();
  }
}
