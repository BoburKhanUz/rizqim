@Timeout(Duration(minutes: 3))
library;

import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

import 'support/stage.dart';

/// A courier who pays in before the food leaves (docs/PHASE7_K2_PLAN.md 2.3): the partner app is told how much and by
/// whom, and goes on once the till has the money. The courier's own phone: e2e/courier.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test('cash_limit in the partner app, the money at the till, then the same '
      'order leaves', () async {
    final Shop shop = await stack.shop();
    await stack.couriersOn(shop, limit: '0.00');
    await stack.person(shop, 'Karim', role: 'owner');
    final Person courier = await stack.person(
      shop,
      'Sardor',
      role: 'courier',
      branch: shop.branches.first,
    );
    final Person cashier = await stack.person(
      shop,
      'Nodira',
      role: 'cashier',
      branch: shop.branches.first,
    );
    final AppPhone m = await stack.phone(await stack.person(shop, 'Ali'));
    final String till = await stack.till(shop.branches.first, cashier);
    Future<Json> atTheTill(String method, String path, [Json? data]) =>
        stack.call(
          method,
          'pos/$path',
          token: till,
          data: data,
          headers: <String, String>{'Idempotency-Key': random()},
        );
    final String shift =
        (await atTheTill('POST', 'shifts', <String, Object?>{
              'opening_cash': '0',
            }))['uuid']!
            as String;

    final String order = await stack.order(shop, delivery: true);
    await m.alarm(order);
    final OrdersRepository orders = m.data.orders;
    await orders.accept(order).result;
    await orders.setStatus(order, OrderStatus.preparing);
    await orders.setStatus(order, OrderStatus.ready);
    await orders.assignCourier(order, courierId: courier.id);

    Future<PartnerException> refused() async {
      try {
        await orders.setStatus(order, OrderStatus.onTheWay);
      } on PartnerException catch (e) {
        return e;
      }
      fail('it left without the money');
    }

    PartnerException e = await refused();
    expect(e.reason, PartnerRefusal.cashLimit);
    expect((e.cashDue, e.courierId), ('100000.00', courier.id));
    expect(e.assignFirst, isFalse);
    expect((await stack.books(order)).order, 'courier_assigned');

    Future<Json> receive(String amount) => atTheTill(
      'POST',
      'courier-cash/${courier.id}/receive',
      <String, Object?>{'counted_amount': amount, 'shift_uuid': shift},
    );
    await receive('40000.00');
    e = await refused();
    expect(e.cashDue, '60000.00');
    expect((await receive('60000.00'))['balance'], '-100000.00');
    expect(
      (await orders.setStatus(order, OrderStatus.onTheWay)).status,
      OrderStatus.onTheWay,
    );
    await orders.setStatus(order, OrderStatus.delivered);
    final Json block = await atTheTill('GET', 'shifts/$shift/courier-cash');
    expect(
      (block['received'], block['prepaid_undelivered']),
      ('100000.00', '0.00'),
    );
    expect(block['outstanding'], isEmpty);
  });
}
