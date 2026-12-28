import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:rizqim_api/rizqim_api.dart' show Backoff;

import '../api/courier_api.dart';
import '../models/enums.dart';
import '../models/sync.dart';
import '../queue/courier_action_queue.dart';
import 'server_clock.dart';

/// Why the sender stands still although actions wait. Nothing is ever dropped in any of them.
enum SenderHalt {
  none,

  /// Started from the phone's own copy (`CourierStore.restore`): nothing is sent until `GET /courier/me` has said that
  /// the token is still that of the journal's owner. The actions are taken and shown meanwhile.
  unconfirmed,

  /// 401 (the session ended, `refresh_reused`, a blocked account): the journal waits for the same courier to sign in.
  signIn,

  /// 403 `device_mismatch`: the shift is open on another phone. The app offers to take it over; after that
  /// ([CourierSender.resume]) the queue goes out.
  deviceMismatch,

  /// Another 4xx on the whole request (`courier_app_off`, `not_courier`, a 422 about the envelope, ...): tried again
  /// by itself with the usual back-off, on [CourierSender.flush] and at the next start; for `courier_app_off` and
  /// `not_courier` also as soon as `GET /courier/me` answers again.
  refused,
}

enum FlushState {
  /// Nothing waits.
  empty,

  /// Something waits and will be sent again after [FlushOutcome.retryIn].
  retry,

  /// Standing still ([CourierSender.halt]); [FlushOutcome.retryIn] when it is tried again by itself.
  halted,
}

class FlushOutcome {
  const FlushOutcome(this.state, {this.retryIn, this.error});

  final FlushState state;
  final Duration? retryIn;
  final CourierApiException? error;

  @override
  String toString() => 'FlushOutcome(${state.name}, $retryIn)';
}

/// Sends the journal to `POST /courier/sync` (docs/PHASE7_PLAN.md 7.2).
///
/// * Only the signed-in [owner]'s actions, in `seq` order, at most [batchSize] ops and [maxBodyBytes] per request.
/// * An op is the same in every attempt (no answer, 5xx, 429, a `retry` status), but for one flag: whatever still
///   waits when the sending ends without a final answer goes out as `offline: true` from then on, because the courier
///   went on without the server's word. The server answers a repeated `op_id` with what it stored, so a timeout after
///   it took the op costs nothing.
/// * It stops at the first `retry` (or failed request) and waits 2, 4, 8 ... 60 s with jitter; nothing after it in
///   the journal is sent before it, so the order per delivery holds across batches.
/// * 401 and 403 keep the journal ([SenderHalt]). A batch refused for its shape (422, 413) is sent op by op; an op
///   refused alone, with every error about the op itself (`ops.…`), is closed as rejected `validation` (an issue the
///   courier sees), the rest goes on. Any other 422 says nothing about the actions: the sender halts, nothing closes.
/// * A status this build does not know keeps the op waiting; after three such answers in one run it is closed as
///   rejected `unknown_status` (visible), so one op cannot hold the queue for ever.
class CourierSender {
  CourierSender({
    required this.api,
    required this.queue,
    required this.clock,
    required this.deviceUuid,
    this.mark,
    this.onAnswer,
    this.onSettled,
    this.onChanged,
    this.batchSize = 50,
    this.maxBodyBytes = 60 * 1024,
    this.autoRetry = true,
    Random? random,
  }) : backoff = Backoff(
         initial: const Duration(seconds: 2),
         maxDelay: const Duration(seconds: 60),
         random: random,
       );

  final CourierApi api;
  final CourierActionQueue queue;
  final ServerClock clock;
  final String Function() deviceUuid;

  /// The server's answer to a batch, before the actions leave the queue: the store takes the server's deliveries
  /// first, so a screen never sees the state from before the action again.
  /// `asked`: what [mark] gave when the batch left.
  final void Function(CourierOwner owner, SyncResponse response, int asked)?
  onAnswer;

  /// The store's counter of requests and changes (which of two answers is the newer one).
  final int Function()? mark;

  /// These actions have their final outcome (written to the disk). `response`: `null` when the app closed them itself.
  final void Function(
    CourierOwner owner,
    List<QueuedAction> actions,
    SyncResponse? response,
  )?
  onSettled;

  /// Sending began or ended.
  final void Function()? onChanged;

  /// The contract takes 1-50 ops.
  final int batchSize;

  /// The server takes 64 KB; the rest is room for the envelope.
  final int maxBodyBytes;

  /// Schedules the next attempt itself (a timer). Off: the caller drives [flush] (tests).
  final bool autoRetry;
  final Backoff backoff;

  CourierOwner? _owner;

  /// Grows with every sign-in and sign-out: what comes back for an earlier session decides nothing about this one.
  int _session = 0;
  SenderHalt _halt = SenderHalt.none;
  CourierApiException? _haltError;
  int _failures = 0;
  bool _online = false;
  ApiFailure? _unanswered;
  bool _waitsForNetwork = false;

  /// A good read has sent the queue once although only the sending fails: the next good read says nothing new.
  bool _triedOnRead = false;
  bool _again = false;

  /// Ops up to this `seq` go one by one (a batch with them was refused for its shape).
  int _singleUpTo = -1;
  Future<FlushOutcome>? _running;
  Timer? _timer;
  DateTime? _notBefore;
  DateTime? _throttledUntil;

  /// Whose actions are sent; `null`: nobody is signed in, nothing is sent.
  CourierOwner? get owner => _owner;
  set owner(CourierOwner? value) {
    _owner = value;
    _session++;
    _halt = SenderHalt.none;
    _haltError = null;
    _failures = 0;
    _unanswered = null;
    _waitsForNetwork = false;
    _triedOnRead = false;
    _notBefore = null;
    _throttledUntil = null;
    _timer?.cancel();
    _timer = null;
  }

  SenderHalt get halt => _halt;
  CourierApiException? get haltError => _haltError;
  bool get sending => _running != null;

  /// The last request (a read or a batch) was answered: `false` before the first answer of this process, after no
  /// answer, 5xx and 429, and while the sender stands still. An action pressed while this is false is an offline op.
  bool get online => _online && _halt == SenderHalt.none;

  /// Why the last request got no answer; `null`: it got one, or there was none yet in this session.
  ApiFailure? get unanswered => _unanswered;

  /// When the next attempt is due; `null`: nothing scheduled.
  DateTime? get nextAttemptAt => _notBefore;

  /// Another request found the server: a queue that waits for the network goes out at once when the connection is back.
  /// Once: while the reads go well and only the sending fails, its back-off stands.
  void reached() {
    _online = true;
    _unanswered = null;
    if (_waitsForNetwork && !_triedOnRead) {
      _triedOnRead = true;
      kick();
    }
  }

  /// Another request got no answer to go on with.
  void notReached(ApiFailure why) {
    _online = false;
    _unanswered = why;
    _triedOnRead = false;
  }

  /// After a start from the phone's copy: [SenderHalt.unconfirmed] until [confirmOwner].
  void awaitOwner() => _halt = SenderHalt.unconfirmed;

  /// The server has named the [owner] as the one the token belongs to.
  void confirmOwner() {
    if (_halt != SenderHalt.unconfirmed) return;
    _halt = SenderHalt.none;
    kick();
  }

  /// The courier did something, or a reason to wait is gone: send now (a 429's `Retry-After` is still honoured).
  void kick() {
    if (_owner == null || _halt != SenderHalt.none) return;
    final DateTime? throttled = _throttledUntil;
    if (throttled != null && clock.device().isBefore(throttled)) return;
    unawaited(flush());
  }

  /// The reason to stand still may be gone (signed in, shift taken over, `me` answers again).
  void resume() {
    // Only the server's word on who this is ends that ([confirmOwner])
    if (_halt == SenderHalt.unconfirmed) return;
    _halt = SenderHalt.none;
    _haltError = null;
    kick();
  }

  /// Sends until the queue is empty, something must wait, or the server refuses the caller. One at a time: a second
  /// call joins the first, which then looks at the queue once more.
  Future<FlushOutcome> flush() {
    _again = true;
    return _running ??= _flush();
  }

  Future<FlushOutcome> _flush() async {
    _timer?.cancel();
    _timer = null;
    onChanged?.call();
    FlushOutcome outcome;
    try {
      do {
        _again = false;
        outcome = await _drain();
      } while (_again && outcome.state == FlushState.empty);
      if (outcome.state != FlushState.empty) {
        // No final answer for these: the courier goes on without it. Until none is left, in one step with the end below
        for (
          List<String> left = _notMarked();
          left.isNotEmpty;
          left = _notMarked()
        ) {
          await queue.markOffline(left);
        }
      }
      _notBefore = null;
      final Duration? retryIn = outcome.retryIn;
      if (retryIn != null && _owner != null) {
        _notBefore = clock.device().add(retryIn);
        if (autoRetry) _timer = Timer(retryIn, () => unawaited(flush()));
      }
    } finally {
      // In one step with the last look at [_again]: a press in between is never forgotten
      _running = null;
    }
    onChanged?.call();
    return outcome;
  }

  List<String> _notMarked() => <String>[
    if (_owner case final CourierOwner owner)
      for (final QueuedAction a in queue.pending(owner))
        if (!a.offline) a.opId,
  ];

  Future<FlushOutcome> _drain() async {
    while (true) {
      final CourierOwner? owner = _owner;
      final int session = _session;
      if (owner == null) return const FlushOutcome(FlushState.empty);
      if (_halt != SenderHalt.none && _halt != SenderHalt.refused) {
        return FlushOutcome(FlushState.halted, error: _haltError);
      }
      List<QueuedAction> batch = _nextBatch(queue.pending(owner));
      if (batch.isEmpty &&
          queue.pending(owner).any((QueuedAction a) => a.contentUnsure)) {
        await queue.tidy();
        if (_session != session) continue;
        batch = _nextBatch(queue.pending(owner));
        if (batch.isEmpty) return _wait(null);
      }
      if (batch.isEmpty) return const FlushOutcome(FlushState.empty);

      final int asked = mark?.call() ?? 0;
      for (final QueuedAction a in batch) {
        a.maybeSent = true;
      }
      final SyncResponse response;
      try {
        response = await api.sync(
          deviceUuid: deviceUuid(),
          sentAt: clock.now(),
          ops: <SyncOpWire>[for (final QueuedAction a in batch) _wire(a)],
        );
      } on CourierApiException catch (e) {
        if (_session != session) continue;
        final FlushOutcome? stop = await _failed(e, owner, batch);
        if (stop != null) return stop;
        continue;
      }
      // Also for a session that ended meanwhile: the answers are final for these `op_id`s
      clock.observe(response.serverTime);
      final ({Map<String, ActionOutcome> outcomes, bool mustWait}) read =
          _readAnswers(batch, response);
      onAnswer?.call(owner, response, asked);
      final bool written = await _settle(owner, read.outcomes, batch, response);
      if (_session != session) continue;
      _online = true;
      _unanswered = null;
      _waitsForNetwork = false;
      _triedOnRead = false;
      _throttledUntil = null;
      _endRefusal();
      if (!written || read.mustWait) return _wait(null);
      _failures = 0;
    }
  }

  ({Map<String, ActionOutcome> outcomes, bool mustWait}) _readAnswers(
    List<QueuedAction> batch,
    SyncResponse response,
  ) {
    final Map<String, SyncResult> byId = <String, SyncResult>{
      for (final SyncResult r in response.results) r.opId: r,
    };
    final Map<String, ActionOutcome> outcomes = <String, ActionOutcome>{};
    var mustWait = false;
    for (final QueuedAction a in batch) {
      final SyncResult? r = byId[a.opId];
      if (r == null || r.status == SyncStatus.retry) {
        mustWait = true;
      } else if (r.status != SyncStatus.unknown) {
        outcomes[a.opId] = ActionOutcome(
          statusCode: r.statusCode,
          reasonCode: r.reasonCode,
          data: r.data,
          at: clock.device(),
        );
      } else if (++a.unknownAnswers < 3) {
        mustWait = true;
      } else {
        outcomes[a.opId] = ActionOutcome(
          statusCode: SyncStatus.rejected.code,
          reasonCode: SyncRejectReason.unknownStatus.code,
          data: <String, Object?>{'status': r.statusCode},
          at: clock.device(),
          closedHere: true,
        );
      }
    }
    return (outcomes: outcomes, mustWait: mustWait);
  }

  /// `false`: the disk refused the answers. The actions stay waiting and are sent again; the server answers what it
  /// stored.
  Future<bool> _settle(
    CourierOwner owner,
    Map<String, ActionOutcome> outcomes,
    List<QueuedAction> batch,
    SyncResponse? response,
  ) async {
    try {
      await queue.recordOutcomes(outcomes);
    } on Object {
      return false;
    }
    onSettled?.call(owner, <QueuedAction>[
      for (final QueuedAction a in batch)
        if (!a.isPending) a,
    ], response);
    return true;
  }

  /// `null`: go on with the next batch.
  Future<FlushOutcome?> _failed(
    CourierApiException e,
    CourierOwner owner,
    List<QueuedAction> batch,
  ) async {
    if (e.isTransient) return _wait(e);
    _throttledUntil = null;
    if (e.isUnauthorized || e.reason == RefusalReason.deviceInvalid) {
      return _stand(SenderHalt.signIn, e);
    }
    if (e.reason == RefusalReason.deviceMismatch) {
      return _stand(SenderHalt.deviceMismatch, e);
    }
    bool only(bool Function(String key) test) =>
        e.statusCode == 422 && e.errors.isNotEmpty && e.errors.keys.every(test);
    // Nothing of a batch refused for its shape was applied; one of its ops, or their number, is the reason: one by one
    if (batch.length > 1 &&
        (e.statusCode == 413 ||
            only((String k) => k == 'ops' || k.startsWith('ops.')))) {
      _singleUpTo = batch.last.seq;
      return null;
    }
    if (only((String k) => k.startsWith('ops.'))) {
      final bool written = await _settle(
        owner,
        <String, ActionOutcome>{
          batch.single.opId: ActionOutcome(
            statusCode: SyncStatus.rejected.code,
            reasonCode: SyncRejectReason.validation.code,
            // Field names only: the messages may quote the values
            data: <String, Object?>{'fields': e.errors.keys.toList()},
            at: clock.device(),
            closedHere: true,
          ),
        },
        batch,
        null,
      );
      return written ? null : _wait(null);
    }
    return _stand(SenderHalt.refused, e);
  }

  FlushOutcome _stand(SenderHalt halt, CourierApiException e) {
    // Refused is answered
    _unanswered = null;
    _halt = halt;
    _haltError = e;
    return FlushOutcome(
      FlushState.halted,
      error: e,
      retryIn: halt == SenderHalt.refused ? backoff.delay(_failures++) : null,
    );
  }

  /// The server took a batch, or something else is in the way now.
  void _endRefusal() {
    if (_halt != SenderHalt.refused) return;
    _halt = SenderHalt.none;
    _haltError = null;
  }

  FlushOutcome _wait(CourierApiException? e) {
    Duration delay = backoff.delay(_failures++);
    final Duration? asked = e?.retryAfter;
    if (asked != null && asked > delay) delay = asked;
    if (e != null) {
      _endRefusal();
      _waitsForNetwork = e.failure == ApiFailure.network;
      _online = false;
      _unanswered = e.failure;
    }
    _throttledUntil = e?.failure == ApiFailure.rateLimited
        ? clock.device().add(delay)
        : null;
    return FlushOutcome(FlushState.retry, retryIn: delay, error: e);
  }

  /// The head of the queue: by count and by the size of the body.
  List<QueuedAction> _nextBatch(List<QueuedAction> pending) {
    final List<QueuedAction> batch = <QueuedAction>[];
    var bytes = 200; // device_uuid, sent_at, brackets
    for (final QueuedAction a in pending) {
      // The store kicks once the new content is on the disk
      if (a.changing || a.contentUnsure) break;
      bytes += utf8.encode(jsonEncode(_wire(a).toJson())).length + 1;
      final int limit = pending.first.seq <= _singleUpTo ? 1 : batchSize;
      if (batch.isNotEmpty && (batch.length >= limit || bytes > maxBodyBytes)) {
        break;
      }
      batch.add(a);
    }
    return batch;
  }

  SyncOpWire _wire(QueuedAction a) => SyncOpWire(
    opId: a.opId,
    seq: a.seq,
    type: a.typeCode,
    deliveryUuid: a.deliveryUuid,
    occurredAt: a.occurredAtServer(clock.skew),
    offline: a.offline,
    payload: a.payload,
  );
}
