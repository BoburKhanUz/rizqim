import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_cashier/src/features/shift/shift_report_mapping.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// L wave: "Mijozga qaytariladigan pul" on the shift page: the cash of a marketplace order given back from the drawer,
/// once, also when the answer is lost; nothing on a server that does not know it, nothing without the internet.
void main() {
  const String uuid = '0c6f1d2e-1111-4a2b-9c3d-4e5f60718293';
  final Finder button = find.byKey(
    const ValueKey<String>('order-refund-$uuid'),
  );
  bool enabled(WidgetTester tester) =>
      tester.widget<RzButton>(button).onPressed != null;
  Iterable<RequestOptions> writes(P22 p) =>
      p.h.adapter.to('POST', '/order-refunds');
  Iterable<Map<String, Object?>> moves(P22 p) => p.backend.movements.where(
    (Map<String, Object?> m) => m['category'] == 'order_refund',
  );

  Future<void> pumps(WidgetTester tester) async {
    for (var i = 0; i < 10; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  Future<P22> till(
    WidgetTester tester, {
    SyncStore? offlineStore,
    String openingCash = '100000.00',
    bool known = true,
  }) async {
    final P22 p = P22(offlineStore: offlineStore);
    if (known) {
      p.backend.seedOrderRefund();
    } else {
      p.backend.orderRefunds = null;
    }
    p.state.openShift(openingCash: openingCash);
    await pumpHome(tester, p.h, size: const Size(1280, 1600));
    await openSection(tester, 'Smena');
    await tester.pumpAndSettle();
    return p;
  }

  Future<void> give(WidgetTester tester) async {
    await tester.ensureVisible(button);
    await tester.tap(button);
    await tester.pumpAndSettle();
    await tapButton(tester, 'Ha, berdim');
  }

  testWidgets('the cashier gives the money, the drawer and the list say it', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(tester);
    expect(find.text('Mijozga qaytariladigan pul'), findsOneWidget);
    expect(find.textContaining('#ORD-AB12CD'), findsOneWidget);
    final int kicks = p.drawerKicks;
    await give(tester);
    expect(moves(p).single['amount'], '20000.00');
    expect(writes(p).single.headers['Idempotency-Key'], isNotNull);
    expect(p.drawerKicks, kicks + 1);
    await tester.pumpAndSettle();
    expect(find.text('Mijozga qaytariladigan pul'), findsNothing);
    expect(reportOnlyCategories['order_refund'], 'Mijozga pul qaytarildi');
  });

  testWidgets('a lost answer: pressed again, the same key, the money once', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(tester);
    var left = 1;
    p.h.adapter.respond = (RequestOptions o) {
      if (left == 0 || !o.uri.path.endsWith('/pay')) return null;
      left--;
      throw DioException.connectionError(requestOptions: o, reason: 'lost');
    };
    await give(tester);
    await tester.pumpAndSettle();
    expect(find.textContaining('Javob kelmadi'), findsOneWidget);
    expect(moves(p), isEmpty);
    await give(tester);
    await tester.pumpAndSettle();
    expect(moves(p), hasLength(1));
    expect(<Object?>{
      for (final RequestOptions r in writes(p)) r.headers['Idempotency-Key'],
    }, hasLength(1));
  });

  testWidgets('not enough in the drawer: said with the sum, nothing written', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(tester, openingCash: '5000.00');
    await give(tester);
    await tester.pumpAndSettle();
    expect(find.textContaining('Kassada buncha naqd pul'), findsOneWidget);
    expect(moves(p), isEmpty);
  });

  testWidgets('a server that does not know it: no card, asked once', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(tester, known: false);
    await tester.pump(const Duration(minutes: 2));
    await tester.pumpAndSettle();
    expect(find.text('Mijozga qaytariladigan pul'), findsNothing);
    expect(p.h.adapter.to('GET', '/order-refunds'), hasLength(1));
    expect(find.byKey(const ValueKey<String>('z-open')), findsOneWidget);
  });

  testWidgets(
    'hours without the internet: off with a reason, the shift goes on',
    (WidgetTester tester) async {
      final SyncStore store = await SyncStore.open(MemorySyncStorage());
      final P22 p = await till(tester, offlineStore: store);
      expect(enabled(tester), isTrue);
      p.h.adapter.offline = true;
      unawaited(p.h.data.floor.load().then((_) {}, onError: (Object _) {}));
      await pumps(tester);
      expect(enabled(tester), isFalse);
      expect(find.byKey(const ValueKey<String>('z-open')), findsOneWidget);
      p.h.adapter.offline = false;
      unawaited(p.h.data.shifts.current().then((_) {}));
      await pumps(tester);
      expect(enabled(tester), isTrue);
    },
  );
}
