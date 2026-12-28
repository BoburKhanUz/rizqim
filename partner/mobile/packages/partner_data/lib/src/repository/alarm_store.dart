import 'dart:async';

import '../alerts/alert_models.dart';
import '../clock/server_clock.dart';
import '../models/enums.dart';

/// An alarm that needs no sound and no answer any more.
class AlarmClosed {
  const AlarmClosed(this.alertId, this.orderUuid, this.state);
  final int alertId;

  /// Empty: only an event told of it, the alarm was never in a list here.
  final String orderUuid;

  /// `unknown`: it is just not in the list any more.
  final AlertState state;
}

/// The alarms of the store that wait for an answer.
///
/// One rule decides everything: `GET /staff/alerts` is the truth, and only the newest one. Rows come from lists alone;
/// an event or a push only says "read", except that `alert.closed` stops the sound at once. Then:
/// * a list whose request started before the last applied one's is thrown away, however late it comes;
/// * within an alarm an older `version` never replaces a newer one;
/// * a closed alarm (its closing raised the version) comes back only with a higher version;
/// * after this phone's own answer, lists asked for before it no longer count for that order;
/// * what a newer list lacks is gone, and what it has rings, whatever was thought before, unless the list itself says
///   that it is not for this person (`ring`): no memory here can keep an alarm silent for good.
class AlarmStore {
  AlarmStore({required this.clock, this.timers = true});

  final ServerClock clock;

  /// Off: no timer wakes [changes] at the moment an alarm starts or stops to sound (tests ask [sounding]).
  final bool timers;

  final Map<int, OpenAlert> _rows = <int, OpenAlert>{};
  final Map<int, int> _closed = <int, int>{};
  final Map<String, int> _answered = <String, int>{};
  final Set<int> _muted = <int>{};

  /// Rung by a push although their row says "not for this person": the last request sent by then.
  final Map<int, int> _called = <int, int>{};
  final Set<String> _deciding = <String>{};
  int _seq = 0;
  int _applied = 0;
  int? _storeId;
  Timer? _timer;

  final StreamController<void> _changes = StreamController<void>.broadcast();
  final StreamController<AlarmClosed> _closedEvents =
      StreamController<AlarmClosed>.broadcast();

  /// Something of [open] or [sounding] changed: read them again.
  Stream<void> get changes => _changes.stream;

  Stream<AlarmClosed> get closed => _closedEvents.stream;

  /// The alarms that wait for an answer, the oldest first.
  List<OpenAlert> get open => _rows.values.toList()..sort(_oldestFirst);

  static int _oldestFirst(OpenAlert a, OpenAlert b) {
    final DateTime? x = a.startedAt, y = b.startedAt;
    final int byTime = x == null || y == null ? 0 : x.compareTo(y);
    return byTime != 0 ? byTime : a.id.compareTo(b.id);
  }

  OpenAlert? ofOrder(String orderUuid) {
    for (final OpenAlert a in _rows.values) {
      if (a.orderUuid == orderUuid) return a;
    }
    return null;
  }

  /// Those that must be heard now: the server says that they are for this person ([OpenAlert.ring]), the phones' turn has
  /// come and has not run out by the server's clock, the person did not mute it here and is not just accepting the
  /// order.
  List<OpenAlert> get sounding {
    final DateTime now = clock.now();
    return <OpenAlert>[
      for (final OpenAlert a in open)
        if ((a.ring || _called.containsKey(a.id)) &&
            !_muted.contains(a.id) &&
            !_deciding.contains(a.orderUuid) &&
            !(a.phoneRingAt?.isAfter(now) ?? false) &&
            (a.ringUntil?.isAfter(now) ?? true))
          a,
    ];
  }

  bool isMuted(int alertId) => _muted.contains(alertId);

  /// The number of a list request, taken when it is sent.
  int beginList() => ++_seq;

  /// `false`: the answer is older than what is shown and was thrown away.
  bool applyList(int request, List<OpenAlert> rows) {
    if (request <= _applied) return false;
    _applied = request;
    _decided(request);
    final Map<int, OpenAlert> next = <int, OpenAlert>{};
    for (final OpenAlert a in rows) {
      if (a.stateOf != AlertState.ringing) continue;
      if (_storeId != null && a.storeId != _storeId) continue;
      final int? closed = _closed[a.id];
      if (closed != null && a.version <= closed) continue;
      final int? answered = _answered[a.orderUuid];
      if (answered != null && request <= answered) continue;
      final OpenAlert? old = _rows[a.id];
      next[a.id] = old != null && old.version > a.version ? old : a;
    }
    // No list from before the answer can be applied any more
    _answered.removeWhere((_, int at) => at < request);
    final List<OpenAlert> gone = <OpenAlert>[
      for (final OpenAlert a in _rows.values)
        if (!next.containsKey(a.id)) a,
    ];
    _rows
      ..clear()
      ..addAll(next);
    for (final OpenAlert a in gone) {
      _forget(a, AlertState.unknown);
    }
    _notify();
    return true;
  }

  /// The server answered "as before" (304) to [request]: whatever was asked for earlier is older than what is shown.
  void confirm(int request) {
    if (request > _applied) _applied = request;
    if (_decided(request)) _notify();
  }

  /// The server said that the alarm is closed ([version]: the one its closing made).
  void close(int alertId, int version, AlertState state) {
    if (alertId <= 0 || state == AlertState.ringing) return;
    final int known = _closed.remove(alertId) ?? 0;
    _closed[alertId] = version > known ? version : known;
    // Only what may still come late is of use
    while (_closed.length > _closedKept) {
      _closed.remove(_closed.keys.first);
    }
    final OpenAlert? row = _rows[alertId];
    if (row == null) {
      if (version > known) {
        _closedEvents.add(AlarmClosed(alertId, '', state));
      }
      return;
    }
    if (row.version > version) return;
    _rows.remove(alertId);
    _forget(row, state);
    _notify();
  }

  static const int _closedKept = 500;

  /// This phone's own answer went through: the order was accepted, rejected or cancelled.
  void orderAnswered(String orderUuid) {
    _answered[orderUuid] = _seq;
    final OpenAlert? row = ofOrder(orderUuid);
    if (row == null) return;
    _rows.remove(row.id);
    _forget(row, AlertState.acked);
    _notify();
  }

  /// While the person's "accept" is on its way the alarm is quiet; with no result it is heard again.
  void deciding(String orderUuid, {required bool now}) {
    if (now ? _deciding.add(orderUuid) : _deciding.remove(orderUuid)) _notify();
  }

  /// A push rang this very phone for it: the server's word too, and newer than a row that says "not for this person"
  /// (nobody answered, now it is their turn). It sounds from now on; the next list decides.
  void called(int alertId) {
    if (_rows[alertId]?.ring ?? true) return;
    _called[alertId] = _seq;
    _notify();
  }

  /// The answer to [request] says who hears what: it is newer than the pushes that came before it was asked for.
  bool _decided(int request) {
    final int before = _called.length;
    _called.removeWhere((int _, int at) => at < request);
    return _called.length != before;
  }

  void muteHere(int alertId) {
    if (_rows.containsKey(alertId) && _muted.add(alertId)) _notify();
  }

  /// The store of the account: an alarm of another one is not shown.
  void belongTo(int storeId) {
    _storeId = storeId;
    final int before = _rows.length;
    _rows.removeWhere((_, OpenAlert a) => a.storeId != storeId);
    if (_rows.length != before) _notify();
  }

  /// The person is gone: nothing of the store stays. Lists that are still under way are thrown away.
  void clear() {
    final List<OpenAlert> gone = _rows.values.toList();
    _rows.clear();
    _closed.clear();
    _answered.clear();
    _muted.clear();
    _called.clear();
    _deciding.clear();
    _storeId = null;
    _applied = _seq;
    for (final OpenAlert a in gone) {
      _forget(a, AlertState.unknown);
    }
    _notify();
  }

  /// The clock moved: what sounds is worked out again.
  void look() => _notify();

  void _forget(OpenAlert a, AlertState state) {
    _muted.remove(a.id);
    _called.remove(a.id);
    if (!_closedEvents.isClosed) {
      _closedEvents.add(AlarmClosed(a.id, a.orderUuid, state));
    }
  }

  void _notify() {
    if (_changes.isClosed) return;
    _changes.add(null);
    _arm();
  }

  /// Wakes [changes] when the next alarm starts or stops to sound.
  void _arm() {
    _timer?.cancel();
    _timer = null;
    if (!timers) return;
    final DateTime now = clock.now();
    DateTime? next;
    for (final OpenAlert a in _rows.values) {
      for (final DateTime? t in <DateTime?>[a.phoneRingAt, a.ringUntil]) {
        if (t != null && t.isAfter(now) && (next == null || t.isBefore(next))) {
          next = t;
        }
      }
    }
    if (next == null) return;
    // A hair later, so that the moment has come by [ServerClock.now] too
    _timer = Timer(
      next.difference(now) + const Duration(milliseconds: 5),
      _notify,
    );
  }

  Future<void> dispose() async {
    _timer?.cancel();
    await _changes.close();
    await _closedEvents.close();
  }
}
