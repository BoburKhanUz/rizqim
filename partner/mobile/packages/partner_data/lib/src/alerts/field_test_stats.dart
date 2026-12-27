import 'receipt_journal.dart';
import 'time_fix.dart';

/// The field test's numbers (docs/PHASE8_PLAN.md 4.8), computed from the receipt journal and from nothing else:
/// every number is a count of lines the alert module wrote when a push really arrived. A ring the screen made on
/// the phone itself (`local`) is never counted as a delivery.
///
/// What the journal cannot know is not claimed: whether a sound was heard by a person (somebody writes that
/// down), and a push that never arrived at all (the server's side of the test knows how many it sent; here only a
/// gap inside an alert's received `seq` shows a lost repeat).
///
/// Times. The phone's wall clock is never trusted: a delay is counted only when a [TimeFix] turns the receipt's
/// count since boot into the server's time. Every other timed receipt is `clock_suspect` and is in no "within"
/// number.
class FieldTestStats {
  const FieldTestStats({
    required this.pushes,
    required this.rings,
    required this.rang,
    required this.inaudible,
    required this.blocked,
    required this.silentDnd,
    required this.silentFront,
    required this.silentCall,
    required this.muted,
    required this.duplicates,
    required this.afterStop,
    required this.stops,
    required this.rejected,
    required this.errors,
    required this.notShown,
    required this.high,
    required this.normal,
    required this.downgraded,
    required this.v2Started,
    required this.v2Playing,
    required this.v2Unheard,
    required this.v2Volume0,
    required this.v2Silenced,
    required this.v2InCall,
    required this.v2Refused,
    required this.v2Failed,
    required this.v2Timeouts,
    required this.seenUnwritable,
    required this.withEngine,
    required this.withoutEngine,
    required this.alerts,
    required this.missingRepeats,
    required this.timed,
    required this.clockSuspect,
    required this.within10s,
    required this.within15s,
    required this.within30s,
    required this.medianDelay,
    required this.maxDelay,
    required this.local,
    required this.unreadable,
    required this.first,
    required this.last,
    this.fix,
  });

  /// [fix]: the measurement of the server's time made when the journal was read (at share and at send); without
  /// one no delay is counted.
  factory FieldTestStats.of(ReceiptJournal journal, {TimeFix? fix}) {
    final List<Receipt> fcm = <Receipt>[
      for (final Receipt r in journal.receipts)
        if (r.isFcm) r,
    ];
    // a ring or a test: the pushes that are meant to make a sound
    final List<Receipt> rings = <Receipt>[
      for (final Receipt r in fcm)
        if (r.event == 'ring' || r.event == 'test') r,
    ];
    int count(Iterable<Receipt> of, bool Function(Receipt) test) =>
        of.where(test).length;
    // the notes of the fallback service, by the receipt they belong to
    final Map<String, Set<String>> noted = <String, Set<String>>{};
    for (final ReceiptNote n in journal.notes) {
      (noted[n.note] ??= <String>{}).add('${n.alertId}/${n.seq}');
    }
    bool has(String note, Receipt r) =>
        noted[note]?.contains('${r.alertId}/${r.seq}') ?? false;
    final List<Receipt> pending = <Receipt>[
      for (final Receipt r in rings)
        if (r.outcome == 'v2_pending') r,
    ];
    final Map<String, Set<int>> seqs = <String, Set<int>>{};
    for (final Receipt r in rings) {
      if (r.event == 'ring') {
        (seqs[r.alertId] ??= <int>{}).add(r.seq);
      }
    }
    int missing = 0;
    for (final Set<int> seen in seqs.values) {
      final int top = seen.reduce((int a, int b) => a > b ? a : b);
      final int bottom = seen.reduce((int a, int b) => a < b ? a : b);
      // Only between the first and the last number that arrived: what came before the first one may never have
      // been meant for this phone (it was signed out, or off), and nobody knows what came after the last
      missing += top - bottom + 1 - seen.length;
    }
    // Only pushes that carried a readable `sent_at`, and only new ones: a duplicate's delay is not a delivery time
    final List<Receipt> timedRings = <Receipt>[
      for (final Receipt r in rings)
        if (r.sentAt != null &&
            r.outcome != 'duplicate' &&
            r.outcome != 'stopped')
          r,
    ];
    final List<Duration> delays = <Duration>[
      for (final Receipt r in timedRings) ?fix?.delay(r),
    ]..sort();
    int within(int seconds) =>
        delays.where((Duration d) => d <= Duration(seconds: seconds)).length;
    final int playing = count(pending, (Receipt r) => has('v2_playing', r));
    return FieldTestStats(
      pushes: fcm.length,
      rings: rings.length,
      rang:
          count(rings, (Receipt r) => r.outcome == 'rang') +
          count(pending, (Receipt r) => r.shown && has('v2_playing', r)),
      inaudible: count(rings, (Receipt r) => r.outcome == 'inaudible'),
      blocked: count(rings, (Receipt r) => r.outcome == 'blocked'),
      silentDnd: count(rings, (Receipt r) => r.outcome == 'silent_dnd'),
      silentFront: count(rings, (Receipt r) => r.outcome == 'silent_front'),
      silentCall: count(rings, (Receipt r) => r.outcome == 'silent_call'),
      muted: count(rings, (Receipt r) => r.outcome == 'muted'),
      duplicates: count(rings, (Receipt r) => r.outcome == 'duplicate'),
      afterStop: count(rings, (Receipt r) => r.outcome == 'stopped'),
      stops: count(fcm, (Receipt r) => r.event == 'stop'),
      rejected: count(
        fcm,
        (Receipt r) => r.outcome == 'bad' || r.outcome == 'unknown',
      ),
      errors: count(fcm, (Receipt r) => r.outcome == 'error'),
      notShown: count(
        rings,
        (Receipt r) =>
            !r.shown &&
            (r.outcome == 'blocked' ||
                r.outcome == 'muted' ||
                r.outcome == 'v2_pending' ||
                r.outcome.startsWith('silent_')),
      ),
      high: count(fcm, (Receipt r) => r.priority == 'high'),
      normal: count(fcm, (Receipt r) => r.priority != 'high'),
      downgraded: count(fcm, (Receipt r) => r.downgraded),
      v2Started: count(rings, (Receipt r) => r.v2 == 1),
      v2Playing: playing,
      v2Unheard: pending.length - playing,
      v2Volume0: _notes(journal, 'v2_volume0'),
      v2Silenced: _notes(journal, 'v2_silenced'),
      v2InCall: _notes(journal, 'v2_in_call'),
      v2Refused:
          count(rings, (Receipt r) => r.v2 == 2) +
          _notes(journal, 'v2_refused'),
      v2Failed: _notes(journal, 'v2_failed'),
      v2Timeouts: _notes(journal, 'v2_timeout'),
      seenUnwritable: _notes(journal, 'seen_unwritable'),
      withEngine: count(fcm, (Receipt r) => r.flutter),
      withoutEngine: count(fcm, (Receipt r) => !r.flutter),
      alerts: seqs.length,
      missingRepeats: missing,
      timed: delays.length,
      clockSuspect: timedRings.length - delays.length,
      within10s: within(10),
      within15s: within(15),
      within30s: within(30),
      medianDelay: delays.isEmpty ? null : delays[delays.length ~/ 2],
      maxDelay: delays.isEmpty ? null : delays.last,
      local: journal.receipts.length - fcm.length,
      unreadable: journal.unreadable,
      first: fcm.isEmpty ? null : fcm.first.receivedAt,
      last: fcm.isEmpty ? null : fcm.last.receivedAt,
      fix: fix,
    );
  }

  static int _notes(ReceiptJournal journal, String note) =>
      journal.notes.where((ReceiptNote n) => n.note == note).length;

  /// Every alert push FCM delivered (rings, tests, stops, unreadable ones).
  final int pushes;

  /// Rings and tests delivered.
  final int rings;

  /// ... that could be heard: the alarm notification was shown on a channel that still rings, at a volume above
  /// zero (V1), or the fallback service's player really played under a shown notification (V2).
  final int rang;

  /// ... shown, but not audible: the channel was lowered or lost its sound, or the volume was at zero.
  final int inaudible;

  /// ... not shown at all: notifications or the channel are switched off (the permission was refused).
  final int blocked;

  /// ... shown silently because Do Not Disturb was on.
  final int silentDnd;

  /// ... shown silently because the app was in front and rings by itself.
  final int silentFront;

  /// ... shown without the V2 sound because a phone call was on.
  final int silentCall;

  /// ... of an alert muted on this phone: its quiet notification stayed.
  final int muted;

  /// ... dropped: the same or an older `seq` of an alert.
  final int duplicates;

  /// ... dropped: a ring that came after its alert was stopped.
  final int afterStop;
  final int stops;

  /// Order alerts the phone could not read, or of an event it does not know.
  final int rejected;
  final int errors;

  /// Posted, but notifications or the channel are switched off on the phone: nothing was seen.
  final int notShown;
  final int high;
  final int normal;

  /// Sent high, delivered lower: FCM's deprioritisation.
  final int downgraded;

  /// The fallback service was started for a ring.
  final int v2Started;

  /// ... and its player said that it plays (at a volume above zero).
  final int v2Playing;

  /// ... and no such note followed: it failed, was stopped before it played, or played at volume zero.
  final int v2Unheard;
  final int v2Volume0;

  /// The person ended a V2 sound by hand (a tap, a swipe, opening the app).
  final int v2Silenced;
  final int v2InCall;
  final int v2Refused;
  final int v2Failed;
  final int v2Timeouts;

  /// The seen store could not be written (once a process).
  final int seenUnwritable;

  /// Pushes handled in a process that had the Flutter engine loaded (the app was open or had been).
  final int withEngine;

  /// Pushes handled with no Flutter engine in the process: the proof of the "cold process" row.
  final int withoutEngine;

  /// Different alerts that rang.
  final int alerts;

  /// Repeats that never arrived: the gaps between the first and the last `seq` received of each alert.
  final int missingRepeats;

  /// Rings whose delay could be measured in the server's time: the ones the delay numbers are made of.
  final int timed;

  /// Rings with a `sent_at` whose delay could not be measured (no [fix], another start of the phone) or came out
  /// negative beyond the measurement's uncertainty. In no "within" number.
  final int clockSuspect;
  final int within10s;
  final int within15s;
  final int within30s;
  final Duration? medianDelay;
  final Duration? maxDelay;

  /// Rings made on the phone itself; in no other number.
  final int local;
  final int unreadable;

  /// The phone's wall clock at the first and the last push: for orientation only.
  final DateTime? first;
  final DateTime? last;

  /// What the delays were corrected with; `null`: nothing was measured.
  final TimeFix? fix;

  /// The numbers as plain lines, for the share sheet: no key is translated, so two phones' results line up.
  List<String> lines() => <String>[
    'pushes=$pushes rings=$rings rang=$rang',
    'inaudible=$inaudible blocked=$blocked not_shown=$notShown',
    'silent_dnd=$silentDnd silent_front=$silentFront silent_call=$silentCall '
        'muted=$muted',
    'duplicate=$duplicates after_stop=$afterStop stops=$stops',
    'rejected=$rejected errors=$errors unreadable=$unreadable '
        'seen_unwritable=$seenUnwritable',
    'priority_high=$high priority_other=$normal downgraded=$downgraded',
    'v2_started=$v2Started v2_playing=$v2Playing v2_unheard=$v2Unheard '
        'v2_volume0=$v2Volume0',
    'v2_silenced=$v2Silenced v2_in_call=$v2InCall v2_refused=$v2Refused '
        'v2_failed=$v2Failed v2_timeout=$v2Timeouts',
    'engine_absent=$withoutEngine engine_loaded=$withEngine',
    'alerts=$alerts missing_repeats=$missingRepeats',
    fix == null
        ? 'clock=uncorrected clock_suspect=$clockSuspect'
        : 'clock=corrected clock_source=${fix!.source} '
              'clock_offset_ms=${fix!.offset.inMilliseconds} '
              'clock_uncertainty_ms=${fix!.uncertainty.inMilliseconds} '
              'clock_suspect=$clockSuspect',
    'timed=$timed within_10s=$within10s within_15s=$within15s '
        'within_30s=$within30s',
    'delay_median_ms=${medianDelay?.inMilliseconds ?? '-'} '
        'delay_max_ms=${maxDelay?.inMilliseconds ?? '-'}',
    'local=$local',
    'first_phone_clock=${first?.toIso8601String() ?? '-'} '
        'last_phone_clock=${last?.toIso8601String() ?? '-'}',
  ];
}
