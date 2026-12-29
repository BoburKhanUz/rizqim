import 'field_test_log.dart';

/// The rows of the field test's table (docs/PHASE7_PLAN.md 3.1), one scenario a run.
enum FieldScenario {
  /// 60 minutes of walking, screen off.
  walk60(Duration(minutes: 60)),

  /// 30 minutes after the app was swiped away from recent apps.
  swiped30(Duration(minutes: 30)),

  /// 30 minutes with Yandex Navigator in front, giving directions.
  navigator30(Duration(minutes: 30)),

  /// 90 minutes lying still, screen off, not charging.
  still90(Duration(minutes: 90)),

  /// The same with battery saver on.
  stillSaver90(Duration(minutes: 90)),

  /// Killed with "clear all", then the app is opened again.
  reopen(Duration.zero);

  const FieldScenario(this.duration);

  /// How long the measurement lasts. Only this much of the run is judged: what the tester does after it (walks
  /// home, plugs the charger in) does not count.
  final Duration duration;

  /// The service stays in the active regime whatever happens: the walking rows count fixes against the 10 s pace,
  /// and a stop at a crossing must not thin them. The stationary rows measure the pause itself.
  bool get keepActive => this != still90 && this != stillSaver90;

  static FieldScenario? byName(String? name) {
    for (final FieldScenario scenario in values) {
      if (scenario.name == name) return scenario;
    }
    return null;
  }

  static FieldScenario of(String? name) => byName(name) ?? walk60;
}

/// The thresholds of docs/PHASE7_PLAN.md 3.1. Changing one changes the plan.
abstract final class FieldLimits {
  /// The active sampling of the service (`TrackSettings.active.sampleS` in Kotlin): a fix in every 10 s is expected.
  static const int sampleS = 10;
  static const double minShare = 0.90;
  static const int maxGapS = 120;
  static const double minHttps = 0.95;

  /// The service asks every 30 s; fewer than one request a minute means the requests themselves stopped, and a
  /// handful of lucky ones must not read as 100%.
  static const int minRequestEveryS = 60;
  static const int maxSuccessGapS = 600;
  static const int maxRecoveryS = 15;
  static const double maxBatteryPerHour = 6;
  static const int maxMemoryMb = 180;

  /// "Ekran o'chiq": the screen may be on while the tester starts and stops, not for the walk.
  static const double minScreenOff = 0.80;
}

enum RowState {
  pass,
  fail,

  /// Not decided yet: the measurement has not lasted long enough, or what the row needs has not happened.
  pending,
}

/// What a row measures. The text of a row is `fieldTest.row.<name>`.
enum FieldRowKind {
  swiped,
  duration,
  share,
  gap,
  https,
  successGap,
  recovery,
  battery,
  memory,
  notCharging,
  saverOn,
  screenOff,
}

class FieldRow {
  const FieldRow(this.kind, this.state, this.value, this.limit);

  final FieldRowKind kind;
  final RowState state;

  /// The measured number as shown (`93%`, `41 s`, `—`).
  final String value;

  /// The threshold as shown (`≥ 90%`).
  final String limit;
}

/// The numbers of one run, computed from the journal alone.
class FieldReport {
  const FieldReport({
    required this.scenario,
    required this.attempt,
    required this.rows,
    required this.started,
    required this.ended,
    required this.finished,
    required this.complete,
    required this.fixes,
    required this.requests,
    this.regimes = const <RegimeEvent>[],
    this.pausedAccuracy = const <int>[],
  });

  /// The row of the table this run measures: what its `start` line says, not what is chosen on the screen now.
  final FieldScenario scenario;

  /// 1: factory settings; 2: after the maker's instructions.
  final int attempt;
  final List<FieldRow> rows;

  /// Where the measurement begins (the run's `start` line; for the swipe row, the swipe). `null`: no run, or the
  /// swipe has not happened.
  final DateTime? started;
  final DateTime? ended;

  /// The service was stopped (a `stop` line).
  final bool finished;

  /// The scenario's time is over: the rows are final, whatever happens afterwards.
  final bool complete;
  final int fixes;
  final int requests;

  /// When the service went over to which regime. `paused` to `active` against the tester's own watch is the wake-up
  /// (docs/COURIER_FIELD_TEST.md, "K3 o'lchovlari").
  final List<RegimeEvent> regimes;

  /// The accuracy of every fix taken while standing still (no GPS), in metres, sorted; the ones too coarse for a map too.
  final List<int> pausedAccuracy;

  Duration get measured => started == null || ended == null
      ? Duration.zero
      : ended!.difference(started!);

  /// All rows green.
  bool get passed =>
      rows.isNotEmpty &&
      rows.every((FieldRow row) => row.state == RowState.pass);

  bool get failed => rows.any((FieldRow row) => row.state == RowState.fail);
}

/// Computes the table of the journal's last run (docs/PHASE7_PLAN.md 3.1: "sinov APK'si hamma sonni o'zi
/// hisoblaydi"); `null` when the journal holds no run.
///
/// The run is everything from the last `start` line to its `stop` line, or to [now] while the service is still
/// running, and never more than the scenario's length. The scenario and the attempt are read from the `start` line:
/// a journal is never judged as another scenario than the one it was recorded for ([fallback] only serves a
/// journal whose start line names none).
FieldReport? computeFieldReport(
  List<FieldEvent> events,
  DateTime now, {
  FieldScenario fallback = FieldScenario.walk60,
}) {
  int startIndex = -1;
  for (int i = events.length - 1; i >= 0; i--) {
    final FieldEvent e = events[i];
    if (e is ServiceEvent && e.kind == 'start') {
      startIndex = i;
      break;
    }
  }
  if (startIndex < 0) return null;
  final ServiceEvent startLine = events[startIndex] as ServiceEvent;
  final FieldScenario scenario =
      FieldScenario.byName(
        startLine.labels.isEmpty ? null : startLine.labels.first,
      ) ??
      fallback;
  final int attempt = startLine.labels.length > 1 && startLine.labels[1] == '2'
      ? 2
      : 1;

  // The run's lines, in the order they were written, up to its `stop` line
  final List<FieldEvent> run = <FieldEvent>[];
  int? stop;
  for (final FieldEvent e in events.skip(startIndex + 1)) {
    if (e is ServiceEvent && e.kind == 'stop') {
      stop = e.t;
      break;
    }
    run.add(e);
  }
  final bool finished = stop != null;

  // Where the measurement begins: the swipe row counts from the swipe, not from the start
  int? anchor = startLine.t;
  if (scenario == FieldScenario.swiped30) {
    anchor = null;
    for (final FieldEvent e in run) {
      if (e is ServiceEvent && e.kind == 'task_removed') {
        anchor = e.t;
        break;
      }
    }
  }
  if (anchor == null) {
    // Started, not swiped away yet: nothing is measured, and a run stopped like this is not a pass. A `resume`
    // line without the swipe's own line means the swipe killed the service: that is the failure the row is for
    final bool died = run.any(
      (FieldEvent e) => e is ServiceEvent && e.kind == 'resume',
    );
    return FieldReport(
      scenario: scenario,
      attempt: attempt,
      rows: <FieldRow>[
        FieldRow(
          FieldRowKind.swiped,
          finished || died ? RowState.fail : RowState.pending,
          died ? '✗' : '—',
          '',
        ),
      ],
      started: null,
      ended: null,
      finished: finished,
      complete: false,
      fixes: 0,
      requests: 0,
    );
  }
  final int start = anchor;

  int end = stop ?? now.millisecondsSinceEpoch;
  if (end < start) end = start;
  bool complete = false;
  if (scenario.duration > Duration.zero) {
    final int cut = start + scenario.duration.inMilliseconds;
    if (end >= cut) {
      end = cut;
      complete = true;
    }
  }
  final List<FieldEvent> window = <FieldEvent>[
    for (final FieldEvent e in run)
      if (e.t >= start && e.t <= end) e,
  ];
  final List<FixEvent> fixes = window.whereType<FixEvent>().toList();
  final List<RequestEvent> requests = window.whereType<RequestEvent>().toList();
  final List<BatteryEvent> battery = window
      .whereType<BatteryEvent>()
      .where((BatteryEvent b) => b.level >= 0)
      .toList();
  final List<MemoryEvent> memory = window.whereType<MemoryEvent>().toList();

  final int measuredS = (end - start) ~/ 1000;
  // A broken limit is red at once; an unbroken one is green only when the scenario's time is over, and a run
  // stopped before that is red
  RowState settle(bool ok) => !ok
      ? RowState.fail
      : complete
      ? RowState.pass
      : finished
      ? RowState.fail
      : RowState.pending;
  // For numbers that only mean something over the whole time (a share, a rate)
  RowState atTheEnd(bool ok) => !complete
      ? (finished ? RowState.fail : RowState.pending)
      : ok
      ? RowState.pass
      : RowState.fail;

  int longestGapS(Iterable<int> times) {
    int last = start;
    int longest = 0;
    for (final int t in times.toList()..sort()) {
      if (t - last > longest) longest = t - last;
      last = t;
    }
    if (end - last > longest) longest = end - last;
    return longest ~/ 1000;
  }

  FieldRow durationRow() => FieldRow(
    FieldRowKind.duration,
    atTheEnd(true),
    _minutes(measuredS),
    '≥ ${scenario.duration.inMinutes} min',
  );

  FieldRow shareRow() {
    // The share of 10-second slots that hold a fix. Counting fixes instead would let a provider that answers every
    // 5 s (or every second, next to a navigator) hide half of the time being empty.
    final int slots = measuredS ~/ FieldLimits.sampleS;
    final Set<int> covered = <int>{
      for (final FixEvent f in fixes)
        if ((f.t - start) ~/ (FieldLimits.sampleS * 1000) < slots)
          (f.t - start) ~/ (FieldLimits.sampleS * 1000),
    };
    final double share = slots == 0 ? 0 : covered.length / slots;
    return FieldRow(
      FieldRowKind.share,
      atTheEnd(share >= FieldLimits.minShare),
      slots == 0 ? '—' : '${(share * 100).floor()}%',
      '≥ ${(FieldLimits.minShare * 100).round()}%',
    );
  }

  FieldRow gapRow() {
    final int gap = longestGapS(fixes.map((FixEvent f) => f.t));
    return FieldRow(
      FieldRowKind.gap,
      settle(gap <= FieldLimits.maxGapS),
      '$gap s',
      '≤ ${FieldLimits.maxGapS} s',
    );
  }

  FieldRow httpsRow() {
    final int ok = requests.where((RequestEvent r) => r.ok).length;
    final double rate = requests.isEmpty ? 0 : ok / requests.length;
    final int needed = measuredS ~/ FieldLimits.minRequestEveryS;
    return FieldRow(
      FieldRowKind.https,
      atTheEnd(
        requests.isNotEmpty &&
            requests.length >= needed &&
            rate >= FieldLimits.minHttps,
      ),
      requests.isEmpty
          ? '—'
          : '${(rate * 100).floor()}% ($ok/${requests.length})',
      '≥ ${(FieldLimits.minHttps * 100).round()}%, ≥ $needed',
    );
  }

  FieldRow successGapRow() {
    final int gap = longestGapS(
      requests.where((RequestEvent r) => r.ok).map((RequestEvent r) => r.t),
    );
    return FieldRow(
      FieldRowKind.successGap,
      settle(gap <= FieldLimits.maxSuccessGapS),
      _minutes(gap),
      '≤ ${FieldLimits.maxSuccessGapS ~/ 60} min',
    );
  }

  FieldRow memoryRow() {
    int peakKb = 0;
    for (final MemoryEvent m in memory) {
      if (m.pssKb > peakKb) peakKb = m.pssKb;
    }
    final int mb = (peakKb / 1024).ceil();
    return FieldRow(
      FieldRowKind.memory,
      memory.isEmpty
          ? (finished || complete ? RowState.fail : RowState.pending)
          : settle(mb <= FieldLimits.maxMemoryMb),
      memory.isEmpty ? '—' : '$mb MB',
      '≤ ${FieldLimits.maxMemoryMb} MB',
    );
  }

  FieldRow batteryRow() {
    const String limit = '≤ 6%/h';
    final bool charged = battery.any((BatteryEvent b) => b.charging);
    if (battery.length < 2 || charged) {
      // On a charger the drain cannot be measured: the run does not count
      return FieldRow(
        FieldRowKind.battery,
        charged || finished || complete ? RowState.fail : RowState.pending,
        charged ? '⚡' : '—',
        limit,
      );
    }
    final double hours = (battery.last.t - battery.first.t) / 3600000;
    final int drop = battery.first.level - battery.last.level;
    final double perHour = hours <= 0 ? 0 : drop / hours;
    return FieldRow(
      FieldRowKind.battery,
      atTheEnd(perHour <= FieldLimits.maxBatteryPerHour),
      '${perHour.toStringAsFixed(1)}%/h',
      limit,
    );
  }

  FieldRow notChargingRow() {
    final bool charged = battery.any((BatteryEvent b) => b.charging);
    return FieldRow(
      FieldRowKind.notCharging,
      battery.isEmpty ? RowState.pending : settle(!charged),
      charged ? '⚡' : '✓',
      '',
    );
  }

  FieldRow saverRow() {
    final bool always =
        battery.isNotEmpty && battery.every((BatteryEvent b) => b.saver);
    return FieldRow(
      FieldRowKind.saverOn,
      battery.isEmpty ? RowState.pending : settle(always),
      always ? '✓' : '✗',
      '',
    );
  }

  FieldRow screenOffRow() {
    final List<BatteryEvent> known = battery
        .where((BatteryEvent b) => b.screenOn != null)
        .toList();
    final int off = known.where((BatteryEvent b) => b.screenOn == false).length;
    final double share = known.isEmpty ? 0 : off / known.length;
    return FieldRow(
      FieldRowKind.screenOff,
      known.isEmpty
          ? (finished || complete ? RowState.fail : RowState.pending)
          : atTheEnd(share >= FieldLimits.minScreenOff),
      known.isEmpty ? '—' : '${(share * 100).floor()}%',
      '≥ ${(FieldLimits.minScreenOff * 100).round()}%',
    );
  }

  FieldRow recoveryRow() {
    // The app was reopened after the kill: either the service was gone and came back (`resume`), or it outlived
    // "clear all" (`alive` after `task_removed`), which is the best a phone can do
    int? reopened;
    bool removed = false;
    for (final FieldEvent e in window) {
      if (e is! ServiceEvent) continue;
      if (e.kind == 'task_removed') removed = true;
      if (e.kind == 'resume' || (e.kind == 'alive' && removed)) {
        reopened = e.t;
        removed = false;
      }
    }
    const String limit = '≤ ${FieldLimits.maxRecoveryS} s';
    if (reopened == null) {
      return FieldRow(
        FieldRowKind.recovery,
        finished ? RowState.fail : RowState.pending,
        '—',
        limit,
      );
    }
    int? first;
    for (final FixEvent f in fixes) {
      if (f.t >= reopened) {
        first = f.t;
        break;
      }
    }
    final int waitedMs = (first ?? end) - reopened;
    final bool late = waitedMs > FieldLimits.maxRecoveryS * 1000;
    return FieldRow(
      FieldRowKind.recovery,
      late
          ? RowState.fail
          : first != null
          ? RowState.pass
          : finished
          ? RowState.fail
          : RowState.pending,
      first == null && !late ? '—' : '${(waitedMs / 1000).ceil()} s',
      limit,
    );
  }

  final List<FieldRow> rows = switch (scenario) {
    FieldScenario.walk60 => <FieldRow>[
      durationRow(),
      shareRow(),
      gapRow(),
      httpsRow(),
      batteryRow(),
      memoryRow(),
      screenOffRow(),
    ],
    // "Nuqtalar davom etadi": no hole longer than the limit of the other rows, for half an hour after the swipe
    FieldScenario.swiped30 => <FieldRow>[
      const FieldRow(FieldRowKind.swiped, RowState.pass, '✓', ''),
      durationRow(),
      gapRow(),
      httpsRow(),
      memoryRow(),
    ],
    FieldScenario.navigator30 => <FieldRow>[
      durationRow(),
      shareRow(),
      gapRow(),
      httpsRow(),
      memoryRow(),
    ],
    FieldScenario.still90 => <FieldRow>[
      durationRow(),
      successGapRow(),
      notChargingRow(),
      memoryRow(),
      screenOffRow(),
    ],
    FieldScenario.stillSaver90 => <FieldRow>[
      durationRow(),
      successGapRow(),
      notChargingRow(),
      saverRow(),
      memoryRow(),
      screenOffRow(),
    ],
    FieldScenario.reopen => <FieldRow>[recoveryRow()],
  };

  return FieldReport(
    scenario: scenario,
    attempt: attempt,
    rows: rows,
    started: DateTime.fromMillisecondsSinceEpoch(start),
    ended: DateTime.fromMillisecondsSinceEpoch(end),
    finished: finished,
    complete: complete,
    fixes: fixes.length,
    requests: requests.length,
    regimes: window.whereType<RegimeEvent>().toList(),
    pausedAccuracy: _pausedAccuracy(window),
  );
}

List<int> _pausedAccuracy(List<FieldEvent> window) {
  final List<int> metres = <int>[];
  var paused = false;
  for (final FieldEvent e in window) {
    if (e is RegimeEvent) paused = e.regime == 'paused';
    if (!paused) continue;
    if (e is FixEvent) metres.add(e.accuracyM);
    if (e is CoarseFixEvent) metres.add(e.accuracyM);
  }
  return metres..sort();
}

String _minutes(int seconds) => '${seconds ~/ 60} min';
