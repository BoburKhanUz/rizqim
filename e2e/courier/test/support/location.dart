import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:courier_data/courier_data.dart';
import 'package:dio/dio.dart';
import 'package:test/test.dart';

import 'stack.dart';

/// A point the phone took [ago] seconds ago, as the service keeps it (`track/TrackPoint.kt`).
class Fix {
  const Fix(
    this.lat,
    this.lng, {
    this.ago = 0,
    this.acc = 12,
    this.spd,
    this.hdg,
    this.bat = 64,
    this.mock = false,
  });

  final double lat;
  final double lng;
  final double ago;
  final double acc;
  final double? spd;
  final double? hdg;
  final int? bat;
  final bool mock;
}

/// The answer to a batch, as the service reads it: the status first, then `data` of a 200 (`IngestCodec.parseReply`).
typedef Reply = ({int status, Json data, String? reason});

/// The phone's location service (`courier/android/.../track`), which is Kotlin and runs beside the app: the same bytes, the
/// same headers. [encode] is `IngestCodec.encode` and [send] is `HttpSender.postJson`, line by line: change them together.
class LocationService {
  LocationService(RealCheckServer server, {this.clockAhead = Duration.zero})
    : _http = Dio()..httpClientAdapter = server.adapter();

  final Dio _http;

  /// How wrong the phone's clock is.
  final Duration clockAhead;

  /// What the app gave the service last; `null`: it stopped it.
  Ingest? ingest;

  static String iso(DateTime t) =>
      '${t.toUtc().toIso8601String().substring(0, 23)}Z';

  static String encode(
    List<Fix> points,
    DateTime sentAt, {
    bool still = false,
  }) {
    final StringBuffer out = StringBuffer('{"points":[');
    for (final (int i, Fix p) in points.indexed) {
      if (i > 0) out.write(',');
      out
        ..write('{"t":"')
        ..write(
          iso(sentAt.subtract(Duration(milliseconds: (p.ago * 1000).round()))),
        )
        ..write('","lat":${p.lat.toStringAsFixed(6)}')
        ..write(',"lng":${p.lng.toStringAsFixed(6)}')
        ..write(',"acc":${p.acc.toStringAsFixed(1)}');
      if (p.spd case final double v) {
        out.write(',"spd":${v.toStringAsFixed(1)}');
      }
      if (p.hdg case final double v) {
        out.write(',"hdg":${v.toStringAsFixed(0)}');
      }
      if (p.bat case final int v) out.write(',"bat":$v');
      if (p.mock) out.write(',"mock":true');
      out.write('}');
    }
    out.write(']');
    if (still) out.write(',"still":true');
    out.write(',"sent_at":"${iso(sentAt)}"}');
    return '$out';
  }

  Future<Reply> send(List<Fix> points, {bool still = false}) => post(
    ingest!.token,
    encode(points, DateTime.now().add(clockAhead), still: still),
  );

  Future<Reply> post(String token, String json) async {
    final List<int> plain = utf8.encode(json);
    final bool packed = plain.length >= 1024;
    final List<int> bytes = packed ? gzip.encode(plain) : plain;
    final Response<String> r = await _http.post<String>(
      ingest!.url,
      data: Stream<List<int>>.value(bytes),
      options: Options(
        headers: <String, Object?>{
          'Accept': 'application/json',
          'Authorization': 'Bearer $token',
          'Content-Type': 'application/json',
          'Content-Encoding': ?(packed ? 'gzip' : null),
          'Content-Length': bytes.length,
        },
        responseType: ResponseType.plain,
        validateStatus: (_) => true,
      ),
    );
    final Object? body = jsonDecode(r.data!);
    final Object? data = body is Json ? body['data'] : null;
    return (
      status: r.statusCode!,
      data: data is Json ? data : const <String, Object?>{},
      reason: data is Json ? data['reason'] as String? : null,
    );
  }

  /// One point, taken as open.
  Future<void> at(double lat, double lng) async {
    final Reply r = await send(<Fix>[Fix(lat, lng)]);
    expect(
      (r.status, r.data['accepted'], r.data['shift']),
      (200, 1, 'open'),
      reason: '${r.data} ${r.reason}',
    );
  }
}

/// What the customer's page knows of the courier: the order page's own code (`customer/miniapp`,
/// `services/orderTracking.ts`) in a process of its own, on the real answers.
class OrderPage {
  OrderPage._(this._node, this._lines);

  static Future<OrderPage> open(RealCheckServer server) async {
    final String root = Directory.current.uri.resolve('../../').toFilePath();
    final Process node = await Process.start('node', <String>[
      '${root}e2e/courier/tool/order_page.mjs',
      '${root}customer/miniapp',
      '${server.baseUrl}/v1',
    ]);
    // Its console, wanted only when it dies
    final StringBuffer said = StringBuffer();
    unawaited(node.stderr.transform(utf8.decoder).forEach(said.write));
    final StreamIterator<String> lines = StreamIterator<String>(
      node.stdout.transform(utf8.decoder).transform(const LineSplitter()),
    );
    if (!await lines.moveNext()) fail('order_page.mjs does not start: $said');
    return OrderPage._(node, lines);
  }

  final Process _node;
  final StreamIterator<String> _lines;

  /// What the page has after it asked, and what went over the line. [again]: it still has the answer before.
  Future<PageView> look(MiniApp who, String order, {bool again = false}) async {
    _node.stdin.writeln(
      jsonEncode(<String, Object?>{
        'token': who.token,
        'order': order,
        'after': again,
      }),
    );
    if (!await _lines.moveNext()) fail('order_page.mjs has stopped');
    final Json answer = jsonDecode(_lines.current) as Json;
    expect(answer['failed'], isNull);
    return PageView(answer['tracking']! as Json, answer['wire']! as Json);
  }

  Future<void> close() async {
    await _node.stdin.close();
    await _node.exitCode.timeout(
      const Duration(seconds: 10),
      onTimeout: () {
        _node.kill(ProcessSignal.sigkill);
        return -1;
      },
    );
    await _lines.cancel();
  }
}

class PageView {
  PageView(this.tracking, this.wire);

  final Json tracking;
  final Json wire;

  int get status => wire['status']! as int;

  /// The tag it asked with.
  String? get askedWith => wire['tag'] as String?;
  String get state => tracking['state']! as String;
  String? get courier => tracking['courierName'] as String?;
  Json? get position => tracking['position'] as Json?;
  Json? get pickup => tracking['pickup'] as Json?;
  int? get eta => tracking['etaMinutes'] as int?;
  int get nextPollMs => tracking['nextPollMs']! as int;
}

/// redis-geo as `server-check.sh --e2e` runs it, and the clock of what it holds.
class Geo {
  Geo(this._server);

  final RealCheckServer _server;
  final File _down = File(Platform.environment['COURIER_CHECK_GEO_DOWN']!);

  Future<ProcessResult> _cli(List<String> command) => Process.run(
    'redis-cli',
    <String>['-p', Platform.environment['REDIS_GEO_PORT']!, ...command],
    environment: <String, String>{
      'REDISCLI_AUTH': Platform.environment['REDIS_GEO_PASSWORD']!,
    },
  );

  Future<bool> get _answers async =>
      '${(await _cli(const <String>['ping'])).stdout}'.trim() == 'PONG';

  /// Gone: connections are refused.
  Future<void> down() async {
    _down.writeAsStringSync('');
    await _cli(const <String>['shutdown', 'nosave']);
    await until('redis-geo is gone', () async => !await _answers);
  }

  /// Back, and empty: it keeps nothing on disk.
  Future<void> up() async {
    if (_down.existsSync()) _down.deleteSync();
    await until('redis-geo is back', () => _answers);
  }

  /// There, but it does not answer until [thaw].
  Future<void> freeze() async {
    final String info =
        '${(await _cli(const <String>['info', 'server'])).stdout}';
    _pid = int.parse(RegExp(r'process_id:(\d+)').firstMatch(info)!.group(1)!);
    Process.killPid(_pid!, ProcessSignal.sigstop);
  }

  int? _pid;
  void thaw() {
    if (_pid case final int pid) Process.killPid(pid, ProcessSignal.sigcont);
    _pid = null;
  }

  /// As every test finds it, whatever the last one left: a server that has just missed it leaves it alone for 10 seconds.
  Future<void> restore() async {
    thaw();
    await up();
    await _server.staff('geo_back');
  }

  /// [d] goes by for the courier; nothing is heard of their phone meanwhile.
  Future<void> pass(CheckCourier courier, Duration d) => _server.staff(
    'geo_pass',
    <String, Object?>{'courier': courier.id, 'seconds': d.inSeconds},
  );

  /// The keys that are there of this courier.
  Future<List<Object?>> keysOf(CheckCourier courier) async =>
      (await _server.staff('geo_has', <String, Object?>{
            'courier': courier.id,
          }))['keys']!
          as List<Object?>;

  /// `courier:signals-sweep`, as the scheduler runs it every minute; what it said.
  Future<String> sweep() => artisan('courier:signals-sweep');

  Future<String> artisan(String line) async {
    final Json r = await _server.staff('artisan', <String, Object?>{
      'line': line,
    });
    expect(r['exit'], 0, reason: '${r['said']}');
    return r['said']! as String;
  }
}
