import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_cashier/src/features/order/order_page.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// The papers of an order carry "#21" (the day's number), not its code: the same number is on the screens.
void main() {
  late P22 p;

  String seed(int number, {int? tableId, int guests = 0, bool sent = true}) {
    final String uuid = p.state.seedOrder(
      tableId: tableId,
      guests: guests,
      sent: sent,
    );
    p.state.orders[uuid]!['queue'] = <String, Object?>{'number': number};
    return uuid;
  }

  String code(String uuid) => '${p.state.orders[uuid]!['short_code']}';

  Finder inRow(String key, Finder what) =>
      find.descendant(of: find.byKey(ValueKey<String>(key)), matching: what);

  testWidgets('a takeaway: the list beside the map, the header, the bill', (
    WidgetTester tester,
  ) async {
    p = P22();
    final String uuid = seed(21);
    await pumpHome(tester, p.h);
    expect(inRow('untabled-$uuid', find.text('Raqam 21')), findsOneWidget);
    expect(
      inRow(
        'untabled-$uuid',
        find.textContaining('Olib ketish · #${code(uuid)}'),
      ),
      findsOneWidget,
    );

    await tapKey(tester, 'untabled-$uuid');
    final Finder bar = find.byType(AppBar);
    expect(
      find.descendant(of: bar, matching: find.text('Raqam 21 · Olib ketish')),
      findsOneWidget,
    );
    expect(
      find.descendant(of: bar, matching: find.textContaining('#${code(uuid)}')),
      findsOneWidget,
    );
    await tester.pageBack();
    await tester.pumpAndSettle();

    await openBilling(tester, uuid);
    expect(find.textContaining('raqam 21 · #${code(uuid)}'), findsOneWidget);
  });

  testWidgets('a table keeps its name first', (WidgetTester tester) async {
    p = P22();
    final String uuid = seed(7, tableId: 1, guests: 4);
    await pumpHome(tester, p.h);
    await openSection(tester, 'Navbat');
    expect(inRow('open-$uuid', find.text('1-xona')), findsOneWidget);
    expect(
      inRow('open-$uuid', find.textContaining('raqam 7 · #${code(uuid)}')),
      findsOneWidget,
    );
    await tapKey(tester, 'open-$uuid');
    final Finder bar = find.byType(AppBar);
    expect(
      find.descendant(of: bar, matching: find.text('1-xona')),
      findsOneWidget,
    );
    expect(
      find.descendant(
        of: bar,
        matching: find.textContaining('raqam 7 · #${code(uuid)}'),
      ),
      findsOneWidget,
    );
  });

  testWidgets('two orders at one table, and the order to merge with', (
    WidgetTester tester,
  ) async {
    p = P22();
    final String first = seed(7, tableId: 11, guests: 4);
    final String second = seed(8, tableId: 11, guests: 2);
    await pumpHome(tester, p.h);
    await tester.tap(find.text('Hovli · 1/3'));
    await tester.pumpAndSettle();
    await tester.tap(find.bySemanticsLabel(RegExp('^Tapchan 1, ')));
    await tester.pumpAndSettle();
    expect(find.text('Raqam 7 · 4 mehmon'), findsOneWidget);
    expect(find.textContaining('#${code(second)}'), findsOneWidget);
    await tester.tap(find.text('Raqam 7 · 4 mehmon'));
    await tester.pumpAndSettle();
    expect(tester.widget<OrderPage>(find.byType(OrderPage)).orderUuid, first);

    await tester.tap(find.byTooltip('Birlashtirish'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tapchan 1 · raqam 8'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Raqam 8, #${code(second)}'), findsOneWidget);
  });

  testWidgets('without a number everything is as before', (
    WidgetTester tester,
  ) async {
    p = P22();
    final String uuid = p.state.seedOrder(guests: 0);
    await pumpHome(tester, p.h);
    expect(inRow('untabled-$uuid', find.text('Olib ketish')), findsOneWidget);
    expect(find.textContaining('aqam'), findsNothing);
    await tapKey(tester, 'untabled-$uuid');
    expect(find.textContaining('aqam'), findsNothing);
  });

  testWidgets('a phone: the number first, nothing overflows', (
    WidgetTester tester,
  ) async {
    p = P22();
    final String uuid = seed(1021);
    // (the test font is about as wide as a real one at twice the size)
    const Size phone = Size(360, 740);
    const Size till = Size(1280, 800);
    await pumpHome(tester, p.h);

    Future<void> onPhone() async {
      setScreen(tester, phone);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    }

    Future<void> onTill() async {
      setScreen(tester, till);
      await tester.pumpAndSettle();
    }

    await onPhone();
    expect(inRow('untabled-$uuid', find.text('Raqam 1021')), findsOneWidget);
    await onTill();
    await openSection(tester, 'Navbat');
    await onPhone();
    expect(inRow('open-$uuid', find.text('Raqam 1021')), findsOneWidget);
    await onTill();
    await tapKey(tester, 'open-$uuid');
    await onPhone();
    expect(find.text('Raqam 1021 · Olib ketish'), findsOneWidget);
  });
}
