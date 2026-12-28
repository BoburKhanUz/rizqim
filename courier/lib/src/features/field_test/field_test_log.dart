/// The field test's journal as the Kotlin service writes it (`android/.../track/EventLog.kt`): one event a line,
/// `;` separated, every line ends with `;.` so that a line cut by a kill is recognised and skipped. No coordinates.
library;

sealed class FieldEvent {
  const FieldEvent(this.t);

  /// Wall clock, ms since the epoch.
  final int t;
}

/// `S;t;kind[;scenario;attempt]`: `start` (a new run, with the row of the table and the attempt it measures), `stop`,
/// `refused`, `task_removed` (the app was swiped away and the service lived on), `resume` (the app was reopened with
/// the service gone), `alive` (reopened with the service still there), `expired` (a forgotten test ended by itself).
class ServiceEvent extends FieldEvent {
  const ServiceEvent(super.t, this.kind, [this.labels = const <String>[]]);

  final String kind;

  /// What follows the kind: for `start`, the scenario's name and the attempt.
  final List<String> labels;
}

/// `P;t;acc;kept`: a fix.
class FixEvent extends FieldEvent {
  const FixEvent(super.t, {required this.accuracyM, required this.kept});

  final int accuracyM;
  final bool kept;
}

/// `R;t;ok;status;ms`: an HTTPS request.
class RequestEvent extends FieldEvent {
  const RequestEvent(
    super.t, {
    required this.ok,
    required this.status,
    required this.millis,
  });

  final bool ok;
  final int status;
  final int millis;
}

/// `M;t;pssKb`: memory of the process (the app and the service are one process).
class MemoryEvent extends FieldEvent {
  const MemoryEvent(super.t, this.pssKb);

  final int pssKb;
}

/// `B;t;level;charging;saver;screen`.
class BatteryEvent extends FieldEvent {
  const BatteryEvent(
    super.t, {
    required this.level,
    required this.charging,
    required this.saver,
    this.screenOn,
  });

  /// Percent; -1 when the phone did not say.
  final int level;
  final bool charging;
  final bool saver;

  /// The screen was on; `null` in a journal of a build that did not write it.
  final bool? screenOn;
}

/// The service went over to another regime (`Regime` in `track/TrackRules.kt`).
class RegimeEvent extends FieldEvent {
  const RegimeEvent(super.t, this.regime);

  final String regime;
}

/// A fix too coarse to be a point.
class CoarseFixEvent extends FieldEvent {
  const CoarseFixEvent(super.t, this.accuracyM);

  final int accuracyM;
}

/// Reads the journal, in the order it was written (the order is what tells a run's lines from the lines before its
/// `start`; two lines can carry the same millisecond). Unknown, cut or malformed lines are skipped: the journal is
/// written by a process that can be killed at any byte.
List<FieldEvent> parseFieldLog(String text) {
  final List<FieldEvent> events = <FieldEvent>[];
  for (final String raw in text.split('\n')) {
    final String line = raw.trim();
    if (!line.endsWith(';.')) continue;
    final List<String> f = line.substring(0, line.length - 2).split(';');
    if (f.length < 2) continue;
    final int? t = int.tryParse(f[1]);
    if (t == null) continue;
    int? n(int i) => i < f.length ? int.tryParse(f[i]) : null;
    final FieldEvent? event = switch (f[0]) {
      'S' when f.length >= 3 => ServiceEvent(t, f[2], f.sublist(3)),
      'P' when f.length == 4 && n(2) != null => FixEvent(
        t,
        accuracyM: n(2)!,
        kept: f[3] == '1',
      ),
      'R' when f.length == 5 && n(3) != null && n(4) != null => RequestEvent(
        t,
        ok: f[2] == '1',
        status: n(3)!,
        millis: n(4)!,
      ),
      'M' when f.length == 3 && n(2) != null => MemoryEvent(t, n(2)!),
      'B' when (f.length == 5 || f.length == 6) && n(2) != null => BatteryEvent(
        t,
        level: n(2)!,
        charging: f[3] == '1',
        saver: f[4] == '1',
        screenOn: f.length == 6 ? f[5] == '1' : null,
      ),
      'G' when f.length == 3 => RegimeEvent(t, f[2]),
      'C' when f.length == 3 && n(2) != null => CoarseFixEvent(t, n(2)!),
      _ => null,
    };
    if (event != null) events.add(event);
  }
  return events;
}
