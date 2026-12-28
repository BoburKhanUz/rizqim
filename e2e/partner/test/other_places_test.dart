@Timeout(Duration(minutes: 3))
library;

import 'package:test/test.dart';

import 'support/stage.dart';

/// Answered elsewhere: the phones go quiet all the same, and it is known where.
void main() {
  late Stack stack;
  late Shop shop;
  late Person ali;
  late Person vali;
  late AppPhone phone;
  setUpAll(() async {
    stack = await Stack.open();
    shop = await stack.shop();
    ali = await stack.person(shop, 'Ali');
    vali = await stack.person(shop, 'Vali');
    phone = await stack.phone(ali);
  });
  tearDownAll(() => stack.close());

  Future<void> accepted(
    String via,
    Future<void> Function(String) accept,
  ) async {
    final String order = await stack.order(shop);
    await phone.push('ring', order);
    await phone.alarm(order);
    await accept(order);
    await phone.quiet(order);
    final Json stop = await phone.push('stop', order);
    expect(stop, containsPair('reason', 'accepted'));
    expect(stop, containsPair('body', 'Vali qabul qildi'));
    final Books books = await stack.books(order);
    expect(
      (books.state, books.ackVia, books.ackedBy, books.order),
      ('acked', via, vali.id, 'accepted'),
    );
    // Nothing rings after it
    await stack.pass(order, const Duration(minutes: 2));
    expect(await phone.rings(order), <int>[1]);
  }

  test('in the Mini App', () async {
    final String token = await stack.miniApp(vali);
    await accepted(
      'miniapp',
      (String order) => stack.call(
        'POST',
        'staff/orders/$order/status',
        token: token,
        data: <String, Object?>{'status': 'accepted'},
      ),
    );
  });

  test(
    'in the Telegram group',
    () => accepted(
      'telegram',
      (String order) => stack.acceptInTelegram(order, vali),
    ),
  );

  test('the customer cancels', () async {
    final String order = await stack.order(shop);
    await phone.push('ring', order);
    await phone.alarm(order);
    await stack.call('POST', 'orders/$order/cancel', token: shop.customer);
    await phone.quiet(order);
    expect(await phone.push('stop', order), containsPair('reason', 'canceled'));
    expect((await stack.books(order)).state, 'void');
  });
}
