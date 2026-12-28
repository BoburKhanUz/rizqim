import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:test/test.dart';

import 'support/harness.dart';

/// H2-P: "Ko'rdim" of the till for a paid online order. The answers are the contract's own
/// (`packages/api-spec/fixtures/partner/pos_alerts.*`).
Map<String, Object?> fixture(String name) => (jsonDecode(
  File('../../../packages/api-spec/fixtures/partner/$name.json')
      .readAsStringSync(),
) as Map<Object?, Object?>).cast<String, Object?>();

FakeResponse answerOf(String name) {
  final Map<String, Object?> f = fixture(name);
  return FakeResponse(f['status']! as int, f['response']);
}

FakeResponse refusal(int status, String reason) =>
    FakeResponse(status, <String, Object?>{
      'success': false,
      'message': 'x',
      'data': <String, Object?>{'reason': reason},
    });

void main() {
  late Harness h;
  late OnlineOrderRepository online;
  const String order = '5f0c7a52-8d1b-4a53-9a55-1c2f6f1a0002';

  setUp(() async {
    h = Harness();
    await h.signIn();
    online = OnlineOrderRepository(h.pos.http);
  });

  Future<PosOrderSeen> answered(FakeResponse r) {
    h.adapter.respond = (RequestOptions o) =>
        o.uri.path.contains('/order-alerts/') ? r : null;
    return online.seen(order);
  }

  test('the request and the answer of the contract', () async {
    expect(await answered(answerOf('pos_alerts.ack')), PosOrderSeen.done);
    final Map<String, Object?> request =
        fixture('pos_alerts.ack')['request']! as Map<String, Object?>;
    expect(h.last.method, request['method']);
    expect(h.last.uri.path, request['path']);
    expect(h.last.data, request['body']);
    expect(h.last.headers['Idempotency-Key'], matches(uuidV4));
  });

  test(
    'somebody was first, or the order was cancelled meanwhile: done',
    () async {
      for (final String name in <String>[
        'alerts.ack.repeated',
        'alerts.ack.late',
        'alerts.ack.void',
        'alerts.ack.system',
      ]) {
        expect(await answered(answerOf(name)), PosOrderSeen.done, reason: name);
      }
    },
  );

  test('nothing to answer from this till: gone, not an error', () async {
    for (final String name in <String>[
      'pos_alerts.ack.404.not_found',
      'pos_alerts.ack.422.decision_required',
      'error.403.partner_app_off',
      'error.403.forbidden',
    ]) {
      expect(await answered(answerOf(name)), PosOrderSeen.gone, reason: name);
    }
  });

  test('too many, a server error, a page of a Wi-Fi login: later', () async {
    for (final FakeResponse r in <FakeResponse>[
      answerOf('error.429.too_many_requests'),
      refusal(409, 'idempotency_conflict'),
      refusal(500, 'server_error'),
      refusal(503, 'maintenance'),
      const FakeResponse(200, '<html></html>'),
      const FakeResponse(200, <String, Object?>{
        'success': true,
        'message': '',
        'data': null,
      }),
    ]) {
      expect(await answered(r), PosOrderSeen.later, reason: '${r.status}');
    }
  });

  test('a lost answer never puts the till into the limited mode', () async {
    h.adapter.offline = true;
    expect(await online.seen(order), PosOrderSeen.later);
    expect(h.pos.connectivity.state.online, isTrue);
  });

  test('awaitsSeen: only when the server says so', () async {
    final FakeCashierBackend backend = FakeCashierBackend(h.state);
    backend.seedOnlineOrder(emit: false);
    backend.onlineOrders.single['status'] = 'accepted';
    final PosOpenOrder today = (await h.pos.orders.openOrders()).single;
    expect(today.awaitsSeen, isFalse);
    final Map<String, Object?> row = today.raw;
    bool awaits(Map<String, Object?> more) =>
        PosOpenOrder.fromJson(PosJson.of(<String, Object?>{...row, ...more}))
            .awaitsSeen;

    expect(awaits(const <String, Object?>{}), isFalse, reason: 'as today');
    expect(awaits(const <String, Object?>{'awaits_seen': true}), isTrue);
    for (final Object? other in <Object?>[false, null, 'yes', 1]) {
      expect(awaits(<String, Object?>{'awaits_seen': other}), isFalse);
    }
    // A till's own order has no alarm, whatever is written there
    expect(
      awaits(const <String, Object?>{'awaits_seen': true, 'online': null}),
      isFalse,
    );
  });
}
