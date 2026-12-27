/// Why the cashier is warned about the till's clock ([TillClock.issue]).
enum TillClockIssue {
  /// Nothing to say.
  none,

  /// The device clock differs from the server's by more than [TillClock.skewWarn]; times are written by the
  /// server's clock.
  skew,

  /// The device clock was set back to a time that cannot be (before the server's last answer plus the time since);
  /// time went on from where it was.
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
/// * **a monotonic check.** Between two readings the device clock is compared with the process's monotonic clock
///   ([tolerance]):
///   - it fell behind: it was set back. If the device clock now shows this till's own time (it was known to be
///     ahead and somebody put it right), or it ran ahead by as much before ([_gaps]: a clock set forward and now put
///     back) and the new reading (device + the difference the server last confirmed) is not before the last moment
///     the server confirmed, the new reading is taken (the stretch before it was the wrong one). Any other step
///     back is not believed: time goes on from where it was ([TillClockIssue.setBack]), so a clock set back never
///     hides how long the till has been without the server (not after a sleep either: the monotonic clock stands
///     still in it).
///   - it ran ahead: a tablet that slept looks exactly like a clock set forward (the monotonic clock stops in
///     sleep), so time follows the device, and the place is remembered ([_gaps]): when a correction of the same
///     size comes later (the clock is put back, or the server answers), the operations dated in between are known
///     to be the wrong ones. The one case told apart at once: a device clock known to be behind that jumps to this
///     till's own time was put right by hand, and the till's time does not move.
///   A time already seen ([raiseFloor]: the last contact, the newest queued operation, the last time this clock
///   gave as of its last write) is not undercut after a restart either: only a remembered run ahead no smaller than
///   the step back (the app was closed for an unknown while) lets the new reading in, and then the operations since
///   that run are the wrong ones, ahead by its size.
/// * **a warning, never a refusal** ([warning], [issue]): nothing here stops a sale, a payment or a close.
///
/// What the server does with the times is unchanged (it stays the authority: PosSyncApplier::deviceTime corrects a
/// batch by the difference between its `sent_at` and the server's clock, and clamps). For that the sender needs a
/// `sent_at` on the same clock as the operations it carries: whenever this clock's time jumps (the server's time
/// learned, a reading taken after a set-back, a wrong stretch recognised), the operations dated before are on the
/// clock as it was, the ones after on the new one. [frameNow] gives "now" on the clock of an operation by its `seq`
/// ([_epochs]), and a batch never mixes two ([sameFrame]): operations dated in a wrong stretch never drag the
/// correct ones with them. A set-back this clock rode out changes nothing there: the times before and after are on
/// one line.
class TillClock {
  TillClock({
    DateTime Function()? device,
    Duration Function()? elapsed,
    this.tolerance = const Duration(minutes: 2),
    this.skewWarn = const Duration(minutes: 5),
    this.ignoreBelow = const Duration(seconds: 30),
    this.matchWindow = const Duration(minutes: 5),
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

  /// A device clock put right by hand lands this close to the true time (a jump is matched with a known difference
  /// within this).
  final Duration matchWindow;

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

  // The last moment the server confirmed (its own time), and the monotonic clock then (of this run: after a restart,
  // the monotonic clock at the start).
  DateTime? _serverAt;
  Duration _serverElapsed = Duration.zero;

  // Where the device clock ran ahead of the monotonic one since the server last answered: sleep, or a clock set
  // forward (after which `seq`, by how much).
  final List<({int afterSeq, Duration by})> _gaps =
      <({int afterSeq, Duration by})>[];
  static const int _keepGaps = 16;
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
    final DateTime expected = _anchorDevice.add(e - _anchorElapsed);
    final Duration ahead = d.difference(expected);
    _anchorDevice = d;
    _anchorElapsed = e;
    if (ahead < -tolerance) {
      _wentBack(d, e, -ahead, expected.add(_offset));
    } else if (ahead > tolerance) {
      _wentAhead(ahead);
    }
    final DateTime t = d.add(_offset);
    final DateTime? floor = _floor;
    if (floor != null && floor.difference(t) > tolerance) {
      // Before a time this till already saw (the clock was changed while the app was closed)
      // (how long the app was closed is not known, so the step back is the jump less that time: a remembered run
      // ahead no smaller than the step is taken for the clock set forward that is now put right)
      final DateTime reading = d.add(_confirmed);
      final int gap = _gapCovering(floor.difference(reading));
      if (gap >= 0 && _afterServer(reading, e)) {
        _offset = _confirmed;
        _jump(reading.difference(floor), gap: gap);
        _settle(reading);
      } else {
        _rideOut(floor.difference(t));
      }
    }
    final DateTime out = d.add(_offset);
    final DateTime? seen = _seen;
    if (seen == null || out.isAfter(seen)) _seen = out;
    // The last time goes to disk now and then while somebody reads the clock (the app in front), so a till that
    // stood a day without writing anything still knows how late it was when it is reopened with the clock set back
    final DateTime? kept = _seenKept;
    if (kept == null) {
      _seenKept = out;
    } else if (out.difference(kept) >= keepSeenEvery) {
      onChanged?.call();
    }
    return out;
  }

  /// The last time this clock gave is written with the state at most this often when nothing else changes it.
  static const Duration keepSeenEvery = Duration(minutes: 15);

  // [_seen] as of the last write of the state ([toJson]).
  DateTime? _seenKept;

  // The store's last `seq` when the state on disk was written, when that state has the last time in it (`null`: a
  // state of the version before, or none).
  int? _seenSeq;

  /// Whether the time of the operation [seq] is already in the last time the state on disk carried ([restore]): it
  /// was stamped before that state was written, and a time of a wrong stretch that was put right since is not in it
  /// any more. `false` for a state without it (the version before): there the operations themselves are the only
  /// word about the time.
  bool keptCovers(int seq) {
    final int? at = _seenSeq;
    return at != null && seq <= at;
  }

  // The highest time this clock gave or was told ([raiseFloor]); kept with the state on disk, so a device clock set
  // back while the app was closed is found even when no operation was written since.
  DateTime? _seen;

  // The latest remembered run ahead that a step back of [back] can be the correction of: no smaller than the step
  // (the app may have been closed in between), and not more than twice it (a night's sleep is not undone by a clock
  // moved a few minutes). -1: none.
  int _gapCovering(Duration back) {
    for (var i = _gaps.length - 1; i >= 0; i--) {
      final Duration by = _gaps[i].by;
      if (back <= by + tolerance && back * 2 >= by) return i;
    }
    return -1;
  }

  // The latest remembered run ahead of the size of [back] (within [matchWindow]); -1: none.
  int _gapMatching(Duration back) {
    for (var i = _gaps.length - 1; i >= 0; i--) {
      if ((_gaps[i].by - back).abs() <= matchWindow) return i;
    }
    return -1;
  }

  // The device clock fell [behind] the monotonic one; [was]: this clock's time had it not.
  void _wentBack(DateTime d, Duration e, Duration behind, DateTime was) {
    if (_offset < -tolerance && (behind + _offset).abs() <= matchWindow) {
      // Known to be ahead, and now it shows this till's time: put right by hand. The till's time does not move
      _offset += behind;
      _confirmed = _offset;
      _event = TillClockIssue.none;
      _eventBy = null;
      onChanged?.call();
      return;
    }
    // A clock set forward before (a remembered run ahead of this size) and now put back: the stretch in between was
    // the wrong one. Any other step back is not believed, whatever the server's last answer allows (the monotonic
    // clock stands still in sleep, so "not before the server's last answer plus the time since" alone would let a
    // clock set back hide how long the till has been without the server)
    final DateTime reading = d.add(_confirmed);
    final int gap = _gapMatching(behind);
    if (gap >= 0 && _afterServer(reading, e)) {
      _offset = _confirmed;
      _jump(reading.difference(was), gap: gap);
      _settle(reading);
      return;
    }
    _rideOut(behind);
  }

  // The device clock ran [by] ahead of the monotonic one.
  void _wentAhead(Duration by) {
    if (_offset > tolerance && (by - _offset).abs() <= matchWindow) {
      // Known to be behind, and now it shows this till's time: put right by hand. The till's time does not move
      _offset -= by;
      _confirmed = _offset;
      _event = TillClockIssue.none;
      _eventBy = null;
      onChanged?.call();
      return;
    }
    // Sleep, or a clock set forward: not told apart here (the time it leads to goes to disk with the state)
    final DateTime t = _anchorDevice.add(_offset);
    final DateTime? seen = _seen;
    if (seen == null || t.isAfter(seen)) _seen = t;
    _gaps.add((afterSeq: lastSeq(), by: by));
    if (_gaps.length > _keepGaps) _gaps.removeAt(0);
    onChanged?.call();
  }

  // Whether [reading] can be the time now: not before the last moment the server confirmed plus the monotonic time
  // since.
  bool _afterServer(DateTime reading, Duration e) {
    final DateTime? at = _serverAt;
    if (at == null) return false;
    final Duration since = e - _serverElapsed;
    return !reading.isBefore(
      at.add(since.isNegative ? Duration.zero : since).subtract(tolerance),
    );
  }

  // The new reading was taken: what was seen in the wrong stretch does not hold it up.
  void _settle(DateTime reading) {
    final DateTime? floor = _floor;
    if (floor != null && floor.isAfter(reading)) _floor = reading;
    final DateTime? known = _known;
    if (known != null && known.isAfter(reading)) _known = reading;
    final DateTime? seen = _seen;
    if (seen != null && seen.isAfter(reading)) _seen = reading;
    _event = TillClockIssue.none;
    _eventBy = null;
    onChanged?.call();
  }

  // The device clock went back and this clock goes on from where it was.
  void _rideOut(Duration by) {
    _offset += by;
    _event = TillClockIssue.setBack;
    _eventBy = by;
    onChanged?.call();
  }

  // This clock's time jumped by [by] (the operations dated before are on the clock as it was). With a remembered run
  // ahead ([gap], or one of the size of the jump): that was a clock set forward, so only the operations since then
  // are on a wrong clock (ahead by the size of that run), the ones before it are on this one.
  void _jump(Duration by, {int gap = -1}) {
    _correction += by;
    final int at = gap >= 0 ? gap : _gapMatching(-by);
    if (at >= 0) {
      final ({int afterSeq, Duration by}) found = _gaps.removeAt(at);
      // What is left of the difference once the run ahead is taken off (the time the app was closed; next to
      // nothing when the jump is the run itself)
      final Duration rest = by + found.by;
      final bool known = _epochs.any(
        (({int afterSeq, Duration offset}) e) => e.afterSeq == found.afterSeq,
      );
      final Duration wrong = correctionAt(found.afterSeq + 1);
      _first += by;
      for (var k = 0; k < _epochs.length; k++) {
        final ({int afterSeq, Duration offset}) e = _epochs[k];
        if (e.afterSeq < found.afterSeq) {
          _epochs[k] = (afterSeq: e.afterSeq, offset: e.offset + by);
        } else if (gap >= 0) {
          _epochs[k] = (afterSeq: e.afterSeq, offset: e.offset + rest);
        }
      }
      if (!known) {
        _epochs
          ..add((
            afterSeq: found.afterSeq,
            offset: gap >= 0 ? wrong + rest : wrong,
          ))
          ..sort(
            (
              ({int afterSeq, Duration offset}) a,
              ({int afterSeq, Duration offset}) b,
            ) => a.afterSeq.compareTo(b.afterSeq),
          );
      }
    }
    _epoch();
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
    final DateTime? seen = _seen;
    if (seen == null || at.isAfter(seen)) _seen = at;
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
      _jump(delta);
      if (!first && delta.abs() > tolerance) {
        _event = TillClockIssue.changed;
        _eventBy = delta.abs();
      }
    }
    _confirmed = _offset;
    _serverAt = serverTime;
    _serverElapsed = _anchorElapsed;
    // (what ran ahead before this answer was sleep, or is corrected now)
    final bool hadGaps = _gaps.isNotEmpty;
    _gaps.clear();
    // The server's time is the truth: a floor above it came from a wrong clock
    final DateTime? floor = _floor;
    if (floor != null && floor.isAfter(serverTime)) _floor = serverTime;
    final DateTime? known = _known;
    if (known != null && known.isAfter(serverTime)) _known = serverTime;
    final DateTime? seen = _seen;
    if (seen != null && seen.isAfter(serverTime)) _seen = serverTime;
    if (first || delta.abs() >= ignoreBelow || before != issue || hadGaps) {
      onChanged?.call();
    }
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

  /// What "now" on the clock of the operation [seq] adds to the device clock: the batch's `sent_at` minus the
  /// tablet's own time (`clock_offset_seconds`: the server still learns the tablet's real difference from it).
  Duration frameOffset(int seq) => _offset - (_correction - correctionAt(seq));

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
    for (var i = 0; i < _gaps.length; i++) {
      if (_gaps[i].afterSeq >= firstSeq - 1) {
        _gaps[i] = (afterSeq: _gaps[i].afterSeq + delta, by: _gaps[i].by);
      }
    }
    final int? seenSeq = _seenSeq;
    if (seenSeq != null && seenSeq >= firstSeq - 1) _seenSeq = seenSeq + delta;
  }

  Map<String, Object?> toJson() {
    _seenKept = _seen;
    return _json();
  }

  Map<String, Object?> _json() => <String, Object?>{
    'offset_ms': _offset.inMilliseconds,
    'correction_ms': _correction.inMilliseconds,
    'confirmed_ms': _confirmed.inMilliseconds,
    'learned': _learned,
    'first_ms': _first.inMilliseconds,
    'event': _event.name,
    'event_ms': _eventBy?.inMilliseconds,
    'server_at_ms': _serverAt?.millisecondsSinceEpoch,
    // (as of this write: the state is written when it changes and never for the time alone)
    'seen_ms': _seen?.millisecondsSinceEpoch,
    // (the operations up to this `seq` were stamped before this write: [keptCovers])
    'seen_seq': _seen == null ? null : lastSeq(),
    'gaps': <Object?>[
      for (final ({int afterSeq, Duration by}) g in _gaps)
        <String, Object?>{
          'after_seq': g.afterSeq,
          'by_ms': g.by.inMilliseconds,
        },
    ],
    'epochs': <Object?>[
      for (final ({int afterSeq, Duration offset}) e in _epochs)
        <String, Object?>{
          'after_seq': e.afterSeq,
          'correction_ms': e.offset.inMilliseconds,
        },
    ],
  };

  // The most a difference or a correction can be (a state on disk with more is not one this clock wrote).
  static const int _maxDurationMs = 100 * 366 * 24 * 3600 * 1000;

  // The latest moment a state on disk can name (the year 5138).
  static const int _maxMomentMs = 100000000000000;

  /// The state kept on disk. Any part that cannot be read (a wrong type, a number no clock gives) is as good as
  /// absent, and without a readable difference the whole state is: this never throws, the till opens whatever the
  /// file says.
  void restore(Map<String, Object?>? json) {
    if (json == null) return;
    int? whole(Object? v, int limit) {
      if (v is! num || !v.isFinite || v.abs() > limit) return null;
      return v.toInt();
    }

    Duration? span(Object? v) {
      final int? ms = whole(v, _maxDurationMs);
      return ms == null ? null : Duration(milliseconds: ms);
    }

    DateTime? moment(Object? v) {
      final int? ms = whole(v, _maxMomentMs);
      return ms == null || ms < 0
          ? null
          : DateTime.fromMillisecondsSinceEpoch(ms, isUtc: true);
    }

    Iterable<Map<Object?, Object?>> rows(Object? v) =>
        v is List ? v.whereType<Map<Object?, Object?>>() : const [];

    final Duration? offset = span(json['offset_ms']);
    if (offset == null) return;
    _offset = offset;
    _correction = span(json['correction_ms']) ?? Duration.zero;
    _confirmed = span(json['confirmed_ms']) ?? Duration.zero;
    _learned = json['learned'] == true;
    _first = span(json['first_ms']) ?? Duration.zero;
    _event = TillClockIssue.values.firstWhere(
      (TillClockIssue i) => i.name == json['event'],
      orElse: () => TillClockIssue.none,
    );
    _eventBy = span(json['event_ms']);
    _epochs.clear();
    for (final Map<Object?, Object?> e in rows(json['epochs'])) {
      final int? after = whole(e['after_seq'], _maxMomentMs);
      final Duration? by = span(e['correction_ms']);
      if (after == null || by == null) continue;
      _epochs.add((afterSeq: after, offset: by));
    }
    _epochs.sort(
      (
        ({int afterSeq, Duration offset}) a,
        ({int afterSeq, Duration offset}) b,
      ) => a.afterSeq.compareTo(b.afterSeq),
    );
    _serverAt = moment(json['server_at_ms']);
    _gaps.clear();
    for (final Map<Object?, Object?> g in rows(json['gaps'])) {
      final int? after = whole(g['after_seq'], _maxMomentMs);
      final Duration? by = span(g['by_ms']);
      if (after == null || by == null) continue;
      _gaps.add((afterSeq: after, by: by));
    }
    final DateTime? seen = moment(json['seen_ms']);
    if (seen != null) {
      raiseFloor(seen);
      _seenSeq = whole(json['seen_seq'], _maxMomentMs);
    }
    _seenKept = _seen;
    _anchorDevice = device();
    _anchorElapsed = _elapsed();
    _serverElapsed = _anchorElapsed;
  }
}
