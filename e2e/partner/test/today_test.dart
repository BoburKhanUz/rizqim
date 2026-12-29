@Timeout(Duration(minutes: 3))
library;

import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

import 'support/stage.dart';

/// "Bugun" is the orders of the day, and the same figures as the panel's report.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test('delivered, cancelled, rejected, under way and unanswered', () async {
    final Shop shop = await stack.shop(branches: 2);
    final <int>[first, second] = shop.branches;
    final Person karim = await stack.person(shop, 'Karim', role: 'owner');
    final AppPhone o = await stack.phone(karim);
    final OrdersRepository orders = o.data.orders;

    Future<String> accepted({int? branch}) async {
      final String order = await stack.order(shop, branch: branch);
      await orders.accept(order).result;
      return order;
    }

    Future<void> delivered({int? branch}) async {
      final String order = await accepted(branch: branch);
      for (final OrderStatus s in <OrderStatus>[
        OrderStatus.preparing,
        OrderStatus.ready,
        OrderStatus.delivered,
      ]) {
        await orders.setStatus(order, s);
      }
    }

    // 100 000 so'm each
    await delivered();
    await delivered();
    await delivered(branch: second);
    await stack.call(
      'POST',
      'orders/${await stack.order(shop)}/cancel',
      token: shop.customer,
    );
    await accepted();
    final String missed = await stack.order(shop, branch: second);
    await o.push('ring', missed);
    const Duration rung = Duration(minutes: 11);
    // Just after midnight in Tashkent this alarm rang yesterday, and is counted there
    final String rangOn = DateTime.now()
        .toUtc()
        .add(const Duration(hours: 5))
        .subtract(rung)
        .toIso8601String()
        .substring(0, 10);
    await stack.pass(missed, rung);
    expect((await stack.books(missed)).state, 'expired');

    final String panel = await stack.miniApp(karim);
    Future<TodaySummary> agrees({int? branch}) async {
      final TodaySummary t = await o.data.today.load(branchId: branch);
      final Json report = await stack.call(
        'GET',
        'owner/reports/sales?from=${t.day}&to=${t.day}'
            '${branch == null ? '' : '&branch_id=$branch'}',
        token: panel,
      );
      final Json s = report['summary']! as Json;
      expect(
        <Object?>[
          t.ordersCount,
          t.deliveredCount,
          t.canceledCount,
          t.refundedCount,
          t.activeCount,
          t.revenue,
          t.averageCheck,
        ],
        <Object?>[
          s['orders_count'],
          s['delivered_count'],
          s['canceled_count'],
          s['refunded_count'],
          s['active_count'],
          s['revenue'],
          s['average_check'],
        ],
        reason: '$s',
      );
      return t;
    }

    final TodaySummary all = await agrees();
    expect(
      (all.ordersCount, all.deliveredCount, all.canceledCount, all.activeCount),
      (6, 3, 1, 2),
    );
    expect((all.revenue, all.averageCheck), ('300000.00', '100000.00'));
    final int missedToday = rangOn == all.day ? 1 : 0;
    expect((all.answeredAlarms, all.missedAlarms), (4, missedToday));
    expect(
      <String, int>{for (final TodayStatus s in all.byStatus) s.code: s.count},
      <String, int>{'new': 1, 'accepted': 1, 'delivered': 3, 'canceled': 1},
    );
    final TodaySummary there = await agrees(branch: second);
    expect((there.ordersCount, there.revenue), (2, '100000.00'));
    expect((there.answeredAlarms, there.missedAlarms), (1, missedToday));
    expect((await agrees(branch: first)).ordersCount, 4);
  });
}
