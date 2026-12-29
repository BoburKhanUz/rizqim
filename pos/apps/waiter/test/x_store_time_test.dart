import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_waiter/src/shell/update_notice.dart';

import 'support/harness.dart';
import 'support/restaurant.dart';

/// N2, second round: every time on the waiter's phone is the store's (as at the till), whatever zone the phone is set to.
void main() {
  test("no screen takes a time in the phone's zone", () {
    expect(deviceTimeOffenders(), isEmpty);
  });

  test('the day an update notice is closed for is the store day', () {
    WaiterHarness();
    // 01:30 on the 23rd in Tashkent
    expect(updateDayKey(DateTime.utc(2026, 10, 22, 20, 30)), '2026-10-23');
  });

  testWidgets('a booking on the host desk is on the store clock', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness();
    RestaurantFake(h)
      ..addHostess()
      ..addBooking(
        name: 'Anvar',
        startsAt: DateTime.utc(2026, 10, 22, 15), // 20:00 in Tashkent
        guests: 6,
        tableId: 11,
      );
    await settle(tester, h.client.auth.pairTerminal('ABCD-EFGH'));
    await pumpWaiter(tester, h);
    await tester.tap(find.text(hostessName));
    await tester.pumpAndSettle();
    await typePin(tester, hostessPin);
    await tester.tap(find.text('Bronlar'));
    await tester.pumpAndSettle();
    expect(find.text('Anvar'), findsOneWidget);
    expect(find.text('20:00'), findsOneWidget);
  });

  testWidgets('"opened at" of an order is on the store clock', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness(); // 13:00 UTC, opened 1:35 before
    seedWaiterOrder(h, tableId: 1, lines: const <(int, String)>[(1, '2')]);
    await pumpHome(tester, h);
    await tester.tap(find.text('1-xona'));
    await tester.pumpAndSettle();
    expect(find.text('16:25 dan, 1:35'), findsOneWidget);
  });
}
