import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/features/billing/billing_page.dart';
import 'package:rizqim_cashier/src/features/queue/fiscal_manual_dialog.dart';
import 'package:rizqim_cashier/src/features/queue/queue_page.dart';
import 'package:rizqim_cashier/src/features/shift/z_close_page.dart';

import 'support/harness.dart';
import 'support/look.dart' hide till;
import 'support/look.dart' as look show till;
import 'support/order_helpers.dart';
import 'support/p22.dart';

/// The ways out of a sale whose receipt was refused (`fiscal.refused_ways_out`): the words, the close of the shift, the
/// Z/X lines and "Chek boshqa kassada chiqarilgan". A server that sends none of it: today's screens.
void main() {
  const String refusedText =
      "Chek rad etildi: MXIK kodi noto'g'ri. Pul olingan, mijozdan qayta so'ramang. Menejerga ayting.";
  Finder key(String k) => find.byKey(ValueKey<String>(k));
  const Size phone = Size(360, 740);

  P22 till({
    bool waysOut = true,
    FakeFiscalMode mode = FakeFiscalMode.refused,
  }) {
    final P22 p = P22();
    p.state.openShift();
    p.backend
      ..nonFiscal = false
      ..refusedWaysOut = waysOut
      ..fiscalMode = mode;
    return p;
  }

  /// A hall sale whose money is in and whose receipt did not come out.
  Future<PosBill> covered(
    WidgetTester tester,
    P22 p, {
    int table = 2,
    bool card = false,
  }) async {
    final String uuid = p.state.seedOrder(tableId: table, guests: 2);
    final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
    final PosBill bill = (await settle(
      tester,
      p.h.data.billing.createBills(uuid, version: order.version),
    )).bills.single;
    return (await settle(
      tester,
      p.h.data.billing.pay(
        bill.uuid,
        tenders: <PosTenderInput>[
          card
              ? PosTenderInput.card(
                  bill.total,
                  cardType: 'uzcard',
                  transactionId: '778',
                )
              : PosTenderInput.cash(bill.total),
        ],
      ),
    )).bill;
  }

  Future<void> fill(
    WidgetTester tester, {
    String number = '118',
    String time = '12:35',
  }) async {
    await enter(tester, 'fiscal-manual-terminal', 'EP000000000777');
    await enter(tester, 'fiscal-manual-number', number);
    await enter(tester, 'fiscal-manual-time', time);
    await tapText(tester, "Internet yo'q edi");
  }

  /// The button spins while the manager types.
  Future<void> submit(WidgetTester tester, {bool pin = true}) async {
    await tester.ensureVisible(key('fiscal-manual-submit'));
    await tester.tap(key('fiscal-manual-submit'));
    for (var i = 0; i < 5; i++) {
      await tester.pump(const Duration(milliseconds: 200));
    }
    if (pin) {
      expect(find.text("Menejer tasdig'i"), findsOneWidget);
      expect(find.text("Chekni qo'lda belgilash"), findsOneWidget);
      await typePin(tester, '5926');
    }
    await tester.pumpAndSettle();
  }

  String error(WidgetTester tester) =>
      tester.widget<Text>(key('fiscal-manual-error')).data!;

  group('the words', () {
    testWidgets('queue: refused with its reason, also after a retry', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      await pumpHome(tester, p.h);
      final PosBill bill = await covered(tester, p);
      await openSection(tester, 'Navbat');
      expect(find.text(refusedText), findsOneWidget);
      expect(find.textContaining('smena yopilmaydi'), findsNothing);
      p.backend.retryFailures = 1;
      await tapKey(tester, 'fiscal-retry-${bill.orderUuid}');
      expect(find.text(refusedText), findsNWidgets(2));
      expect(find.textContaining('soliq tizimi javob bermadi'), findsNothing);
    });

    testWidgets('a retry the server refuses: its reason in words', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      await pumpHome(tester, p.h);
      final PosBill bill = await covered(tester, p);
      await openSection(tester, 'Navbat');
      for (final (String reason, String said) in <(String, String)>[
        (
          'tax_regime_changed',
          "Soliq rejimi o'zgargan. Restoran egasi panelda tasdiqlashi kerak.",
        ),
        ('sale_changed', 'chek yuborilmadi'),
        ('receipt_busy', 'Chek hozir yuborilmoqda'),
      ]) {
        p.backend.retryRefusal = reason;
        await tapKey(tester, 'fiscal-retry-${bill.orderUuid}');
        expect(find.textContaining(said), findsOneWidget, reason: reason);
      }
      expect(find.text(refusedText), findsOneWidget);
    });

    for (final (String name, bool waysOut, FakeFiscalMode mode)
        in <(String, bool, FakeFiscalMode)>[
          ('unanswered', true, FakeFiscalMode.unanswered),
          ('an older server', false, FakeFiscalMode.refused),
        ]) {
      testWidgets('queue, billing: $name keeps the words of before', (
        WidgetTester tester,
      ) async {
        final P22 p = till(waysOut: waysOut, mode: mode);
        await pumpHome(tester, p.h);
        final PosBill bill = await covered(tester, p);
        await openSection(tester, 'Navbat');
        expect(find.textContaining('Chek rad etildi'), findsNothing);
        expect(
          key('fiscal-manual-${bill.uuid}'),
          waysOut ? findsOneWidget : findsNothing,
        );
        expect(
          find.textContaining('va smena yopilmaydi'),
          waysOut ? findsNothing : findsOneWidget,
        );
        p.backend.retryFailures = 1;
        await tapKey(tester, 'fiscal-retry-${bill.orderUuid}');
        expect(
          find.text('Chek hali kutilmoqda: soliq tizimi javob bermadi.'),
          findsOneWidget,
        );
        await openBilling(tester, bill.orderUuid);
        expect(
          find.textContaining('Fiskal chek kutilmoqda: pul olindi'),
          findsOne,
        );
        expect(find.textContaining('Chek rad etildi'), findsNothing);
      });
    }

    testWidgets('pay page and the bill: refused', (WidgetTester tester) async {
      final P22 p = till();
      final String uuid = p.state.seedOrder(tableId: 2, guests: 2);
      await pumpHome(tester, p.h);
      await openBilling(tester, uuid);
      await tapButton(tester, 'Schyot tuzish');
      await tapText(tester, "To'lash: ", contains: true);
      await tapKey(tester, 'payment-submit');
      expect(find.text(refusedText), findsOneWidget);
      expect(find.text('Fiskal chek kutilmoqda'), findsNothing);
      expect(find.textContaining('javob bermadi'), findsNothing);
      await tapText(tester, 'Keyinroq', contains: true);
      expect(find.text(refusedText), findsWidgets);
    });

    testWidgets('quick counter: refused; the talon is given all the same', (
      WidgetTester tester,
    ) async {
      final P22 p = await look.till(counter: true);
      p.backend
        ..refusedWaysOut = true
        ..fiscalMode = FakeFiscalMode.refused;
      await pumpHome(tester, p.h, size: const Size(1280, 800));
      await section(tester, 'Tez kassa');
      await tester.tap(menuTile(1));
      await tester.pumpAndSettle();
      await tapKey(tester, 'counter-pay');
      await tapKey(tester, 'payment-submit');
      await tapText(tester, 'Keyinroq', contains: true);
      expect(
        find.descendant(
          of: key('counter-fiscal-wait'),
          matching: find.text(refusedText),
        ),
        findsOneWidget,
      );
      await tapKey(tester, 'counter-receipt');
      expect(find.text(refusedText), findsWidgets);
      await tester.tapAt(const Offset(20, 20));
      await tester.pumpAndSettle();
      int talons() => p.receipts
          .where((String r) => r.contains('Navbat raqamingiz'))
          .length;
      expect(talons(), 1);

      // Marked in the queue: the order is closed, the counter goes on, no second talon
      await section(tester, 'Navbat');
      final String bill =
          p.backend.bills.values.single.single['uuid']! as String;
      await tapKey(tester, 'fiscal-manual-$bill');
      await fill(tester);
      await submit(tester);
      expect(p.state.orders.values.single['status'], 'delivered');
      expect(find.textContaining('Fiskal chek kutilmoqda ('), findsNothing);
      await section(tester, 'Tez kassa');
      await tester.pump(const Duration(seconds: 20));
      await tester.pumpAndSettle();
      expect(key('counter-fiscal-wait'), findsNothing);
      expect(talons(), 1);
    });
  });

  group('a mark by hand', () {
    testWidgets(
      "a manager's PIN: the bill is paid, the order closed, the copy says where the receipt is",
      (WidgetTester tester) async {
        final P22 p = till();
        await pumpHome(tester, p.h);
        final PosBill bill = await covered(tester, p);
        await openSection(tester, 'Navbat');
        await tapKey(tester, 'fiscal-manual-${bill.uuid}');
        expect(
          find.descendant(
            of: key('fiscal-manual-amount'),
            matching: find.text(bill.total.format()),
          ),
          findsOneWidget,
        );
        // Nothing goes out half filled
        await submit(tester, pin: false);
        expect(error(tester), contains('kassa raqami'));
        await fill(tester, time: '25:00');
        await submit(tester, pin: false);
        expect(error(tester), contains('14:35'));
        await enter(tester, 'fiscal-manual-time', '1235');
        final int printed = p.receipts.length;
        await submit(tester);
        expect(find.byType(AlertDialog), findsNothing);
        expect(find.textContaining("Chek qo'lda belgilandi"), findsOneWidget);
        expect(p.receipts, hasLength(printed));
        expect(p.state.orders[bill.orderUuid]!['status'], 'delivered');
        expect(find.textContaining('Fiskal chek kutilmoqda ('), findsNothing);
        final Map<String, Object?> receipt = p.backend.receipts.values.single;
        expect(receipt['receipt_number'], '118');
        // 12:35 on the store's wall
        expect(receipt['issued_at'], contains('T07:35:00'));

        await openBilling(tester, bill.orderUuid);
        expect(find.text("Qo'lda belgilangan"), findsOneWidget);
        final PosBill now = (await settle(
          tester,
          p.h.data.billing.bills(bill.orderUuid),
        )).bills.single;
        expect(now.isPaid, isTrue);
        await tapText(tester, 'Chek nusxasi');
        expect(p.receipts.last, contains('Kassa: EP000000000777'));
        expect(p.receipts.last, contains('Fiskal chek: 118'));
        expect(p.receipts.last, contains('boshqa kassada'));
        expect(p.receipts.last, isNot(contains('kutilmoqda')));
      },
    );

    testWidgets('it may be registered already: a second yes, one PIN', (
      WidgetTester tester,
    ) async {
      final P22 p = till(mode: FakeFiscalMode.unanswered);
      await pumpHome(tester, p.h);
      final PosBill bill = await covered(tester, p);
      await openSection(tester, 'Navbat');
      await tapKey(tester, 'fiscal-manual-${bill.uuid}');
      await fill(tester);
      await submit(tester);
      expect(key('fiscal-manual-second'), findsOneWidget);
      expect(find.textContaining('ikki marta hisoblanadi'), findsOneWidget);
      expect(p.backend.manualMarks, isEmpty);
      await tapKey(tester, 'fiscal-manual-anyway');
      expect(find.byType(AlertDialog), findsNothing);
      expect(p.backend.manualMarks, hasLength(1));
      final List<RequestOptions> sent = p.h.adapter
          .to('POST', '/fiscal-manual')
          .toList();
      expect(
        sent.last.headers['Idempotency-Key'],
        isNot(sent[sent.length - 2].headers['Idempotency-Key']),
      );
    });

    testWidgets('the second yes after a minute: a new PIN, not an error', (
      WidgetTester tester,
    ) async {
      final P22 p = till(mode: FakeFiscalMode.unanswered);
      await pumpHome(tester, p.h);
      final PosBill bill = await covered(tester, p);
      await openSection(tester, 'Navbat');
      await tapKey(tester, 'fiscal-manual-${bill.uuid}');
      await fill(tester);
      await submit(tester);
      expect(key('fiscal-manual-second'), findsOneWidget);
      p.h.now = p.h.now.add(const Duration(seconds: 70));
      await tester.tap(key('fiscal-manual-anyway'));
      for (var i = 0; i < 5; i++) {
        await tester.pump(const Duration(milliseconds: 200));
      }
      expect(find.text("Menejer tasdig'i"), findsOneWidget);
      await typePin(tester, '5926');
      await tester.pumpAndSettle();
      expect(find.byType(AlertDialog), findsNothing);
      expect(p.backend.manualMarks, hasLength(1));
    });

    testWidgets('each refusal says its own sentence and keeps the fields', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      await pumpHome(tester, p.h, name: 'Malika Rahimova');
      final PosBill bill = await covered(tester, p);
      await openSection(tester, 'Navbat');
      await tapKey(tester, 'fiscal-manual-${bill.uuid}');
      await fill(tester);
      final Set<String> said = <String>{};
      for (final String reason in <String>[
        'receipt_already_used',
        'receipt_withdrawn',
        'receipt_busy',
        'platform_receipt',
        'owner_only',
        'issued_at_invalid',
        'amount_mismatch',
        'not_implemented',
        'bill_void',
        'bill_not_covered',
      ]) {
        p.backend.manualRefusal = reason;
        await submit(tester, pin: false);
        final String text = error(tester);
        expect(text, isNot(contains(reason)), reason: reason);
        expect(said.add(text), isTrue, reason: reason);
      }
      p.backend.manualRefusal = null;
      await enter(tester, 'fiscal-manual-time', '23:59');
      await submit(tester, pin: false);
      expect(error(tester), contains('kelajakda'));
      expect(find.text('EP000000000777'), findsOneWidget);
    });

    testWidgets('the provider had it all along: printed as a late receipt', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      await pumpHome(tester, p.h, name: 'Malika Rahimova');
      final PosBill bill = await covered(tester, p);
      await openSection(tester, 'Navbat');
      await tapKey(tester, 'fiscal-manual-${bill.uuid}');
      await fill(tester);
      p.backend.providerHoldsReceipt = true;
      await submit(tester, pin: false);
      expect(find.byType(AlertDialog), findsNothing);
      expect(p.receipts.last, contains('SOTUV CHEKI'));
      expect(p.receipts.last, contains('Fiskal belgi'));
      expect(p.backend.manualMarks, isEmpty);
      expect(find.textContaining('Fiskal chek kutilmoqda ('), findsNothing);
    });

    testWidgets(
      'a lost answer: closed and opened again, the same request goes with the same key',
      (WidgetTester tester) async {
        final P22 p = till();
        await pumpHome(tester, p.h);
        final PosBill bill = await covered(tester, p);
        await openSection(tester, 'Navbat');
        var lose = true;
        p.h.adapter.respond = (RequestOptions o) {
          if (!lose || !o.uri.path.endsWith('/fiscal-manual')) return null;
          final Object? body = o.data;
          if (body is Map && body['approval_token'] == null) return null;
          lose = false;
          throw DioException.connectionError(requestOptions: o, reason: 'lost');
        };
        await tapKey(tester, 'fiscal-manual-${bill.uuid}');
        await fill(tester);
        await submit(tester);
        expect(error(tester), contains('Qayta yuborish xavfsiz'));
        await tapButton(tester, 'Bekor qilish');
        await tapKey(tester, 'fiscal-manual-${bill.uuid}');
        expect(find.text('EP000000000777'), findsOneWidget);
        expect(find.text('12:35'), findsOneWidget);
        expect(error(tester), contains('javobsiz qolgan'));
        // No second PIN
        await submit(tester, pin: false);
        expect(find.byType(AlertDialog), findsNothing);
        expect(p.backend.manualMarks, hasLength(1));
        final List<RequestOptions> sent = p.h.adapter
            .to('POST', '/fiscal-manual')
            .toList();
        expect(
          sent.last.headers['Idempotency-Key'],
          sent[sent.length - 2].headers['Idempotency-Key'],
        );
        expect(sent.last.data, sent[sent.length - 2].data);
      },
    );

    testWidgets('without internet both buttons say that they need it', (
      WidgetTester tester,
    ) async {
      final P22 p = await look.till();
      FakeSyncBackend(p.state);
      p.backend
        ..refusedWaysOut = true
        ..fiscalMode = FakeFiscalMode.refused;
      await pumpHome(tester, p.h);
      final PosBill bill = await covered(tester, p);
      await openSection(tester, 'Navbat');
      expect(key('fiscal-manual-${bill.uuid}'), findsOneWidget);
      p.h.adapter.offline = true;
      await settle(tester, p.h.data.floor.load());
      await tester.pumpAndSettle();
      await tapKey(tester, 'fiscal-manual-${bill.uuid}');
      expect(find.textContaining('internet kerak'), findsOneWidget);
      expect(find.byType(AlertDialog), findsNothing);
      await tapKey(tester, 'fiscal-refund-${bill.uuid}');
      expect(
        find.textContaining('Pulni qaytarish uchun internet kerak'),
        findsOneWidget,
      );
      expect(find.byType(AlertDialog), findsNothing);

      // Back online: no probe is left running
      p.h.adapter.offline = false;
      await tester.pump(const Duration(seconds: 31));
      await tester.pumpAndSettle();
      expect(p.h.data.offline!.active, isFalse);
    });

    testWidgets('on a 360 px phone everything fits', (
      WidgetTester tester,
    ) async {
      final P22 p = till(mode: FakeFiscalMode.unanswered);
      await pumpHome(tester, p.h, name: 'Malika Rahimova', size: phone);
      final PosBill bill = await covered(tester, p);
      await section(tester, 'Navbat');
      expect(find.byType(QueuePage), findsOneWidget);
      await tapKey(tester, 'fiscal-manual-${bill.uuid}');
      for (final String k in <String>[
        'fiscal-manual-day',
        'fiscal-manual-submit',
      ]) {
        final Size s = tester.getSize(key(k));
        expect(s.height, greaterThanOrEqualTo(44), reason: k);
      }
      await fill(tester);
      await submit(tester, pin: false);
      expect(key('fiscal-manual-second'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });

    test('the clock as cashiers type it', () {
      expect(parseClock('14:35'), 14 * 60 + 35);
      expect(parseClock('1435'), 14 * 60 + 35);
      expect(parseClock('9.05'), 9 * 60 + 5);
      expect(parseClock(' 905 '), 9 * 60 + 5);
      for (final String bad in <String>['', '24:00', '12:60', '12', 'x']) {
        expect(parseClock(bad), isNull, reason: bad);
      }
    });
  });

  group('closing the shift', () {
    Future<void> openZ(WidgetTester tester) async {
      await section(tester, 'Smena');
      await tester.scrollUntilVisible(
        key('z-open'),
        200,
        scrollable: find.byType(Scrollable).last,
      );
      await tapKey(tester, 'z-open');
      expect(find.byType(ZClosePage), findsOneWidget);
    }

    testWidgets('only receipts are missing: the warning, then the shift closes with no manager and no reason; the Z says '
        'how many', (WidgetTester tester) async {
      final P22 p = till();
      await pumpHome(tester, p.h);
      final PosBill bill = await covered(tester, p);
      await openZ(tester);
      await enter(tester, 'denom-50000', '2');
      await tapKey(tester, 'z-close');
      expect(
        find.text(
          '1 ta sotuvning cheki chiqmagan, jami ${bill.total.format()}. Pul smenaga kirgan. Chek keyin chiqariladi.',
        ),
        findsOneWidget,
      );
      expect(key('z-force'), findsNothing);
      expect(p.state.shift, isNotNull);
      await tapKey(tester, 'z-accept');
      expect(find.text("Menejer tasdig'i"), findsNothing);
      expect(p.state.shift, isNull);
      expect(p.backend.closedShifts.values.single['counted_cash'], '100000.00');
      final String line =
          "Cheki chiqmagan sotuvlar: 1 ta, ${bill.total.format(separator: ' ')}";
      expect(p.receipts.last.replaceAll(RegExp(r'\s+'), ' '), contains(line));
    });

    testWidgets('an earlier shift took the money: the number without a sum', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      p.backend.unreceiptedTakenEarlier = true;
      await pumpHome(tester, p.h);
      await covered(tester, p);
      await openZ(tester);
      await tapKey(tester, 'z-close');
      expect(
        find.text('1 ta sotuvning cheki chiqmagan. Chek keyin chiqariladi.'),
        findsOneWidget,
      );
      await tapKey(tester, 'z-accept');
      expect(p.state.shift, isNull);
      expect(p.receipts.last, contains('Cheki chiqmagan sotuvlar: 1 ta'));
      expect(
        p.receipts.last.replaceAll(RegExp(r'\s+'), ' '),
        isNot(contains('sotuvlar: 1 ta,')),
      );
    });

    testWidgets(
      'one more is missing by then: the warning again with the new numbers',
      (WidgetTester tester) async {
        final P22 p = till();
        await pumpHome(tester, p.h);
        await covered(tester, p);
        await openZ(tester);
        await enter(tester, 'denom-50000', '2');
        await tapKey(tester, 'z-close');
        expect(find.textContaining('1 ta sotuvning cheki'), findsOneWidget);
        await covered(tester, p, table: 3);
        await tapKey(tester, 'z-accept');
        expect(p.state.shift, isNotNull);
        expect(find.textContaining('2 ta sotuvning cheki'), findsOneWidget);
        expect(
          tester.widget<TextField>(key('denom-50000')).controller!.text,
          '2',
        );
        await tapKey(tester, 'z-accept');
        expect(p.state.shift, isNull);
      },
    );

    testWidgets('to the queue and back: what was counted is still there', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      await pumpHome(tester, p.h);
      await covered(tester, p);
      await openZ(tester);
      await enter(tester, 'denom-50000', '3');
      await enter(tester, 'denom-1000', '7');
      await tapKey(tester, 'z-close');
      await tapKey(tester, 'z-to-queue');
      expect(find.byType(QueuePage), findsOneWidget);
      expect(find.text(refusedText), findsOneWidget);

      await openZ(tester);
      expect(key('z-restored'), findsOneWidget);
      expect(
        tester.widget<TextField>(key('denom-50000')).controller!.text,
        '3',
      );
      expect(tester.widget<TextField>(key('denom-1000')).controller!.text, '7');
      await tapKey(tester, 'z-close');
      await tapKey(tester, 'z-accept');
      expect(p.backend.closedShifts.values.single['counted_cash'], '157000.00');
      expect(p.h.services.zCount.countsOf('x'), isNull);
    });

    testWidgets("an older server: today's road, a manager forces it", (
      WidgetTester tester,
    ) async {
      final P22 p = till(waysOut: false);
      await pumpHome(tester, p.h);
      await covered(tester, p);
      await openZ(tester);
      await enter(tester, 'denom-50000', '2');
      await tapKey(tester, 'z-close');
      expect(key('z-unreceipted'), findsNothing);
      expect(key('z-force'), findsOneWidget);
      await tester.pageBack();
      await tester.pumpAndSettle();
      await tapKey(tester, 'z-open');
      expect(key('z-restored'), findsNothing);
    });

    testWidgets('on a 360 px phone the warning fits', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      await pumpHome(tester, p.h, size: phone);
      await covered(tester, p);
      await openZ(tester);
      await tapKey(tester, 'z-close');
      expect(key('z-accept'), findsOneWidget);
      expect(
        tester.getSize(key('z-to-queue')).height,
        greaterThanOrEqualTo(44),
      );
      expect(tester.takeException(), isNull);
    });
  });

  testWidgets(
    'X on the screen and on paper: three lines if sent, none if not',
    (WidgetTester tester) async {
      final P22 p = till();
      p.backend
        ..manualReceipts = <String, Object?>{'count': 2, 'amount': '90000.00'}
        ..refundedWithoutReceipt = <String, Object?>{
          'count': 1,
          'amount': '5000.00',
        };
      await pumpHome(tester, p.h);
      final PosBill bill = await covered(tester, p);
      await openSection(tester, 'Smena');
      await tapKey(tester, 'x-report');
      final List<String> lines = <String>[
        'Cheki chiqmagan sotuvlar: 1 ta, ${bill.total.format()}',
        "Qo'lda belgilangan: 2 ta, ${uzs(90000)}",
        'Chek chiqmasdan qaytarilgan: 1 ta, ${uzs(5000)}',
      ];
      for (final String l in lines) {
        expect(find.text(l), findsOneWidget);
      }
      await tapButton(tester, 'Chop etish');
      final String paper = p.receipts.last.replaceAll(RegExp(r'\s+'), ' ');
      for (final String l in lines) {
        expect(paper, contains(l.replaceAll('\u00A0', ' ')));
      }

      p.backend
        ..refusedWaysOut = false
        ..manualReceipts = null
        ..refundedWithoutReceipt = null;
      await tapButton(tester, 'Yopish');
      await tapKey(tester, 'x-report');
      expect(find.textContaining('Cheki chiqmagan'), findsNothing);
      expect(find.textContaining("Qo'lda belgilangan"), findsNothing);
      await tapButton(tester, 'Chop etish');
      expect(p.receipts.last, isNot(contains('Cheki chiqmagan')));
    },
  );

  group('the money goes back though the receipt never came', () {
    const String none =
        'Pul qaytarildi. Sotuv cheki chiqmagan edi, soliqqa hech narsa yuborilmaydi.';
    const String later =
        "Pul qaytarildi. Qaytarish cheki sotuv chekidan keyin o'zi yuboriladi.";
    int slips(P22 p) =>
        p.receipts.where((String r) => r.contains('QAYTARISH CHEKI')).length;

    /// Fills the dialog, presses, and gives the manager's PIN if [pin].
    Future<void> giveBack(
      WidgetTester tester, {
      String? amount,
      String reason = "Xato to'lov",
      bool pin = true,
    }) async {
      if (amount != null) {
        await tester.enterText(
          find.widgetWithText(TextField, 'Qaytariladigan summa'),
          amount,
        );
      }
      await tapText(tester, reason);
      await tapButton(tester, 'Qaytarish');
      if (pin) {
        expect(find.text("Menejer tasdig'i"), findsOneWidget);
        await typePin(tester, '5926');
        await tester.pumpAndSettle();
      } else {
        expect(find.text("Menejer tasdig'i"), findsNothing);
      }
    }

    /// The first refund reaches the server, its answer is lost ([status]: a gateway answers instead).
    void loseRefund(P22 p, {int? status}) {
      var lose = true;
      p.h.adapter.respond = (RequestOptions o) {
        if (!lose || !o.uri.path.endsWith('/refunds')) return null;
        final FakeResponse r = p.state.handle(
          o.method,
          o.uri.path,
          o.uri.queryParameters,
          o.data,
          (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
          idempotencyKey: o.headers['Idempotency-Key'] as String?,
        );
        // Asked for a manager's PIN first
        if (r.status >= 300) return r;
        lose = false;
        if (status != null) {
          return FakeResponse(status, const <String, Object?>{});
        }
        throw DioException.connectionError(requestOptions: o, reason: 'lost');
      };
    }

    testWidgets('queue: whole, cash; then the order is cancelled', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      await pumpHome(tester, p.h);
      final PosBill bill = await covered(tester, p);
      final int kicks = p.drawerKicks;
      await openSection(tester, 'Navbat');
      await tapKey(tester, 'fiscal-refund-${bill.uuid}');
      expect(find.widgetWithText(AlertDialog, 'Pulni qaytarish'), findsOne);
      expect(
        tester.widget<Text>(key('refund-intro')).data,
        contains('Sotuv cheki hali chiqmagan'),
      );
      await giveBack(tester);
      expect(p.backend.refunds.single['amount'], bill.total.toApiString());
      expect(find.text(none), findsOneWidget);
      expect(p.drawerKicks, kicks + 1);
      expect(slips(p), 0);

      // The bill's page opens by itself: the order is cancelled there as after any whole refund
      expect(find.byType(BillingPage), findsOneWidget);
      expect(find.textContaining("hamma to'lovi qaytarildi"), findsOneWidget);
      await tapKey(tester, 'cancel-after-refund');
      await tapText(tester, 'Mehmonlar ketdi');
      await tester.tap(buttonLabeled('Buyurtmani bekor qilish').last);
      await tester.pumpAndSettle();
      if (find.text("Menejer tasdig'i").evaluate().isNotEmpty) {
        await typePin(tester, '5926');
        await tester.pumpAndSettle();
      }
      expect(p.state.orders[bill.orderUuid]!['status'], 'canceled');
      await openSection(tester, 'Navbat');
      expect(find.textContaining('Fiskal chek kutilmoqda ('), findsNothing);
    });

    testWidgets('the shift that sold it is closed: the sale stays in it', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      await pumpHome(tester, p.h, name: 'Malika Rahimova');
      final PosBill bill = await covered(tester, p);
      p.backend.closedShifts['${p.state.shift!['uuid']}'] = p.state.shift!
        ..['status'] = 'closed';
      p.state.openShift();
      p.state.shift!['uuid'] = '44444444-4444-4444-8444-444444444444';
      await openSection(tester, 'Navbat');
      await tapKey(tester, 'fiscal-refund-${bill.uuid}');
      await giveBack(tester, pin: false);
      if (key('refund-short').evaluate().isNotEmpty) {
        await tapButton(tester, 'Baribir qaytarish');
      }
      expect(find.text(none), findsOneWidget);
      expect(find.text('Buyurtma yopildi'), findsOneWidget);
      expect(key('sale-stays'), findsOneWidget);
      expect(key('cancel-after-refund'), findsNothing);
      expect(find.text('Chek nusxasi'), findsNothing);
    });

    testWidgets(
      'the bill page: a part, its slip is printed and the bill waits on',
      (WidgetTester tester) async {
        final P22 p = till();
        await pumpHome(tester, p.h);
        final PosBill bill = await covered(tester, p);
        await openBilling(tester, bill.orderUuid);
        await tapKey(tester, 'bill-refund-${bill.uuid}');
        await giveBack(tester, amount: '5000');
        expect(find.text(later), findsOneWidget);
        expect(slips(p), 1);
        expect(find.text(refusedText), findsOneWidget);
        expect(key('bill-refund-${bill.uuid}'), findsOneWidget);
        expect(key('cancel-after-refund'), findsNothing);
        await tapKey(tester, 'bill-refund-${bill.uuid}');
        expect(
          tester
              .widget<TextField>(
                find.widgetWithText(TextField, 'Qaytariladigan summa'),
              )
              .controller!
              .text
              .replaceAll(RegExp(r'\D'), ''),
          '${(bill.total - const PosMoney.som(5000)).tiyin ~/ 100}',
        );
      },
    );

    for (final (String name, bool told, bool offered) in <(String, bool, bool)>[
      ('a server of before', false, true),
      ('ways_out.refund is false', true, false),
    ]) {
      testWidgets('$name: no such button', (WidgetTester tester) async {
        final P22 p = till();
        p.backend
          ..tellsWaysOut = told
          ..offersRefund = offered;
        await pumpHome(tester, p.h);
        final PosBill bill = await covered(tester, p);
        await openSection(tester, 'Navbat');
        expect(key('fiscal-manual-${bill.uuid}'), findsOneWidget);
        expect(find.text('Pulni qaytarish'), findsNothing);
        await openBilling(tester, bill.orderUuid);
        expect(find.text('Pulni qaytarish'), findsNothing);
      });
    }

    testWidgets('a card: back to the card or in cash, as today', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      await pumpHome(tester, p.h, name: 'Malika Rahimova');
      final PosBill bill = await covered(tester, p, card: true);
      final int kicks = p.drawerKicks;
      await openSection(tester, 'Navbat');
      await tapKey(tester, 'fiscal-refund-${bill.uuid}');
      await giveBack(tester, amount: '5000', pin: false);
      expect(p.backend.refunds.single['method'], 'card');
      expect(p.drawerKicks, kicks);
      expect(find.byType(QueuePage), findsOneWidget);
      await tapKey(tester, 'fiscal-refund-${bill.uuid}');
      await tapText(tester, 'Naqd qaytarish');
      await giveBack(tester, amount: '3000', pin: false);
      if (key('refund-short').evaluate().isNotEmpty) {
        await tapButton(tester, 'Baribir qaytarish');
      }
      expect(p.backend.refunds.last['method'], 'cash');
      expect(p.drawerKicks, kicks + 1);
    });

    for (final int? status in <int?>[null, 504]) {
      testWidgets(
        'the answer is lost (${status ?? 'no connection'}), the dialog closed and opened again: given once',
        (WidgetTester tester) async {
          final P22 p = till();
          await pumpHome(tester, p.h);
          final PosBill bill = await covered(tester, p);
          loseRefund(p, status: status);
          await openSection(tester, 'Navbat');
          await tapKey(tester, 'fiscal-refund-${bill.uuid}');
          await giveBack(tester, amount: '5000');
          expect(p.backend.refunds, hasLength(1));
          expect(
            find.textContaining("Aloqa yo'q: qaytarish holati"),
            findsOneWidget,
          );
          await tapButton(tester, 'Bekor qilish');

          await tapKey(tester, 'fiscal-refund-${bill.uuid}');
          expect(key('refund-unanswered'), findsOneWidget);
          await tapButton(tester, 'Qaytarish');
          expect(find.text("Menejer tasdig'i"), findsNothing);
          expect(p.backend.refunds, hasLength(1));
          expect(p.state.replayed, 1);
          expect(find.text(later), findsOneWidget);
          expect(slips(p), 1);
          expect(p.h.services.lostRequests.length, 0);
        },
      );
    }

    testWidgets(
      'the answer is lost and something else is typed: the first is found done, nothing more goes',
      (WidgetTester tester) async {
        final P22 p = till();
        await pumpHome(tester, p.h);
        final PosBill bill = await covered(tester, p);
        loseRefund(p);
        await openBilling(tester, bill.orderUuid);
        await tapKey(tester, 'bill-refund-${bill.uuid}');
        await giveBack(tester, amount: '5000');
        await giveBack(tester, reason: 'Mijoz voz kechdi', pin: false);
        expect(p.backend.refunds, hasLength(1));
        expect(p.state.replayed, 1);
        expect(
          find.text(
            "Avvalgi so'rov bajarilgan ekan: ${uzs(5000)} qaytarish (Xato to'lov). $later",
          ),
          findsOneWidget,
        );
      },
    );

    testWidgets(
      'it never reached the server and is not wanted: dropped, the new one goes',
      (WidgetTester tester) async {
        final P22 p = till();
        await pumpHome(tester, p.h);
        final PosBill bill = await covered(tester, p);
        await openBilling(tester, bill.orderUuid);
        await tapKey(tester, 'bill-refund-${bill.uuid}');
        var lose = true;
        p.h.adapter.respond = (RequestOptions o) {
          if (!lose || !o.uri.path.endsWith('/refunds')) return null;
          lose = false;
          throw DioException.connectionError(requestOptions: o, reason: 'x');
        };
        await giveBack(tester, amount: '50000', pin: false);
        expect(p.backend.refunds, isEmpty);
        await tester.enterText(
          find.widgetWithText(TextField, 'Qaytariladigan summa'),
          '5000',
        );
        await tapButton(tester, 'Qaytarish');
        expect(key('payout-not-done'), findsOneWidget);
        await tapButton(tester, 'Kerak emas');
        await typePin(tester, '5926');
        await tester.pumpAndSettle();
        expect(p.backend.refunds.single['amount'], '5000.00');
      },
    );

    testWidgets('on a 360 px phone both ways out fit', (
      WidgetTester tester,
    ) async {
      final P22 p = till();
      await pumpHome(tester, p.h, name: 'Malika Rahimova', size: phone);
      final PosBill bill = await covered(tester, p);
      await section(tester, 'Navbat');
      for (final String k in <String>['manual', 'refund']) {
        await tester.ensureVisible(key('fiscal-$k-${bill.uuid}'));
        expect(
          tester.getSize(key('fiscal-$k-${bill.uuid}')).height,
          greaterThanOrEqualTo(44),
        );
      }
      await tapKey(tester, 'fiscal-refund-${bill.uuid}');
      expect(tester.takeException(), isNull);
      await giveBack(tester, pin: false);
      expect(find.text(none), findsOneWidget);
      expect(key('cancel-after-refund'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  });

  testWidgets('the mark follows ways_out.mark, whatever the receipt says', (
    WidgetTester tester,
  ) async {
    final P22 p = till();
    p.backend.offersMark = false;
    await pumpHome(tester, p.h);
    final PosBill bill = await covered(tester, p);
    await openSection(tester, 'Navbat');
    expect(find.text(refusedText), findsOneWidget);
    expect(key('fiscal-manual-${bill.uuid}'), findsNothing);
    expect(key('fiscal-refund-${bill.uuid}'), findsOneWidget);

    // No receipt was ever written and nothing says why: only `ways_out` tells
    p.backend
      ..offersMark = true
      ..fiscalMode = FakeFiscalMode.pending;
    final PosBill bare = await covered(tester, p, table: 3);
    (p.backend.bills[bare.orderUuid]!.single['fiscal']! as Map<String, Object?>)
      ..['receipt_uuid'] = null
      ..['receipt'] = null;
    await tester.pumpWidget(const SizedBox());
    await tester.pumpAndSettle();
    await pumpHome(tester, p.h);
    await openSection(tester, 'Navbat');
    expect(key('fiscal-manual-${bare.uuid}'), findsOneWidget);
  });

  testWidgets('a mark with its fiscal sign says so too', (
    WidgetTester tester,
  ) async {
    final P22 p = till();
    await pumpHome(tester, p.h);
    final PosBill bill = await covered(tester, p);
    await openSection(tester, 'Navbat');
    await tapKey(tester, 'fiscal-manual-${bill.uuid}');
    await fill(tester);
    await enter(tester, 'fiscal-manual-sign', '123456789012');
    await submit(tester);
    expect(p.backend.receipts.values.single['fiscal_sign'], '123456789012');
    await openBilling(tester, bill.orderUuid);
    expect(key('bill-manual-${bill.uuid}'), findsOneWidget);
  });

  testWidgets(
    'a status word this till does not know: queue, bill and copy all open',
    (WidgetTester tester) async {
      for (final String word in <String>[
        'withdrawn',
        'waiting_sale',
        'x_2031',
      ]) {
        final P22 p = till();
        await pumpHome(tester, p.h);
        final PosBill bill = await covered(tester, p);
        final Map<String, Object?> fiscal =
            p.backend.bills[bill.orderUuid]!.single['fiscal']!
                as Map<String, Object?>;
        fiscal['status'] = word;
        p.backend.receipts.values.single['status'] = word;
        await openSection(tester, 'Navbat');
        expect(find.byType(QueuePage), findsOneWidget);
        await openBilling(tester, bill.orderUuid);
        expect(find.byType(BillingPage), findsOneWidget);
        expect(tester.takeException(), isNull);
        await tester.pumpWidget(const SizedBox());
        await tester.pumpAndSettle();
      }
    },
  );
}
