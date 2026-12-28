import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';

import '../../l10n/l10n.dart';
import '../../platform/alert_platform.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/sign_out.dart';
import '../../shell/store_time.dart';
import '../cancel/routes.dart';
import '../onboarding/routes.dart';
import '../order_detail/routes.dart';
import '../orders/order_words.dart';
import 'alarm_desk.dart';

/// An alarm for the window.
sealed class AlarmItem {
  const AlarmItem();

  String get key;

  /// Since when it waits, by the server's clock.
  DateTime? get since;
}

/// One of the server's list: the store signed in to.
class ListedAlarm extends AlarmItem {
  const ListedAlarm(this.alert, {required this.accepting});

  final OpenAlert alert;

  /// "Qabul" is on its way: no sound, no second press.
  final bool accepting;

  @override
  String get key => '${alert.id}';
  @override
  DateTime? get since => alert.startedAt;
}

/// A push the list does not (or cannot) speak of: another store's order, or one of this store while the server does
/// not answer. Only what the push says is known.
class PushedAlarm extends AlarmItem {
  const PushedAlarm(this.alert, this.store, this.since);

  final RingingAlert alert;
  final StoreRef store;
  @override
  final DateTime since;

  /// Its order opens only from another account.
  bool get elsewhere => store is LinkedStore || store is OtherStore;

  @override
  String get key => alert.alertId;
}

/// A sentence about the last press.
class AlarmNote {
  const AlarmNote(this.text, {this.problem = false});

  final String text;
  final bool problem;
}

/// The alarm of the open app: what the window shows, what the phone sounds for, and every answer to it.
///
/// The server's list decides (`data.alarms`). A push only says "read"; it is shown by itself just while the list
/// cannot be read, or when it is of another store. The phone (`AlertPlatform.ring`) makes the sound, one for all of
/// it, and turns it into notifications when the app leaves the screen.
class AlarmController extends ChangeNotifier with WidgetsBindingObserver {
  AlarmController(
    this._services, {
    required this._navigator,
    required this._texts,
  }) : desk = AlarmDesk(_services);

  final PartnerServices _services;
  final GlobalKey<NavigatorState> _navigator;
  final Map<String, L10nText> _texts;
  final AlarmDesk desk;

  PartnerData get data => _services.data;
  AlertPlatform get _phone => _services.alerts;
  AppL10n get _tr => AppL10n(_services.language.language, _texts);

  final List<StreamSubscription<Object?>> _subs =
      <StreamSubscription<Object?>>[];
  final Map<String, PushedAlarm> _pushed = <String, PushedAlarm>{};
  final Map<String, Timer> _ends = <String, Timer>{};

  /// Pushes of this store whose read failed: shown by what the push says.
  final Set<String> _unread = <String>{};

  /// Stopped by a push and not yet by the list.
  final Set<String> _stopped = <String>{};

  /// Their order is open under the window: the window steps aside, the sound does not.
  final Set<String> _aside = <String>{};
  final Set<String> _busy = <String>{};
  Timer? _backAtWork;
  Timer? _testOver;
  OpenedAlert? _tapped;
  String _sent = '';

  /// The store's day on which the person chose to go on without the alarm; `null`: they did not.
  DateTime? _quietDay;

  /// The app came back, and the server's time was not heard since.
  bool _dayDue = false;

  /// Somebody can look at the app: also under the notification shade or a system dialog, as `AppFront.visible` in
  /// Kotlin. Locked or left, the Dart side goes on and hears of every push: what rings then rings in the notifications,
  /// for somebody who is not looking, and is not the app's to end.
  bool _onScreen = true;
  bool _covered = false;
  bool _disposed = false;
  SessionStage _stage = SessionStage.signedOut;

  RingState ringing = RingState.off;
  AlarmNote? note;

  /// The app started. Once, before the first frame: the back button is asked for in the order of asking.
  void start() {
    WidgetsBinding.instance.addObserver(this);
    _onScreen = _isOnScreen(WidgetsBinding.instance.lifecycleState);
    _subs
      ..add(data.alarms.changes.listen((_) => _sync()))
      ..add(data.alarms.closed.listen(_closed))
      ..add(data.orders.changes.listen((_) => _changed()))
      ..add(data.session.changes.listen((_) => _sessionChanged()))
      ..add(data.session.answered.listen((_) => _answered()))
      ..add(_phone.events.listen(_told));
    desk.addListener(_changed);
    unawaited(_phone.setInAppRinger(true));
    unawaited(desk.look());
    unawaited(_takeTapped());
  }

  @override
  void dispose() {
    _disposed = true;
    WidgetsBinding.instance.removeObserver(this);
    for (final StreamSubscription<Object?> s in _subs) {
      unawaited(s.cancel());
    }
    for (final Timer t in _ends.values) {
      t.cancel();
    }
    _backAtWork?.cancel();
    _testOver?.cancel();
    // No window any more: what sounds goes on as notifications
    unawaited(_phone.setInAppRinger(false));
    desk
      ..removeListener(_changed)
      ..dispose();
    super.dispose();
  }

  // --- what is shown ----------------------------------------------------------------------------------------------

  bool get isAway {
    final DateTime? until = data.session.bootstrap?.awayUntil;
    return until != null && until.isAfter(data.clock.now());
  }

  /// Everything that wants an answer on this phone now, the oldest first. "Not at work" is said of one store: a push of
  /// another one sounds all the same, and what sounds always has its window.
  List<AlarmItem> get items {
    final bool away = isAway;
    final Set<int> sounding = <int>{
      for (final OpenAlert a in data.alarms.sounding) a.id,
    };
    final List<AlarmItem> all = <AlarmItem>[
      for (final OpenAlert a in away ? const <OpenAlert>[] : data.alarms.open)
        if (_accepting(a) && !data.alarms.isMuted(a))
          ListedAlarm(a, accepting: true)
        else if (sounding.contains(a.id) && !_stopped.contains('${a.id}'))
          ListedAlarm(a, accepting: false),
      for (final PushedAlarm p in _pushed.values)
        if ((p.elsewhere || _unread.contains(p.key)) && !_isListed(p.key)) p,
    ];
    final DateTime last = data.clock.now();
    return all..sort((AlarmItem a, AlarmItem b) {
      final int byTime = (a.since ?? last).compareTo(b.since ?? last);
      return byTime != 0 ? byTime : a.key.compareTo(b.key);
    });
  }

  bool _isListed(String id) =>
      data.alarms.open.any((OpenAlert a) => '${a.id}' == id);

  bool _accepting(OpenAlert a) => data.orders.accepting(a.orderUuid) != null;

  /// The one in the window; `null`: no window.
  AlarmItem? get current {
    for (final AlarmItem i in items) {
      if (!_aside.contains(i.key)) return i;
    }
    return null;
  }

  /// Those whose order is open instead of the window: the bar at the top.
  List<AlarmItem> get aside => <AlarmItem>[
    for (final AlarmItem i in items)
      if (_aside.contains(i.key)) i,
  ];

  bool isBusy(AlarmItem i) => _busy.contains(i.key);

  /// Orders will not be heard here: notifications or the alarm's channel are off.
  bool get isBlocked =>
      _quietDay == null &&
      _stage == SessionStage.ready &&
      !isAway &&
      desk.status.known &&
      !desk.status.canRing;

  /// The person goes on without the alarm, for today: until the app is started again, the alarm was on in between, or
  /// they come back to the app on another day of the store. The shell says all the while that it is off.
  void goOnBlocked() {
    _quietDay = _today();
    _changed();
  }

  DateTime _today() {
    final DateTime now = storeTime(
      data.clock.now(),
      data.session.bootstrap?.timezone ?? 'Asia/Tashkent',
    );
    return DateTime.utc(now.year, now.month, now.day);
  }

  void _newDay() {
    if (_quietDay == null || _quietDay == _today()) return;
    _quietDay = null;
    _changed();
  }

  // --- the answers ------------------------------------------------------------------------------------------------

  Future<void> accept(ListedAlarm i) async {
    note = null;
    final Future<AcceptResult> result = data.orders
        .accept(i.alert.orderUuid)
        .result;
    _changed();
    final AcceptResult r = await result;
    if (_disposed || r.outcome == AcceptOutcome.signedOut) return;
    _say(
      acceptText(_tr, r),
      problem: r.outcome != AcceptOutcome.done,
      of: i.alert,
    );
  }

  /// "Ko'rdim".
  Future<void> seen(ListedAlarm i) async {
    if (!_busy.add(i.key)) return;
    note = null;
    _changed();
    try {
      final AlertAck ack = await data.alarms.seen(i.alert);
      final PersonRef? by = ack.by;
      _say(switch (ack.state) {
        AlertState.voided => _tr.t('alert.seen.void'),
        _ when by != null && by.id != data.session.bootstrap?.userId => _tr.t(
          'alert.seen.byOther',
          <String, Object?>{'name': by.name},
        ),
        _ => _tr.t('alert.seen.done'),
      }, of: i.alert);
    } on PartnerException catch (e) {
      _say(errorText(_tr, e), problem: true, of: i.alert);
    } finally {
      _busy.remove(i.key);
      _changed();
    }
  }

  /// Quiet on this phone, for this alarm only.
  void mute(AlarmItem i) {
    note = null;
    unawaited(_phone.mute(i.key));
    switch (i) {
      case ListedAlarm():
        _aside.remove(i.key);
        unawaited(data.alarms.mute(i.alert));
      case PushedAlarm():
        _drop(i.key);
    }
    _changed();
  }

  /// The order under the window. Looking at it answers nothing: the sound goes on.
  Future<void> open(AlarmItem i) => _leaveTo(i, orderDetailRoute);

  Future<void> reject(ListedAlarm i) => _leaveTo(i, cancelRoute);

  Future<void> _leaveTo(AlarmItem i, String route) async {
    final String uuid = switch (i) {
      ListedAlarm() => i.alert.orderUuid,
      PushedAlarm() => i.alert.orderUuid,
    };
    final NavigatorState? navigator = _navigator.currentState;
    if (navigator == null || uuid.isEmpty) return;
    note = null;
    _aside.add(i.key);
    _changed();
    await navigator.pushNamed<Object?>(route, arguments: uuid);
    if (_disposed) return;
    _aside.remove(i.key);
    _changed();
  }

  /// Back from the bar to the window.
  void unfold() {
    _aside.clear();
    _changed();
  }

  /// To the account of the other store: this one signs out first, after its usual question. The alarm of the other
  /// store rings again with its next repeat if the person stays.
  Future<void> switchAccount(PushedAlarm i) async {
    unawaited(_phone.closed(i.key, known: false));
    _drop(i.key);
    _changed();
    final BuildContext? context = _navigator.currentContext;
    if (context != null && context.mounted) await signOutByHand(context);
  }

  void _say(String text, {bool problem = false, OpenAlert? of}) {
    if (_disposed) return;
    final String code = of?.shortCode ?? '';
    note = AlarmNote(code.isEmpty ? text : '$code: $text', problem: problem);
    _changed();
  }

  AlarmNote? takeNote() {
    final AlarmNote? n = note;
    note = null;
    return n;
  }

  // --- the server -------------------------------------------------------------------------------------------------

  /// Tells the phone what to sound for. [again]: the phone may have forgotten it (the app left the screen).
  void _sync({bool again = false}) {
    if (_disposed) return;
    final bool away = isAway;
    final List<OpenAlert> ring = <OpenAlert>[
      if (!away)
        for (final OpenAlert a in data.alarms.sounding)
          if (!_stopped.contains('${a.id}')) a,
    ];
    final Set<int> loud = <int>{for (final OpenAlert a in ring) a.id};
    final List<String> quiet = <String>[
      for (final OpenAlert a in data.alarms.open)
        if (!loud.contains(a.id)) '${a.id}',
    ];
    final String key = '${loud.join(',')}|${quiet.join(',')}';
    if (again || key != _sent) {
      _sent = key;
      final AppL10n tr = _tr;
      unawaited(
        _phone.ring(
          ring: <RingingAlert>[
            for (final OpenAlert a in ring) _forPhone(tr, a),
          ],
          quiet: quiet,
        ),
      );
    }
    _armAway();
    _changed();
  }

  RingingAlert _forPhone(AppL10n tr, OpenAlert a) => RingingAlert(
    alertId: '${a.id}',
    orderUuid: a.orderUuid,
    storeId: '${a.storeId}',
    title: tr.t(
      a.kindOf == AlertKind.seen ? 'alert.push.seen' : 'alert.push.accept',
      <String, Object?>{'code': a.shortCode},
    ),
    body: <String>[
      ?data.session.bootstrap?.storeName,
      ?branchOf(a),
    ].join(' · '),
  );

  /// The branch's name, when the person has more than one.
  String? branchOf(OpenAlert a) {
    final List<PartnerBranch> all =
        data.session.bootstrap?.branches ?? const <PartnerBranch>[];
    if (all.length < 2) return null;
    for (final PartnerBranch b in all) {
      if (b.id == a.branchId) return b.name;
    }
    return null;
  }

  void _closed(AlarmClosed c) {
    final String id = '${c.alertId}';
    _stopped.remove(id);
    _drop(id);
    unawaited(_phone.closed(id, known: c.state != AlertState.unknown));
    _changed();
  }

  /// The server answered a read of the alarms.
  void _answered() {
    // The volume keys and the phone's own schedule of Do Not Disturb tell no app
    unawaited(desk.glance());
    // The app's count of time may stand still while the phone sleeps: only now it is right again
    if (!_dayDue) return;
    _dayDue = false;
    _newDay();
  }

  /// "Not at work" ends by itself: what is open rings then. The list was read while the server said "not for this
  /// person": it is read again.
  void _armAway() {
    _backAtWork?.cancel();
    _backAtWork = null;
    final DateTime? until = data.session.bootstrap?.awayUntil;
    final Duration? left = until?.difference(data.clock.now());
    if (left == null || left <= Duration.zero) return;
    _backAtWork = Timer(left + const Duration(milliseconds: 50), () {
      _sync();
      unawaited(data.onPush(_readNow));
    });
  }

  void _sessionChanged() {
    if (_disposed) return;
    final SessionStage before = _stage;
    _stage = data.session.stage;
    if (before != _stage &&
        (_stage == SessionStage.signedOut || _stage == SessionStage.refused)) {
      desk.forget();
      _pushed.keys.toList().forEach(_drop);
      _stopped.clear();
      _aside.clear();
      note = null;
      _tapped = null;
      _quietDay = null;
    }
    // The list was read: what a push stopped is over, or it is in the list and rings on
    if (data.session.problem == null) _stopped.clear();
    if (_stage == SessionStage.ready) {
      if (before != SessionStage.ready) unawaited(desk.send());
      if (_services.checksDue) {
        _services.checksDue = false;
        _tapped = null;
        if (!data.session.bootstrap!.alertReady) _openChecks(onboardingRoute);
      }
    }
    if (_stage == SessionStage.ready && data.session.problem == null) {
      for (final String id in _pushed.keys.toList()) {
        unawaited(_check(id));
      }
    }
    unawaited(_goToTapped());
    _sync();
  }

  // --- the phone --------------------------------------------------------------------------------------------------

  void _told(AlertEvent e) {
    switch (e) {
      case RingStateChanged():
        ringing = e.state;
        unawaited(desk.glance());
        _changed();
      case AlertRang():
        _rang(e.alert);
      case AlertStopped():
        unawaited(_stop(e.alertId));
      case AlertTested():
        _tested();
      case AlertOpened():
        unawaited(_takeTapped());
    }
  }

  static const Map<Object?, Object?> _readNow = <Object?, Object?>{
    'type': 'order_alert',
  };

  void _rang(RingingAlert a) {
    _pushed[a.alertId] = PushedAlarm(
      a,
      _storeOf(a.storeId),
      _pushed[a.alertId]?.since ?? data.clock.now(),
    );
    _stopped.remove(a.alertId);
    // Its row may still say "not for this person": the server has just rung this very phone
    data.alarms.called(int.tryParse(a.alertId) ?? 0);
    // As long as the phone sounds for a push nobody repeats, and a little more
    _ends.remove(a.alertId)?.cancel();
    _ends[a.alertId] = Timer(const Duration(seconds: 60), () {
      _drop(a.alertId);
      _changed();
    });
    _changed();
    unawaited(_check(a.alertId));
  }

  /// Asks the server about a push of this store. The list has the last word; without its answer the push stands.
  Future<void> _check(String alertId) async {
    PushedAlarm? p = _pushed[alertId];
    if (p == null) return;
    // The app may have started just now: whose store it is becomes known with the bootstrap
    p = PushedAlarm(p.alert, _storeOf(p.alert.storeId), p.since);
    _pushed[alertId] = p;
    if (p.elsewhere) return _changed();
    await data.onPush(_readNow);
    if (_disposed || !_pushed.containsKey(alertId)) return;
    if (data.session.problem != null) {
      _unread.add(alertId);
      return _changed();
    }
    // Still starting: asked again when the store is known
    if (data.session.stage != SessionStage.ready) return;
    _drop(alertId);
    if (!_isListed(alertId)) unawaited(_phone.closed(alertId, known: false));
    _changed();
  }

  StoreRef _storeOf(String storeId) {
    final int? id = int.tryParse(storeId);
    // Nobody is signed in only while the kept session is read: a signed-out phone tells of no push
    return id == null || data.session.stage == SessionStage.signedOut
        ? const StoreNotKnownYet()
        : data.session.storeOf(id);
  }

  Future<void> _stop(String alertId) async {
    _drop(alertId);
    _stopped.add(alertId);
    _sync();
    await data.onPush(_readNow);
    if (_disposed || data.session.problem != null) return;
    if (_stopped.remove(alertId)) _sync(again: true);
  }

  void _tested() {
    unawaited(desk.look());
    _testOver?.cancel();
    // On the locked phone it has to be heard: it rings until the person comes or its time is over
    if (!_onScreen) return;
    // The app is open: a few seconds say that it came
    _testOver = Timer(
      const Duration(seconds: 5),
      () => unawaited(_phone.mute('test')),
    );
  }

  void _drop(String alertId) {
    _pushed.remove(alertId);
    _unread.remove(alertId);
    _ends.remove(alertId)?.cancel();
  }

  Future<void> _takeTapped() async {
    final OpenedAlert? o = await _phone.takeOpened();
    if (o == null || _disposed) return;
    _tapped = o;
    await _goToTapped();
  }

  /// A tapped notification: its alarm is in the window by itself; an order that waits no more is opened.
  Future<void> _goToTapped() async {
    final OpenedAlert? o = _tapped;
    if (o == null || _stage != SessionStage.ready) return;
    _tapped = null;
    if (o.alertId == 'test') return _openTest();
    if (o.orderUuid.isEmpty) return;
    final StoreRef store = _storeOf(o.storeId);
    if (store is LinkedStore || store is OtherStore) {
      _pushed.putIfAbsent(
        o.alertId,
        () => PushedAlarm(
          RingingAlert(alertId: o.alertId, orderUuid: o.orderUuid),
          store,
          data.clock.now(),
        ),
      );
      return _changed();
    }
    await data.onPush(_readNow);
    if (_disposed || _stage != SessionStage.ready) return;
    final bool waits = items.any((AlarmItem i) => i.key == o.alertId);
    if (waits) return unfold();
    unawaited(
      _navigator.currentState?.pushNamed<Object?>(
        orderDetailRoute,
        arguments: o.orderUuid,
      ),
    );
  }

  /// The result of the test whose notification was tapped, in the place of an open page of the test.
  void _openTest() {
    final NavigatorState? navigator = _navigator.currentState;
    if (navigator == null) return;
    unawaited(
      _isOnTop(navigator, alarmTestRoute)
          ? navigator.pushReplacementNamed<Object?, Object?>(
              alarmTestRoute,
              arguments: testTapped,
            )
          : navigator.pushNamed<Object?>(alarmTestRoute, arguments: testTapped),
    );
  }

  /// Unless they are on the screen already.
  void _openChecks(String route) {
    final NavigatorState? navigator = _navigator.currentState;
    if (navigator == null || _isOnTop(navigator, route)) return;
    unawaited(navigator.pushNamed<Object?>(route));
  }

  static bool _isOnTop(NavigatorState navigator, String route) {
    bool there = false;
    navigator.popUntil((Route<Object?> r) {
      there = r.settings.name?.startsWith(route) ?? false;
      return true;
    });
    return there;
  }

  // --- the app ----------------------------------------------------------------------------------------------------

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _onScreen = _isOnScreen(state);
    if (!_onScreen) _testOver?.cancel();
    if (state != AppLifecycleState.resumed) return;
    _dayDue = true;
    _newDay();
    _sync(again: true);
    unawaited(desk.send());
  }

  /// `null`: the first frame is not there yet.
  static bool _isOnScreen(AppLifecycleState? state) => switch (state) {
    null || AppLifecycleState.resumed || AppLifecycleState.inactive => true,
    AppLifecycleState.hidden ||
    AppLifecycleState.paused ||
    AppLifecycleState.detached => false,
  };

  /// The back button must not take away the page under the window.
  @override
  Future<bool> didPopRoute() async => _covered;

  void _changed() {
    if (_disposed) return;
    if (desk.status.known && desk.status.canRing) _quietDay = null;
    final bool covered = current != null || isBlocked;
    // The keyboard of the page under the window
    if (covered && !_covered) FocusManager.instance.primaryFocus?.unfocus();
    _covered = covered;
    notifyListeners();
  }
}
