import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:courier_data/courier_data.dart';
import 'package:dio/dio.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart' hide PosReasons;
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

import '../../../../courier/packages/courier_data/test/support/server_check.dart';
import '../../../../courier/packages/courier_data/test_server/real_server.dart';

export '../../../../courier/packages/courier_data/test/support/server_check.dart';
export '../../../../courier/packages/courier_data/test/support/server_scenarios.dart'
    show CheckRun;
export '../../../../courier/packages/courier_data/test_server/real_server.dart';

/// "Within N seconds": news that comes over the socket, not with the next read.
const Duration soon = Duration(seconds: 10);

/// A phone without a socket that reads by itself: the app's 15 seconds made short.
const RefreshPlan polling = RefreshPlan(
  liveInterval: Duration(seconds: 1),
  pollInterval: Duration(seconds: 1),
);

/// The app's own channel on the stack's Reverb.
CourierLiveChannel reverb(RizqimClient client) => PusherCourierLive(
  PusherClient(
    uri: realtimeUri(
      apiBaseUrl: client.dio.options.baseUrl,
      appKey: Platform.environment['COURIER_CHECK_REVERB_KEY']!,
      override: Platform.environment['COURIER_CHECK_REVERB_URL'],
      clientName: 'e2e-courier',
    ),
    headers: <String, String>{'Origin': originOf(client.dio.options.baseUrl)},
    connector: ioRealtimeConnector,
    backoff: Backoff.reconnect,
    authorize: client.channelAuth.current,
  ),
);

/// Waits until [now] says yes.
Future<void> until(
  String what,
  FutureOr<bool> Function() now, {
  Duration within = soon,
}) async {
  final Stopwatch watch = Stopwatch()..start();
  while (!await now()) {
    if (watch.elapsed > within) fail('not within $within: $what');
    await Future<void>.delayed(const Duration(milliseconds: 50));
  }
}

/// A Mini App: signed in with Telegram's launch data, a plain token.
class MiniApp {
  MiniApp._(this._server, this.token);

  static int _accounts = 0;

  /// Somebody nobody knows yet: Telegram's first launch makes the account.
  static Future<MiniApp> customer(RealCheckServer server, String name) =>
      open(server, 810000000 + ++_accounts, name);

  static Future<MiniApp> open(
    RealCheckServer server,
    int telegram,
    String name,
  ) async {
    final Json launch = await server.staff('launch', <String, Object?>{
      'telegram_id': telegram,
      'name': name,
    });
    final ({int status, Json body}) r = await server.call(
      null,
      'POST',
      '/v1/auth/telegram',
      <String, Object?>{
        'initData': launch['init_data'],
        'bot_username': launch['bot'],
      },
    );
    expect(r.status, 200, reason: '${r.body}');
    return MiniApp._(server, (r.body['data']! as Json)['token']! as String);
  }

  final RealCheckServer _server;
  final String token;

  Future<({int status, Json body})> call(
    String method,
    String path, [
    Json? body,
  ]) => _server.call(token, method, path, body);

  /// A delivery order of two burgers, paid in cash at the door.
  Future<String> order(int store, {double latitude = 41.312}) async {
    final Json s = _server.stores[store]!;
    final ({int status, Json body}) r = await call(
      'POST',
      '/v1/orders',
      <String, Object?>{
        'store_id': store,
        'type': 'delivery',
        'payment_method': 'cash',
        'address': 'Amir Temur 1',
        'apartment': '14',
        'floor': '3',
        'latitude': latitude,
        'longitude': 69.241,
        'items': <Json>[
          <String, Object?>{'variant_id': s['variant'], 'quantity': 2},
        ],
      },
    );
    expect(r.status, inInclusiveRange(200, 201), reason: '${r.body}');
    return (r.body['data']! as Json)['order_uuid']! as String;
  }

  /// The order as this account sees it in its list; `null`: it is not there.
  Future<Json?> sees(String order) async {
    final ({int status, Json body}) r = await call('GET', '/v1/orders');
    expect(r.status, 200, reason: '${r.body}');
    for (final Object? o in r.body['data']! as List<Object?>) {
      if ((o! as Json)['uuid'] == order) return o as Json;
    }
    return null;
  }
}

/// Telegram as `courier/tool/fake_telegram.php` keeps it: what the bot sent, and the buttons under it.
class Telegram {
  Telegram(this._server);

  final RealCheckServer _server;
  final File _sent = File(Platform.environment['COURIER_CHECK_TELEGRAM']!);

  late final Dio _http = Dio(BaseOptions(baseUrl: _server.baseUrl))
    ..httpClientAdapter = _server.adapter();
  int _updates = 0;

  /// The parameters of every call of the bot, the oldest first; of [method] alone.
  List<Json> _calls(Set<String> methods) => <Json>[
    for (final String line in _sent.readAsLinesSync())
      if (jsonDecode(line)
          case {'method': final String method, 'params': final Json params}
          when methods.contains(method))
        params,
  ];

  /// How many messages with [words] in them were sent to [chat].
  int count(int chat, String words) => _calls(const <String>{'sendMessage'})
      .where(
        (Json m) =>
            '${m['chat_id']}' == '$chat' && '${m['text']}'.contains(words),
      )
      .length;

  /// The newest message to [chat] with [words] in it, as it reads now; `null`: none was sent.
  ({String text, Map<String, String> buttons})? message(
    int chat,
    String words,
  ) {
    final Json? last = _calls(const <String>{'sendMessage', 'editMessageText'})
        .where((Json m) => '${m['chat_id']}' == '$chat')
        .where((Json m) => '${m['text']}'.contains(words))
        .lastOrNull;
    if (last == null) return null;
    final Object? markup = last['reply_markup'];
    final Object? keys = markup is String ? jsonDecode(markup) : markup;
    return (
      text: '${last['text']}',
      buttons: <String, String>{
        for (final Object? row
            in (keys as Json?)?['inline_keyboard'] as List<Object?>? ??
                const <Object?>[])
          for (final Object? b in row! as List<Object?>)
            if (b case {
              'text': final String text,
              'callback_data': final String data,
            })
              text: data,
      },
    );
  }

  /// [who] presses a button, as Telegram tells the server's webhook; the server's word for what came of it, and what
  /// the person was shown.
  Future<(String status, String shown)> press(int who, String data) async {
    final String id = 'press-${++_updates}-${_server.newKey()}';
    final Response<Object?> r = await _http.post<Object?>(
      '/v1/telegram/webhook',
      data: <String, Object?>{
        'update_id': _updates,
        'callback_query': <String, Object?>{
          'id': id,
          'from': <String, Object?>{'id': who, 'first_name': 'Tester'},
          'message': <String, Object?>{
            'message_id': 42,
            'chat': <String, Object?>{'id': who},
          },
          'data': data,
        },
      },
      options: Options(
        headers: <String, Object?>{
          'X-Telegram-Bot-Api-Secret-Token':
              Platform.environment['TELEGRAM_WEBHOOK_SECRET'],
        },
      ),
    );
    final Json shown = _calls(const <String>{'answerCallbackQuery'})
        .singleWhere((Json a) => a['callback_query_id'] == id);
    return ((r.data! as Json)['status']! as String, '${shown['text']}');
  }
}

/// The store's side, through the routes of the panel.
class Office {
  Office(this._server, this.store);

  final RealCheckServer _server;
  final int store;

  Future<Object?> call(String method, String path, [Json? body]) =>
      _server.manager(store, method, path, body);

  /// The answer whatever it is, of [token]'s holder (the manager unless given).
  Future<({int status, Json body})> send(
    String method,
    String path, {
    Json? body,
    String? token,
    String? key,
  }) => _server.call(
    token ?? _server.stores[store]!['token']! as String,
    method,
    path,
    body,
    key,
  );

  /// The courier's cash as the panel shows it; `null`: nothing is open with them and they left.
  Future<Json?> cashOf(CheckCourier courier) async {
    final List<Json> all =
        ((await call('GET', '/v1/dispatch/cash'))! as List<Object?>)
            .cast<Json>();
    for (final Json a in all) {
      if ((a['courier']! as Json)['id'] == courier.id) return a;
    }
    return null;
  }

  Future<Books> books() async =>
      Books(await _server.staff('books', <String, Object?>{'store': store}));

  /// The open issues of the couriers' phones.
  Future<List<Json>> issues() async {
    final Json page = (await call('GET', '/v1/dispatch/issues'))! as Json;
    return (page['issues']! as List<Object?>).cast<Json>();
  }

  /// Accepted, cooked and given to [to].
  Future<void> cookAndAssign(String order, CheckCourier to) async {
    for (final String status in <String>['accepted', 'preparing', 'ready']) {
      await call('POST', '/v1/orders/$order/status', <String, Object?>{
        'status': status,
      });
    }
    await call('POST', '/v1/orders/$order/assign-courier', <String, Object?>{
      'courier_id': to.id,
    });
  }

  /// The courier in the store's list of those on shift.
  Future<Json> live(CheckCourier courier) async => <Json>[
    for (final Object? c
        in (await call('GET', '/v1/dispatch/couriers/live'))! as List<Object?>)
      if (((c! as Json)['courier']! as Json)['id'] == courier.id) c as Json,
  ].single;

  /// A flag of this store, switched in the control centre.
  Future<void> flag(String name, {required bool on}) async {
    final Json operator = await _server.staff('operator');
    final ({int status, Json body}) r = await send(
      'PUT',
      '/v1/admin/system/feature-flags/$name/stores/$store',
      body: <String, Object?>{'active': on, 'reason': "Restoran so'radi"},
      token: operator['token']! as String,
    );
    expect(r.status, 200, reason: '${r.body}');
  }

  /// The delivery of [order] as the dispatcher sees it.
  Future<Json> delivery(String order) async {
    final Json page =
        (await call('GET', '/v1/dispatch/deliveries?order_uuid=$order'))!
            as Json;
    return (page['deliveries']! as List<Object?>).single! as Json;
  }

  /// A decision about the delivery of [order], with the version the dispatcher saw.
  Future<Object?> decide(String order, String what, Json body) async {
    final Json d = await delivery(order);
    return call(
      'POST',
      '/v1/dispatch/deliveries/${d['uuid']}/$what',
      <String, Object?>{...body, 'version': d['version']},
    );
  }
}

/// A store by the server's own books (`books` of `staff.php`).
class Books {
  Books(this._j);

  final Json _j;

  List<List<Object?>> _rows(String key) =>
      (_j[key]! as List<Object?>).cast<List<Object?>>();

  /// What the store owes RIZQIM and what it has there: type and sum.
  List<List<Object?>> get debt => _rows('debt');
  List<List<Object?>> get wallet => _rows('wallet');

  /// `type amount` of the courier's lines, the oldest first.
  List<String> linesOf(CheckCourier c) => <String>[
    for (final List<Object?> l in _rows('lines'))
      if (l[0] == c.id) '${l[1]} ${l[2]}',
  ];

  /// `direction source amount` of every hand-over, the oldest first.
  List<String> get handovers => <String>[
    for (final List<Object?> h in _rows('handovers')) h.join(' '),
  ];
  int get accounts => _j['accounts']! as int;

  /// The tills' movements of the couriers' cash, and those that no hand-over of the same sum stands beside.
  int get movements => _j['movements']! as int;
  int get unpaired => _j['unpaired']! as int;
  int get shifts => _j['shifts']! as int;

  /// How many times a courier was written down as having lost food.
  int get lost => _j['lost']! as int;
}

/// A till of the store as the cashier app has it (`pos_data`), paired by a code, a cashier at it. No live channel.
class Till {
  Till._(this._server, this.line, this._client, this.pos);

  static Future<Till> open(RealCheckServer server, int store) async {
    final Json made = await server.staff('till', <String, Object?>{
      'store': store,
    });
    final CheckLine line = CheckLine(server.adapter());
    final RizqimClient client = RizqimClient(
      baseUrl: server.baseUrl,
      store: MemoryKeyValueStore(),
      dio: Dio()..httpClientAdapter = line,
    );
    await client.auth.pairTerminal(made['code']! as String);
    await client.auth.signInStaff(
      userId: made['cashier']! as int,
      pin: made['pin']! as String,
    );
    final Till t = Till._(server, line, client, PosData(client));
    await t.pos.session.loadBootstrap();
    return t;
  }

  final RealCheckServer _server;
  final CheckLine line;
  final RizqimClient _client;
  final PosData pos;
  late String shift;

  bool get takesCouriersCash => pos.session.bootstrap!.features.courierApp;

  Future<void> openShift(int som) async =>
      shift = (await pos.shifts.open(openingCash: PosMoney.som(som))).uuid;

  Future<PosCourierAccount> accountOf(CheckCourier c) async =>
      (await pos.courierCash.accounts()).singleWhere(
        (PosCourierAccount a) => a.courierId == c.id,
      );

  Future<PosCourierHandover> receive(CheckCourier c, int som, {String? key}) =>
      pos.courierCash.receive(
        c.id,
        amount: PosMoney.som(som),
        shiftUuid: shift,
        idempotencyKey: key ?? _server.newKey(),
      );

  Future<PosCourierHandover> payOut(CheckCourier c, int som, {String? key}) =>
      pos.courierCash.payout(
        c.id,
        amount: PosMoney.som(som),
        shiftUuid: shift,
        idempotencyKey: key ?? _server.newKey(),
      );

  Future<PosShiftReport> x() async => (await pos.shifts.xReport(shift)).report!;

  /// Closes the shift with [thousands] notes of 1000 so'm counted in the drawer; its Z is the `summary`.
  Future<PosShift> z(int thousands) => pos.shifts.close(
    shift,
    countedBreakdown: <int, int>{1000: thousands},
    idempotencyKey: _server.newKey(),
  );

  Future<void> close() async {
    await pos.dispose();
    await _client.auth.dispose();
    line.close(force: true);
  }
}
