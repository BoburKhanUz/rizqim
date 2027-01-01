import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_cashier/src/features/billing/cashier_ui.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Wave L (finding 6): the shift page and the X tell debts returned and booking advances apart from the takings, the
/// owner's money apart from the expenses, and their lines add up to the expected cash by hand.
void main() {
  testWidgets(
    'the shift page, the X and the slip: the lines of the drawer add up to the expected cash',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      Map<String, Object?> move(String type, String category, int som) =>
          <String, Object?>{
            'uuid': 'mv-$type-$category',
            'shift_uuid': p.state.shift!['uuid'],
            'type': type,
            'category': category,
            'amount': '$som.00',
            'note': null,
            'employee': null,
            'user': <String, Object?>{'id': 3, 'name': 'Kamola Karimova'},
            'approved_by': null,
            'created_at': '2026-11-14T05:00:00+00:00',
          };
      p.backend.movements.addAll(<Map<String, Object?>>[
        move('cash_in', 'change_fund', 370000),
        move('cash_in', 'courier', 45000),
        move('cash_out', 'courier', 15000),
        move('cash_out', 'utilities', 8000),
        move('purchase', 'bazaar', 60000),
        move('wage', 'daily_wage', 20000),
        move('cash_out', 'owner', 250000),
        move('cash_out', 'collection', 100000),
      ]);
      await pumpHome(tester, p.h, size: const Size(1280, 2400));
      await openSection(tester, 'Smena');

      final Finder drawer = find.byKey(const ValueKey<String>('shift-drawer'));
      expect(drawer, findsOneWidget);
      int byHand(Finder within) {
        int sum = 0;
        for (final AmountRow r in tester.widgetList<AmountRow>(
          find.descendant(of: within, matching: find.byType(AmountRow)),
        )) {
          if (r.label == 'Kutilgan naqd') {
            expect(sum, r.amount.tiyin, reason: 'added up with a pencil');
            return sum;
          }
          sum += r.negative ? -r.amount.tiyin : r.amount.tiyin;
        }
        fail('no expected cash');
      }

      expect(byHand(drawer), 62000 * 100);
      for (final (String label, int som) in <(String, int)>[
        ('Restoran egasiga berildi, xarajat emas', 250000),
        ('Inkassatsiya, xarajat emas', 100000),
        ('Kuryer puli qaytarildi, xarajat emas', 15000),
        ('Boshqa chiqim', 8000),
      ]) {
        final AmountRow row = tester
            .widgetList<AmountRow>(
              find.descendant(of: drawer, matching: find.byType(AmountRow)),
            )
            .singleWhere((AmountRow r) => r.label == label);
        expect(row.amount.tiyin, som * 100, reason: label);
      }

      await tapKey(tester, 'x-report');
      await tapButton(tester, 'Chop etish');
      final String slip = p.receipts.last;
      expect(slip, contains('Restoran egasiga berildi, xarajat'));
      expect(slip, contains('62 000'));
      expect(slip, isNot(contains('Naqd tushum')));
    },
  );
}
