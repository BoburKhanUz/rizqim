/// The phone's clock and what the server last said about the time.
///
/// Every answer that carries `server_time` (`GET /courier/me`, `POST /courier/sync`) is [observe]d; [skew] is server
/// time minus phone time. The app uses it for what it shows (offer countdown, waiting times) and for the times it
/// sends: `occurred_at` of an op is the press by the phone's clock plus the skew known at the press, `sent_at` is the
/// phone's clock plus the skew known now. Both are then in the server's time, so the server's own correction
/// (`server now - sent_at`, docs/PHASE7_PLAN.md 5.2) is about zero, and a phone whose clock was changed between the
/// press and the sending still reports the right moment. While no skew is known both go out by the phone's clock
/// and the server's correction does the whole work.
class ServerClock {
  ServerClock({DateTime Function()? device, Duration? skew})
    : _device = device ?? DateTime.now,
      _skew = skew; // ignore: prefer_initializing_formals

  final DateTime Function() _device;
  Duration? _skew;

  /// Called when the skew changes (the store keeps it for the next start).
  void Function()? onChanged;

  Duration? get skew => _skew;
  int? get skewMs => _skew?.inMilliseconds;

  /// The phone's clock, UTC.
  DateTime device() => _device().toUtc();

  /// The server's time as far as the phone knows.
  DateTime now() => device().add(_skew ?? Duration.zero);

  void observe(DateTime? serverTime) {
    if (serverTime == null) return;
    final Duration next = serverTime.toUtc().difference(device());
    final bool changed =
        _skew == null || (next - _skew!).abs() > const Duration(seconds: 1);
    _skew = next;
    if (changed) onChanged?.call();
  }
}
