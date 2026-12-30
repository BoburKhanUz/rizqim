import 'dart:async';
import 'dart:convert';
import 'dart:io' show File, FileSystemEntity;
import 'dart:math';

import 'package:pos_sync/pos_sync.dart' show FileSyncStorage, SyncStorage;

import '../api/courier_api.dart';
import '../cash/amount.dart';
import '../cash/cash_account.dart';
import '../cash/cash_due.dart';
import '../earnings/earnings.dart';
import '../live/courier_live.dart';
import '../models/delivery.dart';
import '../models/enums.dart';
import '../models/events.dart';
import '../models/json.dart';
import '../models/me.dart';
import '../models/sync.dart';
import '../queue/courier_action_queue.dart';
import '../queue/journal_codec.dart';
import '../refresh/courier_refresher.dart';
import '../sender/courier_sender.dart';
import '../sender/server_clock.dart';
import 'optimistic.dart';

/// Where the session stands.
enum CourierSession {
  /// Nobody is signed in.
  signedOut,
  active,

  /// The server ended it (401: revoked, `refresh_reused`, blocked). The customer data is gone from the phone, the
  /// journal is kept; the app shows the sign-in screen.
  expired,
}

/// Whether the courier may sign out by hand (docs/PHASE7_PLAN.md 4, "Chiqish").
class SignOutCheck {
  const SignOutCheck({
    required this.onTheWay,
    required this.waitingActions,
    this.blocked = false,
    this.switchedOff = false,
  });

  /// Deliveries with the food in the courier's hands: signing out is refused while there is one, and while [lost], unless
  /// [switchedOff].
  final List<Delivery> onTheWay;

  /// Actions not yet sent: a second confirmation (they stay in the journal and go out at the next sign-in).
  final int waitingActions;

  /// RIZQIM has blocked the courier: there is no next sign-in.
  final bool blocked;

  /// RIZQIM's couriers are switched off (404 to everything): the server knows of no food with any of them, and takes
  /// nothing that waits here. There is nothing to wait for.
  final bool switchedOff;

  /// Signing out would lose the waiting actions for good.
  bool get lost => blocked && waitingActions > 0 && !switchedOff;

  bool get refused => (onTheWay.isNotEmpty && !switchedOff) || lost;
  bool get needsConfirmation => !refused && waitingActions > 0;
}

/// Something the app should report through client-errors. Never holds a phone, an address, a code or a coordinate.
class CourierProblem {
  const CourierProblem(this.kind, this.details);

  /// `stale_actions` (waiting for more than 72 hours), `journal_damaged`, `op_refused`.
  final String kind;
  final Map<String, Object?> details;

  @override
  String toString() => 'CourierProblem($kind, $details)';
}

/// A delivery as the server gave it.
class _Held {
  _Held(this.delivery, this.asked);

  Delivery delivery;

  /// [CourierStore._mark] when the request that brought it was sent.
  final int asked;

  /// Versions never go back; what the version does not count (the attempts left for a code) follows the later request.
  bool isNewerThan(Delivery d, int asked) =>
      delivery.version > d.version ||
      (delivery.version == d.version && this.asked > asked);
}

/// The state the screens read and the actions they call (the app wraps it in a `Listenable`: [addListener]).
///
/// * [me], [shift], [deliveries] (the server's list with the waiting actions applied on top), [history], [issues]
///   (rejected actions the courier has not seen), [pendingActions], [session], [senderHalt].
/// * Delivery actions ([pickedUp], [arrived], [delivered], [failed], [returned]) go to the journal first and return
///   when they are safe on the disk; the sender takes them to `POST /courier/sync`. [settled] tells a screen that
///   waits for the server's word (a code) how it ended.
/// * [accept], [decline], [startShift], [endShift] are online only, each with an Idempotency-Key that is kept until
///   the server gives a final answer (pressing again after a timeout sends the same key).
/// * Customer data lives in memory and in one snapshot file per signed-in courier. It leaves the phone when the
///   delivery is over (the server's final answer), two hours after an end the server has not confirmed yet, at once
///   for a cancelled delivery and for one that is not on the courier's list any more, and at sign-out, when the session
///   expires or when the courier may not use the app any more (403 `courier_app_off`, `not_courier`). The journal is
///   never touched by that.
class CourierStore {
  CourierStore._({
    required this.api,
    required this.queue,
    required this.storage,
    required this.clock,
    required this.live,
    required this.writeRetries,
    required RefreshPlan plan,
    required this._deviceUuid,
    required this._wait,
    required this._random,
    required bool timers,
    this.onProblem,
  }) {
    sender = CourierSender(
      api: api,
      queue: queue,
      clock: clock,
      deviceUuid: _deviceUuid,
      random: _random,
      autoRetry: timers,
      mark: _next,
      onAnswer: _onAnswer,
      onSettled: _onSettled,
      onChanged: _onSender,
    );
    refresher = CourierRefresher(
      read: _read,
      isLive: () => live.isLive,
      plan: plan,
      clock: clock.device,
      random: _random,
      timers: timers,
    );
    _subs
      ..add(live.events.listen(_onLive))
      ..add(
        live.liveChanges.listen((bool _) {
          refresher.liveChanged();
          _notify();
        }),
      );
    clock.onChanged = () => unawaited(
      _write(_clockDoc, () => <String, Object?>{'skew_ms': clock.skewMs}),
    );
  }

  /// Opens the journal in [storage] and the store on top of it. [deviceUuid]: the installation's id (the one the
  /// sign-in registered). [timers] off: nothing runs by itself, the caller drives [refresh] and [syncNow] (tests).
  /// Throws [JournalInUseException] while another store of this phone has the journal open ([dispose] ends that).
  static Future<CourierStore> open({
    required CourierApi api,
    required SyncStorage storage,
    required String Function() deviceUuid,
    CourierLiveChannel live = const NoCourierLive(),
    RefreshPlan plan = const RefreshPlan(),
    List<Duration> writeRetries = const <Duration>[
      Duration(seconds: 1),
      Duration(seconds: 2),
    ],
    Future<void> Function(Duration)? wait,
    DateTime Function()? clock,
    Random? random,
    bool timers = true,
    void Function(CourierProblem)? onProblem,
  }) async {
    final int? skewMs = intOf(
      jsonOf(await _doc(storage, _clockDoc))?['skew_ms'],
    );
    final CourierActionQueue queue = await CourierActionQueue.open(
      storage,
      clock: clock,
      random: random,
    );
    final CourierStore store = CourierStore._(
      api: api,
      queue: queue,
      storage: storage,
      clock: ServerClock(
        device: clock,
        skew: skewMs == null ? null : Duration(milliseconds: skewMs),
      ),
      live: live,
      plan: plan,
      writeRetries: writeRetries,
      wait: wait ?? Future<void>.delayed,
      random: random,
      deviceUuid: deviceUuid,
      timers: timers,
      onProblem: onProblem,
    );
    if (queue.damagedLines > 0) {
      onProblem?.call(
        CourierProblem('journal_damaged', <String, Object?>{
          'lines': queue.damagedLines,
        }),
      );
    }
    // Nobody is signed in: customers a broken sign-out left behind go now
    if (await _doc(storage, _sessionDoc) == null) {
      await store._document(() => store._removeSnapshots(null));
    }
    store._reportStale();
    return store;
  }

  static const String _clockDoc = 'clock';
  static const String _sessionDoc = 'session';
  static const String _snapshotPrefix = 'snapshot_';

  /// An action waiting this long is reported (once) through [onProblem]; it is still sent whenever that is possible.
  static const Duration staleAfter = Duration(hours: 72);

  /// How long the customer and the address of an ended delivery may stay on the phone.
  static const Duration privacyWindow = Duration(hours: 2);

  /// What the server takes of a courier's note.
  static const int maxNote = 255;

  final CourierApi api;
  final CourierActionQueue queue;
  final SyncStorage storage;
  final ServerClock clock;
  final CourierLiveChannel live;

  /// The pauses before an online write is sent again by itself after no answer (same Idempotency-Key).
  final List<Duration> writeRetries;
  final void Function(CourierProblem)? onProblem;
  final String Function() _deviceUuid;
  final Random? _random;
  final Future<void> Function(Duration) _wait;
  late final CourierSender sender;
  late final CourierRefresher refresher;

  final List<StreamSubscription<Object?>> _subs =
      <StreamSubscription<Object?>>[];
  final List<void Function()> _listeners = <void Function()>[];
  bool _disposed = false;
  bool _foreground = true;

  CourierOwner? _owner;
  CourierSession _session = CourierSession.signedOut;
  CourierMe? _me;
  Ingest? _ingest;
  GpsConfig? _gps;
  bool _trackingKnown = false;
  Shift? _shift;
  String? _meEtag;
  String? _listEtag;
  String? _listRev;
  bool _meWanted = true;
  CourierApiException? _refreshError;
  CourierApiException? _outdated;
  DateTime? _refreshedAt;
  bool _listKnown = false;

  /// Counts requests as they leave and changes as they are taken: an answer to a request that left before a change
  /// knows nothing of it.
  int _mark = 0;
  int _next() => ++_mark;

  /// The server's deliveries, in the server's order.
  final Map<String, _Held> _server = <String, _Held>{};

  /// Deliveries that left this phone, with their version and [_mark] then: an answer asked for before that never
  /// brings them back. A later one does (the same delivery may be given to this courier again).
  final Map<String, ({int version, int at})> _gone =
      <String, ({int version, int at})>{};
  int _shiftAt = 0;
  List<Delivery> _view = const <Delivery>[];
  List<Delivery> _history = const <Delivery>[];
  String? _historyCursor;
  ({String? from, String? to}) _historyRange = (from: null, to: null);
  CashSummary? _cash;

  /// [_mark] of the request that brought [_cash].
  int _cashMark = 0;
  DateTime? _cashAsOf;
  List<CashEntry> _cashEntries = const <CashEntry>[];
  String? _cashCursor;

  /// The earning of what was delivered in this session, by delivery.
  final Map<String, String> _earned = <String, String>{};

  /// What the server said last of the deliveries that ended in this session with their food lost.
  final Map<String, Delivery> _lost = <String, Delivery>{};
  final Map<String, String> _keys = <String, String>{};
  final Map<QueuedAction, Completer<ActionOutcome?>> _waiters =
      <QueuedAction, Completer<ActionOutcome?>>{};
  Future<void> _docs = Future<void>.value();
  String? _snapshot;

  // --- listening -------------------------------------------------------------------------------------------------

  void addListener(void Function() listener) => _listeners.add(listener);
  void removeListener(void Function() listener) => _listeners.remove(listener);

  void _notify() {
    if (_disposed) return;
    for (final void Function() l in List<void Function()>.of(_listeners)) {
      try {
        l();
      } on Object catch (e, st) {
        // A broken screen must not stop the sending; the app's error report hears of it
        Zone.current.handleUncaughtError(e, st);
      }
    }
  }

  // --- state -----------------------------------------------------------------------------------------------------

  CourierOwner? get owner => _owner;
  CourierSession get session => _session;
  CourierMe? get me => _me;

  /// The key of the location service for the shift on this phone, as the server gave it in this run of the app; it is
  /// never written to the phone's storage from here. `null`: no shift here, a store that does not follow its couriers,
  /// or not known yet ([trackingKnown]).
  Ingest? get ingest => _ingest;

  /// How the store follows its couriers; `null`: it does not.
  GpsConfig? get gps => _gps;

  /// The server has said in this run whether the courier is followed. Without a connection after a restart it has not,
  /// and a missing [ingest] then means nothing.
  bool get trackingKnown => _trackingKnown;
  CourierSettings? get settings => _me?.settings;

  /// RIZQIM's own courier: no store, no cash, no location (docs/FLEET_API.md).
  bool get isFleet => _owner?.isFleet ?? false;

  /// RIZQIM has not approved its courier yet: nothing can be done here until it has.
  bool get awaitsApproval =>
      _refreshError?.reason == RefusalReason.fleetNotApproved ||
      (_me?.courier.awaitsApproval ?? false);

  /// The shift as last heard (from `me`, `shift/start`, `shift/end`).
  Shift? get shift => _shift;
  bool get onShift => _shift?.isOpen ?? false;

  /// The shift is open on another phone (`shift.this_device = false` or 403 `device_mismatch`): offer to take it over
  /// ([startShift] with `takeover: true`).
  bool get shiftOnOtherDevice =>
      (onShift && !_shift!.thisDevice) ||
      sender.halt == SenderHalt.deviceMismatch;

  /// Live deliveries, waiting actions applied: everything the courier still has something to do with, and what they
  /// have finished until the server confirms it.
  List<Delivery> get deliveries => _view;
  Delivery? delivery(String uuid) =>
      _view.where((Delivery d) => d.uuid == uuid).firstOrNull;

  /// What the server last said about the delivery (without the waiting actions).
  Delivery? confirmed(String uuid) => _server[uuid]?.delivery;

  /// Open offers, soonest to expire first.
  List<Delivery> get offers =>
      <Delivery>[
        for (final Delivery d in _view)
          if (d.state == DeliveryState.offered &&
              (d.offerExpiresAt?.isAfter(now()) ?? true))
            d,
      ]..sort(
        (Delivery a, Delivery b) => (a.offerExpiresAt ?? DateTime.utc(9999))
            .compareTo(b.offerExpiresAt ?? DateTime.utc(9999)),
      );

  List<Delivery> get history => _history;
  bool get historyHasMore => _historyCursor != null;

  /// What the courier owes the store or is owed, as last heard, also without a connection. `null`: the server keeps no
  /// cash, and the app shows nothing of it.
  CashSummary? get cash => _cash;

  /// When [cash] was last true, by the server's clock.
  DateTime? get cashAsOf => _cash == null ? null : _cashAsOf;

  /// The lines of the account read so far, newest first ([loadCash]). In memory only.
  List<CashEntry> get cashEntries => _cashEntries;
  bool get cashHasMore => _cashCursor != null;

  /// What has to be paid at the till before this food can be taken; `null`: nothing. Without a connection it is worked
  /// out from the last known numbers and what was picked up since ([dueAtPickup]).
  String? cashDue(String uuid) {
    final CashSummary? cash = _cash;
    final Delivery? d = delivery(uuid);
    if (cash == null || d == null || !awaitsPickup(d)) return null;
    final PayMode mode = _me?.settings.payMode ?? PayMode.none;
    var waiting = 0;
    for (final Delivery other in _view) {
      final Delivery? told = _server[other.uuid]?.delivery;
      if (told != null && awaitsPickup(told) && !awaitsPickup(other)) {
        waiting += cashWorth(told, mode);
      }
    }
    final int due = dueAtPickup(d, cash: cash, payMode: mode, waiting: waiting);
    return due > 0 ? amountOf(due) : null;
  }

  /// What the courier earned with a delivery the server has taken as delivered; `null`: not known, or nothing.
  String? earnedWith(String uuid) => _earned[uuid] ?? delivery(uuid)?.earning;

  /// A delivery that is over and has left the phone, when the server said that its food was lost (the courier may have said it is back).
  Delivery? lostFood(String uuid) => _lost[uuid];

  /// Actions of the signed-in courier that wait for the server, oldest first.
  List<QueuedAction> get pendingActions =>
      _owner == null ? const <QueuedAction>[] : queue.pending(_owner!);
  List<QueuedAction> pendingFor(String deliveryUuid) => <QueuedAction>[
    for (final QueuedAction a in pendingActions)
      if (a.deliveryUuid == deliveryUuid) a,
  ];

  /// Rejected actions the courier has not seen yet ([acknowledgeIssue]).
  List<QueuedAction> get issues =>
      _owner == null ? const <QueuedAction>[] : queue.issues(_owner!);

  /// Actions of other couriers waiting on this phone (they go out when their owner signs in).
  int get othersWaiting => queue.pendingAll.length - pendingActions.length;

  bool get sending => sender.sending;
  bool get online => sender.online;
  SenderHalt get senderHalt => sender.halt;

  /// Why the last request (a read or a batch) got no answer to go on with: [ApiFailure.network] is "no connection", the
  /// others mean that the server, or something before it, does not answer as it should. `null`: it was answered, or
  /// nothing was asked yet. [online] can be `false` without it: before the first answer and while the sender stands.
  ApiFailure? get unanswered => sender.unanswered;
  DateTime? get nextSendAt => sender.nextAttemptAt;
  bool get isLive => live.isLive;

  /// The last read failed with this (`null`: it went well).
  CourierApiException? get refreshError => _refreshError;

  /// 426 `app_outdated` on `me` or `shift/start`: no new shift with this build (`updateUrl`, `minimumVersion`).
  CourierApiException? get outdated => _outdated;
  DateTime? get refreshedAt => _refreshedAt;

  /// Whether [deliveries] is what the server said in this session, now or before the app was started: `false` between
  /// a sign-in and the first list, when an empty list says nothing.
  bool get listKnown => _listKnown;

  /// The server's time as far as the phone knows (countdowns: offer expiry, `fail_wait_s`).
  DateTime now() => clock.now();

  // --- session ---------------------------------------------------------------------------------------------------

  /// After the sign-in: reads `GET /courier/me`, learns who the courier is and starts everything (reads, the sender
  /// for this courier's waiting actions, the live channel). Throws [CourierApiException] (`not_courier`,
  /// `courier_app_off`, 426, no connection): nothing is started then.
  Future<CourierMe> signIn() async {
    final int asked = _next();
    final Conditional<CourierMe> answer;
    try {
      answer = await api.me();
    } on CourierApiException catch (e) {
      if (e.reason == RefusalReason.appOutdated) _outdated = e;
      rethrow;
    }
    final CourierMe me = answer.value!;
    await _begin(
      CourierOwner(storeId: me.courier.store.id, courierId: me.courier.id),
    );
    _takeMe(me, answer.etag, asked);
    clock.observe(me.serverTime);
    sender.reached();
    _publish();
    refresher.start();
    sender.resume();
    return me;
  }

  /// At app start with a kept token: continues the last session from the phone (works without a connection).
  /// `false`: there is none, the app shows the sign-in. Actions are taken and shown at once; they are sent after the
  /// first `GET /courier/me` has named the same courier ([SenderHalt.unconfirmed]): the token may be another one's.
  Future<bool> restore() async {
    final CourierOwner? owner = CourierOwner.parse(
      jsonOf(await _doc(storage, _sessionDoc))?['owner'],
    );
    if (owner == null) return false;
    await _begin(owner, confirmed: false);
    final int asked = _next();
    final Json? snapshot = jsonOf(await _doc(storage, _snapshotKey(owner)));
    final Json? me = jsonOf(snapshot?['me']);
    if (me != null) _takeMe(CourierMe.fromJson(me), null, asked, kept: true);
    for (final Json j in jsonListOf(snapshot?['deliveries'])) {
      final Delivery d = Delivery.fromJson(j);
      _server[d.uuid] = _Held(d, asked);
    }
    // Written before the first list came: it knows of no delivery
    _listKnown = snapshot != null && snapshot['list'] != false;
    _publish();
    refresher.start();
    return true;
  }

  SignOutCheck get signOutCheck => SignOutCheck(
    onTheWay: <Delivery>[
      for (final Delivery d in _view)
        if (d.isOnTheWay || d.mustReturnFood) d,
    ],
    waitingActions: pendingActions.length,
    blocked: _me?.courier.isBlocked ?? false,
    // The list and the sync are shut together, and the list is asked again and again
    switchedOff: isFleet && _refreshError?.reason == RefusalReason.notFound,
  );

  /// Ends the session on this phone: the customer data is deleted, the journal stays (the caller checks
  /// [signOutCheck] first for a sign-out by hand, and signs the token out itself, after this).
  Future<void> signOut() => _end(CourierSession.signedOut);

  Future<void> _begin(CourierOwner owner, {bool confirmed = true}) async {
    if (_owner != null) await _end(CourierSession.signedOut);
    // Nobody else's customers stay on the phone
    await _document(() => _removeSnapshots(_snapshotKey(owner)));
    await _write(_sessionDoc, () => <String, Object?>{'owner': owner.key});
    // Pressed in an earlier session or process, which got no final answer
    await queue.markOffline(
      queue.pending(owner).map((QueuedAction a) => a.opId),
    );
    _owner = owner;
    _session = CourierSession.active;
    sender.owner = owner;
    if (!confirmed) sender.awaitOwner();
    if (_foreground) _openLive(owner);
    _reportStale();
  }

  Future<void> _end(CourierSession next) async {
    refresher.stop();
    sender.owner = null;
    api.endSession();
    _owner = null;
    _session = next;
    _me = null;
    _shift = null;
    _ingest = null;
    _gps = null;
    _trackingKnown = false;
    _meEtag = null;
    _listEtag = null;
    _listRev = null;
    _listKnown = false;
    _meWanted = true;
    _refreshError = null;
    _server.clear();
    _gone.clear();
    _view = const <Delivery>[];
    _history = const <Delivery>[];
    _historyCursor = null;
    _forgetCash();
    _cashMark = 0;
    _earned.clear();
    _lost.clear();
    _keys.clear();
    _answerWaiters();
    _notify();
    unawaited(live.close());
    await _document(() async {
      // The session first: without it the next start deletes what is left of the rest
      await storage.deleteDoc(_sessionDoc);
      await _removeSnapshots(null);
    });
  }

  /// RIZQIM's own courier has no channel (docs/FLEET_API.md): the list is asked for as while the channel is down.
  void _openLive(CourierOwner owner) {
    if (!owner.isFleet) live.open(owner.courierId);
  }

  /// The app went to the background or came back (Flutter's lifecycle). In the background the live channel is closed
  /// and only a push reads; waiting actions are still sent.
  void setForeground(bool value) {
    refresher.setForeground(value);
    if (value != _foreground) {
      _foreground = value;
      final CourierOwner? owner = _owner;
      if (!value) {
        unawaited(live.close());
      } else if (owner != null) {
        _openLive(owner);
      }
    }
    if (value) sender.kick();
  }

  // --- reads -----------------------------------------------------------------------------------------------------

  /// Reads the list (and `me` when it may have changed) now.
  Future<void> refresh({bool unconditional = false}) =>
      refresher.refreshNow(unconditional: unconditional);

  /// A push of the courier's arrived; [event] is its `data.event` (plan 7.4), read by the app. A push only ever makes the
  /// store ask the server: it may be late (`session_revoked` of a session before this one), so it ends nothing by
  /// itself.
  void onPush(String event) {
    if (!_pushesAboutDeliveries.contains(event)) _meWanted = true;
    refresher.request(inBackground: true);
  }

  /// The location service heard that something of this courier has changed (`rev` of its answers): what it was, only the
  /// server knows. Also in the background.
  void onChanged() {
    _meWanted = true;
    refresher.request(inBackground: true);
  }

  /// Reading the list is enough; every other push, also one this build does not know, may have changed `me`.
  static const Set<String> _pushesAboutDeliveries = <String>{
    'offer', 'assigned', 'released', 'canceled', 'reassigned', 'return_food', //
  };

  void _onLive(CourierLiveEvent e) {
    // Ids and state only: the list is read again; a repeated or late event can only cause one more read
    if (e is! DeliveryOfferedEvent && e is! DeliveryChangedEvent) {
      _meWanted = true;
    }
    refresher.request();
  }

  Future<RefreshResult> _read({required bool unconditional}) async {
    final CourierOwner? owner = _owner;
    if (owner == null) return const RefreshResult.stop();
    try {
      final int asked = _next();
      final Conditional<DeliveryPage> list = await api.activeDeliveries(
        etag: unconditional ? null : _listEtag,
      );
      if (_owner != owner || _disposed) return const RefreshResult.stop();
      if (!list.notModified) {
        final bool whole = _takeList(list.value!, asked);
        _listEtag = whole ? list.etag : null;
        _listKnown = true;
      }
      if (unconditional ||
          _meWanted ||
          (!list.notModified && _listRev != _me?.rev)) {
        await _readMe(owner, unconditional: unconditional);
        if (_owner != owner) return const RefreshResult.stop();
      }
      // After `me`: the first batch after a while offline leaves with a fresh clock skew
      sender.reached();
      _refreshError = null;
      _refreshedAt = clock.device();
      // The list's `rev` covers the account too: nothing newer to ask for
      if (!_meWanted) _cashAsOf = clock.now();
      _reportStale();
      unawaited(queue.tidy().catchError((Object _) {}));
      _publish();
      _forgetPaid();
      return const RefreshResult.ok();
    } on CourierApiException catch (e) {
      if (_owner != owner) return const RefreshResult.stop();
      if (e.isUnauthorized) {
        await _end(CourierSession.expired);
        return const RefreshResult.stop();
      }
      if (e.isTransient) sender.notReached(e.failure);
      _refreshError = e;
      if (_isShutOut(e)) _forgetCustomers();
      // The two-hour rule also runs while the phone is offline
      _publish();
      return RefreshResult.failed(retryAfter: e.retryAfter);
    }
  }

  Future<void> _readMe(
    CourierOwner owner, {
    required bool unconditional,
  }) async {
    _meWanted = false;
    final int asked = _next();
    try {
      final Conditional<CourierMe> me = await api.me(
        etag: unconditional ? null : _meEtag,
      );
      if (_owner != owner) return;
      if (!me.notModified) {
        final CourierProfile who = me.value!.courier;
        if (who.id != owner.courierId || who.store.id != owner.storeId) {
          // The tokens are not this courier's: nothing more is shown or sent under the wrong name
          await _end(CourierSession.expired);
          return;
        }
        _takeMe(me.value!, me.etag, asked);
        clock.observe(me.value!.serverTime);
        sender.confirmOwner();
      }
      _outdated = null;
      // `me` answers: the refusal it shares with the sender is over (any other keeps its back-off)
      if (sender.halt == SenderHalt.refused && _isShutOut(sender.haltError)) {
        sender.resume();
      }
    } on CourierApiException catch (e) {
      if (_owner != owner) return;
      // 426 only ever comes from `me`: the deliveries were read and stay
      if (e.reason == RefusalReason.appOutdated) {
        _outdated = e;
        // The refusal may say whose token it is: enough for the actions that wait since before the start
        final Json? who = jsonOf(e.data['courier']);
        final int? courier = intOf(who?['id']);
        final int? store =
            intOf(who?['store_id']) ?? (owner.isFleet ? 0 : null);
        if (courier == null || store == null) return;
        if (courier != owner.courierId || store != owner.storeId) {
          await _end(CourierSession.expired);
          return;
        }
        sender.confirmOwner();
        return;
      }
      _meWanted = true;
      rethrow;
    }
  }

  /// [kept]: read from the phone, not from the server.
  void _takeMe(CourierMe me, String? etag, int asked, {bool kept = false}) {
    _me = me;
    _meEtag = etag;
    if (me.cash == null) {
      _forgetCash();
    } else if (asked > _cashMark) {
      _cash = me.cash;
      _cashMark = asked;
      _cashAsOf = me.serverTime;
    }
    if (asked < _shiftAt) {
      // Asked before the shift was started or ended here
      _meWanted = true;
      return;
    }
    _shift = me.shift;
    _takeTracking(me.ingest, me.gps, known: !kept);
    // The shift is here or closed: the reason for the device mismatch may be gone
    if (sender.halt == SenderHalt.deviceMismatch &&
        (me.shift?.thisDevice ?? true)) {
      sender.resume();
    }
  }

  /// `false`: something was asked for or changed while this list was on its way, so it is not the whole truth.
  bool _takeList(DeliveryPage page, int asked) {
    _listRev = page.rev;
    var whole = true;
    final Map<String, _Held> next = <String, _Held>{};
    for (final Delivery d in page.deliveries) {
      if (d.isOver) continue;
      if (_isPast(d, asked)) {
        whole = false;
        continue;
      }
      final _Held? have = _server[d.uuid];
      if (have != null && have.isNewerThan(d, asked)) {
        next[d.uuid] = have;
        whole = false;
      } else {
        next[d.uuid] = _Held(d, asked);
      }
    }
    for (final MapEntry<String, _Held> e in _server.entries.toList()) {
      if (next.containsKey(e.key)) continue;
      if (e.value.asked > asked) {
        next[e.key] = e.value;
        whole = false;
      } else if (pendingFor(e.key).isNotEmpty) {
        // Not this courier's any more, but actions for it wait: it stays until the server has answered them, without
        // the customer
        next[e.key] = _Held(e.value.delivery.withoutPersonalData(), asked);
      } else {
        _drop(e.key);
      }
    }
    _server
      ..clear()
      ..addAll(next);
    return whole;
  }

  /// [d] is from an answer asked for before it left the phone.
  bool _isPast(Delivery d, int asked) {
    final ({int version, int at})? gone = _gone[d.uuid];
    return gone != null && asked < gone.at && d.version <= gone.version;
  }

  /// One delivery from the server: versions never go back, an ended one leaves the phone.
  void _merge(Delivery d, int asked) {
    if (d.isOver && d.foodLostAt != null) {
      _lost[d.uuid] = d.withoutPersonalData();
    }
    if (_isPast(d, asked)) return;
    final _Held? have = _server[d.uuid];
    if (have != null && have.isNewerThan(d, asked)) return;
    _server[d.uuid] = _Held(d, asked);
    if (d.state == DeliveryState.delivered && d.earning != null) {
      _earned[d.uuid] = d.earning!;
    }
    if (d.isOver) _drop(d.uuid);
  }

  void _drop(String uuid) {
    final _Held? have = _server.remove(uuid);
    if (have == null) return;
    // The list it came with is no longer what the phone holds: the next read asks for all of it
    _listEtag = null;
    _gone.remove(uuid);
    _gone[uuid] = (version: have.delivery.version, at: _next());
    if (_gone.length > 500) _gone.remove(_gone.keys.first);
  }

  /// Not on the courier's list any more, but an action for it waits: it is still named, without the customer.
  void _dropOrStrip(String uuid) {
    final _Held? have = _server[uuid];
    if (have == null) return;
    if (pendingFor(uuid).isEmpty) return _drop(uuid);
    _server[uuid] = _Held(have.delivery.withoutPersonalData(), _next());
    _listEtag = null;
  }

  /// The store switched the app off, the person is no courier any more, or RIZQIM has not approved them.
  static bool _isShutOut(CourierApiException? e) =>
      e?.reason == RefusalReason.courierAppOff ||
      e?.reason == RefusalReason.notCourier ||
      e?.reason == RefusalReason.fleetNotApproved;

  /// The customers are not this courier's to see now. The session and the journal stay: it may be over in a minute.
  void _forgetCustomers() {
    _server.keys.toList().forEach(_dropOrStrip);
    _history = const <Delivery>[];
    _historyCursor = null;
    _listEtag = null;
    // Its first good answer lets the sender go on
    _meWanted = true;
  }

  /// One delivery read again (the detail screen, a push that names it). `null`: it is not this courier's any more.
  Future<Delivery?> fetchDelivery(String uuid) async {
    final int asked = _next();
    try {
      _merge(await _online(() => api.delivery(uuid)), asked);
    } on CourierApiException catch (e) {
      if (e.reason != RefusalReason.notFound) rethrow;
      _dropOrStrip(uuid);
    }
    _publish();
    return delivery(uuid);
  }

  /// History is online only and never kept on the phone. Days in the store's zone (`YYYY-MM-DD`).
  Future<void> loadHistory({String? from, String? to}) async {
    final DeliveryPage page = await _online(
      () => api.history(from: from, to: to),
    );
    _historyRange = (from: from, to: to);
    _history = page.deliveries;
    _historyCursor = page.nextCursor;
    _notify();
  }

  Future<void> loadMoreHistory() async {
    final String? cursor = _historyCursor;
    if (cursor == null) return;
    final DeliveryPage page = await _online(
      () => api.history(
        from: _historyRange.from,
        to: _historyRange.to,
        cursor: cursor,
      ),
    );
    // Pressed twice, or another range was opened meanwhile
    if (_historyCursor != cursor) return;
    _history = <Delivery>[..._history, ...page.deliveries];
    _historyCursor = page.nextCursor;
    _notify();
  }

  void _forgetCash() {
    _cash = null;
    _cashAsOf = null;
    _cashEntries = const <CashEntry>[];
    _cashCursor = null;
  }

  /// The money was taken at the till: "pay first" is not true any more, and the button works.
  void _forgetPaid() {
    if (_cash == null) return;
    for (final QueuedAction a in issues.toList()) {
      if (a.outcome?.reason == SyncRejectReason.cashLimit &&
          delivery(a.deliveryUuid) != null &&
          cashDue(a.deliveryUuid) == null) {
        acknowledgeIssue(a.opId).ignore();
      }
    }
  }

  /// The account now and its newest lines. `false`: this server has no such page yet; nothing is wrong.
  Future<bool> loadCash() async {
    final int asked = _next();
    final CashAccountPage? page = await _built(() => api.cash());
    if (page == null || _me?.cash == null) return false;
    _cashEntries = page.entries;
    _cashCursor = page.nextCursor;
    if (asked > _cashMark) {
      final CashSummary? known = _me?.cash;
      _cash = page.summary;
      _cashMark = asked;
      _cashAsOf = clock.now();
      if (known?.balance != page.summary.balance ||
          known?.held != page.summary.held ||
          known?.limit != page.summary.limit) {
        // What the orders ask for at the pick-up has changed with it
        _meWanted = true;
        refresher.request();
      }
    }
    _notify();
    return true;
  }

  Future<void> loadMoreCash() async {
    final String? cursor = _cashCursor;
    if (cursor == null) return;
    final CashAccountPage? page = await _built(() => api.cash(cursor: cursor));
    // Pressed twice, or read from the top meanwhile
    if (page == null || _cashCursor != cursor) return;
    _cashEntries = <CashEntry>[..._cashEntries, ...page.entries];
    _cashCursor = page.nextCursor;
    _notify();
  }

  /// What was earned from [from] to [to] (days in the store's zone, `YYYY-MM-DD`; at most 90 between them). Never kept
  /// on the phone. `null`: this server has no such page yet.
  Future<Earnings?> loadEarnings({String? from, String? to}) =>
      _built(() => api.earnings(from: from, to: to));

  /// What the open shift has brought so far. The contract has no figure for it: it is added up from the history, which
  /// is newest first. `null`: no shift is open, or it is too long to add up.
  Future<ShiftEarnings?> loadShiftEarnings() async {
    final DateTime? since = onShift ? shift?.startedAt : null;
    if (since == null) return null;
    // The day in UTC is never after the day in the store's zone
    final String from = isoUtc(since).substring(0, 10);
    var total = 0;
    var deliveries = 0;
    String? cursor;
    for (var page = 0; page < 20; page++) {
      final DeliveryPage p = await _online(
        () => api.history(from: from, cursor: cursor),
      );
      for (final Delivery d in p.deliveries) {
        if (d.times.endedAt?.isBefore(since) ?? true) continue;
        if (d.state == DeliveryState.delivered) {
          deliveries++;
        } else if (!isFleet) {
          // RIZQIM pays its courier for a trip that ended without a hand-over as well
          continue;
        }
        total += tiyinOf(d.earning);
      }
      cursor = p.nextCursor;
      if (cursor == null) {
        return ShiftEarnings(total: amountOf(total), deliveries: deliveries);
      }
    }
    return null;
  }

  /// [_online] for a route that an older server does not have yet (501 `not_implemented`): `null` then.
  Future<T?> _built<T>(Future<T> Function() call) async {
    try {
      return await _online(call);
    } on CourierApiException catch (e) {
      if (e.reason == RefusalReason.notImplemented) return null;
      rethrow;
    }
  }

  /// A request a screen waits for: an answer that comes after the session ended is nobody's, a 401 ends the session.
  Future<T> _online<T>(Future<T> Function() call) async {
    final CourierOwner? owner = _owner;
    if (owner == null) throw StateError('no courier is signed in');
    CourierApiException? error;
    T? result;
    try {
      result = await call();
    } on CourierApiException catch (e) {
      error = e;
    }
    if (_owner != owner) {
      throw const CourierApiException(
        failure: ApiFailure.network,
        message: 'the session ended',
      );
    }
    if (error == null) return result as T;
    if (error.isUnauthorized) await _end(CourierSession.expired);
    if (error.reason == RefusalReason.appOutdated) _outdated = error;
    if (_isShutOut(error)) {
      _forgetCustomers();
      _publish();
    }
    throw error;
  }

  // --- online writes ---------------------------------------------------------------------------------------------

  /// One online write with its Idempotency-Key. The key belongs to [intent], which names the thing as it is now (this
  /// shift, this assignment) and the body: pressing again after a timeout sends the same request with the same key,
  /// so the server answers what it stored; another shift or another body never meets an old key.
  Future<T> _keyed<T>(
    String intent,
    Future<T> Function(String key) call,
  ) async {
    final String key = _keys[intent] ??= uuidV7(clock.device(), _random);
    for (var attempt = 0; ; attempt++) {
      try {
        final T result = await _online(() => call(key));
        _keys.remove(intent);
        return result;
      } on CourierApiException catch (e) {
        // 409 without a reason: the first request with this key is still running
        final bool running = e.statusCode == 409 && e.reasonCode == null;
        if (!e.isTransient && !running) {
          _keys.remove(intent);
          rethrow;
        }
        if (_owner == null ||
            attempt >= writeRetries.length ||
            e.failure == ApiFailure.rateLimited) {
          rethrow;
        }
        await _wait(writeRetries[attempt]);
      }
    }
  }

  void _takeTracking(Ingest? ingest, GpsConfig? gps, {bool known = true}) {
    _ingest = ingest;
    _gps = gps;
    _trackingKnown = known;
  }

  void _takeShift(Shift s) {
    _shift = s;
    _shiftAt = _next();
    _meWanted = true;
    _notify();
    refresher.request();
  }

  /// Starts the shift on this phone. Refusals ([CourierApiException.reason]): `shift_on_other_device`
  /// ([CourierApiException.canTakeOver]: call again with [takeover]), `notifications_required`, `tracking_required`,
  /// 426 `app_outdated`. [notificationsEnabled] and [locationEnabled]: `null` when the app does not know (never refused).
  Future<Shift> startShift({
    bool takeover = false,
    bool? notificationsEnabled,
    bool? locationEnabled,
    CourierPoint? at,
  }) async {
    final ShiftStartResult r = await _keyed(
      'shift/start ${_shift?.uuid} $takeover $notificationsEnabled $locationEnabled ${at?.toJson()}',
      (String key) => api.startShift(
        deviceUuid: _deviceUuid(),
        idempotencyKey: key,
        takeover: takeover,
        notificationsEnabled: notificationsEnabled,
        locationEnabled: locationEnabled,
        at: at,
      ),
    );
    _takeTracking(r.ingest, r.gps);
    _takeShift(r.shift);
    // The shift is here now: a queue that stood on device_mismatch goes out
    sender.resume();
    return r.shift;
  }

  /// Ends the shift. The waiting actions are sent first (the server would refuse with `active_deliveries` for a
  /// delivery the phone already finished). Refusals: `active_deliveries` ([CourierApiException.deliveries]),
  /// `cash_in_hand` ([CourierApiException.balance]).
  Future<Shift> endShift() async {
    if (pendingActions.isNotEmpty) await sender.flush();
    final Shift s = await _keyed(
      'shift/end ${_shift?.uuid}',
      (String key) => api.endShift(idempotencyKey: key),
    );
    _ingest = null;
    _takeShift(s);
    return s;
  }

  /// This assignment of the delivery (it may come back to the same courier later).
  String _assignment(String uuid) =>
      '$uuid ${_server[uuid]?.delivery.times.assignedAt}';

  /// Accepts an offer (online only). Refusals: `offer_expired`, `not_assigned` (the offer leaves the list).
  Future<void> accept(String uuid) async {
    final int asked = _next();
    final AcceptResult r;
    try {
      r = await _keyed(
        'accept ${_assignment(uuid)}',
        (String key) => api.accept(uuid, idempotencyKey: key),
      );
    } on CourierApiException catch (e) {
      if (e.reason == RefusalReason.offerExpired ||
          e.reason == RefusalReason.notAssigned) {
        _drop(uuid);
        _publish();
        refresher.request();
      }
      rethrow;
    }
    final Delivery? have = _server[uuid]?.delivery;
    if (have != null && have.version < r.version) {
      final Json j = jsonCopy(have.raw)! as Json;
      j['state'] = r.state.code;
      j['version'] = r.version;
      j['offer_expires_at'] = null;
      (jsonOf(j['times']) ?? <String, Object?>{})['accepted_at'] ??= isoUtc(
        clock.now(),
      );
      _merge(Delivery.fromJson(j), asked);
    }
    _publish();
    // The customer's name and phone come with the accepted delivery
    refresher.request();
  }

  /// Declines an offer or an assignment (online only). Refusals: `decline_disabled`, `already_picked_up`,
  /// `not_assigned`.
  Future<void> decline(
    String uuid, {
    required String reason,
    String? note,
  }) async {
    final String? text = _note(note);
    try {
      await _keyed(
        'decline ${_assignment(uuid)} $reason $text',
        (String key) =>
            api.decline(uuid, reason: reason, note: text, idempotencyKey: key),
      );
    } on CourierApiException catch (e) {
      if (e.reason != RefusalReason.notAssigned) rethrow;
      _drop(uuid);
      _publish();
      rethrow;
    }
    _drop(uuid);
    _publish();
    refresher.request();
  }

  static String? _note(String? note) => note == null || note.isEmpty
      ? null
      : String.fromCharCodes(note.runes.take(maxNote));

  // --- queued actions --------------------------------------------------------------------------------------------

  // Each returns when the action is safe on the disk, and throws when it is not (nothing was done: press again), or
  // [ActionAlreadySentException] when the same action waits with other content and may have reached the server.

  Future<QueuedAction> pickedUp(String uuid) =>
      _act(CourierOpType.pickedUp, uuid, <String, Object?>{});

  /// [far]: the courier confirmed "I am there" although the phone is far from the address.
  Future<QueuedAction> arrived(String uuid, {CourierPoint? at, bool? far}) =>
      _act(CourierOpType.arrived, uuid, <String, Object?>{
        ...?at?.toJson(),
        'far': ?far,
      });

  /// [code]: the customer's code in code mode. Offline it cannot be checked: it is kept in the journal entry until
  /// the server has answered, then erased from the disk.
  Future<QueuedAction> delivered(
    String uuid, {
    required bool cashCollected,
    String? code,
    CourierPoint? at,
  }) => _act(CourierOpType.delivered, uuid, <String, Object?>{
    'code': ?code,
    'cash_collected': cashCollected,
    ...?at?.toJson(),
  });

  /// [reason]: one of `settings.failReasons`. A [note] is cut at [maxNote] characters.
  Future<QueuedAction> failed(
    String uuid, {
    required String reason,
    String? note,
    int? callAttempts,
    CourierPoint? at,
  }) => _act(CourierOpType.failed, uuid, <String, Object?>{
    'reason': reason,
    'note': ?_note(note),
    // The server takes at most 50
    'call_attempts': ?callAttempts?.clamp(0, 50),
    'lat': ?at?.lat,
    'lng': ?at?.lng,
  });

  /// "I am bringing the food back": after a failed delivery, or for a cancelled order with the food on the way.
  Future<QueuedAction> returned(String uuid) =>
      _act(CourierOpType.returned, uuid, <String, Object?>{});

  Future<QueuedAction> _act(
    CourierOpType type,
    String uuid,
    Json payload,
  ) async {
    final CourierOwner? owner = _owner;
    if (owner == null) throw StateError('no courier is signed in');
    final QueuedAction a;
    try {
      a = await queue.enqueue(
        owner: owner,
        type: type,
        deliveryUuid: uuid,
        payload: payload,
        offline: !sender.online,
        orderCode: _server[uuid]?.delivery.orderCode,
        skewMs: clock.skewMs,
      );
    } on Object {
      // The sender may have passed over an action whose new content was being written
      sender.kick();
      rethrow;
    }
    _publish();
    sender.kick();
    // Nobody is sending: no answer will come while the courier stands here
    if (!sender.sending) await queue.markOffline(<String>[a.opId]);
    return a;
  }

  /// How an action ended for a screen that waits for the server's word: the final answer, or `null` when the attempt
  /// got none (no connection; the action is safe in the journal, goes out later, and the courier goes on; a refusal
  /// then shows up in [issues]).
  Future<ActionOutcome?> settled(QueuedAction action) {
    if (!action.isPending || !sender.sending) {
      return Future<ActionOutcome?>.value(action.outcome);
    }
    return (_waiters[action] ??= Completer<ActionOutcome?>()).future;
  }

  void _answerWaiters() {
    for (final MapEntry<QueuedAction, Completer<ActionOutcome?>> w
        in _waiters.entries) {
      w.value.complete(w.key.outcome);
    }
    _waiters.clear();
  }

  /// The courier has seen a rejected action.
  Future<void> acknowledgeIssue(String opId) async {
    await queue.acknowledge(opId);
    _notify();
  }

  /// Sends the waiting actions now and tells how it ended.
  Future<FlushOutcome> syncNow() => sender.flush();

  /// A batch came back, its actions still count as waiting: the server's deliveries first.
  void _onAnswer(CourierOwner owner, SyncResponse response, int asked) {
    if (owner != _owner) return;
    for (final SyncResult r in response.results) {
      if (r.delivery != null) _merge(r.delivery!, asked);
    }
  }

  /// The actions have their outcome: the optimistic state goes.
  void _onSettled(
    CourierOwner owner,
    List<QueuedAction> actions,
    SyncResponse? response,
  ) {
    for (final QueuedAction a in actions) {
      _waiters.remove(a)?.complete(a.outcome);
      if (a.outcome!.reason == SyncRejectReason.validation) {
        onProblem?.call(
          CourierProblem('op_refused', <String, Object?>{
            'type': a.typeCode,
            'fields': a.outcome!.data?['fields'],
          }),
        );
      }
    }
    if (owner != _owner) return;
    if (actions.any((QueuedAction a) => a.outcome!.closedHere)) {
      // No word from the server on the delivery, and the customer may have been forgotten while the action waited
      _listEtag = null;
      refresher.request();
    }
    if (response != null) {
      final Set<String> read = <String>{
        for (final SyncResult r in response.results)
          if (r.delivery != null) r.opId,
      };
      for (final QueuedAction a in actions) {
        // A final answer without the delivery: it is not this courier's any more (the list tells whether there is food
        // to hand over)
        if (!read.contains(a.opId)) {
          _dropOrStrip(a.deliveryUuid);
          refresher.request();
        }
      }
    }
    _publish();
    if (response?.rev != null && response!.rev != _listRev) refresher.request();
  }

  void _onSender() {
    if (!sender.sending) _answerWaiters();
    if (sender.halt == SenderHalt.signIn && _owner != null) {
      unawaited(_end(CourierSession.expired));
      return;
    }
    _publish();
  }

  // --- the view and the phone's copy --------------------------------------------------------------------------------

  /// What the screens see is built again, the phone's copy follows, the screens hear of it.
  void _publish() {
    _rebuild();
    final CourierOwner? owner = _owner;
    if (owner != null) unawaited(_persist(owner));
    _notify();
  }

  void _rebuild() {
    final CourierOwner? owner = _owner;
    if (owner == null) return;
    final List<QueuedAction> pending = queue.pending(owner);
    final DateTime now = clock.now();
    final List<Delivery> view = <Delivery>[];
    for (final _Held held in _server.values) {
      Delivery d = held.delivery;
      for (final QueuedAction a in pending) {
        if (a.deliveryUuid != d.uuid) continue;
        d = applyOptimistic(
          d,
          a,
          skew: clock.skew,
          failReturnAfterS: _me?.settings.failReturnAfterS ?? 1200,
        );
      }
      if (d.hasPersonalData && _mustForget(d, now)) {
        d = d.withoutPersonalData();
        held.delivery = held.delivery.withoutPersonalData();
      }
      view.add(d);
    }
    _view = List<Delivery>.unmodifiable(view);
  }

  /// A cancelled delivery needs no customer; an ended one keeps them for two hours at most.
  static bool _mustForget(Delivery d, DateTime now) {
    if (d.state == DeliveryState.canceled) return true;
    if (d.state != DeliveryState.delivered) return false;
    final DateTime? ended = d.times.endedAt ?? d.times.completedAt;
    return ended == null || !now.isBefore(ended.add(privacyWindow));
  }

  void _reportStale() {
    final void Function(CourierProblem)? report = onProblem;
    if (report == null) return;
    final List<QueuedAction> stale = queue.staleUnreported(staleAfter);
    if (stale.isEmpty) return;
    report(
      CourierProblem('stale_actions', <String, Object?>{
        'count': stale.length,
        'oldest_hours': clock
            .device()
            .difference(stale.first.occurredAt)
            .inHours,
        'of_signed_in': stale
            .where((QueuedAction a) => a.ownerKey == _owner?.key)
            .length,
        'types': stale.map((QueuedAction a) => a.typeCode).toSet().toList()
          ..sort(),
      }),
    );
    unawaited(
      queue
          .markStaleReported(stale.map((QueuedAction a) => a.opId))
          .catchError((Object _) {}),
    );
  }

  static String _snapshotKey(CourierOwner owner) =>
      '$_snapshotPrefix${owner.storeId}_${owner.courierId}';

  /// The copy for a start without a connection, written when it changed.
  Future<void> _persist(CourierOwner owner) => _document(() async {
    // Queued before the sign-out: it must not bring the customers back
    if (_owner != owner) return;
    final String text = jsonEncode(<String, Object?>{
      'v': 1,
      'list': _listKnown,
      // The location service's token is a secret and short-lived: `me` brings it anew
      'me': _me == null ? null : <String, Object?>{..._me!.raw, 'ingest': null},
      'deliveries': <Json>[
        for (final _Held h in _server.values) h.delivery.raw,
      ],
    });
    if (text == _snapshot) return;
    _snapshot = null;
    try {
      await storage.writeDoc(_snapshotKey(owner), text);
    } on Object {
      // The old copy may hold a customer who has to go: none is better
      await _deleteHalves();
      return storage.deleteDoc(_snapshotKey(owner));
    }
    _snapshot = text;
  });

  /// [FileSyncStorage] writes a document beside the old one first: a write that failed, or a process that died in it,
  /// leaves that half behind, where no other call finds it.
  Future<void> _deleteHalves() async {
    final SyncStorage s = storage;
    if (s is! FileSyncStorage || !await s.directory.exists()) return;
    await for (final FileSystemEntity e in s.directory.list()) {
      final String name = e.uri.pathSegments.last;
      if (e is File &&
          name.startsWith('doc_$_snapshotPrefix') &&
          name.endsWith('.tmp')) {
        await e.delete();
      }
    }
  }

  Future<void> _removeSnapshots(String? but) async {
    _snapshot = null;
    await _deleteHalves();
    for (final String key in await storage.docKeys()) {
      if (key.startsWith(_snapshotPrefix) && key != but) {
        await storage.deleteDoc(key);
      }
    }
  }

  Future<void> _write(String key, Json Function() content) =>
      _document(() => storage.writeDoc(key, jsonEncode(content())));

  /// The documents are written one after another. A failure is not the caller's: they are a convenience for a start
  /// without a connection, and a deletion is tried again at the next start or sign-in.
  Future<void> _document(Future<void> Function() body) {
    // Another store may have the disk by now
    if (_disposed) return _docs;
    return _docs = _docs.then((_) async {
      try {
        await body();
      } on Object {
        // See above
      }
    });
  }

  static Future<Object?> _doc(SyncStorage storage, String key) async {
    try {
      final String? text = await storage.readDoc(key);
      return text == null ? null : jsonDecode(text);
    } on Object {
      return null;
    }
  }

  Future<void> dispose() async {
    _disposed = true;
    refresher.stop();
    sender.owner = null;
    api.endSession();
    for (final StreamSubscription<Object?> s in _subs) {
      await s.cancel();
    }
    await _docs;
    await queue.close();
  }
}
