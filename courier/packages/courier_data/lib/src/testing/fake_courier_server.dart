import 'dart:async';
import 'dart:convert';
import 'dart:math' show max, min;

import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart'
    show MemoryKeyValueStore, RizqimClient, SecureKeyValueStore, UserSession;

import '../cash/amount.dart';
import '../models/events.dart';
import '../models/json.dart';
import 'courier_fixtures.dart';
import 'fake_cash.dart';
import 'fake_courier_live.dart';

/// What the fake answers.
class FakeResponse {
  const FakeResponse(
    this.status,
    this.body, {
    this.headers = const <String, String>{},
  });

  final int status;
  final Object? body;
  final Map<String, String> headers;
}

/// What goes wrong with matching requests.
enum FaultKind {
  /// The request never reaches the server (no connection).
  noAnswer,

  /// The server does the work, the answer is lost (a timeout after the server applied it).
  lostAnswer,

  /// Nothing goes wrong, the answer only waits for [FakeFault.gate].
  slow,

  /// The server answers at once, the answer arrives only after [FakeFault.gate]: old news by then.
  stale,

  /// The server answers [FakeFault.status] (a fixture's body when [FakeFault.fixture] is given) and does nothing.
  status,

  /// Something in between answers with a page of its own ([FakeFault.status], also 200: a Wi-Fi sign-in page).
  html,
}

class FakeFault {
  FakeFault({
    required this.path,
    required this.kind,
    this.method,
    this.status = 500,
    this.fixture,
    this.times = 1,
    this.gate,
    this.headers = const <String, String>{},
  });

  /// Part of the request path (`/courier/sync`).
  final Pattern path;
  final String? method;
  final FaultKind kind;
  final int status;
  final String? fixture;

  /// How many requests it hits; `-1`: every one until removed.
  int times;

  /// A slow request: the answer (or the failure) waits for this.
  final Completer<void>? gate;
  final Map<String, String> headers;
}

/// One courier of the fake.
class FakeCourierAccount {
  FakeCourierAccount(this.id, this.storeId, {this.fleet = false});

  final int id;

  /// 0: RIZQIM's own courier ([fleet]).
  final int storeId;

  /// RIZQIM's own courier, without a store: `/fleet/courier/*` in place of `/courier/*`.
  final bool fleet;

  /// RIZQIM has approved them ([fleet]).
  bool approved = true;

  /// The same person's other account: never two shifts at once.
  int? otherAccount;

  String get role => fleet ? 'fleet_courier' : 'courier';
  Json? shift;
  String? shiftDevice;

  /// The store's `courier_app` flag.
  bool appOn = true;

  /// Holds a courier permission.
  bool isCourier = true;

  /// `settings` overrides (`confirmation`, `decline_enabled`, `offer_mode`, ...).
  final Json settings = <String, Object?>{};

  /// The cash account; `null`: the server keeps no cash (K1, and today's server).
  FakeCash? cash;

  /// The store follows its couriers (`courier_gps`, K3); off by default, as in every store.
  bool tracked = false;

  /// Raise it and the next answers carry another ingest token (the real server makes a new one every time).
  int ingestSerial = 1;

  /// No sign-in ([FakeCourierServer.block]); the tokens of before are dead, or end with the food in hand ([fleet]).
  bool blocked = false;

  /// What RIZQIM has transferred to them already ([fleet]); `null`: a server that does not say.
  String? paid = '0.00';

  /// 426 on `me` and `shift/start`.
  bool outdated = false;
}

class _Token {
  _Token(this.courierId, this.deviceUuid, this.expiresAt, this.issuedWith);
  final int courierId;
  final String deviceUuid;
  final DateTime expiresAt;
  final _RefreshToken issuedWith;
}

/// A refresh token: spent once; again within [FakeCourierServer.refreshRepeat] while the pair it gave was never used.
class _RefreshToken {
  _RefreshToken(this.courierId, this.deviceUuid, this.family);
  final int courierId;
  final String deviceUuid;
  final int family;
  DateTime? spentAt;
  String? successor;
  int repeats = 0;

  /// A request came with the access token issued with it: the answer that brought the pair has arrived.
  bool accessUsed = false;
  bool revoked = false;
}

/// A delivery of the fake: the contract's object plus what the server knows and never sends.
class FakeDelivery {
  FakeDelivery(this.json);

  Json json;
  int? courierId;

  /// The courier it was taken from on the way; may read it until the hand-over is confirmed.
  int? formerCourierId;
  String code = '4821';

  /// The kitchen has finished (`pickup_requires_ready`).
  bool ready = true;
  int codeAttemptsLeft = 5;

  /// Whose hands the food is in on paper (`cash_held_by`), for how much (`cash_held_amount`, tiyin), and the pay mode
  /// as it was then.
  int? heldBy;
  int heldAmount = 0;
  String? payMode;

  /// Whose hands it was in when it was lost: only they read what that cost them.
  int? lostBy;

  /// When the present courier pressed "arrived" and "failed", as the phone says (not cut to the assignment): the waits
  /// are counted between two presses of the phone as well.
  DateTime? arrivedAt;
  DateTime? failedAt;

  /// Everybody it was given to: another courier's delivery reads as 404, one that was theirs as `not_assigned`.
  final Set<int> had = <int>{};
  final Set<int> declinedBy = <int>{};

  /// RIZQIM's courier whose accepted order went back to its store: since when it was theirs, and when it fell.
  ({int courierId, String acceptedAt, DateTime at})? fell;

  /// The customer's payment was taken back (a RIZQIM courier's order): a pickup said online is refused.
  bool unpaid = false;

  /// The next this many sync batches answer `retry` for this delivery (a lock wait).
  int retries = 0;

  String get uuid => json['uuid']! as String;
  String get state => json['state']! as String;
  Json get times => json['times']! as Json;
  Json get flags => json['flags']! as Json;
  int get version => json['version']! as int;
}

/// One request and what became of it: [status] is `null` when no answer reached the phone.
class FakeExchange {
  const FakeExchange(
    this.request,
    this.status, {
    this.isPage = false,
    this.after = 0,
  });

  final RequestOptions request;
  final int? status;

  /// Answered with a page instead of the API's JSON ([FaultKind.html]).
  final bool isPage;

  /// How many exchanges had ended when this one was asked: the later ones were under way together with it.
  final int after;

  /// The phone got no answer of the server's to go on with.
  bool get failed =>
      isPage || status == null || status! >= 500 || status == 429;
}

/// One op as the server took it the first time.
class FakeAppliedOp {
  const FakeAppliedOp({
    required this.courierId,
    required this.opId,
    required this.seq,
    required this.type,
    required this.deliveryUuid,
    required this.status,
    required this.reason,
    required this.offline,
    required this.occurredAt,
    required this.payload,
    this.shift = Duration.zero,
  });

  final int courierId;
  final String opId;
  final int seq;
  final String type;
  final String deliveryUuid;
  final String status;
  final String? reason;
  final bool offline;
  final DateTime occurredAt;
  final Json payload;

  /// What the server corrected the batch's times by (its own time minus `sent_at`).
  final Duration shift;

  @override
  String toString() =>
      '$seq $type $deliveryUuid -> $status${reason == null ? '' : ' $reason'}';
}

/// The courier API in memory, answering in the shapes of the contract fixtures and following the rules of
/// docs/PHASE7_PLAN.md 5.1, 5.2 and 7.2. For the data layer's own tests and for the screens' tests:
///
/// ```dart
/// final server = FakeCourierServer();
/// server.addCourier();
/// final client = server.client();
/// await client.auth.signInUser(server.session(41));
/// final store = await CourierStore.open(api: CourierApi(client), storage: MemorySyncStorage(), ...);
/// ```
///
/// Faults are scripted: [offline], [fault] (no answer, an answer lost after the server did the work, any status, a
/// slow answer, a page that is not the API's), [envelopeErrors] (422 on the whole request), [lockDelivery] (`retry`), [expireAccess] / [killRefresh] (401, `refresh_reused`),
/// [revoke] / [revokeDevice] / [block]; the live channel ([live]) can repeat, hold back, reorder and lose events.
///
/// Cash is kept for a courier once [keepCash] was called (K2); the till's side of it: [receiveCash], [payOutCash],
/// [setCashLimit], [bookCash], [foodBack].
///
/// RIZQIM's own courier ([addFleetCourier]) is answered on `/fleet/courier/*`, in the shapes of `fixtures/fleet`.
class FakeCourierServer {
  FakeCourierServer({DateTime? now, CourierFixtures? fixtures})
    : fixtures = fixtures ?? CourierFixtures(),
      _now = now ?? DateTime.utc(2027, 1, 15, 9) {
    _acceptedTemplate = this.fixtures.data('courier.delivery.accepted');
  }

  static const String baseUrl = 'http://courier.fake/api';

  final CourierFixtures fixtures;
  late final Json _acceptedTemplate;
  DateTime _now;

  final Map<int, FakeCourierAccount> couriers = <int, FakeCourierAccount>{};
  final Map<String, FakeDelivery> deliveries = <String, FakeDelivery>{};
  final Map<String, _Token> _tokens = <String, _Token>{};
  final Map<String, _RefreshToken> _refreshTokens = <String, _RefreshToken>{};
  final Map<String, ({String request, FakeResponse response})> _idempotent =
      <String, ({String request, FakeResponse response})>{};
  final Map<String, Json> _ops = <String, Json>{};
  final List<FakeCourierLive> _lives = <FakeCourierLive>[];
  int _serial = 0;
  int _rev = 48213377;

  /// Every request that reached [handle] (also the ones a fault then failed).
  final List<RequestOptions> requests = <RequestOptions>[];

  /// Every request that has ended, in the order of the ends.
  final List<FakeExchange> exchanges = <FakeExchange>[];

  /// Every op in the order the server first took it (`retry` answers are not here).
  final List<FakeAppliedOp> applied = <FakeAppliedOp>[];

  /// Rules of the contract the client broke (an op taken out of `seq` order for its delivery, a batch over the
  /// limits, a write without a key).
  final List<String> violations = <String>[];

  /// 304 answers so far.
  int notModified = 0;

  /// No request gets through.
  bool offline = false;
  final List<FakeFault> faults = <FakeFault>[];

  /// The server's switch of RIZQIM's own couriers (`FLEET_ENABLED`): off, their routes do not exist.
  bool fleetOn = true;

  /// `refresh_reused`, `refresh_invalid`, ...: what `POST /auth/refresh` answers (401) from now on.
  String? refreshDeath;

  /// The store's `pickup_requires_ready`.
  bool pickupRequiresReady = false;

  /// The 426 says whose token it is (`data.courier: {id, store_id}`), as the server does; false: a server before it did.
  bool outdatedNamesCourier = true;

  /// While not empty every sync request is refused with a 422 that names these fields (`sent_at`, `device_uuid`): the
  /// envelope is wrong in the server's eyes, not one of the ops.
  List<String> envelopeErrors = const <String>[];

  /// Answers a request in the server's place (an answer of a newer server); `null`: the fake answers.
  FakeResponse? Function(RequestOptions options)? override;

  /// Routes the fake does not know (the sign-in of the screens' tests): return a response or `null` (404).
  FakeResponse? Function(RequestOptions options)? onUnhandled;

  // --- time ------------------------------------------------------------------------------------------------------

  DateTime get now => _now;
  set now(DateTime value) => _now = value.toUtc();
  void advance(Duration d) => _now = _now.add(d);

  // --- people and sessions -------------------------------------------------------------------------------------

  FakeCourierAccount addCourier({int id = 41, int storeId = 7}) =>
      couriers[id] = FakeCourierAccount(id, storeId);

  /// RIZQIM's own courier (docs/FLEET_API.md).
  FakeCourierAccount addFleetCourier({int id = 90, bool approved = true}) =>
      couriers[id] = FakeCourierAccount(id, 0, fleet: true)
        ..approved = approved;

  /// On shift and reachable: new orders are offered. Not a shift that waits for its orders (`needs_reassign`).
  bool isOnShift(int courierId) {
    final Json? s = _openShift(courierId);
    return s != null && s['needs_reassign'] != true;
  }

  Json? _openShift(int courierId) {
    final Json? s = couriers[courierId]?.shift;
    return s?['state'] == 'open' ? s : null;
  }

  bool _hasTaken(int courierId) => deliveries.values.any(
    (FakeDelivery d) =>
        d.courierId == courierId && (d.state == 'accepted' || _onTheWay(d)),
  );

  /// `CourierSignOut::session`: a session on the device is over and not by the staff's doing. When it was the last one on
  /// the phone of the shift, the shift is signed out; what the courier has accepted stays theirs.
  void _sessionOver(int courierId, String deviceUuid) {
    if (couriers[courierId]?.shiftDevice != deviceUuid) return;
    final bool signedIn =
        _refreshTokens.values.any(
          (_RefreshToken t) =>
              t.courierId == courierId &&
              t.deviceUuid == deviceUuid &&
              !t.revoked &&
              t.spentAt == null,
        ) ||
        _tokens.values.any(
          (_Token t) =>
              t.courierId == courierId &&
              t.deviceUuid == deviceUuid &&
              t.expiresAt.isAfter(_now),
        );
    if (!signedIn) _signOut(courierId, keepAccepted: true);
  }

  /// `CourierShifts::signOut`: the offers go back, and what was accepted too unless [keepAccepted] (nobody of the staff
  /// decided it). Then the shift ends; with food on the way, or an accepted order that stays, it waits as `needs_reassign`.
  void _signOut(int courierId, {required bool keepAccepted}) {
    final FakeCourierAccount? c = couriers[courierId];
    final Json? s = _openShift(courierId);
    if (c == null || s == null) return;
    // The app switched off: only the shift ends, the orders stay as they are
    if (!c.appOn) return endShift(courierId, reason: 'signed_out');
    for (final FakeDelivery d in deliveries.values.toList()) {
      if (d.courierId == courierId &&
          (d.state == 'offered' || (!keepAccepted && d.state == 'accepted'))) {
        release(d.uuid);
      }
    }
    if (!_hasTaken(courierId)) {
      return endShift(courierId, reason: 'signed_out');
    }
    if (s['needs_reassign'] == true) return;
    s['needs_reassign'] = true;
    _rev++;
    _emit(courierId, 'event.courier_shift_changed', <String, Object?>{
      'courier_id': courierId,
      'state': 'open',
    });
  }

  /// `CourierShifts::settle`: a shift that waited for its orders ends with the last of them.
  void _settle(int? courierId) {
    if (courierId == null || _hasTaken(courierId)) return;
    if (_openShift(courierId)?['needs_reassign'] == true) {
      endShift(courierId, reason: 'signed_out');
    }
  }

  /// A signed-in session of the courier on a device (what the sign-in would return).
  UserSession session(
    int courierId, {
    String deviceUuid = '7b6d1f1e-52a4-4d0e-9f0b-3f5d7c9e1a01',
  }) {
    if (couriers[courierId]?.blocked ?? false) {
      throw StateError('blocked: the server gives no session (403)');
    }
    refreshDeath = null;
    // Signed in again on this device: the sessions before are over
    for (final _RefreshToken t in _refreshTokens.values) {
      if (t.courierId == courierId && t.deviceUuid == deviceUuid) {
        t.revoked = true;
      }
    }
    return _issue(courierId, deviceUuid, ++_serial);
  }

  static const Duration accessTtl = Duration(minutes: 15);
  static const Duration refreshTtl = Duration(days: 30);
  static const Duration refreshRepeat = Duration(days: 3);
  static const int refreshRepeatMax = 10;

  /// A pair of tokens; the device's access token before it stops working.
  UserSession _issue(int courierId, String deviceUuid, int family) {
    _tokens.removeWhere(
      (_, _Token t) => t.courierId == courierId && t.deviceUuid == deviceUuid,
    );
    final String access = 'access-$courierId-${++_serial}';
    final String refresh = 'refresh-$courierId-$_serial';
    final DateTime expires = _now.add(accessTtl);
    final _RefreshToken pair = _RefreshToken(courierId, deviceUuid, family);
    _tokens[access] = _Token(courierId, deviceUuid, expires, pair);
    _refreshTokens[refresh] = pair;
    return UserSession(
      accessToken: access,
      accessExpiresAt: expires,
      refreshToken: refresh,
      refreshExpiresAt: _now.add(refreshTtl),
      deviceUuid: deviceUuid,
      role: couriers[courierId]?.role,
    );
  }

  /// The access tokens stop working (the app refreshes on the next 401).
  void expireAccess([int? courierId]) => _tokens.removeWhere(
    (_, _Token t) => courierId == null || t.courierId == courierId,
  );

  /// So long ago the courier's phones last refreshed.
  void passSinceRefresh(int courierId, Duration d) {
    for (final _RefreshToken t in _refreshTokens.values) {
      if (t.courierId == courierId) t.spentAt = t.spentAt?.subtract(d);
    }
  }

  /// The session is dead: the next request is 401 and the refresh answers 401 [reason].
  void killRefresh({String reason = 'refresh_reused'}) {
    _tokens.clear();
    _refreshTokens.clear();
    refreshDeath = reason;
    for (final FakeCourierAccount c in couriers.values) {
      if (c.shiftDevice != null) _sessionOver(c.id, c.shiftDevice!);
    }
  }

  /// The staff end every session of the courier (`UserBlocking::closeSessions`): 401 everywhere, and the shift is signed
  /// out. They may sign in again.
  void revoke(int courierId) => _revoke(courierId);

  /// The staff revoke one phone of the courier: [revoke] of its sessions, and of the shift if it is open there. To the
  /// server the phone is a new device after this ([session] with another `deviceUuid`).
  void revokeDevice(int courierId, String deviceUuid) =>
      _revoke(courierId, deviceUuid);

  /// The courier's account is blocked: [revoke], and no sign-in until [unblock]. RIZQIM's courier with food in hand
  /// keeps the session until it is handed over or back (`FleetCouriers::block`), for that delivery alone; one whose
  /// accepted order has just gone back to its store, for [blockedWord].
  void block(int courierId) {
    final FakeCourierAccount me = couriers[courierId]!..blocked = true;
    if (!me.fleet) return revoke(courierId);
    for (final FakeDelivery d in deliveries.values.toList()) {
      if (d.courierId == courierId &&
          (d.state == 'offered' || d.state == 'accepted')) {
        release(d.uuid);
      }
    }
    if (!_finishing(courierId)) return revoke(courierId);
    _rev++;
  }

  /// `fleet.shift.blocked_word_min`: so long a blocked courier's phone may still say that the food had left with them.
  static const Duration blockedWord = Duration(minutes: 60);

  /// `Fleet::mayFinish`.
  bool _finishing(int courierId) =>
      deliveries.values.any(
        (FakeDelivery d) =>
            d.courierId == courierId &&
            (_onTheWay(d) || d.flags['return_pending'] == true),
      ) ||
      (couriers[courierId]?.shift != null &&
          deliveries.values.any(
            (FakeDelivery d) =>
                d.fell?.courierId == courierId &&
                _now.difference(d.fell!.at) < blockedWord &&
                // The last they accepted alone (`FleetAssignment::scopeMayBeOut`)
                !deliveries.values.any(
                  (FakeDelivery later) =>
                      later != d &&
                      (later.fell?.courierId ?? later.courierId) == courierId &&
                      (later.fell?.acceptedAt ??
                                  stringOf(later.times['accepted_at']) ??
                                  '')
                              .compareTo(d.fell!.acceptedAt) >
                          0,
                ),
          ));

  void unblock(int courierId) => couriers[courierId]!.blocked = false;

  void _revoke(int courierId, [String? deviceUuid]) {
    bool ends(int courier, String device) =>
        courier == courierId && (deviceUuid ?? device) == device;
    _tokens.removeWhere((_, _Token t) => ends(t.courierId, t.deviceUuid));
    for (final _RefreshToken t in _refreshTokens.values) {
      if (ends(t.courierId, t.deviceUuid)) t.revoked = true;
    }
    final String? shiftDevice = couriers[courierId]?.shiftDevice;
    if (shiftDevice != null && ends(courierId, shiftDevice)) {
      _signOut(courierId, keepAccepted: false);
    }
  }

  /// A Dio whose requests come here.
  Dio dio() => Dio()..httpClientAdapter = FakeCourierAdapter(this);

  /// The app's client talking to this server (sign in with [session]).
  RizqimClient client({
    SecureKeyValueStore? store,
    DateTime Function()? clock,
  }) => RizqimClient(
    baseUrl: baseUrl,
    store: store ?? MemoryKeyValueStore(),
    dio: dio(),
    clock: clock,
  );

  // --- faults ----------------------------------------------------------------------------------------------------

  FakeFault fault(
    Pattern path, {
    FaultKind kind = FaultKind.noAnswer,
    String? method,
    int status = 500,
    String? fixture,
    int times = 1,
    Completer<void>? gate,
    Map<String, String> headers = const <String, String>{},
  }) {
    final FakeFault f = FakeFault(
      path: path,
      kind: kind,
      method: method,
      status: status,
      fixture: fixture,
      times: times,
      gate: gate,
      headers: headers,
    );
    faults.add(f);
    return f;
  }

  /// The next [times] sync batches answer `retry` for this delivery's ops.
  void lockDelivery(String uuid, {int times = 1}) =>
      deliveries[uuid]!.retries = times;

  // --- live ------------------------------------------------------------------------------------------------------

  /// A live channel fed by this server's changes.
  FakeCourierLive live() {
    final FakeCourierLive l = FakeCourierLive();
    _lives.add(l);
    return l;
  }

  void _emit(int? courierId, String fixture, Json data) {
    if (courierId == null) return;
    final Json file = fixtures.fixture(fixture);
    final String name = stringOf(file['event']) ?? '';
    final Json shaped = jsonOf(file['data']) ?? <String, Object?>{};
    final Json payload = <String, Object?>{
      for (final String k in shaped.keys)
        k: data.containsKey(k) ? data[k] : shaped[k],
    };
    for (final FakeCourierLive l in _lives) {
      if (l.courierId == courierId) {
        l.push(CourierLiveEvent.parse(name, payload));
      }
    }
  }

  // --- the store's side (staff, customers, the system) ---------------------------------------------------------

  /// A new delivery for [courierId] in [state] (`offered`, `accepted`, `picked_up`, `at_customer`). [paid]: a cash
  /// order that was paid at the store already (any other is). A RIZQIM courier's is always paid online; [storeName]:
  /// whose food it is, [branch]: where it is taken, [earning]: what the way brings.
  FakeDelivery addDelivery({
    int courierId = 41,
    String state = 'accepted',
    String confirmation = 'none',
    String code = '4821',
    bool cash = true,
    bool paid = false,
    bool ready = true,
    String? uuid,
    String? cashToCollect,
    String? deliveryFee,
    String storeName = 'Rizqim Burger',
    Json? branch,
    String? earning,
  }) {
    final int n = ++_serial;
    final bool fleet = couriers[courierId]?.fleet ?? false;
    if (fleet) cash = false;
    final Json j = jsonCopy(_acceptedTemplate)! as Json;
    j['uuid'] =
        uuid ?? '0198c0de-1111-7000-8000-${n.toString().padLeft(12, '0')}';
    j['order_uuid'] =
        '5f0c7a52-8d1b-4a53-9a55-${n.toString().padLeft(12, '0')}';
    j['order_code'] = 'K${n.toString().padLeft(5, '0')}';
    j['state'] = state;
    j['sequence'] = state == 'offered' ? 0 : _nextSequence(courierId);
    j['version'] = 1;
    j['confirmation'] = confirmation;
    j['code_attempts_left'] = confirmation == 'code' ? 5 : null;
    j['fail'] = null;
    j['offer_expires_at'] = state == 'offered'
        ? isoUtc(_now.add(Duration(seconds: fleet ? 40 : 180)))
        : null;
    if (branch != null) (j['pickup']! as Json).addAll(branch);
    if (fleet) {
      j['store'] = <String, Object?>{'name': storeName};
      j['earning'] = earning;
    }
    final Json payment = j['payment']! as Json;
    payment['cash_to_collect'] = cashToCollect ?? payment['cash_to_collect'];
    payment['delivery_fee'] = deliveryFee ?? payment['delivery_fee'];
    if (!cash) payment['method'] = 'click';
    if (!cash || paid) {
      payment['paid'] = true;
      payment['cash_to_collect'] = '0.00';
    }
    final Json times = j['times']! as Json;
    for (final String k in times.keys.toList()) {
      times[k] = null;
    }
    times['assigned_at'] = isoUtc(_now);
    const List<String> order = <String>[
      'offered',
      'accepted',
      'picked_up',
      'at_customer',
    ];
    final int at = order.indexOf(state);
    if (at >= 1) times['accepted_at'] = isoUtc(_now);
    if (at >= 2) times['picked_up_at'] = isoUtc(_now);
    if (at >= 3) times['arrived_at'] = isoUtc(_now);
    final Json flags = j['flags']! as Json;
    for (final String k in flags.keys.toList()) {
      flags[k] = false;
    }
    final FakeDelivery d = FakeDelivery(j)
      ..courierId = courierId
      ..code = code
      ..ready = ready
      ..had.add(courierId);
    if (at >= 3) d.arrivedAt = _now;
    if (at >= 2) _takeFood(d, courierId);
    deliveries[d.uuid] = d;
    _rev++;
    if (state == 'offered') {
      _emit(courierId, 'event.delivery_offered', <String, Object?>{
        'delivery_uuid': d.uuid,
        'order_uuid': j['order_uuid'],
        'expires_at': j['offer_expires_at'],
      });
    } else {
      _changed(d, bump: false);
    }
    return d;
  }

  /// The courier's place for one more delivery; an offer has none (0) and comes first.
  int _nextSequence(int courierId) =>
      1 +
      deliveries.values
          .where((FakeDelivery d) => d.courierId == courierId && _active(d))
          .fold(
            0,
            (int n, FakeDelivery d) => max(n, intOf(d.json['sequence']) ?? 0),
          );

  /// Staff hands the delivery to another courier (5.2, transition 13).
  void reassign(String uuid, int toCourierId) {
    final FakeDelivery d = deliveries[uuid]!;
    final int? from = d.courierId;
    final int place = _nextSequence(toCourierId);
    final bool onTheWay = const <String>{
      'picked_up',
      'at_customer',
      'failed',
    }.contains(d.state);
    d.courierId = toCourierId;
    d.had.add(toCourierId);
    d.json['sequence'] = place;
    if (onTheWay) {
      d.json['state'] = 'picked_up';
      d.json['fail'] = null;
      if (d.heldBy == null && d.times['returned_at'] != null) {
        // The staff have dealt with the food: the next one is taken from the store, by the same courier too
        d.formerCourierId = null;
        d.flags['handover_pending'] = true;
      } else {
        // Given on again before the hand-over: the food is still with the first one
        d.formerCourierId ??= from;
        d.flags['handover_pending'] = d.formerCourierId != toCourierId;
        if (d.formerCourierId == toCourierId) d.formerCourierId = null;
      }
    } else {
      final FakeCourierAccount? to = couriers[toCourierId];
      final bool offer =
          to != null &&
          isOnShift(toCourierId) &&
          _setting(to, 'offer_mode') == 'offer';
      d.json['state'] = offer ? 'offered' : 'accepted';
      if (offer) d.json['sequence'] = 0;
      d.json['offer_expires_at'] = offer
          ? isoUtc(_now.add(const Duration(seconds: 180)))
          : null;
      d.times['accepted_at'] = offer ? null : isoUtc(_now);
      d.formerCourierId = null;
    }
    d
      ..arrivedAt = null
      ..failedAt = null
      ..times['arrived_at'] = null
      ..times['returned_at'] = null
      ..json['food_lost_at'] = null
      ..json['food_lost_charged'] = null;
    d.codeAttemptsLeft = 5;
    d.times['assigned_at'] = isoUtc(_now);
    d.json['version'] = d.version + 1;
    _rev++;
    _emit(from, 'event.delivery_released', <String, Object?>{
      'delivery_uuid': uuid,
      'state': onTheWay ? 'picked_up' : 'released',
      'version': d.version,
    });
    _changed(d, bump: false);
    if (from != toCourierId) _settle(from);
  }

  /// Staff takes the delivery back (before pick-up).
  void release(String uuid) {
    final FakeDelivery d = deliveries[uuid]!;
    final int? from = d.courierId;
    if (from != null && d.state == 'accepted' && couriers[from]!.fleet) {
      d.fell = (
        courierId: from,
        acceptedAt: stringOf(d.times['accepted_at']) ?? isoUtc(_now),
        at: _now,
      );
    }
    d
      ..courierId = null
      ..json['state'] = 'released'
      ..json['version'] = d.version + 1;
    _rev++;
    _emit(from, 'event.delivery_released', <String, Object?>{
      'delivery_uuid': uuid,
      'state': 'released',
      'version': d.version,
    });
    _settle(from);
  }

  /// The order is cancelled by any path (5.2, transition 11).
  void cancel(String uuid) {
    final FakeDelivery d = deliveries[uuid]!;
    if (d.state == 'delivered' || d.state == 'canceled') return;
    final bool withCourier = _onTheWay(d);
    d.json['state'] = 'canceled';
    d.flags['return_pending'] = withCourier;
    d.json['customer'] = null;
    d.json['dropoff'] = null;
    // Before the pickup there was no way to pay a RIZQIM courier for
    if (d.times['picked_up_at'] == null) d.json['earning'] = null;
    _end(d);
    _changed(d);
    _settle(d.courierId);
  }

  /// Staff decides a failed delivery: try again (5.2, transition 9).
  void retryFailed(String uuid) {
    final FakeDelivery d = deliveries[uuid]!;
    d.json['state'] = 'picked_up';
    d.json['fail'] = null;
    d.times['arrived_at'] = null;
    d.arrivedAt = null;
    _changed(d);
  }

  // --- cash (K2) -------------------------------------------------------------------------------------------------

  /// The server keeps the cash of [courierId] from now on.
  FakeCash keepCash(int courierId, {String limit = '0.00'}) {
    final FakeCash cash = couriers[courierId]!.cash = FakeCash(limit: limit);
    _rev++;
    return cash;
  }

  FakeCash _cashOf(int courierId) =>
      couriers[courierId]?.cash ??
      (throw StateError('no cash is kept for $courierId'));

  String _setOf(int courierId, String key) =>
      '${_setting(couriers[courierId]!, key)}';

  /// S of 5.4: what the food of [d] counts for.
  int _worth(FakeDelivery d, String payMode) {
    final Json payment = d.json['payment']! as Json;
    return max(
      0,
      tiyinOf(stringOf(payment['cash_to_collect'])) -
          (payMode == 'delivery_fee'
              ? tiyinOf(stringOf(payment['delivery_fee']))
              : 0),
    );
  }

  /// H of 5.4.
  int _held(int courierId, {FakeDelivery? but}) => deliveries.values
      .where((FakeDelivery d) => d.heldBy == courierId && d != but)
      .fold(0, (int sum, FakeDelivery d) => sum + d.heldAmount);

  /// `CourierCashBook::dueAtPickup`; 0: nothing.
  int _due(FakeDelivery d, int courierId) {
    final FakeCash? cash = couriers[courierId]?.cash;
    if (cash == null || d.heldBy == courierId) return 0;
    final int worth = _worth(d, _setOf(courierId, 'pay_mode'));
    if (worth == 0) return 0;
    return max(0, cash.balance + _held(courierId, but: d) + worth - cash.limit);
  }

  /// The food is in [courierId]'s hands. The columns are written also while no cash is kept (K1).
  void _takeFood(FakeDelivery d, int courierId) {
    if (d.heldBy == courierId) return;
    final String mode = couriers.containsKey(courierId)
        ? _setOf(courierId, 'pay_mode')
        : 'none';
    d
      ..heldBy = courierId
      ..payMode = mode
      ..heldAmount = _worth(d, mode);
  }

  /// The food left without a check (offline, or a step the server filled in): over the limit the staff hear of it.
  void _takeUnchecked(FakeDelivery d, int courierId) {
    if (_due(d, courierId) > 0) {
      couriers[courierId]!.cash!.overLimit.add(d.uuid);
    }
    _takeFood(d, courierId);
  }

  /// `CourierCashBook::delivered` and `CourierEarningsBook::delivered`.
  void _bookDelivered(FakeDelivery d, int courierId) {
    final FakeCash? cash = couriers[courierId]?.cash;
    final Json payment = d.json['payment']! as Json;
    final int fee = tiyinOf(stringOf(payment['delivery_fee']));
    final String mode = d.payMode ?? 'none';
    if (cash != null) {
      final int collected = tiyinOf(stringOf(payment['cash_to_collect']));
      if (collected > 0) _line(courierId, 'collected', collected, d: d);
      if (mode == 'delivery_fee' && fee > 0) {
        _line(courierId, 'fee_kept', -fee, d: d);
      }
      d.json['earning'] = switch (mode) {
        'delivery_fee' => amountOf(fee),
        'per_delivery' => payPerDelivery,
        _ => null,
      };
    }
    _letGo(d);
  }

  void _letGo(FakeDelivery d) => d
    ..heldBy = null
    ..heldAmount = 0;

  void _line(
    int courierId,
    String type,
    int amount, {
    FakeDelivery? d,
    String? note,
  }) => _cashOf(courierId).book(
    type,
    amount,
    uuid: '0198c0de-5555-7000-8000-${(++_serial).toString().padLeft(12, '0')}',
    at: _now,
    orderCode: stringOf(d?.json['order_code']),
    orderUuid: stringOf(d?.json['order_uuid']),
    note: note,
  );

  void _cashChanged(int courierId) {
    _rev++;
    _emit(courierId, 'event.courier_cash_changed', <String, Object?>{
      'courier_id': courierId,
    });
  }

  /// The till (or the owner) takes [amount] from the courier, also before a pick-up. No more than there is to take
  /// (422 `exceeds_due` for the staff).
  void receiveCash(int courierId, String amount) {
    final int sum = tiyinOf(amount);
    final int most =
        _cashOf(courierId).balance +
        _held(courierId) +
        deliveries.values
            .where(
              (FakeDelivery d) =>
                  d.courierId == courierId &&
                  d.heldBy != courierId &&
                  (d.state == 'accepted' || _onTheWay(d)),
            )
            .fold(
              0,
              (int n, FakeDelivery d) =>
                  n + _worth(d, _setOf(courierId, 'pay_mode')),
            );
    if (sum <= 0 || sum > most) {
      throw StateError('exceeds_due: at most ${amountOf(max(0, most))}');
    }
    _line(courierId, 'handover', -sum);
    _cashChanged(courierId);
  }

  /// The store pays [amount] back (422 `exceeds_credit` for the staff over what may be paid).
  void payOutCash(int courierId, String amount, {String? note}) {
    final int sum = tiyinOf(amount);
    final int most = _cashOf(courierId).maxPayout(_held(courierId));
    if (sum <= 0 || sum > most) {
      throw StateError('exceeds_credit: at most ${amountOf(most)}');
    }
    _line(courierId, 'payout', sum, note: note);
    _cashChanged(courierId);
  }

  void setCashLimit(int courierId, String limit) {
    _cashOf(courierId).limit = tiyinOf(limit);
    _cashChanged(courierId);
  }

  /// Any other line: `shortage`, `non_cash`, `adjustment`, or a type only a newer server knows.
  void bookCash(int courierId, String type, String amount, {String? note}) {
    _line(courierId, type, tiyinOf(amount), note: note);
    _cashChanged(courierId);
  }

  /// The staff say what became of the food that did not reach the customer: it is back, or [lost] and paid for.
  void foodBack(String uuid, {bool lost = false}) {
    final FakeDelivery d = deliveries[uuid]!;
    final int? holder = d.heldBy;
    if (holder == null) return;
    final bool charged =
        lost && couriers[holder]?.cash != null && d.heldAmount > 0;
    if (charged) _line(holder, 'goods_lost', d.heldAmount, d: d);
    d
      ..lostBy = lost ? holder : null
      ..json['food_lost_at'] = lost ? isoUtc(_now) : null
      ..json['food_lost_charged'] = charged ? amountOf(d.heldAmount) : null;
    _letGo(d);
    d.times['returned_at'] ??= isoUtc(_now);
    d.flags['return_pending'] = false;
    if (couriers[holder]?.cash != null) _cashChanged(holder);
  }

  /// `pay_amount` of the pay mode `per_delivery`.
  String payPerDelivery = '15000.00';

  /// Lines on a page of `GET /courier/cash`.
  int cashPageSize = 50;

  FakeResponse _cashPage(RequestOptions o, FakeCourierAccount me) {
    final FakeCash? cash = me.cash;
    if (cash == null) return _fixture('error.501.not_implemented');
    final int from = int.tryParse(o.uri.queryParameters['cursor'] ?? '') ?? 0;
    final List<Json> lines = cash.entries.reversed.toList();
    final int to = min(lines.length, from + cashPageSize);
    final int held = _held(me.id);
    return _ok(<String, Object?>{
      ...cash.summary(held),
      'max_payout': amountOf(cash.maxPayout(held)),
      'entries': lines.sublist(min(from, to), to),
      'next_cursor': to < lines.length ? '$to' : null,
    });
  }

  /// A day of the store: Tashkent has one offset all year.
  static String _day(DateTime t) =>
      isoUtc(t.add(const Duration(hours: 5))).substring(0, 10);

  static final RegExp _dayFormat = RegExp(r'^\d{4}-\d\d-\d\d$');

  /// `CourierDeliveriesRequest::days`: the days asked for, or the 422.
  ({String from, String to, FakeResponse? refused}) _days(RequestOptions o) {
    final String? from = o.uri.queryParameters['from'];
    final String? to = o.uri.queryParameters['to'];
    ({String from, String to, FakeResponse? refused}) no(String field) =>
        (from: '', to: '', refused: _invalid(<String>[field]));
    if (from != null && !_dayFormat.hasMatch(from)) return no('from');
    if (to != null && !_dayFormat.hasMatch(to)) return no('to');
    final DateTime last = DateTime.parse('${to ?? _day(_now)}T00:00:00Z');
    final DateTime first = from == null
        ? last.subtract(const Duration(days: 29))
        : DateTime.parse('${from}T00:00:00Z');
    if (first.isAfter(last)) return no(to == null ? 'from' : 'to');
    if (last.difference(first).inDays > 90) return no('from');
    return (
      from: isoUtc(first).substring(0, 10),
      to: isoUtc(last).substring(0, 10),
      refused: null,
    );
  }

  /// The final deliveries of [me] in the days asked for, newest first.
  List<FakeDelivery> _ended(FakeCourierAccount me, String from, String to) {
    final List<FakeDelivery> all = <FakeDelivery>[
      for (final FakeDelivery d in deliveries.values)
        if (d.courierId == me.id &&
            (d.state == 'delivered' || d.state == 'canceled'))
          if (_day(timeOf(d.times['ended_at']) ?? _now) case final String day
              when day.compareTo(from) >= 0 && day.compareTo(to) <= 0)
            d,
    ];
    final Map<String, int> made = <String, int>{
      for (final (int i, FakeDelivery d) in all.indexed) d.uuid: i,
    };
    return all..sort((FakeDelivery a, FakeDelivery b) {
      final int by = '${b.times['ended_at']}'.compareTo(
        '${a.times['ended_at']}',
      );
      return by != 0 ? by : made[b.uuid]!.compareTo(made[a.uuid]!);
    });
  }

  FakeResponse _earningsPage(RequestOptions o, FakeCourierAccount me) {
    if (me.cash == null && !me.fleet) {
      return _fixture('error.501.not_implemented');
    }
    final ({String from, String to, FakeResponse? refused}) days = _days(o);
    if (days.refused != null) return days.refused!;
    final Map<String, ({int count, int sum})> byDay =
        <String, ({int count, int sum})>{};
    var cash = 0;
    for (final FakeDelivery d in _ended(me, days.from, days.to).reversed) {
      final bool delivered = d.state == 'delivered';
      if (!delivered && !(me.fleet && d.json['earning'] != null)) continue;
      final String day = _day(timeOf(d.times['ended_at'])!);
      final ({int count, int sum}) was = byDay[day] ?? (count: 0, sum: 0);
      byDay[day] = (
        count: was.count + (delivered ? 1 : 0),
        sum: was.sum + tiyinOf(stringOf(d.json['earning'])),
      );
      cash += tiyinOf(
        stringOf((d.json['payment']! as Json)['cash_to_collect']),
      );
    }
    final int total = byDay.values.fold<int>(
      0,
      (int n, ({int count, int sum}) d) => n + d.sum,
    );
    final int? paid = me.fleet && me.paid != null ? tiyinOf(me.paid) : null;
    return _ok(<String, Object?>{
      'total': amountOf(total),
      if (paid != null) ...<String, Object?>{
        'paid': amountOf(paid),
        'unpaid': amountOf(total - paid),
      },
      'deliveries': byDay.values.fold<int>(
        0,
        (int n, ({int count, int sum}) d) => n + d.count,
      ),
      'cash_collected': amountOf(cash),
      'days': <Json>[
        for (final MapEntry<String, ({int count, int sum})> e in byDay.entries)
          <String, Object?>{
            'date': e.key,
            'deliveries': e.value.count,
            'amount': amountOf(e.value.sum),
          },
      ],
    });
  }

  /// Something changed that this fake does not model: a new `rev` and ETag.
  void markChanged() => _rev++;

  void markReady(String uuid) => deliveries[uuid]!.ready = true;

  /// The shift is ended from outside (staff, the stale job).
  void endShift(int courierId, {String reason = 'forced'}) {
    final FakeCourierAccount c = couriers[courierId]!;
    final Json? s = c.shift;
    if (s == null || s['state'] != 'open') return;
    s['state'] = 'ended';
    s['ended_at'] = isoUtc(_now);
    s['end_reason'] = reason;
    s['needs_reassign'] = false;
    _rev++;
    _emit(courierId, 'event.courier_shift_changed', <String, Object?>{
      'courier_id': courierId,
      'state': 'ended',
    });
  }

  void _end(FakeDelivery d) {
    d.times['ended_at'] = isoUtc(_now);
    d.flags['handover_pending'] = false;
    d.formerCourierId = null;
  }

  /// The delivery as this courier may read it (`courier.delivery.handover_*`); `null`: not theirs to read.
  Json? _readBy(FakeDelivery? d, int courierId) {
    if (d == null) return null;
    final bool former = d.formerCourierId == courierId;
    if (d.courierId != courierId && !former) return null;
    final Json j = jsonCopy(d.json)! as Json;
    j['handover'] = d.formerCourierId == null
        ? null
        : fixtures.data(
            former
                ? 'courier.delivery.handover_from'
                : 'courier.delivery.handover_pending',
          )['handover'];
    if (former || d.state == 'offered') j['customer'] = null;
    if (former) j['dropoff'] = null;
    if (d.lostBy != courierId) j['food_lost_charged'] = null;
    // Only for one that is yet to be picked up or taken over
    if (!former &&
        (d.state == 'offered' ||
            d.state == 'accepted' ||
            d.flags['handover_pending'] == true)) {
      (j['payment']! as Json)['due_at_pickup'] = amountOf(_due(d, courierId));
    }
    return j;
  }

  void _changed(FakeDelivery d, {bool bump = true}) {
    if (bump) {
      d.json['version'] = d.version + 1;
      _rev++;
    }
    _emit(d.courierId, 'event.delivery_updated', <String, Object?>{
      'delivery_uuid': d.uuid,
      'state': d.state,
      'version': d.version,
    });
  }

  /// The courier's active list as the server would answer it now.
  List<Json> activeFor(int courierId) {
    final List<FakeDelivery> all = deliveries.values.toList();
    final Map<String, int> made = <String, int>{
      for (var i = 0; i < all.length; i++) all[i].uuid: i,
    };
    int place(FakeDelivery d) => intOf(d.json['sequence']) ?? 0;
    all.sort((FakeDelivery a, FakeDelivery b) {
      final int by = place(a).compareTo(place(b));
      return by != 0 ? by : made[a.uuid]!.compareTo(made[b.uuid]!);
    });
    return <Json>[
      for (final FakeDelivery d in all)
        if (_active(d)) ?_readBy(d, courierId),
    ];
  }

  /// The ops the server holds a final answer for, by courier.
  List<FakeAppliedOp> appliedBy(int courierId) => <FakeAppliedOp>[
    for (final FakeAppliedOp o in applied)
      if (o.courierId == courierId) o,
  ];

  // --- HTTP ------------------------------------------------------------------------------------------------------

  FakeResponse _fixture(String name, {Json? data}) {
    final Json body = fixtures.response(name);
    if (data != null) body['data'] = data;
    return FakeResponse(fixtures.status(name), body);
  }

  FakeResponse _ok(Object? data) => FakeResponse(200, <String, Object?>{
    'success': true,
    'message': 'OK',
    'data': data,
  });

  FakeResponse get _notFound => _fixture('error.404.not_found');

  /// Answers one request. Throws [DioException] for a request that gets no answer.
  Future<FakeResponse> handle(RequestOptions o) async {
    requests.add(o);
    final int after = exchanges.length;
    try {
      final FakeResponse r = await _handle(o);
      exchanges.add(
        FakeExchange(o, r.status, isPage: r.body is String, after: after),
      );
      return r;
    } on DioException {
      exchanges.add(FakeExchange(o, null, after: after));
      rethrow;
    }
  }

  Future<FakeResponse> _handle(RequestOptions o) async {
    final String path = o.uri.path;
    FakeFault? hit;
    for (final FakeFault f in faults) {
      if (f.times == 0) continue;
      if (path.contains(f.path) && (f.method == null || f.method == o.method)) {
        hit = f;
        if (f.times > 0) f.times--;
        break;
      }
    }
    faults.removeWhere((FakeFault f) => f.times == 0);
    if (hit?.kind != FaultKind.stale) await hit?.gate?.future;
    if (offline || hit?.kind == FaultKind.noAnswer) {
      throw DioException.connectionError(
        requestOptions: o,
        reason: 'no connection',
      );
    }
    if (hit != null && hit.kind == FaultKind.html) {
      return FakeResponse(hit.status, '<html><body>Wi-Fi</body></html>');
    }
    if (hit != null && hit.kind == FaultKind.status) {
      final FakeResponse base = hit.fixture != null
          ? _fixture(hit.fixture!)
          : FakeResponse(hit.status, <String, Object?>{
              'success': false,
              'message': 'fault ${hit.status}',
              'data': <String, Object?>{},
            });
      return FakeResponse(base.status, base.body, headers: hit.headers);
    }
    final FakeResponse response = override?.call(o) ?? _route(o);
    if (hit?.kind == FaultKind.stale) await hit?.gate?.future;
    if (hit?.kind == FaultKind.lostAnswer) {
      throw DioException.receiveTimeout(
        timeout: const Duration(seconds: 30),
        requestOptions: o,
      );
    }
    return response;
  }

  FakeResponse _route(RequestOptions o) {
    final String path = o.uri.path.replaceFirst(RegExp(r'^.*/api'), '');
    final Json body = jsonOf(o.data) ?? <String, Object?>{};
    if (path == '/v1/auth/refresh') return _refresh(body);
    if (path == '/v1/auth/logout') return _logout(o);
    final bool fleet = path.startsWith(_fleetRoot);
    if (!fleet && !path.startsWith('/v1/courier/')) {
      return onUnhandled?.call(o) ?? _notFound;
    }
    if (fleet && !fleetOn) return _notFound;
    final _Token? token = _tokens[_bearer(o)];
    final FakeCourierAccount? me = couriers[token?.courierId];
    if (token == null || me == null || !token.expiresAt.isAfter(_now)) {
      return _fixture('error.401.unauthenticated');
    }
    token.issuedWith.accessUsed = true;
    // The token of a RIZQIM courier opens their own routes and no other
    if (me.fleet && !fleet) return _fixture('error.401.unauthenticated');
    if (fleet && !me.fleet) return _fixture('error.403.not_courier');
    if (!me.appOn) return _fixture('error.403.courier_app_off');
    if (!me.isCourier) return _fixture('error.403.not_courier');

    final String rest = path.substring(
      (fleet ? _fleetRoot : '/v1/courier/').length,
    );
    if (me.fleet && me.blocked) {
      if (!_finishing(me.id)) {
        revoke(me.id);
        return _fixture('error.401.unauthenticated');
      }
      if (rest != 'me' &&
          rest != 'sync' &&
          rest != 'shift/end' &&
          !rest.startsWith('deliveries')) {
        return _notFound;
      }
    }
    if (!me.approved && rest != 'me') {
      return _fixture('fleet.deliveries.403.fleet_not_approved');
    }
    final bool write = o.method == 'POST' && rest != 'sync';
    final String? key = o.headers['Idempotency-Key'] as String?;
    if (write) {
      if (key == null || key.isEmpty) {
        violations.add('no Idempotency-Key on $rest');
        return _fixture('error.400.idempotency_key_required');
      }
      final ({String request, FakeResponse response})? stored =
          _idempotent['${me.id}:$key'];
      if (stored != null) {
        if (stored.request == '$rest ${jsonEncode(body)}') {
          return stored.response;
        }
        violations.add('the Idempotency-Key of ${stored.request} on $rest');
        return const FakeResponse(409, <String, Object?>{
          'success': false,
          'message': 'Bu Idempotency-Key boshqa so\'rov uchun ishlatilgan.',
          'data': <String, Object?>{},
        });
      }
    }
    final FakeResponse response = _courier(o, me, token, rest, body);
    // Only a 2xx is kept under the key: after a refusal the same key runs again (IdempotencyService)
    if (write && response.status < 300) {
      _idempotent['${me.id}:$key'] = (
        request: '$rest ${jsonEncode(body)}',
        response: response,
      );
    }
    return response;
  }

  static const String _fleetRoot = '/v1/fleet/courier/';

  static String? _bearer(RequestOptions o) =>
      (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', '');

  FakeResponse _logout(RequestOptions o) {
    final _Token? token = _tokens.remove(_bearer(o));
    if (token == null) return _fixture('error.401.unauthenticated');
    for (final _RefreshToken t in _refreshTokens.values) {
      if (t.courierId == token.courierId && t.deviceUuid == token.deviceUuid) {
        t.revoked = true;
      }
    }
    _sessionOver(token.courierId, token.deviceUuid);
    return _ok(null);
  }

  /// `TokenService::refresh`: every refresh token works once. Shown again it means a copy: the whole session ends,
  /// unless its answer was evidently lost: neither token of the pair it gave was ever used. A phone out of coverage asks
  /// again hours later ([refreshRepeat], counted from the first time).
  FakeResponse _refresh(Json body) {
    final String? death = refreshDeath;
    final _RefreshToken? t = _refreshTokens[body['refresh_token']];
    final _RefreshToken? next = _refreshTokens[t?.successor];
    final bool lostAnswer =
        t != null &&
        !t.revoked &&
        t.repeats < refreshRepeatMax &&
        t.spentAt != null &&
        next != null &&
        next.spentAt == null &&
        !next.accessUsed &&
        !next.revoked &&
        !_now.isAfter(t.spentAt!.add(refreshRepeat));
    if (lostAnswer) {
      t.repeats++;
      next.revoked = true;
    }
    final bool spent = t?.spentAt != null && !lostAnswer;
    if (death != null || t == null || t.revoked || spent) {
      if (t != null) {
        for (final MapEntry<String, _RefreshToken> e
            in _refreshTokens.entries) {
          if (e.value.family == t.family) e.value.revoked = true;
        }
        _tokens.removeWhere(
          (_, _Token a) =>
              a.courierId == t.courierId && a.deviceUuid == t.deviceUuid,
        );
        _sessionOver(t.courierId, t.deviceUuid);
      }
      return FakeResponse(401, <String, Object?>{
        'success': false,
        'message': 'Sessiya tugagan.',
        'data': <String, Object?>{
          'reason': death ?? (spent ? 'refresh_reused' : 'refresh_invalid'),
        },
      });
    }
    final UserSession s = _issue(t.courierId, t.deviceUuid, t.family);
    t
      ..spentAt ??= _now
      ..successor = s.refreshToken;
    // The device controller's times: whole seconds with an offset, unlike the courier's
    String seconds(DateTime at) =>
        '${at.toIso8601String().split('.').first}+00:00';
    return _ok(<String, Object?>{
      'token': s.accessToken,
      'token_expires_at': seconds(s.accessExpiresAt),
      'refresh_token': s.refreshToken,
      'refresh_token_expires_at': seconds(s.refreshExpiresAt),
      'device': <String, Object?>{
        'uuid': s.deviceUuid,
        'type': 'courier',
        'name': 'Phone',
        'platform': 'android',
        'app_version': '1.0.0+1',
        'store_id': couriers[t.courierId]!.fleet
            ? null
            : couriers[t.courierId]!.storeId,
        'branch_id': couriers[t.courierId]!.fleet ? null : 12,
        'has_push_token': false,
        'last_seen_at': seconds(_now),
        'revoked_at': null,
        'created_at': seconds(_now),
        'user': <String, Object?>{
          'id': t.courierId,
          'name': 'Sardor Aliyev',
          'role': couriers[t.courierId]!.role,
        },
      },
    });
  }

  FakeResponse _courier(
    RequestOptions o,
    FakeCourierAccount me,
    _Token token,
    String rest,
    Json body,
  ) {
    final bool get = o.method == 'GET';
    if (get && rest == 'me') {
      if (me.outdated) return _outdated(me, 'error.426.app_outdated');
      return _conditional(
        o,
        'me-${me.id}-${token.deviceUuid}',
        () => _me(me, token),
      );
    }
    if (get && rest == 'cash' && !me.fleet) return _cashPage(o, me);
    if (get && rest == 'earnings') return _earningsPage(o, me);
    if (!get && rest == 'shift/start') return _shiftStart(me, token, body);
    if (!get && rest == 'shift/end') return _shiftEnd(me, token);
    if (get && rest == 'deliveries') {
      final String scope = o.uri.queryParameters['scope'] ?? 'active';
      if (scope == 'history') {
        final ({String from, String to, FakeResponse? refused}) days = _days(o);
        if (days.refused != null) return days.refused!;
        final Json data = fixtures.data('courier.deliveries.history');
        data['deliveries'] = <Json>[
          for (final FakeDelivery d in _ended(me, days.from, days.to))
            <String, Object?>{
              ...jsonCopy(d.json)! as Json,
              'customer': null,
              'dropoff': null,
            },
        ];
        data['next_cursor'] = null;
        return _ok(data);
      }
      return _conditional(o, 'list-${me.id}', () {
        final Json data = fixtures.data('courier.deliveries.active');
        data['deliveries'] = activeFor(me.id);
        data['rev'] = '$_rev';
        return data;
      });
    }
    final RegExpMatch? m = RegExp(r'^deliveries/([^/]+)(/accept|/decline)?$')
        .firstMatch(rest);
    if (m != null) {
      final FakeDelivery? d = deliveries[m.group(1)];
      final bool mine = d != null && d.courierId == me.id;
      final bool wasMine = d != null && d.had.contains(me.id);
      final String? action = m.group(2);
      if (action == null && get) {
        final Json? view = _readBy(d, me.id);
        return view == null
            ? _fixture('courier.delivery.404.not_found')
            : _ok(view);
      }
      if (action == '/accept' && !get) {
        if (!wasMine) return _fixture('courier.delivery.404.not_found');
        if (!mine || d.state == 'canceled') {
          return _fixture('courier.accept.409.not_assigned');
        }
        if (d.state == 'offered') {
          final DateTime? expires = timeOf(d.json['offer_expires_at']);
          if (expires != null && expires.isBefore(_now)) {
            return _fixture('courier.accept.409.offer_expired');
          }
          d.json['state'] = 'accepted';
          d.json['sequence'] = _nextSequence(me.id);
          d.json['offer_expires_at'] = null;
          d.times['accepted_at'] = isoUtc(_now);
          _changed(d);
        }
        return _fixture(
          'courier.accept',
          data: <String, Object?>{'state': d.state, 'version': d.version},
        );
      }
      if (action == '/decline' && !get) {
        final Object? reason = body['reason'];
        if (!_declineReasons.contains(reason)) {
          return _invalid(<String>['reason']);
        }
        if (reason == 'other' && (stringOf(body['note']) ?? '').isEmpty) {
          return _invalid(<String>['note']);
        }
        if (!wasMine) return _fixture('courier.delivery.404.not_found');
        if (!mine) {
          // Pressed again after the answer was lost
          return d.declinedBy.contains(me.id)
              ? _fixture('courier.decline')
              : _fixture('courier.decline.409.not_assigned');
        }
        if (_onTheWay(d)) {
          return _fixture('courier.decline.409.already_picked_up');
        }
        if (d.state != 'offered' && d.state != 'accepted') {
          return _fixture('courier.decline.409.not_assigned');
        }
        if (_setting(me, 'decline_enabled') == false) {
          return _fixture('courier.decline.403.decline_disabled');
        }
        d.declinedBy.add(me.id);
        release(d.uuid);
        return _fixture('courier.decline');
      }
    }
    if (!get && rest == 'sync') return _sync(me, token, body);
    return onUnhandled?.call(o) ?? _notFound;
  }

  FakeResponse _conditional(
    RequestOptions o,
    String scope,
    Json Function() build,
  ) {
    final String etag = '"$scope-$_rev"';
    if (o.headers['If-None-Match'] == etag) {
      notModified++;
      return FakeResponse(304, null, headers: <String, String>{'etag': etag});
    }
    return FakeResponse(
      200,
      _ok(build()).body,
      headers: <String, String>{'etag': etag},
    );
  }

  List<Object?> get _failReasons =>
      (fixtures.data('courier.me')['settings']! as Json)['fail_reasons']!
          as List<Object?>;

  List<Object?> get _declineReasons =>
      (fixtures.data('courier.me')['settings']! as Json)['decline_reasons']!
          as List<Object?>;

  Object? _setting(FakeCourierAccount me, String key) =>
      me.settings.containsKey(key)
      ? me.settings[key]
      : (_meOf(me)['settings']! as Json)[key];

  Json _meOf(FakeCourierAccount me) =>
      fixtures.data(me.fleet ? 'fleet.me' : 'courier.me');

  bool _active(FakeDelivery d) =>
      !const <String>{'delivered', 'released', 'canceled'}.contains(d.state) ||
      (d.state == 'canceled' && d.flags['return_pending'] == true);

  bool _onTheWay(FakeDelivery d) =>
      d.state == 'picked_up' ||
      d.state == 'at_customer' ||
      (d.state == 'failed' && d.times['returned_at'] == null);

  Json? _shiftView(FakeCourierAccount me, _Token token) {
    final Json? s = me.shift;
    if (s == null) return null;
    final Json view = jsonCopy(s)! as Json;
    view['this_device'] = me.shiftDevice == token.deviceUuid;
    return view;
  }

  Json _me(FakeCourierAccount me, _Token token) {
    final Json data = _meOf(me);
    final Json courier = data['courier']! as Json;
    courier['id'] = me.id;
    if (me.fleet) {
      courier['state'] = me.blocked
          ? 'blocked'
          : me.approved
          ? 'approved'
          : 'new';
    } else {
      (courier['store']! as Json)['id'] = me.storeId;
    }
    final Json? shift = _shiftView(me, token);
    data['shift'] = shift != null && shift['state'] == 'open' ? shift : null;
    (data['settings']! as Json).addAll(me.settings);
    data['cash'] = me.cash?.summary(_held(me.id));
    _tracking(data, me, token);
    data['server_time'] = isoUtc(_now);
    data['rev'] = '$_rev';
    return data;
  }

  /// `ingest` and `gps`: the numbers whenever the store tracks, the token only for a shift open on this phone.
  void _tracking(Json data, FakeCourierAccount me, _Token token) {
    if (!me.tracked) return;
    final Json tracking = fixtures.data('courier.shift_start.tracking');
    data['gps'] = tracking['gps'];
    final Json? shift = _shiftView(me, token);
    if (shift == null ||
        shift['state'] != 'open' ||
        shift['this_device'] != true ||
        shift['needs_reassign'] == true) {
      return;
    }
    data['ingest'] = (tracking['ingest']! as Json)
      ..['token'] = 'ingest-${shift['uuid']}-${me.ingestSerial}';
  }

  /// An open shift as `shift/start` makes it (give it to an account to begin with one).
  Json newShift() {
    final Json shift = fixtures.data('courier.shift_start')['shift']! as Json;
    shift['uuid'] =
        '0198c0de-2222-7000-8000-${(++_serial).toString().padLeft(12, '0')}';
    shift['started_at'] = isoUtc(_now);
    return shift;
  }

  FakeResponse _outdated(FakeCourierAccount me, String fixture) {
    final FakeResponse r = _fixture(fixture);
    final Json data = (r.body! as Json)['data']! as Json..remove('courier');
    if (outdatedNamesCourier) {
      data['courier'] = <String, Object?>{
        'id': me.id,
        'store_id': me.fleet ? null : me.storeId,
      };
    }
    return r;
  }

  FakeResponse _shiftStart(FakeCourierAccount me, _Token token, Json body) {
    if (me.outdated) {
      return _outdated(me, 'courier.shift_start.426.app_outdated');
    }
    if (body['notifications_enabled'] == false &&
        _setting(me, 'offer_mode') == 'offer') {
      return _fixture('courier.shift_start.422.notifications_required');
    }
    if (body['location_enabled'] == false &&
        me.tracked &&
        _setting(me, 'tracking_required') == true) {
      return _fixture('courier.shift_start.422.tracking_required');
    }
    final bool open = _openShift(me.id) != null;
    if (open &&
        me.shiftDevice != token.deviceUuid &&
        body['takeover'] != true) {
      return _fixture('courier.shift_start.409.shift_on_other_device');
    }
    if (!open && _openShift(me.otherAccount ?? -1) != null) {
      return _fixture(
        me.fleet
            ? 'fleet.shift_start.409.store_shift_open'
            : 'fleet.courier_shift_start.409.fleet_shift_open',
      );
    }
    if (!open) {
      me.shift = newShift();
    }
    // Back at work: nothing waits for another courier any more
    me.shift!['needs_reassign'] = false;
    me.shiftDevice = token.deviceUuid;
    _rev++;
    final Json data = fixtures.data('courier.shift_start');
    data['shift'] = _shiftView(me, token);
    _tracking(data, me, token);
    return _fixture('courier.shift_start', data: data);
  }

  FakeResponse _shiftEnd(FakeCourierAccount me, _Token token) {
    final Json? shift = me.shift;
    // There never was one
    if (shift == null) return _notFound;
    if (shift['state'] == 'open') {
      final List<FakeDelivery> busy = <FakeDelivery>[
        for (final FakeDelivery d in deliveries.values)
          if (d.courierId == me.id && _onTheWay(d)) d,
      ];
      if (busy.isNotEmpty) {
        final Json data = fixtures.data(
          'courier.shift_end.409.active_deliveries',
        );
        data['deliveries'] = <Json>[
          for (final FakeDelivery d in busy)
            <String, Object?>{
              'uuid': d.uuid,
              'order_code': d.json['order_code'],
              'state': d.state,
            },
        ];
        return _fixture('courier.shift_end.409.active_deliveries', data: data);
      }
      final int balance = me.cash?.balance ?? 0;
      if (balance > 0 && _setting(me, 'end_shift_with_cash') == 'block') {
        final Json data = fixtures.data('courier.shift_end.409.cash_in_hand');
        data['balance'] = amountOf(balance);
        return _fixture('courier.shift_end.409.cash_in_hand', data: data);
      }
      for (final FakeDelivery d in deliveries.values.toList()) {
        if (d.courierId == me.id &&
            (d.state == 'offered' || d.state == 'accepted')) {
          release(d.uuid);
        }
      }
      shift['state'] = 'ended';
      shift['ended_at'] = isoUtc(_now);
      shift['end_reason'] = 'manual';
      _rev++;
    }
    final Json data = fixtures.data('courier.shift_end');
    data['shift'] = _shiftView(me, token);
    // What a block left of the session goes with the shift (`FleetShifts::end`)
    if (me.fleet && me.blocked) revoke(me.id);
    return _fixture('courier.shift_end', data: data);
  }

  // --- sync ------------------------------------------------------------------------------------------------------

  static const int maxOps = 50;
  static const int maxBodyBytes = 64 * 1024;

  static final RegExp _uuid7 = RegExp(
    r'^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
  );
  static final RegExp _time = RegExp(
    r'^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d{3}|\.\d{6})?Z$',
  );

  /// 1970-2100, as `CourierSyncRequest::TIME`.
  static bool _isTime(Object? v) =>
      _time.hasMatch('$v') && timeOf(v)!.year >= 1970 && timeOf(v)!.year < 2100;

  /// 422 in the fixture's shape, naming [fields].
  FakeResponse _invalid(Iterable<String> fields) {
    final FakeResponse r = _fixture('courier.sync.422.validation');
    final Json body = r.body! as Json;
    final Json errors = <String, Object?>{
      for (final String f in fields) f: <String>['$f is not valid.'],
    };
    body['errors'] = errors;
    (body['data']! as Json)['errors'] = errors;
    return r;
  }

  /// nginx's own body: no envelope of the API.
  static const FakeResponse _tooLarge = FakeResponse(413, <String, Object?>{
    'success': false,
    'message': 'payload_too_large',
    'error': 'payload_too_large',
  });

  FakeResponse _sync(FakeCourierAccount me, _Token token, Json body) {
    final List<Json> ops = jsonListOf(body['ops']);
    final int bytes = utf8.encode(jsonEncode(body)).length;
    if (ops.isEmpty || ops.length > maxOps || bytes > maxBodyBytes) {
      if (ops.isNotEmpty) {
        violations.add('sync batch of ${ops.length} ops, $bytes bytes');
      }
      return bytes > maxBodyBytes ? _tooLarge : _invalid(<String>['ops']);
    }
    final List<String> envelope = <String>[
      ...envelopeErrors,
      if (!_isTime(body['sent_at'])) 'sent_at',
      if (body['device_uuid'] is! String) 'device_uuid',
    ];
    if (envelope.isNotEmpty) return _invalid(envelope);
    for (final String unique in <String>['op_id', 'seq']) {
      if (ops.map((Json op) => op[unique]).toSet().length < ops.length) {
        violations.add('the same $unique twice in a batch');
        return _invalid(<String>['ops.0.$unique']);
      }
    }
    final List<String> wrong = <String>[];
    for (final (int i, Json op) in ops.indexed) {
      final Json payload = jsonOf(op['payload']) ?? <String, Object?>{};
      bool longer(String key, int max) =>
          payload[key] is String &&
          (payload[key]! as String).runes.length > max;
      final Map<String, bool> bad = <String, bool>{
        'type': !const <String>{
          'picked_up',
          'arrived',
          'delivered',
          'failed',
          'returned',
        }.contains(op['type']),
        'payload.cash_collected':
            op['type'] == 'delivered' && payload['cash_collected'] is! bool,
        'payload.reason':
            op['type'] == 'failed' && !_failReasons.contains(payload['reason']),
        'payload.note': longer('note', 255),
        'payload.code': longer('code', 8),
        'payload.call_attempts': (intOf(payload['call_attempts']) ?? 0) > 50,
        // A point is both; named is the missing one
        'payload.lat': payload['lat'] == null && payload['lng'] != null,
        'payload.lng': payload['lng'] == null && payload['lat'] != null,
        'op_id': !_uuid7.hasMatch('${op['op_id']}'),
        'occurred_at': !_isTime(op['occurred_at']),
      };
      wrong.addAll(<String>[
        for (final MapEntry<String, bool> e in bad.entries)
          if (e.value) 'ops.$i.${e.key}',
      ]);
    }
    if (wrong.isNotEmpty) return _invalid(wrong);
    final bool shiftOpen = me.shift != null && me.shift!['state'] == 'open';
    if (body['device_uuid'] != token.deviceUuid) {
      return _fixture('courier.sync.403.device_invalid');
    }
    if (shiftOpen && me.shiftDevice != token.deviceUuid) {
      return _fixture('courier.sync.403.device_mismatch');
    }
    // One shift for the whole batch: server now minus the phone's sent_at
    final Duration shift = _now.difference(timeOf(body['sent_at']) ?? _now);
    final Set<String> waiting = <String>{};
    final Map<String, Json> results = <String, Json>{};
    // By delivery and `seq`; the answers in the order the ops came
    final List<Json> sorted = List<Json>.of(ops)
      ..sort((Json a, Json b) {
        final int d = '${a['delivery_uuid']}'.compareTo(
          '${b['delivery_uuid']}',
        );
        return d != 0
            ? d
            : (intOf(a['seq']) ?? 0).compareTo(intOf(b['seq']) ?? 0);
      });
    for (final Json op in sorted) {
      final String opId = op['op_id']! as String;
      final String uuid = op['delivery_uuid']! as String;
      final String type = op['type']! as String;
      final FakeDelivery? d = deliveries[uuid];
      Json result(String status, {String? reason, Json? data}) =>
          <String, Object?>{
            'op_id': opId,
            'status': status,
            'reason': reason,
            'data': data,
            // Read after the op; null when it is not this courier's to read, and with retry
            'delivery':
                d != null &&
                    d.courierId == me.id &&
                    status != 'retry' &&
                    reason != 'not_assigned'
                ? _readBy(d, me.id)
                : null,
          };
      final Json? stored = _ops['${me.storeId}:$opId'];
      if (stored != null && stored['courier'] != me.id) {
        // Another courier's op_id: never their answer
        results[opId] = result('rejected', reason: 'not_assigned');
        continue;
      }
      if (stored != null &&
          (stored['type'] != type || stored['delivery'] != uuid)) {
        // The op_id of another action: neither its answer nor the new action
        results[opId] = result('rejected', reason: 'invalid_state');
        continue;
      }
      // Refused for what only an online op is asked, the courier never heard it and went on: decided once more
      final bool again =
          stored != null &&
          op['offline'] == true &&
          onlineOnly.contains(stored['reason']);
      if (stored != null && !again) {
        // What was stored: an applied op reads duplicate, a rejected one the same reason and data
        results[opId] = result(
          stored['status'] == 'rejected' ? 'rejected' : 'duplicate',
          reason: stored['reason'] as String?,
          data: jsonOf(stored['data']),
        );
        continue;
      }
      if (d != null && d.retries > 0 && !waiting.contains(uuid)) {
        d.retries--;
        waiting.add(uuid);
      }
      if (waiting.contains(uuid)) {
        results[opId] = result('retry');
        continue;
      }
      final DateTime at = (timeOf(op['occurred_at']) ?? _now).add(shift);
      final Json r = _apply(me, d, op, at, result);
      final int seq = intOf(op['seq']) ?? 0;
      for (final FakeAppliedOp earlier in applied) {
        if (!again &&
            earlier.courierId == me.id &&
            earlier.deliveryUuid == uuid &&
            earlier.seq > seq) {
          violations.add('op seq $seq of $uuid taken after seq ${earlier.seq}');
        }
      }
      _ops['${me.storeId}:$opId'] = <String, Object?>{
        'courier': me.id,
        'type': type,
        'delivery': uuid,
        'status': r['status'],
        'reason': r['reason'],
        'data': r['data'],
      };
      applied.add(
        FakeAppliedOp(
          courierId: me.id,
          opId: opId,
          seq: seq,
          type: type,
          deliveryUuid: uuid,
          status: r['status']! as String,
          reason: r['reason'] as String?,
          offline: op['offline'] == true,
          occurredAt: at.isAfter(_now) ? _now : at,
          payload: jsonOf(op['payload']) ?? <String, Object?>{},
          shift: shift,
        ),
      );
      results[opId] = r;
    }
    final Json data = fixtures.data('courier.sync');
    data['results'] = <Json>[for (final Json op in ops) results[op['op_id']]!];
    data['rev'] = '$_rev';
    data['server_time'] = isoUtc(_now);
    return _ok(data);
  }

  /// Refusals an offline op is never given: sent again as one, it is decided once more (7.2).
  static const Set<String> onlineOnly = <String>{
    'confirmation_required',
    'code_invalid',
    'code_locked',
    'cash_limit',
  };

  /// `CourierSync::decide`, in its order: whose it is, cancelled, done already, too old, and then the action. [pressed]:
  /// when, by the phone's clock corrected; what is written is never before the assignment nor after now.
  Json _apply(
    FakeCourierAccount me,
    FakeDelivery? d,
    Json op,
    DateTime pressed,
    Json Function(String status, {String? reason, Json? data}) result,
  ) {
    final String type = op['type']! as String;
    final Json payload = jsonOf(op['payload']) ?? <String, Object?>{};
    final bool offline = op['offline'] == true;
    final ({int courierId, String acceptedAt, DateTime at})? fell = d?.fell;
    if (type == 'picked_up' &&
        offline &&
        d?.state == 'released' &&
        fell?.courierId == me.id &&
        pressed.isBefore(fell!.at)) {
      // `FleetSync::takenBefore`: the food was with them before the order fell, and the store has not sent it out
      d!
        ..courierId = me.id
        ..fell = null
        ..json['state'] = 'accepted'
        ..json['sequence'] = _nextSequence(me.id)
        ..times['assigned_at'] = fell.acceptedAt
        ..times['accepted_at'] = fell.acceptedAt;
    }
    if (d == null || d.courierId != me.id) {
      return result(
        'rejected',
        reason: 'not_assigned',
        // RIZQIM's courier at the counter of an order that went back to its store: late, or taken from them. Pressed
        // without a connection, the food is with them already
        data: me.fleet && type == 'picked_up'
            ? <String, Object?>{
                'message': offline
                    ? "Bu buyurtma endi sizda emas. Ovqat qo'lingizda bo'lsa, restoranga qo'ng'iroq qiling."
                    : 'Bu buyurtma endi sizda emas. Ovqatni olmang.',
              }
            : null,
      );
    }
    if (me.fleet && type == 'picked_up' && !offline && d.unpaid) {
      release(d.uuid);
      return result(
        'rejected',
        reason: 'not_assigned',
        data: <String, Object?>{
          'cause': 'payment_canceled',
          'message': "Buyurtma to'lovi bekor bo'lgan. Olib ketmang.",
        },
      );
    }
    final DateTime assigned = timeOf(d.times['assigned_at']) ?? pressed;
    DateTime at = pressed.isBefore(assigned) ? assigned : pressed;
    if (at.isAfter(_now)) at = _now;
    final String stamp = isoUtc(at);
    final String state = d.state;
    final bool tooOld = _now.difference(pressed) > const Duration(hours: 72);
    if (state == 'canceled') {
      if (type == 'returned') {
        if (d.flags['return_pending'] != true) {
          return d.times['returned_at'] != null
              ? result('duplicate')
              : result('rejected', reason: 'invalid_state');
        }
        if (tooOld) return result('rejected', reason: 'too_old');
        d.flags['return_pending'] = false;
        d.times['returned_at'] = stamp;
        _changed(d);
        return result('applied');
      }
      if (type == 'picked_up' && d.times['picked_up_at'] == null) {
        // Cancelled before the pick-up the phone reports now: the courier has the food, it must come back
        _takeUnchecked(d, me.id);
        d.flags['return_pending'] = true;
        d.times['picked_up_at'] = stamp;
        _changed(d);
      }
      return result('rejected', reason: 'order_canceled');
    }
    final bool handover = d.flags['handover_pending'] == true;
    final bool before = state == 'offered' || state == 'accepted';
    if (switch (type) {
      'picked_up' => !before && !handover,
      'arrived' =>
        state == 'at_customer' || state == 'failed' || state == 'delivered',
      'delivered' => state == 'delivered',
      'failed' => state == 'failed',
      _ => state == 'failed' && d.times['returned_at'] != null,
    }) {
      return result('duplicate');
    }
    if (state == 'delivered') {
      return result('rejected', reason: 'invalid_state');
    }
    if (tooOld) return result('rejected', reason: 'too_old');
    // The next courier went on without confirming the hand-over: the action says it
    void takeOver() {
      if (!handover) return;
      final int? former = d.formerCourierId;
      _takeUnchecked(d, me.id);
      d.flags['handover_pending'] = false;
      d.formerCourierId = null;
      d.times['picked_up_at'] = stamp;
      _emit(former, 'event.delivery_released', <String, Object?>{
        'delivery_uuid': d.uuid,
        'state': d.state,
        'version': d.version + 1,
      });
    }

    int waitLeft(DateTime? since, String setting, int usual) {
      if (since == null) return 0;
      final int waited = pressed.difference(since).inSeconds;
      return max(0, (intOf(_setting(me, setting)) ?? usual) - waited);
    }

    switch (type) {
      case 'picked_up':
        if (!handover && pickupRequiresReady && !d.ready) {
          return result('rejected', reason: 'not_ready');
        }
        final int due = _due(d, me.id);
        if (due > 0 && !offline) {
          return result(
            'rejected',
            reason: 'cash_limit',
            data: <String, Object?>{'due': amountOf(due)},
          );
        }
        if (handover) {
          takeOver();
          _changed(d);
          return result('applied');
        }
        _takeUnchecked(d, me.id);
        if (state == 'offered') d.json['sequence'] = _nextSequence(me.id);
        d.json['state'] = 'picked_up';
        d.json['offer_expires_at'] = null;
        d.times['accepted_at'] ??= stamp;
        d.times['picked_up_at'] = stamp;
        _changed(d);
        return result('applied');
      case 'arrived':
        if (state != 'picked_up') {
          return result('rejected', reason: 'invalid_state');
        }
        takeOver();
        d.json['state'] = 'at_customer';
        d.times['arrived_at'] = stamp;
        d.arrivedAt = pressed;
        if (payload['far'] == true) d.flags['far_from_dropoff'] = true;
        _changed(d);
        return result('applied');
      case 'delivered':
        // The cash first: a press without it spends no attempt of the code. Nothing to take, nothing to confirm
        // (DeliveryWriter::cashToCollect): an order paid in cash at the store is paid
        final Json payment = d.json['payment']! as Json;
        if (payment['method'] == 'cash' &&
            payment['paid'] != true &&
            payload['cash_collected'] != true) {
          return result('rejected', reason: 'cash_required');
        }
        var disputed = false;
        if (d.json['confirmation'] == 'code') {
          final String code = '${payload['code'] ?? ''}'.trim();
          String? refusal;
          if (d.codeAttemptsLeft <= 0) {
            refusal = 'code_locked';
          } else if (code.isEmpty) {
            refusal = 'confirmation_required';
          } else if (code != d.code) {
            d.codeAttemptsLeft--;
            d.json['code_attempts_left'] = d.codeAttemptsLeft;
            d.json['version'] = d.version + 1;
            _rev++;
            refusal = d.codeAttemptsLeft <= 0 ? 'code_locked' : 'code_invalid';
          }
          if (refusal != null && !offline) {
            return result(
              'rejected',
              reason: refusal,
              data: refusal == 'code_invalid'
                  ? <String, Object?>{'attempts_left': d.codeAttemptsLeft}
                  : null,
            );
          }
          // Offline the food is with the customer already: marked for the staff, never refused
          disputed = refusal != null;
        }
        takeOver();
        // The pick-up may have been skipped: the food has left either way
        _takeUnchecked(d, me.id);
        _bookDelivered(d, me.id);
        d.json['state'] = 'delivered';
        d.json['offer_expires_at'] = null;
        d.json['fail'] = null;
        d.times['accepted_at'] ??= stamp;
        d.times['picked_up_at'] ??= stamp;
        d.times['completed_at'] = stamp;
        if (disputed) d.flags['disputed'] = true;
        _end(d);
        _changed(d);
        _settle(me.id);
        return result('applied');
      case 'failed':
        // Nobody to wait for at a wrong address, at the door or before it
        final bool wait = payload['reason'] != 'wrong_address';
        if (state != 'at_customer' && (state != 'picked_up' || wait)) {
          return result('rejected', reason: 'invalid_state');
        }
        final int left = wait ? waitLeft(d.arrivedAt, 'fail_wait_s', 600) : 0;
        if (left > 0) {
          return result(
            'rejected',
            reason: 'wait_required',
            data: <String, Object?>{'wait_s': left},
          );
        }
        takeOver();
        d.json['state'] = 'failed';
        d.failedAt = pressed;
        d.json['fail'] = <String, Object?>{
          'reason': payload['reason'],
          'note': payload['note'],
          'failed_at': stamp,
          'can_return_at': isoUtc(
            at.add(
              Duration(
                seconds: intOf(_setting(me, 'fail_return_after_s')) ?? 1200,
              ),
            ),
          ),
        };
        _changed(d);
        return result('applied');
      default:
        if (state != 'failed') {
          return result('rejected', reason: 'invalid_state');
        }
        final int left = waitLeft(d.failedAt, 'fail_return_after_s', 1200);
        if (left > 0) {
          return result(
            'rejected',
            reason: 'wait_required',
            data: <String, Object?>{'wait_s': left},
          );
        }
        d.times['returned_at'] = stamp;
        _changed(d);
        _settle(me.id);
        return result('applied');
    }
  }
}

/// Dio adapter over [FakeCourierServer].
class FakeCourierAdapter implements HttpClientAdapter {
  FakeCourierAdapter(this.server);

  final FakeCourierServer server;

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    final FakeResponse r = await server.handle(options);
    final Object? body = r.body;
    return ResponseBody.fromString(
      r.status == 304 || body == null
          ? ''
          : body is String
          ? body
          : jsonEncode(body),
      r.status,
      headers: <String, List<String>>{
        Headers.contentTypeHeader: <String>[
          body is String ? 'text/html' : Headers.jsonContentType,
        ],
        for (final MapEntry<String, String> h in r.headers.entries)
          h.key.toLowerCase(): <String>[h.value],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}
