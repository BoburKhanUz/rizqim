import 'dart:async';
import 'dart:math';

import 'package:dio/dio.dart' show Dio;
import 'package:rizqim_api/rizqim_api.dart'
    show
        AuthEvent,
        AuthEventKind,
        CapturedRead,
        ChannelRevision,
        HeartbeatVerdict,
        ReadTracking,
        RevisionVerdict,
        RizqimClient,
        SecureKeyValueStore;

import 'api/partner_api.dart';
import 'api/partner_exception.dart';
import 'clock/server_clock.dart';
import 'live/partner_live.dart';
import 'models/bootstrap.dart';
import 'models/enums.dart';
import 'models/json.dart';
import 'refresh/partner_refresher.dart';
import 'repository/alarm_store.dart';
import 'repository/alarms_repository.dart';
import 'repository/branches_repository.dart';
import 'repository/orders_repository.dart';
import 'repository/session_repository.dart';
import 'repository/settings_repositories.dart';
import 'repository/stock_photo_repository.dart';
import 'repository/stop_list_repository.dart';
import 'repository/sms_settings_repository.dart';
import 'repository/today_repository.dart';

/// The data layer of the partner app: one per phone. See the package README.
class PartnerData {
  /// [client] was made with `clock: clock.now` ([connect] does), so that a wrong phone clock never makes a token look
  /// expired or alive.
  PartnerData({
    required this.client,
    required this.clock,
    required SecureKeyValueStore store,
    required String appVersion,
    String deviceName = '',
    String platform = 'android',
    PartnerLive? live,
    RefreshPlan plan = const RefreshPlan(),
    bool timers = true,
    Random? random,
  }) : live = live ?? RizqimPartnerLive(client) {
    api = PartnerApi(client, clock)
      ..onUnauthorized = () {
        _end(SessionEnd.expired);
        // The server refused a fresh token: the kept one is worth nothing
        unawaited(client.auth.signOutUser(reason: 'unauthorized'));
      };
    _alarmStore = AlarmStore(clock: clock, timers: timers);
    _refresher = PartnerRefresher(
      read: _read,
      isLive: () => this.live.isLive,
      plan: plan,
      intervals: () => this.live.intervals,
      clock: _runtime,
      random: random,
      timers: timers,
    );
    session = SessionRepository(
      api,
      store,
      appVersion: appVersion,
      deviceName: deviceName,
      platform: platform,
      onSignedIn: _begin,
      onEnd: _end,
      onBranch: () => orders.look(),
      timers: timers,
    );
    alarms = AlarmsRepository(api, _alarmStore, requestRead: _request);
    orders = OrdersRepository(
      api,
      _alarmStore,
      requestRead: _request,
      branch: () => session.branchId,
      me: () => session.bootstrap?.userId,
      random: random,
    );
    alertSettings = AlertSettingsRepository(api, onChanged: _bootstrapChanged);
    devices = DevicesRepository(api);
    branches = BranchesRepository(
      api,
      clock,
      onChanged: () => _bootstrapDue = true,
      timers: timers,
    );
    stopList = StopListRepository(api, clock, timers: timers);
    stockPhotos = StockPhotoRepository(
      api,
      store,
      owner: () => switch (session.bootstrap) {
        final Bootstrap b => (user: b.userId, store: b.storeId),
        null => null,
      },
      may: () => session.can(PartnerPermission.stockManage),
      changed: () => session.touch(),
      forbidden: _bootstrapChanged,
      now: clock.now,
      timers: timers,
      random: random,
    );
    clock.onJump = () {
      _alarmStore.look();
      branches.lane.schedule();
      stopList.lane.schedule();
    };
    _subs
      ..add(client.auth.events.listen(_onAuth))
      ..add(this.live.events.listen(_onEvent))
      ..add(this.live.heartbeats.listen(_onHeartbeat))
      ..add(this.live.changes.listen((_) => _refresher.liveChanged()))
      ..add(
        this.live.resubscribed.listen((_) {
          _aroundDue();
          _refresher.request();
        }),
      );
  }

  factory PartnerData.connect({
    required String baseUrl,
    required SecureKeyValueStore store,
    required String appVersion,
    String app = 'partner',
    String deviceName = '',
    String platform = 'android',
    Dio? dio,
    PartnerLive Function(RizqimClient client)? live,
    RefreshPlan plan = const RefreshPlan(),
    bool timers = true,
    DateTime Function()? phoneClock,
    Duration Function()? elapsed,
    Random? random,
  }) {
    final ServerClock clock = ServerClock(phone: phoneClock, elapsed: elapsed);
    final RizqimClient client = RizqimClient(
      baseUrl: baseUrl,
      store: store,
      dio: dio,
      clock: clock.now,
      app: app,
      appVersion: appVersion,
    );
    return PartnerData(
      client: client,
      clock: clock,
      store: store,
      appVersion: appVersion,
      deviceName: deviceName,
      platform: platform,
      live: live?.call(client),
      plan: plan,
      timers: timers,
      random: random,
    );
  }

  final RizqimClient client;

  /// The server's time.
  final ServerClock clock;
  final PartnerLive live;
  late final PartnerApi api;
  late final SessionRepository session;
  late final OrdersRepository orders;
  late final AlarmsRepository alarms;
  late final AlertSettingsRepository alertSettings;
  late final DevicesRepository devices;
  late final BranchesRepository branches;
  late final StopListRepository stopList;
  late final StockPhotoRepository stockPhotos;
  late final TodayRepository today = TodayRepository(api);
  late final SmsSettingsRepository smsSettings = SmsSettingsRepository(api);

  late final AlarmStore _alarmStore;
  late final PartnerRefresher _refresher;
  final List<StreamSubscription<Object?>> _subs =
      <StreamSubscription<Object?>>[];
  ChannelRevision? _revision;
  int? _session;
  bool _front = true;
  bool _bootstrapDue = true;
  Duration? _bootstrapAt;

  /// What the last alarms and bootstrap, and the last list of orders ended with; `null`: well.
  PartnerException? _alarmProblem;
  PartnerException? _ordersProblem;

  Future<void>? _ordersRunning;
  bool _ordersAgain = false;
  bool _ordersUnconditional = false;

  /// The revision the last read of the alarms proved: the list of orders, asked for after it, shows no less.
  ({ChannelRevision of, BigInt? token})? _proven;

  /// Who hears which branch changes without this phone: read again this often.
  static const Duration bootstrapEvery = Duration(minutes: 5);

  /// The refresher measures with the counter, not with a clock somebody can set.
  DateTime _runtime() => DateTime.fromMicrosecondsSinceEpoch(
    clock.elapsed.inMicroseconds,
    isUtc: true,
  );

  /// Brings the kept session back and starts reading. Without one: `session.stage` is `signedOut`.
  Future<void> start() async {
    try {
      await client.auth.restore();
    } on Object {
      // An unreadable store is a signed-out app, never a white screen
    }
    if (client.auth.user == null) {
      unawaited(session.signOuts.deliver());
      stockPhotos.clear();
    }
    if (client.auth.user == null || _session != null) return;
    if (await session.wasSigningOut) {
      unawaited(session.finishSignOut());
      return;
    }
    unawaited(session.signOuts.deliver());
    _begin();
  }

  /// The app is on the screen or not. Not: no timer and no live channel (docs/PHASE8_PLAN.md 4.2: Android closes the
  /// socket of an app nobody sees sooner or later, and the push rings there), only [onPush] reads. Back in front, the
  /// channel is opened and everything read at once.
  void setForeground(bool value) {
    _front = value;
    if (value) {
      _bootstrapDue = true;
      final Bootstrap? b = session.bootstrap;
      if (b != null) _openLive(b);
    } else {
      unawaited(live.close());
      _revision?.forget();
    }
    branches.lane.setForeground(value);
    stopList.lane.setForeground(value);
    stockPhotos.setForeground(value);
    _refresher.setForeground(value);
    session.signOuts.setForeground(value);
  }

  /// "Pull to refresh": completes when the read is done, the orders, the branches and the stop-list on the screen too. It never throws: `session.problem`,
  /// `orders.problem`.
  Future<void> refresh() async {
    if (_session == null) return;
    final int? mine = _session;
    _bootstrapDue = true;
    _aroundDue();
    await _refresher.refreshNow(unconditional: true);
    await _ordersRunning;
    if (_session != mine || session.stage == SessionStage.refused) return;
    await (branches.lane.settled, stopList.lane.settled).wait;
  }

  /// A push of an alarm (or a tap on it), also in the background: read now; completes with the alarms, the orders follow.
  /// What the push says is not shown.
  Future<void> onPush(Map<Object?, Object?> data) async {
    if (_session == null || data['type'] != 'order_alert') return;
    if (data['event'] == 'test') return;
    await _refresher.refreshNow();
  }

  // --- the session ------------------------------------------------------------------------------------------------

  void _onAuth(AuthEvent e) {
    switch (e.kind) {
      // Also a sign-in that did not go through [session] (the field test of H0)
      case AuthEventKind.userSignedIn:
        _begin();
      case AuthEventKind.userSignedOut:
        // Told a moment later: somebody else may be signed in by now
        if (client.auth.user == null) _end(SessionEnd.expired);
      default:
    }
  }

  void _begin() {
    if (client.auth.user == null || _session == client.auth.userSessionId) {
      return;
    }
    if (_session != null) _wipe();
    _session = client.auth.userSessionId;
    api.open = true;
    _bootstrapDue = true;
    session.begin();
    _refresher.start();
  }

  void _end(SessionEnd why) {
    if (_session == null) return;
    _session = null;
    api.open = false;
    _wipe();
    session.end(why);
  }

  /// Nothing of the person or the store stays in memory, and no answer that is still under way is let in.
  void _wipe() {
    _refresher.stop();
    unawaited(live.close());
    _revision = null;
    _ordersRunning = null;
    _ordersAgain = false;
    _ordersUnconditional = false;
    _proven = null;
    _alarmProblem = null;
    _ordersProblem = null;
    orders.clear();
    alarms.clear();
    alertSettings.clear();
    branches.clear();
    stopList.clear();
    stockPhotos.clear();
  }

  // --- reading ----------------------------------------------------------------------------------------------------

  void _request() => _refresher.request(inBackground: true);

  void _bootstrapChanged() {
    _bootstrapDue = true;
    if (_session == null) return;
    if (alertSettings.unsure) session.touch();
    _request();
  }

  Future<RefreshResult> _read({required bool unconditional}) async {
    final int? mine = _session;
    if (mine == null) return const RefreshResult.stop();
    final ChannelRevision? revision = _revision;
    final CapturedRead<RefreshResult> read = await ReadTracking.capture(
      () => _readAll(mine, unconditional: unconditional),
      unconditional: unconditional,
    );
    if (_session != mine) return const RefreshResult.stop();
    final bool well = read.value.ok && !read.value.soon;
    final String? scope = revision?.scope;
    _proven = null;
    if (revision != null && identical(revision, _revision)) {
      if (!well) {
        revision.forget();
      } else {
        // Told to it when the orders have come as well
        _proven = (
          of: revision,
          token: scope == null ? null : read.reads.revisionFor(scope),
        );
      }
    }
    if (_ordersDue) {
      unawaited(_readOrders(mine, unconditional: unconditional));
      // Lanes of their own as well
      branches.lane.look();
      stopList.look();
    }
    return well && _ordersProblem != null
        ? const RefreshResult.ok(soon: true)
        : read.value;
  }

  /// The person is in the app, or was let in before (then the alarms are read as well).
  bool _ordersDue = false;

  /// The list of orders has a lane of its own: one that hangs (a slow server, five pages on a bad line) must not hold up
  /// the next alarm. One at a time; what is asked for meanwhile is one more list after it.
  Future<void> _readOrders(int mine, {required bool unconditional}) {
    _ordersAgain = true;
    _ordersUnconditional = _ordersUnconditional || unconditional;
    return _ordersRunning ??= _runOrders(mine);
  }

  Future<void> _runOrders(int mine) async {
    do {
      _ordersAgain = false;
      final bool all = _ordersUnconditional;
      _ordersUnconditional = false;
      final ({ChannelRevision of, BigInt? token})? proven = _proven;
      final PartnerException? before = orders.problem;
      final PartnerException? e = (await ReadTracking.capture(
        _tryOrders,
        unconditional: all,
      )).value;
      if (_session != mine) return;
      if (session.stage == SessionStage.refused) break;
      // An account without orders.view: that is no reason to hurry, but a new right to learn of
      final bool forbidden = e?.isForbidden ?? false;
      if (forbidden && !(before?.isForbidden ?? false)) _bootstrapDue = true;
      _ordersProblem = forbidden ? null : e;
      if (_ordersProblem != null) {
        _revision?.forget();
      } else if (proven != null && identical(proven.of, _revision)) {
        proven.of.read(proven.token);
      }
      _refresher.soon(value: _alarmProblem != null || _ordersProblem != null);
      session.readEnded(_alarmProblem ?? _ordersProblem);
    } while (_ordersAgain);
    // In one step with the last look at [_ordersAgain]
    _ordersRunning = null;
  }

  Future<PartnerException?> _tryOrders() async {
    try {
      await orders.read();
      return null;
    } on PartnerException catch (e) {
      return e;
    } on Object catch (e, st) {
      // A mistake in a listener; the app's error report hears of it
      Zone.current.handleUncaughtError(e, st);
      return const PartnerException(failure: ApiFailure.unexpected);
    }
  }

  void _readEnded(PartnerException? alarmProblem) {
    _alarmProblem = alarmProblem;
    session.readEnded(alarmProblem ?? _ordersProblem);
  }

  /// The alarms and the bootstrap.
  Future<RefreshResult> _readAll(
    int mine, {
    required bool unconditional,
  }) async {
    _ordersDue = false;
    // Nobody rings at a phone the app is not for (a cashier's): not even asked for
    if (session.stage == SessionStage.refused) {
      final PartnerException? problem = await _readBootstrap(mine);
      if (_session != mine) return const RefreshResult.stop();
      if (session.stage == SessionStage.refused) {
        _readEnded(problem);
        return problem == null
            ? const RefreshResult.ok()
            : AlarmsRepository.resultOf(problem);
      }
    }
    // Is it somebody the app is for? Until the server says so no alarm is read, except for an account it let in before:
    // a bootstrap that fails must not keep their alarms silent
    PartnerException? problem;
    final bool first = session.stage == SessionStage.starting;
    if (first) {
      problem = await _readBootstrap(mine);
      if (_session != mine) return const RefreshResult.stop();
      if (session.stage == SessionStage.refused) {
        _readEnded(null);
        return const RefreshResult.ok();
      }
      final bool wait = problem != null && !await session.wasAdmitted;
      if (_session != mine) return const RefreshResult.stop();
      if (wait) {
        _readEnded(problem);
        return AlarmsRepository.resultOf(problem);
      }
    }
    // From then on the alarm waits for nothing
    PartnerException? alarmProblem;
    try {
      await alarms.read(unconditional: unconditional);
    } on PartnerException catch (e) {
      alarmProblem = e;
    }
    if (_session != mine) return const RefreshResult.stop();
    final bool forbidden = alarmProblem?.isForbidden ?? false;
    if (forbidden) _bootstrapDue = true;

    if (!first) problem = await _readBootstrap(mine);
    if (_session != mine) return const RefreshResult.stop();

    _ordersDue = session.stage != SessionStage.refused;

    final bool alarmFailed = alarmProblem != null && !forbidden;
    _readEnded(alarmFailed ? alarmProblem : problem);
    if (alarmProblem == null) session.alarmsAnswered();
    return alarmFailed
        ? AlarmsRepository.resultOf(alarmProblem)
        : RefreshResult.ok(soon: problem != null);
  }

  /// The failure of a bootstrap that was due and did not come.
  Future<PartnerException?> _readBootstrap(int mine) async {
    final Duration? last = _bootstrapAt;
    if (!_bootstrapDue &&
        session.stage == SessionStage.ready &&
        last != null &&
        clock.elapsed - last < bootstrapEvery) {
      return null;
    }
    _bootstrapDue = false;
    final int mark = alertSettings.mark;
    try {
      final Bootstrap b = await api.bootstrap();
      if (_session != mine) return null;
      alertSettings.readSince(mark);
      _bootstrapAt = clock.elapsed;
      _alarmStore.belongTo(b.storeId);
      session.ready(b);
      unawaited(stockPhotos.readFeatures());
      _openLive(b);
      return null;
    } on PartnerException catch (e) {
      if (_session != mine) return e;
      if (e.isForbidden) {
        // Another role now, or the app is switched off for the store: what it showed is not theirs to see
        orders.clear();
        alarms.clear();
        branches.clear();
        stopList.clear();
        unawaited(live.close());
        _revision = null;
        _ordersProblem = null;
        session.refused(e);
        return null;
      }
      _bootstrapDue = true;
      return e;
    }
  }

  void _openLive(Bootstrap b) {
    if (!_front) return;
    final String channel = partnerChannel(
      storeId: b.storeId,
      branchId: b.branchId,
    );
    if (_revision?.channelKey != ChannelRevision.channelKeyOf(channel)) {
      _revision = ChannelRevision(channel);
    }
    live.open(channel);
  }

  /// The branches and the stop-list are read with the next read of the alarms.
  void _aroundDue() {
    branches.lane.due();
    stopList.lane.due();
  }

  void _onEvent(PartnerLiveEvent e) {
    if (_session == null) return;
    final RevisionVerdict verdict =
        _revision?.event(e.data) ?? RevisionVerdict.read;
    if (e.name == PartnerLiveEvent.alertClosed) {
      alarms.onClosed(
        intOf(e.data['alert_id']) ?? 0,
        intOf(e.data['version']) ?? 0,
        AlertState.parse(e.data['state']),
      );
    }
    // An order changes neither the branches nor the menu
    if (!e.isAlert && !e.name.startsWith('order.')) _aroundDue();
    // An alarm is read whatever its `rev` says: a small request against a missed order
    if (e.isAlert || verdict == RevisionVerdict.read) _refresher.request();
  }

  void _onHeartbeat(PartnerLiveEvent e) {
    final HeartbeatVerdict? v = _revision?.heartbeat(e.data);
    if (v == null || v == HeartbeatVerdict.fine) return;
    _aroundDue();
    _refresher.request();
  }

  Future<void> dispose() async {
    // No timer lives on, whatever the rest waits for
    _refresher.stop();
    final Future<void> alarmsDisposed = _alarmStore.dispose();
    for (final StreamSubscription<Object?> s in _subs) {
      await s.cancel();
    }
    _session = null;
    api.open = false;
    await live.close();
    await orders.dispose();
    await alarmsDisposed;
    await branches.lane.dispose();
    await stopList.lane.dispose();
    await stockPhotos.dispose();
    await session.dispose();
  }
}
