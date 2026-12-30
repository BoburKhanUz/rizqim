import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'device_settings.dart';
import 'permissions.dart';

/// What the app asks the person for, in the order it is explained.
enum PermissionKind { notifications, location, battery }

/// Where one permission stands.
enum PermissionPhase {
  /// Never asked on this install.
  notAsked,

  /// Asked and refused; the system dialog can be shown again.
  refused,

  /// Refused for good: only a system settings page changes it.
  blocked,

  granted,

  /// Was granted on this install and is not any more: the person took it back in the settings, or the system
  /// reset the permissions of an app that was not used for months.
  revoked,

  /// Location only: granted, but approximate instead of precise.
  approximate,
}

/// What the button of a permission does.
enum PermissionAction {
  /// Shows the system dialog.
  ask,

  /// Opens the system settings page where the person changes it.
  settings,

  /// Nothing to do: granted.
  none,
}

/// Small marks that outlive the app's run: what was asked, what was granted once, whether the explanation was seen.
/// Nothing secret.
abstract class PermissionMemory {
  Future<Set<String>> read();
  Future<void> add(String mark);
  Future<void> remove(String mark);
}

class MemoryPermissionMemory implements PermissionMemory {
  final Set<String> marks = <String>{};

  @override
  Future<Set<String>> read() async => Set<String>.of(marks);

  @override
  Future<void> add(String mark) async => marks.add(mark);

  @override
  Future<void> remove(String mark) async => marks.remove(mark);
}

/// [PermissionMemory] in plain preferences, under [key].
class PrefsPermissionMemory implements PermissionMemory {
  const PrefsPermissionMemory(this.key);

  final String key;

  @override
  Future<Set<String>> read() async =>
      ((await SharedPreferences.getInstance()).getStringList(key) ??
              const <String>[])
          .toSet();

  @override
  Future<void> add(String mark) async {
    final SharedPreferences prefs = await SharedPreferences.getInstance();
    final Set<String> marks = (prefs.getStringList(key) ?? const <String>[])
        .toSet();
    if (marks.add(mark)) await prefs.setStringList(key, marks.toList()..sort());
  }

  @override
  Future<void> remove(String mark) async {
    final SharedPreferences prefs = await SharedPreferences.getInstance();
    final Set<String> marks = (prefs.getStringList(key) ?? const <String>[])
        .toSet();
    if (marks.remove(mark)) {
      await prefs.setStringList(key, marks.toList()..sort());
    }
  }
}

/// The permissions as the screens see them: a phase and an action for each, re-read on demand.
///
/// Read at rest, the system only says "granted" or "not granted"; that a permission was refused for good is said
/// once, as the answer to a request (PLATFORM_NOTES.md, "Permissions"). So "never asked", "refused for good" and
/// "taken back later" are told apart with [PermissionMemory]. Nothing here throws, and nothing is ever a dead end:
/// every phase but [PermissionPhase.granted] has an action, and no screen has to wait for a grant.
class PermissionFlow extends ChangeNotifier {
  PermissionFlow({
    required this._permissions,
    required this._device,
    required this._memory,
  });

  final AppPermissions _permissions;
  final DeviceSettings _device;
  final PermissionMemory _memory;

  final Map<PermissionKind, PermissionPhase> _phases =
      <PermissionKind, PermissionPhase>{};
  final Map<PermissionKind, bool> _canAsk = <PermissionKind, bool>{};
  Set<String> _marks = <String>{};
  bool _marksRead = false;
  bool _disposed = false;

  /// False until the first [refresh] ended.
  bool loaded = false;

  /// Whether this courier's location is of use to anybody: nobody follows a RIZQIM courier, so nothing is said of it.
  /// The shell sets it with every courier who comes to work.
  bool withLocation = true;

  /// What this courier is asked for.
  List<PermissionKind> get kinds => <PermissionKind>[
    for (final PermissionKind kind in PermissionKind.values)
      if (withLocation || kind != PermissionKind.location) kind,
  ];

  PermissionPhase phase(PermissionKind kind) =>
      _phases[kind] ?? PermissionPhase.notAsked;

  PermissionAction action(PermissionKind kind) {
    final PermissionPhase now = phase(kind);
    if (now == PermissionPhase.granted) return PermissionAction.none;
    // the battery exception has no dialog (the app does not hold the permission that would show one)
    if (kind == PermissionKind.battery) return PermissionAction.settings;
    return switch (now) {
      PermissionPhase.blocked => PermissionAction.settings,
      PermissionPhase.revoked =>
        (_canAsk[kind] ?? true)
            ? PermissionAction.ask
            : PermissionAction.settings,
      // the dialog that upgrades to precise is shown once; after that only the settings page is left
      PermissionPhase.approximate =>
        _marks.contains('precise.asked')
            ? PermissionAction.settings
            : PermissionAction.ask,
      _ => PermissionAction.ask,
    };
  }

  /// The explanation screens were closed at least once.
  bool get seen => _marks.contains('seen');

  /// Permissions that were granted once and are not any more (for location: also precise lowered to approximate).
  List<PermissionKind> get lost => <PermissionKind>[
    for (final PermissionKind kind in kinds)
      if (phase(kind) == PermissionPhase.revoked ||
          (phase(kind) == PermissionPhase.approximate &&
              _marks.contains('granted.${kind.name}')))
        kind,
  ];

  /// Whether the explanation screens should be put in front of the person: never seen, or something was lost since
  /// they were seen. A loss is shown once, not at every start.
  bool get shouldShow =>
      !seen ||
      lost.any(
        (PermissionKind kind) => !_marks.contains('lost.seen.${kind.name}'),
      );

  /// A mark of the app's own, next to the flow's: what the person has agreed to or put off.
  bool marked(String mark) => _marks.contains('own.$mark');

  Future<void> setMark(String mark, {bool on = true}) async {
    await _readMarks();
    await (on ? _mark('own.$mark') : _unmark('own.$mark'));
    _changed();
  }

  /// Reads every state again (at start, and when the app comes back to the screen). Never asks anything.
  Future<void> refresh() async {
    await _readMarks();
    for (final PermissionKind kind in PermissionKind.values) {
      await _read(kind);
    }
    loaded = true;
    _changed();
  }

  /// Does what [action] says for [kind], then reads the state again. False when the system page did not open.
  Future<bool> act(PermissionKind kind) async {
    await _readMarks();
    final PermissionAction what = action(kind);
    if (what == PermissionAction.none) return true;
    if (what == PermissionAction.settings) return openSettings(kind);
    try {
      await _mark('asked.${kind.name}');
      if (phase(kind) == PermissionPhase.approximate) {
        await _mark('precise.asked');
      }
      final PermissionState after = kind == PermissionKind.notifications
          ? await _permissions.requestNotifications()
          : await _permissions.requestLocation();
      if (after == PermissionState.blocked) {
        // said once, by the request: every later read says "denied", so it is remembered before anything else runs
        await _mark('blocked.${kind.name}');
      }
      await _apply(kind, after);
    } on Object {
      // the state stays as it was; the button is still there
    }
    _changed();
    return true;
  }

  /// Opens the system page of [kind]; false when none opened. The state is read again by [refresh] when the app is
  /// back on screen.
  Future<bool> openSettings(PermissionKind kind) async {
    bool opened = false;
    try {
      await _mark('asked.${kind.name}');
      opened = await switch (kind) {
        PermissionKind.notifications => _device.openNotificationSettings(),
        PermissionKind.location => _permissions.openSettings(),
        PermissionKind.battery => _device.openBatterySettings(),
      };
    } on Object {
      // nothing opened: the screen says so and keeps its button
    }
    _changed();
    return opened;
  }

  Future<void> markSeen() async {
    await _mark('seen');
    for (final PermissionKind kind in lost) {
      await _mark('lost.seen.${kind.name}');
    }
    _changed();
  }

  Future<void> _read(PermissionKind kind) async {
    try {
      switch (kind) {
        case PermissionKind.notifications:
          await _apply(kind, await _permissions.notifications());
        case PermissionKind.location:
          await _apply(kind, await _permissions.location());
        case PermissionKind.battery:
          // a phone that does not say is not nagged about
          final bool exempt = await _device.batteryExempt() ?? true;
          await _apply(
            kind,
            exempt ? PermissionState.granted : PermissionState.denied,
          );
      }
    } on Object {
      // unreadable: the last known phase stays
    }
  }

  Future<void> _apply(PermissionKind kind, PermissionState said) async {
    PermissionState state = said;
    // "Approximate only" reads as "denied" (precise is not granted), while the request that got it says "granted"
    if (kind == PermissionKind.location && await _approximate()) {
      _canAsk[kind] = true;
      _phases[kind] = PermissionPhase.approximate;
      return;
    }
    if (state == PermissionState.granted) {
      await _mark('granted.${kind.name}');
      await _unmark('blocked.${kind.name}');
      await _unmark('lost.seen.${kind.name}');
      _canAsk[kind] = false;
      _phases[kind] = PermissionPhase.granted;
      return;
    }
    if (_marks.contains('blocked.${kind.name}') ||
        (kind == PermissionKind.notifications && !await _dialogExists())) {
      state = PermissionState.blocked;
    }
    _canAsk[kind] = state == PermissionState.denied;
    if (_marks.contains('granted.${kind.name}')) {
      _phases[kind] = PermissionPhase.revoked;
    } else if (state == PermissionState.blocked) {
      _phases[kind] = PermissionPhase.blocked;
    } else {
      _phases[kind] = _marks.contains('asked.${kind.name}')
          ? PermissionPhase.refused
          : PermissionPhase.notAsked;
    }
  }

  Future<bool> _approximate() async {
    try {
      return await _device.locationApproximate();
    } on Object {
      return false;
    }
  }

  Future<bool> _dialogExists() async {
    try {
      return await _device.notificationDialog();
    } on Object {
      return true;
    }
  }

  Future<void> _readMarks() async {
    if (_marksRead) return;
    try {
      _marks = await _memory.read();
      _marksRead = true;
    } on Object {
      // remembered for this run only
    }
  }

  Future<void> _mark(String mark) async {
    if (!_marks.add(mark)) return;
    try {
      await _memory.add(mark);
    } on Object {
      // remembered for this run only
    }
  }

  Future<void> _unmark(String mark) async {
    if (!_marks.remove(mark)) return;
    try {
      await _memory.remove(mark);
    } on Object {
      // forgotten for this run only
    }
  }

  void _changed() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}
