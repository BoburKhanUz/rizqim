import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_cashier/src/shell/approval_dialog.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Audit F7: the Idempotency-Key of a payment whose answer was lost lived in the payment page's own object: leaving
/// the page and coming back paid the same bill again under a new key.
void main() {
  /// The first payment reaches the server, its answer does not.
  void loseFirstPayment(P22 p) {
    var lose = true;
    p.h.adapter.respond = (RequestOptions o) {
      if (!lose || o.method != 'POST' || !o.uri.path.endsWith('/payments')) {
        return null;
      }
      lose = false;
      p.state.handle(
        o.method,
        o.uri.path,
        o.uri.queryParameters,
        o.data,
        (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
        idempotencyKey: o.headers['Idempotency-Key'] as String?,
      );
      throw DioException.connectionError(requestOptions: o, reason: 'lost');
    };
  }

  Future<PosBill> billOf(WidgetTester tester, P22 p, String uuid) async {
    final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
    return (await settle(
      tester,
      p.h.data.billing.createBills(uuid, version: order.version),
    )).bills.single;
  }

  testWidgets('the payment page is left and opened again: the same tender goes with the same key, the server '
      'takes one payment', (WidgetTester tester) async {
    final P22 p = P22();
    p.state.openShift();
    final String uuid = p.state.seedOrder(tableId: 1, guests: 2);
    await pumpHome(tester, p.h);
    final PosBill bill = await billOf(tester, p, uuid);
    loseFirstPayment(p);
    final BuildContext context = tester.element(find.byType(NavigationRail));

    // As the payment page builds it: one per page, kept per bill by the app
    LostRequest page() => LostRequest(
      memory: p.h.services.lostRequests,
      scope: LostRequest.billPayScope(bill.uuid),
    );
    Future<PosBillResult> pay(LostRequest lost, PosMoney amount) =>
        lost.run<PosBillResult>(
          context,
          'cash ${amount.toApiString()}',
          (String? token, String? key) => p.h.data.billing.pay(
            bill.uuid,
            tenders: <PosTenderInput>[PosTenderInput.cash(amount)],
            shiftUuid: p.state.shift!['uuid']! as String,
            approvalToken: token,
            idempotencyKey: key,
          ),
        );

    Object? first;
    unawaited(
      pay(page(), bill.total).then((_) {}, onError: (Object e) => first = e),
    );
    await tester.pumpAndSettle();
    expect(first, isA<PosNetworkException>());
    List<Object?> payments() =>
        p.backend.bills[uuid]!.single['payments']! as List<Object?>;
    expect(payments(), hasLength(1), reason: 'the server took it');

    // The cashier leaves the page and comes back: a new page object
    final LostRequest again = page();
    expect(again.pending, isTrue);
    final PosBillResult r = await settle(tester, pay(again, bill.total));
    expect(r.bill.dueAmount.isZero, isTrue);
    expect(payments(), hasLength(1));
    final List<RequestOptions> sent = p.h.adapter
        .to('POST', '/payments')
        .toList();
    expect(sent, hasLength(2));
    expect(sent[0].headers['Idempotency-Key'], isNotNull);
    expect(
      sent[1].headers['Idempotency-Key'],
      sent[0].headers['Idempotency-Key'],
    );
    // Answered: forgotten everywhere
    expect(page().pending, isFalse);
  });

  testWidgets('another tender for the same bill is a new request', (
    WidgetTester tester,
  ) async {
    final P22 p = P22();
    final LostRequestMemory memory = p.h.services.lostRequests;
    final String scope = LostRequest.billPayScope('b-1');
    await pumpHome(tester, p.h);
    final BuildContext context = tester.element(find.byType(NavigationRail));
    final List<String?> keys = <String?>[];
    Future<void> lose(String signature) async {
      try {
        await LostRequest(memory: memory, scope: scope).run<void>(
          context,
          signature,
          (String? token, String? key) async {
            keys.add(key);
            throw PosNetworkException(
              message: 'lost',
              idempotencyKey: key ?? 'k${keys.length}',
            );
          },
        );
      } on PosNetworkException {
        // lost
      }
    }

    await lose('cash 100');
    await lose('cash 100');
    await lose('card 100');
    expect(keys, <String?>[null, 'k1', null]);
  });
}
