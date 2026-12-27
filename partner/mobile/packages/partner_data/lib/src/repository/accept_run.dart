import 'dart:async';

import '../api/partner_exception.dart';
import '../models/order.dart';

/// How "Qabul" ended.
enum AcceptOutcome {
  /// The order is accepted, by this person (or by nobody the server names).
  done,

  /// Somebody else of the store was first ([AcceptResult.by]).
  byOther,

  /// The order was cancelled or rejected meanwhile ([AcceptResult.status]).
  cancelled,

  /// No answer for a minute: the server may have done it or not. The next read tells.
  unknown,

  /// The server refused ([AcceptResult.error]).
  refused,

  /// The session ended first.
  signedOut,
}

class AcceptResult {
  const AcceptResult(
    this.outcome, {
    this.by,
    this.status,
    this.order,
    this.error,
  });

  final AcceptOutcome outcome;
  final PersonRef? by;

  /// What the order is now, when the server told.
  final String? status;
  final PartnerOrder? order;
  final PartnerException? error;

  @override
  String toString() => 'AcceptResult(${outcome.name}, $status)';
}

/// One press of "Qabul": the same request is sent until the server answers, for [window], always with one key, and
/// ends in exactly one [result]. A repeat is harmless: the server answers an accepted order with 200 and who did it.
class AcceptRun {
  AcceptRun({
    required this.orderUuid,
    required this.key,
    required this._send,
    this.window = const Duration(seconds: 60),
    this.attemptLimit = const Duration(seconds: 12),
  }) {
    _deadline = Timer(
      window,
      () => _finish(const AcceptResult(AcceptOutcome.unknown)),
    );
    unawaited(_run());
  }

  final String orderUuid;
  final String key;

  /// One attempt; `null`: nothing certain, try again. Throws a transient [PartnerException] for the same.
  final Future<AcceptResult> Function(String key) _send;
  final Duration window;

  /// An attempt without an answer for so long gets a second one next to it; whichever answers first decides.
  final Duration attemptLimit;

  final Completer<AcceptResult> _done = Completer<AcceptResult>();
  late final Timer _deadline;
  int _attempts = 0;

  Future<AcceptResult> get result => _done.future;
  bool get isRunning => !_done.isCompleted;

  /// How many times it was sent: above 1 the screen can say that the connection is bad.
  int get attempts => _attempts;

  static const List<Duration> pauses = <Duration>[
    Duration(seconds: 1),
    Duration(seconds: 2),
    Duration(seconds: 4),
    Duration(seconds: 5),
  ];

  void cancel(AcceptOutcome outcome) => _finish(AcceptResult(outcome));

  void _finish(AcceptResult r) {
    if (_done.isCompleted) return;
    _deadline.cancel();
    _done.complete(r);
  }

  Future<void> _run() async {
    while (isRunning) {
      _attempts++;
      final Completer<Duration?> failed = Completer<Duration?>();
      unawaited(
        _send(key)
            .then(_finish)
            .onError<PartnerException>((PartnerException e, _) {
              if (!failed.isCompleted) failed.complete(e.retryAfter);
            }),
      );
      final Duration? retryAfter = await _orAfter(failed.future, attemptLimit);
      if (!isRunning) return;
      final Duration pause =
          pauses[_attempts > pauses.length ? pauses.length - 1 : _attempts - 1];
      await _orAfter<void>(
        Completer<void>().future,
        retryAfter != null && retryAfter > pause ? retryAfter : pause,
      );
    }
  }

  /// [future], the end of the run or [limit], whichever is first; no timer is left behind.
  Future<T?> _orAfter<T>(Future<T?> future, Duration limit) async {
    final Completer<T?> over = Completer<T?>();
    final Timer timer = Timer(limit, () {
      if (!over.isCompleted) over.complete();
    });
    void end([T? value]) {
      if (!over.isCompleted) over.complete(value);
    }

    unawaited(future.then(end));
    unawaited(result.then((_) => end()));
    final T? value = await over.future;
    timer.cancel();
    return value;
  }
}
