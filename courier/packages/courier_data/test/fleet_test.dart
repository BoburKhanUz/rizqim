import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:fake_async/fake_async.dart';
import 'package:test/test.dart';

import 'support/world.dart';

/// Stage 2 of docs/PHASE8_COURIERS_PLAN.md: the same data layer for RIZQIM's own courier, a person without a store
/// (docs/FLEET_API.md). The fake answers in the shapes of packages/api-spec/fixtures/fleet.
const int rizqim = 90;

World phone({bool shift = true, bool approved = true, bool timers = false}) {
  final World w = World(timers: timers)..withLive = true;
  w.server.addFleetCourier(id: rizqim, approved: approved);
  if (shift) w.openShift(rizqim);
  return w;
}

FakeDelivery offer(
  World w, {
  String store = 'Rizqim Burger',
  String state = 'offered',
  String confirmation = 'none',
}) => w.server.addDelivery(
  courierId: rizqim,
  state: state,
  storeName: store,
  earning: '12800.00',
  confirmation: confirmation,
);

void main() {
  group('the fixtures', () {
    final CourierFixtures fixtures = CourierFixtures();

    test('me: no store, no tracking, no cash', () {
      final CourierMe me = CourierMe.fromJson(fixtures.data('fleet.me'));
      expect(me.courier.isFleet, isTrue);
      expect(me.courier.awaitsApproval, isFalse);
      expect(me.courier.store.id, 0);
      expect(me.courier.branch, isNull);
      expect(<Object?>[me.ingest, me.gps, me.cash], everyElement(isNull));
      expect(me.settings.offerTimeoutS, 40);
      expect(
        CourierMe.fromJson(fixtures.data('fleet.me.new'))
            .courier
            .awaitsApproval,
        isTrue,
      );
      final CourierMe own = CourierMe.fromJson(fixtures.data('courier.me'));
      expect(own.courier.isFleet, isFalse);
      expect(own.courier.awaitsApproval, isFalse);
    });

    test('a delivery names its store; a store\'s own courier\'s does not', () {
      final Delivery d = Delivery.fromJson(fixtures.data('fleet.delivery'));
      expect(d.storeName, 'Rizqim Burger');
      expect(d.earning, '12800.00');
      expect(d.payment.collectsCash, isFalse);
      expect(
        Delivery.fromJson(fixtures.data('courier.delivery')).storeName,
        isNull,
      );
    });

    test('the new refusals are known', () {
      for (final String name in <String>[
        'fleet.deliveries.403.fleet_not_approved',
        'fleet.shift_start.409.store_shift_open',
        'fleet.courier_shift_start.409.fleet_shift_open',
      ]) {
        final String code = name.split('.').last;
        expect(fixtures.data(name)['reason'], code);
        expect(RefusalReason.parse(code).code, code);
      }
    });
  });

  test(
    'every request goes to /fleet/courier, a store\'s to /courier',
    () async {
      final World w = phone(shift: false);
      await w.start(rizqim);
      await w.store.startShift(notificationsEnabled: true);
      final FakeDelivery d = offer(w);
      await w.store.refresh();
      await w.store.accept(d.uuid);
      await w.store.pickedUp(d.uuid);
      await w.idle();
      await w.store.loadHistory();
      await w.store.loadEarnings();
      await w.store.fetchDelivery(d.uuid);
      expect(w.server.violations, isEmpty);
      expect(
        <String>{
          for (final RequestOptions o in w.server.requests)
            o.uri.path.replaceAll(d.uuid, 'x'),
        },
        <String>{
          '/api/v1/fleet/courier/me',
          '/api/v1/fleet/courier/deliveries',
          '/api/v1/fleet/courier/shift/start',
          '/api/v1/fleet/courier/deliveries/x/accept',
          '/api/v1/fleet/courier/deliveries/x',
          '/api/v1/fleet/courier/sync',
          '/api/v1/fleet/courier/earnings',
        },
      );

      await w.signOut();
      w.server.requests.clear();
      await w.signIn();
      expect(
        w.server.requests.map((RequestOptions o) => o.uri.path),
        everyElement(startsWith('/api/v1/courier/')),
      );
      await w.close();
    },
  );

  test('no live channel is asked for, also after a restart and in front '
      'again', () async {
    final World w = phone();
    await w.start(rizqim);
    expect(w.live.courierId, isNull);
    w.store
      ..setForeground(false)
      ..setForeground(true);
    expect(w.live.courierId, isNull);
    await w.restart();
    expect(w.store.owner!.isFleet, isTrue);
    expect(w.live.courierId, isNull);
    expect(w.store.session, CourierSession.active);
    // A store's own courier has it as before
    await w.signOut();
    await w.signIn();
    expect(w.live.courierId, sardor);
    await w.close();
  });

  test('on shift with the app open the list is asked for every 15 s with its '
      'ETag, and an offer is there with its time left', () {
    fakeAsync((FakeAsync async) {
      final World w = phone(timers: true);
      unawaited(() async {
        await w.boot();
        await w.signIn(rizqim);
      }());
      async.elapse(Duration.zero);
      w.server.requests.clear();
      void pass(int seconds) {
        for (var i = 0; i < seconds; i++) {
          w.pass(const Duration(seconds: 1));
          async.elapse(const Duration(seconds: 1));
        }
      }

      pass(60);
      final List<RequestOptions> lists = w.requests('/courier/deliveries');
      expect(lists, hasLength(4));
      expect(
        lists.where((RequestOptions o) => o.headers['If-None-Match'] != null),
        isNotEmpty,
      );
      expect(w.server.notModified, greaterThan(0));

      final FakeDelivery d = offer(w);
      pass(15);
      expect(w.store.offers.single.uuid, d.uuid);
      expect(
        w.store.offers.single.offerExpiresAt!
            .difference(w.store.now())
            .inSeconds,
        inInclusiveRange(24, 40),
      );
      pass(40);
      expect(w.store.offers, isEmpty);
      unawaited(w.close());
      async.flushMicrotasks();
    });
  });

  test('offline work of two stores leaves in one batch', () async {
    final World w = phone();
    await w.start(rizqim);
    final FakeDelivery a = offer(w, state: 'at_customer');
    final FakeDelivery b = offer(w, store: 'Somsa uyi', state: 'accepted');
    await w.store.refresh();
    expect(
      w.store.deliveries.map((Delivery d) => d.storeName),
      unorderedEquals(<String>['Rizqim Burger', 'Somsa uyi']),
    );
    w.server.offline = true;
    await w.store.delivered(a.uuid, cashCollected: false);
    await w.store.pickedUp(b.uuid);
    await w.idle();
    expect(w.store.pendingActions, hasLength(2));
    w.server.offline = false;
    await w.store.syncNow();
    await w.idle();
    expect(w.batches.last['ops'], hasLength(2));
    expect(w.store.issues, isEmpty);
    expect(w.store.delivery(a.uuid), isNull);
    expect(w.store.delivery(b.uuid)!.state, DeliveryState.pickedUp);
    expect(w.store.delivery(b.uuid)!.storeName, 'Somsa uyi');
    await w.close();
  });

  test('two accounts on one phone: neither sees nor sends what is the '
      'other\'s', () async {
    final World w = phone();
    // The person is Sardor of the store as well
    await w.start(rizqim);
    final FakeDelivery d = offer(w, state: 'at_customer');
    await w.store.refresh();
    w.server.offline = true;
    await w.store.delivered(d.uuid, cashCollected: false);
    await w.idle();
    await w.signOut();
    w.server.offline = false;

    await w.signIn();
    expect(w.store.deliveries, isEmpty);
    expect(w.store.pendingActions, isEmpty);
    expect(w.store.othersWaiting, 1);
    await w.store.syncNow();
    expect(w.server.appliedBy(rizqim), isEmpty);
    expect(
      (await w.disk.docKeys()).where((String k) => k.startsWith('snapshot_')),
      <String>['snapshot_7_$sardor'],
    );

    await w.signOut();
    await w.signIn(rizqim);
    await w.store.syncNow();
    await w.idle();
    expect(w.server.appliedBy(rizqim), hasLength(1));
    expect(w.server.appliedBy(sardor), isEmpty);
    expect(w.store.pendingActions, isEmpty);
    await w.close();
  });

  test('a kept token of another account than the phone\'s copy ends the '
      'session', () async {
    final World w = phone();
    await w.start();
    // The app died between the two halves of a sign-in
    await w.client.auth.signInUser(
      w.server.session(rizqim, deviceUuid: w.device),
    );
    await w.restart();
    expect(w.store.session, CourierSession.expired);
    await w.close();
  });

  group('not approved yet', () {
    test('signed in, told so; approved, a refresh lets them work', () async {
      final World w = phone(shift: false, approved: false);
      await w.start(rizqim);
      expect(w.store.session, CourierSession.active);
      expect(w.store.awaitsApproval, isTrue);
      expect(w.store.refreshError!.reason, RefusalReason.fleetNotApproved);
      expect(
        w.store.refreshError!.message,
        "Arizangiz ko'rib chiqilmoqda. Tasdiqlangach xabar beramiz.",
      );
      w.server.couriers[rizqim]!.approved = true;
      await w.store.refresh();
      expect(w.store.awaitsApproval, isFalse);
      expect(w.store.refreshError, isNull);
      await w.store.startShift(notificationsEnabled: true);
      expect(w.store.onShift, isTrue);
      await w.close();
    });
  });

  group('one person, one shift', () {
    test('the shift at the store is open', () async {
      final World w = phone(shift: false);
      w.server.couriers[rizqim]!.otherAccount = sardor;
      await w.start(rizqim);
      await expectLater(
        w.store.startShift(),
        refusal(RefusalReason.storeShiftOpen),
      );
      await w.close();
    });

    test('and the other way round', () async {
      final World w = phone();
      w.server.couriers[sardor]!
        ..shift = null
        ..otherAccount = rizqim;
      await w.start();
      await expectLater(
        w.store.startShift(),
        refusal(RefusalReason.fleetShiftOpen),
      );
      await w.close();
    });
  });

  test('426 names the courier without a store: what waits still goes '
      'out', () async {
    final World w = phone();
    await w.start(rizqim);
    final FakeDelivery d = offer(w, state: 'accepted');
    await w.store.refresh();
    w.server.offline = true;
    await w.store.pickedUp(d.uuid);
    w.server.offline = false;
    w.server.couriers[rizqim]!.outdated = true;
    await w.restart();
    await w.store.refresh();
    await w.store.syncNow();
    expect(w.store.outdated, isNotNull);
    expect(w.server.appliedBy(rizqim), hasLength(1));
    await w.close();
  });

  test('earnings: a trip that ended at the door is paid too, and is no '
      'delivery', () async {
    final World w = phone();
    await w.start(rizqim);
    final FakeDelivery a = offer(w, state: 'at_customer');
    final FakeDelivery b = offer(w, store: 'Somsa uyi', state: 'at_customer');
    final FakeDelivery c = offer(w, state: 'accepted');
    await w.store.refresh();
    expect(w.store.delivery(a.uuid)!.earning, '12800.00');
    await w.store.delivered(a.uuid, cashCollected: false);
    await w.idle();
    expect(w.store.earnedWith(a.uuid), '12800.00');
    w.pass(const Duration(seconds: 601));
    await w.store.failed(b.uuid, reason: 'absent');
    await w.idle();
    w.server
      ..cancel(b.uuid)
      ..foodBack(b.uuid)
      // Cancelled before the pickup: there was no way to pay for
      ..cancel(c.uuid);
    final Earnings e = (await w.store.loadEarnings())!;
    expect(
      <Object?>[e.total, e.deliveries, e.cashCollected],
      <Object?>['25600.00', 1, '0.00'],
    );
    final ShiftEarnings s = (await w.store.loadShiftEarnings())!;
    expect(<Object?>[s.total, s.deliveries], <Object?>['25600.00', 1]);
    // What RIZQIM has transferred of it; a server that does not say leaves it out
    expect((e.paid, e.unpaid), ('0.00', '25600.00'));
    w.server.couriers[rizqim]!.paid = '12800.00';
    final Earnings after = (await w.store.loadEarnings())!;
    expect((after.paid, after.unpaid), ('12800.00', '12800.00'));
    w.server.couriers[rizqim]!.paid = null;
    final Earnings before = (await w.store.loadEarnings())!;
    expect((before.paid, before.unpaid), (null, null));
    await w.close();
  });

  group('"Oldim" of an order that has gone back to its store', () {
    const String said = "Bu buyurtma endi sizda emas. Ovqatni olmang.";

    test('refused: the server\'s sentence is kept, the order leaves '
        'the list', () async {
      final World w = phone();
      await w.start(rizqim);
      final FakeDelivery d = offer(w, state: 'accepted');
      await w.store.refresh();
      w.server.release(d.uuid);
      await w.store.pickedUp(d.uuid);
      await w.idle();
      expect(w.store.delivery(d.uuid), isNull);
      final QueuedAction issue = w.store.issues.single;
      expect(issue.outcome!.reason, SyncRejectReason.notAssigned);
      expect(issue.outcome!.data!['message'], said);
      await w.close();
    });

    test('refused long after it was pressed without a connection, the app '
        'started anew in between', () async {
      final World w = phone();
      await w.start(rizqim);
      final FakeDelivery d = offer(w, state: 'accepted');
      await w.store.refresh();
      w.server.offline = true;
      w.server.release(d.uuid);
      w.pass(const Duration(minutes: 1));
      await w.store.pickedUp(d.uuid);
      w.pass(const Duration(hours: 5));
      await w.restart();
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.pickedUp);
      w.server.offline = false;
      await w.store.refresh();
      await w.store.syncNow();
      await w.idle();
      expect(w.store.delivery(d.uuid), isNull);
      expect(
        w.store.issues.single.outcome!.data!['message'],
        "Bu buyurtma endi sizda emas. Ovqat qo'lingizda bo'lsa, restoranga qo'ng'iroq qiling.",
      );
      await w.store.refresh();
      expect(w.store.deliveries, isEmpty);
      await w.close();
    });

    test('applied: pressed before it fell, the order is theirs again, also '
        'when the list was read without it', () async {
      final World w = phone();
      await w.start(rizqim);
      final FakeDelivery d = offer(w, state: 'accepted');
      await w.store.refresh();
      w.server.offline = true;
      await w.store.pickedUp(d.uuid);
      w.pass(const Duration(minutes: 3));
      w.server.release(d.uuid);
      w.pass(const Duration(minutes: 3));
      w.server
        ..offline = false
        ..lockDelivery(d.uuid);
      // The list comes first and does not name it
      await w.store.refresh();
      expect(w.store.delivery(d.uuid)!.hasPersonalData, isFalse);
      await w.store.syncNow();
      await w.idle();
      w.pass(const Duration(minutes: 1));
      await w.store.syncNow();
      await w.idle();
      expect(w.server.appliedBy(rizqim).single.status, 'applied');
      final Delivery again = w.store.delivery(d.uuid)!;
      expect(again.state, DeliveryState.pickedUp);
      expect(again.hasPersonalData, isTrue);
      expect(w.store.issues, isEmpty);
      await w.store.refresh();
      expect(w.store.deliveries.single.uuid, d.uuid);
      await w.store.delivered(d.uuid, cashCollected: false);
      await w.idle();
      expect(d.state, 'delivered');
      await w.close();
    });
  });

  group('blocked by RIZQIM', () {
    test('with food in hand: that delivery is finished, then the session '
        'ends', () async {
      final World w = phone();
      await w.start(rizqim);
      final FakeDelivery a = offer(w, state: 'picked_up');
      offer(w, store: 'Somsa uyi');
      await w.store.refresh();
      expect(w.store.me!.courier.isBlocked, isFalse);
      w.server.block(rizqim);
      await w.store.refresh();
      expect(w.store.session, CourierSession.active);
      expect(w.store.me!.courier.isBlocked, isTrue);
      expect(w.store.awaitsApproval, isFalse);
      expect(w.store.deliveries.single.uuid, a.uuid);
      await w.store.arrived(a.uuid);
      await w.store.delivered(a.uuid, cashCollected: false);
      await w.idle();
      expect(a.state, 'delivered');
      await w.store.refresh();
      expect(w.store.session, CourierSession.expired);
      await w.close();
    });

    test('"Oldim" pressed without a connection before the block: heard for an '
        'hour, and the food is brought', () async {
      final World w = phone();
      await w.start(rizqim);
      final FakeDelivery d = offer(w, state: 'accepted');
      await w.store.refresh();
      // One that fell a moment before, and is over
      final FakeDelivery before = offer(w, state: 'accepted');
      w.server.release(before.uuid);
      w.pass(const Duration(minutes: 1));
      d.times['accepted_at'] = isoUtc(w.server.now);
      w.server.offline = true;
      await w.store.pickedUp(d.uuid);
      w.pass(const Duration(minutes: 3));
      w.server.block(rizqim);
      expect(d.state, 'released');
      w.pass(const Duration(minutes: 50));
      w.server
        ..offline = false
        ..lockDelivery(d.uuid);
      await w.store.refresh();
      await w.idle();
      expect(w.store.me!.courier.isBlocked, isTrue);
      expect(w.store.signOutCheck.lost, isTrue);
      expect(w.store.signOutCheck.refused, isTrue);
      w.pass(const Duration(minutes: 1));
      await w.store.syncNow();
      await w.idle();
      expect(d.state, 'picked_up');
      expect(w.store.deliveries.single.uuid, d.uuid);
      await w.store.delivered(d.uuid, cashCollected: false);
      await w.idle();
      expect(d.state, 'delivered');
      await w.store.refresh();
      expect(w.store.session, CourierSession.expired);
      await w.close();
    });

    test('the shift ended by hand within the hour: the session ends with it, '
        'approved again or not', () async {
      final World w = phone();
      await w.start(rizqim);
      offer(w, state: 'accepted');
      await w.store.refresh();
      w.server.block(rizqim);
      await w.store.refresh();
      expect(w.store.session, CourierSession.active);
      await w.store.endShift();
      w.server.unblock(rizqim);
      await w.store.refresh();
      expect(w.store.session, CourierSession.expired);
      await w.close();
    });

    test('an accepted order and no word of the food: the session ends when the '
        'hour is over', () async {
      final World w = phone();
      await w.start(rizqim);
      offer(w, state: 'accepted');
      await w.store.refresh();
      w.server.block(rizqim);
      w.pass(const Duration(minutes: 59));
      await w.store.refresh();
      expect(w.store.session, CourierSession.active);
      expect(w.store.deliveries, isEmpty);
      w.pass(const Duration(minutes: 2));
      await w.store.refresh();
      expect(w.store.session, CourierSession.expired);
      await w.close();
    });

    test('a token without a session on the phone: what is in hand is not known '
        'before the list is read', () async {
      final World w = phone();
      offer(w, state: 'picked_up');
      await w.boot();
      await w.client.auth.signInUser(
        w.server.session(rizqim, deviceUuid: w.device),
      );
      w.server.block(rizqim);
      final List<bool> known = <bool>[];
      w.store.addListener(() {
        if (w.store.me != null && w.store.deliveries.isEmpty) {
          known.add(w.store.listKnown);
        }
      });
      expect(w.store.listKnown, isFalse);
      await w.store.signIn();
      await w.idle();
      expect(known, isNotEmpty);
      expect(known, everyElement(isFalse));
      expect(w.store.listKnown, isTrue);
      expect(w.store.deliveries, hasLength(1));
      await w.close();
    });

    test('without food: signed out at once', () async {
      final World w = phone();
      await w.start(rizqim);
      offer(w);
      w.server.block(rizqim);
      await w.store.refresh();
      expect(w.store.session, CourierSession.expired);
      await w.close();
    });
  });

  test('the shift ends: what was not picked up goes back, no cash is asked '
      'about', () async {
    final World w = phone();
    await w.start(rizqim);
    final FakeDelivery d = offer(w, state: 'accepted');
    await w.store.refresh();
    expect(w.store.cash, isNull);
    final Shift s = await w.store.endShift();
    expect(s.isOpen, isFalse);
    expect(d.state, 'released');
    await w.close();
  });

  test('RIZQIM\'s couriers switched off, or an old server: refused, nothing '
      'started', () async {
    final World w = phone();
    w.server.fleetOn = false;
    await w.boot();
    await w.client.auth.signInUser(
      w.server.session(rizqim, deviceUuid: w.device),
    );
    await expectLater(w.store.signIn(), refusal(RefusalReason.notFound));
    expect(w.store.session, CourierSession.signedOut);
    await w.close();
  });
}
