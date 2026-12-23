import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';
import 'support/order_helpers.dart';

/// The server ignores `restock` when voiding a sent line the kitchen has already cooked (`ready`/`served`):
/// the dish is written off as waste, so the void dialog offers the checkbox only while the line is still cooking.
void main() {
  final Finder restock = find.text('Taom pishmagan: qoldiqqa qaytarish');

  for (final (String status, bool offered) in const <(String, bool)>[
    ('sent', true),
    ('ready', false),
    ('served', false),
  ]) {
    testWidgets(
      'void dialog of a $status line: restock checkbox ${offered ? 'shown' : 'hidden'}',
      (WidgetTester tester) async {
        final CashierHarness h = CashierHarness();
        final String uuid = h.state.seedOrder(
          tableId: 1,
          lines: const <(int, String)>[(4, '3')],
          sent: true,
        );
        final Map<String, Object?> line = items(h.state.orders[uuid]!).single;
        line['kitchen_status'] = status;
        await pumpHome(tester, h);
        await openPlace(tester, '1-xona');

        await tester.tap(find.byKey(ValueKey<String>('item-${line['id']}')));
        await tester.pumpAndSettle();
        await tester.tap(buttonLabeled("O'chirish"));
        await tester.pumpAndSettle();

        // The dialog of a sent line is open either way
        expect(
          find.widgetWithText(ChoiceChip, 'Mehmon voz kechdi'),
          findsOneWidget,
        );
        expect(restock, offered ? findsOneWidget : findsNothing);
      },
    );
  }
}
