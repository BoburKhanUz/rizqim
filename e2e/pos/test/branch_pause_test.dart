/// "Pauza" in the partner app (Phase 8, H2) on the real stack (the seed's `pauza` store): the branch is closed to the
/// customers of the marketplace, and the till does not notice. It sells, takes the payment and gives the receipt; a dish
/// stopped in the app is off the till's menu, an ingredient stopped at the till is in the app's stop-list and is switched
/// on again there; an online order accepted before is cooked and handed over. The pause ends by the scheduler's command at
/// its time, then once more by hand, and the shift closes to the so'm.
@Timeout(Duration(minutes: 3))
library;

import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

import 'support/backend.dart';
import 'support/kitchen.dart';
import 'support/menu.dart';
import 'support/pilot.dart';
import 'support/stack.dart';

void main() {
  late PilotDay day;
  late Terminal till;
  late Menu menu;
  late OnlineOrderRepository online;
  late Panel customer;

  /// The owner's phone: the same routes and the same sign-in as the partner app.
  late Panel app;
  late int branch;
  late String pause;

  setUpAll(() async {
    day = await PilotDay.start(
      'pauza',
      profile: 'lagmonxona',
      modules: <String, bool>{'ingredient_stoplist': true},
    );
    app = day.owner;
    branch = day.seed.branchId;
    pause = '/v1/owner/branches/$branch/pause';
    customer = Panel(
      day.config.apiUrl,
      jsonDecode(
        await phpScript('branch_pause.php', <String>[
          'start',
          '${day.seed.storeId}',
        ]),
      ) as String,
    );
    till = await day.device('till', staffKey: 'cashier', listen: true);
    menu = await day.menu(till, PosChannel.takeaway);
    online = OnlineOrderRepository(till.pos.http);
    await day.openShift(till, const PosMoney.som(100000));
  });

  tearDownAll(() async {
    customer.close();
    await day.dispose();
  });

  Future<Response<Object?>> place() => customer.send(
    'POST',
    '/v1/orders',
    body: <String, Object?>{
      'store_id': day.seed.storeId,
      'branch_id': branch,
      'type': 'pickup',
      'payment_method': 'cash',
      'items': <Map<String, Object?>>[
        <String, Object?>{
          'variant_id': menu.variant('Shashlik').uuid,
          'quantity': '2',
        },
      ],
    },
  );

  Future<String> placed() async {
    final Response<Object?> r = await place();
    expect(r.statusCode, 201, reason: '${r.data}');
    return asMap(asMap(r.data)['data'])['order_uuid']! as String;
  }

  Future<void> refused() async {
    final Response<Object?> r = await place();
    expect(r.statusCode, 400, reason: '${r.data}');
  }

  Future<void> sell(String what, String dish) => day.counterSale(
    what,
    menu.inputs(<Dish>[Dish.of(dish, 1)]),
    (PosMoney total) => <PosTenderInput>[PilotDay.cash(total)],
  );

  /// The till reads what is stopped when it hears `menu.availability_changed`: this waits for the event and for the
  /// menu after it.
  Future<void> tillHears(
    String dish, {
    required bool available,
    required Future<Object?> Function() after,
  }) async {
    int heard() =>
        till.log!.where((PosEvent e) => e is PosMenuAvailabilityChanged).length;
    final int before = heard();
    await after();
    await eventually<bool>(
      () async => heard() > before ? true : null,
      what: 'menu.availability_changed at the till ($dish)',
    );
    await till.pos.catalog.refreshAvailability(storeId: day.seed.storeId);
    expect(
      till.pos.catalog
          .cached(PosChannel.takeaway)!
          .isProductAvailable(menu.product(dish)),
      available,
      reason: '$dish on the till\'s menu',
    );
  }

  Future<List<Map<String, Object?>>> stopList() async => asList(
    (await app.object(
      'GET',
      '/v1/owner/stop-list',
      query: <String, Object?>{'branch_id': branch},
    ))['entries'],
  );

  Future<Object?> lift(Object? id) => app.data(
    'DELETE',
    '/v1/owner/stop-list/$id',
    query: <String, Object?>{'branch_id': branch},
  );

  test('paused: the customer is refused, the till sells, the stop-lists meet, '
      'the accepted order goes on', () async {
    final String accepted = await placed();
    await online.accept(accepted);

    final Map<String, Object?> paused = await app.object(
      'POST',
      pause,
      body: <String, Object?>{'minutes': 60},
    );
    expect(paused['status'], 'temporarily_closed');
    await refused();
    await sell('during the pause', 'Osh');
    // The whole menu read anew too, not only what is stopped on it
    menu = await day.menu(till, PosChannel.takeaway);
    expect(menu.catalog.isProductAvailable(menu.product('Shashlik')), isTrue);

    // The app -> the till
    late Object? stop;
    await tillHears(
      'Achichuk',
      available: false,
      after: () async => stop = (await app.object(
        'POST',
        '/v1/owner/stop-list',
        body: <String, Object?>{
          'branch_id': branch,
          'type': 'product',
          'id': menu.product('Achichuk').id,
          'reason': 'Pomidor tugadi',
        },
      ))['id'],
    );
    await expectLater(
      sell('stopped', 'Achichuk'),
      throwsA(isA<PosException>().having((e) => e.statusCode, 'status', 422)),
    );
    await tillHears('Achichuk', available: true, after: () => lift(stop));
    await sell('on sale again', 'Achichuk');

    // The till -> the app
    final int meat =
        (asMap(
                  await app.data(
                    'POST',
                    '/v1/owner/ingredients',
                    body: <String, Object?>{'name': "Qo'y go'shti"},
                  ),
                )['id']!
                as num)
            .toInt();
    await app.data(
      'PUT',
      '/v1/owner/ingredients/$meat/products',
      body: <String, Object?>{
        'links': <Object?>[
          <String, Object?>{'product_id': menu.product('Shashlik').id},
        ],
      },
    );
    await till.signIn('manager');
    await tillHears(
      'Shashlik',
      available: false,
      after: () => till.pos.ingredients.stop(meat, reason: "Go'sht kelmadi"),
    );
    final Map<String, Object?> tills = (await stopList()).single;
    expect(
      (tills['type'], tills['subject_id'], tills['reason']),
      ('ingredient', meat, "Go'sht kelmadi"),
    );
    // Switched on again in the app, not where it was stopped
    await tillHears(
      'Shashlik',
      available: true,
      after: () => lift(tills['id']),
    );
    await till.signIn('cashier');

    // The order of before the pause: cooked, handed over
    final Terminal kds = await day.device('kds', staffKey: 'cook');
    final KitchenTicket ticket = await eventually<KitchenTicket>(
      () async => (await kds.client.kitchen.tickets()).tickets
          .where((KitchenTicket t) => t.uuid == accepted)
          .firstOrNull,
      what: 'the ticket of the online order',
    );
    for (final KitchenLine line in ticket.lines) {
      await kds.client.kitchen.bumpLine(accepted, line.id);
    }
    expect(
      (await till.pos.orders.openOrders())
          .singleWhere((PosOpenOrder o) => o.uuid == accepted)
          .status,
      'ready',
    );
    await till.client.dio.post<Object?>(
      '/v1/staff/orders/$accepted/status',
      data: <String, Object?>{'status': 'delivered'},
    );
    await refused();
  });

  test('over at its time, and once more by hand: the customer orders and the '
      'till takes it', () async {
    // The hour of the pause goes by: its row is an hour older
    await phpScript('branch_pause.php', <String>['passes', '$branch']);
    await refused();
    await artisan(<String>['branches:end-pauses']);
    expect((await online.accept(await placed())).status, 'accepted');

    await app.data('POST', pause, body: <String, Object?>{'minutes': 15});
    await refused();
    final Map<String, Object?> opened = await app.object('DELETE', pause);
    expect((opened['status'], opened['pause']), ('active', null));
    expect((await online.accept(await placed())).status, 'accepted');

    await day.closeDay();
  });
}
