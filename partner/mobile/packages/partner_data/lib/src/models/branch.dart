import 'json.dart';

/// A branch's one daily window of working hours, on the store's clock.
class BranchHours {
  const BranchHours({this.open, this.close, this.timezone = 'Asia/Tashkent'});

  factory BranchHours.fromJson(Json j) {
    final String? open = _time(j['open']);
    final String? close = _time(j['close']);
    final bool allDay =
        boolOf(j['all_day']) || open == null || close == null || open == close;
    return BranchHours(
      open: allDay ? null : open,
      close: allDay ? null : close,
      timezone: stringOf(j['timezone']) ?? 'Asia/Tashkent',
    );
  }

  /// Round the clock.
  const BranchHours.allDay({this.timezone = 'Asia/Tashkent'})
    : open = null,
      close = null;

  /// `09:00`; `null`: round the clock.
  final String? open;
  final String? close;
  final String timezone;

  bool get isAllDay => open == null || close == null || open == close;

  /// Closes after midnight.
  bool get isOvernight => !isAllDay && close!.compareTo(open!) < 0;

  /// The end of the window [now] is in (after midnight too: at 20:00 and at 01:00 the same 03:00); `null`: round the
  /// clock, outside the hours, or a time zone the app cannot count in.
  DateTime? closesAfter(DateTime now) {
    final DateTime? next = _next(close, now);
    final DateTime? opens = opensAfter(now);
    return next == null || opens == null || opens.isBefore(next) ? null : next;
  }

  /// The next opening after [now]; `null`: round the clock, or a time zone the app cannot count in.
  DateTime? opensAfter(DateTime now) => _next(open, now);

  /// Certainly outside the hours at [now].
  bool isOutside(DateTime now) =>
      opensAfter(now) != null && closesAfter(now) == null;

  DateTime? _next(String? time, DateTime now) {
    if (isAllDay || !_uzbekistan.contains(timezone)) return null;
    const Duration ahead = Duration(hours: 5);
    final DateTime here = now.toUtc().add(ahead);
    final List<int> t = time!.split(':').map(int.parse).toList();
    DateTime at = DateTime.utc(here.year, here.month, here.day, t[0], t[1]);
    if (!at.isAfter(here)) at = at.add(const Duration(days: 1));
    return at.subtract(ahead);
  }

  /// `HH:MM` of `HH:MM[:SS]`; anything else `null`.
  static String? _time(Object? v) {
    final String s = stringOf(v) ?? '';
    return RegExp(r'^([01]\d|2[0-3]):[0-5]\d(:|$)').hasMatch(s)
        ? s.substring(0, 5)
        : null;
  }

  @override
  bool operator ==(Object other) =>
      other is BranchHours &&
      (isAllDay ? other.isAllDay : open == other.open && close == other.close);

  @override
  int get hashCode => isAllDay ? 0 : Object.hash(open, close);

  @override
  String toString() => isAllDay ? 'all day' : '$open-$close';
}

/// One clock and no summer time.
const Set<String> _uzbekistan = <String>{'Asia/Tashkent', 'Asia/Samarkand'};

/// How a branch is for the customers of the marketplace.
enum BranchState {
  open,

  /// Outside its working hours.
  offHours,

  /// "Pauza": opens by itself at [StoreBranch.pausedUntil].
  paused,

  /// Closed in the branch's settings: only there it opens.
  closedByHand,
}

/// A branch as `GET /owner/branches` tells it.
class StoreBranch {
  const StoreBranch({
    required this.id,
    required this.name,
    required this.status,
    required this.isActive,
    required this.hours,
    required this.isOpenNow,
    required this.pausedUntil,
    required this.knowsPause,
  });

  /// `null`: not a branch.
  static StoreBranch? tryParse(Object? raw) {
    final Json? j = jsonOf(raw);
    final int? id = intOf(j?['id']);
    if (j == null || id == null) return null;
    return StoreBranch(
      id: id,
      name: stringOf(j['name']) ?? '',
      status: stringOf(j['status']) ?? '',
      isActive: boolOf(j['is_active'], orElse: true),
      hours: BranchHours.fromJson(
        jsonOf(j['working_hours']) ?? const <String, Object?>{},
      ),
      isOpenNow: boolOf(j['is_open_now']),
      pausedUntil: timeOf(jsonOf(j['pause'])?['until']),
      knowsPause: j.containsKey('pause'),
    );
  }

  final int id;
  final String name;

  /// `active`, `temporarily_closed`, `inactive`, ... as the server names it.
  final String status;
  final bool isActive;
  final BranchHours hours;

  /// By the status and the hours, when it was read.
  final bool isOpenNow;

  /// `null`: not paused. A moment that has passed: the server opens the branch within a minute.
  final DateTime? pausedUntil;

  /// `false`: the store has no pauses (the server did not send the key), so no button.
  final bool knowsPause;

  bool get isPaused => pausedUntil != null;

  BranchState get state => isPaused
      ? BranchState.paused
      : !isActive || status != 'active'
      ? BranchState.closedByHand
      : isOpenNow
      ? BranchState.open
      : BranchState.offHours;

  /// What is left of the pause at [now] (the server's time), never below zero; `null`: not paused.
  Duration? pauseLeft(DateTime now) {
    final Duration? left = pausedUntil?.difference(now);
    return left != null && left.isNegative ? Duration.zero : left;
  }

  /// The answer of `POST` and `DELETE /owner/branches/{id}/pause` put into what is known of the branch.
  StoreBranch withPause(Json answer) => StoreBranch(
    id: id,
    name: name,
    status: stringOf(answer['status']) ?? status,
    isActive: isActive,
    hours: hours,
    isOpenNow: boolOf(answer['is_open_now']),
    pausedUntil: timeOf(jsonOf(answer['pause'])?['until']),
    knowsPause: true,
  );
}
