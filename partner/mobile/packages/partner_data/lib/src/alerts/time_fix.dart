import 'receipt_journal.dart';

/// The phone's clocks at one moment, as the Kotlin alert module reads them (`AlertRuntime.stamp`): the wall clock,
/// the milliseconds since the phone started (sleep included) and the number of that start.
class PhoneClock {
  const PhoneClock({
    required this.wall,
    required this.sinceBoot,
    required this.boot,
  });

  static PhoneClock? of(Object? map) {
    if (map is! Map) return null;
    final Object? wall = map['wall'];
    final Object? sinceBoot = map['sinceBoot'];
    final Object? boot = map['boot'];
    if (wall is! int || sinceBoot is! int || boot is! String) return null;
    return PhoneClock(
      wall: DateTime.fromMillisecondsSinceEpoch(wall, isUtc: true),
      sinceBoot: sinceBoot,
      boot: boot,
    );
  }

  final DateTime wall;
  final int sinceBoot;

  /// `x`: the phone could not say which start this is.
  final String boot;
}

/// The server's time, taken from one answer.
class ServerTime {
  const ServerTime(this.time, this.source);

  /// The answer's own field (`data.server_time`, milliseconds).
  static const String field = 'server_time';

  /// The answer's HTTP `Date` header (whole seconds).
  static const String dateHeader = 'date_header';

  final DateTime time;

  /// [field] or [dateHeader].
  final String source;
}

/// The phone's wall clock is never trusted (docs/PHASE8_PLAN.md 4.2: the phone compares no time; 4.8: the delays of
/// the field test must be true). A receipt carries the count since the phone started; one answer of the server,
/// with the phone's count read just before and just after it, says what the server's time was at a known count.
/// From that every receipt of the same start gets the server's time, whatever the phone's own clock said then or
/// says now.
class TimeFix {
  const TimeFix({
    required this.serverTime,
    required this.sinceBoot,
    required this.boot,
    required this.offset,
    required this.uncertainty,
    required this.source,
  });

  /// `null`: nothing can be measured (the phone restarted in between, it cannot name its start, or its count went
  /// backwards).
  static TimeFix? measure({
    required PhoneClock before,
    required PhoneClock after,
    required ServerTime server,
  }) {
    if (before.boot != after.boot || int.tryParse(before.boot) == null) {
      return null;
    }
    final int trip = after.sinceBoot - before.sinceBoot;
    if (trip < 0) return null;
    // The header has whole seconds: the true time is somewhere in that second, so its middle, half a second
    // either way
    final bool coarse = server.source != ServerTime.field;
    final DateTime time = server.time.toUtc().add(
      Duration(milliseconds: coarse ? 500 : 0),
    );
    final DateTime wallMiddle = before.wall.add(
      Duration(
        microseconds: after.wall.difference(before.wall).inMicroseconds ~/ 2,
      ),
    );
    return TimeFix(
      serverTime: time,
      sinceBoot: before.sinceBoot + trip ~/ 2,
      boot: before.boot,
      offset: wallMiddle.difference(time),
      uncertainty: Duration(milliseconds: (coarse ? 500 : 0) + (trip + 1) ~/ 2),
      source: server.source,
    );
  }

  /// The server's time when the phone's count since boot was [sinceBoot].
  final DateTime serverTime;
  final int sinceBoot;
  final String boot;

  /// The phone's wall clock minus the server's: positive, the phone is ahead. Printed, never used to correct.
  final Duration offset;

  /// How far [serverTime] may be off: half the answer's round trip, and half a second more for the `Date` header.
  final Duration uncertainty;

  /// [ServerTime.field] or [ServerTime.dateHeader].
  final String source;

  /// The server's time at which [r] was written; `null` when it is of another start of the phone.
  DateTime? at(Receipt r) => r.boot == boot
      ? serverTime.subtract(Duration(milliseconds: sinceBoot - r.sinceBoot))
      : null;

  /// From the server's `sent_at` to the arrival, both in the server's time. `null`: no `sent_at`, or [r] cannot be
  /// corrected, or the result is negative beyond [uncertainty] (a clock is wrong somewhere: `clock_suspect`).
  /// A negative delay within the uncertainty is zero.
  Duration? delay(Receipt r) {
    final DateTime? sent = r.sentAt;
    final DateTime? arrived = at(r);
    if (sent == null || arrived == null) return null;
    final Duration delay = arrived.difference(sent);
    if (delay < -uncertainty) return null;
    return delay.isNegative ? Duration.zero : delay;
  }
}
