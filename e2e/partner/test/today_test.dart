@Timeout(Duration(minutes: 3))
library;

import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

import 'support/stage.dart';

Future<String> _accepted(
  Stack stack,
  Shop shop,
  AppPhone by,
  int? branch,
) async {
  final String order = await stack.order(shop, branch: branch);
  await by.data.orders.accept(order).result;
  return order;
}

Future<String> _delivered(
  Stack stack,
  Shop shop,
  AppPhone by,
  int? branch,
) async {
  final String order = await _accepted(stack, shop, by, branch);
  for (final OrderStatus s in <OrderStatus>[
    OrderStatus.preparing,
    OrderStatus.ready,
    OrderStatus.delivered,
  ]) {
    await by.data.orders.setStatus(order, s);
  }
  return order;
}

/// "Bugun" is the orders of the day, and the same figures as the panel's report; "Kechagi kun" is the panel's too.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test('delivered, cancelled, rejected, under way and unanswered', () async {
    final Shop shop = await stack.shop(branches: 2);
    final <int>[first, second] = shop.branches;
    final Person karim = await stack.person(shop, 'Karim', role: 'owner');
    final AppPhone o = await stack.phone(karim);
    Future<String> accepted({int? branch}) => _accepted(stack, shop, o, branch);
    Future<String> delivered({int? branch}) =>
        _delivered(stack, shop, o, branch);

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

  test('yesterday sold half of what the same weekday before did', () async {
    final Shop shop = await stack.shop(branches: 2);
    final Person karim = await stack.person(shop, 'Karim', role: 'owner');
    final AppPhone o = await stack.phone(karim);
    Future<DayStory> agrees({int? branch}) async {
      final DayStory s = await o.data.today.yesterday(branchId: branch);
      final Json panel = await stack.call(
        'GET',
        'owner/reports/day-story${branch == null ? '' : '?branch_id=$branch'}',
        token: await stack.miniApp(karim),
      );
      final DayStory theirs = DayStory.tryParse(panel)!;
      expect(
        (s.date, s.state, s.value, s.baseDate, s.difference, s.other),
        (
          theirs.date,
          theirs.state,
          theirs.value,
          theirs.baseDate,
          theirs.difference,
          theirs.other,
        ),
      );
      return s;
    }

    final int first = shop.branches.first;
    for (final int days in <int>[1, 8, 8]) {
      await stack.daysAgo(await _delivered(stack, shop, o, first), days);
    }
    final DayStory all = await agrees();
    expect(all.state, DayStoryState.compared);
    expect(all.direction, DayStoryDirection.down);
    // No dish of it has a cost
    expect(all.isProfit, isFalse);
    expect((all.value, all.difference), ('100000.00', '-100000.00'));
    expect(all.reasons, isNotEmpty);
    expect(all.hasNewerReasons, isFalse);
    expect(
      (await agrees(branch: shop.branches.last)).state,
      DayStoryState.noSales,
    );
  });
}
