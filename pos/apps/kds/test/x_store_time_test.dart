import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/testing.dart';

import 'support/fake_kds.dart';
import 'support/helpers.dart';

/// N2, second round: every clock on the kitchen screen is the store's (as at the till), whatever zone the tablet is set to.
void main() {
  test("no screen takes a time in the tablet's zone", () {
    expect(deviceTimeOffenders(), isEmpty);
  });

  testWidgets('the clock and the accepted time are on the store clock', (
    WidgetTester tester,
  ) async {
    final KdsHarness h = KdsHarness(realtime: false)
      ..now = DateTime.utc(2026, 10, 22, 12);
    h.state.addOrder(age: const Duration(minutes: 7));
    await pumpBoard(tester, h);
    expect(find.text('17:00'), findsOneWidget); // 12:00 UTC in Tashkent
    expect(find.textContaining('16:53'), findsWidgets);
    expect(find.textContaining('11:53'), findsNothing);
  });

  testWidgets("the store's zone comes from the bootstrap", (
    WidgetTester tester,
  ) async {
    final KdsHarness h = KdsHarness(realtime: false)
      ..now = DateTime.utc(2026, 10, 22, 12);
    h.state
      ..timezone = 'Asia/Bishkek'
      ..stations = <Map<String, Object?>>[]
      ..addOrder();
    await pumpBoard(tester, h);
    await advance(tester, h, const Duration(seconds: 1));
    expect(find.text('18:00'), findsOneWidget);
  });
}
