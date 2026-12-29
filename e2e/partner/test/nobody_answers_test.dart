@Timeout(Duration(minutes: 3))
library;

import 'package:test/test.dart';

import 'support/stage.dart';

/// Nobody answers: the owner after 90 seconds, an SMS after three minutes, over after ten.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test('manager, owner, group and SMS, then the alarm runs out', () async {
    final Shop shop = await stack.shop(telegram: true);
    final Person manager = await stack.person(shop, 'Ali');
    final Person owner = await stack.person(shop, 'Karim', role: 'owner');
    final AppPhone m = await stack.phone(manager);
    final AppPhone o = await stack.phone(owner);

    final String order = await stack.order(shop);
    await m.push('ring', order);
    await stack.settled(order);
    expect(await o.rings(order), isEmpty, reason: 'the owner comes second');
    expect((await stack.books(order)).tier, 1);

    // 90 seconds: the owner too, and the store's group
    await stack.pass(order, const Duration(seconds: 90));
    expect(await m.rings(order), <int>[1, 2]);
    expect(await o.rings(order), <int>[2]);
    Books books = await stack.books(order);
    expect(books.tier, 2);
    expect(
      books.deliveries.where((Delivery d) => d.channel == 'telegram').single,
      // Without a bot the reminder is written down and not sent
      (
        channel: 'telegram',
        tier: 2,
        seq: null,
        user: null,
        extra: null,
        status: 'disabled',
      ),
    );
    final int codes = (await stack.sms(owner.phone)).length;

    // Three minutes: an SMS to each of them, once
    await stack.pass(order, const Duration(seconds: 90));
    books = await stack.books(order);
    expect(books.tier, 3);
    for (final Person p in <Person>[owner, manager]) {
      expect((await stack.sms(p.phone)).skip(codes), <Matcher>[
        matches(r'^RIZQIM: #\S+ buyurtma 3 daqiqadan beri javobsiz$'),
      ], reason: p.name);
    }
    await stack.pass(order, const Duration(seconds: 60));
    expect(await stack.sms(owner.phone), hasLength(codes + 1));
    expect(
      (await stack.books(order)).deliveries
          .where((Delivery d) => d.channel == 'sms')
          .map((Delivery d) => (d.user, d.status)),
      unorderedEquals(<(int, String)>[
        (owner.id, 'sent'),
        (manager.id, 'sent'),
      ]),
    );

    // Ten minutes: over. The phones are told, the order still waits
    await m.alarm(order);
    await stack.pass(order, const Duration(minutes: 6));
    books = await stack.books(order);
    expect((books.state, books.order, books.ackVia), ('expired', 'new', null));
    for (final AppPhone p in <AppPhone>[m, o]) {
      expect(await p.push('stop', order), containsPair('reason', 'expired'));
      await p.quiet(order);
    }
    final int rings = books.rings;
    await stack.pass(order, const Duration(minutes: 5));
    expect((await stack.books(order)).rings, rings);

    // It can still be accepted; the alarm stays the one nobody answered in time
    await m.data.orders.accept(order).result;
    books = await stack.books(order);
    expect(
      (books.state, books.order, books.ackedBy),
      ('expired', 'accepted', manager.id),
    );
  });

  test(
    'a branch without a phone does not wait: the SMS goes after half a minute',
    () async {
      final Shop shop = await stack.shop();
      final Person owner = await stack.person(shop, 'Karim', role: 'owner');
      final String order = await stack.order(shop);
      await stack.settled(order);
      expect((await stack.books(order)).tier, 2);
      expect(await stack.sms(owner.phone), isEmpty);
      await stack.pass(order, const Duration(seconds: 30));
      expect(await stack.sms(owner.phone), <Matcher>[
        matches(r'^RIZQIM: #\S+ buyurtma javob kutmoqda$'),
      ]);
    },
  );
}
