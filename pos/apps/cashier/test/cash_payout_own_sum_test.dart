import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/testing.dart';

import 'support/banquets.dart';
import 'support/p22.dart';

void main() {
  final Finder notice = find.textContaining("Oxirgi so'rovning javobi kelmadi");

  testWidgets('a kept cancellation with the manager\'s own sum, less is paid now (another till settled, a transfer voided): '
      'the cashier can still drop it and go on', (WidgetTester tester) async {
    final BanquetTill t = BanquetTill();
    final String a = t.b.seedEvent(date: '2026-11-11', status: 'confirmed');
    await pumpBanquets(tester, t, name: 'Malika Rahimova');
    await openEvent(tester, a);
    await tapKey(tester, 'banquet-cancel');
    await tapText(tester, 'Mijoz voz kechdi');
    await tapKey(tester, 'banquet-cancel-own');
    await enter(tester, 'banquet-cancel-amount', '12000000');
    await enter(tester, 'banquet-cancel-override', 'Zal boshqaga berilmadi');
    bool once = true;
    t.p.h.adapter.respond = (RequestOptions o) {
      if (o.method == 'POST' && once && o.uri.path.endsWith('/cancellation')) {
        once = false;
        throw DioException.connectionError(requestOptions: o, reason: 'gone');
      }
      // As BanquetCancellationService::compute, for the quote and the cancellation: more kept than is paid now
      if (!once &&
          o.uri.path.endsWith('/cancellation') &&
          (o.method == 'POST' || o.uri.queryParameters['retained'] != null)) {
        return const FakeResponse(422, <String, Object?>{
          'success': false,
          'message':
              "Ushlab qolinadigan summa 0 dan 7000000.00 so'mgacha bo'lsin.",
          'data': <String, Object?>{
            'reason': 'retained_invalid',
            'paid': '7000000.00',
          },
        });
      }
      return null;
    };
    await tapKey(tester, 'banquet-cancel-submit');
    await tapButton(tester, 'Orqaga');
    expect(notice, findsOneWidget);
    expect(t.p.h.adapter.to('POST', '/cancellation').length, 1);

    await tapKey(tester, 'payout-ask');
    final Finder question = find.byKey(
      const ValueKey<String>('payout-not-done'),
    );
    if (question.evaluate().isNotEmpty) {
      await tapButton(tester, 'Kerak emas');
    }
    // Asked, sent and refused, or dropped: but never kept for good
    expect(notice, findsNothing);
  });
}
