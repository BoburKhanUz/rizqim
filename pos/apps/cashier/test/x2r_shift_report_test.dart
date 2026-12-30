import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_cashier/src/features/shift/z_close_page.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Wave X round 2: X and Z show, on screen and in print, the lines the server added: refunds of an earlier shift's
/// payments (`refunds.late`), QR refunds waiting for the provider (`refunds.pending_qr`; a warning before the Z,
/// never a block), bills closed with no payment (`discounts.complimentary`) and late payments (`late_payments`).
/// With nothing to tell (zeros; an older server sends no keys at all) nothing is shown or printed.
void main() {
  testWidgets(
    'nothing to tell: no section on the X, no line in print, no Z warning',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      await pumpHome(tester, p.h);
      await openSection(tester, 'Smena');
      await tapKey(tester, 'x-report');
      expect(find.text('Alohida qaydlar'), findsNothing);
      await tapButton(tester, 'Chop etish');
      expect(p.receipts.last, isNot(contains('ALOHIDA QAYDLAR')));
      await tapButton(tester, 'Yopish');
      await tapKey(tester, 'z-open');
      expect(find.byKey(const ValueKey<String>('z-pending-qr')), findsNothing);
    },
  );

  testWidgets(
    'the X shows late refunds, pending QR refunds, complimentary bills and late payments; the print carries them',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      p.backend
        ..lateRefunds = <String, Object?>{'count': 1, 'amount': '40000.00'}
        ..pendingQrRefunds = <String, Object?>{'count': 2, 'amount': '75000.00'}
        ..latePayments = <String, Object?>{
          'count': 3,
          'amount': '120000.00',
          'cash': '90000.00',
          'tips': '4000.00',
        };
      await pumpHome(tester, p.h);
      await openSection(tester, 'Smena');
      await tapKey(tester, 'x-report');

      expect(find.text('Alohida qaydlar'), findsOneWidget);
      expect(find.textContaining('Oldingi smenadan qaytarish'), findsOneWidget);
      expect(find.textContaining('QR qaytarish kutilmoqda'), findsWidgets);
      expect(find.textContaining("Kechikkan to'lovlar"), findsWidgets);
      expect(find.text(uzs(40000)), findsWidgets);
      expect(find.text(uzs(75000)), findsWidgets);
      expect(find.text(uzs(120000)), findsWidgets);
      // Wave L: the cash tips given with late money stand beside it
      expect(find.textContaining('naqd choy puli'), findsOneWidget);
      expect(find.text(uzs(4000)), findsOneWidget);
      expect(
        find.textContaining('kassadagi naqd hisobiga kirmaydi'),
        findsOneWidget,
      );

      await tapButton(tester, 'Chop etish');
      final String x = p.receipts.last;
      expect(x, contains('ALOHIDA QAYDLAR'));
      expect(x, contains('Oldingi smenadan qaytarish'));
      expect(x, contains('QR qaytarish kutilmoqda'));
      expect(x, contains("Kechikkan to'lovlar"));
      expect(x, contains('120 000'));
    },
  );

  testWidgets(
    'cash of deliveries staff carried themselves: who has it, on the X and in print',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      // Nobody yet: no line
      p.backend.selfDeliveryCash = <Map<String, Object?>>[];
      await pumpHome(tester, p.h);
      await openSection(tester, 'Smena');
      await tapKey(tester, 'x-report');
      expect(find.text('Alohida qaydlar'), findsNothing);
      await tapButton(tester, 'Yopish');

      p.backend.selfDeliveryCash = <Map<String, Object?>>[
        <String, Object?>{
          'user_id': 7,
          'name': 'Dilshod',
          'count': 2,
          'amount': '112000.00',
        },
      ];
      await tapKey(tester, 'x-report');
      expect(find.textContaining('Yetkazishdan naqd: Dilshod'), findsOneWidget);
      expect(find.text(uzs(112000)), findsOneWidget);
      expect(find.textContaining('Kassa hisobiga kirmagan'), findsOneWidget);
      await tapButton(tester, 'Chop etish');
      final String x = p.receipts.last;
      expect(x, contains('Yetkazishdan naqd: Dilshod'));
      expect(x, contains('112 000'));
    },
  );

  testWidgets(
    'a pending QR refund warns before the Z and does not block it: the shift closes and the Z print tells it',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      p.backend.pendingQrRefunds = <String, Object?>{
        'count': 1,
        'amount': '75000.00',
      };
      await pumpHome(tester, p.h);
      await openSection(tester, 'Smena');
      await tapKey(tester, 'z-open');
      expect(find.byType(ZClosePage), findsOneWidget);
      expect(
        find.byKey(const ValueKey<String>('z-pending-qr')),
        findsOneWidget,
      );
      expect(find.textContaining('Smenani yopish mumkin'), findsOneWidget);

      await enter(tester, 'denom-100000', '1');
      await tapKey(tester, 'z-close');
      await tester.pumpAndSettle();

      expect(p.state.shift, isNull, reason: 'the warning never blocks the Z');
      final String z = p.receipts.last;
      expect(z, contains('Z-HISOBOT'));
      expect(z, contains('ALOHIDA QAYDLAR'));
      expect(z, contains('QR qaytarish kutilmoqda'));
      await tester.pump(const Duration(seconds: 6));
    },
  );

  testWidgets(
    'a bill closed with no payment shows as "To\'lovsiz yopilgan (100%)"',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      final String uuid = p.state.seedOrder(
        lines: const <(int, String)>[(4, '3')],
      );
      expect(
        p.state.handleAsStaff(
          2,
          'POST',
          '/api/v1/pos/orders/$uuid/discount',
          <String, Object?>{
            'version': p.state.orders[uuid]!['version'],
            'kind': 'percent',
            'value': '100',
            'reason': 'Ega mehmoni',
          },
        ).status,
        200,
      );
      await pumpHome(tester, p.h);
      final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
      final PosBilling billing = await settle(
        tester,
        p.h.data.billing.createBills(uuid, version: order.version),
      );
      await settle(
        tester,
        p.h.data.billing.pay(
          billing.bills.single.uuid,
          tenders: const <PosTenderInput>[],
          shiftUuid: p.h.data.session.shift?.uuid,
        ),
      );
      await openSection(tester, 'Smena');
      await tapKey(tester, 'x-report');
      expect(find.textContaining("To'lovsiz yopilgan (100%)"), findsOneWidget);
      await tapButton(tester, 'Chop etish');
      expect(p.receipts.last, contains("To'lovsiz yopilgan (100%)"));
    },
  );
}
