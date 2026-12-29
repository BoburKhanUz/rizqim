import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../app_config.dart';
import '../../platform/location_tracker.dart';
import '../../platform/permissions.dart';
import '../../services.dart';
import 'field_test_log.dart';
import 'field_test_stats.dart';

/// Why a run did not start; the page words it (`fieldTest.problem.<name>`).
enum FieldTestProblem {
  permission,
  permissionBlocked,

  /// Only "approximate" location was granted.
  permissionCoarse,
  locationOff,
  notAllowed,

  /// This build has no `https://` address to test against (an ordinary build, not the field-test one).
  config,
  unsupported,
}

/// The field test screen's state (docs/PHASE7_PLAN.md 3.1, K0-T). The Kotlin service does the measuring and writes
/// the journal, also with the app swiped away or killed; this controller starts and stops it, reads the journal and
/// computes the table. The chosen scenario and attempt are kept on the phone, because two of the scenarios kill the
/// app; the table itself is always computed for the scenario the journal's own `start` line names.
class FieldTestController extends ChangeNotifier {
  FieldTestController(
    this.services, {
    this.refreshEvery = const Duration(seconds: 5),
  });

  final CourierServices services;
  final Duration refreshEvery;

  static const String _scenarioKey = 'courier.field_test.scenario';
  static const String _runKey = 'courier.field_test.run';

  FieldScenario _scenario = FieldScenario.walk60;
  int _run = 1;
  TrackerStatus _status = const TrackerStatus();
  DeviceFacts _device = const DeviceFacts();
  FieldReport? _report;
  FieldTestProblem? _problem;
  bool _busy = false;
  bool _loaded = false;
  bool _disposed = false;
  Timer? _timer;

  FieldScenario get scenario => _scenario;

  /// 1: factory settings; 2: after the maker's instructions (autostart, "unrestricted", lock in recent apps).
  int get run => _run;
  TrackerStatus get status => _status;
  DeviceFacts get device => _device;

  /// The table of the last run; `null` before the first one.
  FieldReport? get report => _report;
  FieldTestProblem? get problem => _problem;
  bool get busy => _busy;
  bool get loaded => _loaded;

  /// The service is measuring (or was killed while measuring and returns when the app is opened). Not when it
  /// cannot return by itself ([TrackerStatus.stuck]): then Start is offered again.
  bool get running => _status.running || (_status.wanted && !_status.stuck);

  /// The address the test sends its requests to.
  String get _url => services.fieldTestUrl ?? AppConfig.fieldTestHealthUrl;

  /// Reads what was chosen and what the service is doing, then keeps the table fresh while the page is open.
  Future<void> open() async {
    try {
      final SharedPreferences prefs = await SharedPreferences.getInstance();
      _scenario = FieldScenario.of(prefs.getString(_scenarioKey));
      _run = prefs.getInt(_runKey) == 2 ? 2 : 1;
    } on Object {
      // the defaults
    }
    _device = await services.tracker.device();
    await refresh();
    _loaded = true;
    _notify();
    _timer?.cancel();
    _timer = Timer.periodic(refreshEvery, (Timer _) => unawaited(refresh()));
  }

  Future<void> choose({FieldScenario? scenario, int? run}) async {
    if (running) return;
    _scenario = scenario ?? _scenario;
    _run = run ?? _run;
    _report = null;
    _notify();
    try {
      final SharedPreferences prefs = await SharedPreferences.getInstance();
      await prefs.setString(_scenarioKey, _scenario.name);
      await prefs.setInt(_runKey, _run);
    } on Object {
      // kept for this launch only
    }
  }

  /// Whether the system dialog for location must be shown first (the page explains why before calling [start]).
  Future<bool> needsLocationPermission() async =>
      await services.permissions.location() != PermissionState.granted;

  /// Starts a new run: asks for the permissions, empties the journal, starts the service in test mode.
  Future<void> start() async {
    if (_busy || running) return;
    _busy = true;
    services.fieldTestBusy.value = true;
    _problem = null;
    _notify();
    try {
      if (!AppConfig.fieldTestUrlAllowed(_url)) {
        _problem = FieldTestProblem.config;
        return;
      }
      PermissionState location = await services.permissions.location();
      if (location == PermissionState.denied) {
        location = await services.permissions.requestLocation();
      }
      if (location != PermissionState.granted) {
        _problem = location == PermissionState.blocked
            ? FieldTestProblem.permissionBlocked
            : FieldTestProblem.permission;
        return;
      }
      // The service's notification is hidden without this (Android 13+); the measuring does not depend on it
      if (await services.permissions.notifications() ==
          PermissionState.denied) {
        await services.permissions.requestNotifications();
      }
      await services.tracker.stop();
      await services.tracker.clearFieldTest();
      final TrackerStartResult result = await services.tracker.start(
        TrackerStart(
          mode: TrackerMode.test,
          url: _url,
          activeDelivery: true,
          keepActive: _scenario.keepActive,
          label: _scenario.name,
          attempt: '$_run',
        ),
      );
      _problem = switch (result) {
        TrackerStartResult.started => null,
        TrackerStartResult.permission => FieldTestProblem.permission,
        TrackerStartResult.permissionCoarse =>
          FieldTestProblem.permissionCoarse,
        TrackerStartResult.locationOff => FieldTestProblem.locationOff,
        TrackerStartResult.notAllowed => FieldTestProblem.notAllowed,
        TrackerStartResult.config => FieldTestProblem.config,
        TrackerStartResult.unsupported => FieldTestProblem.unsupported,
      };
    } finally {
      _busy = false;
      services.fieldTestBusy.value = false;
      await refresh();
    }
  }

  Future<void> stop() async {
    if (_busy) return;
    _busy = true;
    services.fieldTestBusy.value = true;
    _notify();
    try {
      await services.tracker.stop();
    } finally {
      _busy = false;
      services.fieldTestBusy.value = false;
      await refresh();
    }
  }

  /// Reads the service's state and the journal again.
  Future<void> refresh() async {
    final TrackerStatus status = await services.tracker.status();
    final String log = await services.tracker.fieldTestLog();
    if (_disposed) return;
    _status = status;
    // The journal says which scenario it was recorded for; the chosen one only serves a journal that names none
    _report = computeFieldReport(
      parseFieldLog(log),
      services.clock(),
      fallback: _scenario,
    );
    if (status.stuck && !_busy) {
      // "Only this time" ended with the app, or location was switched off: say why nothing is measured
      _problem = status.permissionCoarse
          ? FieldTestProblem.permissionCoarse
          : !status.permission
          ? FieldTestProblem.permission
          : FieldTestProblem.locationOff;
    }
    _notify();
  }

  /// The result as plain text for "Natijani ulashish"; the labels word a row, a scenario and an attempt in the app's
  /// language. Holds the build, the phone's model and the numbers; never a coordinate, a name or a token. The
  /// scenario and the attempt are the journal's own.
  String shareText({
    required String Function(FieldRowKind kind) rowLabel,
    required String Function(FieldScenario scenario) scenarioLabel,
    required String Function(int attempt) attemptLabel,
  }) {
    final FieldReport? report = _report;
    final StringBuffer out = StringBuffer()
      ..writeln('Rizqim Kuryer ${AppConfig.buildName}: dala sinovi')
      ..writeln(
        '${_device.name} · Android ${_device.release} (API ${_device.sdk})',
      )
      ..writeln(
        '${scenarioLabel(report?.scenario ?? _scenario)} · '
        '${attemptLabel(report?.attempt ?? _run)}',
      )
      ..writeln(
        'battery_unrestricted=${_device.batteryUnrestricted} '
        'power_save=${_device.powerSave} source=${_status.source ?? '-'}',
      );
    if (report == null) {
      out.writeln('-');
      return out.toString();
    }
    out.writeln(
      '${report.started?.toIso8601String() ?? '-'} … ${report.ended?.toIso8601String() ?? '-'} '
      '(${report.measured.inMinutes} min, fixes=${report.fixes}, requests=${report.requests}, '
      'finished=${report.finished}, complete=${report.complete})',
    );
    for (final FieldRow row in report.rows) {
      final String mark = switch (row.state) {
        RowState.pass => '[OK]',
        RowState.fail => '[FAIL]',
        RowState.pending => '[...]',
      };
      out.writeln(
        '$mark ${rowLabel(row.kind)}: ${row.value}'
        '${row.limit.isEmpty ? '' : ' (${row.limit})'}',
      );
    }
    // Not judged: what only a phone can tell about standing still (docs/COURIER_FIELD_TEST.md, "K3 o'lchovlari")
    if (report.regimes.isNotEmpty) {
      String clock(int t) =>
          DateTime.fromMillisecondsSinceEpoch(t)
              .toIso8601String()
              .substring(11, 19);
      out.writeln(
        'regimes: ${report.regimes.map((RegimeEvent e) => '${clock(e.t)} ${e.regime}').join(', ')}',
      );
    }
    final List<int> still = report.pausedAccuracy;
    if (still.isNotEmpty) {
      out.writeln(
        'paused fixes: ${still.length}, median ${still[still.length ~/ 2]} m, '
        'over 100 m: ${still.where((int m) => m > 100).length}',
      );
    }
    out.writeln(
      report.passed
          ? 'RESULT: PASS'
          : report.failed
          ? 'RESULT: FAIL'
          : 'RESULT: RUNNING',
    );
    return out.toString();
  }

  Future<bool> share(String text) =>
      services.tracker.share(text, subject: 'Rizqim Kuryer: dala sinovi');

  Future<bool> openBatterySettings() => services.tracker.openBatterySettings();

  Future<bool> openAppSettings() => services.permissions.openSettings();

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    _timer?.cancel();
    super.dispose();
  }
}
