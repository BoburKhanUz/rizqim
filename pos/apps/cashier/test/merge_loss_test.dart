import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';
import 'support/order_helpers.dart';
import 'support/p22.dart' show uzs;

/// Wave L (finding 5): before two tables are merged the till names what the added one loses (its discount, a waived
/// service charge) and the new total; nothing about the question may stop the merge.
void main() {
  late CashierHarness h;
  late String kept;
  late String added;

  /// Tapchan 2 was promised 20% off and no service charge.
  void promised() {
    h = CashierHarness();
    kept = h.state.seedOrder(tableId: 1, guests: 4);
    added = h.state.seedOrder(
      tableId: 12,
      guests: 2,
      lines: const <(int, String)>[(4, '3')],
    );
    final Map<String, Object?> o = h.state.orders[added]!;
    o['discount_kind'] = 'percent';
    o['discount_value'] = '20.00';
    o['discount_reason'] = 'Ega ruxsati';
    (o['charges']! as Map<String, Object?>)['waived'] = <Object?>[
      'service_charge',
    ];
    h.state.touchOrder(o, 'discount');
  }

  Future<void> ask(WidgetTester tester) async {
    await pumpHome(tester, h);
    await openPlace(tester, '1-xona');
    await tester.tap(find.byTooltip('Birlashtirish'));
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('Tapchan 2'));
    await tester.pumpAndSettle();
  }

  int som(Object? v) => double.parse('$v').round();

  testWidgets(
    'the lost discount, the service charge and the new total are named',
    (WidgetTester tester) async {
      promised();
      final int discount = som(h.state.orders[added]!['discount']);
      final int before =
          som(h.state.orders[kept]!['total_price']) +
          som(h.state.orders[added]!['total_price']);
      await ask(tester);
      expect(discount, greaterThan(0));
      expect(
        find.text(
          "Uning chegirmasi bekor bo'ladi: ${uzs(discount)} (Ega ruxsati).",
        ),
        findsOneWidget,
      );
      expect(
        find.textContaining('Olib tashlangan xizmat haqi yana hisoblanadi: '),
        findsOneWidget,
      );
      expect(
        find.text('Hozir ikkalasi birga: ${uzs(before)}.'),
        findsOneWidget,
      );
      final String said = tester
          .widget<Text>(find.byKey(const ValueKey<String>('merge-total')))
          .data!;
      // Not yet merged
      expect(h.state.orders[added]!['status'], isNot('canceled'));

      await tester.tap(buttonLabeled('Birlashtirish'));
      await tester.pumpAndSettle();
      expect(h.state.orders[added]!['status'], 'canceled');
      expect(
        said,
        'Yangi jami: ${uzs(som(h.state.orders[kept]!['total_price']))}',
      );
    },
  );

  testWidgets('nothing is lost: only the totals', (WidgetTester tester) async {
    h = CashierHarness();
    h.state
      ..seedOrder(tableId: 1, guests: 4)
      ..seedOrder(tableId: 12, guests: 2);
    await ask(tester);
    expect(find.textContaining('bekor bo'), findsNothing);
    expect(find.textContaining('yana hisoblanadi'), findsNothing);
    expect(find.byKey(const ValueKey<String>('merge-total')), findsOneWidget);
  });

  testWidgets('an older server: the loss is read from the order itself', (
    WidgetTester tester,
  ) async {
    promised();
    h.state.tellsMergeLoss = false;
    await ask(tester);
    expect(
      find.textContaining("Uning chegirmasi bekor bo'ladi"),
      findsOneWidget,
    );
    expect(
      find.text('Olib tashlangan xizmat haqi yana hisoblanadi.'),
      findsOneWidget,
    );
    expect(find.text("Yangi jami birlashtirilgach ko'rinadi."), findsOneWidget);
  });

  testWidgets('no answer about the loss does not stop the merge', (
    WidgetTester tester,
  ) async {
    promised();
    h.adapter.holdPaths['/merge-preview'] = Completer<void>();
    await pumpHome(tester, h);
    await openPlace(tester, '1-xona');
    await tester.tap(find.byTooltip('Birlashtirish'));
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('Tapchan 2'));
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('Yangi jami hisoblanmoqda…'), findsOneWidget);
    await tester.pump(const Duration(seconds: 6));
    await tester.pumpAndSettle();
    expect(find.textContaining("ular o'tmaydi"), findsOneWidget);
    await tester.tap(buttonLabeled('Birlashtirish'));
    await tester.pumpAndSettle();
    expect(h.state.orders[added]!['status'], 'canceled');
  });
}
