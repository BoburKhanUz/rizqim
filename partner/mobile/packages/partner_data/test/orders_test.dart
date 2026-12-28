import 'dart:async';

import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:test/test.dart';

import 'support/wait.dart';

Matcher refused(PartnerRefusal reason) => throwsA(
  isA<PartnerException>().having(
    (PartnerException e) => e.reason,
    'reason',
    reason,
  ),
);

void main() {
  late FakePartnerServer server;
  late PartnerData data;

  setUp(() async {
    server = FakePartnerServer();
    data = server.data();
  });
  tearDown(() => data.dispose());

  Future<void> settle() => settled(server);

  Map<Object?, Object?> lastBody() =>
      server.requestsTo('/status').last.data as Map<Object?, Object?>;

  test('step by step to the customer, with a courier', () async {
    server.addStaff(id: 60, name: 'Botir', role: 'courier', branchId: 12);
    final FakeOrder order = server.addOrder();
    await server.signIn(data);
    await data.orders.accept(order.uuid).result;
    PartnerOrder o = data.orders.find(order.uuid)!;
    expect(o.nextSteps, contains(OrderStatus.preparing));
    o = await data.orders.setStatus(order.uuid, OrderStatus.preparing);
    o = await data.orders.setStatus(order.uuid, OrderStatus.ready);
    expect(o.nextSteps, isNot(contains(OrderStatus.onTheWay)));
    expect(o.canAssignCourier, isTrue);
    await expectLater(
      data.orders.setStatus(order.uuid, OrderStatus.onTheWay),
      refused(PartnerRefusal.courierRequired),
    );
    final CourierOption courier = (await data.orders.couriers(branchId: 12))
        .firstWhere((CourierOption c) => c.id == 60);
    o = await data.orders.assignCourier(order.uuid, courierId: courier.id);
    expect(o.courier!.name, 'Botir');
    o = await data.orders.setStatus(order.uuid, OrderStatus.onTheWay);
    o = await data.orders.setStatus(order.uuid, OrderStatus.delivered);
    expect(o.isFinished, isTrue);
    expect(data.orders.active, isEmpty);
    expect(lastBody(), containsPair('expect_status', 'on_the_way'));
  });

  group("a courier's money", () {
    final PartnerFixtures courier = PartnerFixtures.courier();

    late FakeOrder order;
    FakeResponse? refusal;
    List<Object?> keys() => <Object?>[
      for (final dynamic r in server.requestsTo('/status', method: 'POST'))
        r.headers['Idempotency-Key'],
    ];

    setUp(() async {
      final FakeStaff botir = server.addStaff(
        name: 'Botir',
        role: 'courier',
        branchId: 12,
      );
      order = server.addOrder(status: OrderStatus.courierAssigned)
        ..courier = botir;
      server.override = (dynamic r) =>
          (r.uri.path as String).endsWith('/status') ? refusal : null;
      await server.signIn(data);
      await settle();
    });

    FakeResponse answer(String fixture) =>
        FakeResponse(courier.status(fixture), courier.response(fixture));

    test('409 busy: the same change again has the same key', () async {
      refusal = answer('pos.courier_cash_receive.409.busy');
      for (int i = 0; i < 2; i++) {
        await expectLater(
          data.orders.setStatus(order.uuid, OrderStatus.onTheWay),
          refused(PartnerRefusal.busy),
        );
        await settle();
      }
      // Only when it is asked for, never by itself
      expect(keys(), hasLength(2));
      refusal = null;
      await data.orders.setStatus(order.uuid, OrderStatus.onTheWay);
      expect(order.status, OrderStatus.onTheWay);
      expect(keys().toSet(), hasLength(1));
      expect(keys().first, isNotNull);
      // Another change is another request
      await data.orders.setStatus(order.uuid, OrderStatus.delivered);
      expect(keys().last, isNot(keys().first));
    });

    test('409 cash_limit: read again, not sent again; goes on once the money '
        'is taken', () async {
      refusal = answer('order.status.409.cash_limit');
      final int reads = server.requestsTo(order.uuid, method: 'GET').length;
      await expectLater(
        data.orders.setStatus(order.uuid, OrderStatus.onTheWay),
        refused(PartnerRefusal.cashLimit),
      );
      await settle();
      expect(keys(), hasLength(1));
      expect(
        server.requestsTo(order.uuid, method: 'GET').length,
        greaterThan(reads),
      );
      expect(data.orders.find(order.uuid)!.status, OrderStatus.courierAssigned);
      refusal = null;
      await data.orders.setStatus(order.uuid, OrderStatus.onTheWay);
      expect(order.status, OrderStatus.onTheWay);
    });
  });

  test(
    '409 stale: somebody was faster; the screen then shows the truth',
    () async {
      final FakeOrder order = server.addOrder();
      await server.signIn(data);
      await data.orders.accept(order.uuid).result;
      server
        ..move(order.uuid, OrderStatus.preparing, by: 32)
        ..move(order.uuid, OrderStatus.ready, by: 32);
      await expectLater(
        data.orders.setStatus(order.uuid, OrderStatus.preparing),
        throwsA(
          isA<PartnerException>()
              .having(
                (PartnerException e) => e.reason,
                'reason',
                PartnerRefusal.stale,
              )
              .having((PartnerException e) => e.statusCode, 'status', 409)
              .having(
                (PartnerException e) => e.currentStatus,
                'current',
                'ready',
              ),
        ),
      );
      await settle();
      expect(data.orders.find(order.uuid)!.status, OrderStatus.ready);
    },
  );

  test('rejecting a new order ends its alarm', () async {
    final FakeOrder order = server.addOrder();
    await server.signIn(data);
    final PartnerOrder o = await data.orders.reject(
      order.uuid,
      reason: 'out_of_stock',
      note: '  ',
    );
    expect(o.status, OrderStatus.rejected);
    expect(o.cancelReason, 'out_of_stock');
    expect(data.alarms.open, isEmpty);
    expect(lastBody(), isNot(contains('note')));
  });

  test('a paid order is never rejected without the preview', () async {
    final FakeOrder order = server.addOrder(paymentMethod: 'keshbek');
    await server.signIn(data);
    await expectLater(
      data.orders.reject(order.uuid, reason: 'other'),
      throwsStateError,
    );
    final CancelPreview p = await data.orders.cancelPreview(order.uuid);
    expect(p.rejecting, isTrue);
    expect(p.refund, RefundRoute.balance);
    expect(p.holdRequired, isTrue);
    await expectLater(data.orders.cancel(p, reason: 'other'), throwsStateError);
    expect(server.requestsTo('/status'), isEmpty);
    final PartnerOrder o = await data.orders.cancel(
      p,
      reason: p.reasons.first.value,
      held: true,
    );
    expect(o.status, OrderStatus.rejected);
  });

  test('the order moved after the preview: nothing is cancelled', () async {
    final FakeOrder order = server.addOrder();
    await server.signIn(data);
    await data.orders.accept(order.uuid).result;
    final CancelPreview p = await data.orders.cancelPreview(order.uuid);
    expect(p.rejecting, isFalse);
    server.move(order.uuid, OrderStatus.preparing, by: 32);
    await expectLater(
      data.orders.cancel(p, reason: 'other', held: true),
      refused(PartnerRefusal.stale),
    );
    expect(order.status, OrderStatus.preparing);
  });

  test(
    'paid after the preview: 409 with the new preview, nothing is cancelled; '
    'that one is what the next press sends',
    () async {
      final FakeOrder order = server.addOrder(
        paymentMethod: 'paylov',
        paid: false,
      );
      await server.signIn(data);
      final CancelPreview p = await data.orders.cancelPreview(order.uuid);
      expect(p.holdRequired, isFalse);
      order.paymentStatus = 'paid';
      PartnerException? refusal;
      try {
        await data.orders.cancel(p, reason: 'other');
      } on PartnerException catch (e) {
        refusal = e;
      }
      expect(lastBody(), containsPair('refund', 'none'));
      expect(lastBody(), containsPair('paid_amount', '0.00'));
      expect(refusal!.reason, PartnerRefusal.stale);
      expect(order.status, OrderStatus.newOrder);
      final CancelPreview now = p.renewedBy(refusal.data)!;
      expect(now.orderUuid, order.uuid);
      expect(now.rejecting, isTrue);
      expect(now.refund, RefundRoute.providerAuto);
      expect(now.paidAmount, '85000.00');
      expect(now.holdRequired, isTrue);
      await data.orders.cancel(now, reason: 'other', held: true);
      expect(order.status, OrderStatus.rejected);
      // A refusal about something else has no preview
      expect(p.renewedBy(const <String, Object?>{'status': 'ready'}), isNull);
    },
  );

  test('a courier is given to the order the person sees', () async {
    server.addStaff(id: 60, name: 'Botir', role: 'courier', branchId: 12);
    final FakeOrder order = server.addOrder(status: OrderStatus.ready);
    await server.signIn(data);
    server.move(order.uuid, OrderStatus.canceled, reason: 'customer_request');
    await expectLater(
      data.orders.assignCourier(order.uuid, courierId: 60),
      refused(PartnerRefusal.stale),
    );
    expect(
      server.requestsTo('/assign-courier').single.data,
      containsPair('expect_status', 'ready'),
    );
    expect(order.courier, isNull);
  });

  test('what may be done next is what the server says, for the status it said '
      'it about', () async {
    final FakeOrder order = server.addOrder(status: OrderStatus.accepted);
    await server.signIn(data);
    expect(data.orders.find(order.uuid)!.offered, isNull);
    final PartnerOrder o = await data.orders.order(order.uuid);
    expect(o.offered, <OrderStatus>[
      OrderStatus.preparing,
      OrderStatus.canceled,
    ]);
    // The list is newer than the detail: what was offered was for another status
    server.move(order.uuid, OrderStatus.preparing, by: 32);
    await data.refresh();
    expect(data.orders.find(order.uuid)!.status, OrderStatus.preparing);
    expect(data.orders.find(order.uuid)!.offered, isNull);
  });

  test('new orders the chosen branch hides are known', () async {
    server.addBranch(id: 13);
    final FakeOrder there = server.addOrder(branchId: 13);
    server.advance(const Duration(minutes: 1));
    final FakeOrder nowhere = server.addOrder(branchId: null);
    server
      ..addOrder()
      ..addOrder(branchId: 13, status: OrderStatus.preparing);
    await server.signIn(data, staffId: 30);
    expect(data.orders.newElsewhere, isEmpty);
    expect(data.orders.newOrders, hasLength(3));
    data.session.selectBranch(12);
    expect(data.orders.newOrders, hasLength(1));
    expect(data.orders.newElsewhere.map((PartnerOrder o) => o.uuid), <String>[
      there.uuid,
      nowhere.uuid,
    ]);
  });

  test('what the server does not allow is not sent', () async {
    final FakeOrder order = server.addOrder(
      status: OrderStatus.preparing,
      channel: 'pos_hall',
    );
    await server.signIn(data);
    final CancelPreview p = await data.orders.cancelPreview(order.uuid);
    expect(p.allowed, isFalse);
    expect(p.text, isNotEmpty);
    await expectLater(
      data.orders.cancel(p, reason: 'other', held: true),
      throwsStateError,
    );
    expect(data.orders.find(order.uuid)!.nextSteps, <OrderStatus>[
      OrderStatus.ready,
    ]);
  });

  test(
    'no answer to a cancel: the truth is read, nothing is repeated',
    () async {
      final FakeOrder order = server.addOrder();
      await server.signIn(data);
      server.fault('/status', kind: FaultKind.lostAnswer);
      await expectLater(
        data.orders.reject(order.uuid, reason: 'other'),
        throwsA(
          isA<PartnerException>().having(
            (PartnerException e) => e.failure,
            'failure',
            ApiFailure.network,
          ),
        ),
      );
      await settle();
      expect(server.requestsTo('/status'), hasLength(1));
      expect(data.orders.active, isEmpty);
      expect(data.alarms.open, isEmpty);
    },
  );

  test('a list from before the own change does not undo it', () async {
    final FakeOrder order = server.addOrder();
    await server.signIn(data);
    final Completer<void> gate = Completer<void>();
    server
      ..markChanged()
      ..fault('/staff/orders', kind: FaultKind.stale, gate: gate);
    final Future<void> reading = data.refresh();
    await settle();
    await data.orders.accept(order.uuid).result;
    gate.complete();
    await reading;
    expect(data.orders.find(order.uuid)!.status, OrderStatus.accepted);
  });

  test('an open screen is read again with every read', () async {
    final FakeOrder order = server.addOrder();
    await server.signIn(data);
    final OrderWatch w = data.orders.watch(order.uuid);
    await settle();
    expect(w.order!.detail!.history, hasLength(1));
    server.acceptBy(order.uuid, 32);
    await data.refresh();
    expect(w.order!.detail!.acceptedBy!.name, 'Nodira');
    server.move(order.uuid, OrderStatus.canceled, reason: 'customer_request');
    await data.refresh();
    expect(data.orders.active, isEmpty);
    expect(w.order!.status, OrderStatus.canceled);
    w.close();
    await data.refresh();
    expect(data.orders.find(order.uuid), isNull);
  });

  test(
    "another branch's order is missing, not an error on the screen",
    () async {
      server.addBranch(id: 13);
      final FakeOrder order = server.addOrder(branchId: 13);
      await server.signIn(data);
      final OrderWatch w = data.orders.watch(order.uuid);
      await settle();
      expect(w.missing, isTrue);
      expect(w.order, isNull);
      w.close();
    },
  );

  test('history by day and pages, and the search by the short code', () async {
    for (int i = 0; i < 35; i++) {
      server.addOrder(status: OrderStatus.delivered);
    }
    await server.signIn(data);
    expect(data.orders.active, isEmpty);
    final DateTime day = DateTime(2027, 1, 15);
    final OrderPage one = await data.orders.history(day: day);
    expect(one.orders, hasLength(30));
    final OrderPage two = await data.orders.history(
      day: day,
      cursor: one.nextCursor,
    );
    expect(two.orders, hasLength(5));
    expect(two.nextCursor, isNull);
    final OrderPage none = await data.orders.history(
      day: DateTime(2027, 1, 14),
    );
    expect(none.orders, isEmpty);
    // The server's own limit: from the start of the code
    final OrderPage found = await data.orders.search(' #ord ');
    expect(found.orders, hasLength(30));
  });

  test('the search sends the number as typed: the server finds it with and without '
      'its ORD-, and refuses what cannot be a number', () async {
    final FakeOrder order = server.addOrder(status: OrderStatus.delivered);
    server.addOrder();
    await server.signIn(data);
    Object? sent() => server
        .requestsTo('/staff/orders', method: 'GET')
        .last
        .uri
        .queryParameters['q'];
    expect(order.shortCode, contains('-'));
    for (final String typed in <String>[
      order.shortCode,
      order.shortCode.toLowerCase(),
      order.shortCode.replaceFirst('-', ''),
      order.shortCode.replaceFirst('ORD-', ''),
    ]) {
      expect(
        (await data.orders.search(' #$typed ')).orders.single.uuid,
        order.uuid,
      );
      expect(sent(), typed);
    }
    await expectLater(
      data.orders.search('ORD-1-2'),
      throwsA(
        isA<PartnerException>().having(
          (PartnerException e) => e.statusCode,
          'statusCode',
          422,
        ),
      ),
    );
    expect(sent(), 'ORD-1-2');
  });

  test('more orders than a page: all of them are on the board', () async {
    for (int i = 0; i < 130; i++) {
      server.addOrder();
    }
    await server.signIn(data);
    expect(data.orders.active, hasLength(130));
  });

  group('the alarm of a paid order', () {
    test('"Ko\'rdim" closes it; the second one hears who was first', () async {
      final FakeOrder order = server.addOrder(paymentMethod: 'paylov');
      await server.signIn(data);
      final PartnerData other = server.data();
      addTearDown(other.dispose);
      await server.signIn(other, staffId: 32);
      final OpenAlert alarm = data.alarms.sounding.single;
      final OpenAlert theirs = other.alarms.open.single;
      expect(alarm.kindOf, AlertKind.seen);
      expect((await data.alarms.seen(alarm)).by!.name, 'Ali');
      expect(data.alarms.open, isEmpty);
      final AlertAck late = await other.alarms.seen(theirs);
      expect(late.by!.name, 'Ali');
      expect(other.alarms.open, isEmpty);
      expect(server.alertOf(order.uuid)!.via, 'partner_app');
    });

    test('an order that waits for a decision cannot be only seen', () async {
      server.addOrder();
      await server.signIn(data);
      await expectLater(
        data.alarms.seen(data.alarms.open.single),
        refused(PartnerRefusal.decisionRequired),
      );
      expect(data.alarms.sounding, hasLength(1));
    });

    test('muted here at once; the server hears of it when it can', () async {
      final FakeOrder order = server.addOrder();
      await server.signIn(data);
      server.offline = true;
      final OpenAlert alarm = data.alarms.open.single;
      await data.alarms.mute(alarm);
      expect(data.alarms.sounding, isEmpty);
      expect(data.alarms.isMuted(alarm), isTrue);
      expect(server.alertOf(order.uuid)!.mutedOn, isEmpty);
      server.offline = false;
      await data.refresh();
      await settle();
      expect(server.alertOf(order.uuid)!.mutedOn, <String>{
        data.client.auth.user!.deviceUuid,
      });
      expect(data.alarms.open, hasLength(1));
    });

    test(
      'a mute still under way is not sent again by a read; one that failed is',
      () async {
        final FakeOrder order = server.addOrder();
        await server.signIn(data);
        final OpenAlert alarm = data.alarms.open.single;
        final String path = '/staff/alerts/${alarm.id}/mute';
        final Completer<void> gate = Completer<void>();
        server.fault(path, method: 'POST', gate: gate);
        final Future<void> muting = data.alarms.mute(alarm);
        await settle();
        await data.refresh();
        await data.refresh();
        await settle();
        expect(server.requestsTo(path), hasLength(1));
        gate.complete();
        await muting;
        await data.refresh();
        await settle();
        expect(server.requestsTo(path), hasLength(2));
        expect(server.alertOf(order.uuid)!.mutedOn, hasLength(1));
        await data.refresh();
        await settle();
        expect(server.requestsTo(path), hasLength(2));
      },
    );
  });

  group('the own alarm', () {
    test('not at work: refused for the last one who hears a branch', () async {
      await server.signIn(data, pushToken: 'push-token-1');
      await expectLater(
        data.alertSettings.awayFor(const Duration(hours: 2)),
        throwsA(
          isA<PartnerException>()
              .having(
                (PartnerException e) => e.reason,
                'reason',
                PartnerRefusal.lastListener,
              )
              .having((PartnerException e) => e.branches, 'branches', <String>[
                'Chilonzor',
              ]),
        ),
      );
      final PartnerData other = server.data();
      addTearDown(other.dispose);
      await server.signIn(other, staffId: 32, pushToken: 'push-token-2');
      expect(
        await data.alertSettings.awayFor(const Duration(minutes: 90)),
        server.now.add(const Duration(minutes: 90)),
      );
      await data.refresh();
      expect(data.session.bootstrap!.awayUntil, isNotNull);
      await data.alertSettings.back();
      await data.refresh();
      expect(data.session.bootstrap!.awayUntil, isNull);
      expect(
        () => data.alertSettings.awayFor(const Duration(days: 8)),
        throwsArgumentError,
      );
    });

    test('the test alarm makes the phone ready', () async {
      await server.signIn(data);
      expect((await data.alertSettings.test()).devices, 0);
      await data.devices.registerPushToken('push-token-1');
      expect((await data.alertSettings.test()).devices, 1);
      expect(data.session.bootstrap!.silentBranches, hasLength(1));
      await data.alertSettings.confirmHeard();
      await data.refresh();
      expect(data.session.bootstrap!.alertReady, isTrue);
      expect(data.session.bootstrap!.silentBranches, isEmpty);
      await data.alertSettings.sendReceipts(channelEnabled: false);
      await data.refresh();
      expect(data.session.bootstrap!.alertReady, isFalse);
    });

    test('the subscriptions are replaced as a whole', () async {
      await server.signIn(data);
      final AlertPreferences p = await data.alertSettings.save(
        const <AlertSubscription>[
          AlertSubscription(branchId: 12, mode: 'escalation'),
        ],
      );
      expect(p.subscriptions.single.mode, 'escalation');
      expect((await data.alertSettings.load()).subscriptions, p.subscriptions);
    });

    test('120 receipts go in three requests', () async {
      await server.signIn(data);
      await data.alertSettings.sendReceipts(
        channelEnabled: true,
        items: <ReceiptItem>[
          for (int i = 0; i < 120; i++)
            ReceiptItem(
              alertId: 1,
              seq: i,
              receivedAt: server.now,
              shown: true,
              priority: 'high',
              dnd: false,
            ),
        ],
      );
      expect(server.requestsTo('/receipts'), hasLength(3));
    });
  });
}
