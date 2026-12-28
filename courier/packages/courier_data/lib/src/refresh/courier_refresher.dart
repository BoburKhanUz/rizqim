import 'dart:async';
import 'dart:math';

import 'package:rizqim_api/rizqim_api.dart' show Backoff;

/// When the lists are read (docs/PHASE7_PLAN.md 7.4).
class RefreshPlan {
  const RefreshPlan({
    this.liveInterval = const Duration(seconds: 60),
    this.pollInterval = const Duration(seconds: 15),
    this.unconditionalEvery = const Duration(seconds: 110),
    this.backoff = const Backoff(
      initial: Duration(seconds: 2),
      maxDelay: Duration(seconds: 60),
    ),
  });

  /// Between reads while the live channel is up.
  final Duration liveInterval;

  /// Between reads while it is not.
  final Duration pollInterval;

  /// At least this often a read goes without `If-None-Match` (a wrong ETag can never hide a change for longer).
  final Duration unconditionalEvery;

  /// After a failed read: 2, 4, 8 ... 60 s with jitter.
  final Backoff backoff;
}

/// How one read ended.
class RefreshResult {
  const RefreshResult.ok() : ok = true, stop = false, retryAfter = null;
  const RefreshResult.failed({this.retryAfter}) : ok = false, stop = false;

  /// The session it read for is over.
  const RefreshResult.stop() : ok = false, stop = true, retryAfter = null;

  final bool ok;
  final bool stop;

  /// 429: the server's `Retry-After`.
  final Duration? retryAfter;
}

/// Runs the reads: one at a time, on a timer, at once on an event or a push or when the app comes to the front.
///
/// * In front: every [RefreshPlan.liveInterval] with the live channel, every [RefreshPlan.pollInterval] without.
/// * In the background no timer runs and nothing but a push reads (the push and the location service's own check wake
///   the courier); coming back to the front reads at once.
/// * Requests that arrive while a read is running are folded into one more read after it.
class CourierRefresher {
  CourierRefresher({
    required this.read,
    required this.isLive,
    this.plan = const RefreshPlan(),
    DateTime Function()? clock,
    Random? random,
    this.timers = true,
  }) : _clock = clock ?? DateTime.now,
       _backoff = Backoff(
         initial: plan.backoff.initial,
         maxDelay: plan.backoff.maxDelay,
         jitter: plan.backoff.jitter,
         random: random ?? plan.backoff.random,
       );

  /// One read of the store; `unconditional`: without the ETags.
  final Future<RefreshResult> Function({required bool unconditional}) read;
  final bool Function() isLive;
  final RefreshPlan plan;
  final DateTime Function() _clock;
  final Backoff _backoff;

  /// Off: no timer is ever started; the caller drives [refreshNow] (tests).
  final bool timers;

  bool _started = false;
  bool _foreground = true;
  bool _again = false;
  bool _againUnconditional = false;
  int _failures = 0;
  Timer? _timer;
  Future<void>? _running;
  DateTime? _lastUnconditional;
  DateTime? _throttledUntil;

  int get failures => _failures;
  bool get running => _running != null;

  /// The delay before the next timed read; `null`: none (background, stopped).
  Duration? nextDelay({Duration? retryAfter}) {
    if (!_started || !_foreground) return null;
    if (_failures > 0) {
      final Duration d = _backoff.delay(_failures - 1);
      return retryAfter != null && retryAfter > d ? retryAfter : d;
    }
    return isLive() ? plan.liveInterval : plan.pollInterval;
  }

  void start() {
    _started = true;
    _failures = 0;
    _throttledUntil = null;
    unawaited(refreshNow(unconditional: true));
  }

  void stop() {
    _started = false;
    _cancel();
  }

  /// An event, a push, a changed `rev`: read now (folded with a read that is running). After a 429 the timed read
  /// does it: a burst of events never beats the server's `Retry-After`. In the background only a push reads
  /// ([inBackground]): what else happens there is read on the way back to the front.
  void request({bool inBackground = false}) {
    if (!_started || !(_foreground || inBackground)) return;
    final DateTime? until = _throttledUntil;
    if (until != null && _clock().isBefore(until)) return;
    unawaited(refreshNow());
  }

  /// The live channel came up (what it missed is read now) or went down (the interval changes).
  void liveChanged() {
    if (isLive()) {
      request();
    } else if (_running == null) {
      _schedule(null);
    }
  }

  void setForeground(bool value) {
    if (_foreground == value) return;
    _foreground = value;
    if (!_started) return;
    if (value) {
      unawaited(refreshNow());
    } else {
      _cancel();
    }
  }

  /// Reads now and completes when this read (and one folded into it) is done.
  Future<void> refreshNow({bool unconditional = false}) {
    _again = true;
    _againUnconditional = _againUnconditional || unconditional;
    return _running ??= _run();
  }

  Future<void> _run() async {
    _cancel();
    late RefreshResult result;
    do {
      final DateTime now = _clock();
      final DateTime? last = _lastUnconditional;
      final bool all =
          _againUnconditional ||
          last == null ||
          now.difference(last) >= plan.unconditionalEvery;
      _again = false;
      _againUnconditional = false;
      try {
        result = await read(unconditional: all);
      } on Object catch (e, st) {
        // A mistake in a listener must not end the polling; the app's error report hears of it
        Zone.current.handleUncaughtError(e, st);
        result = const RefreshResult.failed();
      }
      if (result.ok) {
        _failures = 0;
        if (all) _lastUnconditional = now;
      } else if (!result.stop) {
        _failures++;
        if (all) _againUnconditional = true;
      }
      // A session that ended counts for nothing: the next one may have started meanwhile
    } while (_again && _started && (result.ok || result.stop));
    _throttledUntil = result.retryAfter == null
        ? null
        : _clock().add(result.retryAfter!);
    // In one step with the last look at [_again]
    _running = null;
    _schedule(result.retryAfter);
  }

  void _cancel() {
    _timer?.cancel();
    _timer = null;
  }

  void _schedule(Duration? retryAfter) {
    _cancel();
    if (!timers) return;
    final Duration? delay = nextDelay(retryAfter: retryAfter);
    if (delay == null) return;
    _timer = Timer(delay, () => unawaited(refreshNow()));
  }
}
