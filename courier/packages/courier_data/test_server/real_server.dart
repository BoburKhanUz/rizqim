import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:courier_data/courier_data.dart';
import 'package:dio/dio.dart';
import 'package:dio/io.dart';
import 'package:rizqim_api/rizqim_api.dart'
    show
        AccountSelectionRequiredException,
        PhoneLoginDevice,
        PhoneSignIn,
        RizqimClient,
        UserSession;

import '../test/support/server_check.dart';

/// Laravel as `courier/tool/server-check.sh` started it. The store's side is `staff.php` (a process of its own in the
/// same application) and the staff routes that exist.
class RealCheckServer implements CheckServer {
  RealCheckServer._(this.baseUrl, this._log, this._staff, this._answers);

  static Future<RealCheckServer> start() async {
    String need(String name) =>
        Platform.environment[name] ??
        (throw StateError(
          '$name is not set: run courier/tool/server-check.sh',
        ));
    final Process staff = await Process.start('php', <String>[
      need('COURIER_CHECK_STAFF'),
      need('COURIER_CHECK_BACKEND'),
    ]);
    unawaited(stderr.addStream(staff.stderr));
    final RealCheckServer s = RealCheckServer._(
      need('COURIER_CHECK_API'),
      File(need('COURIER_CHECK_LOG')),
      staff,
      StreamIterator<String>(
        staff.stdout.transform(utf8.decoder).transform(const LineSplitter()),
      ),
    );
    await s._answer();
    return s;
  }

  @override
  final String baseUrl;
  final File _log;
  final Process _staff;
  final StreamIterator<String> _answers;

  /// By id: the store's `branch` and dish (`variant`), and its manager's `token` and `telegram_id`.
  final Map<int, Json> stores = <int, Json>{};

  /// Where this run's phones begin: the files of `e2e/courier` meet one server, each with phones of its own.
  int _phones = 1 + Random().nextInt(60000);

  /// One phone, one address, as in life (127.0.0.0/8 is all this machine): the server's limits count by it.
  @override
  HttpClientAdapter adapter() {
    final int n = ++_phones;
    final InternetAddress mine = InternetAddress(
      '127.${1 + n ~/ 62500}.${n ~/ 250 % 250}.${n % 250 + 1}',
    );
    return IOHttpClientAdapter(
      createHttpClient: () => HttpClient()
        ..findProxy = ((_) => 'DIRECT')
        ..connectionFactory = (Uri url, String? _, int? _) =>
            Socket.startConnect(url.host, url.port, sourceAddress: mine),
    );
  }

  @override
  DateTime now() => DateTime.now().toUtc();
  String newKey() => uuidV7(now()).replaceRange(14, 15, '4');

  Future<Json> _answer() async {
    if (!await _answers.moveNext()) throw StateError('staff.php has stopped');
    final Json answer = jsonDecode(_answers.current) as Json;
    if (answer['ok'] != true) throw StateError('${answer['error']}');
    final Object? data = answer['data'];
    return data is Json ? data : <String, Object?>{};
  }

  Future<Json> staff(
    String command, [
    Json data = const <String, Object?>{},
  ]) async {
    _staff.stdin.writeln(jsonEncode(<String, Object?>{'do': command, ...data}));
    return _answer();
  }

  late final Dio _office = Dio(BaseOptions(baseUrl: baseUrl))
    ..httpClientAdapter = adapter();

  /// A request of whoever holds [token], past the courier app: the manager's panel, a Mini App. [key]: the
  /// `Idempotency-Key` of a write, a new one unless given.
  Future<({int status, Json body})> call(
    String? token,
    String method,
    String path, [
    Json? body,
    String? key,
  ]) async {
    final Response<Object?> r = await _office.request<Object?>(
      path,
      data: body,
      options: Options(
        method: method,
        headers: <String, Object?>{
          'Authorization': ?(token == null ? null : 'Bearer $token'),
          'Accept': 'application/json',
          if (method != 'GET') 'Idempotency-Key': key ?? newKey(),
        },
        validateStatus: (_) => true,
      ),
    );
    return (status: r.statusCode!, body: r.data! as Json);
  }

  /// A staff route, as the store's manager; the answer's `data`.
  Future<Object?> manager(
    int store,
    String method,
    String path, [
    Json? body,
  ]) async {
    final ({int status, Json body}) r = await call(
      stores[store]!['token']! as String,
      method,
      path,
      body,
    );
    if (r.status != 200) {
      throw StateError('$path: ${r.status} ${jsonEncode(r.body)}');
    }
    return r.body['data'];
  }

  @override
  Future<int> store([Json settings = const <String, Object?>{}]) async {
    final Json s = await staff('store', <String, Object?>{
      'settings': checkSettings(settings),
    });
    final int id = s['id']! as int;
    stores[id] = s;
    return id;
  }

  @override
  Future<CheckCourier> courier(int store, String name) async {
    final Json c = await staff('courier', <String, Object?>{
      'store': store,
      'name': name,
    });
    return CheckCourier(
      c['id']! as int,
      store,
      phone: c['phone']! as String,
      telegram: c['telegram_id']! as int,
    );
  }

  static PhoneLoginDevice deviceOf(CheckPhone phone) => PhoneLoginDevice(
    type: PhoneLoginDevice.courier,
    uuid: phone.device,
    name: 'Server check',
    platform: 'android',
    appVersion: phone.appVersion,
  );

  final Map<String, int> _asked = <String, int>{};

  /// As the app signs in: a code by SMS, the code back, and the account when the number has several.
  @override
  Future<UserSession> signIn(CheckPhone phone, CheckCourier courier) async {
    // Its own client: the sign-in is no part of what the two servers are compared by
    final RizqimClient c = RizqimClient(
      baseUrl: baseUrl,
      store: phone.secure,
      dio: Dio()..httpClientAdapter = adapter(),
      app: 'courier',
      appVersion: phone.appVersion,
    );
    final int before = _asked[courier.phone] ?? 0;
    await staff('pass_code_minute', <String, Object?>{'phone': courier.phone});
    await c.auth.remote.sendPhoneCode(courier.phone);
    _asked[courier.phone] = before + 1;
    final String code = await smsCode(courier.phone, before + 1);
    PhoneSignIn signedIn;
    try {
      signedIn = await c.auth.remote.verifyPhoneCode(
        phone: courier.phone,
        code: code,
        device: deviceOf(phone),
        account: 'staff',
        fleet: true,
      );
    } on AccountSelectionRequiredException catch (e) {
      signedIn = await c.auth.remote.selectPhoneAccount(
        selectionToken: e.selectionToken,
        userId: courier.id,
        device: deviceOf(phone),
      );
    }
    return signedIn.session;
  }

  /// The [n]th code texted to the number: the log is the SMS gateway here, a moment after the answer.
  Future<String> smsCode(String phone, int n) async {
    final RegExp line = RegExp(
      'SMS Mocked to ${RegExp.escape(phone)}: \\D*(\\d{6})',
    );
    for (var i = 0; i < 200; i++) {
      final List<RegExpMatch> all = line
          .allMatches(
            utf8.decode(await _log.readAsBytes(), allowMalformed: true),
          )
          .toList();
      if (all.length >= n) return all[n - 1].group(1)!;
      await Future<void>.delayed(const Duration(milliseconds: 25));
    }
    throw StateError('no SMS number $n in the log');
  }

  final Map<String, ({String order, int store})> _orders =
      <String, ({String order, int store})>{};

  @override
  Future<String> give(
    CheckCourier to, {
    bool cash = true,
    bool ready = true,
    bool paid = false,
    String fee = '0.00',
  }) async {
    final String uuid = await giveOrder(
      to,
      cash: cash,
      ready: ready,
      paid: paid,
      fee: fee,
    );
    final Json d = await staff('delivery_of', <String, Object?>{'order': uuid});
    _orders[d['uuid']! as String] = (order: uuid, store: to.store);
    return d['uuid']! as String;
  }

  /// [give] where the store may have no app, and so no delivery: the uuid of the order.
  Future<String> giveOrder(
    CheckCourier to, {
    bool cash = true,
    bool ready = true,
    bool paid = false,
    String fee = '0.00',
  }) async {
    final Json order = await staff('order', <String, Object?>{
      'store': to.store,
      'cash': cash,
      'ready': ready,
      'paid': paid,
      'fee': fee,
    });
    final String uuid = order['uuid']! as String;
    await _assign(uuid, to);
    return uuid;
  }

  /// The order of a delivery of [give].
  String orderOf(String delivery) => _orders[delivery]!.order;

  Future<void> _assign(String order, CheckCourier to) => manager(
    to.store,
    'POST',
    '/v1/orders/$order/assign-courier',
    <String, Object?>{'courier_id': to.id},
  );

  @override
  Future<void> reassign(String delivery, CheckCourier to) =>
      staff('reassign', <String, Object?>{..._of(delivery), 'courier': to.id});

  @override
  Future<void> cancel(String delivery) {
    final ({String order, int store}) o = _orders[delivery]!;
    return manager(
      o.store,
      'POST',
      '/v1/orders/${o.order}/status',
      const <String, Object?>{'status': 'canceled', 'reason': 'other'},
    );
  }

  Json _of(String delivery) => <String, Object?>{'delivery': delivery};

  @override
  Future<void> receiveCash(CheckCourier from, String amount) => manager(
    from.store,
    'POST',
    '/v1/dispatch/cash/${from.id}/receive',
    <String, Object?>{'counted_amount': amount},
  );
  @override
  Future<void> payOutCash(CheckCourier to, String amount) => manager(
    to.store,
    'POST',
    '/v1/dispatch/cash/${to.id}/payout',
    <String, Object?>{'amount': amount},
  );
  @override
  Future<void> foodBack(String delivery, {bool lost = false}) => manager(
    _orders[delivery]!.store,
    'POST',
    '/v1/dispatch/deliveries/$delivery/returned',
    <String, Object?>{
      'result': lost ? 'lost' : 'received',
      'note': lost ? 'Topilmadi' : null,
    },
  );

  @override
  Future<String> code(String delivery) async =>
      (await staff('code', _of(delivery)))['code']! as String;
  @override
  Future<void> pass(String delivery, Duration d) => staff(
    'pass',
    <String, Object?>{..._of(delivery), 'seconds': d.inSeconds},
  );
  @override
  Future<void> expireAccess(CheckCourier courier) =>
      staff('expire_access', <String, Object?>{'courier': courier.id});
  @override
  Future<void> passSinceRefresh(CheckCourier courier, Duration d) => staff(
    'pass_since_refresh',
    <String, Object?>{'courier': courier.id, 'seconds': d.inSeconds},
  );
  @override
  Future<void> block(CheckCourier courier) =>
      staff('block', <String, Object?>{'courier': courier.id});
  @override
  Future<void> unblock(CheckCourier courier) =>
      staff('unblock', <String, Object?>{'courier': courier.id});
  @override
  Future<void> closeSessions(CheckCourier courier) =>
      staff('close_sessions', <String, Object?>{'courier': courier.id});
  @override
  Future<void> revokeDevice(CheckPhone phone, CheckCourier courier) => staff(
    'revoke_device',
    <String, Object?>{'courier': courier.id, 'device': phone.device},
  );
  @override
  Future<void> appOn(int store, {required bool on}) =>
      staff('app_on', <String, Object?>{'store': store, 'on': on});
  @override
  Future<void> minimumVersion(String? version) =>
      staff('minimum', <String, Object?>{'version': version});

  Future<void> stop() async {
    await _staff.stdin.close();
    await _staff.exitCode;
    await _answers.cancel();
    _office.close(force: true);
  }
}
