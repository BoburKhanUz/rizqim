import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/counter/counter_page.dart';
import 'package:rizqim_cashier/src/shell/staff_sign_in_screen.dart';

import 'support/harness.dart';
import 'support/look.dart';
import 'support/order_helpers.dart';
import 'support/p22.dart';

/// The quick counter when the money is taken and the fiscal receipt is late: the sale is done for the guest (number,
/// talon, change), the next one is served at once, and the sale waits for its receipt in "Navbat".
void main() {
  Finder key(String k) => find.byKey(ValueKey<String>(k));
  final Finder waits = key('counter-fiscal-wait');

  int talons(P22 p) =>
      p.receipts.where((String r) => r.contains('Navbat raqamingiz')).length;

  List<Map<String, Object?>> bills(P22 p) => <Map<String, Object?>>[
    for (final List<Map<String, Object?>> b in p.backend.bills.values) ...b,
  ];

  /// One dish, 10 000 so'm given for 5 000: the payment page waits for the receipt.
  Future<P22> paid(WidgetTester tester, {Size? size, bool cash = true}) async {
    final P22 p = await till(counter: true);
    p.backend.fiscalMode = FakeFiscalMode.pending;
    await pumpHome(tester, p.h, size: size ?? const Size(1280, 800));
    await section(tester, 'Tez kassa');
    await tester.tap(menuTile(1));
    await tester.pumpAndSettle();
    await tapKey(tester, 'counter-pay');
    if (cash) await enter(tester, 'tender-given', '10000');
    await tapKey(tester, 'payment-submit');
    expect(find.text('Fiskal chek kutilmoqda'), findsOneWidget);
    return p;
  }

  Future<void> esc(WidgetTester tester) async {
    await tester.sendKeyEvent(LogicalKeyboardKey.escape);
    await tester.pumpAndSettle();
  }

  final Map<String, Future<void> Function(WidgetTester)> ways =
      <String, Future<void> Function(WidgetTester)>{
        'Keyinroq': (WidgetTester t) => tapText(t, 'Keyinroq', contains: true),
        'Esc': esc,
        'the back arrow': (WidgetTester t) async {
          await t.pageBack();
          await t.pumpAndSettle();
        },
      };
  ways.forEach((String name, Future<void> Function(WidgetTester) leave) {
    testWidgets(
      'left with $name: paid, number, talon and change; no «To\'lash», no «Bekor qilish»',
      (WidgetTester tester) async {
        final P22 p = await paid(tester);
        await leave(tester);
        expect(find.byType(CounterPage), findsOneWidget);
        expect(find.text("To'lov kutilmoqda"), findsNothing);
        expect(key('counter-pay'), findsNothing);
        expect(key('counter-cancel'), findsNothing);
        expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
        expect(tester.widget<Text>(key('paid-change')).data, uzs(5000));
        expect(waits, findsOneWidget);
        expect(talons(p), 1);
        // Nothing was asked for again
        expect(bills(p).single['payments'], hasLength(1));
        expect(bills(p).single['status'], 'open');
      },
    );
  });

  testWidgets(
    'the next guest is served at once; the sale is found in «Navbat» by its number',
    (WidgetTester tester) async {
      final P22 p = await paid(tester);
      await esc(tester);
      // The next dish begins the next guest's cart
      await tester.tap(menuTile(1));
      await tester.pumpAndSettle();
      expect(find.text('Savat'), findsOneWidget);
      await tapKey(tester, 'counter-pay');
      await tapKey(tester, 'payment-submit');
      await esc(tester);
      expect(p.state.orders, hasLength(2));
      expect(bills(p), hasLength(2));
      for (final Map<String, Object?> b in bills(p)) {
        expect(b['payments'], hasLength(1));
      }
      expect(talons(p), 2);
      await tapKey(tester, 'counter-next');
      expect(find.text("Savat bo'sh"), findsOneWidget);

      await section(tester, 'Navbat');
      expect(find.text('Fiskal chek kutilmoqda (2)'), findsOneWidget);
      expect(find.textContaining('raqam 1'), findsOneWidget);
      expect(find.textContaining('raqam 2'), findsOneWidget);
      final String first = p.state.orders.keys.first;
      await tapKey(tester, 'fiscal-retry-$first');
      expect(p.state.orders[first]!['status'], 'delivered');
      expect(find.text('Fiskal chek kutilmoqda (1)'), findsOneWidget);
    },
  );

  testWidgets(
    'the receipt comes while the sale is on the screen: it is done as ever, no second talon',
    (WidgetTester tester) async {
      final P22 p = await paid(tester);
      await esc(tester);
      await tapKey(tester, 'counter-receipt');
      expect(
        find.textContaining('Fiskal chek hali tayyor emas'),
        findsOneWidget,
      );
      // It is not printed by itself: a copy is, from the closed orders
      expect(
        find.textContaining('nusxasi «Bugun yopilgan»dan chop etiladi'),
        findsOneWidget,
      );
      await tester.tapAt(const Offset(20, 20));
      await tester.pumpAndSettle();
      p.backend.issuePending();
      await tester.pump(const Duration(seconds: 20));
      await tester.pumpAndSettle();
      expect(waits, findsNothing);
      expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
      expect(p.state.orders.values.single['status'], 'delivered');
      expect(talons(p), 1);
      await tapKey(tester, 'counter-receipt');
      expect(find.textContaining('Fiskal belgi'), findsOneWidget);
    },
  );

  testWidgets(
    'the receipt comes after the next guest began: their cart is not touched',
    (WidgetTester tester) async {
      final P22 p = await paid(tester);
      await esc(tester);
      await tester.tap(menuTile(1));
      await tester.pumpAndSettle();
      p.backend.issuePending();
      await tester.pump(const Duration(seconds: 20));
      await tester.pumpAndSettle();
      expect(find.text('Savat'), findsOneWidget);
      expect(key('counter-pay'), findsOneWidget);
      expect(p.state.orders, hasLength(1));
      expect(p.state.orders.values.single['status'], 'delivered');
    },
  );

  testWidgets(
    'the provider refused the receipt: still paid, still waiting, the next guest is served',
    (WidgetTester tester) async {
      final P22 p = await paid(tester);
      (bills(p).single['fiscal']! as Map<String, Object?>)['status'] = 'failed';
      await esc(tester);
      await tester.pump(const Duration(seconds: 20));
      await tester.pumpAndSettle();
      expect(waits, findsOneWidget);
      // Not "it is awaited": nothing comes until somebody asks again
      Finder said(String text) =>
          find.descendant(of: waits, matching: find.textContaining(text));
      expect(said('kutilmoqda'), findsNothing);
      expect(said('Fiskal chek chiqmadi'), findsOneWidget);
      expect(said('qayta olmang'), findsOneWidget);
      expect(said('«Qayta urinish»'), findsOneWidget);
      await tapKey(tester, 'counter-receipt');
      expect(
        find.textContaining('Fiskal chek chiqmadi: «Navbat»da «Qayta urinish»'),
        findsOneWidget,
      );
      await tester.tapAt(const Offset(20, 20));
      await tester.pumpAndSettle();
      expect(key('counter-cancel'), findsNothing);
      await tapKey(tester, 'counter-next');
      expect(find.text("Savat bo'sh"), findsOneWidget);
    },
  );

  testWidgets('a sale paid in part is still owed: «To\'lash» for the rest', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(counter: true);
    p.backend.fiscalMode = FakeFiscalMode.pending;
    await pumpHome(tester, p.h);
    await section(tester, 'Tez kassa');
    await tester.tap(menuTile(1));
    await tester.pumpAndSettle();
    await tapKey(tester, 'counter-pay');
    final Map<String, Object?> bill = bills(p).single;
    await settle(
      tester,
      p.h.data.billing.pay(
        '${bill['uuid']}',
        tenders: const <PosTenderInput>[
          PosTenderInput.cash(PosMoney.som(2000)),
        ],
      ),
    );
    await esc(tester);
    expect(find.text("To'lov kutilmoqda"), findsOneWidget);
    expect(key('counter-pay'), findsOneWidget);
    expect(waits, findsNothing);
  });

  /// Another till splits the order on the payment page in two and takes the second half.
  Future<String> halfPaidElsewhere(WidgetTester tester, P22 p) async {
    final String uuid = p.state.orders.keys.single;
    final PosBilling halves = await settle(
      tester,
      p.h.data.billing.createBills(
        uuid,
        version: p.state.orders[uuid]!['version']! as int,
        split: const PosSplit.equal(2),
      ),
    );
    expect(halves.bills, hasLength(2));
    await settle(
      tester,
      p.h.data.billing.pay(
        halves.bills.last.uuid,
        tenders: <PosTenderInput>[PosTenderInput.cash(halves.bills.last.total)],
      ),
    );
    return uuid;
  }

  for (final FakeFiscalMode mode in <FakeFiscalMode>[
    FakeFiscalMode.issued,
    FakeFiscalMode.pending,
  ]) {
    testWidgets(
      'split at another till, one half paid there (${mode.name}): the other half is still owed here',
      (WidgetTester tester) async {
        final P22 p = await till(counter: true);
        p.backend.fiscalMode = mode;
        await pumpHome(tester, p.h);
        await section(tester, 'Tez kassa');
        for (var i = 0; i < 2; i++) {
          await tester.tap(menuTile(1));
          await tester.pumpAndSettle();
        }
        await tapKey(tester, 'counter-pay');
        final String uuid = await halfPaidElsewhere(tester, p);
        await esc(tester);
        expect(find.text("To'lov kutilmoqda"), findsOneWidget);
        expect(key('counter-next'), findsNothing);
        expect(talons(p), 0);
        expect(find.text(uzs(5000)), findsWidgets);

        // The other half here: now it is done, with the whole sum
        await tapKey(tester, 'counter-pay');
        await enter(tester, 'tender-given', '10000');
        await tapKey(tester, 'payment-submit');
        if (mode == FakeFiscalMode.pending) await esc(tester);
        expect(find.text("To'landi: ${uzs(10000)}"), findsOneWidget);
        expect(tester.widget<Text>(key('paid-change')).data, uzs(5000));
        expect(talons(p), 1);
        expect(p.backend.bills[uuid], hasLength(3));
        for (final Map<String, Object?> b in bills(p)) {
          if (b['status'] != 'void') expect(b['payments'], hasLength(1));
        }

        // Both receipts are waited for, not only this till's
        if (mode == FakeFiscalMode.issued) return;
        expect(waits, findsOneWidget);
        p.backend.issuePending();
        await tester.pump(const Duration(seconds: 20));
        await tester.pumpAndSettle();
        expect(waits, findsNothing);
        expect(p.state.orders[uuid]!['status'], 'delivered');
      },
    );
  }

  testWidgets('one half paid here: the other half stays to be paid', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(counter: true);
    p.backend.fiscalMode = FakeFiscalMode.pending;
    await pumpHome(tester, p.h);
    await section(tester, 'Tez kassa');
    for (var i = 0; i < 2; i++) {
      await tester.tap(menuTile(1));
      await tester.pumpAndSettle();
    }
    await tapKey(tester, 'counter-pay');
    await esc(tester);
    final String uuid = p.state.orders.keys.single;
    await settle(
      tester,
      p.h.data.billing.createBills(
        uuid,
        version: p.state.orders[uuid]!['version']! as int,
        split: const PosSplit.equal(2),
      ),
    );
    // The bill on the counter is gone: left once more, the first half is the one to pay
    await tapKey(tester, 'counter-pay');
    await esc(tester);
    await tapKey(tester, 'counter-pay');
    await enter(tester, 'tender-given', '7000');
    await tapKey(tester, 'payment-submit');
    await esc(tester);
    expect(find.text("To'lov kutilmoqda"), findsOneWidget);
    expect(find.text(uzs(5000)), findsWidgets);
    expect(find.text('Qaytim: ${uzs(2000)}'), findsOneWidget);
    expect(talons(p), 0);
    await tapKey(tester, 'counter-pay');
    expect(key('paid-change'), findsNothing);
    await tapKey(tester, 'payment-submit');
    await esc(tester);
    expect(find.text("To'landi: ${uzs(10000)}"), findsOneWidget);
    expect(key('paid-change'), findsNothing);
    expect(talons(p), 1);
  });

  testWidgets(
    'the bill is paid at another till and a dish is on no bill yet: the dish is owed',
    (WidgetTester tester) async {
      final P22 p = await till(counter: true);
      p.backend.fiscalMode = FakeFiscalMode.pending;
      await pumpHome(tester, p.h);
      await section(tester, 'Tez kassa');
      await tester.tap(menuTile(1));
      await tester.pumpAndSettle();
      await tapKey(tester, 'counter-pay');
      final String uuid = p.state.orders.keys.single;
      await settle(
        tester,
        p.h.data.billing.pay(
          '${bills(p).single['uuid']}',
          tenders: const <PosTenderInput>[
            PosTenderInput.cash(PosMoney.som(5000)),
          ],
        ),
      );
      p.state.orders[uuid]!['bill_locked'] = false;
      await settle(
        tester,
        p.h.data.orders.addRound(
          uuid,
          version: p.state.orders[uuid]!['version']! as int,
          items: <PosLineInput>[
            PosLineInput(
              variantUuid: FakePosState.variantUuid(1),
              quantity: const PosQuantity.whole(2),
            ),
          ],
        ),
      );
      await esc(tester);
      expect(find.text("To'lov kutilmoqda"), findsOneWidget);
      expect(find.text(uzs(10000)), findsWidgets);
      expect(talons(p), 0);
      // «To'lash» bills the new dishes alone
      await tapKey(tester, 'counter-pay');
      await tapKey(tester, 'payment-submit');
      await esc(tester);
      expect(find.text("To'landi: ${uzs(15000)}"), findsOneWidget);
      expect(
        <Object?>[
          for (final Map<String, Object?> b in bills(p)) b['paid_amount'],
        ],
        <String>['5000.00', '10000.00'],
      );
      expect(talons(p), 1);
    },
  );

  /// The next payment reaches the server, its answer does not. [asSaved] is what the server made of it.
  void loseAnswer(P22 p, {void Function(Map<String, Object?>)? asSaved}) {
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
      asSaved?.call(
        (bills(p).last['payments']! as List<Object?>).last!
            as Map<String, Object?>,
      );
      throw DioException.connectionError(requestOptions: o, reason: 'lost');
    };
  }

  /// The till found the server again (until then the counter shows its own copy of the bill).
  Future<void> online(WidgetTester tester) async {
    await tester.pump(const Duration(seconds: 30));
    await tester.pumpAndSettle();
    expect(find.textContaining('Internetsiz rejim'), findsNothing);
  }

  Future<P22> atPayment(WidgetTester tester, FakeFiscalMode mode) async {
    final P22 p = await till(counter: true);
    FakeSyncBackend(p.state);
    p.backend.fiscalMode = mode;
    await pumpHome(tester, p.h);
    await section(tester, 'Tez kassa');
    await tester.tap(menuTile(1));
    await tester.pumpAndSettle();
    await tapKey(tester, 'counter-pay');
    return p;
  }

  for (final FakeFiscalMode mode in <FakeFiscalMode>[
    FakeFiscalMode.issued,
    FakeFiscalMode.pending,
  ]) {
    testWidgets(
      "the payment's answer is lost, read back on leaving (${mode.name}): the change is shown",
      (WidgetTester tester) async {
        final P22 p = await atPayment(tester, mode);
        loseAnswer(p);
        await enter(tester, 'tender-given', '10000');
        await tapKey(tester, 'payment-submit');
        await online(tester);
        await esc(tester);
        expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
        expect(tester.widget<Text>(key('paid-change')).data, uzs(5000));
        expect(talons(p), 1);
        expect(bills(p).single['payments'], hasLength(1));
      },
    );
  }

  testWidgets(
    'read back: the change is what the server counted (a tip kept from it), not the money given',
    (WidgetTester tester) async {
      final P22 p = await atPayment(tester, FakeFiscalMode.issued);
      loseAnswer(
        p,
        asSaved: (Map<String, Object?> payment) =>
            payment['change_amount'] = '3000.00',
      );
      await enter(tester, 'tender-given', '10000');
      await tapKey(tester, 'payment-submit');
      await online(tester);
      await esc(tester);
      expect(tester.widget<Text>(key('paid-change')).data, uzs(3000));
    },
  );

  testWidgets(
    'read back: the change of a part already told on the payment page is not told again',
    (WidgetTester tester) async {
      final P22 p = await atPayment(tester, FakeFiscalMode.issued);
      await enter(tester, 'tender-amount', '2000');
      await enter(tester, 'tender-given', '10000');
      await tapKey(tester, 'payment-add');
      await enter(tester, 'tender-amount', '');
      await tapKey(tester, 'payment-submit');
      expect(find.text('Qaytim: ${uzs(8000)}'), findsOneWidget);
      loseAnswer(p);
      await enter(tester, 'tender-given', '4000');
      await tapKey(tester, 'payment-submit');
      await online(tester);
      await esc(tester);
      expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
      expect(tester.widget<Text>(key('paid-change')).data, uzs(1000));
    },
  );

  testWidgets(
    'read back: a lost part payment leaves the rest, with its change',
    (WidgetTester tester) async {
      final P22 p = await atPayment(tester, FakeFiscalMode.issued);
      loseAnswer(p);
      await enter(tester, 'tender-amount', '2000');
      await enter(tester, 'tender-given', '10000');
      await tapKey(tester, 'payment-add');
      await enter(tester, 'tender-amount', '');
      await tapKey(tester, 'payment-submit');
      await online(tester);
      await esc(tester);
      // The part added on the page: leaving asks first
      if (find.text('Chiqish').evaluate().isNotEmpty) {
        await tapText(tester, 'Chiqish');
      }
      expect(find.text("To'lov kutilmoqda"), findsOneWidget);
      expect(find.text(uzs(3000)), findsWidgets);
      expect(find.text('Qaytim: ${uzs(8000)}'), findsOneWidget);
      // Told once: paying the rest exactly has no change
      await tapKey(tester, 'counter-pay');
      await tapKey(tester, 'payment-submit');
      expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
      expect(key('paid-change'), findsNothing);
    },
  );

  /// The order waits on the counter; its bill is paid somewhere else and the change is given there.
  Future<void> leftUnpaid(WidgetTester tester) async {
    await tapKey(tester, 'counter-pay');
    await esc(tester);
    expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
    expect(key('paid-change'), findsNothing);
  }

  testWidgets(
    'paid from its bill page on this till: the change told there is not told again on the counter',
    (WidgetTester tester) async {
      final P22 p = await atPayment(tester, FakeFiscalMode.issued);
      await esc(tester);
      await section(tester, 'Navbat');
      await openBill(tester, p.state.orders.keys.single);
      await tapText(tester, "To'lash: ", contains: true);
      await enter(tester, 'tender-given', '10000');
      await tapKey(tester, 'payment-submit');
      expect(find.text('Qaytim: ${uzs(5000)}'), findsOneWidget);
      await section(tester, 'Tez kassa');
      await leftUnpaid(tester);
      expect(talons(p), 1);
    },
  );

  for (final bool alsoLost in <bool>[false, true]) {
    testWidgets(
      'paid at another till${alsoLost ? ", a payment sent here never reached the server" : ""}: '
      'the change given there is not told here',
      (WidgetTester tester) async {
        final P22 p = await atPayment(tester, FakeFiscalMode.issued);
        if (alsoLost) {
          var lose = true;
          p.h.adapter.respond = (RequestOptions o) {
            if (!lose || !o.uri.path.endsWith('/payments')) return null;
            lose = false;
            throw DioException.connectionError(
              requestOptions: o,
              reason: 'down',
            );
          };
          await enter(tester, 'tender-given', '20000');
          await tapKey(tester, 'payment-submit');
          await online(tester);
        }
        await settle(
          tester,
          p.h.data.billing.pay(
            '${bills(p).single['uuid']}',
            tenders: const <PosTenderInput>[
              PosTenderInput.cash(
                PosMoney.som(5000),
                tendered: PosMoney.som(10000),
              ),
            ],
          ),
        );
        await esc(tester);
        expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
        expect(key('paid-change'), findsNothing);
      },
    );
  }

  testWidgets(
    'read back: another sum tried after the lost answer and refused: the change of the one that was taken',
    (WidgetTester tester) async {
      final P22 p = await atPayment(tester, FakeFiscalMode.issued);
      loseAnswer(p);
      await enter(tester, 'tender-given', '10000');
      await tapKey(tester, 'payment-submit');
      await online(tester);
      await enter(tester, 'tender-given', '20000');
      await tapKey(tester, 'payment-submit');
      expect(bills(p).single['payments'], hasLength(1));
      await esc(tester);
      expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
      expect(tester.widget<Text>(key('paid-change')).data, uzs(5000));
    },
  );

  testWidgets(
    'read back: the first sum typed again after another one, both refused: its change is still told',
    (WidgetTester tester) async {
      final P22 p = await atPayment(tester, FakeFiscalMode.issued);
      loseAnswer(p);
      for (final String given in <String>['10000', '20000', '10000']) {
        await enter(tester, 'tender-given', given);
        await tapKey(tester, 'payment-submit');
        await online(tester);
      }
      expect(p.h.adapter.to('POST', '/payments'), hasLength(3));
      expect(bills(p).single['payments'], hasLength(1));
      await esc(tester);
      expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
      expect(tester.widget<Text>(key('paid-change')).data, uzs(5000));
    },
  );

  testWidgets(
    'read back: the lost payment sent again and turned away (too many requests): its change is still told',
    (WidgetTester tester) async {
      final P22 p = await atPayment(tester, FakeFiscalMode.issued);
      loseAnswer(p);
      await enter(tester, 'tender-given', '10000');
      await tapKey(tester, 'payment-submit');
      await online(tester);
      p.h.adapter.respond = (RequestOptions o) =>
          o.uri.path.endsWith('/payments')
          ? const FakeResponse(429, <String, Object?>{
              'success': false,
              'message': "Juda ko'p so'rov.",
              'data': null,
            })
          : null;
      await tapKey(tester, 'payment-submit');
      await esc(tester);
      expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
      expect(tester.widget<Text>(key('paid-change')).data, uzs(5000));
    },
  );

  /// The next payment is answered with what the server made of it.
  void answered(P22 p, Map<String, Object?> made) {
    p.h.adapter.respond = (RequestOptions o) {
      if (o.method != 'POST' || !o.uri.path.endsWith('/payments')) return null;
      p.h.adapter.respond = null;
      final FakeResponse r = p.state.handle(
        o.method,
        o.uri.path,
        o.uri.queryParameters,
        o.data,
        (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
        idempotencyKey: o.headers['Idempotency-Key'] as String?,
      );
      final Map<Object?, Object?> data =
          (r.body! as Map<Object?, Object?>)['data']! as Map<Object?, Object?>;
      for (final Object? bill in <Object?>[data['bill'], bills(p).last]) {
        final Object? payments = (bill! as Map<Object?, Object?>)['payments'];
        ((payments! as List<Object?>).last! as Map<Object?, Object?>).addAll(
          made,
        );
      }
      return r;
    };
  }

  /// The ordinary sale at one till: the change is what the answer says.
  for (final (String name, String? given, Map<String, Object?> made, int change)
      in <(String, String?, Map<String, Object?>, int)>[
        ('plain', '10000', const <String, Object?>{}, 5000),
        (
          'a tip kept from it',
          '10000',
          const <String, Object?>{'change_amount': '3000.00'},
          3000,
        ),
        ('no cash given entered', null, const <String, Object?>{}, 0),
        (
          'no cash given entered, the server counted some',
          null,
          const <String, Object?>{
            'tendered_amount': '6000.00',
            'change_amount': '1000.00',
          },
          1000,
        ),
        (
          'the sum altered by the server',
          '10000',
          const <String, Object?>{
            'amount': '4000.00',
            'change_amount': '6000.00',
          },
          6000,
        ),
        (
          'the cash given altered by the server',
          '10000',
          const <String, Object?>{
            'tendered_amount': '9000.00',
            'change_amount': '4000.00',
          },
          4000,
        ),
      ]) {
    for (final FakeFiscalMode mode in <FakeFiscalMode>[
      FakeFiscalMode.issued,
      FakeFiscalMode.pending,
    ]) {
      testWidgets('one till, the change as answered: $name (${mode.name})', (
        WidgetTester tester,
      ) async {
        final P22 p = await atPayment(tester, mode);
        answered(p, made);
        if (given != null) await enter(tester, 'tender-given', given);
        await tapKey(tester, 'payment-submit');
        if (mode == FakeFiscalMode.pending) {
          // On the page that waits for the receipt, and after it
          expect(
            find.text('Qaytim'),
            change > 0 ? findsOneWidget : findsNothing,
          );
          await esc(tester);
        }
        expect(find.textContaining("To'landi"), findsOneWidget);
        if (change == 0) {
          expect(key('paid-change'), findsNothing);
        } else {
          expect(tester.widget<Text>(key('paid-change')).data, uzs(change));
        }
      });
    }
  }

  testWidgets('one till, the change as answered: paid offline', (
    WidgetTester tester,
  ) async {
    final P22 p = await atPayment(tester, FakeFiscalMode.issued);
    p.h.adapter.offline = true;
    await enter(tester, 'tender-given', '10000');
    // No answer: the till goes offline, the same payment is taken by itself
    await tapKey(tester, 'payment-submit');
    await tapKey(tester, 'payment-submit');
    expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
    expect(tester.widget<Text>(key('paid-change')).data, uzs(5000));
    expect(p.h.data.offline!.active, isTrue);
    p.h.adapter.offline = false;
    await online(tester);
  });

  for (final FakeFiscalMode mode in <FakeFiscalMode>[
    FakeFiscalMode.issued,
    FakeFiscalMode.pending,
  ]) {
    testWidgets(
      'a part paid at another till while the page is open (${mode.name}): only the change of the part paid here',
      (WidgetTester tester) async {
        final P22 p = await atPayment(tester, mode);
        await settle(
          tester,
          p.h.data.billing.pay(
            '${bills(p).single['uuid']}',
            tenders: const <PosTenderInput>[
              PosTenderInput.cash(
                PosMoney.som(2000),
                tendered: PosMoney.som(10000),
              ),
            ],
          ),
        );
        await enter(tester, 'tender-amount', '3000');
        await enter(tester, 'tender-given', '5000');
        await tapKey(tester, 'payment-add');
        await enter(tester, 'tender-amount', '');
        await tapKey(tester, 'payment-submit');
        if (mode == FakeFiscalMode.pending) await esc(tester);
        expect(find.text("To'landi: ${uzs(5000)}"), findsOneWidget);
        expect(tester.widget<Text>(key('paid-change')).data, uzs(2000));
        expect(bills(p).single['payments'], hasLength(2));
      },
    );
  }

  testWidgets(
    'the lock key does not leave the page that waits for the receipt: the sale would be left unfinished',
    (WidgetTester tester) async {
      final P22 p = await paid(tester);
      Future<void> lock() async {
        await tester.sendKeyDownEvent(LogicalKeyboardKey.controlLeft);
        await tester.sendKeyEvent(LogicalKeyboardKey.keyL);
        await tester.sendKeyUpEvent(LogicalKeyboardKey.controlLeft);
        await tester.pumpAndSettle();
      }

      await lock();
      expect(find.byType(StaffSignInScreen), findsNothing);
      expect(find.text('Fiskal chek kutilmoqda'), findsOneWidget);
      await esc(tester);
      expect(tester.widget<Text>(key('paid-change')).data, uzs(5000));
      expect(talons(p), 1);
      // The sale is finished: the till locks as ever
      await lock();
      expect(find.byType(StaffSignInScreen), findsOneWidget);
    },
  );

  for (final String reason in <String>['idle', 'expired']) {
    testWidgets(
      'signed out by itself ($reason) on the page that waits for the receipt: locked, and the talon is printed once',
      (WidgetTester tester) async {
        final P22 p = await paid(tester);
        p.h.services.auth.signOutStaff(reason: reason).ignore();
        await tester.pumpAndSettle();
        expect(find.byType(StaffSignInScreen), findsOneWidget);
        expect(key('paid-change'), findsNothing);
        expect(talons(p), 1);
        expect(
          p.receipts.singleWhere((String r) => r.contains('Navbat raqamingiz')),
          contains('Rohat choyxonasi'),
        );
        expect(bills(p).single['payments'], hasLength(1));
      },
    );
  }

  testWidgets(
    'signed out while one half of a split order waits for its receipt: no change on the PIN screen',
    (WidgetTester tester) async {
      final P22 p = await atPayment(tester, FakeFiscalMode.pending);
      await esc(tester);
      final String uuid = p.state.orders.keys.single;
      await settle(
        tester,
        p.h.data.billing.createBills(
          uuid,
          version: p.state.orders[uuid]!['version']! as int,
          split: const PosSplit.equal(2),
        ),
      );
      await tapKey(tester, 'counter-pay');
      await esc(tester);
      await tapKey(tester, 'counter-pay');
      await enter(tester, 'tender-given', '7500');
      await tapKey(tester, 'payment-submit');
      expect(find.text('Fiskal chek kutilmoqda'), findsOneWidget);
      p.h.services.auth.signOutStaff(reason: 'expired').ignore();
      await tester.pumpAndSettle();
      expect(find.byType(StaffSignInScreen), findsOneWidget);
      expect(key('paid-change'), findsNothing);
      expect(find.textContaining("Qisman to'landi"), findsNothing);
    },
  );

  for (final String reason in <String>['idle', 'expired']) {
    testWidgets(
      'signed out by itself ($reason) while the last half of a split order waits for its receipt: the talon is printed once',
      (WidgetTester tester) async {
        final P22 p = await atPayment(tester, FakeFiscalMode.pending);
        await halfPaidElsewhere(tester, p);
        await esc(tester);
        await tapKey(tester, 'counter-pay');
        await enter(tester, 'tender-given', '7500');
        await tapKey(tester, 'payment-submit');
        expect(find.text('Fiskal chek kutilmoqda'), findsOneWidget);
        expect(talons(p), 0);
        // The other half is read from the server: slower than the PIN screen comes
        final Completer<void> read = Completer<void>();
        p.h.adapter.holdPaths['/bills'] = read;
        p.h.services.auth.signOutStaff(reason: reason).ignore();
        await tester.pumpAndSettle();
        expect(find.byType(StaffSignInScreen), findsOneWidget);
        read.complete();
        await tester.pumpAndSettle();
        expect(find.byType(StaffSignInScreen), findsOneWidget);
        expect(key('paid-change'), findsNothing);
        expect(talons(p), 1);
      },
    );
  }

  testWidgets(
    'the shift does not close over a waiting receipt: the way leads to «Navbat», where it is',
    (WidgetTester tester) async {
      await paid(tester);
      await esc(tester);
      await tapKey(tester, 'counter-next');
      await section(tester, 'Smena');
      await tapKey(tester, 'z-open');
      await tapKey(tester, 'z-close');
      expect(find.text('Fiskal kutayotgan cheklar: 1 ta'), findsOneWidget);
      expect(find.text('Zalga qaytish'), findsNothing);
      await tapText(tester, "Navbatda ko'rish");
      expect(find.text('Fiskal chek kutilmoqda (1)'), findsOneWidget);
    },
  );

  testWidgets('phone: the same, with the next guest one tap away', (
    WidgetTester tester,
  ) async {
    await paid(tester, size: const Size(390, 844));
    await tapText(tester, 'Keyinroq', contains: true);
    expect(tester.takeException(), isNull);
    expect(waits, findsOneWidget);
    await tapKey(tester, 'counter-next');
    expect(key('cart-bar'), findsOneWidget);
  });
}
