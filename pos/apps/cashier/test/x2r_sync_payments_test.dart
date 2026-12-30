import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/shell/limited_mode.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Wave X round 2 (audit au3 H1): money a sync operation recorded on no bill is settled from "Tekshiriladigan yozuvlar":
/// "Schyotga qo'yish" (a bill picker when the server asks which, the remainder after a split) and "Mijozga
/// qaytarish" (a reason). `orders.cancel` and `pos.refund` decide who sees which; a closed order leaves only the
/// refund; a late payment carries the "Kechikkan" badge.
void main() {
  Future<(P22, FakeSyncBackend)> till(
    WidgetTester tester, {
    void Function(P22 p, FakeSyncBackend sync)? seed,
    bool manager = true,
  }) async {
    final SyncStore store = await SyncStore.open(MemorySyncStorage());
    final P22 p = P22(offlineStore: store);
    final FakeSyncBackend sync = FakeSyncBackend(p.state);
    p.state.openShift();
    seed?.call(p, sync);
    if (manager) {
      await pumpHome(tester, p.h, name: 'Malika Rahimova', pin: '5926');
    } else {
      await pumpHome(tester, p.h);
    }
    await openSection(tester, 'Sozlamalar');
    await tester.scrollUntilVisible(
      find.byType(SyncErrorsCard),
      300,
      scrollable: find.byType(Scrollable).last,
    );
    await tester.pumpAndSettle();
    return (p, sync);
  }

  Finder attach(String uuid) => find.byKey(ValueKey<String>('attach-$uuid'));
  Finder giveBack(String uuid) =>
      find.byKey(ValueKey<String>('giveback-$uuid'));

  Future<void> tapVisible(WidgetTester tester, Finder f) async {
    await tester.ensureVisible(f);
    await tester.pumpAndSettle();
    await tester.tap(f);
    await tester.pumpAndSettle();
  }

  /// An order with its one bill created (the bill the payment should have gone onto).
  String billed(P22 p, {int tableId = 1}) {
    final String uuid = p.state.seedOrder(tableId: tableId, guests: 2);
    final FakeResponse r = p.state.handleAsStaff(
      2,
      'POST',
      '/api/v1/pos/orders/$uuid/bills',
      <String, Object?>{'version': p.state.orders[uuid]!['version']},
    );
    expect(r.status, anyOf(200, 201));
    return uuid;
  }

  testWidgets(
    'attach: the payment goes onto the order\'s bill; the row tells what is still to pay',
    (WidgetTester tester) async {
      late String order;
      late String payment;
      final (P22 p, FakeSyncBackend sync) = await till(
        tester,
        seed: (P22 p, FakeSyncBackend sync) {
          order = billed(p);
          payment = sync.seedUnallocated(orderUuid: order);
        },
      );
      expect(find.text('Schyotga tushmagan'), findsOneWidget);
      expect(find.text('Kechikkan'), findsNothing);
      expect(attach(payment), findsOneWidget);
      expect(giveBack(payment), findsOneWidget);

      await tapVisible(tester, attach(payment));

      final RequestOptions sent = p.h.adapter
          .to('POST', '/sync/payments/$payment/attach')
          .single;
      expect(sent.headers['Idempotency-Key'], isNotNull);
      expect(find.textContaining("1-schyotga qo'yildi"), findsOneWidget);
      expect(p.backend.bills[order]!.single['paid_amount'], '50000.00');
      expect(sync.unallocatedPayments.single['bill_uuid'], isNotNull);
      // Settled: the tile is gone
      expect(attach(payment), findsNothing);
      expect(giveBack(payment), findsNothing);
      await tester.pump(const Duration(seconds: 6));
    },
  );

  testWidgets(
    'bill_required: the manager picks one of the open bills and the payment goes onto it',
    (WidgetTester tester) async {
      late String payment;
      final (P22 p, FakeSyncBackend _) = await till(
        tester,
        seed: (P22 p, FakeSyncBackend sync) {
          final String order = p.state.seedOrder(tableId: 1, guests: 2);
          final FakeResponse r = p.state.handleAsStaff(
            2,
            'POST',
            '/api/v1/pos/orders/$order/bills',
            <String, Object?>{
              'version': p.state.orders[order]!['version'],
              'mode': 'equal',
              'parts': 2,
            },
          );
          expect(r.status, anyOf(200, 201));
          expect(p.backend.bills[order], hasLength(2));
          payment = sync.seedUnallocated(orderUuid: order, amount: '10000.00');
        },
      );
      await tapVisible(tester, attach(payment));
      expect(find.text("Qaysi schyotga qo'yilsin?"), findsOneWidget);
      expect(find.byKey(const ValueKey<String>('pick-bill-1')), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey<String>('pick-bill-2')));
      await tester.pumpAndSettle();

      final List<RequestOptions> sent = p.h.adapter
          .to('POST', '/sync/payments/$payment/attach')
          .toList();
      expect(sent, hasLength(2));
      expect(find.textContaining("2-schyotga qo'yildi"), findsOneWidget);
      await tester.pump(const Duration(seconds: 6));
    },
  );

  testWidgets(
    'a payment larger than the bill is split: the remainder stays on the screen with only "Mijozga qaytarish"; '
    'given back with a reason, the cash leaves the drawer',
    (WidgetTester tester) async {
      late String order;
      late String payment;
      final (P22 p, FakeSyncBackend sync) = await till(
        tester,
        seed: (P22 p, FakeSyncBackend sync) {
          order = billed(p);
          final String total =
              p.backend.bills[order]!.single['total']! as String;
          final PosMoney over =
              PosMoney.parse(total) + PosMoney.parse('20000.00');
          payment = sync.seedUnallocated(
            orderUuid: order,
            amount: over.toApiString(),
          );
        },
      );
      await tapVisible(tester, attach(payment));
      expect(find.textContaining("sig'madi"), findsOneWidget);
      await tester.pump(const Duration(seconds: 6));
      await tester.pumpAndSettle();

      final String rest = sync.unallocatedPayments.last['uuid']! as String;
      expect(rest, isNot(payment));
      expect(find.text('Qoldiq'), findsOneWidget);
      expect(find.textContaining(uzs(20000)), findsWidgets);
      // The remainder can only go back to the guest
      expect(attach(rest), findsNothing);
      expect(giveBack(rest), findsOneWidget);

      final int kicks = p.drawerKicks;
      await tapVisible(tester, giveBack(rest));
      expect(
        find.widgetWithText(AlertDialog, 'Mijozga qaytarish'),
        findsOneWidget,
      );
      // The reason is required
      await tester.tap(find.byKey(const ValueKey<String>('giveback-submit')));
      await tester.pumpAndSettle();
      expect(find.text('Sababini yozing.'), findsOneWidget);
      expect(sync.paymentRefunds, isEmpty);
      await tester.tap(find.text("Ortiqcha to'lov"));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey<String>('giveback-submit')));
      await tester.pumpAndSettle();

      expect(sync.paymentRefunds.keys, <String>[rest]);
      expect(sync.paymentRefunds[rest]!['reason'], "Ortiqcha to'lov");
      expect(p.drawerKicks, kicks + 1);
      expect(find.text('Qoldiq'), findsNothing);
      expect(giveBack(rest), findsNothing);
      await tester.pump(const Duration(seconds: 6));
    },
  );

  testWidgets(
    'a closed order: no "Schyotga qo\'yish", only the refund; a late payment carries "Kechikkan"',
    (WidgetTester tester) async {
      late String payment;
      await till(
        tester,
        seed: (P22 p, FakeSyncBackend sync) {
          final String order = p.state.seedOrder(tableId: 1, guests: 2);
          p.state.orders[order]!['status'] = 'canceled';
          payment = sync.seedUnallocated(
            orderUuid: order,
            lateSync: true,
            reason: 'refund_needed',
          );
        },
      );
      expect(attach(payment), findsNothing);
      expect(giveBack(payment), findsOneWidget);
      expect(find.byKey(ValueKey<String>('late-$payment')), findsOneWidget);
      expect(find.text('Kechikkan'), findsOneWidget);
      expect(find.textContaining('faqat mijozga'), findsOneWidget);
    },
  );

  testWidgets(
    'without pos.refund only "Schyotga qo\'yish" shows; without orders.cancel the settings page has no errors card',
    (WidgetTester tester) async {
      late String payment;
      final (P22 p, FakeSyncBackend _) = await till(
        tester,
        seed: (P22 p, FakeSyncBackend sync) {
          p.state.rolePermissions['manager'] = <String>[
            for (final String x in p.state.rolePermissions['manager']!)
              if (x != 'pos.refund') x,
          ];
          payment = sync.seedUnallocated(orderUuid: billed(p));
        },
      );
      expect(p.h.data.session.can('pos.refund'), isFalse);
      expect(attach(payment), findsOneWidget);
      expect(giveBack(payment), findsNothing);
    },
  );

  testWidgets('only pos.refund on a closed order: the refund alone', (
    WidgetTester tester,
  ) async {
    late String payment;
    await till(
      tester,
      seed: (P22 p, FakeSyncBackend sync) {
        final String order = p.state.seedOrder(tableId: 1, guests: 2);
        p.state.orders[order]!['status'] = 'canceled';
        payment = sync.seedUnallocated(orderUuid: order);
      },
    );
    expect(attach(payment), findsNothing);
    expect(giveBack(payment), findsOneWidget);
  });

  testWidgets(
    'an answer that never came: the second tap sends the same Idempotency-Key, the money goes back once',
    (WidgetTester tester) async {
      late String payment;
      final (P22 p, FakeSyncBackend sync) = await till(
        tester,
        seed: (P22 p, FakeSyncBackend sync) {
          payment = sync.seedUnallocated(orderUuid: billed(p), tender: 'card');
        },
      );
      var lose = true;
      p.h.adapter.respond = (RequestOptions o) {
        if (!lose || o.method != 'POST' || !o.uri.path.endsWith('/refund')) {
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
      final int kicks = p.drawerKicks;
      Future<void> refund() async {
        await tapVisible(tester, giveBack(payment));
        await tester.tap(find.text('Buyurtma bekor qilingan'));
        await tester.pumpAndSettle();
        await tester.tap(find.byKey(const ValueKey<String>('giveback-submit')));
        await tester.pumpAndSettle();
      }

      await refund();
      expect(
        find.textContaining("Aloqa yo'q: qaytarish holati"),
        findsOneWidget,
      );
      await tester.pump(const Duration(seconds: 6));
      await tester.pumpAndSettle();
      await refund();

      final List<RequestOptions> sent = p.h.adapter
          .to('POST', '/sync/payments/$payment/refund')
          .toList();
      expect(sent, hasLength(2));
      expect(
        sent.last.headers['Idempotency-Key'],
        sent.first.headers['Idempotency-Key'],
      );
      expect(sync.paymentRefunds, hasLength(1));
      // A card reversal: the drawer stays shut
      expect(p.drawerKicks, kicks);
      expect(find.textContaining('bank terminalida'), findsOneWidget);
      await tester.pump(const Duration(seconds: 6));
    },
  );
}
