import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/features/order_detail/order_actions.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/orders_world.dart';

void main() {
  group('accepting', () {
    testWidgets('one tap, one request, one result', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      await open(tester, w);
      await tapKey(tester, 'orders-tile-${o.uuid}');
      await tapKey(tester, 'detail-accept');
      expect(w.statusCalls(o.uuid), <Json>[
        <String, Object?>{'status': 'accepted', 'expect_status': 'new'},
      ]);
      expect(textIn(tester, 'detail-notice'), 'Buyurtma qabul qilindi');
      expect(byKey('detail-accept'), findsNothing);
      expect(byKey('detail-reject'), findsNothing);
      expect(byKey('detail-step-preparing'), findsOneWidget);
      expect(textIn(tester, 'detail-accepted-by'), 'Qabul qilgan: Ali');
    });

    testWidgets('not paid yet: grey, "To\'lov kutilmoqda", nothing to accept', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(
        paymentMethod: 'click',
        paid: false,
      );
      await open(tester, w);
      // Not the store's work: no new order waits and nothing rings
      expect(w.data.orders.newOrders, isEmpty);
      expect(w.server.alertOf(o.uuid), isNull);
      await tapKey(tester, 'orders-tab-active');
      expect(
        textIn(tester, 'orders-tile-${o.uuid}'),
        contains("To'lov kutilmoqda"),
      );
      // Also from the list's row alone, before the server says what may follow
      expect(
        OrderActions.of(w.data.orders.find(o.uuid)!, w.data.session.can).accept,
        isFalse,
      );
      await tapKey(tester, 'orders-tile-${o.uuid}');
      expect(byKey('detail-accept'), findsNothing);
      expect(byKey('detail-cancel'), findsNothing);
      // It may be turned down all the same
      expect(byKey('detail-reject'), findsOneWidget);
    });

    testWidgets('a double tap is one request', (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      final Completer<void> gate = Completer<void>();
      w.server.fault('/status', kind: FaultKind.slow, gate: gate);
      await open(tester, w);
      await openDetail(tester, o.uuid);
      await tester.tap(byKey('detail-accept'));
      // Also before the button was drawn again
      await tester.tap(byKey('detail-accept'), warnIfMissed: false);
      await settle(tester);
      await tester.tap(byKey('detail-accept'), warnIfMissed: false);
      await settle(tester);
      expect(textIn(tester, 'detail-accept'), 'Qabul qilinmoqda');
      expect(byKey('detail-notice'), findsNothing);
      gate.complete();
      await settle(tester);
      expect(w.statusCalls(o.uuid), hasLength(1));
      expect(textIn(tester, 'detail-notice'), 'Buyurtma qabul qilindi');
    });

    testWidgets(
      'offline it goes on trying; the connection is back: one honest "accepted"',
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld();
        final FakeOrder o = w.server.addOrder();
        await open(tester, w);
        await openDetail(tester, o.uuid);
        w.server.offline = true;
        await tapKey(tester, 'detail-accept');
        await tester.pump(const Duration(seconds: 25));
        expect(o.status, OrderStatus.newOrder);
        // Nothing is claimed while nobody knows
        expect(byKey('detail-notice'), findsNothing);
        expect(byKey('detail-accept-retry'), findsOneWidget);
        w.server.offline = false;
        await tester.pump(const Duration(seconds: 6));
        await settle(tester);
        expect(o.status, OrderStatus.accepted);
        expect(textIn(tester, 'detail-notice'), 'Buyurtma qabul qilindi');
      },
    );

    testWidgets('a minute without an answer: "check the list", and checking', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      await open(tester, w);
      await openDetail(tester, o.uuid);
      w.server.offline = true;
      await tapKey(tester, 'detail-accept');
      await tester.pump(const Duration(seconds: 55));
      expect(byKey('detail-notice'), findsNothing);
      await tester.pump(const Duration(seconds: 6));
      await settle(tester);
      expect(textIn(tester, 'detail-notice'), contains("ro'yxatni tekshiring"));
      expect(textIn(tester, 'detail-notice'), isNot(contains('qabul qilindi')));
      // It had arrived after all, or a colleague did it
      w.server
        ..offline = false
        ..acceptBy(o.uuid, 32);
      await tester.tap(find.text('Tekshirish'));
      await settle(tester);
      expect(byKey('detail-notice'), findsNothing);
      expect(textIn(tester, 'detail-accepted-by'), 'Qabul qilgan: Nodira');
    });

    testWidgets('the packaging is one of the sums', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder()..packaging = '3000.00';
      await open(tester, w);
      await openDetail(tester, o.uuid);
      expect(find.text('Qadoq'), findsOneWidget);
    });

    testWidgets('a pickup for later says for when, on its tile too', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(type: OrderType.pickup);
      o.pickupAt = o.createdAt.add(const Duration(hours: 5));
      await open(tester, w);
      expect(find.textContaining('Keyinroq olib ketadi: '), findsOneWidget);
      await openDetail(tester, o.uuid);
      expect(
        textIn(tester, 'detail-pickup-later'),
        allOf(contains('Keyinroq olib ketadi: '), contains('boshlash vaqti: ')),
      );
    });

    testWidgets('a colleague was first: named', (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      await open(tester, w);
      await openDetail(tester, o.uuid);
      w.server.acceptBy(o.uuid, 32);
      await tapKey(tester, 'detail-accept');
      expect(textIn(tester, 'detail-notice'), 'Nodira qabul qildi');
    });

    testWidgets('cancelled meanwhile: said so', (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      await open(tester, w);
      await openDetail(tester, o.uuid);
      w.server.move(o.uuid, OrderStatus.canceled, reason: 'customer_request');
      await tapKey(tester, 'detail-accept');
      expect(textIn(tester, 'detail-notice'), contains('Bekor qilindi'));
      expect(byKey('detail-accept'), findsNothing);
    });

    testWidgets(
      'left before the answer: the list tells it; opened again: it is still going on',
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld();
        final FakeOrder o = w.server.addOrder();
        await open(tester, w);
        await openDetail(tester, o.uuid);
        w.server.offline = true;
        await tapKey(tester, 'detail-accept');
        await back(tester);
        expect(
          textIn(tester, 'orders-tile-${o.uuid}'),
          contains('Qabul qilinmoqda'),
        );
        await openDetail(tester, o.uuid);
        expect(textIn(tester, 'detail-accept'), 'Qabul qilinmoqda');
        await back(tester);
        w.server
          ..offline = false
          ..acceptBy(o.uuid, 32);
        await tester.pump(const Duration(seconds: 6));
        await settle(tester);
        expect(find.text('${o.shortCode}: Nodira qabul qildi'), findsOneWidget);
      },
    );
  });

  group("left before the answer, with another order's screen on top", () {
    for (final (
          String name,
          String told,
          void Function(OrdersWorld, FakeOrder) happens,
        )
        in <(String, String, void Function(OrdersWorld, FakeOrder))>[
          ('done', 'Buyurtma qabul qilindi', (_, _) {}),
          (
            'a colleague was first',
            'Nodira qabul qildi',
            (OrdersWorld w, FakeOrder o) => w.server.acceptBy(o.uuid, 32),
          ),
          (
            'cancelled',
            'Qabul qilinmadi: buyurtma endi «Bekor qilindi»',
            (OrdersWorld w, FakeOrder o) => w.server.move(
              o.uuid,
              OrderStatus.canceled,
              reason: 'customer_request',
            ),
          ),
          (
            'refused',
            "Sizda bu amalga ruxsat yo'q.",
            (OrdersWorld w, FakeOrder o) {
              final FakeStaff me = w.server.staff[31]!;
              me.permissions = <String>{...me.permissions}
                ..remove('orders.manage');
            },
          ),
          (
            'unknown',
            "Serverdan javob kelmadi. Buyurtma qabul qilingan-qilinmagani noma'lum: ro'yxatni tekshiring.",
            (_, _) {},
          ),
        ]) {
      testWidgets('$name: told once, with its number, on the way back', (
        WidgetTester tester,
      ) async {
        final OrdersWorld w = OrdersWorld();
        final FakeOrder o = w.server.addOrder();
        final FakeOrder other = w.server.addOrder();
        await open(tester, w);
        await openDetail(tester, o.uuid);
        w.server.offline = true;
        await tapKey(tester, 'detail-accept');
        await back(tester);
        await openDetail(tester, other.uuid);
        happens(w, o);
        if (name == 'unknown') {
          await tester.pump(const Duration(seconds: 62));
        } else {
          w.server.offline = false;
          await tester.pump(const Duration(seconds: 10));
        }
        await settle(tester);
        w.server.offline = false;
        // Nothing covers the buttons of the order that is read now
        expect(byKey('detail-notice'), findsNothing);
        expect(find.textContaining(told), findsNothing);
        await back(tester);
        expect(find.text('${o.shortCode}: $told'), findsOneWidget);
        await tester.pump(const Duration(seconds: 12));
        await settle(tester);
        expect(find.textContaining(told), findsNothing);
        await openDetail(tester, other.uuid);
        await back(tester);
        expect(find.textContaining(told), findsNothing);
      });
    }

    testWidgets(
      "on its own screen it is told there, and not again in the list",
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld();
        final FakeOrder o = w.server.addOrder();
        final FakeOrder other = w.server.addOrder();
        await open(tester, w);
        await openDetail(tester, o.uuid);
        w.server.offline = true;
        await tapKey(tester, 'detail-accept');
        // An alarm opened the other one over it
        await openDetail(tester, other.uuid);
        w.server.offline = false;
        await tester.pump(const Duration(seconds: 10));
        await settle(tester);
        expect(byKey('detail-notice'), findsNothing);
        await back(tester);
        expect(textIn(tester, 'detail-notice'), 'Buyurtma qabul qilindi');
        await back(tester);
        expect(find.textContaining('${o.shortCode}: '), findsNothing);
      },
    );

    testWidgets('two of them: both are told', (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder a = w.server.addOrder();
      final FakeOrder b = w.server.addOrder();
      final FakeOrder other = w.server.addOrder();
      await open(tester, w);
      w.server.offline = true;
      for (final FakeOrder o in <FakeOrder>[a, b]) {
        await openDetail(tester, o.uuid);
        await tapKey(tester, 'detail-accept');
        await back(tester);
      }
      await openDetail(tester, other.uuid);
      w.server
        ..acceptBy(b.uuid, 32)
        ..offline = false;
      await tester.pump(const Duration(seconds: 10));
      await settle(tester);
      await back(tester);
      // In the order their answers came
      for (final String line in <String>[
        '${a.shortCode}: Buyurtma qabul qilindi',
        '${b.shortCode}: Nodira qabul qildi',
      ]) {
        expect(find.textContaining(line), findsOneWidget);
      }
    });
  });

  group('the next steps', () {
    Future<List<String>> buttons(
      WidgetTester tester,
      OrderType type,
      OrderStatus status, {
      bool courier = false,
      String channel = 'telegram',
      int staffId = 31,
      Set<String>? permissions,
    }) async {
      final OrdersWorld w = OrdersWorld(staffId: staffId);
      if (permissions != null) {
        w.server.addStaff(
          id: staffId,
          name: 'Said',
          branchId: 12,
          permissions: permissions,
        );
      }
      final FakeOrder o = w.server.addOrder(
        type: type,
        status: status,
        channel: channel,
      );
      if (courier) {
        o.courier = w.server.addStaff(
          name: 'Sardor',
          role: 'courier',
          branchId: 12,
        );
      }
      await open(tester, w);
      await openDetail(tester, o.uuid);
      return <String>[
        for (final String key in <String>[
          'accept',
          'step-preparing',
          'step-ready',
          'step-on_the_way',
          'step-delivered',
          'courier',
          'reject',
          'cancel',
        ])
          if (byKey('detail-$key').evaluate().isNotEmpty) key,
      ];
    }

    for (final (
          OrderType type,
          OrderStatus status,
          bool courier,
          List<String> want,
        )
        in <(OrderType, OrderStatus, bool, List<String>)>[
          (
            OrderType.delivery,
            OrderStatus.newOrder,
            false,
            <String>['accept', 'reject'],
          ),
          (
            OrderType.delivery,
            OrderStatus.accepted,
            false,
            <String>['step-preparing', 'cancel'],
          ),
          (
            OrderType.delivery,
            OrderStatus.preparing,
            false,
            <String>['step-ready', 'courier', 'cancel'],
          ),
          (
            OrderType.delivery,
            OrderStatus.ready,
            false,
            <String>['courier', 'cancel'],
          ),
          (
            OrderType.delivery,
            OrderStatus.courierAssigned,
            true,
            <String>['step-on_the_way', 'courier', 'cancel'],
          ),
          (
            OrderType.delivery,
            OrderStatus.onTheWay,
            true,
            <String>['step-delivered', 'cancel'],
          ),
          (OrderType.delivery, OrderStatus.delivered, true, <String>[]),
          (
            OrderType.pickup,
            OrderStatus.newOrder,
            false,
            <String>['accept', 'reject'],
          ),
          (
            OrderType.pickup,
            OrderStatus.preparing,
            false,
            <String>['step-ready', 'cancel'],
          ),
          (
            OrderType.pickup,
            OrderStatus.ready,
            false,
            <String>['step-delivered', 'cancel'],
          ),
          (OrderType.pickup, OrderStatus.canceled, false, <String>[]),
        ]) {
      testWidgets('${type.wire} ${status.wire}: $want', (
        WidgetTester tester,
      ) async {
        expect(await buttons(tester, type, status, courier: courier), want);
      });
    }

    testWidgets(
      "a till's order goes through the kitchen and ends at the till",
      (WidgetTester tester) async {
        expect(
          await buttons(
            tester,
            OrderType.pickup,
            OrderStatus.preparing,
            channel: 'pos_takeaway',
          ),
          <String>['step-ready'],
        );
        expect(find.textContaining('kassada'), findsOneWidget);
      },
    );

    testWidgets('only what the session allows', (WidgetTester tester) async {
      expect(
        await buttons(
          tester,
          OrderType.delivery,
          OrderStatus.newOrder,
          staffId: 90,
          permissions: <String>{'orders.view', 'orders.manage'},
        ),
        <String>['accept'],
      );
    });

    testWidgets('seeing is not changing', (WidgetTester tester) async {
      expect(
        await buttons(
          tester,
          OrderType.delivery,
          OrderStatus.preparing,
          staffId: 90,
          permissions: <String>{'orders.view'},
        ),
        isEmpty,
      );
    });

    testWidgets('a ready delivery without a courier goes with who presses', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      w.server.stores.values.first.selfDelivery = true;
      final FakeOrder o = w.server.addOrder(status: OrderStatus.ready);
      await open(tester, w);
      await openDetail(tester, o.uuid);
      expect(
        textIn(tester, 'detail-you-carry'),
        "Kuryer biriktirilmagan. Buni bossangiz, buyurtmani o'zingiz yetkazasiz.",
      );
      // A courier may still be chosen
      expect(byKey('detail-courier'), findsOneWidget);
      await tapKey(tester, 'detail-step-on_the_way');
      expect(o.status, OrderStatus.onTheWay);
      expect(o.courier?.id, 31);
      expect(byKey('detail-notice'), findsNothing);
      expect(byKey('detail-you-carry'), findsNothing);
      expect(byKey('detail-step-delivered'), findsOneWidget);
    });

    testWidgets('it says who was faster', (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      w.server.stores.values.first.selfDelivery = true;
      final FakeOrder o = w.server.addOrder(status: OrderStatus.ready);
      final FakeStaff other = w.server.addStaff(
        name: 'Dilshod',
        branchId: 12,
        permissions: <String>{'orders.view', 'orders.manage'},
      );
      await open(tester, w);
      await openDetail(tester, o.uuid);
      // Gone with somebody else, and this phone has not heard of it
      o.courier = other;
      w.server.move(o.uuid, OrderStatus.onTheWay, by: other.id);
      await tapKey(tester, 'detail-step-on_the_way');
      expect(textIn(tester, 'detail-notice'), 'Buyurtmani Dilshod olib ketdi.');
      expect(o.courier, other);
    });

    testWidgets('the steps of a courier need the right to send couriers', (
      WidgetTester tester,
    ) async {
      expect(
        await buttons(
          tester,
          OrderType.delivery,
          OrderStatus.onTheWay,
          courier: true,
          staffId: 90,
          permissions: <String>{'orders.view', 'orders.manage'},
        ),
        isEmpty,
      );
    });

    test(
      'the server and the app agree on them, for every status and every right',
      () async {
        const Set<String> all = <String>{
          'orders.manage',
          'orders.cancel',
          'orders.assign_courier',
        };
        String of(OrderActions a) =>
            '${a.accept ? 'accept ' : ''}${a.reject ? 'reject ' : ''}'
            '${a.step?.wire ?? '-'}${a.courier ? ' courier' : ''}'
            '${a.cancel ? ' cancel' : ''}';
        int compared = 0;
        for (int rights = 0; rights < 8; rights++) {
          final FakePartnerServer server = FakePartnerServer();
          final PartnerData data = server.data();
          server.addStaff(
            id: 90,
            name: 'Said',
            branchId: 12,
            permissions: <String>{
              'orders.view',
              for (final (int i, String p) in all.indexed)
                if (rights & 1 << i != 0) p,
            },
          );
          final FakeStaff courier = server.addStaff(
            name: 'Sardor',
            role: 'courier',
            branchId: 12,
          );
          final List<FakeOrder> orders = <FakeOrder>[
            for (final OrderType type in OrderType.values)
              for (final String channel in <String>['telegram', 'pos_takeaway'])
                for (final OrderStatus s in OrderStatus.values)
                  if (type == OrderType.delivery ||
                      s != OrderStatus.courierAssigned &&
                          s != OrderStatus.onTheWay &&
                          s != OrderStatus.delivery)
                    server.addOrder(type: type, channel: channel, status: s)
                      ..courier = s.isWithCourier ? courier : null,
          ];
          await server.signIn(data, staffId: 90);
          for (final FakeOrder o in orders) {
            final PartnerOrder? row = data.orders.find(o.uuid);
            if (row == null) continue;
            expect(row.offered, isNull);
            final PartnerOrder detail = await data.orders.order(o.uuid);
            expect(detail.offered, isNotNull);
            expect(
              of(OrderActions.of(row, data.session.can)),
              of(OrderActions.of(detail, data.session.can)),
              reason:
                  '${o.type.wire} ${o.channel} ${o.status.wire}, '
                  'rights $rights',
            );
            compared++;
          }
          await data.dispose();
        }
        expect(compared, greaterThan(150));
      },
    );

    testWidgets("what the server offers wins over the app's own table", (
      WidgetTester tester,
    ) async {
      // The kitchen: it may not run orders, but starts and ends the cooking
      expect(
        await buttons(
          tester,
          OrderType.pickup,
          OrderStatus.accepted,
          staffId: 90,
          permissions: <String>{'orders.view', 'kitchen.manage'},
        ),
        <String>['step-preparing'],
      );
    });

    testWidgets('a button that has just changed does nothing for a moment', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(
        type: OrderType.pickup,
        status: OrderStatus.accepted,
      );
      await open(tester, w);
      await openDetail(tester, o.uuid);
      // A colleague was faster, at the moment of the press
      w.server.move(o.uuid, OrderStatus.preparing, by: 32);
      unawaited(w.data.refresh());
      while (byKey('detail-step-ready').evaluate().isEmpty) {
        await tester.pump(const Duration(milliseconds: 1));
      }
      await tester.tap(byKey('detail-step-ready'));
      await tester.pump(const Duration(milliseconds: 200));
      await tester.tap(byKey('detail-cancel'));
      await settle(tester);
      expect(w.statusCalls(o.uuid), isEmpty);
      expect(byKey('cancel-form'), findsNothing);
      await tapKey(tester, 'detail-step-ready');
      expect(w.statusCalls(o.uuid).single['status'], 'ready');
    });

    testWidgets('what was said goes when the order has gone on', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      final FakeStaff sardor = w.server.addStaff(
        name: 'Sardor',
        role: 'courier',
        branchId: 12,
      );
      await open(tester, w);
      await openDetail(tester, o.uuid);
      await tapKey(tester, 'detail-accept');
      await reread(tester, w);
      expect(textIn(tester, 'detail-notice'), 'Buyurtma qabul qilindi');
      w.server.move(o.uuid, OrderStatus.preparing, by: 32);
      await reread(tester, w);
      expect(byKey('detail-notice'), findsNothing);
      await tapKey(tester, 'detail-courier');
      await tapKey(tester, 'courier-row-${sardor.id}');
      await tapKey(tester, 'courier-send');
      await reread(tester, w);
      expect(textIn(tester, 'detail-notice'), 'Kuryer biriktirildi');
      w.server.move(o.uuid, OrderStatus.canceled, reason: 'customer_request');
      await reread(tester, w);
      expect(byKey('detail-notice'), findsNothing);
    });

    testWidgets('sent once, with the status the person saw', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(status: OrderStatus.accepted);
      await open(tester, w);
      await openDetail(tester, o.uuid);
      final Completer<void> gate = Completer<void>();
      w.server.fault('/status', kind: FaultKind.slow, gate: gate);
      await tester.tap(byKey('detail-step-preparing'));
      await tester.tap(byKey('detail-step-preparing'), warnIfMissed: false);
      await settle(tester);
      await tester.tap(byKey('detail-step-preparing'), warnIfMissed: false);
      gate.complete();
      await settle(tester);
      expect(w.statusCalls(o.uuid), <Json>[
        <String, Object?>{'status': 'preparing', 'expect_status': 'accepted'},
      ]);
      expect(byKey('detail-step-ready'), findsOneWidget);
    });

    testWidgets('changed meanwhile: refused, told what it is now, read again', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(
        type: OrderType.pickup,
        status: OrderStatus.accepted,
      );
      await open(tester, w);
      await openDetail(tester, o.uuid);
      w.server
        ..move(o.uuid, OrderStatus.preparing)
        ..move(o.uuid, OrderStatus.ready);
      await tapKey(tester, 'detail-step-preparing');
      expect(o.status, OrderStatus.ready);
      expect(
        textIn(tester, 'detail-notice'),
        "Buyurtma shu orada o'zgardi. Hozir: «Tayyor».",
      );
      expect(byKey('detail-step-delivered'), findsOneWidget);
    });

    testWidgets('no answer: nobody claims it was or was not done', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(status: OrderStatus.accepted);
      await open(tester, w);
      await openDetail(tester, o.uuid);
      w.server.fault('/status', kind: FaultKind.lostAnswer);
      await tapKey(tester, 'detail-step-preparing');
      expect(textIn(tester, 'detail-notice'), contains('Javob kelmadi'));
      // Read again: it was done
      expect(byKey('detail-step-ready'), findsOneWidget);
      expect(w.statusCalls(o.uuid), hasLength(1));
    });

    testWidgets(
      '"handed over" asks first; the order moved on meanwhile: not sent',
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld();
        final FakeOrder o = w.server.addOrder(
          type: OrderType.pickup,
          status: OrderStatus.ready,
        );
        await open(tester, w);
        await openDetail(tester, o.uuid);
        await tapKey(tester, 'detail-step-delivered');
        await tapKey(tester, 'sure-no');
        expect(w.statusCalls(o.uuid), isEmpty);
        await tapKey(tester, 'detail-step-delivered');
        w.server.move(o.uuid, OrderStatus.canceled, reason: 'no_show');
        await reread(tester, w);
        await tapKey(tester, 'sure-yes');
        expect(w.statusCalls(o.uuid), isEmpty);
        expect(textIn(tester, 'detail-notice'), contains('Bekor qilindi'));
      },
    );

    testWidgets('handed over', (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(
        type: OrderType.pickup,
        status: OrderStatus.ready,
      );
      await open(tester, w);
      await openDetail(tester, o.uuid);
      await tapKey(tester, 'detail-step-delivered');
      await tapKey(tester, 'sure-yes');
      expect(o.status, OrderStatus.delivered);
      expect(byKey('detail-step-delivered'), findsNothing);
    });
  });

  group('a finished order', () {
    for (final (OrderType type, String word, String other)
        in <(OrderType, String, String)>[
          (OrderType.pickup, 'Topshirildi', 'Yetkazildi'),
          (OrderType.dineIn, 'Topshirildi', 'Yetkazildi'),
          (OrderType.delivery, 'Yetkazildi', 'Topshirildi'),
        ]) {
      testWidgets('${type.wire}: its badge and its history say $word', (
        WidgetTester tester,
      ) async {
        final OrdersWorld w = OrdersWorld();
        final FakeOrder o = w.server.addOrder(
          type: type,
          status: OrderStatus.ready,
        );
        w.server.move(o.uuid, OrderStatus.delivered);
        await open(tester, w);
        await openDetail(tester, o.uuid);
        await settleLarge(tester);
        // The history is below the first screenful
        await tester.scrollUntilVisible(
          find.text("Buyurtma yo'li"),
          400,
          scrollable: find.byType(Scrollable).last,
        );
        expect(find.text(word), findsWidgets);
        expect(find.text(other), findsNothing);
      });
    }
  });

  testWidgets("whose turn it is to bring an order with RIZQIM's couriers", (
    WidgetTester tester,
  ) async {
    Map<String, Object?> fleet(String state, [String? name, String? phone]) =>
        <String, Object?>{
          'state': state,
          'text': 'server: $state',
          'name': name,
          'phone': phone,
        };
    for (final (Map<String, Object?> sent, String line)
        in <(Map<String, Object?>, String)>[
          (fleet('searching'), 'RIZQIM kuryeri qidirilmoqda'),
          (fleet('found', 'Jasur', '+998935550011'), 'RIZQIM kuryeri: Jasur'),
          (fleet('found'), 'RIZQIM kuryeri'),
          (fleet('yours'), "Kuryer topilmadi, o'zingiz yetkazing"),
          (fleet('new_one'), 'server: new_one'),
        ]) {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(status: OrderStatus.preparing)
        ..fleet = sent;
      await open(tester, w);
      await openDetail(tester, o.uuid);
      expect(find.text(line), findsOneWidget, reason: line);
      expect(find.text('Kuryer hali biriktirilmagan'), findsNothing);
      if (sent['phone'] != null) {
        expect(byKey('detail-call-courier'), findsOneWidget);
      }
    }
  });

  group('the customer', () {
    testWidgets('is called by the number the server gave', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      await open(tester, w);
      await openDetail(tester, o.uuid);
      await tapKey(tester, 'detail-call');
      expect(w.links, <Uri>[Uri.parse('tel:+998901112233')]);
      w.opens = false;
      await tapKey(tester, 'detail-call');
      expect(
        find.text('Telefon ilovasi ochilmadi. Raqam: +998901112233'),
        findsOneWidget,
      );
    });

    testWidgets('a masked number stays masked and is no button', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder()
        ..customerPhone = '+998 90 *** ** 33';
      await open(tester, w);
      await openDetail(tester, o.uuid);
      expect(find.text('+998 90 *** ** 33'), findsOneWidget);
      expect(byKey('detail-call'), findsNothing);
    });
  });

  testWidgets("another branch's order closes calmly", (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    w.server.addBranch(id: 13);
    final FakeOrder o = w.server.addOrder(branchId: 13);
    await open(tester, w);
    await openDetail(tester, o.uuid);
    expect(byKey('detail-missing'), findsOneWidget);
    expect(byKey('detail-accept'), findsNothing);
    await tester.tap(find.text("Ro'yxatga qaytish"));
    await settle(tester);
    expect(byKey('detail-missing'), findsNothing);
    expect(byKey('orders-tab-new'), findsOneWidget);
  });

  testWidgets('an order that disappears while it is read closes calmly', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder o = w.server.addOrder();
    await open(tester, w);
    await openDetail(tester, o.uuid);
    w.server.orders.remove(o.uuid);
    await reread(tester, w);
    expect(byKey('detail-missing'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('offline: the last known order stays and it is said', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder o = w.server.addOrder();
    await open(tester, w);
    await openDetail(tester, o.uuid);
    w.server.offline = true;
    await reread(tester, w);
    expect(byKey('detail-stale'), findsOneWidget);
    expect(byKey('detail-payment'), findsOneWidget);
    w.server.offline = false;
    await tester.tap(find.text('Qayta urinish'));
    await settle(tester);
    expect(byKey('detail-stale'), findsNothing);
  });

  testWidgets('opened without a connection: why, and again', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    await open(tester, w);
    final FakeOrder o = w.server.addOrder();
    w.server.offline = true;
    await openDetail(tester, o.uuid);
    expect(find.text("Internet yo'q. Aloqani tekshiring."), findsOneWidget);
    w.server.offline = false;
    await tester.tap(find.text('Qayta urinish'));
    await settle(tester);
    expect(byKey('detail-accept'), findsOneWidget);
  });

  testWidgets(
    "a finished order's money: not from the app; the store's own refund is said",
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld(language: AppLanguage.ru);
      final FakeOrder done = w.server.addOrder(
        status: OrderStatus.delivered,
        paymentMethod: 'paylov',
      );
      final FakeOrder own = w.server.addOrder(
        paymentMethod: 'click',
        refund: RefundRoute.storeOwn,
      );
      w.server.move(own.uuid, OrderStatus.canceled, reason: 'out_of_stock');
      await open(tester, w);
      await openDetail(tester, done.uuid);
      expect(find.textContaining('поддержку RIZQIM'), findsOneWidget);
      await back(tester);
      await openDetail(tester, own.uuid);
      expect(textIn(tester, 'detail-refund'), contains('само заведение'));
      expect(find.textContaining('Нет в наличии'), findsOneWidget);
    },
  );

  testWidgets("a cash order's money is given back in cash, from the till", (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder paid = w.server.addOrder(
      paid: true,
      refund: RefundRoute.manual,
    );
    w.server.move(paid.uuid, OrderStatus.canceled, reason: 'out_of_stock');
    await open(tester, w);
    await openDetail(tester, paid.uuid);
    expect(
      textIn(tester, 'detail-refund'),
      contains('Mijozga qaytariladigan pul'),
    );
  });

  testWidgets(
    'money the till took goes back at the till: its own words, until it is back',
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder held = w.server.addOrder(
        paid: true,
        refund: RefundRoute.manual,
      )..tillRefundDue = '226000.00';
      final FakeOrder returned = w.server.addOrder(
        paid: true,
        refund: RefundRoute.manual,
      )..tillRefundDue = '0.00';
      for (final FakeOrder o in <FakeOrder>[held, returned]) {
        w.server.move(o.uuid, OrderStatus.canceled, reason: 'out_of_stock');
      }
      await open(tester, w);
      await openDetail(tester, held.uuid);
      expect(
        textIn(tester, 'detail-refund-till'),
        allOf(
          contains(
            'Bu buyurtmaning puli kassada olingan: uni ovqatxona kassadan qaytaradi.',
          ),
          contains('226'),
        ),
      );
      expect(byKey('detail-refund'), findsNothing);
      await back(tester);
      await openDetail(tester, returned.uuid);
      expect(
        textIn(tester, 'detail-refund-till'),
        contains('Pul mijozga qaytarilgan'),
      );
    },
  );

  testWidgets(
    'a cash pickup not paid at the till: it is said, and it can be handed over',
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(
        status: OrderStatus.ready,
        type: OrderType.pickup,
        paymentMethod: 'cash',
      )..tillUnpaid = true;
      final FakeOrder other = w.server.addOrder(
        status: OrderStatus.ready,
        type: OrderType.pickup,
        paymentMethod: 'cash',
      );
      await open(tester, w);
      await openDetail(tester, o.uuid);
      expect(
        textIn(tester, 'detail-till-unpaid'),
        contains('Puli kassada olinmagan'),
      );
      expect(find.text('Mijozga topshirish'), findsOneWidget);
      await back(tester);
      await openDetail(tester, other.uuid);
      expect(byKey('detail-till-unpaid'), findsNothing);
    },
  );

  testWidgets(
    'priced by the kilometre: the km beside the address; otherwise none',
    (WidgetTester tester) async {
      for (final (AppLanguage language, num? km, String text)
          in <(AppLanguage, num?, String)>[
            (AppLanguage.uz, 4.6, 'Amir Temur 1 \u00b7\u00a04,6\u00a0km'),
            (
              AppLanguage.ru,
              4.6,
              'Amir Temur 1 \u00b7\u00a04,6\u00a0\u043a\u043c',
            ),
            (AppLanguage.en, 4.6, 'Amir Temur 1 \u00b7\u00a04.6\u00a0km'),
            (AppLanguage.uz, 5, 'Amir Temur 1 \u00b7\u00a05\u00a0km'),
            (AppLanguage.uz, null, 'Amir Temur 1'),
          ]) {
        final OrdersWorld w = OrdersWorld(language: language);
        final FakeOrder o = w.server.addOrder()..distanceKm = km;
        await open(tester, w);
        await openDetail(tester, o.uuid);
        expect(textIn(tester, 'detail-address'), text);
        await back(tester);
        await tester.pumpWidget(const SizedBox.shrink());
      }
    },
  );
}
