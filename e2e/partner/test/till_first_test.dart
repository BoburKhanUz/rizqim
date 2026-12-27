@Timeout(Duration(minutes: 3))
library;

import 'package:test/test.dart';

import 'support/stage.dart';

/// A branch with a till that is on: the first 15 seconds are the till's alone.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test('accepted at the till: no phone was ever pushed; not accepted: the phones ring after 15 s', () async {
    final Shop shop = await stack.shop();
    await stack.person(shop, 'Karim', role: 'owner');
    final Person cashier = await stack.person(
      shop,
      'Nodira',
      role: 'cashier',
      branch: shop.branches.first,
    );
    final AppPhone m = await stack.phone(await stack.person(shop, 'Ali'));
    final String till = await stack.till(shop.branches.first, cashier);

    final String order = await stack.order(shop);
    // The app shows it at once and keeps still until the phones' turn
    await m.alarm(order);
    expect(m.data.alarms.sounding, isEmpty);
    expect((await stack.books(order)).phonesAfter, 15);
    await stack.call(
      'POST',
      'pos/orders/$order/accept',
      token: till,
      headers: <String, String>{'Idempotency-Key': random()},
    );
    await m.quiet(order);
    await stack.pass(order, const Duration(minutes: 2));
    expect(await m.pushes(), isEmpty);
    final Books books = await stack.books(order);
    expect(
      (books.state, books.ackVia, books.ackedBy, books.rings),
      ('acked', 'pos', cashier.id, 0),
    );
    expect(books.deliveries, isEmpty);

    final String second = await stack.order(shop);
    await stack.settled(second);
    expect(await m.pushes(), isEmpty, reason: 'the till\'s 15 seconds');
    await stack.pass(second, const Duration(seconds: 15));
    expect(await m.rings(second), <int>[1]);
  });
}
