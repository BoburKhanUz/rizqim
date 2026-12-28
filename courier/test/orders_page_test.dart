import 'package:courier_data/testing.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/orders/history_page.dart';
import 'package:rizqim_courier/src/features/shift/routes.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  testWidgets('no shift: the way to it', (WidgetTester tester) async {
    final PhoneWorld w = phone(shift: false);
    await work(tester, w);
    await tapKey(tester, 'orders-to-shift');
    expect(w.services.tab.value, shiftRoute);
    await closeApp(tester, w);
  });

  testWidgets('what to do next is on top, what waits for the store below', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery accepted = w.server.addDelivery();
    final FakeDelivery door = w.server.addDelivery(state: 'at_customer');
    final FakeDelivery back = w.server.addDelivery(state: 'picked_up');
    w.server.cancel(back.uuid);
    await work(tester, w);
    double top(FakeDelivery d) =>
        tester.getTopLeft(byKey('orders-tile-${d.uuid}')).dy;
    expect(top(back), lessThan(top(door)));
    expect(top(door), lessThan(top(accepted)));
    // the money is on the tile
    expect(find.textContaining('85\u00a0000'), findsWidgets);
    await closeApp(tester, w);
  });

  testWidgets('an offer counts down in the list and leaves it', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    await work(tester, w);
    await tapKey(tester, 'offer-close');
    expect(byKey('orders-tile-${d.uuid}'), findsOneWidget);
    expect(find.textContaining('3:00'), findsOneWidget);
    await later(tester, w, const Duration(seconds: 60));
    expect(find.textContaining('2:00'), findsOneWidget);
    await later(tester, w, const Duration(seconds: 121));
    expect(byKey('orders-tile-${d.uuid}'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('a refusal that came later explains itself until it is seen', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
    await openFromList(tester, w, d);
    w.server.offline = true;
    await tapKey(tester, 'detail-main');
    await tapKey(tester, 'confirm-yes');
    await tapKey(tester, 'detail-main'); // back to the list
    w.server.reassign(d.uuid, botir);
    await reconnect(tester, w);
    expect(done(w), <String>['delivered rejected not_assigned']);
    final String opId = w.store.issues.single.opId;
    expect(byKey('issue-$opId'), findsOneWidget);
    expect(find.text(say(w, 'reason.not_assigned')), findsOneWidget);
    await tapKey(tester, 'issue-ok-$opId');
    expect(w.store.issues, isEmpty);
    expect(byKey('issue-$opId'), findsNothing);
    await closeApp(tester, w);
  });

  group('history', () {
    testWidgets('delivered and cancelled orders, without the customer', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await openFromList(tester, w, d);
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'confirm-yes');
      await tapKey(tester, 'detail-main');
      expect(byKey('orders-tile-${d.uuid}'), findsNothing);
      await tapKey(tester, 'orders-history');
      expect(byKey('history-${d.uuid}'), findsOneWidget);
      expect(find.textContaining('Naqd: 85'), findsOneWidget);
      expect(find.textContaining('Dilnoza'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('a cash order paid at the store: no cash was taken', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(
        state: 'at_customer',
        paid: true,
      );
      await openFromList(tester, w, d);
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'confirm-yes');
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'orders-history');
      expect(byKey('history-${d.uuid}'), findsOneWidget);
      expect(find.textContaining('Naqd: '), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('needs a connection, says so, and can be tried again', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      await work(tester, w);
      w.server.offline = true;
      await tapKey(tester, 'orders-history');
      expect(byKey('history-retry'), findsOneWidget);
      w.server.offline = false;
      await tapKey(tester, 'history-retry');
      expect(byKey('history-retry'), findsNothing);
      expect(find.byType(HistoryPage), findsOneWidget);
      expect(find.byType(CircularProgressIndicator), findsNothing);
      await closeApp(tester, w);
    });
  });
}
