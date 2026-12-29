import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/src/models/json.dart' show jsonListOf, jsonOf;
import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart'
    show ApiException, MemoryKeyValueStore, RizqimClient, UserSession;

/// A courier of a [CheckServer].
class CheckCourier {
  const CheckCourier(this.id, this.store, {this.phone = '', this.telegram = 0});

  final int id;
  final int store;
  final String phone;
  final int telegram;
}

/// The settings of a scenario's store. Its couriers may carry more cash than any scenario has, unless it is about the
/// cash and says otherwise: the server's own limit is 0, and nobody leaves before paying in.
Json checkSettings(Json settings) => <String, Object?>{
  'cash_limit': '1000000.00',
  ...settings,
};

/// What the food and the delivery of every order cost together.
const String orderTotal = '50000.00';

/// What a scenario of `server_scenarios.dart` needs of a server besides `/courier/*`: the store's side of the day.
/// Two of them: [FakeCheckServer] over [FakeCourierServer], and the real one (`test_server/`).
abstract class CheckServer {
  String get baseUrl;
  HttpClientAdapter adapter();

  /// The server's time as a phone with a right clock shows it.
  DateTime now();

  /// A store with the app on and these settings ([checkSettings]).
  Future<int> store([Json settings]);
  Future<CheckCourier> courier(int store, String name);

  /// What the sign-in gives the phone with this installation id.
  Future<UserSession> signIn(CheckPhone phone, CheckCourier courier);

  /// Staff give a new order to the courier; the delivery's uuid. Offered or, without offers or a shift, assigned.
  /// [paid]: a cash order that was paid at the store already. Every order is [orderTotal], [fee] of it for the delivery.
  Future<String> give(
    CheckCourier to, {
    bool cash = true,
    bool ready = true,
    bool paid = false,
    String fee = '0.00',
  });

  /// Staff give the delivery to another courier.
  Future<void> reassign(String delivery, CheckCourier to);
  Future<void> cancel(String delivery);

  /// Staff take [amount] from the courier, or pay it back; a refusal is a [StateError] with its `reason`.
  Future<void> receiveCash(CheckCourier from, String amount);
  Future<void> payOutCash(CheckCourier to, String amount);

  /// The staff say that the food which did not reach the customer is back, or [lost].
  Future<void> foodBack(String delivery, {bool lost = false});

  /// The code the customer sees.
  Future<String> code(String delivery);

  /// Time goes by for this delivery.
  Future<void> pass(String delivery, Duration d);

  /// The access token's 15 minutes are over.
  Future<void> expireAccess(CheckCourier courier);

  /// So long ago the courier's phone last refreshed.
  Future<void> passSinceRefresh(CheckCourier courier, Duration d);

  /// The courier's account is blocked: every session ends, no other begins until [unblock].
  Future<void> block(CheckCourier courier);
  Future<void> unblock(CheckCourier courier);

  /// The staff end every session of the courier, who may sign in again.
  Future<void> closeSessions(CheckCourier courier);

  /// The staff revoke this phone of the courier.
  Future<void> revokeDevice(CheckPhone phone, CheckCourier courier);
  Future<void> appOn(int store, {required bool on});

  /// The oldest version of the app that may start a shift; `null`: any.
  Future<void> minimumVersion(String? version);
}

/// The line between a phone and the server: it can be cut, or lose answers. Writes down what was answered.
class CheckLine implements HttpClientAdapter {
  CheckLine(this._inner);

  final HttpClientAdapter _inner;
  bool cut = false;

  /// The next answer to a path with this in it never arrives (the server has done the work).
  String? loses;

  /// What was answered, in order: `METHOD path`, and the status with the answer's [shapeOf].
  final List<({String route, String answer})> transcript =
      <({String route, String answer})>[];
  final List<({String path, int status})> answers =
      <({String path, int status})>[];
  final Map<String, String> _held = <String, String>{};

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    if (cut) {
      throw DioException.connectionError(
        requestOptions: options,
        reason: 'the line is cut',
      );
    }
    final ResponseBody r = await _inner.fetch(
      options,
      requestStream,
      cancelFuture,
    );
    final List<int> bytes = <int>[
      await for (final Uint8List part in r.stream) ...part,
    ];
    final String path = options.uri.path
        .replaceFirst(RegExp(r'^.*/api'), '')
        .replaceAll(RegExp(r'[0-9a-f]{8}-[0-9a-f-]{27}'), '<uuid>');
    final String route = '${options.method} $path';
    answers.add((path: path, status: r.statusCode));
    if (r.statusCode == 304) {
      // The same as the answer before: which of the two it is depends on what else changed on the server
      transcript.add((route: route, answer: _held[route] ?? '304'));
    } else {
      final String text = utf8.decode(bytes);
      Object? body;
      try {
        body = jsonDecode(text);
      } on FormatException {
        body = 'not JSON';
      }
      final String line =
          '${r.statusCode} ${const JsonEncoder.withIndent('  ').convert(shapeOf(body))}';
      if (options.method == 'GET' && r.statusCode == 200) _held[route] = line;
      transcript.add((route: route, answer: line));
    }
    final String? lost = loses;
    if (lost != null && path.contains(lost)) {
      loses = null;
      throw DioException.receiveTimeout(
        timeout: const Duration(seconds: 30),
        requestOptions: options,
      );
    }
    return ResponseBody.fromBytes(bytes, r.statusCode, headers: r.headers);
  }

  @override
  void close({bool force = false}) => _inner.close(force: force);
}

/// What two servers must agree on in an answer: every field, whether it is there, its type, and the values that mean
/// something to the app. Names, ids, times and amounts are the server's own.
Object? shapeOf(Object? value, [String key = '']) {
  if (_free.contains(key)) return 'free';
  // The sender reads which fields were refused, never the words
  if (key == 'errors' && value is Map) {
    return value.keys.cast<String>().toList()..sort();
  }
  return switch (value) {
    final Map<Object?, Object?> m => <String, Object?>{
      for (final String k in m.keys.cast<String>().toList()..sort())
        k: shapeOf(m[k], k),
    },
    final List<Object?> l when _ordered.contains(key) => <Object?>[
      for (final Object? v in l) shapeOf(v),
    ],
    final List<Object?> l => <Object?>{
      for (final Object? v in l) jsonEncode(shapeOf(v)),
    }.map((Object? s) => jsonDecode(s! as String)).toList(),
    final String s when _meaning.contains(key) => s,
    final String s when _time.hasMatch(s) => 'time',
    final String s when _money.hasMatch(s) => 'money',
    String() => 'text',
    final num n when _meaning.contains(key) => n,
    num() => 'number',
    _ => value,
  };
}

/// `null` or a text or a number, as the order and the branch have it; the lists of `me` are the role's and the store's.
const Set<String> _free = <String>{
  'address', 'entrance', 'floor', 'apartment', 'note', 'phone', 'first_name', //
  'lat',
  'lng',
  'permissions',
  'latest',
  'url',
  'earning',
  'message',
  'next_cursor',
  'minimum', 'current',
};
const Set<String> _ordered = <String>{'deliveries', 'results'};
const Set<String> _meaning = <String>{
  'state',
  'status',
  'reason',
  'end_reason',
  'role',
  'method',
  'confirmation', //
  'code_attempts_left', 'attempts_left', 'offer_mode',
};
final RegExp _time = RegExp(r'^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{6}Z$');
final RegExp _money = RegExp(r'^-?\d+\.\d\d$');

/// One phone with the app's data layer on it: its installation id, its disk, its clock and its line to the server.
class CheckPhone {
  CheckPhone(
    this.server,
    this.device, {
    this.appVersion = '1.0.0+1',
    this.live,
    this.plan,
  }) : line = CheckLine(server.adapter());

  final CheckServer server;

  /// The installation id the phone sends at the next sign-in. The server's answer names the device: an id it does not
  /// know as this courier's is answered with a new one, and the phone keeps that.
  String device;
  final String appVersion;

  /// The live channel, when the server has one (`e2e/courier`).
  final CourierLiveChannel Function(RizqimClient client)? live;

  /// How often the phone reads by itself; `null`: only when the scenario says so.
  final RefreshPlan? plan;
  final CheckLine line;
  final MemorySyncStorage disk = MemorySyncStorage();
  final MemoryKeyValueStore secure = MemoryKeyValueStore();

  /// How far the phone's clock is ahead: time that goes by on the phone alone (it has no connection meanwhile).
  Duration ahead = Duration.zero;
  late RizqimClient client;
  late CourierStore store;

  DateTime now() => server.now().add(ahead);

  /// The app starts.
  Future<CourierStore> boot() async {
    client = RizqimClient(
      baseUrl: server.baseUrl,
      store: secure,
      dio: Dio()..httpClientAdapter = line,
      clock: now,
      app: 'courier',
      appVersion: appVersion,
    );
    await client.auth.restore();
    return store = await CourierStore.open(
      api: CourierApi(client),
      storage: disk,
      deviceUuid: () => client.auth.user?.deviceUuid ?? '',
      clock: now,
      live: live?.call(client) ?? const NoCourierLive(),
      plan: plan ?? const RefreshPlan(),
      timers: plan != null,
      wait: (Duration _) async {},
    );
  }

  /// The app is killed and starts again.
  Future<void> restart() async {
    await store.dispose();
    await boot();
    if (client.auth.user != null && await store.restore()) await idle();
  }

  Future<CourierStore> signIn(CheckCourier courier) async {
    final UserSession session = await server.signIn(this, courier);
    device = session.deviceUuid;
    await client.auth.signInUser(session);
    await store.signIn();
    await idle();
    return store;
  }

  Future<void> signOut() async {
    await store.signOut();
    await client.auth.signOutUser();
  }

  /// Until nothing is under way.
  Future<void> idle() async {
    for (var quiet = 0; quiet < 3;) {
      await Future<void>.delayed(const Duration(milliseconds: 1));
      quiet = store.refresher.running || store.sending ? 0 : quiet + 1;
    }
  }

  Future<void> refresh() async {
    await store.refresh();
    await idle();
  }

  /// The final answer to an action, or `null`: none yet.
  Future<ActionOutcome?> word(Future<QueuedAction> action) async {
    final ActionOutcome? o = await store.settled(await action);
    await idle();
    return o;
  }

  /// A request past the store, as another build of the app might send it.
  Future<({int status, Json body})> raw(
    String method,
    String path, {
    Json? data,
    String? key,
  }) async {
    final Response<Object?> r = await client.dio.request<Object?>(
      '/v1/courier/$path',
      data: data,
      options: Options(
        method: method,
        headers: <String, Object?>{'Idempotency-Key': ?key},
        validateStatus: (_) => true,
      ),
    );
    return (status: r.statusCode!, body: jsonOf(r.data) ?? <String, Object?>{});
  }

  /// The results of ops sent past the store.
  Future<List<Json>> ops(List<Json> ops, {DateTime? sentAt}) async {
    final ({int status, Json body}) r = await raw(
      'POST',
      'sync',
      data: <String, Object?>{
        'device_uuid': device,
        'sent_at': isoUtc(sentAt ?? now()),
        'ops': ops,
      },
    );
    return jsonListOf(jsonOf(r.body['data'])?['results']);
  }

  Json op(
    int seq,
    String type,
    String delivery, {
    String? id,
    Json payload = const <String, Object?>{},
    bool offline = false,
    Duration ago = Duration.zero,
  }) => <String, Object?>{
    'op_id': id ?? uuidV7(now()),
    'seq': seq,
    'type': type,
    'delivery_uuid': delivery,
    'occurred_at': isoUtc(now().subtract(ago)),
    'offline': offline,
    'payload': payload,
  };
}

/// [FakeCourierServer] as a [CheckServer].
class FakeCheckServer implements CheckServer {
  final FakeCourierServer fake = FakeCourierServer();
  final Map<int, Json> _settings = <int, Json>{};
  int _ids = 40;

  @override
  String get baseUrl => FakeCourierServer.baseUrl;
  @override
  HttpClientAdapter adapter() => FakeCourierAdapter(fake);
  @override
  DateTime now() => fake.now;

  @override
  Future<int> store([Json settings = const <String, Object?>{}]) async {
    final int id = ++_ids;
    _settings[id] = checkSettings(settings);
    if (settings['pickup_requires_ready'] == true) {
      fake.pickupRequiresReady = true;
    }
    return id;
  }

  @override
  Future<CheckCourier> courier(int store, String name) async {
    final FakeCourierAccount a = fake.addCourier(id: ++_ids, storeId: store);
    a.settings.addAll(<String, Object?>{
      for (final MapEntry<String, Object?> e in _settings[store]!.entries)
        if (e.key != 'pickup_requires_ready' && e.key != 'cash_limit')
          e.key: e.value,
    });
    fake.keepCash(a.id, limit: '${_settings[store]!['cash_limit']}');
    return CheckCourier(a.id, store);
  }

  @override
  Future<UserSession> signIn(CheckPhone phone, CheckCourier courier) async {
    if (fake.couriers[courier.id]!.blocked) {
      throw const ApiException(
        message: 'Hisobingiz bloklangan.',
        statusCode: 403,
        reason: 'account_blocked',
      );
    }
    final Set<String> known = _devices[courier.id] ??= <String>{};
    final String device = known.contains(phone.device)
        ? phone.device
        : uuidV7(DateTime.now()).replaceRange(14, 15, '4');
    known.add(device);
    return fake.session(courier.id, deviceUuid: device);
  }

  final Map<int, Set<String>> _devices = <int, Set<String>>{};

  @override
  Future<String> give(
    CheckCourier to, {
    bool cash = true,
    bool ready = true,
    bool paid = false,
    String fee = '0.00',
  }) async {
    final Json settings = _settings[to.store]!;
    return fake
        .addDelivery(
          courierId: to.id,
          state:
              (settings['offer_mode'] ?? 'offer') == 'offer' &&
                  fake.isOnShift(to.id)
              ? 'offered'
              : 'accepted',
          confirmation: '${settings['confirmation'] ?? 'none'}',
          cash: cash,
          paid: paid,
          ready: ready,
          cashToCollect: orderTotal,
          deliveryFee: fee,
        )
        .uuid;
  }

  @override
  Future<void> reassign(String delivery, CheckCourier to) async =>
      fake.reassign(delivery, to.id);
  @override
  Future<void> cancel(String delivery) async => fake.cancel(delivery);
  @override
  Future<void> receiveCash(CheckCourier from, String amount) async =>
      fake.receiveCash(from.id, amount);
  @override
  Future<void> payOutCash(CheckCourier to, String amount) async =>
      fake.payOutCash(to.id, amount);
  @override
  Future<void> foodBack(String delivery, {bool lost = false}) async =>
      fake.foodBack(delivery, lost: lost);
  @override
  Future<String> code(String delivery) async => fake.deliveries[delivery]!.code;
  @override
  Future<void> pass(String delivery, Duration d) async => fake.advance(d);
  @override
  Future<void> expireAccess(CheckCourier courier) async =>
      fake.expireAccess(courier.id);
  @override
  Future<void> passSinceRefresh(CheckCourier courier, Duration d) async =>
      fake.passSinceRefresh(courier.id, d);
  @override
  Future<void> block(CheckCourier courier) async => fake.block(courier.id);
  @override
  Future<void> unblock(CheckCourier courier) async => fake.unblock(courier.id);
  @override
  Future<void> closeSessions(CheckCourier courier) async =>
      fake.revoke(courier.id);
  @override
  Future<void> revokeDevice(CheckPhone phone, CheckCourier courier) async {
    fake.revokeDevice(courier.id, phone.device);
    _devices[courier.id]!.remove(phone.device);
  }

  @override
  Future<void> appOn(int store, {required bool on}) async {
    for (final FakeCourierAccount a in fake.couriers.values) {
      if (a.storeId == store) a.appOn = on;
    }
  }

  @override
  Future<void> minimumVersion(String? version) async {
    for (final FakeCourierAccount a in fake.couriers.values) {
      a.outdated = version != null;
    }
  }
}
