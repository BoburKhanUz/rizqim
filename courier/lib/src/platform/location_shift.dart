import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/widgets.dart';

import '../services.dart';
import '../shell/session_controller.dart';
import 'courier_platform.dart';
import 'location_tracker.dart';
import 'permission_flow.dart';

/// Why the store does not see the courier now, in the order it is looked for. Each has one thing that repairs it.
enum LocationTrouble {
  /// The courier has not agreed yet: the explanation page.
  consent,

  /// No permission; the system's dialog can be shown (after the explanation).
  permission,

  /// No permission, and only the system's settings change it.
  blocked,

  /// Only the approximate location is granted: useless on a map of a city.
  approximate,

  /// Location is switched off in the phone.
  off,

  /// Everything is granted, and the service does not run.
  stopped,

  /// It runs again, but the phone had stopped it: the maker's instructions.
  killed,
}

/// The location service follows the shift (docs/PHASE7_PLAN.md, K3-A6): it starts with the token the server gives for a
/// shift on this phone and ends with that shift, the sign-out, or another phone taking the shift. What it is told
/// comes from [CourierStore] (`ingest`, `gps`, the deliveries); what it answers comes back here.
///
/// Nothing in the app waits for it. A store that does not follow its couriers sends no `gps` and no `ingest`: then
/// nothing is started, asked or shown.
class ShiftLocation extends ChangeNotifier {
  ShiftLocation({required this._services, required this._platform});

  final CourierServices _services;
  final CourierPlatform _platform;

  static final Expando<ShiftLocation> _all = Expando<ShiftLocation>();

  /// The one of this app; [ShellGate] switches it on.
  static ShiftLocation of(BuildContext context) {
    final CourierServices services = CourierScope.of(context);
    return _all[services] ??= ShiftLocation(
      services: services,
      platform: PlatformScope.of(context),
    );
  }

  /// The server makes a new token with every `/courier/me`; a running service gets one before its own (a day long)
  /// is over, not at every answer.
  static const Duration tokenRefresh = Duration(hours: 6);

  /// A token refused twice within this time: the third is not tried by itself.
  static const Duration refusalPause = Duration(minutes: 5);

  AppLifecycleListener? _lifecycle;
  StreamSubscription<void>? _events;
  bool _on = false;

  Future<void>? _checking;
  bool _again = false;
  Object? _seen;

  TrackerStatus? _status;

  /// What the running service was given; `null`: nothing by this run of the app.
  _Applied? _applied;

  /// Asked for, and the service has not said yet that it runs.
  bool _starting = false;

  /// The token the server has refused, or whose shift it has ended.
  String? _refused;
  DateTime? _refusedAt;
  bool _paused = false;
  String? _rev;
  bool _killedSeen = false;
  LocationTrouble? _trouble;

  CourierStore? get _store => _services.session.phase == SessionPhase.active
      ? _services.session.store
      : null;

  PermissionFlow get _permissions => _platform.permissions;

  // --- what the screens ask ----------------------------------------------------------------------------------------

  /// The store follows its couriers.
  bool get tracked => _store?.gps != null;

  /// The store starts no shift without a location.
  bool get required => tracked && (_store?.settings?.trackingRequired ?? false);

  /// The service belongs to a shift on this phone (whether it runs is [trouble]).
  bool get onShift => _store?.ingest != null;

  /// No order, and the store does not follow a courier without one: the phone's location is not read now.
  bool get resting => _status?.regime == 'silent';

  /// What is wrong while a shift is on; `null`: nothing, or nobody is followed.
  LocationTrouble? get trouble => onShift ? _trouble : null;

  /// What stands in the way before a shift as well: the consent, the permission, the phone's switch.
  LocationTrouble? get obstacle {
    if (!tracked || !_permissions.loaded) return null;
    if (!_agreed) return LocationTrouble.consent;
    return switch (_permissions.phase(PermissionKind.location)) {
      PermissionPhase.granted =>
        _status != null && _status!.known && !_status!.locationEnabled
            ? LocationTrouble.off
            : null,
      PermissionPhase.approximate => LocationTrouble.approximate,
      _ =>
        _permissions.action(PermissionKind.location) == PermissionAction.ask
            ? LocationTrouble.permission
            : LocationTrouble.blocked,
    };
  }

  /// Whether the explanation is put in front of the courier when a shift starts: something can still be asked, and it
  /// was not put off before (a store that insists asks every time).
  bool get shouldAsk {
    final LocationTrouble? now = obstacle;
    return (now == LocationTrouble.consent ||
            now == LocationTrouble.permission) &&
        (required || !_permissions.marked(_mark('later')));
  }

  /// `location_enabled` of `shift/start`. `null` when the store follows nobody or the phone does not say: such a start is
  /// never refused. Never keeps a shift waiting.
  Future<bool?> enabled() async {
    if (!tracked) return null;
    try {
      await _permissions.refresh().timeout(const Duration(seconds: 2));
      final TrackerStatus now = await _services.tracker.status().timeout(
        const Duration(seconds: 2),
      );
      if (!now.known) return null;
      _status = now;
      return obstacle == null;
    } on Object {
      return null;
    }
  }

  // --- what the courier decides ------------------------------------------------------------------------------------

  /// "I agree": remembered for this courier on this phone; then the system asks, if it can. The only way the permission is
  /// asked for in a store that follows its couriers.
  Future<void> agree() async {
    await _permissions.setMark(_mark('agreed'));
    await _permissions.setMark(_mark('later'), on: false);
    if (_permissions.action(PermissionKind.location) == PermissionAction.ask) {
      await _permissions.act(PermissionKind.location);
    }
    await check();
  }

  /// "Not now".
  Future<void> later() => _permissions.setMark(_mark('later'));

  /// The button of [LocationTrouble.stopped].
  Future<void> restart() async {
    _refused = null;
    _paused = false;
    _applied = null;
    _starting = false;
    await _store?.refresh(unconditional: true);
    await check();
  }

  /// The maker's instructions were opened.
  void killedSeen() {
    _killedSeen = true;
    _look();
    notifyListeners();
  }

  bool get _agreed => _permissions.marked(_mark('agreed'));

  String _mark(String what) =>
      'location.$what.${_store?.owner?.courierId ?? 0}';

  // --- following the shift -----------------------------------------------------------------------------------------

  void start() {
    if (_on) return;
    _on = true;
    _services.session.addListener(_changed);
    _permissions.addListener(_changed);
    _services.fieldTestBusy.addListener(_told);
    _events = _services.tracker.changes.listen((void _) => _told());
    _lifecycle = AppLifecycleListener(onResume: _resumed);
    _told();
  }

  void stop() {
    if (!_on) return;
    _on = false;
    _services.session.removeListener(_changed);
    _permissions.removeListener(_changed);
    _services.fieldTestBusy.removeListener(_told);
    unawaited(_events?.cancel());
    _lifecycle?.dispose();
  }

  void _told() => unawaited(check());

  void _resumed() {
    // A start that has not come to anything by now never will
    _starting = false;
    _told();
  }

  /// The store and the permissions say something often: the phone is asked only when it matters to the service.
  void _changed() {
    if (_plan().key != _seen) _told();
  }

  /// Looks at everything again and tells the service what has changed.
  Future<void> check() {
    _again = true;
    return _checking ??= _loop().whenComplete(() => _checking = null);
  }

  Future<void> _loop() async {
    while (_again && _on) {
      _again = false;
      try {
        await _once();
      } on Object {
        // The phone refused to talk: the shift goes on, the next event looks again
      }
    }
  }

  Future<void> _once() async {
    if (_services.fieldTestBusy.value) return;
    final LocationTracker tracker = _services.tracker;
    _Plan plan = _plan();
    _seen = plan.key;
    if (plan.what == _What.leave) return;
    TrackerStatus now = await tracker.status();
    if (now.mode == TrackerMode.test.name && (now.running || now.wanted)) {
      // The field test has the service; the shift gets it back when the test ends
      _applied = null;
      _status = now;
      return _look();
    }
    _hear(now);
    plan = _plan();
    _seen = plan.key;
    if (plan.what == _What.stop) {
      // `wanted` is also true for a service that is dead: its token is still on the phone
      if (now.running || now.wanted || _applied != null) {
        await tracker.stop();
        now = await tracker.status();
      }
      _forget();
    } else if (plan.what == _What.run) {
      if (now.running) _starting = false;
      final _Applied? had = _applied;
      final bool visible = switch (WidgetsBinding.instance.lifecycleState) {
        null || AppLifecycleState.resumed || AppLifecycleState.inactive => true,
        _ => false,
      };
      final bool wanted =
          had == null ||
          had.key != plan.key ||
          (!now.running && !_starting) ||
          (had.token != plan.start!.token &&
              _services.clock().difference(had.at) > tokenRefresh);
      // Android starts such a service only for an app on the screen; one that runs can be told anything any time
      if (wanted && (now.running || visible)) {
        final TrackerStartResult result = await tracker.start(plan.start!);
        _starting = result == TrackerStartResult.started && !now.running;
        _applied = result == TrackerStartResult.started
            ? _Applied(plan.key, plan.start!.token!, _services.clock())
            : null;
        now = await tracker.status();
        if (now.running) _starting = false;
      }
    }
    _status = now;
    _look();
  }

  /// What the service says about the server: something changed (`rev`), or the token is not good any more.
  void _hear(TrackerStatus now) {
    final CourierStore? store = _store;
    if (store == null) return;
    final String? rev = now.rev;
    if (rev != null && rev != _rev) {
      _rev = rev;
      if (rev != store.me?.rev) store.onChanged();
    }
    final _Applied? had = _applied;
    if (had == null ||
        now.running ||
        now.wanted ||
        (now.lastStop != TrackerStop.ingestInvalid &&
            now.lastStop != TrackerStop.shiftEnded)) {
      return;
    }
    // Over, or only this token: `/courier/me` knows. An open shift brings a new token with it
    final DateTime at = _services.clock();
    _paused = _refusedAt != null && at.difference(_refusedAt!) < refusalPause;
    _refusedAt = at;
    _refused = had.token;
    _applied = null;
    _starting = false;
    unawaited(store.refresh(unconditional: true));
  }

  _Plan _plan() {
    switch (_services.session.phase) {
      case SessionPhase.leaving || SessionPhase.signedOut:
        return const _Plan(_What.stop, 'out');
      case SessionPhase.active:
        break;
      default:
        // Not known yet who is at work: a service from before goes on
        return const _Plan(_What.leave, 'unknown');
    }
    final CourierStore store = _services.session.store!;
    if (!store.trackingKnown) return const _Plan(_What.leave, 'unknown');
    final Ingest? ingest = store.ingest;
    final GpsConfig? gps = store.gps;
    if (ingest == null || gps == null || ingest.token.isEmpty) {
      return const _Plan(_What.stop, 'none');
    }
    // Nothing is collected before the courier has agreed, also when the permission is there from before
    if (!_permissions.loaded) return const _Plan(_What.leave, 'unread');
    if (!_agreed) return const _Plan(_What.stop, 'consent');
    final PermissionPhase phase = _permissions.phase(PermissionKind.location);
    if (phase != PermissionPhase.granted) return _Plan(_What.wait, phase);
    if (_paused && _services.clock().difference(_refusedAt!) >= refusalPause) {
      _paused = false;
    }
    if (ingest.token == _refused || _paused) {
      return _Plan(_What.wait, 'refused $_paused');
    }
    final bool active = store.deliveries.any(
      (Delivery d) => const <DeliveryState>{
        DeliveryState.accepted,
        DeliveryState.pickedUp,
        DeliveryState.atCustomer,
      }.contains(d.state),
    );
    final TrackerSettings settings = TrackerSettings(
      activeSampleS: gps.active.sampleS,
      activeDistanceM: gps.active.minDistanceM,
      activeUploadS: gps.active.uploadS,
      idleSampleS: gps.idle?.sampleS,
      idleDistanceM: gps.idle?.minDistanceM,
      idleUploadS: gps.idle?.uploadS,
      pausedSampleS: gps.pausedSampleS,
      heartbeatS: gps.pausedHeartbeatS,
      maxBatch: gps.maxBatch,
      maxAgeS: gps.maxAgeS,
    );
    return _Plan(
      _What.run,
      '${store.shift?.uuid} $active ${gps.idle != null} ${ingest.url} ${settings.toMap()}',
      TrackerStart(
        mode: TrackerMode.ingest,
        url: ingest.url,
        token: ingest.token,
        activeDelivery: active,
        trackIdle: gps.idle != null,
        settings: settings,
      ),
    );
  }

  /// The shift is over: nothing of it stays here either, the token first of all.
  void _forget() {
    _applied = null;
    _starting = false;
    _refused = null;
    _refusedAt = null;
    _paused = false;
    _rev = null;
    _killedSeen = false;
  }

  void _look() {
    final TrackerStatus? now = _status;
    _trouble = now == null || !now.known || now.mode == TrackerMode.test.name
        ? null
        : obstacle ??
              (!now.running && !_starting
                  ? LocationTrouble.stopped
                  : (now.wasKilled && !_killedSeen
                        ? LocationTrouble.killed
                        : null));
    if (_on) notifyListeners();
  }
}

enum _What {
  /// Nothing is known: whatever runs goes on.
  leave,
  stop,

  /// Something is missing that is not here to give: the service is neither started nor stopped.
  wait,
  run,
}

class _Plan {
  const _Plan(this.what, this.key, [this.start]);

  final _What what;

  /// Without the token: a new one alone is no reason to start again.
  final Object key;
  final TrackerStart? start;
}

class _Applied {
  const _Applied(this.key, this.token, this.at);

  final Object key;
  final String token;
  final DateTime at;
}
