import 'package:courier_data/testing.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/orders/routes.dart';
import 'package:rizqim_courier/src/features/shift/routes.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

Map<Object?, Object?> _lastBody(PhoneWorld w, String path) =>
    w.server.requests.lastWhere((o) => o.uri.path.endsWith(path)).data!
        as Map<Object?, Object?>;

Future<void> _open(WidgetTester tester, PhoneWorld w) async {
  await work(tester, w);
  await tapKey(tester, 'nav-$shiftRoute');
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  testWidgets('starts, and the server is told that offers can ring', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone(shift: false);
    await _open(tester, w);
    expect(byKey('shift-end'), findsNothing);
    await tapKey(tester, 'shift-start');
    expect(w.store.onShift, isTrue);
    expect(_lastBody(w, '/shift/start')['notifications_enabled'], isTrue);
    expect(byKey('shift-start'), findsNothing);
    expect(byKey('shift-end'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets(
    'does not start while an offer could not ring, and starts once repaired',
    (WidgetTester tester) async {
      final PhoneWorld w = phone(shift: false);
      w.notifications.appEnabled = false;
      await _open(tester, w);
      expect(enabled(tester, 'shift-start'), isFalse);
      expect(byKey('onboarding-signal-fix'), findsOneWidget);
      await tapKey(tester, 'onboarding-signal-fix');
      expect(device(w).notificationSettingsOpened, 1);
      expect(w.count('/shift/start'), 0);

      await lifecycle(tester, toBackground);
      w.notifications.appEnabled = true;
      await lifecycle(tester, toFront);
      expect(enabled(tester, 'shift-start'), isTrue);
      await tapKey(tester, 'shift-start');
      expect(w.store.onShift, isTrue);
      await closeApp(tester, w);
    },
  );

  testWidgets('a store that assigns only warns about the sound', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone(shift: false);
    w.server.couriers[sardor]!.settings['offer_mode'] = 'assign';
    w.notifications.appEnabled = false;
    await _open(tester, w);
    expect(byKey('onboarding-signal-fix'), findsOneWidget);
    await tapKey(tester, 'shift-start');
    expect(w.store.onShift, isTrue);
    expect(_lastBody(w, '/shift/start')['notifications_enabled'], isFalse);
    await closeApp(tester, w);
  });

  testWidgets('without a connection it is said and nothing is pretended', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone(shift: false);
    await _open(tester, w);
    w.server.offline = true;
    await tapKey(tester, 'shift-start');
    expect(w.store.onShift, isFalse);
    expect(byKey('shift-error'), findsOneWidget);
    w.server.offline = false;
    await tapKey(tester, 'shift-start');
    expect(w.store.onShift, isTrue);
    expect(byKey('shift-error'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('a shift opened meanwhile on another phone is offered here', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone(shift: false);
    await _open(tester, w);
    w.openShift(sardor, 'another-phone');
    await tapKey(tester, 'shift-start');
    expect(byKey('takeover-yes'), findsOneWidget);
    await tapKey(tester, 'takeover-yes');
    expect(w.store.onShift, isTrue);
    expect(w.store.shiftOnOtherDevice, isFalse);
    await closeApp(tester, w);
  });

  testWidgets('ends after one question', (WidgetTester tester) async {
    final PhoneWorld w = phone();
    await _open(tester, w);
    await tapKey(tester, 'shift-end');
    await tapKey(tester, 'sure-no');
    expect(w.count('/shift/end'), 0);
    await tapKey(tester, 'shift-end');
    await tapKey(tester, 'shift-end-sure');
    expect(w.store.onShift, isFalse);
    expect(byKey('shift-start'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('does not end with food on the way: the orders are named', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
    await _open(tester, w);
    await tapKey(tester, 'shift-end');
    expect(byKey('shift-end-sure'), findsNothing);
    expect(find.textContaining(d.json['order_code']! as String), findsWidgets);
    expect(w.count('/shift/end'), 0);
    await tapKey(tester, 'shift-blocked-ok');
    expect(w.services.tab.value, ordersRoute);
    await closeApp(tester, w);
  });

  testWidgets('the refusals of the server are explained', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await _open(tester, w);
    w.server.fault(
      '/shift/end',
      kind: FaultKind.status,
      fixture: 'courier.shift_end.409.active_deliveries',
    );
    await tapKey(tester, 'shift-end');
    await tapKey(tester, 'shift-end-sure');
    expect(find.textContaining('K7M2QX'), findsOneWidget);
    await tapKey(tester, 'shift-blocked-ok');
    await tapKey(tester, 'nav-$shiftRoute');

    w.server.fault(
      '/shift/end',
      kind: FaultKind.status,
      fixture: 'courier.shift_end.409.cash_in_hand',
    );
    await tapKey(tester, 'shift-end');
    await tapKey(tester, 'shift-end-sure');
    expect(find.textContaining('85\u00a0000'), findsOneWidget);
    expect(w.store.onShift, isTrue);
    await closeApp(tester, w);
  });

  testWidgets('the money still in hand is said before the shift ends', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    w.server.override = (o) {
      if (!o.uri.path.endsWith('/courier/me')) return null;
      final Map<String, Object?> data = w.server.fixtures.data('courier.me');
      data['cash'] = <String, Object?>{
        'balance': '120000.00',
        'held': '0.00',
        'limit': '0.00',
      };
      return FakeResponse(200, <String, Object?>{
        'success': true,
        'message': 'OK',
        'data': data,
      });
    };
    await _open(tester, w);
    await tapKey(tester, 'shift-end');
    expect(find.textContaining('120\u00a0000'), findsOneWidget);
    expect(byKey('shift-end-sure'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('a shift the store ended is explained', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await _open(tester, w);
    w.server.endShift(sardor);
    await reread(tester, w);
    expect(byKey('shift-start'), findsOneWidget);
    await closeApp(tester, w);
  });
}
