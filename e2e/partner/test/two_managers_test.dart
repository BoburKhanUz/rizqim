@Timeout(Duration(minutes: 3))
library;

import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

import 'support/stage.dart';

/// A cash order rings on every manager's phone; the first answer silences all of them.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test(
    'a cash order rings at both managers, one accepts, the other\'s closes',
    () async {
      final Shop shop = await stack.shop();
      final Person ali = await stack.person(shop, 'Ali');
      final Person vali = await stack.person(shop, 'Vali');
      final Person gani = await stack.person(shop, 'Gani');
      final AppPhone a = await stack.phone(ali);
      final AppPhone b = await stack.phone(vali);
      // Off the screen: hears by pushes alone
      final AppPhone c = await stack.phone(gani);
      await c.inBackground();

      final String order = await stack.order(shop);
      final Json ring = await a.push('ring', order);
      expect(ring, containsPair('type', 'order_alert'));
      expect(ring, containsPair('kind', 'accept'));
      expect(ring, containsPair('seq', '1'));
      expect(ring, containsPair('order_uuid', order));
      expect(ring['android'], <String, Object?>{
        'priority': 'HIGH',
        'ttl': '30s',
      });
      await b.push('ring', order);
      await c.push('ring', order);
      // The open apps learn of it by the live channel, the third by its push
      expect((await a.alarm(order)).needsDecision, isTrue);
      await b.alarm(order);
      expect(c.data.alarms.ofOrder(order), isNull);
      await c.takePushes();
      expect(c.data.alarms.sounding.map((OpenAlert x) => x.orderUuid), <String>[
        order,
      ]);

      final AcceptResult mine = await a.data.orders.accept(order).result;
      expect(mine.outcome, AcceptOutcome.done);
      final Stopwatch watch = Stopwatch()..start();
      await b.quiet(order);
      // D2 of the plan: the others are silent within 5 seconds
      expect(watch.elapsed, lessThan(const Duration(seconds: 5)));
      for (final AppPhone p in <AppPhone>[a, b, c]) {
        final Json stop = await p.push('stop', order);
        expect(stop, containsPair('reason', 'accepted'));
        expect(stop, containsPair('body', 'Ali qabul qildi'));
        expect(stop['android'], <String, Object?>{
          'priority': 'HIGH',
          'ttl': '60s',
        });
      }
      await c.takePushes();
      expect(c.data.alarms.open, isEmpty);
      expect(a.data.alarms.open, isEmpty);

      // The second "Qabul" says who was first and accepts nothing
      final AcceptResult late = await b.data.orders.accept(order).result;
      expect(late.outcome, AcceptOutcome.byOther);
      expect(late.by?.name, 'Ali');
      final Books books = await stack.books(order);
      expect(
        (
          books.state,
          books.ackReason,
          books.ackVia,
          books.ackedBy,
          books.accepted,
        ),
        ('acked', 'accepted', 'partner_app', ali.id, 1),
      );
    },
  );

  test('both press at the same moment: one accepts', () async {
    final Shop shop = await stack.shop();
    final AppPhone a = await stack.phone(await stack.person(shop, 'Ali'));
    final AppPhone b = await stack.phone(await stack.person(shop, 'Vali'));
    final String order = await stack.order(shop);
    await a.alarm(order);
    await b.alarm(order);
    final List<AcceptResult> both = await Future.wait(<Future<AcceptResult>>[
      a.data.orders.accept(order).result,
      b.data.orders.accept(order).result,
    ]);
    expect(
      both.map((AcceptResult r) => r.outcome),
      unorderedEquals(<AcceptOutcome>[
        AcceptOutcome.done,
        AcceptOutcome.byOther,
      ]),
    );
    expect((await stack.books(order)).accepted, 1);
  });
}
