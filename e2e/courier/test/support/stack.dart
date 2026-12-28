import 'dart:async';
import 'dart:io';

import 'package:courier_data/courier_data.dart';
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
  MiniApp._(this._server, this._token);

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
  final String _token;

  Future<({int status, Json body})> call(
    String method,
    String path, [
    Json? body,
  ]) => _server.call(_token, method, path, body);

  /// A delivery order of two burgers, paid in cash at the door.
  Future<String> order(int store) async {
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
        'latitude': 41.312,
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

/// The store's side, through the routes of the panel.
class Office {
  Office(this._server, this.store);

  final RealCheckServer _server;
  final int store;

  Future<Object?> call(String method, String path, [Json? body]) =>
      _server.manager(store, method, path, body);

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
