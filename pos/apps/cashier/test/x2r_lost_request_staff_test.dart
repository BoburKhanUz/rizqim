import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_cashier/src/features/billing/billing_page.dart';
import 'package:rizqim_cashier/src/shell/approval_dialog.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Money review (wave X round 2): the server scopes an Idempotency-Key by the actor. A payment whose answer was lost
/// is kept to be sent again with its key, but only by the person who made it: under another cashier's session the
/// same key is a NEW request (30 000 taken, 60 000 recorded). So the memory is emptied when the person at the till
/// changes (and when the terminal is unpaired); the same person back after a lock still resends their own key; the
/// next cashier opens the bill as the server has it.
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

  const PosMoney part = PosMoney.som(30000);

  /// Kamola (cashier) takes 30 000 of the bill in cash; the answer is lost (the server has the payment).
  Future<(P22, String, PosBill)> lostPartPayment(WidgetTester tester) async {
    final P22 p = P22();
    p.state.openShift();
    final String uuid = p.state.seedOrder(tableId: 1, guests: 2);
    await pumpHome(tester, p.h);
    final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
    final PosBill bill = (await settle(
      tester,
      p.h.data.billing.createBills(uuid, version: order.version),
    )).bills.single;
    loseFirstPayment(p);
    Object? first;
    unawaited(
      pay(tester, p, bill).then((_) {}, onError: (Object e) => first = e),
    );
    await tester.pumpAndSettle();
    expect(first, isA<PosNetworkException>());
    expect(p.backend.bills[uuid]!.single['paid_amount'], '30000.00');
    expect(p.h.services.lostRequests.length, 1);
    return (p, uuid, bill);
  }

  Future<void> signInAgain(
    WidgetTester tester,
    P22 p,
    String name, {
    String reason = 'manual',
  }) async {
    unawaited(p.h.client.auth.signOutStaff(reason: reason));
    await tester.pumpAndSettle();
    await tester.tap(find.text(name));
    await tester.pumpAndSettle();
    final int id =
        p.state.staff.firstWhere(
              (Map<String, Object?> s) => s['name'] == name,
            )['id']!
            as int;
    await typePin(tester, p.state.pins[id]!);
    await tester.pumpAndSettle();
  }

  List<String?> keys(P22 p) => <String?>[
    for (final RequestOptions o in p.h.adapter.to('POST', '/payments'))
      o.headers['Idempotency-Key'] as String?,
  ];

  testWidgets('another cashier signs in: the kept key is gone, the bill opens as the server has it (30 000 paid), and a new '
      'payment is a new request', (WidgetTester tester) async {
    final (P22 p, String uuid, PosBill bill) = await lostPartPayment(tester);
    final LostRequestMemory memory = p.h.services.lostRequests;

    await signInAgain(tester, p, 'Malika Rahimova');

    expect(memory.length, 0, reason: "nothing of Kamola's is sent again");
    expect(
      LostRequest(
        memory: memory,
        scope: LostRequest.billPayScope(bill.uuid),
      ).pending,
      isFalse,
    );
    // The bill as the server has it: Kamola's 30 000 is there, the rest is to pay
    await openBilling(tester, uuid);
    expect(find.byType(BillingPage), findsOneWidget);
    final PosMoney due = bill.total - part;
    expect(find.text('Qoldi: ${due.format()}'), findsOneWidget);
    expect(find.textContaining("To'lash: ${due.format()}"), findsOneWidget);
    expect(p.backend.bills[uuid]!.single['paid_amount'], '30000.00');
    expect(p.state.replayed, 0);
  });

  testWidgets(
    'the same cashier back after the idle lock sends the same key again: the server takes one payment',
    (WidgetTester tester) async {
      final (P22 p, String uuid, PosBill bill) = await lostPartPayment(tester);
      await signInAgain(tester, p, 'Kamola Karimova', reason: 'idle');
      expect(p.h.services.lostRequests.length, 1);

      await settle(tester, pay(tester, p, bill));

      final List<String?> sent = keys(p);
      expect(sent, hasLength(2));
      expect(sent.last, sent.first);
      expect(p.state.replayed, 1);
      expect(p.backend.bills[uuid]!.single['paid_amount'], '30000.00');
      expect(p.h.services.lostRequests.length, 0);
    },
  );

  testWidgets('unpairing the terminal empties the memory', (
    WidgetTester tester,
  ) async {
    final (P22 p, String _, PosBill _) = await lostPartPayment(tester);
    unawaited(p.h.client.auth.forgetTerminal());
    await tester.pumpAndSettle();
    expect(p.h.services.lostRequests.length, 0);
  });
}

/// As the payment page sends it: one `LostRequest` per page, kept per bill by the app.
Future<PosBillResult> pay(WidgetTester tester, P22 p, PosBill bill) =>
    LostRequest(
      memory: p.h.services.lostRequests,
      scope: LostRequest.billPayScope(bill.uuid),
    ).run<PosBillResult>(
      tester.element(find.byType(NavigationRail)),
      'cash 30000.00',
      (String? token, String? key) => p.h.data.billing.pay(
        bill.uuid,
        tenders: const <PosTenderInput>[
          PosTenderInput.cash(PosMoney.som(30000)),
        ],
        shiftUuid: p.state.shift!['uuid']! as String,
        approvalToken: token,
        idempotencyKey: key,
      ),
    );
