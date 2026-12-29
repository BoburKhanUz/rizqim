import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/semantics.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/features/orders/order_tile.dart';
import 'package:rizqim_partner/src/features/orders/seconds.dart';

import 'support/orders_world.dart';

void main() {
  testWidgets('a new order: at once, with the time it has waited, going on', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    await open(tester, w);
    expect(find.text("Yangi buyurtma yo'q"), findsOneWidget);
    final FakeOrder o = w.server.addOrder();
    await later(tester, w, const Duration(seconds: 40));
    await reread(tester, w);
    final String tile = 'orders-tile-${o.uuid}';
    expect(textIn(tester, tile), contains(o.shortCode));
    expect(textIn(tester, tile), contains('40 soniya'));
    // No read, only time
    await later(tester, w, const Duration(minutes: 3));
    expect(textIn(tester, tile), contains('3 daqiqa'));
    await later(tester, w, const Duration(minutes: 62));
    expect(textIn(tester, tile), contains('1 soat 5 daqiqa'));
  });

  testWidgets("the waiting is the server's: a phone whose clock is wrong", (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    w.server.phoneAhead = const Duration(hours: 3);
    final FakeOrder o = w.server.addOrder();
    w.server.advance(const Duration(minutes: 2));
    await open(tester, w);
    expect(textIn(tester, 'orders-tile-${o.uuid}'), contains('2 daqiqa'));
  });

  testWidgets(
    'new orders: the one that waits longest first; the others apart',
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder first = w.server.addOrder();
      w.server.advance(const Duration(minutes: 1));
      final FakeOrder second = w.server.addOrder();
      final FakeOrder cooking = w.server.addOrder(
        status: OrderStatus.preparing,
      );
      await open(tester, w);
      expect(
        tester.getTopLeft(byKey('orders-tile-${first.uuid}')).dy,
        lessThan(tester.getTopLeft(byKey('orders-tile-${second.uuid}')).dy),
      );
      expect(byKey('orders-tile-${cooking.uuid}'), findsNothing);
      expect(textIn(tester, 'orders-tab-new'), 'Yangi | 2');
      expect(textIn(tester, 'orders-tab-active'), 'Faol | 1');
      await tapKey(tester, 'orders-tab-active');
      expect(byKey('orders-tile-${cooking.uuid}'), findsOneWidget);
      expect(byKey('orders-tile-${first.uuid}'), findsNothing);
    },
  );

  testWidgets(
    'somebody who reads another list stays there and sees the new order in the bar',
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      w.server.addOrder(status: OrderStatus.preparing);
      await open(tester, w);
      // Nothing new: the orders in work are shown first
      expect(byKey('orders-new-bar'), findsNothing);
      final FakeOrder o = w.server.addOrder();
      w.server.advance(const Duration(minutes: 4));
      await reread(tester, w);
      expect(byKey('orders-tile-${o.uuid}'), findsNothing);
      expect(
        textIn(tester, 'orders-new-bar'),
        'Yangi buyurtma: 1 ta. Kutmoqda: 4 daqiqa',
      );
      await tapKey(tester, 'orders-new-bar');
      expect(byKey('orders-tile-${o.uuid}'), findsOneWidget);
      expect(byKey('orders-new-bar'), findsNothing);
    },
  );

  testWidgets(
    '200 orders: the ones on the screen stay when others come and go',
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final List<FakeOrder> all = <FakeOrder>[
        for (int i = 0; i < 200; i++)
          w.server.addOrder(status: OrderStatus.preparing),
      ];
      await open(tester, w);
      await settleLarge(tester);
      // Only what is seen is built
      expect(find.byType(OrderTile).evaluate().length, lessThan(20));
      await tester.drag(byKey('orders-list-active'), const Offset(0, -3015));
      await settle(tester);
      final List<(Key, double)> before = <(Key, double)>[
        for (final Element e in find.byType(OrderTile).evaluate())
          (e.widget.key!, tester.getTopLeft(find.byWidget(e.widget)).dy),
      ];
      expect(before, isNotEmpty);
      // Three came on top; two above the screen left, the newest first
      for (int i = 0; i < 3; i++) {
        w.server.addOrder(status: OrderStatus.accepted);
      }
      w.server
        ..move(all[199].uuid, OrderStatus.canceled)
        ..move(all[190].uuid, OrderStatus.canceled);
      unawaited(w.data.refresh());
      await settleLarge(tester);
      expect(textIn(tester, 'orders-tab-active'), 'Faol | 201');
      int same = 0;
      for (final (Key key, double dy) in before) {
        final Finder tile = find.byKey(key);
        if (tile.evaluate().isEmpty) continue;
        expect(tester.getTopLeft(tile).dy, closeTo(dy, 0.01));
        same++;
      }
      expect(same, greaterThan(4));
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('at the very top the newest is shown', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    for (int i = 0; i < 30; i++) {
      w.server.addOrder(status: OrderStatus.preparing);
    }
    await open(tester, w);
    final FakeOrder o = w.server.addOrder(status: OrderStatus.accepted);
    await reread(tester, w);
    expect(byKey('orders-tile-${o.uuid}').hitTestable(), findsOneWidget);
  });

  testWidgets(
    'a failure of the first read, a way to try again, then the list',
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      final FakeFault fault = w.server.fault(
        '/staff/orders',
        method: 'GET',
        times: -1,
      );
      await open(tester, w);
      expect(find.text("Internet yo'q. Aloqani tekshiring."), findsOneWidget);
      expect(find.text("Yangi buyurtma yo'q"), findsNothing);
      w.server.faults.remove(fault);
      await tester.tap(find.text('Qayta urinish'));
      await settle(tester);
      expect(byKey('orders-tile-${o.uuid}'), findsOneWidget);
    },
  );

  testWidgets('before the first answer: loading, never "no orders"', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final Completer<void> gate = Completer<void>();
    w.server.fault('/staff/orders', kind: FaultKind.slow, gate: gate);
    await open(tester, w);
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
    expect(find.text("Yangi buyurtma yo'q"), findsNothing);
    gate.complete();
    await settle(tester);
    expect(find.text("Yangi buyurtma yo'q"), findsOneWidget);
  });

  testWidgets('offline later: the last list stays', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder o = w.server.addOrder();
    await open(tester, w);
    w.server.offline = true;
    await reread(tester, w);
    expect(byKey('orders-tile-${o.uuid}'), findsOneWidget);
    // The shell says it for the whole app (ShellNotices): not twice
    expect(byKey('orders-stale'), findsNothing);
    expect(w.data.session.problem, isNotNull);
  });

  testWidgets('without the right to see orders: said so, nothing else', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld(staffId: 90);
    w.server.addStaff(
      id: 90,
      name: 'Said',
      branchId: 12,
      permissions: <String>{'reports.view'},
    );
    w.server.addOrder();
    await open(tester, w);
    expect(find.text("Buyurtmalarni ko'rishga ruxsat yo'q"), findsOneWidget);
    expect(byKey('orders-tab-new'), findsNothing);
  });

  testWidgets('the branch is named when there are several', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld(staffId: 30);
    w.server.addBranch(id: 13);
    final FakeOrder o = w.server.addOrder(branchId: 13);
    final FakeOrder here = w.server.addOrder();
    await open(tester, w);
    expect(textIn(tester, 'orders-tile-${o.uuid}'), contains('Yunusobod'));
    w.data.session.selectBranch(12);
    await settle(tester);
    expect(byKey('orders-tile-${o.uuid}'), findsNothing);
    expect(
      textIn(tester, 'orders-tile-${here.uuid}'),
      isNot(contains('Chilonzor')),
    );
  });

  testWidgets(
    'a chosen branch: new orders of the other ones and of none are counted and one tap away',
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld(staffId: 30);
      w.server.addBranch(id: 13);
      await open(tester, w);
      w.data.session.selectBranch(12);
      await settle(tester);
      expect(find.text("Yangi buyurtma yo'q"), findsOneWidget);
      expect(byKey('orders-elsewhere-bar'), findsNothing);
      final FakeOrder there = w.server.addOrder(branchId: 13);
      final FakeOrder nowhere = w.server.addOrder(branchId: null);
      w.server.addOrder(branchId: 13, status: OrderStatus.preparing);
      await reread(tester, w);
      // They ring on this phone
      expect(w.data.alarms.sounding, hasLength(2));
      expect(
        textIn(tester, 'orders-elsewhere-bar'),
        'Boshqa filiallarda yangi buyurtma: 2 ta',
      );
      expect(find.text("Yangi buyurtma yo'q"), findsNothing);
      expect(find.text("Bu filialda yangi buyurtma yo'q"), findsOneWidget);
      // Whatever list is read, and with new orders here too
      final FakeOrder here = w.server.addOrder();
      await reread(tester, w);
      expect(byKey('orders-elsewhere-bar'), findsOneWidget);
      await tapKey(tester, 'orders-tab-history');
      expect(byKey('orders-elsewhere-bar'), findsOneWidget);
      await tapKey(tester, 'orders-elsewhere-bar');
      expect(w.data.session.branchId, isNull);
      expect(byKey('orders-elsewhere-bar'), findsNothing);
      for (final FakeOrder o in <FakeOrder>[there, nowhere, here]) {
        expect(byKey('orders-tile-${o.uuid}').hitTestable(), findsOneWidget);
      }
    },
  );

  testWidgets('another order comes under the finger: it is not opened', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder first = w.server.addOrder(status: OrderStatus.preparing);
    await open(tester, w);
    final Offset finger = tester.getCenter(byKey('orders-tile-${first.uuid}'));
    w.server.advance(const Duration(minutes: 1));
    final FakeOrder newer = w.server.addOrder(status: OrderStatus.accepted);
    unawaited(w.data.refresh());
    while (byKey('orders-tile-${newer.uuid}').evaluate().isEmpty) {
      await tester.pump(const Duration(milliseconds: 1));
    }
    await tester.tapAt(finger);
    await settle(tester);
    expect(byKey('detail-payment'), findsNothing);
    // A moment later it is meant
    await tester.tapAt(finger);
    await settle(tester);
    expect(byKey('detail-payment'), findsOneWidget);
    expect(find.text(newer.shortCode), findsWidgets);
  });

  testWidgets('a screen reader hears how many wait, not each second', (
    WidgetTester tester,
  ) async {
    final SemanticsHandle handle = tester.ensureSemantics();
    final OrdersWorld w = OrdersWorld();
    w.server.addOrder(status: OrderStatus.preparing);
    await open(tester, w);
    w.server.addOrder();
    await reread(tester, w);
    final SemanticsFinder bar = find.semantics.byLabel('Yangi buyurtma: 1 ta');
    expect(bar, findsOne);
    expect(
      bar.evaluate().single.getSemanticsData().flagsCollection.isLiveRegion,
      isTrue,
    );
    await later(tester, w, const Duration(seconds: 20));
    expect(textIn(tester, 'orders-new-bar'), contains('20 soniya'));
    expect(bar, findsOne);
    expect(
      find.semantics.byLabel(RegExp('Yangi buyurtma.*Kutmoqda')),
      findsNothing,
    );
    w.server.addOrder();
    await reread(tester, w);
    expect(find.semantics.byLabel('Yangi buyurtma: 2 ta'), findsOne);
    tester.semantics.tap(find.semantics.byLabel('Yangi buyurtma: 2 ta'));
    await settle(tester);
    expect(byKey('orders-new-bar'), findsNothing);
    handle.dispose();
  });

  testWidgets(
    'the second hand stands still in the background and where nobody looks; back in front the times are right at once',
    (WidgetTester tester) async {
      void app(List<AppLifecycleState> states) =>
          states.forEach(tester.binding.handleAppLifecycleStateChanged);
      addTearDown(() => app(<AppLifecycleState>[AppLifecycleState.resumed]));
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder();
      await open(tester, w);
      final String tile = 'orders-tile-${o.uuid}';
      expect(Seconds.shared.isRunning, isTrue);
      app(<AppLifecycleState>[
        AppLifecycleState.inactive,
        AppLifecycleState.hidden,
        AppLifecycleState.paused,
      ]);
      expect(Seconds.shared.isRunning, isFalse);
      w.server.advance(const Duration(minutes: 5));
      await tester.pump(const Duration(minutes: 5));
      app(<AppLifecycleState>[
        AppLifecycleState.hidden,
        AppLifecycleState.inactive,
        AppLifecycleState.resumed,
      ]);
      expect(Seconds.shared.isRunning, isTrue);
      await tester.pump();
      expect(textIn(tester, tile), contains('5 daqiqa'));
      // Nothing that waits is seen: no timer at all
      w.server.move(o.uuid, OrderStatus.canceled);
      await reread(tester, w);
      expect(Seconds.shared.isRunning, isFalse);
    },
  );

  group('today', () {
    testWidgets("the day is Tashkent's, by the server's clock", (
      WidgetTester tester,
    ) async {
      // 01:30 on the 16th in Tashkent, still the 15th in UTC
      final OrdersWorld w = OrdersWorld(
        server: FakePartnerServer(now: DateTime.utc(2027, 1, 15, 18, 50)),
      );
      w.server.phoneAhead = const Duration(days: -2);
      final FakeOrder yesterday = w.server.addOrder(
        status: OrderStatus.delivered,
      );
      w.server.advance(const Duration(hours: 1, minutes: 40));
      final FakeOrder today = w.server.addOrder(status: OrderStatus.delivered);
      await open(tester, w);
      await tapKey(tester, 'orders-tab-history');
      expect(
        w.server.requestsTo('/staff/orders').last.uri.queryParameters['date'],
        '2027-01-16',
      );
      expect(byKey('orders-tile-${today.uuid}'), findsOneWidget);
      expect(textIn(tester, 'orders-tile-${today.uuid}'), contains('01:30'));
      expect(byKey('orders-tile-${yesterday.uuid}'), findsNothing);
    });

    testWidgets('a collected pickup was handed over, a delivery delivered', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder pickup = w.server.addOrder(
        type: OrderType.pickup,
        status: OrderStatus.delivered,
      );
      final FakeOrder delivery = w.server.addOrder(
        status: OrderStatus.delivered,
      );
      await open(tester, w);
      await tapKey(tester, 'orders-tab-history');
      await settleLarge(tester);
      expect(
        textIn(tester, 'orders-tile-${pickup.uuid}'),
        contains('Topshirildi'),
      );
      expect(
        textIn(tester, 'orders-tile-${delivery.uuid}'),
        contains('Yetkazildi'),
      );
    });

    testWidgets('pages; an order that is finished meanwhile shows it', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(
        type: OrderType.pickup,
        status: OrderStatus.ready,
      );
      for (int i = 0; i < 34; i++) {
        w.server.addOrder(status: OrderStatus.delivered);
      }
      await open(tester, w);
      await tapKey(tester, 'orders-tab-history');
      await tester.scrollUntilVisible(
        byKey('orders-more'),
        600,
        scrollable: find.byType(Scrollable).last,
      );
      await tapKey(tester, 'orders-more');
      await tester.scrollUntilVisible(
        byKey('orders-tile-${o.uuid}'),
        600,
        scrollable: find.byType(Scrollable).last,
      );
      expect(textIn(tester, 'orders-tile-${o.uuid}'), contains('Tayyor'));
      expect(byKey('orders-more'), findsNothing);
      w.server.move(o.uuid, OrderStatus.canceled);
      await reread(tester, w);
      expect(byKey('orders-tile-${o.uuid}'), findsOneWidget);
    });

    testWidgets('it is read only while it is shown', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = w.server.addOrder(status: OrderStatus.preparing);
      await open(tester, w);
      int reads() => w.server
          .requestsTo('/staff/orders')
          .where(
            (dynamic r) => (r.uri.queryParameters as Map<String, String>)
                .containsKey('date'),
          )
          .length;
      expect(reads(), 0);
      await tapKey(tester, 'orders-tab-history');
      expect(reads(), 1);
      await reread(tester, w);
      expect(reads(), 1);
      await tapKey(tester, 'orders-tab-active');
      w.server.move(o.uuid, OrderStatus.canceled);
      await reread(tester, w);
      final FakeOrder next = w.server.addOrder(status: OrderStatus.delivered);
      w.server.addOrder();
      await reread(tester, w);
      expect(reads(), 1);
      // Back: what was missed
      await tapKey(tester, 'orders-tab-history');
      expect(reads(), 2);
      expect(
        textIn(tester, 'orders-tile-${o.uuid}'),
        contains('Bekor qilindi'),
      );
      expect(byKey('orders-tile-${next.uuid}'), findsOneWidget);
    });

    testWidgets('from when it counts is said; midnight starts it anew', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld(
        server: FakePartnerServer(now: DateTime.utc(2027, 1, 15, 18, 50)),
      );
      final FakeOrder evening = w.server.addOrder(
        status: OrderStatus.delivered,
      );
      await open(tester, w);
      await tapKey(tester, 'orders-tab-history');
      expect(byKey('orders-tile-${evening.uuid}'), findsOneWidget);
      expect(textIn(tester, 'orders-history-since'), contains('00:00'));
      await later(tester, w, const Duration(minutes: 20));
      await reread(tester, w);
      expect(byKey('orders-tile-${evening.uuid}'), findsNothing);
      expect(textIn(tester, 'orders-history-since'), contains('00:00'));
    });

    /// 70 finished orders; under them, on the third page, one that is still open. All pages are shown.
    Future<FakeOrder> threePages(WidgetTester tester, OrdersWorld w) async {
      final FakeOrder o = w.server.addOrder(
        type: OrderType.pickup,
        status: OrderStatus.ready,
      );
      for (int i = 0; i < 70; i++) {
        w.server.addOrder(status: OrderStatus.delivered);
      }
      await open(tester, w);
      await tapKey(tester, 'orders-tab-history');
      await settleLarge(tester);
      for (int i = 0; i < 2; i++) {
        await tester.scrollUntilVisible(
          byKey('orders-more'),
          900,
          scrollable: find.byType(Scrollable).last,
        );
        await tapKey(tester, 'orders-more');
        await settleLarge(tester);
      }
      await tester.scrollUntilVisible(
        byKey('orders-tile-${o.uuid}'),
        900,
        scrollable: find.byType(Scrollable).last,
      );
      expect(textIn(tester, 'orders-tile-${o.uuid}'), contains('Tayyor'));
      return o;
    }

    testWidgets('an order far down that ends is not shown as open for ever', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = await threePages(tester, w);
      w.server.advance(const Duration(minutes: 1));
      w.server.move(o.uuid, OrderStatus.delivered);
      await reread(tester, w);
      await settleLarge(tester);
      expect(textIn(tester, 'orders-tile-${o.uuid}'), contains('Topshirildi'));
      // Every page is there still, and nothing more is offered
      expect(byKey('orders-more'), findsNothing);
      expect(byKey('orders-tile-${o.uuid}').hitTestable(), findsOneWidget);
    });

    testWidgets('that read failed: the next one makes up for it', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder o = await threePages(tester, w);
      w.server.advance(const Duration(minutes: 1));
      w.server.move(o.uuid, OrderStatus.delivered);
      // The board is read, the day is not
      w.server.override = (dynamic r) =>
          (r.uri.queryParameters as Map<String, String>).containsKey('date')
          ? const FakeResponse(500, <String, Object?>{'success': false})
          : null;
      await reread(tester, w);
      await settleLarge(tester);
      w.server.override = null;
      await reread(tester, w);
      await settleLarge(tester);
      expect(textIn(tester, 'orders-tile-${o.uuid}'), contains('Topshirildi'));
    });

    testWidgets('a failure of the first read can be tried again', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      await open(tester, w);
      w.server.offline = true;
      await tapKey(tester, 'orders-tab-history');
      expect(find.text("Internet yo'q. Aloqani tekshiring."), findsOneWidget);
      w.server.offline = false;
      await tester.tap(find.text('Qayta urinish'));
      await settle(tester);
      expect(find.text("Bugun hali buyurtma bo'lmagan"), findsOneWidget);
    });
  });

  group('search', () {
    Future<void> type(WidgetTester tester, String text) async {
      await tester.enterText(byKey('orders-search-field'), text);
      await tester.pump(const Duration(milliseconds: 500));
      await settle(tester);
    }

    testWidgets('by the start of the number, the finished ones too', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      final FakeOrder done = w.server.addOrder(status: OrderStatus.delivered);
      await open(tester, w);
      await tapKey(tester, 'orders-search');
      await type(tester, 'ord');
      expect(byKey('orders-tile-${done.uuid}'), findsOneWidget);
      await tapKey(tester, 'orders-tile-${done.uuid}');
      expect(byKey('detail-payment'), findsOneWidget);
    });

    testWidgets(
      'the whole number with its dash: the server finds it, the finished ones too',
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld();
        final FakeOrder o = w.server.addOrder(status: OrderStatus.delivered);
        w.server.addOrder();
        await open(tester, w);
        await tapKey(tester, 'orders-search');
        await type(tester, o.shortCode.toLowerCase());
        expect(
          w.server.requestsTo('/staff/orders').last.uri.queryParameters['q'],
          o.shortCode.toLowerCase(),
        );
        expect(byKey('orders-search-problem'), findsNothing);
        expect(find.byType(OrderTile).hitTestable(), findsOneWidget);
        expect(byKey('orders-tile-${o.uuid}').hitTestable(), findsOneWidget);
      },
    );

    testWidgets(
      'what cannot be a number: the open orders are found all the same, and the server says why',
      (WidgetTester tester) async {
        final OrdersWorld w = OrdersWorld();
        final FakeOrder o = w.server.addOrder();
        await open(tester, w);
        await tapKey(tester, 'orders-search');
        await type(tester, o.shortCode.replaceFirst('-', '--'));
        expect(
          textIn(tester, 'orders-search-problem'),
          contains('bitta chiziqcha'),
        );
        expect(byKey('orders-tile-${o.uuid}').hitTestable(), findsOneWidget);
      },
    );

    testWidgets('nothing found; offline; an answer to an older question', (
      WidgetTester tester,
    ) async {
      final OrdersWorld w = OrdersWorld();
      w.server.addOrder(status: OrderStatus.delivered);
      await open(tester, w);
      await tapKey(tester, 'orders-search');
      await type(tester, 'zzz');
      expect(find.text('Topilmadi'), findsOneWidget);
      final Completer<void> gate = Completer<void>();
      w.server.fault('/staff/orders', kind: FaultKind.stale, gate: gate);
      await type(tester, 'ord');
      await type(tester, 'zz');
      gate.complete();
      await settle(tester);
      expect(find.byType(OrderTile).hitTestable(), findsNothing);
      w.server.offline = true;
      await type(tester, 'ord');
      expect(find.text("Internet yo'q. Aloqani tekshiring."), findsOneWidget);
    });
  });
}
