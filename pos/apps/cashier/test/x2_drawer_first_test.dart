import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/testing.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Audit F6: after a paid online cash sale whose answer carries no receipt (it is read with a GET), the cash drawer
/// used to wait for that GET (a slow link: the cashier holds the change in front of a closed drawer).
void main() {
  testWidgets('the drawer is kicked before the receipt is read; the receipt then prints without a second '
      'kick', (WidgetTester tester) async {
    final P22 p = P22();
    p.backend.nonFiscal = false;
    p.state.openShift();
    final String uuid = p.state.seedOrder(tableId: 1, guests: 2);
    await pumpHome(tester, p.h);
    await openBilling(tester, uuid);
    await tapButton(tester, 'Schyot tuzish');
    await tapText(tester, "To'lash: ", contains: true);

    int? kicksWhenRead;
    p.h.adapter.respond = (RequestOptions o) {
      if (o.method == 'GET' && o.uri.path.contains('/fiscal-receipts/')) {
        kicksWhenRead ??= p.h.printerFor('server-1').drawerOpens;
        return null;
      }
      if (o.method != 'POST' || !o.uri.path.endsWith('/payments')) return null;
      // An answer without `fiscal.receipt` (the receipt is read by its uuid)
      final String? auth = o.headers['Authorization'] as String?;
      final FakeResponse r = p.state.handle(
        o.method,
        o.uri.path,
        o.uri.queryParameters,
        o.data,
        auth?.replaceFirst('Bearer ', ''),
        idempotencyKey: o.headers['Idempotency-Key'] as String?,
      );
      final Map<String, Object?> body = (jsonDecode(jsonEncode(r.body)) as Map)
          .cast<String, Object?>();
      (((body['data']! as Map)['bill']! as Map)['fiscal']! as Map).remove(
        'receipt',
      );
      return FakeResponse(r.status, body);
    };
    await tapKey(tester, 'payment-submit');

    expect(kicksWhenRead, 1);
    expect(p.receipts.last, contains('SOTUV CHEKI'));
    expect(p.receipts.last, contains('Fiskal belgi:'));
    // Once
    expect(p.h.printerFor('server-1').drawerOpens, 1);
    expect(p.drawerKicks, 1);
  });
}
