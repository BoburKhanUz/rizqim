@Timeout(Duration(minutes: 3))
library;

import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

import 'support/stage.dart';

/// Paid online: accepted by itself, but somebody has to see it.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test(
    'paid by Click: rings as "seen", and "Ko\'rdim" silences every phone',
    () async {
      final Shop shop = await stack.shop();
      final Person ali = await stack.person(shop, 'Ali');
      final AppPhone a = await stack.phone(ali);
      final AppPhone b = await stack.phone(await stack.person(shop, 'Vali'));
      final String order = await stack.order(shop, pay: 'click');
      // Not paid yet: nothing for the store to do
      await a.data.refresh();
      expect(a.data.alarms.open, isEmpty);
      await stack.payByClick(order);

      expect(await a.push('ring', order), containsPair('kind', 'seen'));
      final OpenAlert alarm = await a.alarm(order);
      expect((alarm.needsDecision, alarm.paid), (false, true));
      await b.alarm(order);
      final AlertAck ack = await a.data.alarms.seen(alarm);
      expect(ack.by?.id, ali.id);
      await b.quiet(order);
      expect(await b.push('stop', order), containsPair('reason', 'seen'));
      final Books books = await stack.books(order);
      expect(
        (books.kind, books.state, books.ackReason, books.ackVia, books.order),
        ('seen', 'acked', 'seen', 'partner_app', 'accepted'),
      );
      expect(books.payment, 'paid');
    },
  );

  test('"Ko\'rdim" at the till silences the phones', () async {
    final Shop shop = await stack.shop();
    final Person cashier = await stack.person(
      shop,
      'Nodira',
      role: 'cashier',
      branch: shop.branches.first,
    );
    final AppPhone a = await stack.phone(await stack.person(shop, 'Ali'));
    final AppPhone o = await stack.phone(
      await stack.person(shop, 'Karim', role: 'owner'),
    );
    final String till = await stack.till(shop.branches.first, cashier);
    Future<Json> atTheTill(String order) async {
      final ({int status, Json body}) r = await stack.send(
        'GET',
        'pos/orders?scope=open',
        token: till,
      );
      return (r.body['data']! as List<Object?>).cast<Json>().singleWhere(
        (Json o) => o['uuid'] == order,
      );
    }

    final String order = await stack.order(shop, pay: 'click');
    await stack.payByClick(order);
    // Nobody at the till looks for a minute and a half: the owner's phone rings as well
    await a.push('ring', order);
    await stack.pass(order, const Duration(seconds: 90));
    await o.push('ring', order);
    expect(await atTheTill(order), containsPair('awaits_seen', true));

    await stack.call(
      'POST',
      'pos/order-alerts/$order/ack',
      token: till,
      headers: <String, String>{'Idempotency-Key': random()},
    );
    for (final AppPhone p in <AppPhone>[a, o]) {
      await p.quiet(order);
      final Json stop = await p.push('stop', order);
      expect(stop, containsPair('reason', 'seen'));
    }
    expect(await atTheTill(order), isNot(contains('awaits_seen')));
    final Books books = await stack.books(order);
    expect(
      (books.state, books.ackVia, books.ackReason, books.ackedBy),
      ('acked', 'pos', 'seen', cashier.id),
    );
    final int rings = books.rings;
    await stack.pass(order, const Duration(minutes: 5));
    expect((await stack.books(order)).rings, rings);
  });

  test('paid and seen by nobody: in the control centre after five minutes, until somebody sees it', () async {
    final Shop shop = await stack.shop();
    final AppPhone a = await stack.phone(await stack.person(shop, 'Ali'));
    final String operator = await stack.operator();
    Future<List<Json>> waiting() async {
      final Json today = await stack.call(
        'GET',
        'admin/today/attention?limit=20',
        token: operator,
      );
      return <Json>[
        for (final Json g in (today['groups']! as List<Object?>).cast<Json>())
          for (final Json i in (g['items']! as List<Object?>).cast<Json>())
            if (i['kind'] == 'order_paid_unseen' && i['store_id'] == shop.id) i,
      ];
    }

    final String order = await stack.order(shop, pay: 'click');
    await stack.payByClick(order);
    await a.push('ring', order);
    await stack.pass(order, const Duration(minutes: 4));
    expect(await waiting(), isEmpty);
    await stack.pass(order, const Duration(minutes: 1));
    expect(await waiting(), hasLength(1));
    // Also after the alarm itself has run out
    await stack.pass(order, const Duration(minutes: 5));
    expect((await stack.books(order)).state, 'expired');
    expect(await waiting(), hasLength(1));
    // Somebody starts to cook
    await a.data.orders.setStatus(order, OrderStatus.preparing);
    expect(await waiting(), isEmpty);
  });
}
