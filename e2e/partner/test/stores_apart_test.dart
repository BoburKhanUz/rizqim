@Timeout(Duration(minutes: 3))
library;

import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

import 'support/stage.dart';

/// The alarm of one store, or of one branch, is nobody else's.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test(
    'store B neither hears nor sees nor answers the alarm of store A',
    () async {
      final Shop a = await stack.shop(name: 'A');
      final Shop b = await stack.shop(name: 'B');
      final AppPhone ours = await stack.phone(await stack.person(a, 'Ali'));
      final AppPhone theirs = await stack.phone(
        await stack.person(b, 'Botir', role: 'owner'),
      );
      final String order = await stack.order(a);
      await ours.push('ring', order);
      // Through every step of the escalation
      await stack.pass(order, const Duration(minutes: 5));
      await theirs.data.refresh();
      expect(await theirs.pushes(), isEmpty);
      // What the server says, not only what the app shows: the app drops another store's alarm by itself
      final Json said = (await stack.send(
        'GET',
        'staff/alerts',
        token: theirs.token,
      )).body;
      expect((said['data']! as Json)['alerts'], isEmpty);
      expect(theirs.data.alarms.open, isEmpty);
      expect(theirs.data.orders.find(order), isNull);

      final int alert = (await stack.books(order)).alert;
      Future<int> tries(String method, String path, [Json? data]) async =>
          (await stack.send(
            method,
            path,
            token: theirs.token,
            data: data,
          )).status;
      expect(await tries('POST', 'staff/alerts/$alert/ack'), 404);
      expect(
        await tries('GET', 'staff/alerts?branch_id=${a.branches.first}'),
        404,
      );
      expect(
        await tries('POST', 'staff/orders/$order/status', <String, Object?>{
          'status': 'accepted',
        }),
        anyOf(403, 404),
      );
      expect((await stack.books(order)).state, 'ringing');

      // Their own rings there, and only there
      final String own = await stack.order(b);
      await theirs.push('ring', own);
      await stack.settled(own);
      expect(await ours.rings(own), isEmpty);
      expect((await theirs.alarm(own)).storeId, b.id);
    },
  );

  test('a manager of one branch hears that branch alone', () async {
    final Shop shop = await stack.shop(branches: 2);
    final AppPhone first = await stack.phone(
      await stack.person(shop, 'Ali', branch: shop.branches.first),
    );
    final AppPhone second = await stack.phone(
      await stack.person(shop, 'Vali', branch: shop.branches.last),
    );
    final String order = await stack.order(shop, branch: shop.branches.last);
    await second.push('ring', order);
    await stack.settled(order);
    await first.data.refresh();
    expect(await first.pushes(), isEmpty);
    expect(first.data.alarms.open, isEmpty);
    expect(second.data.alarms.open.map((OpenAlert x) => x.branchId), <int>[
      shop.branches.last,
    ]);
  });
}
