@Timeout(Duration(minutes: 3))
library;

import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

import 'support/stage.dart';

const Storefront takesOrders = (
  card: true,
  menu: true,
  accepting: true,
  pickup: null,
  delivery: null,
);

/// "Pauza": closed to the customers of the marketplace until a time, and to nobody else.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  /// Closed on the card and in the menu, and no way through the checkout.
  Future<void> closed(Shop shop) async {
    final Storefront s = await stack.storefront(shop);
    expect((s.card, s.menu, s.accepting), (false, false, false));
    expect(s.pickup, isNotNull);
    expect(s.delivery, isNotNull);
    for (final bool delivery in <bool>[false, true]) {
      // Somebody whose cart was full before the pause
      expect((await stack.checkout(shop, delivery: delivery)).status, 400);
    }
  }

  /// The branch as the list of the panel and of the Mini App has it: its status and until when it is paused.
  Future<(Object?, Object?)> inPanel(String token) async {
    final ({int status, Json body}) r = await stack.send(
      'GET',
      'owner/branches',
      token: token,
    );
    final Json b = (r.body['data']! as List<Object?>).cast<Json>().single;
    return (b['status'], (b['pause'] as Json?)?['until']);
  }

  Future<StoreBranch> onPhone(AppPhone phone) async {
    await phone.data.refresh();
    return phone.data.branches.all.single;
  }

  test(
    'paused from one phone, over at its time: the orders already placed go on',
    () async {
      final Shop shop = await stack.shop();
      final int branch = shop.branches.single;
      final Person karim = await stack.person(shop, 'Karim', role: 'owner');
      final Person cashier = await stack.person(
        shop,
        'Nodira',
        role: 'cashier',
        branch: branch,
      );
      final AppPhone a = await stack.phone(await stack.person(shop, 'Ali'));
      final AppPhone o = await stack.phone(karim);
      final String panel = await stack.miniApp(karim);
      final String till = await stack.till(branch, cashier);
      expect(await stack.storefront(shop), takesOrders);

      final String cooking = await stack.order(shop);
      await a.data.orders.accept(cooking).result;
      final String waiting = await stack.order(shop, delivery: true);
      await a.alarm(waiting);

      final StoreBranch paused = await a.data.branches.pause(
        branch,
        minutes: 30,
      );
      expect(paused.state, BranchState.paused);
      await closed(shop);
      expect((await onPhone(o)).pausedUntil, paused.pausedUntil);
      final (Object? status, Object? until) = await inPanel(panel);
      expect(status, 'temporarily_closed');
      expect(DateTime.parse('$until'), paused.pausedUntil);

      // Cooked and handed over; the one nobody answered yet still rings, and is taken at the till
      await a.data.orders.setStatus(cooking, OrderStatus.preparing);
      await a.data.orders.setStatus(cooking, OrderStatus.ready);
      await a.data.orders.setStatus(cooking, OrderStatus.delivered);
      expect((await stack.books(cooking)).order, 'delivered');
      await stack.pass(waiting, const Duration(seconds: 15));
      expect(await a.rings(waiting), <int>[1]);
      await stack.call(
        'POST',
        'pos/orders/$waiting/accept',
        token: till,
        headers: <String, String>{'Idempotency-Key': random()},
      );
      await a.quiet(waiting);
      expect((await stack.books(waiting)).ackVia, 'pos');

      // Not over yet: the scheduler's run leaves it
      await stack.pausePasses(branch, const Duration(minutes: 29));
      await stack.scheduler('branches:end-pauses');
      await closed(shop);
      // Over: closed until the scheduler's next run, and the app says that it opens now
      await stack.pausePasses(branch, const Duration(minutes: 1));
      final StoreBranch over = await onPhone(o);
      expect(over.pauseLeft(o.data.clock.now()), Duration.zero);
      expect(over.state, BranchState.paused);
      await stack.scheduler('branches:end-pauses');
      expect(await stack.storefront(shop), takesOrders);
      expect((await onPhone(a)).state, BranchState.open);
      expect((await onPhone(o)).state, BranchState.open);
      expect(await inPanel(panel), ('active', null));
      // And a new order rings
      final String next = await stack.order(shop);
      await a.alarm(next);
      await o.alarm(next);
    },
  );

  test(
    'opened by hand from another phone, and by a status set by hand',
    () async {
      final Shop shop = await stack.shop();
      final int branch = shop.branches.single;
      final Person karim = await stack.person(shop, 'Karim', role: 'owner');
      final AppPhone a = await stack.phone(await stack.person(shop, 'Ali'));
      final AppPhone o = await stack.phone(karim);
      final String panel = await stack.miniApp(karim);

      await a.data.branches.pause(branch, minutes: 120);
      await closed(shop);
      expect((await o.data.branches.resume(branch)).state, BranchState.open);
      expect(await stack.storefront(shop), takesOrders);
      expect((await onPhone(a)).state, BranchState.open);
      expect(await inPanel(panel), ('active', null));

      // A form saved with new hours only: the pause goes on
      final StoreBranch paused = await a.data.branches.pause(
        branch,
        minutes: 15,
      );
      final String address = 'owner/branches/$branch';
      await stack.call(
        'PATCH',
        address,
        token: panel,
        data: <String, Object?>{'open_time': '00:00', 'close_time': '23:59'},
      );
      expect((await onPhone(a)).pausedUntil, paused.pausedUntil);
      await closed(shop);
      // One where the person opened the branch
      await stack.call(
        'PATCH',
        address,
        token: panel,
        data: <String, Object?>{'status': 'active'},
      );
      expect((await onPhone(a)).isPaused, isFalse);
      expect(await inPanel(panel), ('active', null));
      // The time of the ended pause closes and opens nothing any more
      await stack.scheduler('branches:end-pauses');
      expect(await inPanel(panel), ('active', null));
    },
  );

  test('one branch of two: the shop stays open, and only that branch takes no orders', () async {
    final Shop shop = await stack.shop(branches: 2);
    final int first = shop.branches.first;
    final int second = shop.branches.last;
    final AppPhone a = await stack.phone(await stack.person(shop, 'Ali'));
    await a.data.branches.pause(second, minutes: 60);
    // The customer lives next to the first one
    expect(await stack.storefront(shop), takesOrders);
    expect((await stack.checkout(shop, branch: second)).status, 400);
    await a.alarm(await stack.order(shop, branch: first));
    await a.data.branches.pause(first, minutes: 15);
    await closed(shop);
    await a.data.branches.resume(second);
    final Storefront s = await stack.storefront(shop);
    expect((s.card, s.menu), (true, true));
    expect(s.pickup, isNotNull, reason: 'the first one is still paused');
    await a.alarm(await stack.order(shop, branch: second));
  });
}
