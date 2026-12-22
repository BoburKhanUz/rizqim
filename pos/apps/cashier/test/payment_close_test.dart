import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_cashier/src/features/billing/payment_page.dart';
import 'package:rizqim_cashier/src/shell/routes.dart';

import 'support/harness.dart';
import 'support/p22.dart';
import 'support/wave4.dart';

/// The print fake: `printSale` awaits the read of the sale receipt and only queues the print job, so the slow part is
/// the read. Answers come without the embedded receipt (as when the server sends only `receipt_uuid`), and
/// `GET /pos/fiscal-receipts/{uuid}` waits until the test lets it go — the window between "the payment is known" and
/// "the page closes".
class _ReceiptGate extends Interceptor {
  Completer<void>? gate;
  int held = 0;

  static void _strip(Object? node) {
    if (node is Map) {
      final Object? fiscal = node['fiscal'];
      if (fiscal is Map && fiscal['receipt_uuid'] != null) {
        fiscal.remove('receipt');
      }
      node.values.forEach(_strip);
    } else if (node is List) {
      node.forEach(_strip);
    }
  }

  @override
  void onResponse(
    Response<dynamic> response,
    ResponseInterceptorHandler handler,
  ) {
    _strip(response.data);
    handler.next(response);
  }

  @override
  Future<void> onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    final Completer<void>? g = gate;
    if (g != null &&
        options.method == 'GET' &&
        options.uri.path.contains('/fiscal-receipts/')) {
      held++;
      await g.future;
    }
    handler.next(options);
  }
}

/// Review wave U (S3): a payment result closes the payment page itself — never a dialog standing over it — and from
/// the moment the result is known until the page is gone Esc, F1 and Ctrl+L do nothing.
void main() {
  /// The payment page of a fresh bill (509 000 so'm), pushed so that the test holds what the page returns.
  Future<(P22, String, Future<PaymentOutcome?>)> payment(
    WidgetTester tester, {
    _ReceiptGate? printer,
  }) async {
    final P22 p = P22();
    p.state.format = wave4Format();
    p.state.openShift();
    p.backend.useQr();
    acceptDisplay(p);
    if (printer != null) p.h.client.dio.interceptors.add(printer);
    final String uuid = p.state.seedOrder(tableId: 1, guests: 3);
    await pumpHome(tester, p.h, size: const Size(1280, 800));
    final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
    final PosBilling billing = await settle(
      tester,
      p.h.data.billing.createBills(uuid, version: order.version),
    );
    final PosOrder fresh = await settle(tester, p.h.data.orders.get(uuid));
    final Future<PaymentOutcome?> outcome = CashierRoutes.push<PaymentOutcome>(
      tester.element(find.byType(NavigationRail).first),
      PaymentPage(bill: billing.bills.single, order: fresh),
    );
    await tester.pumpAndSettle();
    expect(find.byType(PaymentPage), findsOneWidget);
    return (p, uuid, outcome);
  }

  /// A dynamic QR waiting for the customer; its uuid.
  Future<String> waitingQr(WidgetTester tester, P22 p) async {
    await pickTender(tester, 'QR');
    await tapKey(tester, 'qr-create');
    return '${p.backend.qrBackend!.qrs.values.single['uuid']}';
  }

  testWidgets(
    'a QR confirmed under an open dialog closes the dialog and the page and returns the outcome',
    (WidgetTester tester) async {
      final (P22 p, String order, Future<PaymentOutcome?> outcome) =
          await payment(tester);
      final String qr = await waitingQr(tester, p);

      // Any dialog opened from the page (manager approval, "QR hali kutilmoqda", the key list)
      final Future<bool?> dialog = showDialog<bool>(
        context: tester.element(find.byType(PaymentPage)),
        builder: (BuildContext _) =>
            const AlertDialog(key: ValueKey<String>('over-payment')),
      );
      await tester.pumpAndSettle();
      expect(
        find.byKey(const ValueKey<String>('over-payment')),
        findsOneWidget,
      );

      p.backend.confirmQr(qr);
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(p.backend.bills[order]!.single['status'], 'paid');
      expect(find.byKey(const ValueKey<String>('over-payment')), findsNothing);
      expect(find.byType(PaymentPage), findsNothing);
      expect(await dialog, isNull, reason: 'the dialog is dismissed');
      final PaymentOutcome? result = await outcome;
      expect(result, isNotNull);
      expect(result!.bill.uuid, p.backend.bills[order]!.single['uuid']);
      expect(result.orderClosed, isTrue);
      expect(p.receipts.last, contains('SOTUV CHEKI'));
    },
  );

  testWidgets(
    'Esc, F1 and Ctrl+L do nothing while the receipt prints after a QR payment; the page then returns the outcome',
    (WidgetTester tester) async {
      final _ReceiptGate printer = _ReceiptGate();
      final (P22 p, String order, Future<PaymentOutcome?> outcome) =
          await payment(tester, printer: printer);
      final String qr = await waitingQr(tester, p);
      bool done = false;
      PaymentOutcome? result;
      unawaited(
        outcome.then((PaymentOutcome? o) {
          done = true;
          result = o;
        }),
      );

      printer.gate = Completer<void>();
      p.backend.confirmQr(qr);
      await tester.pumpAndSettle();
      expect(p.backend.bills[order]!.single['status'], 'paid');
      expect(printer.held, 1, reason: 'the sale receipt is being read');
      expect(p.receipts, isEmpty, reason: 'the receipt is not printed yet');
      expect(find.byType(PaymentPage), findsOneWidget);

      await tester.sendKeyEvent(LogicalKeyboardKey.escape);
      await tester.pumpAndSettle();
      expect(find.byType(PaymentPage), findsOneWidget);
      expect(done, isFalse, reason: 'Esc must not leave with no outcome');

      // The back arrow of the page: the same
      await tester.pageBack();
      await tester.pumpAndSettle();
      expect(find.byType(PaymentPage), findsOneWidget);
      expect(done, isFalse);

      await tester.sendKeyEvent(LogicalKeyboardKey.f1);
      await tester.pumpAndSettle();
      expect(find.byType(ShortcutHelpDialog), findsNothing);

      await tester.sendKeyDownEvent(LogicalKeyboardKey.controlLeft);
      await tester.sendKeyEvent(LogicalKeyboardKey.keyL);
      await tester.sendKeyUpEvent(LogicalKeyboardKey.controlLeft);
      await tester.pumpAndSettle();
      expect(find.byType(PaymentPage), findsOneWidget);
      expect(done, isFalse);

      printer.gate!.complete();
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(find.byType(PaymentPage), findsNothing);
      expect(done, isTrue);
      expect(result, isNotNull);
      expect(result!.orderClosed, isTrue);
      expect(p.receipts.last, contains('SOTUV CHEKI'));
    },
  );
}
