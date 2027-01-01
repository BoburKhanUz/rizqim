import 'dart:async';
import 'dart:convert';
import 'dart:io' show HttpDate;
import 'dart:math' show max;
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart'
    show MemoryKeyValueStore, RizqimClient, SecureKeyValueStore;
import 'package:rizqim_core/rizqim_core.dart' show OrderStatus, OrderType;

import '../live/partner_live.dart';
import '../models/branch.dart' show BranchHours;
import '../models/enums.dart';
import '../models/json.dart';
import '../models/stop_list.dart' show StopSubject;
import '../partner_data.dart';
import 'fake_day_story.dart';
import 'fake_partner_live.dart';
import 'fake_sms_settings.dart';
import 'fake_stock_photos.dart';
import 'fake_today.dart';
import 'partner_fixtures.dart';

part 'fake_partner_branches.dart';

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
  /// The request never reaches the server.
  noAnswer,

  /// The server does the work, the answer is lost.
  lostAnswer,

  /// The request waits for [FakeFault.gate] before the server sees it.
  slow,

  /// The server answers at once, the answer arrives only after [FakeFault.gate]: old news by then.
  stale,

  /// The server answers [FakeFault.status] (a fixture's body when [FakeFault.fixture] is given) and does nothing.
  status,

  /// Something in between answers with a page of its own (a Wi-Fi sign-in page).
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

  /// Part of the request path (`/staff/alerts`).
  final Pattern path;
  final String? method;
  final FaultKind kind;
  final int status;
  final String? fixture;

  /// How many requests it hits; `-1`: every one until removed.
  int times;
  final Completer<void>? gate;
  final Map<String, String> headers;
}

class FakeStore {
  FakeStore(this.id, this.name);
  final int id;
  String name;

  /// The `partner_app` flag.
  bool appOn = true;
  bool courierApp = false;

  /// The `stock_photo` flag.
  bool stockPhoto = false;

  /// The `self_delivery` flag: whoever sends off a ready order without a courier carries it.
  bool selfDelivery = false;

  /// With [courierApp]: how much cash (tiyin) a courier may owe before they pay in.
  int courierCashLimit = 0;
}

class FakeBranch {
  FakeBranch(this.id, this.storeId, this.name, this.status);
  final int id;
  final int storeId;
  String name;
  String status;
  bool isActive = true;

  /// `HH:MM`; both `null`: round the clock.
  String? open = '09:00';
  String? close = '23:00';
  DateTime? pausedUntil;
}

class FakeStaff {
  FakeStaff({
    required this.id,
    required this.name,
    required this.phone,
    required this.role,
    required this.storeId,
    this.branchId,
    required this.permissions,
  });

  final int id;
  String name;
  final String phone;

  /// `owner`, `manager`, `cashier`, `courier`, ...
  String role;
  final int storeId;
  int? branchId;
  Set<String> permissions;
  DateTime? awayUntil;

  /// By branch (`null`: every branch), as the person changed them.
  final Map<int?, String> modes = <int?, String>{};
  final List<DateTime> tests = <DateTime>[];

  bool inBranch(int? branch) => branchId == null || branchId == branch;
}

class FakeDevice {
  FakeDevice(this.uuid, this.userId, this.createdAt) : lastSeenAt = createdAt;
  final String uuid;
  final int userId;
  final DateTime createdAt;
  DateTime lastSeenAt;
  String name = '';
  String? appVersion;
  String? pushToken;

  /// "Eshitdim" was pressed on it.
  DateTime? readyAt;

  /// The app said that the alarm's channel is off.
  bool blocked = false;
  bool revoked = false;

  bool get rings => pushToken != null && readyAt != null && !blocked;
}

/// An order as the server keeps it.
class FakeOrder {
  FakeOrder({
    required this.id,
    required this.uuid,
    required this.shortCode,
    required this.storeId,
    required this.branchId,
    required this.status,
    required this.type,
    required this.channel,
    required this.paymentMethod,
    required this.paymentStatus,
    required this.total,
    required this.refund,
    required this.createdAt,
  }) : updatedAt = createdAt;

  final int id;
  final String uuid;
  final String shortCode;
  final int storeId;
  final int? branchId;
  OrderStatus status;
  final OrderType type;
  final String channel;
  final String paymentMethod;
  String paymentStatus;
  final String total;

  /// Where the money goes back when it is cancelled.
  final RefundRoute refund;
  final DateTime createdAt;
  DateTime updatedAt;
  FakeStaff? courier;

  /// Whose turn it is to bring it, as the server sends it; `null`: a store without RIZQIM's couriers.
  Json? fleet;

  /// Part of [total]; the lines cost the rest.
  String packaging = '0.00';

  /// A pickup for later; the kitchen starts half an hour before.
  DateTime? pickupAt;
  String? cancelReason;
  String? cancelNote;
  String customerName = 'Malika Karimova';
  String customerPhone = '+998901112233';
  final List<({OrderStatus? from, OrderStatus to, DateTime at, int? by})>
  history = <({OrderStatus? from, OrderStatus to, DateTime at, int? by})>[];

  /// `till_unpaid`: a cash pickup the store's open till has not taken the money of.
  bool tillUnpaid = false;

  /// `till_refund_due`: what the store's till still gives back of the money it took; `null`: an older server.
  String? tillRefundDue;

  /// `delivery.distance_km`: only where the store prices by the kilometre.
  num? distanceKm;

  bool get paid => paymentStatus == 'paid';
  bool get awaitsPayment =>
      status == OrderStatus.newOrder &&
      !paid &&
      paymentMethod != 'cash' &&
      paymentMethod != 'keshbek';
  bool get finished => switch (status) {
    OrderStatus.delivered ||
    OrderStatus.canceled ||
    OrderStatus.rejected ||
    OrderStatus.refunded => true,
    _ => false,
  };

  DateTime? at(OrderStatus s) {
    for (final ({OrderStatus? from, OrderStatus to, DateTime at, int? by}) h
        in history.reversed) {
      if (h.to == s) return h.at;
    }
    return null;
  }
}

class FakeAlert {
  FakeAlert({
    required this.id,
    required this.order,
    required this.kind,
    required this.startedAt,
    required this.phoneRingAt,
    required this.ringUntil,
    this.version = 1,
  });

  final int id;
  final FakeOrder order;
  final AlertKind kind;
  AlertState state = AlertState.ringing;
  final DateTime startedAt;
  final DateTime phoneRingAt;
  final DateTime ringUntil;
  int tier = 0;
  int version;
  DateTime? ackedAt;
  int? ackedBy;
  String? via;
  String? reason;

  /// The phones where the person muted it.
  final Set<String> mutedOn = <String>{};
}

class _Token {
  _Token(this.staffId, this.deviceUuid, this.expiresAt);
  final int staffId;
  final String deviceUuid;
  DateTime expiresAt;

  /// A request came with it: the pair it belongs to has arrived.
  bool used = false;
}

/// A refresh token: spent once; again only while the pair it gave has evidently not arrived
/// ([FakePartnerServer.refreshRepeat]).
class _RefreshToken {
  _RefreshToken(
    this.staffId,
    this.deviceUuid,
    this.family,
    this.access,
    this.expiresAt,
  );
  final int staffId;
  final String deviceUuid;
  final int family;

  /// The access token issued with it.
  final String access;
  final DateTime expiresAt;
  DateTime? spentAt;
  String? successor;
  int repeats = 0;
  bool revoked = false;
}

/// The server of the partner app in memory, at the level of HTTP: the app's own client, token handling and models run
/// against it. It answers in the shapes of the contract fixtures by the rules of docs/PHASE8_PLAN.md;
/// `partner/mobile/tool/server-check.sh` runs the same scenarios here and on Laravel and compares the answers.
///
/// It starts with store 7 "Lifecycle Burger", branch 12 "Chilonzor", the owner Vali (30) and the managers Ali (31) and
/// Nodira (32), and no order. It reads the fixtures from the repository: for tests only.
class FakePartnerServer {
  FakePartnerServer({
    DateTime? now,
    PartnerFixtures? fixtures,
    bool empty = false,
  }) : fixtures = fixtures ?? PartnerFixtures(),
       _now = (now ?? DateTime.utc(2027, 1, 15, 8)).toUtc() {
    _start = _now;
    if (empty) return;
    addStore(id: 7, name: 'Lifecycle Burger');
    addBranch(id: 12, storeId: 7, name: 'Chilonzor');
    addStaff(id: 30, name: 'Vali', role: 'owner', storeId: 7);
    addStaff(id: 31, name: 'Ali', storeId: 7, branchId: 12);
    addStaff(id: 32, name: 'Nodira', storeId: 7, branchId: 12);
  }

  static const String baseUrl = 'http://partner.fake/api';

  /// The code of every SMS.
  static const String smsCode = '111111';
  String get code => smsCode;

  static const Duration accessTtl = Duration(minutes: 15);
  static const Duration refreshTtl = Duration(days: 30);

  /// A phone whose refresh got no answer may show the spent token again for so long, so many times, as long as neither
  /// token of the pair it was given has been used (`auth.tokens.refresh_repeat_days`, `refresh_repeat_max`).
  static const Duration refreshRepeat = Duration(days: 3);
  static const int refreshRepeats = 10;

  final PartnerFixtures fixtures;
  DateTime _now;
  late final DateTime _start;
  int _serial = 0;
  int _rev = 48213377;

  final Map<int, FakeStore> stores = <int, FakeStore>{};
  final Map<int, FakeBranch> branches = <int, FakeBranch>{};
  final Map<int, FakeStaff> staff = <int, FakeStaff>{};
  final Map<String, FakeDevice> devices = <String, FakeDevice>{};
  final Map<String, FakeOrder> orders = <String, FakeOrder>{};
  final Map<int, FakeAlert> alerts = <int, FakeAlert>{};
  final Map<int, FakeDish> dishes = <int, FakeDish>{};

  /// The stop-lists of all branches.
  final Map<int, FakeStop> stops = <int, FakeStop>{};

  /// So long after its time the server ends a pause: its command runs once a minute.
  Duration pausesEndAfter = Duration.zero;
  final Map<String, _Token> _tokens = <String, _Token>{};
  final Map<String, _RefreshToken> _refreshTokens = <String, _RefreshToken>{};
  final Map<String, DateTime> _codeSent = <String, DateTime>{};
  final Map<String, ({Set<int> users, DateTime until})> _tickets =
      <String, ({Set<int> users, DateTime until})>{};
  final List<FakePartnerLive> _lives = <FakePartnerLive>[];

  /// Every request that reached the line, also those a fault then failed.
  final List<RequestOptions> requests = <RequestOptions>[];
  int notModified = 0;

  /// The list of alarms says `ring`. Off: a server from before the field.
  bool tellsRing = true;

  /// No request gets through.
  bool offline = false;
  final List<FakeFault> faults = <FakeFault>[];

  /// How far the clock of the phones made by [data] is ahead of the server's.
  Duration phoneAhead = Duration.zero;

  /// `GET /partner/today`.
  late final FakeToday today = FakeToday(this);

  /// `GET /owner/reports/day-story`.
  late final FakeDayStory dayStory = FakeDayStory(this);

  /// `/partner/alert-settings*`.
  late final FakeSmsSettings smsSettings = FakeSmsSettings(this);

  /// `/owner/stock/imports*`, the receipts, and `/features`.
  late final FakeStockPhotos stockPhotos = FakeStockPhotos(this);

  /// `app` of the bootstrap.
  int? minBuild;
  int? latestBuild;
  String? updateUrl;

  /// Answers a request in the server's place (a newer server); `null`: the fake answers.
  FakeResponse? Function(RequestOptions options)? override;

  /// The requests to a path with this in it.
  List<RequestOptions> requestsTo(
    String path, {
    String? method,
  }) => <RequestOptions>[
    for (final RequestOptions o in requests)
      if (o.uri.path.contains(path) && (method == null || o.method == method))
        o,
  ];

  // --- the phone ---------------------------------------------------------------------------------------------------

  Dio dio() => Dio()..httpClientAdapter = FakePartnerAdapter(this);

  /// The data layer of one phone against this server. No timer reads: `data.refresh()`, or [timers] for a test with a
  /// fake time of its own.
  PartnerData data({
    SecureKeyValueStore? store,
    PartnerLive? live,
    bool timers = false,
    String appVersion = '1.0.0+15',
    String deviceName = 'Test phone',
    HttpClientAdapter? line,
  }) => PartnerData.connect(
    baseUrl: baseUrl,
    store: store ?? MemoryKeyValueStore(),
    appVersion: appVersion,
    deviceName: deviceName,
    dio: line == null ? dio() : (Dio()..httpClientAdapter = line),
    live: (RizqimClient _) => live ?? this.live(),
    timers: timers,
    phoneClock: () => _now.add(phoneAhead),
    elapsed: () => _now.difference(_start),
  );

  /// Signs [staffId] in on the phone as the app does it (a code, the choice of the account when there are several),
  /// then reads once.
  Future<void> signIn(
    PartnerData data, {
    int staffId = 31,
    String? pushToken,
  }) async {
    final FakeStaff person = staff[staffId]!;
    _codeSent.remove(person.phone);
    await data.session.sendCode(person.phone);
    if (_accountsOf(person.phone).length == 1) {
      await data.session.verify(
        phone: person.phone,
        code: code,
        pushToken: pushToken,
      );
    } else {
      final String ticket = _issueTicket(_accountsOf(person.phone));
      await data.session.chooseAccountWith(
        ticket,
        userId: staffId,
        pushToken: pushToken,
      );
    }
    await data.refresh();
  }

  /// A live channel fed by this server.
  FakePartnerLive live() {
    final FakePartnerLive l = FakePartnerLive();
    _lives.add(l);
    return l;
  }

  // --- time --------------------------------------------------------------------------------------------------------

  DateTime get now => _now;

  /// Time goes by: alarms start to ring, climb and run out.
  void advance(Duration d) {
    _now = _now.add(d);
    _tick();
  }

  void _tick() {
    _endTimedOnBranches();
    for (final FakeAlert a in alerts.values.toList()) {
      if (a.state != AlertState.ringing) continue;
      if (!_now.isBefore(a.ringUntil)) {
        _close(a, AlertState.expired);
        continue;
      }
      if (a.tier == 0 && !_now.isBefore(a.phoneRingAt)) {
        a
          // Nobody's phone is ready: the owner is told at once
          ..tier = _readyFor(a.order) ? 1 : 2
          ..version += 1;
        _changed(a.order);
        _emitAlert('event.alert_opened', a);
      }
      if (a.tier == 1 &&
          !_now.isBefore(a.startedAt.add(const Duration(seconds: 90)))) {
        a
          ..tier = 2
          ..version += 1;
        _changed(a.order);
      }
    }
  }

  // --- the store's side ----------------------------------------------------------------------------------------------

  static const Set<String> managerPermissions = <String>{
    'orders.view',
    'orders.manage',
    'orders.cancel',
    'orders.assign_courier',
    'kitchen.manage',
    'stoplist.manage',
    'branches.manage',
    'reports.view',
    'stock.manage',
  };

  FakeStore addStore({int? id, String name = 'Osh Markazi'}) {
    final FakeStore s = FakeStore(id ?? 100 + ++_serial, name);
    return stores[s.id] = s;
  }

  FakeBranch addBranch({
    int? id,
    int storeId = 7,
    String name = 'Yunusobod',
    String status = 'active',
  }) {
    final FakeBranch b = FakeBranch(
      id ?? 100 + ++_serial,
      storeId,
      name,
      status,
    );
    return branches[b.id] = b;
  }

  /// [phone]: of its own unless given; the same number on two accounts is one person in two stores.
  FakeStaff addStaff({
    int? id,
    String name = 'Ali',
    String role = 'manager',
    int storeId = 7,
    int? branchId,
    String? phone,
    Set<String>? permissions,
  }) {
    final int n = id ?? 100 + ++_serial;
    final FakeStaff s = FakeStaff(
      id: n,
      name: name,
      phone: phone ?? '+99890${(1000000 + n)}',
      role: role,
      storeId: storeId,
      branchId: branchId,
      permissions:
          permissions ??
          switch (role) {
            'owner' => const <String>{
              ...managerPermissions, 'settings.manage', 'costs.view', //
            },
            'manager' => managerPermissions,
            // A till takes orders too, but the app is not for it
            'cashier' => const <String>{'orders.view', 'orders.manage'},
            _ => const <String>{},
          },
    );
    return staff[n] = s;
  }

  /// A customer's order; its alarm opens as on the server: a new one waits for a decision, one paid online was accepted
  /// by the system and wants to be seen.
  FakeOrder addOrder({
    int storeId = 7,
    int? branchId = 12,
    OrderStatus? status,
    OrderType type = OrderType.delivery,
    String paymentMethod = 'cash',
    bool? paid,
    String total = '85000.00',
    RefundRoute? refund,
    String channel = 'telegram',
    bool tillFirst = false,
  }) {
    final int n = ++_serial;
    final bool online = !const <String>{
      'cash',
      'keshbek',
    }.contains(paymentMethod);
    final bool isPaid = paid ?? paymentMethod != 'cash';
    final OrderStatus first =
        status ??
        (online && isPaid ? OrderStatus.accepted : OrderStatus.newOrder);
    final FakeOrder o = FakeOrder(
      id: n,
      uuid: '5f0c7a52-8d1b-4a53-9a55-${n.toString().padLeft(12, '0')}',
      shortCode: 'ORD-${n.toString().padLeft(6, '0')}',
      storeId: storeId,
      branchId: branchId,
      status: first,
      type: type,
      channel: channel,
      paymentMethod: paymentMethod,
      paymentStatus: isPaid ? 'paid' : 'pending',
      total: total,
      refund:
          refund ??
          switch (paymentMethod) {
            'cash' => RefundRoute.none,
            'keshbek' => RefundRoute.balance,
            'paylov' => RefundRoute.providerAuto,
            _ => RefundRoute.manual,
          },
      createdAt: _now,
    );
    o.history.add((from: null, to: OrderStatus.newOrder, at: _now, by: null));
    if (first != OrderStatus.newOrder) {
      o.history.add((
        from: OrderStatus.newOrder,
        to: first,
        at: _now,
        by: null,
      ));
    }
    orders[o.uuid] = o;
    _changed(o);
    // Told to nobody until it is paid
    if (o.awaitsPayment) return o;
    _emitOrder('order.created', o);
    if (o.channel.startsWith('pos_')) return o;
    if (first == OrderStatus.newOrder) {
      _open(o, AlertKind.accept, tillFirst: tillFirst);
    } else if (first == OrderStatus.accepted && online && isPaid) {
      _open(o, AlertKind.seen);
    }
    return o;
  }

  void _open(FakeOrder o, AlertKind kind, {bool tillFirst = false}) {
    if (!stores[o.storeId]!.appOn) return;
    final FakeAlert a = FakeAlert(
      id: 5000 + ++_serial,
      order: o,
      kind: kind,
      startedAt: _now,
      phoneRingAt: tillFirst ? _now.add(const Duration(seconds: 15)) : _now,
      ringUntil: _now.add(const Duration(minutes: 10)),
    );
    alerts[a.id] = a;
    _changed(o);
    _emitAlert('event.alert_opened', a);
    _tick();
  }

  /// The order's alarm.
  FakeAlert? alertOf(String orderUuid) {
    for (final FakeAlert a in alerts.values) {
      if (a.order.uuid == orderUuid) return a;
    }
    return null;
  }

  /// Another member of the staff (or, without one, the system) moves the order.
  void move(String uuid, OrderStatus to, {int? by, String? reason}) =>
      _move(orders[uuid]!, to, by: by, reason: reason);

  void acceptBy(String uuid, int staffId) =>
      move(uuid, OrderStatus.accepted, by: staffId);

  void _move(
    FakeOrder o,
    OrderStatus to, {
    int? by,
    String? reason,
    String? note,
    String via = 'panel',
  }) {
    final OrderStatus from = o.status;
    o
      ..status = to
      ..updatedAt = _now
      ..history.add((from: from, to: to, at: _now, by: by));
    if (to.isCancellation) {
      o
        ..cancelReason = reason ?? 'other'
        ..cancelNote = note;
      if (o.paid && o.refund == RefundRoute.balance) {
        o.paymentStatus = 'refunded';
      }
    }
    _changed(o);
    _emitOrder('order.status_changed', o);
    final FakeAlert? a = alertOf(o.uuid);
    if (a == null) return;
    if (to == OrderStatus.canceled && by == null) {
      if (a.state == AlertState.ringing) _close(a, AlertState.voided);
      return;
    }
    _answer(
      a,
      by: by,
      via: by == null ? 'system' : via,
      reason: switch (to) {
        OrderStatus.rejected => 'rejected',
        OrderStatus.canceled => 'canceled',
        _ => a.kind == AlertKind.accept ? 'accepted' : 'seen',
      },
    );
  }

  void _answer(FakeAlert a, {int? by, String? via, String? reason}) {
    final bool late = a.state == AlertState.expired && a.ackedAt == null;
    if (a.state != AlertState.ringing && !late) return;
    a
      ..ackedAt = _now
      ..ackedBy = by
      ..via = via
      ..reason = reason;
    if (late) {
      a.version += 1;
      return;
    }
    _close(a, AlertState.acked);
  }

  void _close(FakeAlert a, AlertState state) {
    a
      ..state = state
      ..version += 1;
    _changed(a.order);
    _emitAlert('event.alert_closed', a);
  }

  /// Something changed that this fake does not model: a new ETag.
  void markChanged() => _rev++;
  void _changed(FakeOrder _) => _rev++;

  // --- live --------------------------------------------------------------------------------------------------------

  void _emitAlert(String fixture, FakeAlert a) => _emit(
    stringOf(fixtures.fixture(fixture)['event'])!,
    a.order,
    <String, Object?>{
      'alert_id': a.id,
      'order_uuid': a.order.uuid,
      'state': a.state.code,
      'version': a.version,
    },
  );

  void _emitOrder(String name, FakeOrder o) => _emit(name, o, <String, Object?>{
    'uuid': o.uuid,
    'status': o.status.wire,
    'store_id': o.storeId,
    'branch_id': o.branchId,
  });

  void _emit(String name, FakeOrder o, Json data) {
    for (final FakePartnerLive l in _lives) {
      if (l.channel == 'private-store.${o.storeId}' ||
          l.channel == 'private-branch.${o.branchId}') {
        l.push(
          PartnerLiveEvent(name, <String, Object?>{
            ...data,
            'rev': <String, Object?>{
              'store.${o.storeId}': '$_rev',
              if (o.branchId != null) 'branch.${o.branchId}': '$_rev',
            },
          }),
        );
      }
    }
  }

  /// `realtime.heartbeat` on every open channel: with the current `rev` an app that missed an event notices.
  void heartbeat() {
    for (final FakePartnerLive l in _lives) {
      final String? key = l.channel?.replaceFirst('private-', '');
      if (key == null) continue;
      l.heartbeat(
        PartnerLiveEvent('realtime.heartbeat', <String, Object?>{
          'rev': <String, Object?>{key: '$_rev'},
        }),
      );
    }
  }

  // --- faults ------------------------------------------------------------------------------------------------------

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

  /// The access tokens stop working (the app refreshes on the next 401).
  void expireAccess([int? staffId]) {
    for (final _Token t in _tokens.values) {
      if (staffId == null || t.staffId == staffId) t.expiresAt = _now;
    }
  }

  /// The person's sessions are over: 401 everywhere, also for the refresh.
  void revoke(int staffId) {
    expireAccess(staffId);
    for (final _RefreshToken t in _refreshTokens.values) {
      if (t.staffId == staffId) t.revoked = true;
    }
  }

  /// The time in which a spent refresh token still counts as a lost answer is over ([refreshRepeat]).
  void passRefreshRepeat(int staffId) {
    for (final _RefreshToken t in _refreshTokens.values) {
      if (t.staffId == staffId) {
        t.spentAt = t.spentAt?.subtract(refreshRepeat * 2);
      }
    }
  }

  // --- HTTP --------------------------------------------------------------------------------------------------------

  FakeResponse _fixture(String name) =>
      FakeResponse(fixtures.status(name), fixtures.response(name));

  FakeResponse _ok(Object? data, {String message = 'OK'}) => FakeResponse(
    200,
    <String, Object?>{'success': true, 'message': message, 'data': data},
  );

  FakeResponse _refuse(
    int status,
    String message, {
    String? reason,
    Json data = const <String, Object?>{},
    Map<String, String> headers = const <String, String>{},
  }) => FakeResponse(status, <String, Object?>{
    'success': false,
    'message': message,
    // Laravel's empty array
    'data': reason == null && data.isEmpty
        ? const <Object?>[]
        : <String, Object?>{'reason': ?reason, ...data},
  }, headers: headers);

  FakeResponse _invalid(String field, String message) =>
      FakeResponse(422, <String, Object?>{
        'success': false,
        'message': message,
        'errors': <String, Object?>{
          field: <String>[message],
        },
        'data': <String, Object?>{
          'reason': 'validation',
          'errors': <String, Object?>{
            field: <String>[message],
          },
        },
      });

  FakeResponse get _forbidden => _refuse(403, 'Ruxsat etilmagan');

  /// Answers one request; throws [DioException] for one that gets no answer.
  Future<FakeResponse> handle(RequestOptions o) async {
    requests.add(o);
    final String path = o.uri.path;
    FakeFault? hit;
    for (final FakeFault f in faults) {
      if (f.times != 0 &&
          path.contains(f.path) &&
          (f.method == null || f.method == o.method)) {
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
    if (hit?.kind == FaultKind.html) {
      return FakeResponse(hit!.status, '<html><body>Wi-Fi</body></html>');
    }
    if (hit?.kind == FaultKind.status) {
      final FakeResponse base = hit!.fixture != null
          ? _fixture(hit.fixture!)
          : _refuse(hit.status, 'fault ${hit.status}');
      return FakeResponse(base.status, base.body, headers: hit.headers);
    }
    final FakeResponse response =
        override?.call(o) ?? _route(o, await _filesOf(o.data));
    if (hit?.kind == FaultKind.stale) await hit?.gate?.future;
    if (hit?.kind == FaultKind.lostAnswer) {
      throw DioException.receiveTimeout(
        timeout: const Duration(seconds: 30),
        requestOptions: o,
      );
    }
    return response;
  }

  static String? _bearer(RequestOptions o) =>
      (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', '');

  /// The files of a multipart request, by field.
  static Future<List<(String, Uint8List)>> _filesOf(Object? data) async =>
      <(String, Uint8List)>[
        if (data is FormData)
          for (final MapEntry<String, MultipartFile> f in data.files)
            (
              f.key,
              Uint8List.fromList(<int>[
                await for (final List<int> part in f.value.clone().finalize())
                  ...part,
              ]),
            ),
      ];

  FakeResponse _route(RequestOptions o, List<(String, Uint8List)> files) {
    final String path = o.uri.path.replaceFirst(RegExp(r'^.*/api/v1'), '');
    final Object? data = o.data;
    final Json body = data is FormData
        ? Map<String, Object?>.fromEntries(data.fields)
        : jsonOf(data) ?? <String, Object?>{};
    final String route = '${o.method} $path';
    switch (route) {
      case 'POST /auth/phone/send-code':
        return _sendCode(body);
      case 'POST /auth/phone/verify':
        return _verify(body);
      case 'POST /auth/phone/select-account':
        return _select(body);
      case 'POST /auth/refresh':
        return _refresh(body);
      case 'GET /realtime':
        return _ok(<String, Object?>{
          'status': 'off',
          'live': false,
          'heartbeat_seconds': 30,
          'silence_seconds': 90,
          'poll_seconds': <String, Object?>{'live': 60, 'fallback': 15},
          'reverb': null,
        });
    }
    final _Token? token = _tokens[_bearer(o)];
    final FakeStaff? me = staff[token?.staffId];
    if (token == null || me == null || !token.expiresAt.isAfter(_now)) {
      return _fixture('error.401.unauthenticated');
    }
    token.used = true;
    final FakeDevice phone = devices[token.deviceUuid]!..lastSeenAt = _now;
    if (route == 'POST /auth/logout') return _logout(o, token);
    if (path == '/devices' || path.startsWith('/devices/')) {
      return _devices(o, me, phone, path, body);
    }
    if (path.startsWith('/partner/')) {
      return !stores[me.storeId]!.appOn
          ? _fixture('error.403.partner_app_off')
          : today.answer(o, me, path) ??
                smsSettings.answer(o, me, path, body) ??
                _refuse(404, 'Topilmadi.');
    }
    if (path.startsWith('/staff/alerts') ||
        path == '/staff/app/bootstrap' ||
        path.startsWith('/me/order-alert') ||
        path.endsWith('/cancel-preview')) {
      if (!stores[me.storeId]!.appOn) {
        return _fixture('error.403.partner_app_off');
      }
      return _partner(o, me, phone, path, body);
    }
    return stockPhotos.answer(o, me, path, body, files) ??
        dayStory.answer(o, me, path) ??
        _branchRoute(o, me, path, body) ??
        _orders(o, me, path, body);
  }

  // --- the sign-in ---------------------------------------------------------------------------------------------------

  List<FakeStaff> _accountsOf(String phone) => <FakeStaff>[
    for (final FakeStaff s in staff.values)
      if (s.phone == phone) s,
  ];

  FakeResponse _sendCode(Json body) {
    final String phone = stringOf(body['phone']) ?? '';
    final DateTime? last = _codeSent[phone];
    final int left = last == null ? 0 : 60 - _now.difference(last).inSeconds;
    if (left > 0) {
      return FakeResponse(
        429,
        <String, Object?>{
          'success': false,
          'message':
              "Juda ko'p urinish. Iltimos, 1 daqiqadan so'ng qayta "
              "urinib ko'ring.",
          'data': const <Object?>[],
        },
        headers: <String, String>{'retry-after': '$left'},
      );
    }
    _codeSent[phone] = _now;
    return _ok(<String, Object?>{
      'code': null,
    }, message: 'Tasdiqlash kodi yuborildi.');
  }

  /// The minute between two codes is over.
  void passCodeMinute(String phone) => _codeSent.remove(phone);

  String _issueTicket(List<FakeStaff> accounts) {
    final String ticket = 'ticket-${++_serial}';
    _tickets[ticket] = (
      users: <int>{for (final FakeStaff s in accounts) s.id},
      until: _now.add(const Duration(minutes: 5)),
    );
    return ticket;
  }

  FakeResponse _verify(Json body) {
    final String phone = stringOf(body['phone']) ?? '';
    if (body['code'] != smsCode || !_codeSent.containsKey(phone)) {
      return _refuse(422, "Kod noto'g'ri yoki muddati tugagan.");
    }
    _codeSent.remove(phone); // used
    final List<FakeStaff> accounts = _accountsOf(phone);
    if (accounts.isEmpty) {
      return _refuse(
        403,
        "Bu raqam hech qaysi restoran xodimiga biriktirilmagan. Restoran egasidan "
        "raqamingizni xodimlar ro'yxatiga kiritishni so'rang.",
        reason: 'staff_account_not_found',
      );
    }
    if (accounts.length > 1) {
      return _refuse(
        409,
        'Bu raqam bir nechta hisobga biriktirilgan. Qaysi biriga kirishni '
        'tanlang.',
        reason: 'account_selection_required',
        data: <String, Object?>{
          'selection_token': _issueTicket(accounts),
          'selection_expires_in': 300,
          'accounts': <Json>[
            for (final FakeStaff s in accounts)
              <String, Object?>{
                'user_id': s.id,
                'name': s.name,
                'role': s.role,
                'role_label': switch (s.role) {
                  'owner' => 'Biznes egasi',
                  'manager' => 'Menejer',
                  _ => 'Xodim',
                },
                'store': <String, Object?>{
                  'id': s.storeId,
                  'name': stores[s.storeId]!.name,
                },
                'branch': s.branchId == null
                    ? null
                    : <String, Object?>{
                        'id': s.branchId,
                        'name': branches[s.branchId]!.name,
                      },
              },
          ],
        },
      );
    }
    return _signedIn(accounts.single, body);
  }

  FakeResponse _select(Json body) {
    final ({Set<int> users, DateTime until})? ticket = _tickets.remove(
      body['selection_token'],
    );
    final FakeStaff? person = staff[intOf(body['user_id'])];
    if (ticket == null ||
        person == null ||
        !ticket.users.contains(person.id) ||
        !ticket.until.isAfter(_now)) {
      return _refuse(
        422,
        "Tanlov muddati tugagan yoki noto'g'ri. Iltimos, qaytadan kiring.",
        reason: 'selection_invalid',
      );
    }
    return _signedIn(person, body);
  }

  FakeResponse _signedIn(FakeStaff person, Json body) {
    final Json asked = jsonOf(body['device']) ?? <String, Object?>{};
    final FakeDevice? known = devices[asked['uuid']];
    final FakeDevice phone =
        known != null && known.userId == person.id && !known.revoked
        ? known
        : FakeDevice(
            '0198c0de-3333-4000-8000-${(++_serial).toString().padLeft(12, '0')}',
            person.id,
            _now,
          );
    phone
      ..name = stringOf(asked['name']) ?? ''
      ..appVersion = stringOf(asked['app_version'])
      ..lastSeenAt = _now;
    if (asked['push_token'] != null) {
      phone.pushToken = stringOf(asked['push_token']);
    }
    devices[phone.uuid] = phone;
    // Signed in again on this phone: the sessions before are over
    for (final _RefreshToken t in _refreshTokens.values) {
      if (t.staffId == person.id && t.deviceUuid == phone.uuid) {
        t.revoked = true;
      }
    }
    final Json pair = _issue(person, phone, ++_serial);
    return _ok(<String, Object?>{
      ...pair,
      'user': <String, Object?>{
        'id': person.id,
        'name': person.name,
        'role': person.role,
        'store_id': person.storeId,
        'branch_id': person.branchId,
      },
      'store': <String, Object?>{
        'id': person.storeId,
        'name': stores[person.storeId]!.name,
      },
      'sms_verification_required': false,
      'is_new_user': false,
    }, message: 'Authenticated successfully.');
  }

  static String _seconds(DateTime at) =>
      '${at.toUtc().toIso8601String().split('.').first}+00:00';

  /// A pair of tokens; the phone's access token before it stops working.
  Json _issue(FakeStaff person, FakeDevice phone, int family) {
    _tokens.removeWhere(
      (_, _Token t) => t.staffId == person.id && t.deviceUuid == phone.uuid,
    );
    final int n = ++_serial;
    final String access = 'fake-access-$n';
    final String refresh = 'fake-refresh-$n';
    _tokens[access] = _Token(person.id, phone.uuid, _now.add(accessTtl));
    _refreshTokens[refresh] = _RefreshToken(
      person.id,
      phone.uuid,
      family,
      access,
      _now.add(refreshTtl),
    );
    return <String, Object?>{
      'token': access,
      'token_expires_at': _seconds(_now.add(accessTtl)),
      'refresh_token': refresh,
      'refresh_token_expires_at': _seconds(_now.add(refreshTtl)),
      'device': _device(phone, person),
    };
  }

  Json _device(FakeDevice d, FakeStaff owner) => <String, Object?>{
    'uuid': d.uuid,
    'type': 'partner_mobile',
    'name': d.name,
    'platform': 'android',
    'app_version': d.appVersion,
    'store_id': owner.storeId,
    'branch_id': owner.branchId,
    // Only the refresh names the person
    'user': null,
    'has_push_token': d.pushToken != null,
    'last_seen_at': _seconds(d.lastSeenAt),
    'revoked_at': null,
    'created_at': _seconds(d.createdAt),
  };

  FakeResponse _logout(RequestOptions o, _Token token) {
    _endSessions(token.staffId, token.deviceUuid);
    // The phone stays the person's (the next sign-in finds it, still "ready"), but nothing is sent to it
    devices[token.deviceUuid]?.pushToken = null;
    return _ok(null, message: 'Tizimdan chiqdingiz.');
  }

  void _endSessions(int staffId, String device) {
    _tokens.removeWhere(
      (_, _Token t) => t.staffId == staffId && t.deviceUuid == device,
    );
    for (final _RefreshToken t in _refreshTokens.values) {
      if (t.staffId == staffId && t.deviceUuid == device) t.revoked = true;
    }
  }

  bool _isAlive(_RefreshToken t) =>
      !t.revoked && t.spentAt == null && t.expiresAt.isAfter(_now);

  /// The pair [t] was spent for never reached the phone.
  bool _isLostAnswer(_RefreshToken t) {
    final _RefreshToken? next = _refreshTokens[t.successor];
    final DateTime? spentAt = t.spentAt;
    return spentAt != null &&
        !t.revoked &&
        t.repeats < refreshRepeats &&
        !_now.isAfter(spentAt.add(refreshRepeat)) &&
        t.expiresAt.isAfter(_now) &&
        next != null &&
        _isAlive(next) &&
        // A row that is gone proves nothing
        _tokens[next.access]?.used == false;
  }

  /// Every refresh token works once, and again while its answer was evidently lost ([_isLostAnswer]). Anything else
  /// spent before means a copy: the session ends. A refusal is for good, so nothing is sent to that phone any more
  /// unless another session lives on it (`EndedSessionPush`).
  FakeResponse _refresh(Json body) {
    final _RefreshToken? t = _refreshTokens[body['refresh_token']];
    if (t != null && t.spentAt != null && _isLostAnswer(t)) {
      t.repeats++;
      _refreshTokens[t.successor]!.revoked = true;
    } else if (t == null || !_isAlive(t)) {
      final String reason = t?.spentAt != null
          ? 'refresh_reused'
          : t == null || t.revoked
          ? 'refresh_invalid'
          : 'refresh_expired';
      if (t != null) {
        for (final _RefreshToken x in _refreshTokens.values) {
          if (x.family != t.family) continue;
          x.revoked = true;
          _tokens.remove(x.access);
        }
        final bool lives = _refreshTokens.values.any(
          (_RefreshToken x) => x.deviceUuid == t.deviceUuid && _isAlive(x),
        );
        if (!lives) devices[t.deviceUuid]?.pushToken = null;
      }
      return _refuse(401, 'Sessiya tugagan. Qaytadan kiring.', reason: reason);
    }
    final FakeStaff person = staff[t.staffId]!;
    final Json pair = _issue(person, devices[t.deviceUuid]!, t.family);
    (pair['device']! as Json)['user'] = <String, Object?>{
      'id': person.id,
      'name': person.name,
      'role': person.role,
    };
    t
      ..spentAt ??= _now
      ..successor = stringOf(pair['refresh_token']);
    return _ok(pair);
  }

  // --- phones --------------------------------------------------------------------------------------------------------

  FakeResponse _devices(
    RequestOptions o,
    FakeStaff me,
    FakeDevice phone,
    String path,
    Json body,
  ) {
    if (o.method == 'GET') {
      return _ok(<Json>[
        for (final FakeDevice d in devices.values)
          if (d.userId == me.id && !d.revoked) _device(d, me),
      ], message: '');
    }
    final FakeDevice? d = devices[path.split('/')[2]];
    if (d == null || d.userId != me.id || d.revoked) {
      return _refuse(404, 'Qurilma topilmadi.');
    }
    if (path.endsWith('/push-token')) {
      d.pushToken = o.method == 'DELETE' ? null : stringOf(body['push_token']);
      return _ok(_device(d, me), message: '');
    }
    d
      ..revoked = true
      ..pushToken = null;
    _endSessions(me.id, d.uuid);
    return _ok(null, message: "Qurilma o'chirildi.");
  }

  // --- the partner routes --------------------------------------------------------------------------------------------

  FakeResponse _partner(
    RequestOptions o,
    FakeStaff me,
    FakeDevice phone,
    String path,
    Json body,
  ) {
    final bool manages = me.permissions.contains('orders.manage');
    final String route = '${o.method} $path';
    switch (route) {
      case 'GET /staff/app/bootstrap':
        if (me.role != 'owner' && me.role != 'manager') {
          return _fixture('app.bootstrap.403.role_not_supported');
        }
        return _ok(_bootstrap(me, phone));
      case 'GET /staff/alerts':
        // The partner app is not a cashier's or a waiter's, whatever they may do elsewhere
        if (me.role != 'owner' && me.role != 'manager') {
          return _fixture('app.bootstrap.403.role_not_supported');
        }
        if (!manages) return _fixture('error.403.forbidden');
        final int? only = intOf(o.uri.queryParameters['branch_id']);
        if (only != null &&
            (branches[only]?.storeId != me.storeId || !me.inBranch(only))) {
          return _fixture('alerts.list.404.not_found');
        }
        final List<FakeAlert> open = <FakeAlert>[
          for (final FakeAlert a in alerts.values)
            if (a.state == AlertState.ringing &&
                a.order.storeId == me.storeId &&
                me.inBranch(a.order.branchId) &&
                (only == null || a.order.branchId == only))
              a,
        ];
        final Set<int> heard = <int>{
          for (final FakeAlert a in open)
            if (!tellsRing || _ringsFor(a, me, phone)) a.id,
        };
        return _conditional(
          o,
          me,
          // Who hears it changes without a change of the store: the ETag says it too
          'alerts-$only-${heard.join('.')}',
          () => _ok(<String, Object?>{
            'alerts': <Json>[
              for (final FakeAlert a in open)
                <String, Object?>{
                  ..._alert(a),
                  if (tellsRing) 'ring': heard.contains(a.id),
                },
            ],
            'server_time': _ms(_now),
          }),
        );
      case 'POST /staff/alerts/test':
        me.tests.removeWhere(
          (DateTime t) => _now.difference(t) >= const Duration(hours: 1),
        );
        if (me.tests.length >= 6) {
          return FakeResponse(
            429,
            fixtures.response('error.429.too_many_requests'),
            headers: const <String, String>{'retry-after': '3600'},
          );
        }
        me.tests.add(_now);
        return _ok(<String, Object?>{
          'send_at': _ms(_now.add(const Duration(seconds: 15))),
          'devices': devices.values
              .where(
                (FakeDevice d) =>
                    d.userId == me.id && !d.revoked && d.pushToken != null,
              )
              .length,
        });
      case 'POST /staff/alerts/test/confirm':
        final FakeResponse? no = _notMine(me, body);
        if (no != null) return no;
        phone
          ..readyAt = _now
          ..blocked = false;
        return _ok(<String, Object?>{'alert_ready_at': _ms(_now)});
      case 'POST /staff/alerts/receipts':
        final FakeResponse? no = _notMine(me, body);
        if (no != null) return no;
        phone.blocked = body['channel_enabled'] == false;
        return _ok(<String, Object?>{'server_time': _ms(_now)});
      case 'GET /me/order-alert-subscriptions':
        return _ok(_preferences(me));
      case 'PUT /me/order-alert-subscriptions':
        return _guarded(me, () {
          me.modes.clear();
          for (final Json s in jsonListOf(body['subscriptions'])) {
            final String? mode = stringOf(s['mode']);
            if (mode != null) me.modes[intOf(s['branch_id'])] = mode;
          }
          return _ok(_preferences(me));
        });
      case 'PUT /me/order-alert-away':
        final int? minutes = intOf(body['minutes']);
        return _guarded(me, () {
          me.awayUntil = minutes != null
              ? _now.add(Duration(minutes: minutes))
              : timeOf(body['until']);
          return _ok(<String, Object?>{'away_until': _msOrNull(me.awayUntil)});
        });
    }
    final RegExpMatch? alarm = RegExp(r'^/staff/alerts/(\d+)/(ack|mute)$')
        .firstMatch(path);
    if (alarm != null) {
      if (alarm.group(2) == 'mute') {
        final FakeResponse? no = _notMine(me, body);
        if (no != null) return no;
      } else if (!manages) {
        return _fixture('error.403.forbidden');
      }
      final FakeAlert? a = alerts[int.parse(alarm.group(1)!)];
      if (a == null ||
          a.order.storeId != me.storeId ||
          !me.inBranch(a.order.branchId)) {
        return _fixture('alerts.ack.404.not_found');
      }
      if (alarm.group(2) == 'mute') {
        a.mutedOn.add(stringOf(body['device_uuid'])!);
        return _ok(<String, Object?>{});
      }
      if (a.kind == AlertKind.accept &&
          a.ackedAt == null &&
          a.state != AlertState.voided) {
        return _fixture('alerts.ack.422.decision_required');
      }
      _answer(a, by: me.id, via: 'partner_app', reason: 'seen');
      return _ok(<String, Object?>{
        'id': a.id,
        'order_uuid': a.order.uuid,
        'state': a.state.code,
        'acked_at': _msOrNull(a.ackedAt),
        'acked_by': _person(a.ackedBy),
        'ack_via': a.via,
        'ack_reason': a.reason,
        'version': a.version,
      });
    }
    if (path.endsWith('/cancel-preview')) {
      if (!me.permissions.contains('orders.cancel')) {
        return _fixture('error.403.forbidden');
      }
      final FakeOrder? order = _find(me, path.split('/')[3]);
      return order == null
          ? _fixture('orders.cancel_preview.404.not_found')
          : _ok(
              _preview(
                order,
                OrderStatus.fromWire(o.uri.queryParameters['status'])!,
              ),
            );
    }
    return _refuse(404, 'Topilmadi.');
  }

  /// `device_uuid` has to be an active phone of the caller's.
  FakeResponse? _notMine(FakeStaff me, Json body) {
    final String? uuid = stringOf(body['device_uuid']);
    if (uuid == null) return _fixture('error.422.validation');
    final FakeDevice? d = devices[uuid];
    return d == null || d.userId != me.id || d.revoked
        ? _fixture('alerts.mute.403.device_mismatch')
        : null;
  }

  static String _ms(DateTime t) => t.toUtc().toIso8601String();
  static String? _msOrNull(DateTime? t) => t == null ? null : _ms(t);

  Json? _person(int? id) {
    final FakeStaff? s = staff[id];
    return s == null ? null : <String, Object?>{'id': s.id, 'name': s.name};
  }

  bool _readyFor(FakeOrder o) {
    final FakeBranch? b = branches[o.branchId];
    return b != null && _isReady(b);
  }

  /// A phone of the branch's own people where the test alarm was heard. A linked phone rings, but nobody can accept on
  /// it, so it does not count.
  bool _isReady(FakeBranch b) => _audience(b).any(
    (FakeStaff s) => devices.values.any(
      (FakeDevice d) => d.userId == s.id && !d.revoked && d.rings,
    ),
  );

  /// Who the alarm of a branch is for: not away, `ring` or `escalation`.
  Iterable<FakeStaff> _audience(FakeBranch b) => staff.values.where(
    (FakeStaff s) =>
        s.storeId == b.storeId &&
        s.permissions.contains('orders.manage') &&
        s.inBranch(b.id) &&
        _hears(s, b.id),
  );

  /// `ring` of the list: whether the open app of [me] sounds for [a] on [phone], by the server's rule (AlertSound.php).
  bool _ringsFor(FakeAlert a, FakeStaff me, FakeDevice phone) {
    if (a.mutedOn.contains(phone.uuid)) return false;
    final FakeBranch? b = branches[a.order.branchId];
    if (b == null) return true;
    final List<FakeStaff> audience = _audience(b).toList();
    bool sounds(FakeStaff s) => devices.values.any(
      (FakeDevice d) =>
          d.userId == s.id && !d.revoked && !d.blocked && d.pushToken != null,
    );
    // Nobody else can hear it: whoever has the app open does, also "off" or "not at work"
    if (!audience.contains(me)) return !audience.any(sounds);
    if (_modeOf(me, b.id) == 'ring') return true;
    // `escalation`: from the second step on, which comes at once where no phone is ready or nobody is on `ring`
    return a.tier >= 2 ||
        !_isReady(b) ||
        !audience.any((FakeStaff s) => _modeOf(s, b.id) == 'ring' && sounds(s));
  }

  /// Those of them with a phone of this account: the last one cannot switch off (a linked phone does not count).
  List<FakeStaff> _listeners(FakeBranch b) => <FakeStaff>[
    for (final FakeStaff s in _audience(b))
      if (devices.values.any(
        (FakeDevice d) => d.userId == s.id && !d.revoked && d.pushToken != null,
      ))
        s,
  ];

  /// Not away, and not `off`, which is what a till or a waiter begins with.
  bool _hears(FakeStaff s, int? branch) =>
      !(s.awayUntil?.isAfter(_now) ?? false) && _modeOf(s, branch) != 'off';

  static String _modeOf(FakeStaff s, int? branch) =>
      s.modes[branch] ??
      s.modes[null] ??
      (s.role == 'owner' || s.role == 'manager' ? 'ring' : 'off');

  /// The person's phones, and those signed in to another account of the same number: the code sent to the number opens
  /// both, so one sign-in is enough for the phone to ring for both (plan 5.3).
  Iterable<FakeDevice> _phonesOf(FakeStaff s) {
    final Set<int> linked = <int>{
      for (final FakeStaff other in _accountsOf(s.phone))
        if (other.id != s.id && _hears(other, other.branchId)) other.id,
    };
    return devices.values.where(
      (FakeDevice d) =>
          (d.userId == s.id || linked.contains(d.userId)) &&
          !d.revoked &&
          d.pushToken != null,
    );
  }

  FakeResponse _guarded(FakeStaff me, FakeResponse Function() change) {
    final Map<int?, String> modes = Map<int?, String>.of(me.modes);
    final DateTime? away = me.awayUntil;
    final List<FakeBranch> heard = <FakeBranch>[
      for (final FakeBranch b in branches.values)
        if (b.storeId == me.storeId &&
            b.status == 'active' &&
            _listeners(b).contains(me))
          b,
    ];
    final FakeResponse r = change();
    final List<FakeBranch> silent = <FakeBranch>[
      for (final FakeBranch b in heard)
        if (_listeners(b).isEmpty) b,
    ];
    if (silent.isEmpty) return r;
    me
      ..awayUntil = away
      ..modes.clear()
      ..modes.addAll(modes);
    final Json body = fixtures.response('away.409.last_listener');
    (body['data']! as Json)['branches'] = <Json>[
      for (final FakeBranch b in silent)
        <String, Object?>{'id': b.id, 'name': b.name},
    ];
    return FakeResponse(409, body);
  }

  Json _preferences(FakeStaff me) => <String, Object?>{
    'subscriptions': <Json>[
      for (final int? branch
          in me.modes.keys.toList()
            ..sort((int? a, int? b) => (a ?? 0).compareTo(b ?? 0)))
        <String, Object?>{'branch_id': branch, 'mode': me.modes[branch]},
    ],
    'away_until': (me.awayUntil?.isAfter(_now) ?? false)
        ? _ms(me.awayUntil!)
        : null,
  };

  Json _bootstrap(FakeStaff me, FakeDevice phone) => <String, Object?>{
    'user': <String, Object?>{
      'id': me.id,
      'name': me.name,
      'role': me.role,
      'branch_id': me.branchId,
    },
    'store': <String, Object?>{
      'id': me.storeId,
      'name': stores[me.storeId]!.name,
      'timezone': 'Asia/Tashkent',
    },
    'branches': <Json>[
      for (final FakeBranch b in branches.values)
        if (b.storeId == me.storeId && me.inBranch(b.id))
          <String, Object?>{
            'id': b.id,
            'name': b.name,
            'status': b.status,
            'alert_ready': _isReady(b),
          },
    ],
    'linked_stores': <Json>[
      for (final FakeStaff s in _accountsOf(me.phone))
        if (s.storeId != me.storeId &&
            stores[s.storeId]!.appOn &&
            s.permissions.contains('orders.manage') &&
            _hears(s, s.branchId) &&
            phone.pushToken != null &&
            _phonesOf(s).any((FakeDevice d) => d.pushToken == phone.pushToken))
          <String, Object?>{'id': s.storeId, 'name': stores[s.storeId]!.name},
    ],
    'permissions': me.permissions.toList(),
    'features': <String, Object?>{
      'courier_app': stores[me.storeId]!.courierApp,
    },
    'alert': <String, Object?>{
      'ready': phone.rings,
      'away_until': (me.awayUntil?.isAfter(_now) ?? false)
          ? _ms(me.awayUntil!)
          : null,
    },
    'app': <String, Object?>{
      'min_build': minBuild,
      'latest_build': latestBuild,
      'update_url': updateUrl,
    },
    'server_time': _ms(_now),
  };

  Json _alert(FakeAlert a) => <String, Object?>{
    'id': a.id,
    'order_uuid': a.order.uuid,
    'short_code': a.order.shortCode,
    'store_id': a.order.storeId,
    'branch_id': a.order.branchId,
    'kind': a.kind.code,
    'state': a.state.code,
    'started_at': _ms(a.startedAt),
    'phone_ring_at': _ms(a.phoneRingAt),
    'ring_until': _ms(a.ringUntil),
    'tier': a.tier,
    'type': a.order.type.wire,
    'paid': a.order.paid,
    'version': a.version,
  };

  /// `ETag`, 304, and for a person of one branch the revision the body shows.
  FakeResponse _conditional(
    RequestOptions o,
    FakeStaff me,
    String what,
    FakeResponse Function() build,
  ) {
    final String etag = '"${me.id}-$what-$_rev"';
    if (o.headers['If-None-Match'] == etag) {
      notModified++;
      return FakeResponse(304, null, headers: <String, String>{'etag': etag});
    }
    final FakeResponse r = build();
    return FakeResponse(
      r.status,
      r.body,
      headers: <String, String>{
        'etag': etag,
        if (me.branchId != null) ...<String, String>{
          'x-revision': '$_rev',
          'x-revision-scope': 'branch:${me.branchId}',
        },
      },
    );
  }

  // --- orders --------------------------------------------------------------------------------------------------------

  FakeOrder? _find(FakeStaff me, String uuid) {
    final FakeOrder? o = orders[uuid];
    return o != null && o.storeId == me.storeId && me.inBranch(o.branchId)
        ? o
        : null;
  }

  FakeResponse _orders(RequestOptions o, FakeStaff me, String path, Json body) {
    if (path == '/couriers' && o.method == 'GET') {
      if (!me.permissions.contains('orders.assign_courier')) return _forbidden;
      final int? branch = intOf(o.uri.queryParameters['branch_id']);
      return _ok(<Json>[
        for (final FakeStaff s in staff.values)
          if (s.storeId == me.storeId &&
              const <String>{'courier', 'manager', 'owner'}.contains(s.role) &&
              (branch == null || s.inBranch(branch)))
            <String, Object?>{
              'id': s.id,
              'name':
                  '${s.name} (${switch (s.role) {
                    'courier' => 'Kuryer',
                    'manager' => 'Menejer',
                    _ => 'Biznes egasi / Owner',
                  }})',
              'role': s.role,
              'phone': s.phone,
              'telegram_username': null,
              'branch_id': s.branchId,
              'courier_type': null,
            },
      ], message: '');
    }
    if (!me.permissions.contains('orders.view')) return _forbidden;
    if (path == '/staff/orders' && o.method == 'GET') return _list(o, me);
    final RegExpMatch? m = RegExp(
      r'^/(staff/)?orders/([^/]+)(/status|/assign-courier)?$',
    ).firstMatch(path);
    if (m == null) return _refuse(404, 'Topilmadi.');
    final FakeOrder? order = _find(me, m.group(2)!);
    if (order == null) {
      return _refuse(
        404,
        'Buyurtma topilmadi yoki sizning filialingizga tegishli emas.',
      );
    }
    if (m.group(3) == '/assign-courier') return _assign(order, me, body);
    if (m.group(3) == '/status') return _status(order, me, body);
    return _conditional(
      o,
      me,
      order.uuid,
      () => _ok(_order(order, reader: me), message: ''),
    );
  }

  FakeResponse _list(RequestOptions o, FakeStaff me) {
    final Map<String, String> q = o.uri.queryParameters;
    final String? typed = q['q'];
    if (typed != null &&
        (typed.length > 20 ||
            !RegExp(r'^#?[A-Za-z0-9]+(?:-[A-Za-z0-9]*)?$').hasMatch(typed))) {
      return _invalid(
        'q',
        "Buyurtma raqamida faqat harf, raqam va bitta chiziqcha bo'ladi.",
      );
    }
    final List<String> starts = _codeStarts(typed ?? '');
    return _conditional(o, me, 'orders-${o.uri.query}', () {
      final int perPage = intOf(q['per_page']) ?? 30;
      final int? before = intOf(q['cursor']);
      final int? branch = intOf(q['branch_id']);
      final List<FakeOrder> rows = <FakeOrder>[
        for (final FakeOrder x in orders.values.toList().reversed)
          if (x.storeId == me.storeId &&
              me.inBranch(x.branchId) &&
              (branch == null || x.branchId == branch) &&
              (before == null || x.id < before) &&
              (q['scope'] != 'active' || !x.finished) &&
              (q['scope'] != 'history' || x.finished) &&
              starts.any(x.shortCode.startsWith) &&
              (q['date'] == null ||
                  // Tashkent
                  x.createdAt
                      .add(const Duration(hours: 5))
                      .toIso8601String()
                      .startsWith(q['date']!)))
            x,
      ];
      final List<FakeOrder> page = rows.take(perPage).toList();
      return FakeResponse(200, <String, Object?>{
        'success': true,
        'message': '',
        'data': <Json>[for (final FakeOrder x in page) _order(x)],
        'meta': <String, Object?>{
          'next_cursor': rows.length > perPage ? '${page.last.id}' : null,
          'per_page': perPage,
        },
      });
    });
  }

  /// `OrderCodeSearch`: what a number may begin with for [typed] to be its start.
  static List<String> _codeStarts(String typed) {
    final String code = typed.replaceFirst('#', '').toUpperCase();
    final String plain = code.replaceAll('-', '');
    if (code.startsWith('ORD-')) return <String>[code];
    return <String>[
      plain,
      'ORD-$plain',
      if (plain.startsWith('ORD')) 'ORD-${plain.substring(3)}',
    ];
  }

  static const Map<OrderStatus, String> _labels = <OrderStatus, String>{
    OrderStatus.newOrder: 'Yangi',
    OrderStatus.accepted: 'Qabul qilindi',
    OrderStatus.preparing: 'Tayyorlanmoqda',
    OrderStatus.ready: 'Tayyor',
    OrderStatus.courierAssigned: 'Kuryer biriktirildi',
    OrderStatus.onTheWay: "Yo'lda",
    OrderStatus.delivery: 'Yetkazishda',
    OrderStatus.delivered: 'Yetkazildi',
    OrderStatus.canceled: 'Bekor qilindi',
    OrderStatus.rejected: 'Rad etildi',
    OrderStatus.refunded: 'Qaytarildi',
  };

  /// Only a delivery order is delivered: any other was handed over.
  static String? _labelOf(FakeOrder o) =>
      o.type != OrderType.delivery && o.status == OrderStatus.delivered
      ? 'Topshirildi'
      : _labels[o.status];

  static String _illegal(OrderStatus from, OrderStatus to) =>
      'Buyurtmani «${_labels[from]}» holatidan «${_labels[to]}» holatiga '
      "o'tkazib bo'lmaydi.";

  static const String _posOrder =
      "Bu buyurtma kassada ochilgan: uni kassa ilovasida yoping yoki bekor qiling.";

  /// `OrderPolicy` for a member of the staff who sees the order.
  static bool _may(FakeStaff me, FakeOrder o, OrderStatus to) {
    final Set<String> can = me.permissions;
    if (o.status == OrderStatus.accepted && to == OrderStatus.preparing ||
        o.status == OrderStatus.preparing && to == OrderStatus.ready) {
      if (can.contains('kitchen.manage')) return true;
    }
    final bool couriers = can.contains('orders.assign_courier');
    if (o.status == OrderStatus.courierAssigned &&
        to == OrderStatus.onTheWay &&
        couriers) {
      return true;
    }
    return can.contains('orders.manage') &&
        (to != OrderStatus.delivered ||
            o.type != OrderType.delivery ||
            couriers ||
            // Who carries it themself says that it arrived
            o.courier?.id == me.id) &&
        (!to.isCancellation || can.contains('orders.cancel'));
  }

  static bool _tillOnly(FakeOrder o, OrderStatus to) =>
      o.channel.startsWith('pos_') &&
      to != OrderStatus.accepted &&
      to != OrderStatus.preparing &&
      to != OrderStatus.ready;

  /// `NextStatuses`: what [me] may set now.
  /// `SelfDelivery::offers`.
  bool _selfCarries(FakeOrder o, FakeStaff me) =>
      stores[o.storeId]!.selfDelivery &&
      o.type == OrderType.delivery &&
      o.status == OrderStatus.ready &&
      o.courier == null &&
      me.permissions.contains('orders.manage');

  List<String> _nextStatuses(FakeOrder o, FakeStaff me) {
    final bool couriers = me.permissions.contains('orders.assign_courier');
    return <String>[
      for (final OrderStatus to in const <OrderStatus>[
        OrderStatus.accepted,
        OrderStatus.preparing,
        OrderStatus.ready,
        OrderStatus.courierAssigned,
        OrderStatus.onTheWay,
        OrderStatus.delivered,
        OrderStatus.canceled,
        OrderStatus.rejected,
      ])
        if (o.status.canTransitionTo(to, o.type) &&
            !_tillOnly(o, to) &&
            !(to == OrderStatus.accepted && o.awaitsPayment) &&
            (to != OrderStatus.onTheWay ||
                o.courier != null && couriers ||
                _selfCarries(o, me)) &&
            (to != OrderStatus.courierAssigned || couriers) &&
            _may(me, o, to))
          to.wire,
    ];
  }

  FakeResponse? _movedOn(FakeOrder order, Json body) {
    final String? expect = stringOf(body['expect_status']);
    if (expect == null || expect == order.status.wire) return null;
    final Json stale = fixtures.response('orders.status.409.stale');
    stale['message'] =
        "Buyurtma holati o'zgargan: hozir «${_labels[order.status]}». "
        'Ekranni yangilang.';
    stale['data'] = <String, Object?>{
      'reason': 'stale',
      'status': order.status.wire,
      'status_label': _labelOf(order),
    };
    return FakeResponse(409, stale);
  }

  /// What each courier owes their store, tiyin; below zero: paid in before the food left.
  final Map<int, int> courierCash = <int, int>{};

  static int _tiyin(String sum) => int.parse(sum.replaceFirst('.', ''));

  /// What the order's courier pays in before it goes out (`CourierCashBook::beforePickup`), tiyin; 0: nothing.
  int _dueAtPickup(FakeOrder order) {
    final FakeStore store = stores[order.storeId]!;
    if (!store.courierApp || order.paid) return 0;
    final int id = order.courier!.id;
    final int carried = orders.values
        .where(
          (FakeOrder o) =>
              o.courier?.id == id &&
              o.status == OrderStatus.onTheWay &&
              !o.paid,
        )
        .fold(0, (int sum, FakeOrder o) => sum + _tiyin(o.total));
    return max(
      0,
      (courierCash[id] ?? 0) +
          carried +
          _tiyin(order.total) -
          store.courierCashLimit,
    );
  }

  FakeResponse _status(FakeOrder order, FakeStaff me, Json body) {
    final OrderStatus? to = OrderStatus.fromWire(stringOf(body['status']));
    if (to == null) return _invalid('status', "status noto'g'ri.");
    if (to.isCancellation && body['reason'] == null) {
      return _invalid('reason', 'Bekor qilish sababini tanlang.');
    }
    final bool self = to == OrderStatus.onTheWay && _selfCarries(order, me);
    if (to == OrderStatus.onTheWay &&
        order.status != OrderStatus.onTheWay &&
        order.courier == null &&
        !self) {
      return _refuse(
        422,
        'Avval buyurtmaga kuryer biriktiring.',
        reason: 'courier_required',
      );
    }
    FakeResponse answer(String message) =>
        _ok(_order(order, reader: me), message: message);
    if (order.status == to) return answer('Buyurtma allaqachon shu holatda.');
    if (_movedOn(order, body) case final FakeResponse stale) return stale;
    if (_tillOnly(order, to)) {
      return _refuse(422, _posOrder, reason: 'pos_order');
    }
    if (!_may(me, order, to)) return _forbidden;
    if (!order.status.canTransitionTo(to, order.type)) {
      return _refuse(422, _illegal(order.status, to));
    }
    if (self) {
      order.courier = me;
    } else if (to == OrderStatus.onTheWay) {
      final int due = _dueAtPickup(order);
      if (due > 0) {
        return _refuse(
          409,
          "Kuryer avval kassaga pul to'lashi kerak.",
          reason: 'cash_limit',
          data: <String, Object?>{
            'due': '${due ~/ 100}.${'${due % 100}'.padLeft(2, '0')}',
            'assign_first': false,
            'delivery_uuid':
                '0198c0de-1111-7000-8000-${'${order.id}'.padLeft(12, '0')}',
            'courier_id': order.courier!.id,
          },
        );
      }
    }
    if (to.isCancellation) {
      final Json now = _preview(order, to);
      if (<String>[
        'refund',
        'paid_amount',
      ].any((String k) => body[k] != null && body[k] != now[k])) {
        return _refuse(
          409,
          "Buyurtma to'lovi o'zgargan. Yangi ma'lumotni ko'rib, qaytadan "
          'tasdiqlang.',
          reason: 'stale',
          data: <String, Object?>{
            'status': order.status.wire,
            'status_label': _labelOf(order),
            'preview': now,
          },
        );
      }
    }
    if (to == OrderStatus.delivered &&
        order.courier != null &&
        stores[order.storeId]!.courierApp &&
        !order.paid) {
      courierCash.update(
        order.courier!.id,
        (int owes) => owes + _tiyin(order.total),
        ifAbsent: () => _tiyin(order.total),
      );
    }
    _move(
      order,
      to,
      by: me.id,
      reason: stringOf(body['reason']),
      note: stringOf(body['note']),
      via: 'partner_app',
    );
    return answer('Buyurtma holati yangilandi.');
  }

  FakeResponse _assign(FakeOrder order, FakeStaff me, Json body) {
    FakeResponse answer() => _ok(<String, Object?>{
      'uuid': order.uuid,
      'status': order.status.wire,
    }, message: 'Courier assigned successfully.');
    final int? wanted = intOf(body['courier_id']);
    if (order.status == OrderStatus.courierAssigned &&
        order.courier?.id == wanted) {
      return answer();
    }
    if (_movedOn(order, body) case final FakeResponse stale) return stale;
    if (_tillOnly(order, OrderStatus.courierAssigned)) {
      return _refuse(422, _posOrder, reason: 'pos_order');
    }
    if (!me.permissions.containsAll(const <String>{
      'orders.manage',
      'orders.assign_courier',
    })) {
      return _forbidden;
    }
    if (order.status != OrderStatus.courierAssigned &&
        !order.status.canTransitionTo(
          OrderStatus.courierAssigned,
          order.type,
        )) {
      return _refuse(422, _illegal(order.status, OrderStatus.courierAssigned));
    }
    final FakeStaff? courier = staff[wanted];
    if (courier == null || courier.storeId != me.storeId) {
      return _refuse(422, 'Kuryer topilmadi.');
    }
    order.courier = courier;
    _move(order, OrderStatus.courierAssigned, by: me.id);
    return answer();
  }

  Json _preview(FakeOrder o, OrderStatus to) {
    final String? refusal = o.status == to
        ? 'Buyurtma allaqachon shu holatda.'
        : o.channel.startsWith('pos_')
        ? _posOrder
        : !o.status.canTransitionTo(to, o.type)
        ? _illegal(o.status, to)
        : null;
    final bool money =
        refusal == null && o.paid && o.refund != RefundRoute.none;
    final String sum = o.total
        .split('.')
        .first
        .replaceAllMapped(RegExp(r'\B(?=(\d{3})+$)'), (_) => ' ');
    return <String, Object?>{
      'status': o.status.wire,
      'allowed': refusal == null,
      'reasons': <Json>[
        if (refusal == null)
          for (final MapEntry<String, String> r in <String, String>{
            'customer_request': "Mijoz so'rovi",
            if (o.type == OrderType.pickup && o.status != OrderStatus.newOrder)
              'no_show': 'Mijoz kelmadi',
            'out_of_stock': 'Taom qolmagan',
            'store_closed': "Restoran yopiq",
            'courier_unavailable': "Kuryer yo'q",
            'other': 'Boshqa sabab',
          }.entries)
            <String, Object?>{'value': r.key, 'label': r.value},
      ],
      'paid_amount': money ? o.total : '0.00',
      'refund': money ? o.refund.code : 'none',
      'refunds': <Json>[
        if (money) <String, Object?>{'kind': o.refund.code, 'amount': o.total},
      ],
      'text':
          refusal ??
          (!money
              ? "Mijozga qaytariladigan pul yo'q."
              : o.refund == RefundRoute.providerAuto
              ? "$sum so'm uchun Paylov'ga qaytarish so'rovi yuboriladi. "
                    "Paylov rad etsa, pulni qo'lda qaytarish kerak bo'ladi."
              : "$sum so'm ${switch (o.refund) {
                  RefundRoute.balance => 'mijozning keshbek balansiga qaytadi.',
                  RefundRoute.storeOwn => "mijozga qaytarilishi kerak: pulni restoran o'z hisobidan qaytaradi.",
                  _ => "mijozga qo'lda qaytarilishi kerak.",
                }}"),
      'hold_required': money,
    };
  }

  /// `StaffOrderPresenter`: the board's card, for a [reader] the order's screen.
  Json _order(FakeOrder o, {FakeStaff? reader}) {
    String? at(OrderStatus s) {
      final DateTime? t = o.at(s);
      return t == null ? null : isoUtc(t);
    }

    int? acceptedBy() {
      for (final ({OrderStatus? from, OrderStatus to, DateTime at, int? by}) h
          in o.history) {
        if (h.to == OrderStatus.accepted) return h.by;
      }
      return null;
    }

    // A cancelled order keeps its lines as the kitchen left them
    final bool cooked = o.history.any(
      (({OrderStatus? from, OrderStatus to, DateTime at, int? by}) h) =>
          h.to == OrderStatus.ready ||
          h.to == OrderStatus.onTheWay ||
          h.to == OrderStatus.delivered,
    );
    return <String, Object?>{
      'uuid': o.uuid,
      'short_code': o.shortCode,
      'status': o.status.wire,
      'status_label': _labelOf(o),
      'type': o.type.wire,
      'channel': o.channel,
      'store_id': o.storeId,
      'branch_id': o.branchId,
      'branch_name': branches[o.branchId]?.name,
      'payment_method': o.paymentMethod,
      'payment_status': o.paymentStatus,
      'awaits_payment': o.awaitsPayment,
      'pickup': switch (o.pickupAt) {
        null => null,
        final DateTime at => <String, Object?>{
          'pickup_at': at.toUtc().toIso8601String(),
          'kitchen_fire_at': at
              .toUtc()
              .subtract(const Duration(minutes: 30))
              .toIso8601String(),
          'kitchen_fired_at': null,
          'waiting': true,
          'local_time': _localTime(at),
        },
      },
      'subtotal': o.total,
      'discount': '0.00',
      'delivery_price': '0.00',
      'service_charge_amount': '0.00',
      'place_fee_amount': '0.00',
      'packaging_amount': o.packaging,
      'total_price': o.total,
      'notes': null,
      'guests_count': null,
      'hall_ref': null,
      'table_ref': null,
      'cancel_reason': o.cancelReason,
      'cancel_note': o.cancelNote,
      'customer': <String, Object?>{
        'name': o.customerName,
        'phone': o.customerPhone,
      },
      'delivery': o.type == OrderType.delivery
          ? <String, Object?>{
              'address': 'Amir Temur 1',
              'latitude': 41.311081,
              'longitude': 69.240562,
              'zone_name': null,
              if (o.distanceKm case final num km) 'distance_km': km,
            }
          : null,
      'courier': o.courier == null
          ? null
          : <String, Object?>{
              'id': o.courier!.id,
              'name': o.courier!.name,
              'phone': o.courier!.phone,
            },
      if (o.fleet case final Json fleet) 'fleet': fleet,
      'items_total': 1,
      'items_ready': cooked ? 1 : 0,
      'items': <Json>[
        <String, Object?>{
          'id': o.id,
          'product_name': 'Cheeseburger',
          'variant_name': 'Regular',
          'quantity': 2,
          'unit': 'piece',
          'quantity_label': '2',
          'modifiers': <Json>[
            <String, Object?>{
              'name': 'Pishloq',
              'group_name': "Qo'shimcha",
              'quantity': 1,
              'price_delta': '5000.00',
            },
          ],
          'kitchen_status': cooked ? 'ready' : 'pending',
          'ready_at': cooked ? isoUtc(o.updatedAt) : null,
          'unit_price': '42500.00',
          'modifiers_total': '5000.00',
          'total_price': o.total,
        },
      ],
      'created_at': isoUtc(o.createdAt),
      'updated_at': isoUtc(o.updatedAt),
      'accepted_at': at(OrderStatus.accepted),
      'preparing_at': at(OrderStatus.preparing),
      'ready_at': at(OrderStatus.ready),
      'closed_at': o.finished ? isoUtc(o.history.last.at) : null,
      'waiting_seconds': _now.difference(o.createdAt).inSeconds,
      if (o.tillUnpaid) 'till_unpaid': true,
      if (reader != null) ...<String, Object?>{
        'status_history': <Json>[
          for (final ({OrderStatus? from, OrderStatus to, DateTime at, int? by})
              h
              in o.history)
            <String, Object?>{
              'from_status': h.from?.wire,
              'status': h.to.wire,
              'created_at': isoUtc(h.at),
            },
        ],
        // Money the store holds is the store's to give back: its own account, or the cash of its till
        ...switch ((o.refund, o.paymentMethod)) {
          (RefundRoute.storeOwn, _) when o.status.isCancellation =>
            <String, Object?>{
              'refund_by': 'store_own_account',
              'refund_returned': false,
              'refund_due': o.total,
            },
          (RefundRoute.manual, 'cash') when o.status.isCancellation =>
            <String, Object?>{
              'refund_by': 'store_cash',
              'refund_returned': false,
              'refund_due': o.total,
            },
          _ => const <String, Object?>{
            'refund_by': null,
            'refund_returned': null,
            'refund_due': null,
          },
        },
        // The mark of the panel, which the app does not have
        'can_mark_cash_refunded': false,
        'till_refund_due': o.tillRefundDue,
        if (stores[o.storeId]!.appOn) ...<String, Object?>{
          'accepted_by': _person(acceptedBy()),
          'next_statuses': _nextStatuses(o, reader),
        },
      },
    };
  }
}

/// Dio adapter over [FakePartnerServer].
class FakePartnerAdapter implements HttpClientAdapter {
  FakePartnerAdapter(this.server);

  final FakePartnerServer server;

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    final FakeResponse r = await server.handle(options);
    final Object? body = r.body;
    if (body is Uint8List) {
      return ResponseBody.fromBytes(
        body,
        r.status,
        headers: <String, List<String>>{
          Headers.contentTypeHeader: <String>['image/jpeg'],
        },
      );
    }
    return ResponseBody.fromString(
      r.status == 304 || body == null
          ? ''
          : body is String
          ? body
          : jsonEncode(body),
      r.status,
      headers: <String, List<String>>{
        if (body is! String) 'date': <String>[HttpDate.format(server.now)],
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

/// `29.12 17:00` in Tashkent, as the server writes `local_time`.
String _localTime(DateTime at) {
  final DateTime t = at.toUtc().add(const Duration(hours: 5));
  String two(int n) => n.toString().padLeft(2, '0');
  return '${two(t.day)}.${two(t.month)} ${two(t.hour)}:${two(t.minute)}';
}
