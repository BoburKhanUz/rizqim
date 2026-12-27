/// Why the cashier is warned about the till's clock ([TillClock.issue]).
enum TillClockIssue {
  /// Nothing to say.
  none,

  /// The device clock differs from the server's by more than [TillClock.skewWarn]; times are written by the
  /// server's clock.
  skew,

  /// The device clock was set back (during the shift, or while the app was closed); time went on from where it was.
  setBack,

  /// The device clock differed from what the server last said (it was changed while the till had no connection).
  changed,
}

/// The till's own clock (audit F9: a wrong or jumping device clock gave offline operations wrong times).
///
/// The device's wall clock is whatever the tablet says: hours ahead, hours behind, set by hand in the middle of a
/// shift, reset by a dead battery. This clock is what the offline mode uses instead:
///
/// * **the server's time, learned and kept.** Every answer of the server carries its time ([learn]); the difference
///   to the device clock ([offset]) is kept (on disk, by [SyncStore]) and added from then on, online or not. A
///   difference under [ignoreBelow] is left alone (the header has whole seconds, the answer took a while).
/// * **a monotonic check.** Between two readings the device clock may not fall behind the process's monotonic clock
///   by more than [tolerance]: if it does it was set back, and time goes on from where it was ([TillClockIssue.setBack]).
///   A time already seen ([raiseFloor]: the last contact, the newest queued operation) is never undercut either,
///   also after a restart. The other direction is not judged: a tablet that slept looks exactly like a clock set
///   forward (the monotonic clock stops in sleep), so a forward jump is found at the next contact with the server
///   ([TillClockIssue.changed]) and corrected there.
/// * **a warning, never a refusal** ([warning], [issue]): nothing here stops a sale, a payment or a close.
///
/// What the server does with the times is unchanged (it stays the authority: PosSyncApplier::deviceTime corrects a
/// batch by the difference between its `sent_at` and the server's clock, and clamps). For that the sender needs a
/// `sent_at` on the same clock as the operations it carries: when the server's time changes this clock ([learn]), the
/// operations dated before are on the clock as it was, the ones after on the new one. [frameNow] gives "now" on the
/// clock of an operation by its `seq` ([_epochs]), and a batch never mixes two ([sameFrame]). A set-back that was
/// found changes nothing there: this clock went on, the times before and after are on one line.
class TillClock {
  TillClock({
    DateTime Function()? device,
    Duration Function()? elapsed,
    this.tolerance = const Duration(minutes: 2),
    this.skewWarn = const Duration(minutes: 5),
    this.ignoreBelow = const Duration(seconds: 30),
  }) : _device = device ?? DateTime.now,
       _elapsed = elapsed ?? _processClock() {
    _anchorDevice = (device ?? DateTime.now)();
    _anchorElapsed = _elapsed();
  }

  static Duration Function() _processClock() {
    final Stopwatch watch = Stopwatch()..start();
    return () => watch.elapsed;
  }

  /// The device's wall clock.
  DateTime Function() get device => _device;

  /// Another source for the device clock (the app's own clock, given after the journal was opened): the readings
  /// start again from it. What was known before from the disk or the server ([raiseFloor]) stays.
  set device(DateTime Function() value) {
    if (identical(value, _device)) return;
    _device = value;
    _anchorDevice = value();
    _anchorElapsed = _elapsed();
    _floor = _known;
  }

  DateTime Function() _device;

  // The highest time given by [raiseFloor] (the floor itself also rises with every reading).
  DateTime? _known;
  final Duration Function() _elapsed;

  /// A step of the device clock against the monotonic one (or below a known time) up to this is not a jump.
  final Duration tolerance;

  /// A difference to the server above this is shown to the cashier ([OfflineLimits.clockSkewWarn]).
  Duration skewWarn;

  /// A difference to the server below this is not corrected.
  final Duration ignoreBelow;

  /// The store's last `seq` (which operations a change of the offset applies to).
  int Function() lastSeq = () => 0;

  /// The offset or the warning changed (the store writes the state to disk).
  void Function()? onChanged;

  Duration _offset = Duration.zero;

  // The sum of what the server's time changed in this clock ([learn]). A set-back that was found is not in it: there
  // the device clock moved and this clock went on, so the times it gave before and after are on one line.
  Duration _correction = Duration.zero;

  // The server's time minus the device's as the server last confirmed it ([learn]); zero before. A set-back found
  // since is not in it.
  Duration _confirmed = Duration.zero;
  bool _learned = false;
  TillClockIssue _event = TillClockIssue.none;
  Duration? _eventBy;
  DateTime? _floor;
  late DateTime _anchorDevice;
  late Duration _anchorElapsed;

  /// From which `seq` on (exclusive) which [_correction] was in use; the first entry is the oldest still needed.
  final List<({int afterSeq, Duration offset})> _epochs =
      <({int afterSeq, Duration offset})>[];

  /// The server's time minus the device's.
  Duration get offset => _offset;

  /// The server's time was learned at least once (now or before a restart).
  bool get learned => _learned;

  /// What to tell the cashier; [TillClockIssue.none]: nothing.
  TillClockIssue get issue => _event != TillClockIssue.none
      ? _event
      : (_offset.abs() > skewWarn ? TillClockIssue.skew : TillClockIssue.none);

  /// By how much the clock was set back or changed ([issue] `setBack`, `changed`), or differs (`skew`).
  Duration? get issueBy => switch (issue) {
    TillClockIssue.none => null,
    TillClockIssue.skew => _offset.abs(),
    _ => _eventBy,
  };

  bool get warning => issue != TillClockIssue.none;

  /// The time now: the device clock plus what is known about it.
  DateTime now() {
    final DateTime d = device();
    final Duration e = _elapsed();
    // The device clock fell behind the monotonic one: it was set back
    final Duration behind = _anchorDevice.add(e - _anchorElapsed).difference(d);
    _anchorDevice = d;
    _anchorElapsed = e;
    if (behind > tolerance) _shift(behind, TillClockIssue.setBack);
    DateTime t = d.add(_offset);
    final DateTime? floor = _floor;
    if (floor != null && floor.difference(t) > tolerance) {
      // Before a time this till already saw (the clock was set back while the app was closed)
      _shift(floor.difference(t), TillClockIssue.setBack);
      t = d.add(_offset);
    }
    return t;
  }

  /// The time of a new operation: [now], and never before the last known time (a step back within [tolerance] is
  /// lifted to it without a word).
  DateTime stamp() {
    final DateTime t = now();
    final DateTime? floor = _floor;
    final DateTime at = floor != null && t.isBefore(floor) ? floor : t;
    _floor = at;
    return at;
  }

  /// A time of this clock as the device clock would show it, by what the server last confirmed about the device
  /// clock. For a check made on the device clock itself (the PIN-less resume: "the device clock is not behind what
  /// the till already saw"): a device clock the server knows to be hours behind passes it, one set back since the
  /// last answer of the server does not.
  DateTime onDevice(DateTime at) => at.subtract(_confirmed);

  /// A time this till already saw: [now] never goes below it by more than [tolerance].
  void raiseFloor(DateTime? at) {
    if (at == null) return;
    final DateTime? known = _known;
    if (known == null || at.isAfter(known)) _known = at;
    final DateTime? floor = _floor;
    if (floor == null || at.isAfter(floor)) _floor = at;
  }

  /// The server's time, from an answer that just arrived.
  void learn(DateTime serverTime) {
    // First what this clock can tell by itself (a set-back since the last reading is not a correction by the server)
    final TillClockIssue before = issue;
    now();
    final DateTime d = _anchorDevice;
    Duration next = serverTime.difference(d);
    if (next.abs() < ignoreBelow) next = Duration.zero;
    final Duration delta = next - _offset;
    final bool first = !_learned;
    _learned = true;
    // The server confirmed the time: what happened before is settled (a clock still wrong shows as `skew`)
    _event = TillClockIssue.none;
    _eventBy = null;
    if (delta.abs() >= ignoreBelow) {
      _offset = next;
      _correction += delta;
      _epoch();
      if (!first && delta.abs() > tolerance) {
        _event = TillClockIssue.changed;
        _eventBy = delta.abs();
      }
    }
    _confirmed = _offset;
    // The server's time is the truth: a floor above it came from a wrong clock
    final DateTime? floor = _floor;
    if (floor != null && floor.isAfter(serverTime)) _floor = serverTime;
    final DateTime? known = _known;
    if (known != null && known.isAfter(serverTime)) _known = serverTime;
    if (first || delta.abs() >= ignoreBelow || before != issue) {
      onChanged?.call();
    }
  }

  void _shift(Duration by, TillClockIssue event) {
    _offset += by;
    _event = event;
    _eventBy = by;
    onChanged?.call();
  }

  void _epoch() {
    final int seq = lastSeq();
    if (_epochs.isNotEmpty && _epochs.last.afterSeq == seq) {
      _epochs.removeLast();
    }
    _epochs.add((afterSeq: seq, offset: _correction));
  }

  /// What the server's time had changed in this clock when the operation [seq] was dated.
  Duration correctionAt(int seq) {
    Duration? found;
    for (final ({int afterSeq, Duration offset}) e in _epochs) {
      if (e.afterSeq < seq) found = e.offset;
    }
    // Before the first change kept: the oldest known state (nothing was learned yet: the device clock itself)
    return found ?? _first;
  }

  Duration _first = Duration.zero;

  /// "Now" on the clock the operation [seq] was dated by: the `sent_at` of the batch that carries it.
  DateTime frameNow(int seq) => now().subtract(_correction - correctionAt(seq));

  /// Whether two operations were dated by the same clock (one batch).
  bool sameFrame(int a, int b) =>
      (correctionAt(a) - correctionAt(b)).abs() < ignoreBelow;

  /// Operations up to [seq] are answered: the changes before them are not needed any more.
  void forgetUpTo(int seq) {
    while (_epochs.length > 1 && _epochs[1].afterSeq <= seq) {
      _first = _epochs.removeAt(0).offset;
    }
    if (_epochs.isNotEmpty && _epochs.first.afterSeq <= seq) {
      _first = _epochs.first.offset;
    }
  }

  /// The waiting operations from [firstSeq] on were renumbered by [delta] ([SyncStore.adoptServerSeq]).
  void renumbered(int firstSeq, int delta) {
    for (var i = 0; i < _epochs.length; i++) {
      if (_epochs[i].afterSeq >= firstSeq - 1) {
        _epochs[i] = (
          afterSeq: _epochs[i].afterSeq + delta,
          offset: _epochs[i].offset,
        );
      }
    }
  }

  Map<String, Object?> toJson() => <String, Object?>{
    'offset_ms': _offset.inMilliseconds,
    'correction_ms': _correction.inMilliseconds,
    'confirmed_ms': _confirmed.inMilliseconds,
    'learned': _learned,
    'first_ms': _first.inMilliseconds,
    'event': _event.name,
    'event_ms': _eventBy?.inMilliseconds,
    'epochs': <Object?>[
      for (final ({int afterSeq, Duration offset}) e in _epochs)
        <String, Object?>{
          'after_seq': e.afterSeq,
          'correction_ms': e.offset.inMilliseconds,
        },
    ],
  };

  /// The state kept on disk (an unreadable one is as good as none).
  void restore(Map<String, Object?>? json) {
    if (json == null) return;
    int? n(Object? v) => v is num ? v.toInt() : null;
    final int? offset = n(json['offset_ms']);
    if (offset == null) return;
    _offset = Duration(milliseconds: offset);
    _correction = Duration(milliseconds: n(json['correction_ms']) ?? 0);
    _confirmed = Duration(milliseconds: n(json['confirmed_ms']) ?? 0);
    _learned = json['learned'] == true;
    _first = Duration(milliseconds: n(json['first_ms']) ?? 0);
    _event = TillClockIssue.values.firstWhere(
      (TillClockIssue i) => i.name == json['event'],
      orElse: () => TillClockIssue.none,
    );
    final int? by = n(json['event_ms']);
    _eventBy = by == null ? null : Duration(milliseconds: by);
    _epochs.clear();
    for (final Object? e
        in (json['epochs'] as List<Object?>?) ?? const <Object?>[]) {
      if (e is! Map) continue;
      final int? after = n(e['after_seq']), ms = n(e['correction_ms']);
      if (after == null || ms == null) continue;
      _epochs.add((afterSeq: after, offset: Duration(milliseconds: ms)));
    }
    _anchorDevice = device();
    _anchorElapsed = _elapsed();
  }
}
