import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/orders_world.dart';

void main() {
  late FakeStaff sardor;

  Future<FakeOrder> choosing(
    WidgetTester tester,
    OrdersWorld w, {
    OrderStatus status = OrderStatus.ready,
    FakeStaff? now,
  }) async {
    sardor = w.server.addStaff(name: 'Sardor', role: 'courier', branchId: 12);
    final FakeOrder o = w.server.addOrder(status: status)..courier = now;
    await open(tester, w);
    await openDetail(tester, o.uuid);
    await tapKey(tester, 'detail-courier');
    return o;
  }

  testWidgets('one courier, one request, and back on the order', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder o = await choosing(tester, w);
    // Of the order's own branch
    expect(
      w.server.requestsTo('/couriers').single.uri.queryParameters['branch_id'],
      '12',
    );
    expect(find.text('Sardor (Kuryer)'), findsOneWidget);
    await tapKey(tester, 'courier-send');
    expect(w.server.requestsTo('/assign-courier'), isEmpty);
    await tapKey(tester, 'courier-row-${sardor.id}');
    final Completer<void> gate = Completer<void>();
    w.server.fault('/assign-courier', kind: FaultKind.slow, gate: gate);
    await tester.tap(byKey('courier-send'));
    await tester.tap(byKey('courier-send'), warnIfMissed: false);
    await settle(tester);
    await tester.tap(byKey('courier-send'), warnIfMissed: false);
    gate.complete();
    await settle(tester);
    expect(w.server.requestsTo('/assign-courier'), hasLength(1));
    expect(
      w.server.requestsTo('/assign-courier').single.data,
      <String, Object?>{'courier_id': sardor.id, 'expect_status': 'ready'},
    );
    expect(o.courier, sardor);
    expect(textIn(tester, 'detail-notice'), 'Kuryer biriktirildi');
    expect(find.text('Kuryer: Sardor'), findsOneWidget);
    expect(byKey('detail-step-on_the_way'), findsOneWidget);
    await tapKey(tester, 'detail-call-courier');
    expect(w.links.single.scheme, 'tel');
  });

  testWidgets('another courier: the one who has it now is marked', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeStaff botir = w.server.addStaff(
      name: 'Botir',
      role: 'courier',
      branchId: 12,
    );
    final FakeOrder o = await choosing(
      tester,
      w,
      status: OrderStatus.courierAssigned,
      now: botir,
    );
    expect(
      textIn(tester, 'courier-row-${botir.id}'),
      contains('Hozir shu kuryerda'),
    );
    await tapKey(tester, 'courier-row-${sardor.id}');
    await tapKey(tester, 'courier-send');
    expect(o.courier, sardor);
  });

  testWidgets('it went on at that very moment: 409, told what it is now', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder o = await choosing(
      tester,
      w,
      status: OrderStatus.preparing,
    );
    expect(
      find.descendant(
        of: find.byType(AppBar),
        matching: find.text(o.shortCode),
      ),
      findsOneWidget,
    );
    await tapKey(tester, 'courier-row-${sardor.id}');
    w.server.move(o.uuid, OrderStatus.ready);
    await tapKey(tester, 'courier-send');
    expect(o.courier, isNull);
    expect(
      textIn(tester, 'courier-error'),
      "Buyurtma shu orada o'zgardi. Hozir: «Tayyor».",
    );
    await tapKey(tester, 'courier-send');
    expect(o.courier, sardor);
  });

  testWidgets('left while it is being sent: only that page closes', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder o = await choosing(tester, w);
    await tapKey(tester, 'courier-row-${sardor.id}');
    final Completer<void> gate = Completer<void>();
    w.server.fault('/assign-courier', kind: FaultKind.slow, gate: gate);
    await tapKey(tester, 'courier-send');
    tester.state<NavigatorState>(find.byType(Navigator).first).pop();
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));
    gate.complete();
    await settle(tester);
    expect(o.courier, sardor);
    expect(byKey('detail-payment'), findsOneWidget);
    expect(textIn(tester, 'detail-notice'), 'Kuryer biriktirildi');
  });

  testWidgets('cancelled while choosing: closed calmly', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    final FakeOrder o = await choosing(tester, w);
    w.server.move(o.uuid, OrderStatus.canceled, reason: 'customer_request');
    await reread(tester, w);
    expect(byKey('courier-too-late'), findsOneWidget);
    expect(byKey('courier-send'), findsNothing);
    await tester.tap(find.text("Ro'yxatga qaytish"));
    await settle(tester);
    expect(byKey('detail-payment'), findsOneWidget);
  });

  testWidgets('no answer: nobody claims it; no list: again', (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    w.server.fault('/couriers');
    await choosing(tester, w);
    expect(find.text("Internet yo'q. Aloqani tekshiring."), findsOneWidget);
    await tester.tap(find.text('Qayta urinish'));
    await settle(tester);
    await tapKey(tester, 'courier-row-${sardor.id}');
    w.server.fault('/assign-courier');
    await tapKey(tester, 'courier-send');
    expect(textIn(tester, 'courier-error'), contains('Javob kelmadi'));
    await tapKey(tester, 'courier-send');
    expect(textIn(tester, 'detail-notice'), 'Kuryer biriktirildi');
  });

  testWidgets("the store's own people and RIZQIM's couriers apart; nobody", (
    WidgetTester tester,
  ) async {
    final OrdersWorld w = OrdersWorld();
    List<Object?> people = <Object?>[
      <String, Object?>{
        'id': 501,
        'name': 'Sardor (Kuryer)',
        'phone': null,
        'courier_type': 'own',
      },
      <String, Object?>{
        'id': 502,
        'name': 'Bekzod',
        'phone': '+998 90 *** ** 11',
        'courier_type': 'fleet',
      },
    ];
    w.server.override = (dynamic r) =>
        (r.uri.path as String).endsWith('/couriers')
        ? FakeResponse(200, <String, Object?>{
            'success': true,
            'message': '',
            'data': people,
          })
        : null;
    await choosing(tester, w);
    double top(String text) => tester.getTopLeft(find.text(text)).dy;
    expect(top("Restoran xodimlari"), lessThan(top('Sardor (Kuryer)')));
    expect(top('Sardor (Kuryer)'), lessThan(top('RIZQIM kuryerlari')));
    expect(top('RIZQIM kuryerlari'), lessThan(top('Bekzod')));
    await back(tester);
    people = <Object?>[];
    await tapKey(tester, 'detail-courier');
    expect(find.text("Kuryer yo'q"), findsOneWidget);
  });
}
