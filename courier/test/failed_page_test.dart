import 'dart:convert';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/failed/failed_page.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

/// The courier's permissions, and the staff's route behind them.
void _allow(PhoneWorld w, List<String> permissions) {
  w.server.override = (RequestOptions o) {
    if (!o.uri.path.endsWith('/courier/me')) return null;
    final Map<String, Object?> data = w.server.fixtures.data('courier.me');
    (data['courier']! as Map<Object?, Object?>)['permissions'] = permissions;
    return FakeResponse(200, <String, Object?>{
      'success': true,
      'message': 'OK',
      'data': data,
    });
  };
  final FakeResponse? Function(RequestOptions)? before = w.server.onUnhandled;
  w.server.onUnhandled = (RequestOptions o) {
    final RegExpMatch? m = RegExp(
      r'/v1/dispatch/deliveries/([^/]+)/resolve-failure',
    ).firstMatch(o.uri.path);
    if (m == null) return before?.call(o);
    final Map<String, Object?> body = _wire(o);
    final FakeDelivery d = w.server.deliveries[m.group(1)]!;
    if (d.state != 'failed') {
      return FakePhoneLogin.refusal(409, 'not_failed');
    }
    body['decision'] == 'retry'
        ? w.server.retryFailed(d.uuid)
        : w.server.cancel(d.uuid);
    return FakeResponse(200, <String, Object?>{
      'success': true,
      'message': 'OK',
      'data': <String, Object?>{
        'uuid': d.uuid,
        'state': d.state,
        'version': d.version,
      },
    });
  };
}

/// The body as it leaves the phone.
Map<String, Object?> _wire(RequestOptions o) =>
    jsonDecode(jsonEncode(o.data)) as Map<String, Object?>;

RequestOptions _decision(PhoneWorld w) => w.server.requests.lastWhere(
  (RequestOptions o) => o.uri.path.endsWith('/resolve-failure'),
);

/// A failed delivery on the screen.
Future<FakeDelivery> _failed(WidgetTester tester, PhoneWorld w) async {
  final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
  await openFromList(tester, w, d);
  await tapKey(tester, 'detail-less');
  await tapKey(tester, 'failed-reason-wrong_address');
  await tapKey(tester, 'failed-send');
  await tapKey(tester, 'failed-sure');
  expect(d.state, 'failed');
  return d;
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  testWidgets('nobody opens: ten minutes first, then a reason and a question', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
    await openFromList(tester, w, d);
    await tapKey(tester, 'detail-less');
    expect(find.byType(FailedPage), findsOneWidget);
    expect(enabled(tester, 'failed-send'), isFalse);
    await tapKey(tester, 'failed-reason-absent');
    expect(enabled(tester, 'failed-send'), isFalse);
    expect(find.textContaining('10:00'), findsWidgets);
    await later(tester, w, const Duration(minutes: 9));
    expect(find.textContaining('1:00'), findsWidgets);
    expect(enabled(tester, 'failed-send'), isFalse);
    await later(tester, w, const Duration(minutes: 1, seconds: 1));
    expect(enabled(tester, 'failed-send'), isTrue);
    await tester.enterText(byKey('failed-note'), 'Uch marta chaqirdim');
    await tapKey(tester, 'failed-send');
    await tapKey(tester, 'sure-no');
    expect(w.store.pendingFor(d.uuid), isEmpty);
    expect(d.state, 'at_customer');
    await tapKey(tester, 'failed-send');
    await tapKey(tester, 'failed-sure');
    expect(d.state, 'failed');
    expect(w.server.applied.single.payload['reason'], 'absent');
    expect(w.server.applied.single.payload['note'], 'Uch marta chaqirdim');
    expect(find.byType(FailedPage), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('the calls made at the door are counted', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
    await openFromList(tester, w, d);
    await tapKey(tester, 'detail-call');
    await tapKey(tester, 'detail-less');
    await tapKey(tester, 'failed-call');
    await tapKey(tester, 'failed-reason-refused');
    await later(tester, w, const Duration(minutes: 11));
    await tapKey(tester, 'failed-send');
    await tapKey(tester, 'failed-sure');
    expect(w.server.applied.single.payload['call_attempts'], 2);
    await closeApp(tester, w);
  });

  testWidgets('on the way only a wrong address, without waiting', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
    await openFromList(tester, w, d);
    await tapKey(tester, 'detail-less');
    expect(byKey('failed-reason-absent'), findsNothing);
    await tapKey(tester, 'failed-reason-wrong_address');
    expect(enabled(tester, 'failed-send'), isTrue);
    await closeApp(tester, w);
  });

  testWidgets(
    'offline: shown at once, the wait of the return runs, sent later',
    (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await openFromList(tester, w, d);
      w.server.offline = true;
      await later(tester, w, const Duration(minutes: 11));
      await tapKey(tester, 'detail-less');
      await tapKey(tester, 'failed-reason-absent');
      await tapKey(tester, 'failed-send');
      await tapKey(tester, 'failed-sure');
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.failed);
      expect(byKey('detail-pending'), findsOneWidget);
      expect(enabled(tester, 'detail-main'), isFalse);
      await later(tester, w, const Duration(minutes: 21));
      expect(enabled(tester, 'detail-main'), isTrue);
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'return-sure');
      await reconnect(tester, w);
      expect(done(w), <String>['failed applied', 'returned applied']);
      await closeApp(tester, w);
    },
  );

  testWidgets(
    'the food goes back after twenty minutes, then the store decides',
    (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = await _failed(tester, w);
      expect(enabled(tester, 'detail-main'), isFalse);
      expect(find.textContaining('20:00'), findsWidgets);
      await later(tester, w, const Duration(minutes: 20, seconds: 1));
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'return-sure');
      expect(d.times['returned_at'], isNotNull);
      expect(byKey('detail-returned'), findsOneWidget);
      expect(byKey('detail-less'), findsNothing);
      await closeApp(tester, w);
    },
  );

  testWidgets('a refused wait says how long is left', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
    await work(tester, w);
    w.store.failed(d.uuid, reason: 'absent').ignore();
    await settle(tester);
    expect(w.store.delivery(d.uuid)!.state, DeliveryState.atCustomer);
    expect(find.textContaining('10:00'), findsOneWidget);
    await closeApp(tester, w);
  });

  group('who may decide a failure', () {
    testWidgets('a plain courier sees no such buttons', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      await _failed(tester, w);
      expect(byKey('resolve-retry'), findsNothing);
      expect(byKey('resolve-cancel'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('go again', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      _allow(w, <String>['deliveries.manage', 'orders.assign_courier']);
      final FakeDelivery d = await _failed(tester, w);
      expect(byKey('resolve-cancel'), findsNothing);
      final int version = d.version;
      await tapKey(tester, 'resolve-retry');
      expect(d.state, 'failed');
      await tapKey(tester, 'resolve-sure');
      expect(d.state, 'picked_up');
      expect(_wire(_decision(w)), <String, Object?>{
        'decision': 'retry',
        'cancel_reason': null,
        'version': version,
      });
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.pickedUp);
      await closeApp(tester, w);
    });

    testWidgets('cancel: the food then goes back', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      _allow(w, <String>['deliveries.manage', 'orders.cancel']);
      final FakeDelivery d = await _failed(tester, w);
      expect(byKey('resolve-retry'), findsNothing);
      await tapKey(tester, 'resolve-cancel');
      await tapKey(tester, 'sure-no');
      expect(w.count('/resolve-failure'), 0);
      await tapKey(tester, 'resolve-cancel');
      await tapKey(tester, 'resolve-sure');
      expect(d.state, 'canceled');
      expect(w.store.delivery(d.uuid)!.mustReturnFood, isTrue);
      expect(byKey('detail-main'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('no answer: said, and the same key when pressed again', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      _allow(w, <String>['orders.assign_courier', 'deliveries.manage']);
      final FakeDelivery d = await _failed(tester, w);
      w.server.fault('/resolve-failure', kind: FaultKind.noAnswer);
      await tapKey(tester, 'resolve-retry');
      await tapKey(tester, 'resolve-sure');
      expect(byKey('resolve-error'), findsOneWidget);
      expect(d.state, 'failed');
      final Object? key = _decision(w).headers['Idempotency-Key'];
      expect(key, isNotNull);
      await tapKey(tester, 'resolve-retry');
      await tapKey(tester, 'resolve-sure');
      expect(_decision(w).headers['Idempotency-Key'], key);
      expect(d.state, 'picked_up');
      await closeApp(tester, w);
    });
  });
}
