import 'dart:async';

import '../api/partner_exception.dart';
import '../clock/server_clock.dart';

/// Something of the store that is read beside the alarms and changed from this phone: one read at a time and never in
/// the alarms' way.
///
/// * An answer that was asked for before a newer change of this phone never puts it back: it is asked for again.
/// * A change without an answer was made or not: [isUnsure] until a read that was asked for after it.
/// * What the server ends by itself (a pause, a timed stop) is read at that moment, and again until it is gone.
/// * Nothing is ever sent again by itself: only the person repeats a change.
class ReadLane {
  ReadLane(
    this._clock, {
    required this.fetch,
    required this.endings,
    required this.timers,
  });

  final ServerClock _clock;

  /// Asks the server; what it returns puts the answer in its place. `all`: something may have changed that is only read
  /// now and then.
  final Future<void Function()> Function({required bool all}) fetch;

  /// The moments (the server's time) at which the server ends something of what is known.
  final Iterable<DateTime> Function() endings;

  /// Off: no timer is ever started (tests).
  final bool timers;

  /// How old an answer may be when nobody says that something changed.
  static const Duration every = Duration(seconds: 50);

  /// The server ends a pause and a timed stop once a minute: until it has, it is asked again this often.
  static const Duration again = Duration(seconds: 10);

  final StreamController<void> _changes = StreamController<void>.broadcast();
  final Map<Object, int> _unsure = <Object, int>{};
  int _generation = 0;
  int _seq = 0;
  int _changedAt = 0;
  bool _due = false;
  bool _wanted = false;
  bool _front = true;
  Duration? _readAt;
  Future<void>? _running;
  Timer? _timer;

  Stream<void> get changes => _changes.stream;

  /// `false`: no answer came yet.
  bool loaded = false;

  /// Why the last read failed; `null`: it did not.
  PartnerException? problem;

  /// The answer to the last change of [what] was lost, and nothing was read since.
  bool isUnsure(Object what) => _unsure.containsKey(what);

  void tell() {
    if (!_changes.isClosed) _changes.add(null);
  }

  /// Something changed on the server: [look] reads.
  void due() => _due = true;

  /// Reads when it is time to; called with every read of the alarms.
  void look() {
    if (!_front) return;
    final Duration? at = _readAt;
    final bool forbidden = problem?.isForbidden ?? false;
    final bool failed = problem != null && !forbidden;
    if ((_due && !forbidden) ||
        failed ||
        at == null ||
        _clock.elapsed - at >= every) {
      unawaited(read());
    }
  }

  /// Reads now; completes when it is done, never with an error: [problem].
  Future<void> read() {
    _wanted = true;
    return _running ??= _run();
  }

  /// Completes when no read is under way.
  Future<void> get settled => _running ?? Future<void>.value();

  Future<void> _run() async {
    final int mine = _generation;
    do {
      _wanted = false;
      final bool all = _due || !loaded;
      _due = false;
      final int request = ++_seq;
      PartnerException? failed;
      void Function()? apply;
      try {
        apply = await fetch(all: all);
      } on PartnerException catch (e) {
        failed = e;
      } on Object catch (e, st) {
        // A mistake of the app; its error report hears of it
        Zone.current.handleUncaughtError(e, st);
        failed = const PartnerException(failure: ApiFailure.unexpected);
      }
      if (mine != _generation) return;
      if (apply != null && request < _changedAt) {
        _wanted = true;
        _due = _due || all;
        continue;
      }
      problem = failed;
      _due = _due || (all && failed != null);
      _readAt = _clock.elapsed;
      if (apply != null) {
        apply();
        loaded = true;
        _unsure.removeWhere((_, int since) => since < request);
      }
      tell();
    } while (_wanted);
    // In one step with the last look at [_wanted]
    _running = null;
    schedule();
  }

  /// Sends a change of [what] and reads after it, whatever the answer was.
  Future<T> change<T>(
    Object what,
    Future<T> Function() send,
    void Function(T answer) apply,
  ) async {
    final int mine = _generation;
    final T answer;
    try {
      answer = await send();
    } on PartnerException catch (e) {
      if (mine == _generation) {
        if (_mayBeDone(e)) {
          _changedAt = _unsure[what] = ++_seq;
          tell();
        }
        unawaited(read());
      }
      rethrow;
    }
    if (mine != _generation) throw PartnerException.ended;
    _changedAt = ++_seq;
    _unsure.remove(what);
    apply(answer);
    tell();
    unawaited(read());
    return answer;
  }

  /// Without an answer of the server the change may have been made; 501: the server does not have it yet.
  static bool _mayBeDone(PartnerException e) =>
      e.isTransient &&
      e.failure != ApiFailure.rateLimited &&
      e.statusCode != 501;

  void setForeground(bool value) {
    if (_front == value) return;
    _front = value;
    _due = true;
    schedule();
  }

  /// The next moment the server ends something. Called again when the clock was set right.
  void schedule() {
    _timer?.cancel();
    _timer = null;
    if (!timers || !_front || !loaded || _running != null) return;
    final DateTime now = _clock.now();
    Duration? next;
    for (final DateTime at in endings()) {
      final Duration left = at.difference(now);
      final Duration wait = left.isNegative
          ? again
          : left + const Duration(seconds: 1);
      if (next == null || wait < next) next = wait;
    }
    if (next != null) _timer = Timer(next, () => unawaited(read()));
  }

  /// Nothing stays, and no answer that is still under way is let in.
  void clear() {
    _generation++;
    _timer?.cancel();
    _timer = null;
    _running = null;
    _wanted = false;
    _due = false;
    _readAt = null;
    _unsure.clear();
    loaded = false;
    problem = null;
    tell();
  }

  Future<void> dispose() async {
    clear();
    await _changes.close();
  }
}
