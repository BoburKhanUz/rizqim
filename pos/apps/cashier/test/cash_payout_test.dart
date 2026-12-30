import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/testing.dart';

import 'support/banquets.dart';
import 'support/harness.dart';
import 'support/p22.dart';

/// NR3 2, 6, 7: a banquet's or a booking's cash payout whose answer did not come is kept, whatever page, reason or sum
/// comes next; its receipt and the drawer come with the answer, once. NR4 1: it may never have reached the server, so it
/// is not carried out in place of what is pressed next.
void main() {
  FakeResponse done(BanquetTill t, RequestOptions o) => t.p.state.handle(
    o.method,
    o.uri.path,
    o.uri.queryParameters,
    o.data,
    (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
    idempotencyKey: o.headers['Idempotency-Key'] as String?,
  );

  /// The next POST to [path] is done by the server; the till gets [status] (a gateway's timeout, the first still running).
  void answerInstead(BanquetTill t, String path, int status) {
    bool once = true;
    t.p.h.adapter.respond = (RequestOptions o) {
      if (!once || o.method != 'POST' || !o.uri.path.endsWith(path)) {
        return null;
      }
      once = false;
      done(t, o);
      return FakeResponse(status, const <String, Object?>{
        'success': false,
        'message': 'x',
        'data': <String, Object?>{},
      });
    };
  }

  /// The next request of [method] to [path] never reaches the server.
  void neverArrives(BanquetTill t, String path, {String method = 'POST'}) {
    bool once = true;
    t.p.h.adapter.respond = (RequestOptions o) {
      if (!once || o.method != method || !o.uri.path.endsWith(path)) {
        return null;
      }
      once = false;
      throw DioException.connectionError(requestOptions: o, reason: 'gone');
    };
  }

  final Finder question = find.byKey(const ValueKey<String>('payout-not-done'));
  final Finder notice = find.textContaining("Oxirgi so'rovning javobi kelmadi");
  int refundReceipts(BanquetTill t) =>
      t.receipts.where((String r) => r.contains('QAYTARISH CHEKI')).length;

  /// The settlement page of an event with 7 500 000 to give back, after the settlement: only the return is left.
  Future<(BanquetTill, String)> toGiveBack(WidgetTester tester) async {
    final BanquetTill t = BanquetTill();
    await pumpHome(tester, t.p.h, name: 'Malika Rahimova');
    final String a = await t.seedOverpaid(tester);
    t.leaveInDrawer(1000000);
    await openBanquets(tester);
    await openEvent(tester, a);
    await tapKey(tester, 'banquet-settlement');
    await tapKey(tester, 'banquet-settle');
    await tapButton(tester, "Yo'q");
    await tester.pageBack();
    await tester.pumpAndSettle();
    t.leaveInDrawer(20000000);
    return (t, a);
  }

  for (final int status in <int>[502, 503, 504, 409]) {
    testWidgets(
      'the payout is done, the till hears $status: asked again as it was, one receipt, one drawer, no other till named',
      (WidgetTester tester) async {
        final (BanquetTill t, String a) = await toGiveBack(tester);
        answerInstead(t, '/settlement/refund-excess', status);
        final int kicks = t.p.drawerKicks;
        await tapKey(tester, 'banquet-refund-excess');
        await tapButton(tester, 'Qaytarish');
        expect(t.b.settlements[a]!['excess_status'], 'refunded');
        expect(t.p.drawerKicks, kicks);
        expect(notice, findsOneWidget);

        await tapKey(tester, 'payout-ask');
        t.expectSentAgain('/settlement/refund-excess');
        expect(find.textContaining('Bu kassadan pul bermang'), findsNothing);
        expect(t.p.drawerKicks, kicks + 1);
        expect(refundReceipts(t), 1);
        expect(notice, findsNothing);
      },
    );
  }

  testWidgets('no connection at the second try either: it is still kept', (
    WidgetTester tester,
  ) async {
    final (BanquetTill t, _) = await toGiveBack(tester);
    final int kicks = t.p.drawerKicks;
    t.loseAnswer('/settlement/refund-excess', '');
    await tapKey(tester, 'banquet-refund-excess');
    await tapButton(tester, 'Qaytarish');
    t.loseAnswer('/settlement/refund-excess', '');
    await tapKey(tester, 'payout-ask');
    expect(notice, findsOneWidget);
    await tapKey(tester, 'payout-ask');
    t.expectSentAgain('/settlement/refund-excess');
    expect(t.p.drawerKicks, kicks + 1);
    expect(refundReceipts(t), 1);
  });

  testWidgets('a refusal is an answer: nothing is kept', (
    WidgetTester tester,
  ) async {
    final (BanquetTill t, _) = await toGiveBack(tester);
    t.p.h.adapter.respond = (RequestOptions o) => o.method == 'POST'
        ? const FakeResponse(422, <String, Object?>{
            'success': false,
            'message': 'Rad etildi.',
            'data': <String, Object?>{'reason': 'refused'},
          })
        : null;
    await tapKey(tester, 'banquet-refund-excess');
    await tapButton(tester, 'Qaytarish');
    expect(find.text('Rad etildi.'), findsOneWidget);
    expect(notice, findsNothing);
  });

  testWidgets(
    'the page is closed before the answer: the event says so and asks, one receipt, one drawer',
    (WidgetTester tester) async {
      final (BanquetTill t, String a) = await toGiveBack(tester);
      final Completer<void> slow = Completer<void>();
      t.p.h.adapter.holdPaths['/settlement/refund-excess'] = slow;
      final int kicks = t.p.drawerKicks;
      await tapKey(tester, 'banquet-refund-excess');
      await tester.tap(buttonLabeled('Qaytarish').first);
      for (int i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 200));
      }
      expect(t.p.h.adapter.to('POST', '/refund-excess').length, 1);
      Navigator.of(
        tester.element(
          find.byKey(const ValueKey<String>('banquet-settlement')),
        ),
      ).pop();
      await tester.pumpAndSettle();
      slow.complete();
      await tester.pumpAndSettle();
      expect(t.b.settlements[a]!['excess_status'], 'refunded');
      expect(t.p.drawerKicks, kicks);

      expect(notice, findsOneWidget);
      await tapKey(tester, 'payout-ask');
      t.expectSentAgain('/settlement/refund-excess');
      expect(t.p.drawerKicks, kicks + 1);
      expect(refundReceipts(t), 1);
      expect(notice, findsNothing);
    },
  );

  testWidgets(
    'the money was given back by this very till before: it is not called another till, the receipt is offered',
    (WidgetTester tester) async {
      final (BanquetTill t, String a) = await toGiveBack(tester);
      await settle(tester, t.p.h.data.banquetOps.refundExcess(a));
      final int kicks = t.p.drawerKicks;
      await tapKey(tester, 'banquet-refund-excess');
      await tapButton(tester, 'Qaytarish');
      expect(find.textContaining('boshqa kassada'), findsNothing);
      expect(
        find.textContaining('shu kassa smenasidan qaytarilgan'),
        findsOneWidget,
      );
      await tapButton(tester, 'Chekni chiqarish');
      expect(refundReceipts(t), 1);
      expect(t.p.drawerKicks, kicks);
    },
  );

  testWidgets(
    'a cancellation whose answer is lost, another reason chosen before the second try: the first one is asked again',
    (WidgetTester tester) async {
      final BanquetTill t = BanquetTill();
      final String a = t.b.seedEvent(date: '2026-11-11', status: 'confirmed');
      await pumpBanquets(tester, t, name: 'Malika Rahimova');
      await openEvent(tester, a);
      await tapKey(tester, 'banquet-cancel');
      await tapText(tester, 'Mijoz voz kechdi');
      t.loseAnswer('/cancellation', '');
      await tapKey(tester, 'banquet-cancel-submit');
      expect(t.b.events[a]!['status'], 'cancelled');
      expect(t.p.drawerKicks, 0);
      await tapText(tester, "Sana ko'chirildi");
      await tapKey(tester, 'banquet-cancel-submit');
      t.expectSentAgain('/cancellation');
      expect(t.p.drawerKicks, 1);
      expect(refundReceipts(t), 1);
      expect(find.text('Bekor qilingan'), findsWidgets);
    },
  );

  testWidgets(
    'a cancellation whose answer is lost, the window closed: the event page asks for it',
    (WidgetTester tester) async {
      final BanquetTill t = BanquetTill();
      final String a = t.b.seedEvent(date: '2026-11-11', status: 'confirmed');
      await pumpBanquets(tester, t, name: 'Malika Rahimova');
      await openEvent(tester, a);
      await tapKey(tester, 'banquet-cancel');
      await tapText(tester, 'Mijoz voz kechdi');
      t.loseAnswer('/cancellation', '');
      await tapKey(tester, 'banquet-cancel-submit');
      await tapButton(tester, 'Orqaga');
      expect(notice, findsOneWidget);
      await tapKey(tester, 'payout-ask');
      t.expectSentAgain('/cancellation');
      expect(t.p.drawerKicks, 1);
      expect(refundReceipts(t), 1);
      expect(notice, findsNothing);
    },
  );

  testWidgets(
    'the answer to a deposit given back is lost, the booking changes and is opened again: the money is still asked for',
    (WidgetTester tester) async {
      final BanquetTill t = BanquetTill();
      final P22 p = t.p;
      final String uuid = p.backend.seedBooking(
        tableId: 2,
        start: DateTime.utc(2026, 10, 22, 14),
        name: 'Jamshid aka',
        deposit: '300000.00',
      );
      final Map<String, Object?> payment =
          (p.backend.bookings[uuid]!['payments']! as List<Object?>).single!
              as Map<String, Object?>;
      payment['tender'] = 'cash';
      await pumpHome(tester, p.h, name: 'Malika Rahimova');
      t.leaveInDrawer(1000000);
      await openSection(tester, 'Bronlar');
      await tapKey(tester, 'booking-$uuid');
      t.loseAnswer('/refund', '');
      await tapText(tester, 'Qaytarish');
      await tester.tap(find.text('Mijoz bekor qildi'));
      await tester.pumpAndSettle();
      await tester.tap(buttonLabeled('Qaytarish').last);
      await tester.pumpAndSettle();
      expect(payment['status'], 'refunded');
      expect(p.drawerKicks, 0);
      expect(notice, findsOneWidget);
      await tester.pump(const Duration(seconds: 10));
      await tester.pumpAndSettle();

      // Opened again, as the server has it: nothing is left of the deposit, so there is no "Qaytarish"
      await tester.pageBack();
      await tester.pumpAndSettle();
      await tapKey(tester, 'booking-$uuid');
      await tapKey(tester, 'payout-ask');
      t.expectSentAgain('/refund');
      expect(p.drawerKicks, 1);
      expect(find.text('Zaklad qaytarildi.'), findsOneWidget);
      expect(notice, findsNothing);
    },
  );

  /// A cancellation by the rule (8 400 000 back) that never reached the server; its window is still open.
  Future<(BanquetTill, String)> cancelNotArrived(WidgetTester tester) async {
    final BanquetTill t = BanquetTill();
    final String a = t.b.seedEvent(date: '2026-11-11', status: 'confirmed');
    await pumpBanquets(tester, t, name: 'Malika Rahimova');
    await openEvent(tester, a);
    await tapKey(tester, 'banquet-cancel');
    await tapText(tester, 'Mijoz voz kechdi');
    neverArrives(t, '/cancellation');
    await tapKey(tester, 'banquet-cancel-submit');
    expect(t.b.events[a]!['status'], 'confirmed');
    return (t, a);
  }

  int posts(BanquetTill t, String path) =>
      t.p.h.adapter.to('POST', path).length;

  testWidgets(
    'never arrived, the very same pressed again: sent without a question',
    (WidgetTester tester) async {
      final (BanquetTill t, String a) = await cancelNotArrived(tester);
      await tapKey(tester, 'banquet-cancel-submit');
      expect(question, findsNothing);
      t.expectSentAgain('/cancellation');
      expect(t.b.events[a]!['status'], 'cancelled');
      expect(t.p.drawerKicks, 1);
      expect(refundReceipts(t), 1);
    },
  );

  testWidgets(
    'never arrived, another sum chosen: named and dropped, the cancellation is done with the sum on the screen',
    (WidgetTester tester) async {
      final (BanquetTill t, String a) = await cancelNotArrived(tester);
      await tapKey(tester, 'banquet-cancel-own');
      await enter(tester, 'banquet-cancel-amount', '12000000');
      await enter(tester, 'banquet-cancel-override', 'Zal boshqaga berilmadi');
      await tapKey(tester, 'banquet-cancel-submit');
      expect(question, findsOneWidget);
      expect(
        find.descendant(
          of: question,
          matching: find.textContaining(
            RegExp(r"zakladni\sqaytarish,\s8\s400\s000\sso'm"),
          ),
        ),
        findsOneWidget,
      );
      expect(posts(t, '/cancellation'), 1);
      await tapButton(tester, 'Kerak emas');
      expect(t.b.events[a]!['status'], 'cancelled');
      expect(t.b.cancellations[a]!['retained'], '12000000.00');
      expect(t.p.drawerKicks, 0);
      expect(notice, findsNothing);
    },
  );

  testWidgets(
    'never arrived, "Yakuniy schyot" pressed: the banquet is billed, not cancelled',
    (WidgetTester tester) async {
      final BanquetTill t = BanquetTill();
      await pumpHome(tester, t.p.h, name: 'Malika Rahimova');
      final String a = await t.seedOverpaid(tester);
      await openBanquets(tester);
      await openEvent(tester, a);
      await tapKey(tester, 'banquet-cancel');
      await tapText(tester, 'Mijoz voz kechdi');
      neverArrives(t, '/cancellation');
      await tapKey(tester, 'banquet-cancel-submit');
      await tapButton(tester, 'Orqaga');
      await tapKey(tester, 'banquet-settlement');
      await tapKey(tester, 'banquet-settle');
      expect(posts(t, '/settle'), 0);
      await tapButton(tester, 'Kerak emas');
      expect(posts(t, '/settle'), 1);
      expect(posts(t, '/cancellation'), 1);
      expect(t.b.events[a]!['status'], isNot('cancelled'));
      expect(t.b.settlements[a]!['excess_status'], 'refunded');
    },
  );

  testWidgets(
    'never arrived, "Javobini so\'rash": it is a question; closed, nothing changes; sent, one receipt, one drawer',
    (WidgetTester tester) async {
      final (BanquetTill t, String a) = await toGiveBack(tester);
      final int kicks = t.p.drawerKicks;
      neverArrives(t, '/settlement/refund-excess');
      await tapKey(tester, 'banquet-refund-excess');
      await tapButton(tester, 'Qaytarish');
      expect(
        find.textContaining(
          RegExp(r"Ortiqcha\szakladni\sqaytarish,\s7\s500\s000\sso'm"),
        ),
        findsOneWidget,
      );
      await tapKey(tester, 'payout-ask');
      expect(question, findsOneWidget);
      await tester.tapAt(const Offset(5, 5));
      await tester.pumpAndSettle();
      expect(question, findsNothing);
      expect(posts(t, '/refund-excess'), 1);
      expect(notice, findsOneWidget);

      await tapKey(tester, 'payout-ask');
      await tapButton(tester, 'Hozir bajarish');
      t.expectSentAgain('/settlement/refund-excess');
      expect(t.b.settlements[a]!['excess_status'], 'refunded');
      expect(t.p.drawerKicks, kicks + 1);
      expect(refundReceipts(t), 1);
      expect(notice, findsNothing);
    },
  );

  testWidgets(
    'never arrived, "Javobini so\'rash" and "Kerak emas": nothing is paid, the button is there for a new one',
    (WidgetTester tester) async {
      final (BanquetTill t, String a) = await toGiveBack(tester);
      final int kicks = t.p.drawerKicks;
      neverArrives(t, '/settlement/refund-excess');
      await tapKey(tester, 'banquet-refund-excess');
      await tapButton(tester, 'Qaytarish');
      await tapKey(tester, 'payout-ask');
      await tapButton(tester, 'Kerak emas');
      expect(posts(t, '/refund-excess'), 1);
      expect(t.b.settlements[a]!['excess_status'], 'pending');
      expect(notice, findsNothing);

      await tapKey(tester, 'banquet-refund-excess');
      await tapButton(tester, 'Qaytarish');
      expect(t.b.settlements[a]!['excess_status'], 'refunded');
      expect(t.p.drawerKicks, kicks + 1);
    },
  );

  testWidgets('the server cannot be read: nothing is sent, the request stays', (
    WidgetTester tester,
  ) async {
    final (BanquetTill t, String a) = await cancelNotArrived(tester);
    await tapButton(tester, 'Orqaga');
    neverArrives(t, '/banquets/$a', method: 'GET');
    await tapKey(tester, 'payout-ask');
    expect(question, findsNothing);
    expect(posts(t, '/cancellation'), 1);
    expect(notice, findsOneWidget);
  });

  for (final bool arrived in <bool>[false, true]) {
    testWidgets(
      'a deposit asked back by mistake, no answer, then "Ushlab qolish": ${arrived ? 'it was given back, so the drawer opens' : 'it is kept, not paid out'}',
      (WidgetTester tester) async {
        final BanquetTill t = BanquetTill();
        final P22 p = t.p;
        final String uuid = p.backend.seedBooking(
          tableId: 2,
          start: DateTime.utc(2026, 10, 22, 14),
          name: 'Jamshid aka',
          deposit: '300000.00',
        );
        final Map<String, Object?> payment =
            (p.backend.bookings[uuid]!['payments']! as List<Object?>).single!
                as Map<String, Object?>;
        payment['tender'] = 'cash';
        await pumpHome(tester, p.h, name: 'Malika Rahimova');
        t.leaveInDrawer(1000000);
        await openSection(tester, 'Bronlar');
        p.backend.bookings[uuid]!['status'] = 'no_show';
        await tapKey(tester, 'booking-$uuid');
        arrived ? t.loseAnswer('/refund', '') : neverArrives(t, '/refund');
        await tapText(tester, 'Qaytarish');
        await tester.tap(find.text('Mijoz bekor qildi'));
        await tester.pumpAndSettle();
        await tester.tap(buttonLabeled('Qaytarish').last);
        await tester.pumpAndSettle();
        await tester.pump(const Duration(seconds: 10));
        await tester.pumpAndSettle();
        expect(
          find.textContaining(RegExp(r"Zakladni\sqaytarish,\s300\s000\sso'm")),
          findsOneWidget,
        );

        await tapText(tester, 'Ushlab qolish');
        if (arrived) {
          expect(question, findsNothing);
          t.expectSentAgain('/refund');
          expect(p.drawerKicks, 1);
        } else {
          expect(question, findsOneWidget);
          await tapButton(tester, 'Kerak emas');
          await tester.tap(find.text('Mehmon kelmadi'));
          await tester.pumpAndSettle();
          await tester.tap(buttonLabeled('Ushlab qolish').last);
          await tester.pumpAndSettle();
          expect(payment['status'], 'retained');
          expect(p.drawerKicks, 0);
          expect(posts(t, '/refund'), 1);
        }
        expect(notice, findsNothing);
      },
    );
  }
}
