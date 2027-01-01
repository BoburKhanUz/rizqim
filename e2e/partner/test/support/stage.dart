import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:dio/dio.dart';
import 'package:dio/io.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_api/rizqim_api.dart' show MemoryKeyValueStore;

typedef Json = Map<String, Object?>;

/// Waits for a state, never for a time: looks until [look] gives something other than null or false.
Future<T> until<T extends Object>(
  String what,
  FutureOr<T?> Function() look, {
  Duration most = const Duration(seconds: 20),
}) async {
  final Stopwatch watch = Stopwatch()..start();
  while (true) {
    final T? found = await look();
    if (found != null && found != false) return found;
    if (watch.elapsed > most) {
      throw StateError('not within ${most.inSeconds} s: $what');
    }
    await Future<void>.delayed(const Duration(milliseconds: 25));
  }
}

class Shop {
  Shop(Json j)
    : id = j['id']! as int,
      uuid = j['uuid']! as String,
      product = j['product']! as int,
      branches = (j['branches']! as List<Object?>).cast<int>(),
      variant = j['variant']! as String,
      customer = j['customer']! as String;

  final int id;

  /// How the customer's screens name the shop.
  final String uuid;
  final List<int> branches;

  /// Its one dish, sold in one size: [variant].
  final int product;
  final String variant;

  /// The token of the store's customer in the Mini App.
  final String customer;
}

class Person {
  Person(Json j, this.shop, this.name)
    : id = j['id']! as int,
      phone = j['phone']! as String;

  final int id;
  final Shop shop;
  final String name;
  final String phone;
}

/// A row of `order_alert_deliveries`.
typedef Delivery = ({
  String channel,
  int tier,
  int? seq,
  int? user,

  /// The branch's extra number it went to, by its place.
  int? extra,
  String? status,
});

/// What the customer sees of a shop in the Mini App: on its card, in its menu and at the checkout of an order to take away
/// and of one to be brought (`null`: the order would be taken; else the server's words).
typedef Storefront = ({
  bool card,
  bool menu,
  bool accepting,
  String? pickup,
  String? delivery,
});

/// The order and its alarm as the database has them.
class Books {
  Books(Json j)
    : order = j['order']! as String,
      payment = j['payment']! as String,
      accepted = j['accepted']! as int,
      _alert = j['alert'] as Json?;

  final String order;
  final String payment;

  /// How many times it was accepted.
  final int accepted;
  final Json? _alert;

  int get alert => _alert!['id']! as int;
  String get kind => _alert!['kind']! as String;
  String get state => _alert!['state']! as String;
  int get tier => _alert!['tier']! as int;
  int get rings => _alert!['rings']! as int;
  int get phonesAfter => _alert!['phones_after']! as int;
  String? get ackVia => _alert!['ack_via'] as String?;
  String? get ackReason => _alert!['ack_reason'] as String?;
  int? get ackedBy => _alert!['acked_by'] as int?;
  List<Delivery> get deliveries => <Delivery>[
    for (final Json d in (_alert!['deliveries']! as List<Object?>).cast<Json>())
      (
        channel: d['channel']! as String,
        tier: d['tier']! as int,
        seq: d['seq'] as int?,
        user: d['user'] as int?,
        extra: d['extra'] as int?,
        status: d['status'] as String?,
      ),
  ];
}

/// The stack that scripts/partner-e2e.sh started, as one test file sees it: the API over HTTP, the outside world's
/// notes, and the stage (`server/stage.php`), a process of this file's own.
class Stack {
  Stack._(this._process, this._answers);

  static String _need(String name) =>
      Platform.environment[name] ??
      (throw StateError('$name is not set: run scripts/partner-e2e.sh'));

  static final String api = _need('PARTNER_E2E_API');
  static final String live = _need('PARTNER_E2E_LIVE');
  static final String _outside = _need('PARTNER_E2E_OUTSIDE');

  static Future<Stack> open() async {
    final String deadEnd = _need('PARTNER_E2E_PROXY');
    final Process p = await Process.start(
      'php',
      <String>['server/stage.php', _need('PARTNER_E2E_BACKEND')],
      environment: <String, String>{
        for (final String name in const <String>['http_proxy', 'https_proxy'])
          for (final String n in <String>[name, name.toUpperCase()]) n: deadEnd,
        for (final String n in const <String>['no_proxy', 'NO_PROXY'])
          n: '127.0.0.1,localhost',
      },
    );
    unawaited(stderr.addStream(p.stderr));
    final Stack s = Stack._(
      p,
      StreamIterator<String>(
        p.stdout.transform(utf8.decoder).transform(const LineSplitter()),
      ),
    );
    await s._answer();
    return s;
  }

  final Process _process;
  final StreamIterator<String> _answers;
  final List<AppPhone> _phones = <AppPhone>[];
  final Dio _http = Dio(BaseOptions(validateStatus: (_) => true))
    ..httpClientAdapter = _adapter('127.0.0.1');

  Future<void> close() async {
    for (final AppPhone p in _phones) {
      await p.data.dispose();
    }
    await _process.stdin.close();
    await _process.exitCode;
    await _answers.cancel();
    _http.close();
  }

  // --- the stage ------------------------------------------------------------------------------------------------

  Future<Json> _answer() async {
    if (!await _answers.moveNext()) throw StateError('stage.php has stopped');
    final Json a = jsonDecode(_answers.current) as Json;
    if (a['ok'] != true) throw StateError('stage.php: ${a['error']}');
    return a['data']! as Json;
  }

  /// One at a time: the stage answers in order.
  Future<void> _last = Future<void>.value();
  Future<Json> _do(String command, [Json data = const <String, Object?>{}]) {
    final Future<Json> mine = _last.then((_) {
      _process.stdin.writeln(
        jsonEncode(<String, Object?>{'do': command, ...data}),
      );
      return _answer();
    });
    _last = mine.then<void>((_) {}, onError: (_) {});
    return mine;
  }

  Future<Shop> shop({
    String name = 'E2E Burger',
    int branches = 1,
    bool telegram = false,
  }) async => Shop(
    await _do('store', <String, Object?>{
      'name': name,
      'branches': branches,
      'telegram': telegram,
    }),
  );

  /// [branch]: the one the person works in; without it every branch.
  Future<Person> person(
    Shop shop,
    String name, {
    String role = 'manager',
    int? branch,
  }) async => Person(
    await _do('person', <String, Object?>{
      'store': shop.id,
      'name': name,
      'role': role,
      'branch': branch,
    }),
    shop,
    name,
  );

  /// The shop's couriers have the courier app, and at most [limit] of its cash.
  Future<void> couriersOn(Shop shop, {required String limit}) =>
      _do('couriers_on', <String, Object?>{'store': shop.id, 'limit': limit});

  /// The shop enters stock-ins from photos.
  Future<void> photosOn(Shop shop) =>
      _do('photos_on', <String, Object?>{'store': shop.id});

  /// The order's alarm (and its jobs in the queue) as if [d] had gone by, with everything that was due then done by the
  /// real worker.
  Future<void> pass(String order, Duration d) =>
      _do('pass', <String, Object?>{'order': order, 'seconds': d.inSeconds});

  /// As if [by] had asked for no code in the app for an hour.
  Future<void> forgetCodes(Person by) =>
      _do('forget_codes', <String, Object?>{'person': by.id});

  /// A phone number that is nobody's in RIZQIM.
  Future<String> number() async => (await _do('number'))['phone']! as String;

  /// The order, as it is, was placed so many days before.
  Future<void> daysAgo(String order, int days) =>
      _do('days_ago', <String, Object?>{'order': order, 'days': days});

  /// The branch's pause as if [d] had gone by. The branch stays closed until the [scheduler] has run.
  Future<void> pausePasses(int branch, Duration d) => _do(
    'pause_passes',
    <String, Object?>{'branch': branch, 'seconds': d.inSeconds},
  );

  /// The scheduler's run of [command].
  Future<void> scheduler(String command) =>
      _do('scheduler', <String, Object?>{'command': command});

  /// The worker has nothing of the order's alarm left to do now.
  Future<void> settled(String order) =>
      _do('settle', <String, Object?>{'order': order});

  Future<Books> books(String order) async =>
      Books(await _do('books', <String, Object?>{'order': order}));

  Future<String> miniApp(Person p) async =>
      (await _do('miniapp', <String, Object?>{'person': p.id}))['token']!
          as String;

  Future<String> operator() async =>
      (await _do('operator'))['token']! as String;

  /// The session of [cashier] at a till of the branch that is switched on.
  Future<String> till(int branch, Person cashier) async {
    final Json t = await _do('till', <String, Object?>{
      'store': cashier.shop.id,
      'branch': branch,
      'cashier': cashier.id,
    });
    final Json s = await call(
      'POST',
      'devices/${t['uuid']}/staff-session',
      token: t['token']! as String,
      data: <String, Object?>{'user_id': cashier.id, 'pin': t['pin']},
    );
    return s['token']! as String;
  }

  // --- the customer and the others, over HTTP ---------------------------------------------------------------------

  /// The `data` of a good answer of the API.
  Future<Json> call(
    String method,
    String path, {
    String? token,
    Object? data,
    Map<String, String> headers = const <String, String>{},
  }) async {
    final ({int status, Json body}) r = await send(
      method,
      path,
      token: token,
      data: data,
      headers: headers,
    );
    if (r.status >= 300) {
      throw StateError('$method $path: ${r.status} ${jsonEncode(r.body)}');
    }
    final Object? d = r.body['data'];
    return d is Json ? d : r.body;
  }

  Future<({int status, Json body})> send(
    String method,
    String path, {
    String? token,
    Object? data,
    Map<String, String> headers = const <String, String>{},
  }) async {
    final Response<Object?> r = await _http.request<Object?>(
      '$api/v1/$path',
      data: data,
      options: Options(
        method: method,
        headers: <String, Object?>{
          'Accept': 'application/json',
          if (token != null) 'Authorization': 'Bearer $token',
          ...headers,
        },
      ),
    );
    final Object? body = r.data;
    return (
      status: r.statusCode!,
      body: body is Json ? body : <String, Object?>{},
    );
  }

  /// The customer's checkout in the Mini App; the uuid of the order.
  Future<String> order(
    Shop shop, {
    int? branch,
    String pay = 'cash',
    bool delivery = false,
  }) async {
    final ({int status, Json body}) r = await checkout(
      shop,
      branch: branch,
      pay: pay,
      delivery: delivery,
    );
    if (r.status != 201) {
      throw StateError('the order: ${r.status} ${jsonEncode(r.body)}');
    }
    return (r.body['data']! as Json)['order_uuid']! as String;
  }

  /// The answer to the checkout, whatever it is.
  Future<({int status, Json body})> checkout(
    Shop shop, {
    int? branch,
    String pay = 'cash',
    bool delivery = false,
  }) => send(
    'POST',
    'orders',
    token: shop.customer,
    headers: <String, String>{'Idempotency-Key': random()},
    data: _cart(shop, branch: branch, pay: pay, delivery: delivery),
  );

  Json _cart(
    Shop shop, {
    required int? branch,
    required String pay,
    required bool delivery,
  }) => <String, Object?>{
    'store_id': shop.id,
    'type': delivery ? 'delivery' : 'pickup',
    if (branch != null || !delivery) 'branch_id': branch ?? shop.branches.first,
    if (delivery) ...<String, Object?>{
      'address': 'Amir Temur 1',
      'latitude': 41.312,
      'longitude': 69.241,
    },
    'payment_method': pay,
    'items': <Json>[
      <String, Object?>{'variant_id': shop.variant, 'quantity': 2},
    ],
  };

  /// The shop as the customer sees it now.
  Future<Storefront> storefront(Shop shop) async {
    final ({int status, Json body}) area = await send(
      'GET',
      'stores?lat=41.312&lng=69.241',
      token: shop.customer,
    );
    final Json card = (area.body['data']! as List<Object?>)
        .cast<Json>()
        .singleWhere(
          (Json s) => s['id'] == shop.uuid || s['uuid'] == shop.uuid,
        );
    final Json menu =
        (await call(
              'GET',
              'catalog?store_id=${shop.uuid}',
              token: shop.customer,
            ))['store']!
            as Json;
    Future<String?> refusal({required bool delivery}) async {
      final ({int status, Json body}) r = await send(
        'POST',
        'orders/preview',
        token: shop.customer,
        data: _cart(shop, branch: null, pay: 'cash', delivery: delivery),
      );
      return r.status < 300 ? null : '${r.body['message']}';
    }

    return (
      card: card['is_open']! as bool,
      menu: menu['is_open']! as bool,
      accepting: menu['accepting_orders'] as bool? ?? true,
      pickup: await refusal(delivery: false),
      delivery: await refusal(delivery: true),
    );
  }

  /// The customer pays in the Click app: Click's two requests to the webhook.
  Future<void> payByClick(String order) async {
    final Json forms = await _do('click', <String, Object?>{'order': order});
    for (final String step in const <String>['prepare', 'complete']) {
      final Json a = await call(
        'POST',
        'payments/click/webhook',
        data: forms[step],
      );
      if (a['error'] != 0) throw StateError('Click $step: $a');
    }
  }

  /// [by] presses "Qabul" under the order in the Telegram group.
  Future<void> acceptInTelegram(String order, Person by) async {
    final Json t = await _do('telegram', <String, Object?>{
      'order': order,
      'person': by.id,
    });
    await call(
      'POST',
      'telegram/webhook',
      data: t['update'],
      headers: <String, String>{
        'X-Telegram-Bot-Api-Secret-Token': t['secret']! as String,
      },
    );
  }

  // --- the outside world --------------------------------------------------------------------------------------------

  /// What Firebase and the SMS gateway were given for [to] so far, in order.
  Future<List<Json>> _given(String kind, String to) async {
    final Response<Object?> r = await _http.get<Object?>('$_outside/journal');
    final List<Json> all = (r.data! as List<Object?>).cast<Json>();
    for (final Json j in all) {
      if (j['kind'] == 'refused') throw StateError('outside.dart refused: $j');
    }
    return <Json>[
      for (final Json j in all)
        if (j['kind'] == kind && j['to'] == to) j['body']! as Json,
    ];
  }

  /// The texts of the messages to the number.
  Future<List<String>> sms(String phone) async => <String>[
    for (final Json m in await _given('sms', phone)) m['text']! as String,
  ];

  // --- the phones ---------------------------------------------------------------------------------------------------

  /// A phone with the partner app on which [person] signs in by the code of an SMS and hears the test alarm.
  Future<AppPhone> phone(Person person) async {
    final AppPhone p = AppPhone._(this, person);
    _phones.add(p);
    await p._signIn();
    return p;
  }
}

final Random _dice = Random.secure();
String random() => List<String>.generate(
  4,
  (_) => _dice.nextInt(1 << 32).toRadixString(16),
).join('-');

/// Stands for nginx, which gives the API and Reverb one address: the app is told Reverb's, and what it asks of the API is
/// connected to the API. Its requests leave from an address of the phone's own (127.0.0.0/8 is all this machine): the
/// server's limits count by it.
HttpClientAdapter _adapter(String from) => IOHttpClientAdapter(
  createHttpClient: () => HttpClient()
    ..findProxy = ((_) => 'DIRECT')
    ..connectionFactory = (Uri url, String? _, int? _) => Socket.startConnect(
      url.host,
      url.port == Uri.parse(Stack.live).port
          ? Uri.parse(Stack.api).port
          : url.port,
      sourceAddress: from,
    ),
);

/// The partner app without its screens: [PartnerData] with its real live channel. Its pushes wait at Firebase's
/// stand-in until [takePushes] hands them to the app, as Android does with an app that is not on the screen.
class AppPhone {
  AppPhone._(this._stack, this.person);

  final Stack _stack;
  final Person person;
  final String pushToken = 'e2e-${random()}';
  final String _address =
      '127.${2 + _dice.nextInt(250)}.${_dice.nextInt(250)}.${1 + _dice.nextInt(250)}';
  late final PartnerData data;
  int _taken = 0;

  Future<void> _signIn() async {
    data = PartnerData.connect(
      baseUrl: Stack.live,
      store: MemoryKeyValueStore(),
      appVersion: '1.0.0+15',
      deviceName: 'Phone of ${person.name}',
      dio: Dio()..httpClientAdapter = _adapter(_address),
    );
    await data.start();
    await _stack._do('forget_codes', <String, Object?>{
      'phone': person.phone,
      'address': _address,
    });
    final int before = (await _stack.sms(person.phone)).length;
    await data.session.sendCode(person.phone);
    final String text = await until('the SMS with the code', () async {
      final List<String> all = await _stack.sms(person.phone);
      return all.length > before ? all.last : null;
    });
    await data.session.verify(
      phone: person.phone,
      code: RegExp(r'\d{6}').firstMatch(text)!.group(0)!,
      pushToken: pushToken,
    );
    await data.refresh();
    if (data.session.stage != SessionStage.ready) {
      throw StateError('${person.name}: ${data.session.problem}');
    }
    // "Eshitdim"
    await data.alertSettings.confirmHeard();
    await until('the live channel of ${person.name}', () => data.live.isLive);
  }

  /// The app goes off the screen: no socket and no timer, only pushes. Completes when no read is under way any more:
  /// one that began on the screen would still learn of the next order.
  Future<void> inBackground() async {
    data.setForeground(false);
    await data.refresh();
  }

  String get token => data.client.auth.user!.accessToken;

  /// What Firebase has for this phone, of the event ('ring', 'stop', 'test').
  Future<List<Json>> pushes([String? event]) async => <Json>[
    for (final Json m in await _stack._given('push', pushToken))
      if (event == null || (m['data']! as Json)['event'] == event)
        <String, Object?>{...m['data']! as Json, 'android': m['android']},
  ];

  /// The numbers of the rings of the order's alarm that came here.
  Future<List<int>> rings(String order) async => <int>[
    for (final Json p in await pushes('ring'))
      if (p['order_uuid'] == order) int.parse(p['seq']! as String),
  ];

  /// The first push of [event] about the order's alarm (a `stop` names the alarm alone).
  Future<Json> push(String event, String order, {Duration? most}) async {
    final String alert = '${(await _stack.books(order)).alert}';
    return until(
      '$event of the order to ${person.name}',
      () async =>
          (await pushes(event))
              .where((Json p) => p['alert_id'] == alert)
              .firstOrNull,
      most: most ?? const Duration(seconds: 20),
    );
  }

  /// Android hands the app what came meanwhile.
  Future<void> takePushes() async {
    final List<Json> all = await pushes();
    for (final Json p in all.skip(_taken)) {
      await data.onPush(p);
    }
    _taken = all.length;
  }

  /// `ring` of the order's alarm in this phone's list; null: the alarm is not in it.
  Future<bool?> sounds(String order) async {
    final Json list = await _stack.call('GET', 'staff/alerts', token: token);
    for (final Json a in (list['alerts']! as List<Object?>).cast<Json>()) {
      if (a['order_uuid'] == order) return a['ring']! as bool;
    }
    return null;
  }

  /// The app shows the order's alarm.
  Future<OpenAlert> alarm(String order) => until(
    'the alarm in the app of ${person.name}',
    () => data.alarms.ofOrder(order),
  );

  /// The app shows it no more.
  Future<void> quiet(String order) => until(
    'the alarm closed in the app of ${person.name}',
    () => data.alarms.ofOrder(order) == null,
  );
}
