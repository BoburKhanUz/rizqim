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

  /// How long the measurement must last.
  final Duration duration;

  static FieldScenario of(String? name) {
    for (final FieldScenario scenario in values) {
      if (scenario.name == name) return scenario;
    }
    return walk60;
  }
}

/// The thresholds of docs/PHASE7_PLAN.md 3.1. Changing one changes the plan.
abstract final class FieldLimits {
  /// The active sampling of the service (`TrackSettings.activeSampleS` in Kotlin): one fix every 10 s is expected.
  static const int sampleS = 10;
  static const double minShare = 0.90;
  static const int maxGapS = 120;
  static const double minHttps = 0.95;
  static const int maxSuccessGapS = 600;
  static const int maxRecoveryS = 15;
  static const double maxBatteryPerHour = 6;
  static const int maxMemoryMb = 180;
}

enum RowState {
  pass,
  fail,

  /// Not decided yet: the measurement has not lasted long enough, or what the row needs has not happened.
  pending,
}

/// What a row measures. The text of a row is `fieldTest.row.<name>`.
enum FieldRowKind {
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
    required this.rows,
    required this.started,
    required this.ended,
    required this.finished,
    required this.fixes,
    required this.requests,
  });

  final FieldScenario scenario;
  final List<FieldRow> rows;

  /// The run's `start` line; `null` when the journal has none.
  final DateTime? started;
  final DateTime? ended;

  /// The service was stopped (a `stop` line): pending rows will not change any more.
  final bool finished;
  final int fixes;
  final int requests;

  Duration get measured => started == null || ended == null
      ? Duration.zero
      : ended!.difference(started!);

  /// All rows green.
  bool get passed =>
      rows.isNotEmpty &&
      rows.every((FieldRow row) => row.state == RowState.pass);

  bool get failed => rows.any((FieldRow row) => row.state == RowState.fail);
}

/// Computes the table of [scenario] from the journal's [events] (docs/PHASE7_PLAN.md 3.1: "sinov APK'si hamma sonni
/// o'zi hisoblaydi"). The run is everything from the last `start` line to its `stop` line, or to [now] while the
/// service is still running.
FieldReport computeFieldReport(
  List<FieldEvent> events,
  FieldScenario scenario,
  DateTime now,
) {
  int startIndex = -1;
  for (int i = events.length - 1; i >= 0; i--) {
    final FieldEvent e = events[i];
    if (e is ServiceEvent && e.kind == 'start') {
      startIndex = i;
      break;
    }
  }
  if (startIndex < 0) {
    return FieldReport(
      scenario: scenario,
      rows: const <FieldRow>[],
      started: null,
      ended: null,
      finished: false,
      fixes: 0,
      requests: 0,
    );
  }
  final int start = events[startIndex].t;
  // The run's lines, in the order they were written, up to its `stop` line
  final List<FieldEvent> window = <FieldEvent>[];
  int? stop;
  for (final FieldEvent e in events.skip(startIndex + 1)) {
    if (e is ServiceEvent && e.kind == 'stop') {
      stop = e.t;
      break;
    }
    window.add(e);
  }
  final bool finished = stop != null;
  int end = stop ?? now.millisecondsSinceEpoch;
  if (end < start) end = start;
  final List<FixEvent> fixes = window.whereType<FixEvent>().toList();
  final List<RequestEvent> requests = window.whereType<RequestEvent>().toList();
  final List<BatteryEvent> battery = window
      .whereType<BatteryEvent>()
      .where((BatteryEvent b) => b.level >= 0)
      .toList();
  final List<MemoryEvent> memory = window.whereType<MemoryEvent>().toList();

  final int measuredS = (end - start) ~/ 1000;
  final bool longEnough = measuredS >= scenario.duration.inSeconds;
  // A row whose limit is not broken is green only once the run has lasted long enough; a stopped short run is red
  RowState settle(bool ok) => !ok
      ? RowState.fail
      : longEnough
      ? RowState.pass
      : finished
      ? RowState.fail
      : RowState.pending;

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

  final List<FieldRow> rows = <FieldRow>[];

  FieldRow durationRow() => FieldRow(
    FieldRowKind.duration,
    longEnough
        ? RowState.pass
        : finished
        ? RowState.fail
        : RowState.pending,
    _minutes(measuredS),
    '≥ ${scenario.duration.inMinutes} min',
  );

  FieldRow shareRow() {
    final int expected = measuredS ~/ FieldLimits.sampleS;
    final double share = expected == 0
        ? 0
        : (fixes.length / expected).clamp(0, 1).toDouble();
    // The share only means something over the whole run: undecided until then
    final RowState state = !longEnough
        ? (finished ? RowState.fail : RowState.pending)
        : share >= FieldLimits.minShare
        ? RowState.pass
        : RowState.fail;
    return FieldRow(
      FieldRowKind.share,
      state,
      expected == 0 ? '—' : '${(share * 100).floor()}%',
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
    final RowState state = !longEnough
        ? (finished ? RowState.fail : RowState.pending)
        : requests.isNotEmpty && rate >= FieldLimits.minHttps
        ? RowState.pass
        : RowState.fail;
    return FieldRow(
      FieldRowKind.https,
      state,
      requests.isEmpty
          ? '—'
          : '${(rate * 100).floor()}% ($ok/${requests.length})',
      '≥ ${(FieldLimits.minHttps * 100).round()}%',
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
          ? (finished ? RowState.fail : RowState.pending)
          : settle(mb <= FieldLimits.maxMemoryMb),
      memory.isEmpty ? '—' : '$mb MB',
      '≤ ${FieldLimits.maxMemoryMb} MB',
    );
  }

  FieldRow batteryRow() {
    final bool charged = battery.any((BatteryEvent b) => b.charging);
    if (battery.length < 2 || charged) {
      // On a charger the drain cannot be measured: the run does not count
      return FieldRow(
        FieldRowKind.battery,
        charged || finished ? RowState.fail : RowState.pending,
        charged ? '⚡' : '—',
        '≤ ${FieldLimits.maxBatteryPerHour.round()}%/h',
      );
    }
    final double hours = (battery.last.t - battery.first.t) / 3600000;
    final int drop = battery.first.level - battery.last.level;
    final double perHour = hours <= 0 ? 0 : drop / hours;
    final RowState state = !longEnough
        ? (finished ? RowState.fail : RowState.pending)
        : perHour <= FieldLimits.maxBatteryPerHour
        ? RowState.pass
        : RowState.fail;
    return FieldRow(
      FieldRowKind.battery,
      state,
      '${perHour.toStringAsFixed(1)}%/h',
      '≤ ${FieldLimits.maxBatteryPerHour.round()}%/h',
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

  FieldRow recoveryRow() {
    int? resumed;
    for (final FieldEvent e in window) {
      if (e is ServiceEvent && e.kind == 'resume') resumed = e.t;
    }
    const String limit = '≤ ${FieldLimits.maxRecoveryS} s';
    if (resumed == null) {
      return FieldRow(
        FieldRowKind.recovery,
        finished ? RowState.fail : RowState.pending,
        '—',
        limit,
      );
    }
    int? first;
    for (final FixEvent f in fixes) {
      if (f.t >= resumed) {
        first = f.t;
        break;
      }
    }
    final int waitedMs = (first ?? end) - resumed;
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

  switch (scenario) {
    case FieldScenario.walk60:
      rows.addAll(<FieldRow>[
        durationRow(),
        shareRow(),
        gapRow(),
        httpsRow(),
        batteryRow(),
        memoryRow(),
      ]);
    case FieldScenario.swiped30:
      // "Nuqtalar davom etadi": no hole longer than the limit of the other rows, for the whole half hour
      rows.addAll(<FieldRow>[durationRow(), gapRow(), httpsRow(), memoryRow()]);
    case FieldScenario.navigator30:
      rows.addAll(<FieldRow>[
        durationRow(),
        shareRow(),
        gapRow(),
        httpsRow(),
        memoryRow(),
      ]);
    case FieldScenario.still90:
      rows.addAll(<FieldRow>[
        durationRow(),
        successGapRow(),
        notChargingRow(),
        memoryRow(),
      ]);
    case FieldScenario.stillSaver90:
      rows.addAll(<FieldRow>[
        durationRow(),
        successGapRow(),
        notChargingRow(),
        saverRow(),
        memoryRow(),
      ]);
    case FieldScenario.reopen:
      rows.add(recoveryRow());
  }

  return FieldReport(
    scenario: scenario,
    rows: rows,
    started: DateTime.fromMillisecondsSinceEpoch(start),
    ended: DateTime.fromMillisecondsSinceEpoch(end),
    finished: finished,
    fixes: fixes.length,
    requests: requests.length,
  );
}

String _minutes(int seconds) => '${seconds ~/ 60} min';
