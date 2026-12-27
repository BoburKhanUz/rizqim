/// The server's time on a phone whose own clock may be wrong or be changed while the app runs.
///
/// Every answer tells the time (`server_time`, else the `Date` header); from there the time goes on by a counter that
/// nobody can set ([Stopwatch]), not by the phone's clock. Before the first answer the phone's clock is all there is.
/// The counter may stand still while the phone sleeps: coming back to the front reads at once and sets it right.
class ServerClock {
  ServerClock({DateTime Function()? phone, Duration Function()? elapsed})
    : _phone = phone ?? DateTime.now,
      _elapsed = elapsed ?? _stopwatch();

  static Duration Function() _stopwatch() {
    final Stopwatch w = Stopwatch()..start();
    return () => w.elapsed;
  }

  final DateTime Function() _phone;
  final Duration Function() _elapsed;
  DateTime? _server;
  Duration _at = Duration.zero;

  /// Fires when what is known of the time moved by more than a second: whatever waits for a moment looks again.
  void Function()? onJump;

  bool get isKnown => _server != null;

  /// The counter: how long the app runs.
  Duration get elapsed => _elapsed();

  /// The server's time now, UTC.
  DateTime now() {
    final DateTime? server = _server;
    return server == null ? _phone().toUtc() : server.add(_elapsed() - _at);
  }

  /// How far the phone's clock is ahead of the server's; `null`: not known yet.
  Duration? get phoneAhead =>
      _server == null ? null : _phone().toUtc().difference(now());

  /// The server wrote [serverTime] into an answer that arrived now, at most [took] later: its time now is somewhere in
  /// between. What was known stays when it fits in there, so a slow answer does not put the clock back.
  void observe(DateTime serverTime, {Duration took = Duration.zero}) {
    final DateTime earliest = serverTime.toUtc();
    final DateTime latest = earliest.add(took);
    final DateTime before = now();
    DateTime next = before;
    if (!isKnown || before.isBefore(earliest)) {
      next = earliest;
    } else if (before.isAfter(latest)) {
      next = latest;
    }
    _server = next;
    _at = _elapsed();
    if (next.difference(before).abs() > const Duration(seconds: 1)) {
      onJump?.call();
    }
  }
}
