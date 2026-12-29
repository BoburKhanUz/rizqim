import 'dart:async';

import '../api/partner_api.dart';
import '../api/partner_exception.dart';
import '../clock/server_clock.dart';
import '../models/stop_list.dart';
import 'read_lane.dart';

/// The menu of one branch and what is stopped on it, by whoever it was. Read while a screen shows it ([show]).
///
/// Every change goes to the server at once and throws [PartnerException]; nothing is queued. After a lost answer
/// [isUnsure] is true until the list has been read again, which is tried at once.
class StopListRepository {
  StopListRepository(this._api, this._clock, {required bool timers}) {
    lane = ReadLane(
      _clock,
      timers: timers,
      fetch: _fetch,
      endings: () => _seen
          ? _entries.map((StopEntry e) => e.until).nonNulls
          : const <DateTime>[],
    );
  }

  final PartnerApi _api;
  final ServerClock _clock;

  /// For [PartnerData] alone.
  late final ReadLane lane;
  int? _branch;
  bool _seen = false;
  List<StopEntry> _entries = const <StopEntry>[];
  List<MenuDish> _menu = const <MenuDish>[];
  Duration? _menuAt;

  /// The whole menu is long and seldom another one: beside a change that is told, read this often.
  static const Duration menuEvery = Duration(minutes: 5);

  Stream<void> get changes => lane.changes;
  bool get loaded => lane.loaded;
  PartnerException? get problem => lane.problem;

  /// The branch on the screen.
  int? get branchId => _branch;

  /// The newest first. One whose time is over is there until the server has ended it.
  List<StopEntry> get entries => _entries;

  /// Every dish of the store, also those that are stopped.
  List<MenuDish> get menu => _menu;

  bool isUnsure(StopSubject type, int id) => lane.isUnsure((type, id));

  StopEntry? stopOf(StopSubject type, int id) {
    for (final StopEntry e in _entries) {
      if (e.type == type && e.subjectId == id) return e;
    }
    return null;
  }

  /// What the dish cannot be sold for although it is not stopped itself: its ingredient, its last required extra, a
  /// part of the set. The newest first.
  List<StopEntry> causesOf(int dishId) => <StopEntry>[
    for (final StopEntry e in _entries)
      if (e.closes.contains(dishId)) e,
  ];

  /// The screen shows this branch now.
  void show(int branchId) {
    if (branchId == _branch && _seen) return;
    if (branchId != _branch) clear();
    _branch = branchId;
    _seen = true;
    lane
      ..due()
      ..look();
  }

  /// Nobody sees the list now: nothing is read for it. What is known stays until the next [show].
  void hide() {
    _seen = false;
    lane.schedule();
  }

  Future<void> read() async {
    if (_branch != null) await lane.read();
  }

  void look() {
    if (_seen) lane.look();
  }

  Future<void Function()> _fetch({required bool all}) async {
    final int branch = _branch!;
    final Duration? at = _menuAt;
    if (!all && at != null && _clock.elapsed - at < menuEvery) {
      final List<StopEntry> entries = await _api.stopList(branch);
      return () => _entries = entries;
    }
    final (
      List<StopEntry> entries,
      List<MenuDish> menu,
    ) = await (_api.stopList(branch), _api.branchMenu(branch)).wait.onError(
      // Of the two failures the first one that says something
      (ParallelWaitError<Object?, (AsyncError?, AsyncError?)> e, _) =>
          Error.throwWithStackTrace(
            (e.errors.$1 ?? e.errors.$2!).error,
            (e.errors.$1 ?? e.errors.$2!).stackTrace,
          ),
    );
    return () {
      _entries = entries;
      _menu = menu;
      _menuAt = _clock.elapsed;
    };
  }

  /// Off, until somebody switches it on or until [until] (the server's time).
  Future<StopEntry> stop(
    StopSubject type,
    int id, {
    DateTime? until,
    String? reason,
  }) => lane.change<StopEntry>(
    (type, id),
    () => _api.addStop(_branch!, type, id, until: until, reason: reason),
    (StopEntry now) => _entries = <StopEntry>[
      now,
      for (final StopEntry e in _entries)
        if (e.id != now.id && !(e.type == type && e.subjectId == id)) e,
    ],
  );

  /// On again. Somebody else was quicker: that is what was wanted.
  Future<void> resume(StopEntry entry) => lane.change<void>(
    (entry.type, entry.subjectId),
    () async {
      try {
        await _api.removeStop(entry.id);
      } on PartnerException catch (e) {
        if (e.statusCode != 404) rethrow;
      }
    },
    (_) => _entries = <StopEntry>[
      for (final StopEntry e in _entries)
        if (e.id != entry.id) e,
    ],
  );

  /// Sells a size again that the menu's settings hide on this branch.
  Future<void> showSize(MenuDish dish, MenuVariant size) => lane.change<void>(
    (StopSubject.variant, size.id),
    () => _api.showVariant(_branch!, dish.id, size),
    (_) => _menu = <MenuDish>[
      for (final MenuDish d in _menu)
        d.id == dish.id ? d.withShown(size.id) : d,
    ],
  );

  void clear() {
    _branch = null;
    _seen = false;
    _entries = const <StopEntry>[];
    _menu = const <MenuDish>[];
    _menuAt = null;
    lane.clear();
  }
}
