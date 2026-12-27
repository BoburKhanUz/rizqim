import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Wave X round 2 (audit au1 F1): a cash debt repayment with no open shift is refused by the server
/// (409 `repayment_needs_shift`): the dialog keeps the server's words and leads to the shift page. A card repayment
/// needs no shift.
void main() {
  Future<(P22, String)> debtor(WidgetTester tester) async {
    final P22 p = P22();
    final String account = p.backend.seedAccount(
      name: 'Jamshid aka',
      limit: '2000000.00',
      debt: '850000.00',
    );
    await pumpHome(tester, p.h);
    await openSection(tester, 'Nasiya');
    await tester.tap(find.text('Jamshid aka'));
    await tester.pumpAndSettle();
    await tapButton(tester, "Qarz to'lovi");
    return (p, account);
  }

  testWidgets('cash with no open shift: the server\'s message stays in the dialog with "Smenani ochish", which opens the '
      'shift page; nothing is taken', (WidgetTester tester) async {
    final (P22 p, String account) = await debtor(tester);
    expect(p.state.shift, isNull);
    await enter(tester, 'tender-amount', '350000');
    await tapKey(tester, 'repay-submit');

    expect(
      find.byKey(const ValueKey<String>('repay-needs-shift')),
      findsOneWidget,
    );
    expect(
      find.textContaining('naqd pul ochiq smenali kassada qabul qilinadi'),
      findsOneWidget,
    );
    expect(p.backend.accounts[account]!['balance'], '850000.00');
    expect(p.receipts, isEmpty);
    expect(p.drawerKicks, 0);
    // The dialog is still there: the amount is not lost
    expect(find.byKey(const ValueKey<String>('repay-submit')), findsOneWidget);

    await tapKey(tester, 'repay-open-shift');
    expect(find.byType(AlertDialog), findsNothing);
    expect(find.byKey(const ValueKey<String>('shift-open')), findsOneWidget);
  });

  testWidgets('with the shift open the same cash repayment is taken', (
    WidgetTester tester,
  ) async {
    final (P22 p, String account) = await debtor(tester);
    await enter(tester, 'tender-amount', '350000');
    await tapKey(tester, 'repay-submit');
    expect(
      find.byKey(const ValueKey<String>('repay-needs-shift')),
      findsOneWidget,
    );
    p.state.openShift();
    await tapKey(tester, 'repay-submit');
    expect(p.backend.accounts[account]!['balance'], '500000.00');
    expect(p.drawerKicks, 1);
    await tester.pump(const Duration(seconds: 6));
  });
}
