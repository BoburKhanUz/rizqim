import 'dart:typed_data';

import 'package:partner_data/partner_data.dart';
import 'package:partner_data/src/models/json.dart' show Json, jsonOf;
import 'package:partner_data/testing.dart' show flatJpeg;
import 'package:rizqim_api/rizqim_api.dart' show RealtimeConfig;
import 'package:test/test.dart';

import 'server_check.dart';

Matcher refusal(PartnerRefusal reason, [int? status]) => throwsA(
  isA<PartnerException>()
      .having((PartnerException e) => e.reason, 'reason', reason)
      .having(
        (PartnerException e) => e.statusCode,
        'status',
        status ?? isNotNull,
      ),
);

Matcher failure(ApiFailure f, [int? status]) => throwsA(
  isA<PartnerException>()
      .having((PartnerException e) => e.failure, 'failure', f)
      .having(
        (PartnerException e) => e.statusCode,
        'status',
        status ?? anything,
      ),
);

/// The days of a store, each with a store of its own. What is expected here is the contract (docs/PHASE8_PLAN.md 5 and
/// 6): it holds on the fake server (`test/server_scenarios_test.dart`) and on Laravel (`test_server/`), and there the
/// answers of the two are compared as well.
final Map<String, Future<void> Function(CheckRun)>
serverScenarios = <String, Future<void> Function(CheckRun)>{
  'sign-in: a code, a second one too soon, a wrong one, the right one':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPerson ali = await run.server.person(
          store,
          'Ali',
          branch: store.branch,
        );
        final CheckPhone phone = await run.phone();
        final SessionRepository session = phone.data.session;
        await session.sendCode(ali.phone);
        await expectLater(
          session.sendCode(ali.phone),
          throwsA(
            isA<PartnerException>()
                .having(
                  (PartnerException e) => e.failure,
                  'failure',
                  ApiFailure.rateLimited,
                )
                .having(
                  (PartnerException e) => e.retryAfter?.inSeconds,
                  'retryAfter',
                  inInclusiveRange(1, 60),
                ),
          ),
        );
        final String code = await run.server.smsCode(ali.phone);
        await expectLater(
          session.verify(
            phone: ali.phone,
            code: code == '000000' ? '000001' : '000000',
          ),
          failure(ApiFailure.refused, 422),
        );
        expect(session.stage, SessionStage.signedOut);
        await session.verify(phone: ali.phone, code: code);
        await phone.data.refresh();
        expect(session.stage, SessionStage.ready);
        final Bootstrap b = session.bootstrap!;
        expect(b.userId, ali.id);
        expect(b.storeId, store.id);
        expect(b.branchId, store.branch);
        expect(b.role, PartnerRole.manager);
        expect(b.alertReady, isFalse);
        expect(b.silentBranches, hasLength(1));
        for (final PartnerPermission p in <PartnerPermission>[
          PartnerPermission.ordersView,
          PartnerPermission.ordersManage,
          PartnerPermission.ordersCancel,
          PartnerPermission.ordersAssignCourier,
        ]) {
          expect(b.can(p), isTrue, reason: p.code);
        }
        expect(phone.data.orders.active, isEmpty);
        expect(phone.data.alarms.open, isEmpty);
        expect(phone.data.alarms.allowed, isTrue);
      },

  'the access token runs out: refreshed, also after a restart':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPerson ali = await run.server.person(
          store,
          'Ali',
          branch: store.branch,
        );
        final CheckPhone phone = await run.phone();
        // A phone clock hours ahead must not matter
        phone.ahead = const Duration(hours: 7);
        await phone.signIn(ali);
        for (int i = 0; i < 3; i++) {
          final String before = phone.token;
          await run.server.expireAccess(ali);
          await phone.data.refresh();
          expect(phone.data.session.stage, SessionStage.ready);
          expect(phone.data.session.problem, isNull);
          expect(phone.token, isNot(before));
        }
        await run.server.expireAccess(ali);
        await phone.restart();
        expect(phone.data.session.stage, SessionStage.ready);
        expect(phone.data.session.bootstrap!.userId, ali.id);
      },

  'the answer of a refresh is lost: the session goes on': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    final CheckPerson ali = await run.server.person(
      store,
      'Ali',
      branch: store.branch,
    );
    final CheckPhone phone = await run.phone();
    await phone.signIn(ali);
    await run.server.expireAccess(ali);
    phone.line.loses = '/auth/refresh';
    await phone.data.refresh();
    expect(phone.data.session.stage, SessionStage.ready);
    expect(phone.data.session.problem!.failure, ApiFailure.network);
    await phone.data.refresh();
    expect(phone.data.session.stage, SessionStage.ready);
    expect(phone.data.session.problem, isNull);
  },

  'lost, and found only when the server takes it for a copy: signed out, '
      'nothing stays': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    final CheckPerson ali = await run.server.person(
      store,
      'Ali',
      branch: store.branch,
    );
    await run.server.order(store);
    final CheckPhone phone = await run.phone();
    await phone.signIn(ali);
    expect(phone.data.orders.active, hasLength(1));
    await run.server.expireAccess(ali);
    phone.line
      ..loses = '/auth/refresh'
      ..thenCut = true;
    await phone.data.refresh();
    expect(phone.data.session.stage, SessionStage.ready);
    await run.server.passRefreshRepeat(ali);
    phone.line.cut = false;
    await phone.data.refresh();
    await _until(() => phone.data.session.stage == SessionStage.signedOut);
    expect(phone.data.session.ended, SessionEnd.expired);
    expect(phone.data.orders.active, isEmpty);
    expect(phone.data.alarms.open, isEmpty);
    await phone.signIn(ali);
    expect(phone.data.orders.active, hasLength(1));
  },

  'the number of the phone: kept by the account, new for another one':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPerson ali = await run.server.person(
          store,
          'Ali',
          branch: store.branch,
        );
        final CheckPerson nodira = await run.server.person(
          store,
          'Nodira',
          branch: store.branch,
        );
        final CheckPhone phone = await run.phone();
        await phone.signIn(ali);
        final String first = phone.data.client.auth.user!.deviceUuid;
        await phone.data.session.signOut();
        await phone.signIn(ali);
        expect(phone.data.client.auth.user!.deviceUuid, first);
        await phone.data.session.signOut();
        await phone.signIn(nodira);
        final String second = phone.data.client.auth.user!.deviceUuid;
        expect(second, isNot(first));
        expect((await phone.data.devices.list()).single.uuid, second);
        // Only the code tells who signs in: the phone offers the number it had last, which is not Ali's
        await phone.data.session.signOut();
        await phone.signIn(ali);
        expect(phone.data.client.auth.user!.deviceUuid, isNot(second));
      },

  'sign-out: the server ends the session, the phone forgets the person':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        await run.server.order(store);
        final CheckPhone phone = await run.manager(
          store,
          pushToken: 'server-check-push-token',
        );
        expect((await phone.data.devices.list()).single.hasPushToken, isTrue);
        final String old = phone.token;
        await phone.data.session.signOut();
        expect(phone.data.session.stage, SessionStage.signedOut);
        expect(phone.data.session.ended, SessionEnd.signOut);
        expect(phone.data.orders.active, isEmpty);
        expect(phone.data.alarms.open, isEmpty);
        expect(
          (await phone.raw('GET', 'staff/alerts', token: old)).status,
          401,
        );
        await phone.restart();
        expect(phone.data.session.stage, SessionStage.signedOut);
      },

  'a phone is signed out from another one': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    final CheckPerson ali = await run.server.person(
      store,
      'Ali',
      branch: store.branch,
    );
    await run.server.order(store);
    final CheckPhone old = await run.phone(name: 'Old phone');
    await old.signIn(ali);
    final CheckPhone fresh = await run.phone(name: 'New phone');
    await fresh.signIn(ali);
    final List<PartnerPhone> phones = await fresh.data.devices.list();
    expect(phones, hasLength(2));
    await fresh.data.devices.remove(
      phones.singleWhere((PartnerPhone p) => !p.isThis).uuid,
    );
    await old.data.refresh();
    await _until(() => old.data.session.stage == SessionStage.signedOut);
    expect(old.data.orders.active, isEmpty);
    await fresh.data.refresh();
    expect(fresh.data.session.stage, SessionStage.ready);
    expect(await fresh.data.devices.list(), hasLength(1));
    await expectLater(
      fresh.data.devices.remove('0198c0de-0000-4000-8000-000000000000'),
      failure(ApiFailure.refused, 404),
    );
  },

  'one person, two stores, one phone': (CheckRun run) async {
    final CheckStore burger = await run.server.store();
    final CheckStore osh = await run.server.store();
    final CheckPerson here = await run.server.person(
      burger,
      'Ali',
      branch: burger.branch,
    );
    final CheckPerson there = await run.server.person(
      osh,
      'Ali',
      branch: osh.branch,
      phone: here.phone,
    );
    final String a = await run.server.order(burger);
    final String b = await run.server.order(osh);
    final CheckPhone phone = await run.phone();
    final PartnerData data = phone.data;

    await phone.askCode(here);
    late AccountSelectionRequiredException choice;
    try {
      await data.session.verify(
        phone: here.phone,
        code: await run.server.smsCode(here.phone),
      );
      fail('two accounts and no choice');
    } on AccountSelectionRequiredException catch (e) {
      choice = e;
    }
    expect(
      choice.accounts.map((PhoneAccount x) => x.userId),
      unorderedEquals(<int>[here.id, there.id]),
    );
    await data.session.chooseAccount(
      choice,
      userId: there.id,
      pushToken: 'one-phone-one-token',
    );
    await data.refresh();
    expect(data.session.bootstrap!.storeId, osh.id);
    expect(data.orders.active.single.uuid, b);
    expect(data.alarms.open.single.orderUuid, b);
    // The choice is good once
    await expectLater(
      data.session.chooseAccount(choice, userId: here.id),
      refusal(PartnerRefusal.selectionInvalid, 422),
    );

    await data.session.signOut();
    await phone.signIn(here, pushToken: 'one-phone-one-token');
    expect(data.session.bootstrap!.storeId, burger.id);
    expect(data.orders.active.single.uuid, a);
    expect(data.alarms.open.single.orderUuid, a);
    expect(data.orders.find(b), isNull);
    // The other store's order is not this account's, whatever a push says
    await expectLater(data.orders.order(b), failure(ApiFailure.refused, 404));
    expect(data.session.storeOf(burger.id), isA<OwnStore>());
    // The number's code opens both accounts: the phone rings for the other one too, though it is signed out there
    expect(data.session.bootstrap!.linkedStores.single.id, osh.id);
    expect(data.session.storeOf(osh.id), isA<LinkedStore>());

    // It rings there, but nobody can accept on it: such a phone makes no branch ready
    await data.alertSettings.confirmHeard();
    await data.refresh();
    expect(data.session.bootstrap!.silentBranches, isEmpty);
    final CheckPhone nodira = await run.manager(osh, name: 'Nodira');
    expect(nodira.data.session.bootstrap!.silentBranches, hasLength(1));
  },

  'an account the app is not for, and a store without the app':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        await run.server.order(store);
        final CheckPerson cashier = await run.server.person(
          store,
          'Sardor',
          role: 'cashier',
          branch: store.branch,
        );
        final CheckPhone till = await run.phone();
        await till.signIn(cashier);
        expect(till.data.session.stage, SessionStage.refused);
        expect(
          till.data.session.refusal!.reason,
          PartnerRefusal.roleNotSupported,
        );
        // Nor does the server give its alarms to a sign-in in this app
        final ({int status, Json body}) alerts = await till.raw(
          'GET',
          'staff/alerts',
        );
        expect(alerts.status, 403);
        expect(
          (alerts.body['data']! as Map<String, Object?>)['reason'],
          'role_not_supported',
        );
        expect(till.data.alarms.open, isEmpty);
        await till.data.refresh();
        expect(till.data.alarms.open, isEmpty);
        expect(till.data.orders.active, isEmpty);

        final CheckPhone phone = await run.manager(store);
        expect(phone.data.alarms.open, hasLength(1));
        await run.server.appOn(store, on: false);
        await phone.data.refresh();
        expect(phone.data.session.stage, SessionStage.refused);
        expect(
          phone.data.session.refusal!.reason,
          PartnerRefusal.partnerAppOff,
        );
        expect(phone.data.alarms.open, isEmpty);
        await run.server.appOn(store, on: true);
        await phone.data.refresh();
        expect(phone.data.session.stage, SessionStage.ready);
        expect(phone.data.alarms.open, hasLength(1));
      },

  'an alarm from the order to the answer': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    final CheckPhone ali = await run.manager(store);
    final CheckPhone nodira = await run.manager(store, name: 'Nodira');
    final String order = await run.server.order(store);
    for (final CheckPhone p in <CheckPhone>[ali, nodira]) {
      await p.data.refresh();
      final OpenAlert a = p.data.alarms.sounding.single;
      expect(a.orderUuid, order);
      expect(a.storeId, store.id);
      expect(a.branchId, store.branch);
      expect(a.kindOf, AlertKind.accept);
      expect(a.paid, isFalse);
      expect(
        a.ringUntil!.difference(a.startedAt!),
        const Duration(minutes: 10),
      );
      final PartnerOrder o = p.data.orders.newOrders.single;
      expect(o.uuid, order);
      expect(o.shortCode, a.shortCode);
      expect(o.status, OrderStatus.newOrder);
      expect(o.lines, isNotEmpty);
      expect(o.customer!.phone, isNotNull);
    }
    // It is answered with the order, not with "Ko'rdim"
    await expectLater(
      ali.data.alarms.seen(ali.data.alarms.open.single),
      refusal(PartnerRefusal.decisionRequired, 422),
    );
    await ali.data.alarms.mute(ali.data.alarms.open.single);
    await ali.data.refresh();
    expect(ali.data.alarms.open, hasLength(1));
    expect(ali.data.alarms.sounding, isEmpty);
    expect(nodira.data.alarms.sounding, hasLength(1));

    final OpenAlert before = nodira.data.alarms.open.single;
    final AcceptResult r = await nodira.data.orders.accept(order).result;
    expect(r.outcome, AcceptOutcome.done);
    expect(r.by!.name, 'Nodira');
    expect(nodira.data.alarms.open, isEmpty);
    await ali.data.refresh();
    expect(ali.data.alarms.open, isEmpty);
    expect(ali.data.orders.find(order)!.status, OrderStatus.accepted);
    // Pressed late: who was first
    final AlertAck late = await ali.data.alarms.seen(before);
    expect(late.state, AlertState.acked);
    expect(late.by!.name, 'Nodira');
    expect(late.version, greaterThan(before.version));
  },

  'an order paid online only has to be seen, by whoever is first':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPhone ali = await run.manager(store);
        final CheckPhone nodira = await run.manager(store, name: 'Nodira');
        final String order = await run.server.order(
          store,
          money: CheckMoney.online,
        );
        await ali.data.refresh();
        await nodira.data.refresh();
        final OpenAlert a = ali.data.alarms.sounding.single;
        final OpenAlert n = nodira.data.alarms.sounding.single;
        expect(a.kindOf, AlertKind.seen);
        expect(a.paid, isTrue);
        expect(ali.data.orders.newOrders, isEmpty);
        expect(ali.data.orders.find(order)!.status, OrderStatus.accepted);
        expect((await ali.data.alarms.seen(a)).by!.name, 'Ali');
        expect((await nodira.data.alarms.seen(n)).by!.name, 'Ali');
        await nodira.data.refresh();
        expect(nodira.data.alarms.open, isEmpty);
      },

  'nobody answered for ten minutes: the alarm ends, the order waits':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPhone phone = await run.manager(store);
        final String order = await run.server.order(store);
        await phone.data.refresh();
        final OpenAlert a = phone.data.alarms.open.single;
        await run.server.pass(order, const Duration(minutes: 10, seconds: 1));
        await phone.data.refresh();
        expect(phone.data.alarms.open, isEmpty);
        expect(phone.data.orders.newOrders.single.uuid, order);
        final AcceptResult r = await phone.data.orders.accept(order).result;
        expect(r.outcome, AcceptOutcome.done);
        // Written all the same
        final AlertAck late = await phone.data.alarms.seen(a);
        expect(late.state, AlertState.expired);
        expect(late.by!.name, 'Ali');
      },

  'cancelled by the customer: the alarm stops, "Qabul" says so':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPhone phone = await run.manager(store);
        final String order = await run.server.order(store);
        await phone.data.refresh();
        final OpenAlert a = phone.data.alarms.open.single;
        await run.server.cancelled(order);
        final AcceptResult r = await phone.data.orders.accept(order).result;
        expect(r.outcome, AcceptOutcome.cancelled);
        expect(r.status, 'canceled');
        await phone.data.refresh();
        expect(phone.data.alarms.open, isEmpty);
        expect(phone.data.orders.active, isEmpty);
        final AlertAck late = await phone.data.alarms.seen(a);
        expect(late.state, AlertState.voided);
        expect(late.by, isNull);
      },

  'two managers accept at once: one does, the other hears who':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPhone ali = await run.manager(store);
        final CheckPhone nodira = await run.manager(store, name: 'Nodira');
        for (int round = 0; round < 3; round++) {
          final String order = await run.server.order(store);
          await ali.data.refresh();
          await nodira.data.refresh();
          final List<AcceptResult> both = await Future.wait(
            <Future<AcceptResult>>[
              ali.data.orders.accept(order).result,
              nodira.data.orders.accept(order).result,
            ],
          );
          expect(
            both.map((AcceptResult r) => r.outcome),
            unorderedEquals(<AcceptOutcome>[
              AcceptOutcome.done,
              AcceptOutcome.byOther,
            ]),
          );
          expect(both[0].by!.id, both[1].by!.id);
          expect((await run.server.books(order)).accepted, 1);
        }
        await ali.data.refresh();
        expect(ali.data.alarms.open, isEmpty);
      },

  'the answer to "Qabul" is lost: the repeat finds it done':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPhone phone = await run.manager(store);
        final String order = await run.server.order(store);
        await phone.data.refresh();
        phone.line.loses = '/status';
        final AcceptRun accept = phone.data.orders.accept(order);
        final AcceptResult r = await accept.result;
        expect(r.outcome, AcceptOutcome.done);
        expect(accept.attempts, 2);
        expect((await run.server.books(order)).accepted, 1);
      },

  'accepted and cooked by somebody else meanwhile': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    final CheckPhone ali = await run.manager(store);
    final CheckPhone nodira = await run.manager(store, name: 'Nodira');
    final String order = await run.server.order(store);
    await ali.data.refresh();
    await nodira.data.orders.accept(order).result;
    await nodira.data.orders.setStatus(order, OrderStatus.preparing);
    final AcceptResult r = await ali.data.orders.accept(order).result;
    expect(r.outcome, AcceptOutcome.byOther);
    expect(r.by!.name, 'Nodira');
    expect(r.status, 'preparing');
  },

  'an order to the customer, step by step, with a courier':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPerson botir = await run.server.person(
          store,
          'Botir',
          role: 'courier',
          branch: store.branch,
        );
        final CheckPhone ali = await run.manager(store);
        final CheckPhone nodira = await run.manager(store, name: 'Nodira');
        final String order = await run.server.order(store);
        await ali.data.refresh();
        final OrdersRepository orders = ali.data.orders;
        await orders.accept(order).result;
        await nodira.data.refresh();
        PartnerOrder o = await orders.setStatus(order, OrderStatus.preparing);
        expect(o.status, OrderStatus.preparing);
        expect(o.offered, <OrderStatus>[
          OrderStatus.ready,
          OrderStatus.courierAssigned,
          OrderStatus.canceled,
        ]);
        // The other phone still shows "accepted"
        await expectLater(
          nodira.data.orders.setStatus(order, OrderStatus.preparing),
          completes,
          reason: 'the same step twice is no mistake',
        );
        o = await orders.setStatus(order, OrderStatus.ready);
        await expectLater(
          nodira.data.orders.setStatus(order, OrderStatus.ready),
          completes,
        );
        await expectLater(
          orders.setStatus(order, OrderStatus.onTheWay),
          refusal(PartnerRefusal.courierRequired, 422),
        );
        final List<CourierOption> couriers = await orders.couriers(
          branchId: store.branch,
        );
        expect(couriers.map((CourierOption c) => c.id), contains(botir.id));
        await expectLater(
          orders.assignCourier(order, courierId: 999999999),
          failure(ApiFailure.refused, 422),
        );
        // The other phone is a step behind: refused, nothing is assigned
        expect(
          (await ali.raw(
            'POST',
            'orders/$order/assign-courier',
            data: <String, Object?>{
              'courier_id': botir.id,
              'expect_status': 'preparing',
            },
          )).status,
          409,
        );
        o = await orders.assignCourier(order, courierId: botir.id);
        expect(o.status, OrderStatus.courierAssigned);
        expect(o.offered, <OrderStatus>[
          OrderStatus.onTheWay,
          OrderStatus.canceled,
        ]);
        expect(o.courier!.id, botir.id);
        await expectLater(
          nodira.data.orders.setStatus(order, OrderStatus.delivered),
          throwsA(
            isA<PartnerException>()
                .having(
                  (PartnerException e) => e.reason,
                  'reason',
                  PartnerRefusal.stale,
                )
                .having(
                  (PartnerException e) => e.currentStatus,
                  'now',
                  'courier_assigned',
                ),
          ),
        );
        o = await orders.setStatus(order, OrderStatus.onTheWay);
        o = await orders.setStatus(order, OrderStatus.delivered);
        expect(o.isFinished, isTrue);
        expect(o.closedAt, isNotNull);
        expect(o.detail!.acceptedBy!.name, 'Ali');
        // Refused, Nodira's phone read the order again by itself, before or after the next step: its last word is this one
        expect((await nodira.data.orders.order(order)).isFinished, isTrue);
        expect(orders.active, isEmpty);
        final OrderPage today = await orders.history(
          day: run.server.now().add(const Duration(hours: 5)),
        );
        expect(today.orders.single.uuid, order);
        final String code = o.shortCode;
        for (final String typed in <String>[
          'ord',
          code,
          '#${code.toLowerCase()}',
          code.replaceFirst('-', ''),
          code.replaceFirst('ORD-', ''),
        ]) {
          final OrderPage found = await orders.search(typed);
          expect(found.orders.single.uuid, order, reason: typed);
        }
        await expectLater(
          orders.search('ORD-1-2'),
          failure(ApiFailure.refused, 422),
        );
      },

  'a courier with the courier app pays in before the order goes out':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        // One order's worth: the first leaves, the second waits for its money
        await run.server.couriersOn(store, limit: '100000.00');
        final CheckPerson botir = await run.server.person(
          store,
          'Botir',
          role: 'courier',
          branch: store.branch,
        );
        final CheckPhone ali = await run.manager(store);
        final OrdersRepository orders = ali.data.orders;
        Future<String> assigned({CheckMoney money = CheckMoney.cash}) async {
          final String order = await run.server.order(store, money: money);
          await ali.data.refresh();
          if (money == CheckMoney.cash) await orders.accept(order).result;
          await orders.setStatus(order, OrderStatus.preparing);
          await orders.setStatus(order, OrderStatus.ready);
          await orders.assignCourier(order, courierId: botir.id);
          return order;
        }

        Matcher cashLimit(String due) => throwsA(
          isA<PartnerException>()
              .having((PartnerException e) => e.statusCode, 'status', 409)
              .having(
                (PartnerException e) => e.reason,
                'reason',
                PartnerRefusal.cashLimit,
              )
              .having((PartnerException e) => e.cashDue, 'due', due)
              .having((PartnerException e) => e.courierId, 'who', botir.id)
              .having((PartnerException e) => e.assignFirst, 'first', isFalse),
        );

        final String first = await assigned();
        await orders.setStatus(first, OrderStatus.onTheWay);
        final String second = await assigned();
        await expectLater(
          orders.setStatus(second, OrderStatus.onTheWay),
          cashLimit('100000.00'),
        );
        expect(
          (await orders.order(second)).status,
          OrderStatus.courierAssigned,
        );
        // Paid online: nothing to pay in for
        final String online = await assigned(money: CheckMoney.online);
        await orders.setStatus(online, OrderStatus.onTheWay);

        // Delivered, the first is owed instead of carried
        await orders.setStatus(first, OrderStatus.delivered);
        await run.server.receiveCash(botir, '30000.00');
        await expectLater(
          orders.setStatus(second, OrderStatus.onTheWay),
          cashLimit('70000.00'),
        );
        await run.server.receiveCash(botir, '70000.00');
        final PartnerOrder gone = await orders.setStatus(
          second,
          OrderStatus.onTheWay,
        );
        expect(gone.status, OrderStatus.onTheWay);
      },

  for (final CheckMoney money in CheckMoney.values)
    for (final bool accepted in <bool>[
      if (money != CheckMoney.online) false,
      true,
    ])
      'the cancel preview is what the cancelling does: ${money.name}, '
          '${accepted ? 'accepted' : 'new'}': (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPhone phone = await run.manager(store);
        final String order = await run.server.order(store, money: money);
        await phone.data.refresh();
        final OrdersRepository orders = phone.data.orders;
        if (accepted && money != CheckMoney.online) {
          await orders.accept(order).result;
        }
        final CancelPreview p = await orders.cancelPreview(order);
        expect(p.allowed, isTrue);
        expect(p.rejecting, !accepted);
        expect(p.refund, switch (money) {
          CheckMoney.cash => RefundRoute.none,
          CheckMoney.keshbek => RefundRoute.balance,
          CheckMoney.online => RefundRoute.storeOwn,
        });
        expect(p.holdRequired, money != CheckMoney.cash);
        expect(p.reasons, isNotEmpty);
        final PartnerOrder o = await orders.cancel(
          p,
          reason: p.reasons.first.value,
          note: 'Server check',
          held: true,
        );
        expect(
          o.status,
          accepted ? OrderStatus.canceled : OrderStatus.rejected,
        );
        expect(o.cancelReason, p.reasons.first.value);
        final ({int accepted, String payment, bool returned}) books = await run
            .server
            .books(order);
        expect(books.returned, money == CheckMoney.keshbek);
        expect(
          o.detail!.refundBy,
          money == CheckMoney.online ? 'store_own_account' : isNull,
        );
        // Asked again: there is nothing left to cancel
        final CancelPreview again = await orders.cancelPreview(order);
        expect(again.allowed, isFalse);
        await phone.data.refresh();
        expect(phone.data.alarms.open, isEmpty);
        expect(orders.active, isEmpty);
      },

  'other money than the preview showed: 409 with the new preview, nothing is cancelled':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPhone phone = await run.manager(store);
        final String order = await run.server.order(
          store,
          money: CheckMoney.keshbek,
        );
        await phone.data.refresh();
        final OrdersRepository orders = phone.data.orders;
        final CancelPreview p = await orders.cancelPreview(order);
        // As a phone that asked before the payment would send it
        final ({int status, Json body}) r = await phone.raw(
          'POST',
          'staff/orders/$order/status',
          data: <String, Object?>{
            'status': 'rejected',
            'expect_status': 'new',
            'reason': 'other',
            'refund': 'none',
            'paid_amount': '0.00',
          },
        );
        expect(r.status, 409);
        final Json data = jsonOf(r.body['data'])!;
        expect(data['reason'], 'stale');
        final CancelPreview now = p.renewedBy(data)!;
        expect(now.refund, RefundRoute.balance);
        expect(now.paidAmount, p.paidAmount);
        expect(now.text, p.text);
        expect((await orders.order(order)).status, OrderStatus.newOrder);
        final PartnerOrder o = await orders.cancel(
          now,
          reason: 'other',
          held: true,
        );
        expect(o.status, OrderStatus.rejected);
      },

  'the order moved after the preview: 409, nothing is cancelled':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final CheckPhone ali = await run.manager(store);
        final CheckPhone nodira = await run.manager(store, name: 'Nodira');
        final String order = await run.server.order(store, type: 'pickup');
        await ali.data.refresh();
        await ali.data.orders.accept(order).result;
        final CancelPreview p = await ali.data.orders.cancelPreview(order);
        expect(
          p.reasons.map((CancelReasonOption r) => r.value),
          contains('no_show'),
        );
        await nodira.data.refresh();
        await nodira.data.orders.setStatus(order, OrderStatus.preparing);
        await expectLater(
          ali.data.orders.cancel(p, reason: 'other', held: true),
          refusal(PartnerRefusal.stale, 409),
        );
        expect(
          (await ali.data.orders.order(order)).status,
          OrderStatus.preparing,
        );
      },

  'what the server refuses': (CheckRun run) async {
    final CheckStore store = await run.server.store(branches: 2);
    final CheckPhone phone = await run.manager(store);
    final CheckPhone other = await run.manager(store, name: 'Nodira');
    final String order = await run.server.order(store);
    final String elsewhere = await run.server.order(
      store,
      branch: store.branches[1],
    );
    await phone.data.refresh();
    // The other branch is not theirs
    expect(phone.data.orders.active.single.uuid, order);
    expect(phone.data.alarms.open.single.orderUuid, order);
    await expectLater(
      phone.data.orders.order(elsewhere),
      failure(ApiFailure.refused, 404),
    );
    Future<int> post(String path, Json body) async =>
        (await phone.raw('POST', path, data: body)).status;
    // Without a reason, backwards, an unknown status
    expect(
      await post('staff/orders/$order/status', const <String, Object?>{
        'status': 'rejected',
        'expect_status': 'new',
      }),
      422,
    );
    expect(
      await post('staff/orders/$order/status', const <String, Object?>{
        'status': 'delivered',
      }),
      422,
    );
    expect(
      await post('staff/orders/$order/status', const <String, Object?>{
        'status': 'teleported',
      }),
      422,
    );
    // Somebody else's phone
    final int alarm = phone.data.alarms.open.single.id;
    final ({int status, Json body}) mute = await phone.raw(
      'POST',
      'staff/alerts/$alarm/mute',
      data: <String, Object?>{
        'device_uuid': other.data.client.auth.user!.deviceUuid,
      },
    );
    expect(mute.status, 403);
    expect(jsonOf(mute.body['data'])!['reason'], 'device_mismatch');
    expect(
      await post('staff/alerts/999999999/ack', const <String, Object?>{}),
      404,
    );
    expect(
      (await phone.raw(
        'GET',
        'staff/alerts?branch_id=${store.branches[1]}',
      )).status,
      404,
    );
  },

  'nothing new is a 304; a change is not': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    final CheckPhone phone = await run.manager(store);
    final String order = await run.server.order(store);
    await phone.data.refresh();
    final int before = phone.line.answers.length;
    // `refresh` of a person asks for everything; a push reads with the ETags
    Future<void> read() => phone.data.onPush(const <Object?, Object?>{
      'type': 'order_alert',
      'event': 'ring',
    });
    await read();
    await read();
    final List<int> statuses = <int>[
      for (final ({String route, int status}) a in phone.line.answers.skip(
        before,
      ))
        if (a.route == 'GET /v1/staff/alerts') a.status,
    ];
    expect(statuses, <int>[304, 304]);
    expect(phone.data.alarms.open, hasLength(1));
    await run.server.cancelled(order);
    await read();
    expect(phone.data.alarms.open, isEmpty);
    // A push's read completes with the alarms, the orders follow
    await _until(() => phone.data.orders.active.isEmpty);
  },

  'the own alarm: the test, "eshitdim", not at work': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    final CheckPhone phone = await run.manager(store);
    final AlertSettingsRepository own = phone.data.alertSettings;
    final AlertPreferences none = await own.load();
    expect(none.subscriptions, isEmpty);
    expect(none.awayUntil, isNull);
    expect((await own.test()).devices, 0);
    await phone.data.devices.registerPushToken('server-check-push-token');
    expect((await own.test()).devices, 1);
    expect(await own.confirmHeard(), isNotNull);
    await phone.data.refresh();
    expect(phone.data.session.bootstrap!.alertReady, isTrue);
    expect(phone.data.session.bootstrap!.silentBranches, isEmpty);
    // Nobody else would hear the branch
    await expectLater(
      own.awayFor(const Duration(hours: 1)),
      refusal(PartnerRefusal.lastListener, 409),
    );
    await expectLater(
      own.save(const <AlertSubscription>[
        AlertSubscription(branchId: null, mode: 'off'),
      ]),
      refusal(PartnerRefusal.lastListener, 409),
    );
    await run.manager(
      store,
      name: 'Nodira',
      pushToken: 'server-check-push-token-2',
    );
    final DateTime until = (await own.awayFor(const Duration(hours: 1)))!;
    expect(
      until.difference(phone.data.clock.now()).inSeconds,
      inInclusiveRange(3570, 3600),
    );
    await phone.data.refresh();
    expect(phone.data.session.bootstrap!.awayUntil, until);
    await own.back();
    final AlertPreferences p = await own.save(<AlertSubscription>[
      AlertSubscription(branchId: store.branch, mode: 'escalation'),
    ]);
    expect(p.subscriptions.single.branchId, store.branch);
    expect(p.awayUntil, isNull);
    // The channel was switched off in the settings of the phone
    await own.sendReceipts(channelEnabled: false);
    await phone.data.refresh();
    expect(phone.data.session.bootstrap!.alertReady, isFalse);
  },

  'the hours of a branch, and a dish that is off for a while': (CheckRun run) async {
    final CheckStore store = await run.server.store(branches: 2);
    final CheckPhone phone = await run.manager(store);
    final BranchesRepository branches = phone.data.branches;
    await branches.read();
    final int id = store.branch;
    expect(branches.all.map((StoreBranch b) => b.id), <int>[id]);
    expect(branches.find(id)!.hours.isAllDay, isTrue);
    expect(branches.find(id)!.isOpenNow, isTrue);
    // Over midnight and open now, whatever the time of day the check runs at
    final bool morning =
        phone.data.clock.now().toUtc().add(const Duration(hours: 5)).hour < 12;
    final BranchHours night = morning
        ? const BranchHours(open: '23:00', close: '13:00')
        : const BranchHours(open: '12:00', close: '03:00');
    expect((await branches.setHours(id, night)).hours, night);
    await branches.read();
    expect(branches.find(id)!.hours, night);
    expect(branches.find(id)!.hours.isOvernight, isTrue);
    expect(
      branches.find(id)!.isOpenNow,
      !night.isOutside(phone.data.clock.now()),
    );
    expect(branches.find(id)!.isOpenNow, isTrue);
    await branches.setHours(id, const BranchHours.allDay());
    await branches.read();
    expect(branches.find(id)!.hours.isAllDay, isTrue);

    final StopListRepository list = phone.data.stopList..show(id);
    await list.read();
    expect(list.entries, isEmpty);
    final MenuDish dish = list.menu.single;
    final DateTime until = phone.data.clock.now().add(const Duration(hours: 1));
    await list.stop(
      StopSubject.product,
      dish.id,
      until: until,
      reason: 'tugadi',
    );
    await list.stop(StopSubject.variant, dish.variants.single.id);
    await list.read();
    expect(list.entries, hasLength(2));
    final StopEntry e = list.stopOf(StopSubject.product, dish.id)!;
    expect(e.name, dish.name);
    expect(e.reason, 'tugadi');
    expect(e.by, 'Ali');
    expect(e.until!.difference(until).inSeconds.abs(), lessThan(2));
    for (final StopEntry x in list.entries.toList()) {
      await list.resume(x);
    }
    await list.read();
    expect(list.entries, isEmpty);
    // Out of cheese: the dish has no entry of its own, and cannot be sold
    final int cheese = await run.server.stopIngredient(store, id, 'Pishloq');
    await list.read();
    expect(list.stopOf(StopSubject.product, dish.id), isNull);
    expect(list.causesOf(dish.id).map((StopEntry x) => x.name), <String>[
      'Pishloq',
    ]);
    final StopEntry own = await list.stop(StopSubject.product, dish.id);
    expect(own.closes, isEmpty);
    await list.resume(own);
    await list.resume(
      list.entries.singleWhere((StopEntry x) => x.id == cheese),
    );
    await list.read();
    expect(list.causesOf(dish.id), isEmpty);
    // Not a time to come
    expect(
      (await phone.raw(
        'POST',
        'owner/stop-list',
        data: <String, Object?>{
          'branch_id': id,
          'type': 'product',
          'id': dish.id,
          'until': '2020-01-01T00:00:00Z',
        },
      )).status,
      422,
    );
    // The branch next door is not this manager's
    expect(
      (await phone.raw(
        'GET',
        'owner/stop-list?branch_id=${store.branches.last}',
      )).status,
      403,
    );
    expect(
      (await phone.raw(
        'PATCH',
        'owner/branches/${store.branches.last}',
        data: <String, Object?>{'open_time': '10:00', 'close_time': '12:00'},
      )).status,
      403,
    );
    list.hide();
  },

  'a pause: started, changed, ended by hand and by itself, refused':
      (CheckRun run) async {
        final CheckStore store = await run.server.store(branches: 2);
        final CheckPhone phone = await run.manager(store);
        final BranchesRepository branches = phone.data.branches;
        final int id = store.branch;
        await branches.read();
        expect(branches.find(id)!.knowsPause, isTrue);
        expect(branches.find(id)!.state, BranchState.open);
        void lasts(StoreBranch b, int minutes) {
          expect(b.state, BranchState.paused);
          expect(b.status, 'temporarily_closed');
          expect(b.isOpenNow, isFalse);
          expect(
            b.pauseLeft(phone.data.clock.now())!.inSeconds,
            inInclusiveRange(minutes * 60 - 30, minutes * 60 + 2),
          );
        }

        lasts(await branches.pause(id, minutes: 30), 30);
        await branches.read();
        lasts(branches.find(id)!, 30);
        // Longer or shorter: the new end counts
        lasts(await branches.pause(id, minutes: 120), 120);
        lasts(await branches.pause(id, minutes: 15), 15);
        // "Ochish", and once more: nothing to end
        for (int i = 0; i < 2; i++) {
          final StoreBranch b = await branches.resume(id);
          expect(b.state, BranchState.open);
          expect(b.isOpenNow, isTrue);
        }
        await branches.read();
        expect(branches.find(id)!.state, BranchState.open);

        // Nobody ends it: it opens by itself
        await branches.pause(id, minutes: 60);
        await run.server.passPause(id);
        await branches.read();
        expect(branches.find(id)!.state, BranchState.open);
        expect(branches.find(id)!.status, 'active');

        // Until the end of the working hours
        await expectLater(
          branches.pause(id),
          refusal(PartnerRefusal.noClosingTime, 422),
        );
        // Whatever the time of day the check runs at: open now and over midnight,
        // later on neither
        final bool morning =
            phone.data.clock.now().toUtc().add(const Duration(hours: 5)).hour <
            12;
        final BranchHours now = morning
            ? const BranchHours(open: '23:00', close: '13:00')
            : const BranchHours(open: '12:00', close: '03:00');
        await branches.setHours(id, now);
        final DateTime closes = now.closesAfter(phone.data.clock.now())!;
        expect((await branches.pause(id)).pausedUntil, closes);
        // Other hours meanwhile: the pause goes on, with the end it has
        final BranchHours later = morning
            ? const BranchHours(open: '14:00', close: '16:00')
            : const BranchHours(open: '06:00', close: '08:00');
        expect((await branches.setHours(id, later)).pausedUntil, closes);
        expect((await branches.resume(id)).state, BranchState.offHours);
        await expectLater(
          branches.pause(id),
          refusal(PartnerRefusal.outsideHours, 422),
        );
        lasts(await branches.pause(id, minutes: 15), 15);
        await branches.resume(id);
        await branches.setHours(id, const BranchHours.allDay());

        // Closed by hand: no pause, and none to end
        await run.server.setBranchStatus(id, 'inactive');
        await expectLater(
          branches.pause(id, minutes: 15),
          refusal(PartnerRefusal.branchNotOpen, 409),
        );
        expect((await branches.resume(id)).state, BranchState.closedByHand);
        await run.server.setBranchStatus(id, 'active');

        // One of the two, and only the lengths there are
        for (final Json body in const <Json>[
          <String, Object?>{},
          <String, Object?>{'minutes': 45},
          <String, Object?>{'minutes': 15, 'until_close': true},
        ]) {
          expect(
            (await phone.raw(
              'POST',
              'owner/branches/$id/pause',
              data: body,
            )).status,
            422,
          );
        }
        // The branch next door is not this manager's
        final String other = 'owner/branches/${store.branches.last}/pause';
        for (final String method in const <String>['POST', 'DELETE']) {
          final ({int status, Json body}) r = await phone.raw(
            method,
            other,
            data: method == 'POST' ? <String, Object?>{'minutes': 15} : null,
          );
          expect(r.status, 404);
          expect(jsonOf(r.body['data'])!['reason'], 'not_found');
        }
        await branches.read();
        expect(branches.find(id)!.state, BranchState.open);
      },

  '"Bugun": of the store and of a branch, kept for a minute':
      (CheckRun run) async {
        final CheckStore store = await run.server.store(branches: 2);
        final CheckPhone phone = await run.manager(store);
        final CheckPhone owner = await run.phone(name: 'Phone of Vali');
        await owner.signIn(
          await run.server.person(store, 'Vali', role: 'owner'),
        );
        final TodaySummary none = await owner.data.today.load();
        expect(none.branchId, isNull);
        expect(none.isEmpty, isTrue);
        expect(none.byStatus, isEmpty);
        expect(
          <String>[none.revenue, none.averageCheck],
          <String>['0.00', '0.00'],
        );
        expect(none.answerTime, isNull);

        final OrdersRepository orders = phone.data.orders;
        final String sold = await run.server.order(store, type: 'pickup');
        final String taken = await run.server.order(store, type: 'pickup');
        final String gone = await run.server.order(store, type: 'pickup');
        await run.server.order(store, type: 'pickup');
        await run.server.order(
          store,
          type: 'pickup',
          branch: store.branches.last,
        );
        await phone.data.refresh();
        await orders.accept(sold).result;
        for (final OrderStatus s in const <OrderStatus>[
          OrderStatus.preparing,
          OrderStatus.ready,
          OrderStatus.delivered,
        ]) {
          await orders.setStatus(sold, s);
        }
        await orders.accept(taken).result;
        await run.server.cancelled(gone);

        // A person of one branch gets that one, asked for or not
        final TodaySummary mine = await phone.data.today.load();
        expect(mine.branchId, store.branch);
        expect(mine.day, none.day);
        expect(
          <int>[
            mine.ordersCount,
            mine.deliveredCount,
            mine.canceledCount,
            mine.refundedCount,
            mine.activeCount,
          ],
          <int>[4, 1, 1, 0, 2],
        );
        expect(
          <String>[mine.revenue, mine.averageCheck],
          <String>['100000.00', '100000.00'],
        );
        expect(
          mine.byStatus.map((TodayStatus s) => '${s.code} ${s.count}'),
          <String>['new 1', 'accepted 1', 'delivered 1', 'canceled 1'],
        );
        // The cancelled order's alarm needed no answer any more
        expect(mine.answeredAlarms, 2);
        expect(mine.missedAlarms, 0);
        expect(mine.answerTime!.inSeconds, inInclusiveRange(0, 60));
        expect(
          (await phone.data.today.load(branchId: store.branch)).computedAt,
          mine.computedAt,
        );
        await expectLater(
          phone.data.today.load(branchId: store.branches.last),
          refusal(PartnerRefusal.notFound, 404),
        );

        final TodaySummary second = await owner.data.today.load(
          branchId: store.branches.last,
        );
        expect(second.branchId, store.branches.last);
        expect(second.ordersCount, 1);
        // The store's own figures are still those of the first look
        final TodaySummary kept = await owner.data.today.load();
        expect(kept.computedAt, none.computedAt);
        expect(kept.isEmpty, isTrue);
      },

  // Neither server has a till here: a yesterday with sales is the backend's own test, held to the same fixtures
  '"Kechagi kun" of a store that sold nothing yesterday, and who may ask':
      (CheckRun run) async {
        final CheckStore store = await run.server.store(branches: 2);
        final CheckStore theirs = await run.server.store();
        final CheckPhone owner = await run.phone(name: 'Phone of Vali');
        await owner.signIn(
          await run.server.person(store, 'Vali', role: 'owner'),
        );
        final CheckPhone ali = await run.manager(store);
        for (final DayStory s in <DayStory>[
          await owner.data.today.yesterday(),
          await owner.data.today.yesterday(branchId: store.branches.last),
          await ali.data.today.yesterday(),
        ]) {
          expect(s.state, DayStoryState.noSales);
          expect(
            s.date,
            // A business day begins at 05:00 in the store (UTC+5): its date is the UTC one
            run.server
                .now()
                .toUtc()
                .subtract(const Duration(days: 1))
                .toIso8601String()
                .substring(0, 10),
          );
        }
        await expectLater(
          ali.data.today.yesterday(branchId: store.branches.last),
          failure(ApiFailure.refused, 403),
        );
        await expectLater(
          owner.data.today.yesterday(branchId: theirs.branch),
          failure(ApiFailure.refused, 404),
        );
      },

  "SMS of the alarm: on and off, a number, its code, away again": (CheckRun run) async {
    final CheckStore store = await run.server.store(branches: 2);
    final int id = store.branch;
    final CheckPerson vali = await run.server.person(
      store,
      'Vali',
      role: 'owner',
    );
    final CheckPhone owner = await run.phone(name: 'Phone of Vali');
    await owner.signIn(vali);
    final CheckPhone manager = await run.manager(store);
    final SmsSettingsRepository sms = owner.data.smsSettings;
    final SmsSettings first = await sms.load(id);
    expect(first.branchId, id);
    expect(first.enabled, isTrue);
    expect(first.phones, isEmpty);
    expect(first.maxPhones, 2);
    expect((await sms.setEnabled(id, value: false)).enabled, isFalse);
    expect((await sms.load(id)).enabled, isFalse);
    expect((await sms.load(store.branches.last)).enabled, isTrue);
    expect((await sms.setEnabled(id, value: true)).enabled, isTrue);

    Future<SmsCode> send(String phone) async {
      await run.server.passCodeMinute(phone, by: vali);
      return sms.sendCode(id, phone);
    }

    // The number of a colleague: the code opens nothing but this
    final CheckPerson nodira = await run.server.person(
      store,
      'Nodira',
      branch: id,
    );
    final SmsCode sent = await send(nodira.phone);
    expect(sent.phone, endsWith(nodira.phone.substring(11)));
    expect(sent.phone, contains('*****'));
    expect(sent.expiresIn, const Duration(minutes: 5));
    expect(sent.resendIn, const Duration(minutes: 1));
    await expectLater(
      sms.sendCode(id, '+998930000001'),
      throwsA(
        isA<PartnerException>()
            .having(
              (PartnerException e) => e.failure,
              'failure',
              ApiFailure.rateLimited,
            )
            .having(
              (PartnerException e) => e.retryAfter?.inSeconds,
              'retryAfter',
              inInclusiveRange(1, 60),
            ),
      ),
    );
    final String code = await run.server.smsCode(nodira.phone);
    final String wrong = code == '000000' ? '000001' : '000000';
    final CheckPhone thief = await run.phone(name: 'Phone of nobody');
    await expectLater(
      thief.data.session.verify(phone: nodira.phone, code: code),
      failure(ApiFailure.refused, 422),
    );
    expect((await sms.load(id)).phones, isEmpty);
    await expectLater(
      sms.confirm(id, nodira.phone, wrong),
      refusal(PartnerRefusal.codeInvalid, 422),
    );
    final SmsSettings one = await sms.confirm(id, nodira.phone, code);
    expect(one.phones.single.n, 1);
    expect(one.phones.single.phone, sent.phone);
    expect(one.phones.single.verifiedAt, isNotNull);
    expect(one.gained(nodira.phone, since: first), isTrue);
    // The answer was lost and the app asks again: the same, whatever the code
    expect((await sms.confirm(id, nodira.phone, wrong)).phones, hasLength(1));
    await expectLater(
      send(nodira.phone),
      refusal(PartnerRefusal.phoneExists, 409),
    );

    const String second = '+998930000002';
    const String third = '+998930000003';
    await send(second);
    final String secondCode = await run.server.smsCode(second);
    await send(third);
    final String thirdCode = await run.server.smsCode(third);
    expect(
      (await sms.confirm(
        id,
        second,
        secondCode,
      )).phones.map((SmsPhone p) => p.n),
      <int>[1, 2],
    );
    // Full: a third one does not fit; one that is there is said to be there
    await expectLater(
      send('+998930000004'),
      refusal(PartnerRefusal.phoneLimit, 409),
    );
    await expectLater(send(second), refusal(PartnerRefusal.phoneExists, 409));
    await expectLater(
      sms.confirm(id, third, thirdCode),
      refusal(PartnerRefusal.phoneLimit, 409),
    );
    // The first goes: the second keeps its place, and the code was not spent
    final SmsSettings left = await sms.remove(id, one.phones.single);
    expect(left.phones.single.n, 2);
    expect((await sms.remove(id, one.phones.single)).phones, hasLength(1));
    final SmsSettings full = await sms.confirm(id, third, thirdCode);
    expect(full.phones.map((SmsPhone p) => p.n), <int>[1, 2]);
    expect(full.phones.first.phone, endsWith('03'));
    expect(
      (await owner.raw(
        'DELETE',
        'partner/alert-settings/sms-phones/7?branch_id=$id',
      )).status,
      200,
    );
    expect((await sms.load(id)).phones, hasLength(2));

    // A manager reads, and changes nothing; the other branch is not theirs
    final SmsSettingsRepository read = manager.data.smsSettings;
    expect((await read.load(id)).phones, hasLength(2));
    await expectLater(
      read.setEnabled(id, value: false),
      failure(ApiFailure.refused, 403),
    );
    await expectLater(
      read.sendCode(id, '+998930000005'),
      failure(ApiFailure.refused, 403),
    );
    await expectLater(
      read.load(store.branches.last),
      refusal(PartnerRefusal.notFound, 404),
    );
    expect(
      (await owner.raw(
        'POST',
        'partner/alert-settings/sms-phones',
        data: <String, Object?>{'branch_id': id, 'phone': '901234567'},
      )).status,
      anyOf(422, 429),
    );
  },

  'the codes to extra numbers: five tries, ten a day for the store':
      (CheckRun run) async {
        final CheckStore store = await run.server.store();
        final int id = store.branch;
        final CheckPerson vali = await run.server.person(
          store,
          'Vali',
          role: 'owner',
        );
        final CheckPhone owner = await run.phone(name: 'Phone of Vali');
        await owner.signIn(vali);
        final SmsSettingsRepository sms = owner.data.smsSettings;
        Future<void> send(int n) async {
          final String phone = '+9989311111${'$n'.padLeft(2, '0')}';
          await run.server.passCodeMinute(phone, by: vali);
          await sms.sendCode(id, phone);
        }

        // Nothing was sent to it
        await expectLater(
          sms.confirm(id, '+998931111100', '000000'),
          refusal(PartnerRefusal.codeExpired, 422),
        );
        await send(1);
        final String code = await run.server.smsCode('+998931111101');
        final String wrong = code == '000000' ? '000001' : '000000';
        for (int i = 1; i <= 5; i++) {
          await expectLater(
            sms.confirm(id, '+998931111101', wrong),
            refusal(
              i < 5 ? PartnerRefusal.codeInvalid : PartnerRefusal.codeExpired,
              422,
            ),
          );
        }
        await expectLater(
          sms.confirm(id, '+998931111101', code),
          refusal(PartnerRefusal.codeExpired, 422),
        );
        for (int n = 2; n <= 10; n++) {
          await send(n);
        }
        await expectLater(
          send(11),
          throwsA(
            isA<PartnerException>()
                .having(
                  (PartnerException e) => e.failure,
                  'failure',
                  ApiFailure.rateLimited,
                )
                .having(
                  (PartnerException e) => e.retryAfter?.inHours,
                  'retryAfter',
                  inInclusiveRange(23, 24),
                ),
          ),
        );
        expect((await sms.load(id)).phones, isEmpty);
      },

  'a paper goes from its photo into the stock, once': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    final CheckPerson vali = await run.server.person(
      store,
      'Vali',
      role: 'owner',
    );
    final CheckPhone phone = await run.phone();
    await phone.signIn(vali);
    expect(phone.data.stockPhotos.on, isFalse);
    await run.server.stockPhotosOn(store);
    await phone.data.refresh();
    await _until(() => phone.data.stockPhotos.on);
    final StockDesk desk = phone.data.stockPhotos.desk(store.branch);
    await desk.look();
    expect(desk.step, StockStep.none);

    // A photo too narrow to be read, and the invoice in its place
    await desk.start(PaperAttempt(<Uint8List>[flatJpeg(280, 400)]));
    await desk.look();
    expect(desk.step, StockStep.failed);
    await desk.replacePhoto(1, flatJpeg(600, 800));
    await desk.look();
    expect(desk.step, StockStep.check);
    expect(desk.current!.lines, hasLength(7));
    expect(desk.current!.paper.number, '418');
    expect(
      await desk.picture(1),
      predicate((Uint8List? b) => b!.first == 0xFF && b[1] == 0xD8),
    );
    final List<StockTarget> known = await desk.ingredients();
    expect(known, hasLength(6));
    expect(desk.tally.open, 0);

    // The server has written it, the answer is lost
    phone.line.loses = '/apply';
    await desk.apply();
    expect(desk.done?.lines, 7);
    expect(desk.done?.total, isNotNull);
    ReceiptPage page = await phone.data.stockPhotos.receipts(store.branch);
    expect(page.receipts.single.lines, hasLength(7));
    desk.told();

    // The same paper again: said from the start, and thrown away
    await desk.start(PaperAttempt(<Uint8List>[flatJpeg(600, 808)]));
    await desk.look();
    expect(desk.current!.sameAs?.uuid, page.receipts.single.uuid);
    await desk.discard();
    expect(desk.step, StockStep.none);

    // The list from the market: nobody wrote how much of the greens there is
    await desk.start(PaperAttempt(<Uint8List>[flatJpeg(800, 600)]));
    await desk.look();
    expect(desk.tally.open, 1);
    final StockRow greens = desk.tally.rows.firstWhere(
      (StockRow r) => r.open.isNotEmpty,
    );
    desk.edit(greens.line, const LineEdit(quantity: Typed('3')));
    expect(desk.tally.open, 0);
    await desk.apply();
    // Nothing of it is far from its price
    expect(desk.trouble, isNull);
    expect(desk.done?.lines, 5);
    page = await phone.data.stockPhotos.receipts(store.branch);
    expect(page.receipts, hasLength(2));
  },

  'the answer to the photos is lost: the same import, and another one once it '
      'was thrown away': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    final CheckPerson vali = await run.server.person(
      store,
      'Vali',
      role: 'owner',
    );
    await run.server.stockPhotosOn(store);
    final CheckPhone phone = await run.phone();
    await phone.signIn(vali);
    final CheckPhone other = await run.phone();
    await other.signIn(vali);
    final StockDesk desk = phone.data.stockPhotos.desk(store.branch);
    final StockDesk there = other.data.stockPhotos.desk(store.branch);
    final PaperAttempt paper = PaperAttempt(<Uint8List>[flatJpeg(600, 800)]);
    phone.line.loses = '/stock/imports';
    await expectLater(
      desk.start(paper, anyway: true),
      throwsA(isA<PartnerException>()),
    );
    await there.look();
    final int first = there.current!.id;
    expect(paper.isIn(there.current!), isTrue);
    expect(await desk.start(paper), isNull);
    expect(desk.current!.id, first);

    // The server answers a key it knows with what it said then
    await there.discard();
    expect(await desk.start(paper), isNull);
    expect(desk.current!.id, isNot(first));
    expect(desk.current!.isClosed, isFalse);
    await desk.discard();
  },

  'the store room changed meanwhile, a price is far from the usual one, and '
      'two phones: one receipt': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    final CheckPerson vali = await run.server.person(
      store,
      'Vali',
      role: 'owner',
    );
    await run.server.stockPhotosOn(store);
    await run.server.ingredient(store, 'Tuxum', 'piece');
    final CheckPhone phone = await run.phone();
    await phone.signIn(vali);
    final CheckPhone other = await run.phone();
    await other.signIn(vali);
    final StockDesk desk = phone.data.stockPhotos.desk(store.branch);
    await desk.start(PaperAttempt(<Uint8List>[flatJpeg(600, 800)]));
    await desk.look();
    final StockDesk there = other.data.stockPhotos.desk(store.branch);
    await there.look();
    expect(there.current!.id, desk.current!.id);
    final void Function() over = there.watch(page: true);

    // Twenty kilos of eggs at half a kilo each; then the store room counts eggs in kilos
    final StockRow carrots = desk.tally.rows.firstWhere(
      (StockRow r) => r.target.name == 'Sabzi',
    );
    desk.edit(
      carrots.line,
      LineEdit(
        target: (await desk.ingredients()).firstWhere(
          (StockTarget i) => i.name == 'Tuxum',
        ),
        each: const Typed('500'),
      ),
    );
    await run.server.ingredient(store, 'Tuxum', 'kg');
    await desk.apply();
    expect(desk.trouble?.kind, StockTroubleKind.otherQuantity);
    await run.server.ingredient(store, 'Guruch (lazer)', 'kg', price: '1750');
    await desk.apply();
    expect(desk.trouble?.kind, StockTroubleKind.jump);
    final String? first = desk.takeFirst();
    final PriceJump? jump = desk.tally.rows
        .firstWhere((StockRow r) => r.line.key == first)
        .jump;
    expect((jump?.before, jump?.now), ('1750.0000', '18000.0000'));
    await desk.apply();
    expect(desk.done?.lines, 7);

    // The other phone still has the list: nothing is sent; and what it would have sent makes no second receipt
    final StockImport old = there.current!;
    final Map<String, Object?> body = applyBody(old, there.tally);
    await there.apply();
    expect((there.step, there.differs), (StockStep.closed, false));
    over();
    final ({StockResult result, bool already}) again = await other.data.api
        .applyStockImport(old.id, body, 'another-phone-1');
    expect(again.already, isTrue);
    expect(
      (await other.data.stockPhotos.receipts(store.branch)).receipts,
      hasLength(1),
    );
  },

  'somebody who sees no costs takes goods in without a word about '
      'money': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    await run.server.person(store, 'Vali', role: 'owner');
    await run.server.stockPhotosOn(store);
    await run.server.ingredient(store, 'Guruch (lazer)', 'kg', price: '1750');
    final CheckPhone phone = await run.manager(store);
    final StockDesk desk = phone.data.stockPhotos.desk(store.branch);
    Future<void> paper(int width, int height) async {
      await desk.start(PaperAttempt(<Uint8List>[flatJpeg(width, height)]));
      await desk.look();
      expect(desk.step, StockStep.check);
      expect(desk.current!.seesMoney, isFalse);
      expect(
        desk.current!.lines.map((StockLine l) => l.lastPrice).nonNulls,
        isEmpty,
      );
    }

    // Far from the owner's price: that is not said to somebody who may not know it
    await paper(600, 800);
    // Nor is the size of the sack guessed from it
    final StockRow flour = desk.tally.rows.firstWhere(
      (StockRow r) => r.open.isNotEmpty,
    );
    expect(flour.target.name, 'Un (oliy nav)');
    desk.edit(flour.line, const LineEdit(each: Typed('50')));
    await desk.apply();
    expect(desk.trouble, isNull);
    expect(desk.done?.lines, 7);
    final StockReceipt first = (await phone.data.stockPhotos.receipts(
      store.branch,
    )).receipts.single;
    expect(first.total, isNull);

    // Far from what they typed themselves: said, without the prices
    await paper(800, 600);
    StockRow row(String name) =>
        desk.tally.rows.firstWhere((StockRow r) => r.target.name == name);
    desk
      ..edit(row("Ko'kat").line, const LineEdit(quantity: Typed('3')))
      ..edit(row('Sabzi').line, const LineEdit(amount: Typed('500000')));
    await desk.apply();
    expect(desk.trouble?.kind, StockTroubleKind.jump);
    final PriceJump? jump = row('Sabzi').jump;
    expect((jump != null, jump?.before, jump?.now), (true, null, null));
    await desk.apply();
    expect(desk.done?.lines, 5);
  },

  'the feature is switched off, then the right taken away, while a paper is '
      'checked': (CheckRun run) async {
    final CheckStore store = await run.server.store();
    await run.server.person(store, 'Vali', role: 'owner');
    await run.server.stockPhotosOn(store);
    final CheckPhone phone = await run.manager(store);
    final StockPhotoRepository stock = phone.data.stockPhotos;
    final StockDesk desk = stock.desk(store.branch);
    await desk.start(PaperAttempt(<Uint8List>[flatJpeg(800, 600)]));
    await desk.look();
    desk.edit(
      desk.tally.rows.firstWhere((StockRow r) => r.open.isNotEmpty).line,
      const LineEdit(quantity: Typed('3')),
    );
    expect(desk.tally.open, 0);

    await run.server.stockPhotosOn(store, on: false);
    await desk.apply();
    expect(desk.trouble?.error?.reasonCode, 'stock_photo_off');
    expect(stock.on, isFalse);
    await run.server.stockPhotosOn(store);
    await phone.data.refresh();
    await _until(() => stock.on);

    await run.server.managersMayNot(store, 'stock.manage');
    await desk.apply();
    expect(desk.trouble?.error?.isForbidden, isTrue);
    await _until(() => !stock.on);
    expect(phone.data.session.stage, SessionStage.ready);
  },

  'the server tells how to connect and how often to read':
      (CheckRun run) async {
        final CheckPhone phone = await run.manager(await run.server.store());
        final RealtimeConfig config = RealtimeConfig.fromJson(
          jsonOf((await phone.raw('GET', 'realtime')).body['data'])!,
        );
        final ({Duration live, Duration poll}) every = partnerIntervals(
          config,
        )!;
        expect(every.live, greaterThanOrEqualTo(every.poll));
        expect(every.poll, lessThanOrEqualTo(const Duration(seconds: 30)));
      },
};

/// The session ends a moment after the read that found it out.
Future<void> _until(bool Function() done) async {
  for (int i = 0; i < 500 && !done(); i++) {
    await Future<void>.delayed(const Duration(milliseconds: 5));
  }
  expect(done(), isTrue);
}
