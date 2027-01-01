import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math' show max;

import 'package:dio/dio.dart';
import 'package:dio/io.dart';
import 'package:partner_data/src/models/json.dart' show Json;

import '../test/support/server_check.dart';

/// Laravel as `partner/mobile/tool/server-check.sh` started it. The customers' and the clock's side is `staff.php`, a
/// process of its own in the same application.
class RealCheckServer implements CheckServer {
  RealCheckServer._(this.baseUrl, this._log, this._staff, this._answers);

  static Future<RealCheckServer> start() async {
    String need(String name) =>
        Platform.environment[name] ??
        (throw StateError(
          '$name is not set: run partner/mobile/tool/server-check.sh',
        ));
    final Process staff = await Process.start('php', <String>[
      'test_server/staff.php',
      need('PARTNER_CHECK_BACKEND'),
    ]);
    unawaited(stderr.addStream(staff.stderr));
    final RealCheckServer s = RealCheckServer._(
      need('PARTNER_CHECK_API'),
      File(need('PARTNER_CHECK_LOG')),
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
  int _phones = 0;

  /// One phone, one address, as in life (127.0.0.0/8 is all this machine): the server's limits count by it.
  @override
  HttpClientAdapter adapter() {
    final InternetAddress mine = InternetAddress(_address(++_phones));
    return IOHttpClientAdapter(
      createHttpClient: () => HttpClient()
        ..findProxy = ((_) => 'DIRECT')
        ..connectionFactory = (Uri url, String? _, int? _) =>
            Socket.startConnect(url.host, url.port, sourceAddress: mine),
    );
  }

  static String _address(int n) => '127.1.${n ~/ 250}.${n % 250 + 1}';

  @override
  DateTime now() => DateTime.now().toUtc();

  Future<Json> _answer() async {
    if (!await _answers.moveNext()) throw StateError('staff.php has stopped');
    final Json answer = jsonDecode(_answers.current) as Json;
    if (answer['ok'] != true) throw StateError('${answer['error']}');
    final Object? data = answer['data'];
    return data is Json ? data : <String, Object?>{};
  }

  Future<Json> _do(String command, Json data) async {
    _staff.stdin.writeln(jsonEncode(<String, Object?>{'do': command, ...data}));
    return _answer();
  }

  @override
  Future<CheckStore> store({int branches = 1}) async {
    final Json s = await _do('store', <String, Object?>{'branches': branches});
    return CheckStore(
      s['id']! as int,
      (s['branches']! as List<Object?>).cast<int>(),
    );
  }

  @override
  Future<CheckPerson> person(
    CheckStore store,
    String name, {
    String role = 'manager',
    int? branch,
    String? phone,
  }) async {
    final Json p = await _do('person', <String, Object?>{
      'store': store.id,
      'name': name,
      'role': role,
      'branch': branch,
      'phone': phone,
    });
    return CheckPerson(p['id']! as int, store, name, p['phone']! as String);
  }

  /// The last code texted to the number: the log is the SMS gateway here, a moment after the answer. A code is read
  /// once, so the next call waits for the next SMS.
  final Map<String, int> _read = <String, int>{};

  @override
  Future<String> smsCode(String phone) async {
    final RegExp line = RegExp(
      'SMS Mocked to ${RegExp.escape(phone)}: \\D*(\\d{6})',
    );
    final int wanted = (_read[phone] ?? 0) + 1;
    for (int i = 0; i < 400; i++) {
      final List<RegExpMatch> all = line
          .allMatches(
            utf8.decode(await _log.readAsBytes(), allowMalformed: true),
          )
          .toList();
      if (all.length >= wanted) {
        _read[phone] = all.length;
        return all.last.group(1)!;
      }
      await Future<void>.delayed(const Duration(milliseconds: 25));
    }
    throw StateError('no SMS number $wanted in the log');
  }

  @override
  Future<void> passCodeMinute(String phone, {CheckPerson? by}) =>
      _do('pass_code_minute', <String, Object?>{
        'phone': phone,
        'person': by?.id,
        'addresses': <String>[
          for (int n = max(1, _phones - 5); n <= _phones; n++) _address(n),
        ],
      });

  @override
  Future<void> setBranchStatus(int branch, String status) => _do(
    'branch_status',
    <String, Object?>{'branch': branch, 'status': status},
  );
  @override
  Future<int> stopIngredient(CheckStore store, int branch, String name) async =>
      (await _do('stop_ingredient', <String, Object?>{
            'store': store.id,
            'branch': branch,
            'name': name,
          }))['id']!
          as int;
  @override
  Future<void> passPause(int branch) =>
      _do('pass_pause', <String, Object?>{'branch': branch});

  @override
  Future<String> order(
    CheckStore store, {
    int? branch,
    CheckMoney money = CheckMoney.cash,
    String type = 'delivery',
  }) async =>
      (await _do('order', <String, Object?>{
            'store': store.id,
            'branch': branch ?? store.branch,
            'money': money.name,
            'type': type,
          }))['uuid']!
          as String;

  @override
  Future<void> cancelled(String order) =>
      _do('cancelled', <String, Object?>{'order': order});

  @override
  Future<void> pass(String order, Duration d) =>
      _do('pass', <String, Object?>{'order': order, 'seconds': d.inSeconds});

  @override
  Future<({int accepted, String payment, bool returned})> books(
    String order,
  ) async {
    final Json b = await _do('books', <String, Object?>{'order': order});
    return (
      accepted: b['accepted']! as int,
      payment: b['payment']! as String,
      // The whole balance the customer had before the order
      returned: (b['balance']! as num) == 100000,
    );
  }

  @override
  Future<void> expireAccess(CheckPerson person) =>
      _do('expire_access', <String, Object?>{'person': person.id});
  @override
  Future<void> passRefreshRepeat(CheckPerson person) =>
      _do('pass_refresh_repeat', <String, Object?>{'person': person.id});
  @override
  Future<void> stockPhotosOn(CheckStore store, {bool on = true}) =>
      _do('stock_photos_on', <String, Object?>{'store': store.id, 'on': on});
  @override
  Future<void> ingredient(
    CheckStore store,
    String name,
    String unit, {
    String? price,
  }) => _do('ingredient', <String, Object?>{
    'store': store.id,
    'name': name,
    'unit': unit,
    'price': price,
  });
  @override
  Future<void> managersMayNot(CheckStore store, String permission) => _do(
    'managers_may_not',
    <String, Object?>{'store': store.id, 'permission': permission},
  );
  @override
  Future<void> appOn(CheckStore store, {required bool on}) =>
      _do('app_on', <String, Object?>{'store': store.id, 'on': on});

  @override
  Future<void> couriersOn(CheckStore store, {required String limit}) =>
      _do('couriers_on', <String, Object?>{'store': store.id, 'limit': limit});
  @override
  Future<void> receiveCash(CheckPerson courier, String amount) => _do(
    'receive_cash',
    <String, Object?>{'courier': courier.id, 'amount': amount},
  );

  Future<void> stop() async {
    await _staff.stdin.close();
    await _staff.exitCode;
    await _answers.cancel();
  }
}
