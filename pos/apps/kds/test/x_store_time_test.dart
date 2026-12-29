import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/testing.dart';

import 'brand_ingredients_test.dart' show IngredientServer;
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

  // NR2 3: a tablet left on UTC whose hour was typed by hand to match the wall: 20:00 in Tashkent is 20:00Z to it
  group('a tablet whose clock is wrong', () {
    KdsHarness typed() {
      final KdsHarness h = KdsHarness(realtime: false)
        ..now = DateTime.utc(2026, 10, 22, 20);
      h.state
        ..now = (() => h.now.subtract(const Duration(hours: 5)))
        ..permissions = <String>['orders.view', 'stoplist.manage']
        ..addOrder(age: const Duration(minutes: 7));
      return h;
    }

    testWidgets("the clock on the board is the server's", (
      WidgetTester tester,
    ) async {
      final KdsHarness h = typed();
      await pumpBoard(tester, h);
      expect(find.text('20:00'), findsOneWidget);
      expect(find.text('01:00'), findsNothing);
      // The tickets keep their own reckoning
      expect(find.textContaining('19:53'), findsWidgets);
    });

    testWidgets('"Bugun oxirigacha" ends at the midnight that comes', (
      WidgetTester tester,
    ) async {
      final KdsHarness h = typed();
      final IngredientServer server = IngredientServer();
      h.backend.respond = server.call;
      await pumpBoard(tester, h);
      Future<DateTime> stop(String label) async {
        await tester.tap(
          find.byKey(const ValueKey<String>('ingredient-stop-open')),
        );
        await tester.pumpAndSettle();
        await tester.tap(
          find.descendant(
            of: find.byKey(const ValueKey<String>('ingredient-1')),
            matching: find.text('Tugadi'),
          ),
        );
        await tester.pumpAndSettle();
        await tester.tap(find.text(label));
        await tester.pump();
        await tester.tap(
          find.byKey(const ValueKey<String>('ingredient-confirm')),
        );
        await tester.pumpAndSettle();
        return DateTime.parse('${(server.lastBody! as Map)['until']}');
      }

      // 24:00 in Tashkent
      expect(
        (await stop('Bugun oxirigacha')).toUtc(),
        DateTime.utc(2026, 10, 22, 19),
      );
    });
  });
}
