import 'dart:async';
import 'dart:convert';
import 'dart:math';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/src/models/json.dart' show Json, jsonOf;
import 'package:partner_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart' show MemoryKeyValueStore;

class CheckStore {
  const CheckStore(this.id, this.branches);
  final int id;
  final List<int> branches;
  int get branch => branches.first;
}

class CheckPerson {
  const CheckPerson(this.id, this.store, this.name, this.phone);
  final int id;
  final CheckStore store;
  final String name;
  final String phone;
}

/// How a scenario's order is paid.
enum CheckMoney {
  /// Cash at the door: new, waits for a decision.
  cash,

  /// Paid with keshbek: new, waits for a decision; the money goes back to the balance.
  keshbek,

  /// Paid online into the store's own account: accepted by the system, only has to be seen.
  online,
}

/// What a scenario of `server_scenarios.dart` needs of a server besides the app's own requests: the store, its people,
/// its customers and the clock. Two of them: [FakeCheckServer] over [FakePartnerServer], and Laravel (`test_server/`).
abstract class CheckServer {
  String get baseUrl;
  HttpClientAdapter adapter();
  DateTime now();

  /// A store with the app on.
  Future<CheckStore> store({int branches = 1});

  /// [branch]: the one the person works in; without it every branch. [phone]: the number of somebody else, the same
  /// person in another store.
  Future<CheckPerson> person(
    CheckStore store,
    String name, {
    String role = 'manager',
    int? branch,
    String? phone,
  });

  /// The code of the last SMS to the number.
  Future<String> smsCode(String phone);

  /// The minute between two codes is over (and the hour that has five), for the number, for the phones' addresses and
  /// for [by], who asks for a code to somebody else's number.
  Future<void> passCodeMinute(String phone, {CheckPerson? by});

  /// Somebody sets the status of a branch by hand (the panel).
  Future<void> setBranchStatus(int branch, String status);

  /// The till stops an ingredient the store's dish cannot be made without; the id of the entry.
  Future<int> stopIngredient(CheckStore store, int branch, String name);

  /// The time of the branch's pause is over, and the server has had its minute to open the branch.
  Future<void> passPause(int branch);

  /// A customer's order; its uuid.
  Future<String> order(
    CheckStore store, {
    int? branch,
    CheckMoney money = CheckMoney.cash,
    String type = 'delivery',
  });

  /// The customer (or the system) cancels it.
  Future<void> cancelled(String order);

  /// Time goes by for the order's alarm.
  Future<void> pass(String order, Duration d);

  /// How often the order was accepted, and whether its customer has the money back, by the server's own books.
  Future<({int accepted, String payment, bool returned})> books(String order);

  /// The access token's 15 minutes are over.
  Future<void> expireAccess(CheckPerson person);

  /// The time in which a spent refresh token still counts as a lost answer is over.
  Future<void> passRefreshRepeat(CheckPerson person);
  Future<void> appOn(CheckStore store, {required bool on});

  /// The store's couriers work with the courier app, and owe at most [limit] in cash.
  Future<void> couriersOn(CheckStore store, {required String limit});

  /// Somebody else of the store takes [amount] from the courier (the till, the panel).
  Future<void> receiveCash(CheckPerson courier, String amount);

  /// The store may enter stock-ins from photos, and has the ingredients of the two papers of the fake reader.
  Future<void> stockPhotosOn(CheckStore store, {bool on = true});

  /// The owner makes or changes an ingredient in the panel; [price]: of one [unit].
  Future<void> ingredient(
    CheckStore store,
    String name,
    String unit, {
    String? price,
  });

  /// The owner takes a permission from the managers of the store.
  Future<void> managersMayNot(CheckStore store, String permission);
}

/// The line between a phone and the server: it can be cut, or lose answers. Writes down what was answered.
class CheckLine implements HttpClientAdapter {
  CheckLine(this._inner);

  final HttpClientAdapter _inner;
  bool cut = false;

  /// The next answer to a path with this in it never arrives (the server has done the work).
  String? loses;

  /// After the lost answer nothing gets through any more.
  bool thenCut = false;

  /// What was answered, in order: `METHOD path`, and the status with the answer's [shapeOf].
  final List<({String route, String answer})> transcript =
      <({String route, String answer})>[];

  /// The status of every answer.
  final List<({String route, int status})> answers =
      <({String route, int status})>[];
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
        .replaceAll(RegExp(r'[0-9a-f]{8}-[0-9a-f-]{27}'), '<uuid>')
        .replaceAll(RegExp(r'/\d+(?=/|$)'), '/<id>');
    final String scope = options.uri.queryParameters['scope'] ?? '';
    final String route =
        '${options.method} $path${scope.isEmpty ? '' : '?$scope'}';
    answers.add((route: route, status: r.statusCode));
    if (r.statusCode == 304) {
      transcript.add((route: route, answer: _held[route] ?? '304'));
    } else {
      final String text = utf8.decode(bytes, allowMalformed: true);
      Object? body;
      try {
        body = jsonDecode(text);
      } on FormatException {
        body = 'not JSON';
      }
      // The whole row of the order, in a shape of its own: the app reads the order again instead
      if (path.endsWith('/assign-courier') &&
          body is Map &&
          r.statusCode < 300) {
        body = <String, Object?>{
          ...body.cast<String, Object?>(),
          'data': 'row',
        };
      }
      final String line =
          '${r.statusCode} ${const JsonEncoder.withIndent('  ').convert(shapeOf(body))}';
      if (options.method == 'GET' && r.statusCode == 200) _held[route] = line;
      transcript.add((route: route, answer: line));
    }
    final String? lost = loses;
    if (lost != null && path.contains(lost)) {
      loses = null;
      cut = thenCut;
      thenCut = false;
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
  // The app reads which fields were refused, never the words
  if (key == 'errors' && value is Map) {
    return value.keys.cast<String>().toList()..sort();
  }
  return switch (value) {
    // The whole rows of the account and of the store in the sign-in's answer: the app reads the id of the account and
    // takes everything else from the bootstrap
    final Map<Object?, Object?> m
        when m.containsKey('refresh_token') && m.containsKey('user') =>
      <String, Object?>{
        ...shapeOf(<String, Object?>{
              for (final MapEntry<Object?, Object?> e in m.entries)
                if (e.key != 'user' && e.key != 'store') '${e.key}': e.value,
            })!
            as Map<String, Object?>,
        for (final String k in const <String>['store', 'user'])
          k: shapeOf(<String, Object?>{
            for (final String x in const <String>['id', 'name', 'role'])
              if ((m[k]! as Map<Object?, Object?>).containsKey(x))
                x: (m[k]! as Map<Object?, Object?>)[x],
          }),
      },
    final Map<Object?, Object?> m => <String, Object?>{
      for (final String k in m.keys.cast<String>().toList()..sort())
        k: shapeOf(m[k], k),
    },
    // Every kind of row once: how many there are is the scenario's to say
    final List<Object?> l => <Object?>{
      for (final Object? v in l) jsonEncode(shapeOf(v)),
    }.map((Object? s) => jsonDecode(s! as String)).toList(),
    final String s when _meaning.contains(key) => s,
    final String s when _micro.hasMatch(s) => 'time',
    final String s when _whole.hasMatch(s) => 'time in seconds',
    final String s when _money.hasMatch(s) => 'money',
    String() => 'text',
    final num n when _meaning.contains(key) => n,
    num() => 'number',
    _ => value,
  };
}

/// What the scenarios' data decides, not the server's rules, and what the app does not read: the account and the store
/// of the sign-in (the app takes them from the bootstrap), the list of permissions, versions, texts for people.
const Set<String> _free = <String>{
  'code', 'permissions', 'store_name', 'zone_name', 'latitude', 'longitude', //
  'address', 'message', 'min_build', 'latest_build', 'update_url', 'app',
  'user_account', 'telegram_username', 'courier_type', 'next_cursor', 'text',
  'variant_name', 'modifiers', 'notes', 'platform', 'waiting_seconds',
};

const Set<String> _meaning = <String>{
  'status', 'state', 'kind', 'reason', 'type', 'payment_status', 'version', //
  'payment_method', 'tier', 'refund', 'refund_by', 'value', 'mode', 'role',
  'from_status', 'status_label', 'cancel_reason', 'kitchen_status', 'devices',
  'items_total', 'items_ready', 'ack_via', 'ack_reason', 'per_page', 'unit',
};
final RegExp _micro = RegExp(r'^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3,6}Z$');
final RegExp _whole = RegExp(r'^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\+00:00|Z)$');
final RegExp _money = RegExp(r'^-?\d+\.\d\d$');

/// One phone with the app's data layer on it: its disk, its clock and its line to the server.
class CheckPhone {
  CheckPhone(this.server, {this.name = 'Server check'})
    : line = CheckLine(server.adapter());

  final CheckServer server;
  final String name;
  final CheckLine line;
  final MemoryKeyValueStore disk = MemoryKeyValueStore();

  /// How far the phone's clock is ahead of the server's.
  Duration ahead = Duration.zero;
  late PartnerData data;

  /// The app starts.
  Future<PartnerData> boot() async {
    data = PartnerData.connect(
      baseUrl: server.baseUrl,
      store: disk,
      appVersion: '1.0.0+15',
      deviceName: name,
      dio: Dio()..httpClientAdapter = line,
      live: (_) => const NoPartnerLive(),
      timers: false,
      phoneClock: () => server.now().add(ahead),
      random: Random(7),
    );
    await data.start();
    return data;
  }

  /// The app is killed and starts again.
  Future<void> restart() async {
    await data.dispose();
    await boot();
    await data.refresh();
  }

  Future<PartnerData> signIn(CheckPerson person, {String? pushToken}) async {
    await askCode(person);
    final String code = await server.smsCode(person.phone);
    try {
      await data.session.verify(
        phone: person.phone,
        code: code,
        pushToken: pushToken,
      );
    } on AccountSelectionRequiredException catch (choice) {
      await data.session.chooseAccount(
        choice,
        userId: person.id,
        pushToken: pushToken,
      );
    }
    await data.refresh();
    return data;
  }

  Future<void> askCode(CheckPerson person) async {
    await server.passCodeMinute(person.phone);
    await data.session.sendCode(person.phone);
  }

  /// A request past the repositories, as another build of the app might send it.
  Future<({int status, Json body})> raw(
    String method,
    String path, {
    Json? data,
    String? token,
  }) async {
    final Response<Object?> r = await (Dio()..httpClientAdapter = line)
        .request<Object?>(
          '${server.baseUrl}/v1/$path',
          data: data,
          options: Options(
            method: method,
            headers: <String, Object?>{
              'Accept': 'application/json',
              'Authorization': 'Bearer ${token ?? this.token}',
            },
            validateStatus: (_) => true,
          ),
        );
    return (status: r.statusCode!, body: jsonOf(r.data) ?? <String, Object?>{});
  }

  String get token => data.client.auth.user!.accessToken;
}

/// One scenario on one server: its phones, closed at the end.
class CheckRun {
  CheckRun(this.server);

  final CheckServer server;
  final List<CheckPhone> phones = <CheckPhone>[];

  Future<CheckPhone> phone({String name = 'Server check'}) async {
    final CheckPhone p = CheckPhone(server, name: name);
    phones.add(p);
    await p.boot();
    return p;
  }

  /// A signed-in manager of the store's first branch.
  Future<CheckPhone> manager(
    CheckStore store, {
    String name = 'Ali',
    String? pushToken,
  }) async {
    final CheckPhone p = await phone(name: 'Phone of $name');
    await p.signIn(
      await server.person(store, name, branch: store.branch),
      pushToken: pushToken,
    );
    return p;
  }

  /// What every phone shows in the end; also so that no read is under way when the two servers are compared.
  Future<void> lastLook() async {
    for (final CheckPhone p in phones) {
      p.line.cut = false;
      await p.data.refresh();
    }
  }

  Future<void> close() async {
    for (final CheckPhone p in phones) {
      await p.data.dispose();
      p.line.close(force: true);
    }
  }
}

/// [FakePartnerServer] as a [CheckServer].
class FakeCheckServer implements CheckServer {
  final FakePartnerServer fake = FakePartnerServer(empty: true);

  @override
  String get baseUrl => FakePartnerServer.baseUrl;
  @override
  HttpClientAdapter adapter() => FakePartnerAdapter(fake);
  @override
  DateTime now() => fake.now;

  @override
  Future<CheckStore> store({int branches = 1}) async {
    final int id = fake.addStore().id;
    fake.addDish('Cheeseburger', storeId: id, variants: <String>['Regular']);
    return CheckStore(id, <int>[
      for (int i = 0; i < branches; i++)
        (fake.addBranch(storeId: id)
              ..open = null
              ..close = null)
            .id,
    ]);
  }

  @override
  Future<CheckPerson> person(
    CheckStore store,
    String name, {
    String role = 'manager',
    int? branch,
    String? phone,
  }) async {
    final FakeStaff s = fake.addStaff(
      name: name,
      role: role,
      storeId: store.id,
      branchId: branch,
      phone: phone,
    );
    return CheckPerson(s.id, store, name, s.phone);
  }

  @override
  Future<String> smsCode(String phone) async => fake.code;
  @override
  Future<void> passCodeMinute(String phone, {CheckPerson? by}) async {
    fake.passCodeMinute(phone);
    if (by != null) fake.smsSettings.passCodeMinute(by.id, phone);
  }

  @override
  Future<void> setBranchStatus(int branch, String status) async =>
      fake.branches[branch]!.status = status;
  @override
  Future<int> stopIngredient(CheckStore store, int branch, String name) async {
    fake.dishes.values
        .firstWhere((FakeDish d) => d.storeId == store.id)
        .needs
        .add(900);
    return fake
        .stop(StopSubject.ingredient, 900, branchId: branch, name: name)
        .id;
  }

  @override
  Future<void> passPause(int branch) async {
    fake.branches[branch]!.pausedUntil = fake.now;
    fake.advance(Duration.zero);
  }

  @override
  Future<String> order(
    CheckStore store, {
    int? branch,
    CheckMoney money = CheckMoney.cash,
    String type = 'delivery',
  }) async => fake
      .addOrder(
        storeId: store.id,
        branchId: branch ?? store.branch,
        type: OrderType.values.firstWhere((OrderType t) => t.wire == type),
        paymentMethod: switch (money) {
          CheckMoney.cash => 'cash',
          CheckMoney.keshbek => 'keshbek',
          CheckMoney.online => 'click',
        },
        refund: money == CheckMoney.online ? RefundRoute.storeOwn : null,
        total: '100000.00',
      )
      .uuid;

  @override
  Future<void> cancelled(String order) async =>
      fake.move(order, OrderStatus.canceled, reason: 'customer_request');
  @override
  Future<void> pass(String order, Duration d) async => fake.advance(d);

  @override
  Future<({int accepted, String payment, bool returned})> books(
    String order,
  ) async {
    final FakeOrder o = fake.orders[order]!;
    return (
      accepted: o.history.where((h) => h.to == OrderStatus.accepted).length,
      payment: o.paymentStatus,
      returned: o.paymentStatus == 'refunded',
    );
  }

  @override
  Future<void> expireAccess(CheckPerson person) async =>
      fake.expireAccess(person.id);
  @override
  Future<void> passRefreshRepeat(CheckPerson person) async =>
      fake.passRefreshRepeat(person.id);
  @override
  Future<void> appOn(CheckStore store, {required bool on}) async =>
      fake.stores[store.id]!.appOn = on;
  @override
  Future<void> couriersOn(CheckStore store, {required String limit}) async =>
      fake.stores[store.id]!
        ..courierApp = true
        ..courierCashLimit = _tiyin(limit);
  @override
  Future<void> receiveCash(CheckPerson courier, String amount) async =>
      fake.courierCash.update(
        courier.id,
        (int owes) => owes - _tiyin(amount),
        ifAbsent: () => -_tiyin(amount),
      );
  @override
  Future<void> stockPhotosOn(CheckStore store, {bool on = true}) async {
    fake.stores[store.id]!.stockPhoto = on;
    if (!fake.stockPhotos.ingredients.values.any(
      (FakeIngredient i) => i.storeId == store.id,
    )) {
      fake.stockPhotos.stockUp(storeId: store.id);
    }
  }

  @override
  Future<void> ingredient(
    CheckStore store,
    String name,
    String unit, {
    String? price,
  }) async {
    final FakeIngredient one = fake.stockPhotos.ingredients.values.firstWhere(
      (FakeIngredient i) => i.storeId == store.id && i.name == name,
      orElse: () =>
          fake.stockPhotos.addIngredient(name, unit, storeId: store.id),
    )..unit = unit;
    if (price != null) one.price = price;
  }

  @override
  Future<void> managersMayNot(CheckStore store, String permission) async {
    for (final FakeStaff s in fake.staff.values) {
      if (s.storeId == store.id && s.role == 'manager') {
        s.permissions = <String>{...s.permissions}..remove(permission);
      }
    }
  }

  static int _tiyin(String sum) => int.parse(sum.replaceFirst('.', ''));
}
