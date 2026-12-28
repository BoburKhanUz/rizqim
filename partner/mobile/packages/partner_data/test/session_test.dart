import 'dart:async';

import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart' show MemoryKeyValueStore;
import 'package:test/test.dart';

import 'support/wait.dart';

/// Sees every value the app keeps on the phone.
class _Disk extends MemoryKeyValueStore {
  final List<String> written = <String>[];
  final Map<String, String> now = <String, String>{};

  @override
  Future<void> write(String key, String value) {
    written.add(value);
    now[key] = value;
    return super.write(key, value);
  }

  @override
  Future<void> delete(String key) {
    now.remove(key);
    return super.delete(key);
  }
}

void main() {
  late FakePartnerServer server;
  late _Disk disk;
  late PartnerData data;

  setUp(() {
    server = FakePartnerServer();
    disk = _Disk();
    data = server.data(store: disk);
  });
  tearDown(() => data.dispose());

  Future<void> settle() => settled(server);

  void expectNothingLeft() {
    expect(data.session.stage, SessionStage.signedOut);
    expect(data.session.bootstrap, isNull);
    expect(data.orders.active, isEmpty);
    expect(data.orders.loaded, isFalse);
    expect(data.alarms.open, isEmpty);
    expect(data.alarms.sounding, isEmpty);
    expect(data.client.auth.user, isNull);
  }

  group('sign-in', () {
    test('a code, then the store, its orders and its alarms', () async {
      final FakeOrder order = server.addOrder();
      await data.session.sendCode(server.staff[31]!.phone);
      await data.session.verify(
        phone: server.staff[31]!.phone,
        code: server.code,
      );
      expect(data.session.stage, SessionStage.starting);
      await data.refresh();
      expect(data.session.stage, SessionStage.ready);
      expect(data.session.bootstrap!.storeName, 'Lifecycle Burger');
      expect(data.session.can(PartnerPermission.ordersManage), isTrue);
      expect(data.orders.active.single.uuid, order.uuid);
      expect(data.alarms.sounding.single.orderUuid, order.uuid);
    });

    test('a wrong code signs nobody in', () async {
      await data.session.sendCode(server.staff[31]!.phone);
      await expectLater(
        data.session.verify(phone: server.staff[31]!.phone, code: '222222'),
        throwsA(
          isA<PartnerException>().having(
            (PartnerException e) => e.failure,
            'failure',
            ApiFailure.refused,
          ),
        ),
      );
      expect(data.session.stage, SessionStage.signedOut);
    });

    test('a second code within a minute says how long to wait', () async {
      await data.session.sendCode(server.staff[31]!.phone);
      server.advance(const Duration(seconds: 20));
      await expectLater(
        data.session.sendCode(server.staff[31]!.phone),
        throwsA(
          isA<PartnerException>()
              .having(
                (PartnerException e) => e.failure,
                'failure',
                ApiFailure.rateLimited,
              )
              .having(
                (PartnerException e) => e.retryAfter,
                'retryAfter',
                const Duration(seconds: 40),
              ),
        ),
      );
    });

    test(
      'a cashier is told that the app is not theirs; their phone does not ring',
      () async {
        server.addStaff(id: 40, name: 'Sardor', role: 'cashier', branchId: 12);
        server.addOrder();
        await server.signIn(data, staffId: 40);
        expect(data.session.stage, SessionStage.refused);
        expect(data.session.refusal!.reason, PartnerRefusal.roleNotSupported);
        expect(data.orders.active, isEmpty);
        expect(data.alarms.open, isEmpty);
      },
    );

    test('the app switched off for the store while it is open', () async {
      server.addOrder();
      await server.signIn(data);
      expect(data.alarms.open, hasLength(1));
      server.stores[7]!.appOn = false;
      await data.refresh();
      expect(data.session.stage, SessionStage.refused);
      expect(data.session.refusal!.reason, PartnerRefusal.partnerAppOff);
      expect(data.alarms.open, isEmpty);
      expect(data.orders.active, isEmpty);
      server.stores[7]!.appOn = true;
      await data.refresh();
      expect(data.session.stage, SessionStage.ready);
      expect(data.alarms.open, hasLength(1));
    });
  });

  group('the session goes on', () {
    test('after the access token ran out, for a whole shift', () async {
      await server.signIn(data);
      for (int i = 0; i < 40; i++) {
        server.advance(const Duration(minutes: 14));
        await data.refresh();
        expect(data.session.stage, SessionStage.ready, reason: 'read $i');
        expect(data.session.problem, isNull);
      }
      expect(server.requestsTo('/auth/refresh').length, greaterThan(15));
    });

    test('when the answer of a refresh is lost', () async {
      await server.signIn(data);
      server
        ..expireAccess()
        ..fault('/auth/refresh', kind: FaultKind.lostAnswer);
      await data.refresh();
      expect(data.session.stage, SessionStage.ready);
      expect(data.session.problem!.failure, ApiFailure.network);
      server.advance(const Duration(seconds: 5));
      await data.refresh();
      expect(data.session.stage, SessionStage.ready);
      expect(data.session.problem, isNull);
    });

    test('through an hour without a connection', () async {
      final FakeOrder order = server.addOrder();
      await server.signIn(data);
      server
        ..offline = true
        ..advance(const Duration(hours: 1));
      await data.refresh();
      expect(data.session.stage, SessionStage.ready);
      expect(data.session.problem!.failure, ApiFailure.network);
      expect(data.orders.active.single.uuid, order.uuid);
      server.offline = false;
      await data.refresh();
      expect(data.session.problem, isNull);
    });

    test('through a restart of the app', () async {
      await server.signIn(data);
      final PartnerData again = server.data(store: disk);
      addTearDown(again.dispose);
      await again.start();
      await again.refresh();
      expect(again.session.stage, SessionStage.ready);
      expect(again.session.bootstrap!.userId, 31);
    });

    test('a wrong clock on the phone changes nothing', () async {
      for (final Duration wrong in const <Duration>[
        Duration(hours: 9),
        Duration(days: -400),
      ]) {
        server.phoneAhead = wrong;
        final PartnerData phone = server.data();
        addTearDown(phone.dispose);
        server.addOrder();
        await server.signIn(phone);
        final int refreshes = server.requestsTo('/auth/refresh').length;
        expect(phone.clock.now(), server.now);
        expect(phone.clock.phoneAhead, wrong);
        expect(phone.alarms.sounding, isNotEmpty);
        await phone.refresh();
        await phone.refresh();
        expect(phone.session.stage, SessionStage.ready);
        expect(server.requestsTo('/auth/refresh').length, refreshes);
        // Set right by hand while the app runs
        server.phoneAhead = Duration.zero;
        expect(phone.clock.now(), server.now);
      }
    });
  });

  group('the session ends', () {
    test('by a 401 the refresh cannot help: everything is gone', () async {
      server.addOrder();
      await server.signIn(data);
      expect(data.orders.active, isNotEmpty);
      server.revoke(31);
      await data.refresh();
      await settle();
      expectNothingLeft();
      expect(data.session.ended, SessionEnd.expired);
      expect(disk.now.values.join(), isNot(contains('fake-refresh')));
    });

    test('by the person: gone before the server answers', () async {
      server.addOrder();
      await server.signIn(data);
      final Completer<void> gate = Completer<void>();
      server.fault('/auth/logout', kind: FaultKind.slow, gate: gate);
      final Future<void> out = data.session.signOut();
      await settle();
      expect(data.orders.active, isEmpty);
      expect(data.alarms.open, isEmpty);
      expect(data.session.stage, SessionStage.signedOut);
      gate.complete();
      await out;
      expectNothingLeft();
      expect(data.session.ended, SessionEnd.signOut);
      expect(server.requestsTo('/auth/logout'), hasLength(1));
    });

    test(
      'without a connection the phone forgets the person all the same',
      () async {
        server.addOrder();
        await server.signIn(data);
        server.offline = true;
        await data.session.signOut();
        expectNothingLeft();
        final PartnerData again = server.data(store: disk);
        addTearDown(again.dispose);
        await again.start();
        expect(again.session.stage, SessionStage.signedOut);
      },
    );

    test(
      'closed in the middle of a sign-out it does not come back signed in',
      () async {
        await server.signIn(data);
        server.fault(
          '/auth/logout',
          kind: FaultKind.slow,
          gate: Completer<void>(),
        );
        unawaited(data.session.signOut());
        await settle();
        final PartnerData again = server.data(store: disk);
        addTearDown(again.dispose);
        await again.start();
        await settle();
        expect(again.session.stage, SessionStage.signedOut);
        expect(again.client.auth.user, isNull);
      },
    );

    test('an answer that comes after the sign-out is not let in', () async {
      server.addOrder();
      await server.signIn(data);
      final Completer<void> gate = Completer<void>();
      server
        ..fault('/staff/alerts', kind: FaultKind.stale, gate: gate)
        ..fault('/staff/orders', kind: FaultKind.stale, gate: gate);
      final Future<void> reading = data.refresh();
      await settle();
      await data.session.signOut();
      gate.complete();
      await reading;
      await settle();
      expectNothingLeft();
    });

    test('nothing is asked after it', () async {
      await server.signIn(data);
      await data.session.signOut();
      final int before = server.requests.length;
      await data.refresh();
      await data.onPush(const <Object?, Object?>{
        'type': 'order_alert',
        'event': 'ring',
      });
      await expectLater(
        data.alertSettings.load(),
        throwsA(isA<PartnerException>()),
      );
      expect(server.requests, hasLength(before));
    });
  });

  test('no order, no customer and no name ever reaches the disk', () async {
    final FakeOrder order = server.addOrder();
    await server.signIn(data);
    await data.orders.order(order.uuid);
    await data.orders.accept(order.uuid).result;
    await data.session.signOut();
    final String all = disk.written.join('\n');
    expect(disk.written, isNotEmpty);
    for (final String secret in <String>[
      order.customerName,
      order.customerPhone,
      order.uuid,
      'Amir Temur',
      server.staff[31]!.phone,
      'Lifecycle Burger',
    ]) {
      expect(all, isNot(contains(secret)));
    }
  });

  group('two accounts and two stores on one phone', () {
    setUp(() {
      // Ali manages a second store with the same number
      server
        ..addStore(id: 9, name: 'Osh Markazi')
        ..addBranch(id: 21, storeId: 9)
        ..addStaff(
          id: 51,
          name: 'Ali',
          storeId: 9,
          branchId: 21,
          phone: server.staff[31]!.phone,
        );
    });

    test('the person chooses the account', () async {
      final String phone = server.staff[31]!.phone;
      await data.session.sendCode(phone);
      late AccountSelectionRequiredException choice;
      try {
        await data.session.verify(phone: phone, code: server.code);
        fail('no choice');
      } on AccountSelectionRequiredException catch (e) {
        choice = e;
      }
      expect(choice.accounts.map((PhoneAccount a) => a.userId), <int>[31, 51]);
      await data.session.chooseAccount(choice, userId: 51);
      await data.refresh();
      expect(data.session.bootstrap!.storeId, 9);
    });

    for (final String slow in <String>[
      '/staff/alerts',
      '/bootstrap',
      '/staff/orders',
    ]) {
      test(
        'nothing of the first account is seen by the second, whose first read does not wait for a hanging $slow',
        () async {
          final FakeOrder a = server.addOrder();
          final FakeOrder b = server.addOrder(storeId: 9, branchId: 21);
          await server.signIn(data);
          final Completer<void> gate = Completer<void>();
          server.fault(slow, kind: FaultKind.stale, gate: gate);
          final Future<void> old = data.refresh();
          await settle();
          await data.session.signOut();
          await server.signIn(data, staffId: 51);
          gate.complete();
          await old;
          await settle();
          expect(data.session.bootstrap!.storeId, 9);
          expect(data.orders.active.map((PartnerOrder o) => o.uuid), <String>[
            b.uuid,
          ]);
          expect(data.alarms.open.map((OpenAlert x) => x.orderUuid), <String>[
            b.uuid,
          ]);
          expect(data.orders.find(a.uuid), isNull);
        },
      );
    }

    test('each account gets its own phone number back', () async {
      await server.signIn(data);
      final String first = data.client.auth.user!.deviceUuid;
      await data.session.signOut();
      await server.signIn(data, staffId: 51);
      final String second = data.client.auth.user!.deviceUuid;
      expect(second, isNot(first));
      await data.session.signOut();
      await server.signIn(data);
      expect(data.client.auth.user!.deviceUuid, first);
      expect(server.devices, hasLength(2));
    });

    test('an order of the other store is known as such', () async {
      // One sign-in with the number's code is enough: this phone rings for both of its accounts
      await server.signIn(data, pushToken: 'push-token-1');
      expect(data.session.storeOf(7), isA<OwnStore>());
      expect(
        data.session.storeOf(9),
        isA<LinkedStore>().having(
          (LinkedStore s) => s.name,
          'name',
          'Osh Markazi',
        ),
      );
      expect(data.session.storeOf(1000), isA<OtherStore>());
      await data.session.signOut();
      expect(data.session.storeOf(7), isA<OtherStore>());
    });
  });

  group('phones', () {
    test('the other phone is signed out from here', () async {
      await server.signIn(data);
      final PartnerData other = server.data(deviceName: 'Old phone');
      addTearDown(other.dispose);
      await server.signIn(other);
      final List<PartnerPhone> phones = await data.devices.list();
      expect(phones, hasLength(2));
      final PartnerPhone old = phones.singleWhere(
        (PartnerPhone p) => !p.isThis,
      );
      expect(old.name, 'Old phone');
      await data.devices.remove(old.uuid);
      await other.refresh();
      await settle();
      expect(other.session.stage, SessionStage.signedOut);
      expect(other.session.ended, SessionEnd.expired);
      await data.refresh();
      expect(data.session.stage, SessionStage.ready);
      expect(
        () => data.devices.remove(data.client.auth.user!.deviceUuid),
        throwsStateError,
      );
    });

    test('the push token of this phone', () async {
      await server.signIn(data);
      await data.devices.registerPushToken('push-token-1');
      expect(server.devices.values.single.pushToken, 'push-token-1');
      await data.session.signOut();
      expect(server.devices.values.single.pushToken, isNull);
    });
  });

  test(
    'the branch chosen in the app filters the orders, never the alarms',
    () async {
      server.addBranch(id: 13, name: 'Yunusobod');
      final FakeOrder a = server.addOrder();
      final FakeOrder b = server.addOrder(branchId: 13);
      await server.signIn(data, staffId: 30);
      expect(data.orders.active, hasLength(2));
      data.session.selectBranch(13);
      expect(data.orders.active.single.uuid, b.uuid);
      expect(data.alarms.open, hasLength(2));
      data.session.selectBranch(999); // not a branch of the store
      expect(data.session.branchId, 13);
      data.session.selectBranch(null);
      expect(data.orders.active, hasLength(2));
      expect(data.orders.newOrders.first.uuid, a.uuid);
    },
  );

  test('versions: an update is offered, or required', () async {
    server
      ..latestBuild = 16
      ..minBuild = 10;
    await server.signIn(data); // 1.0.0+15
    expect(data.session.update, UpdateNeed.available);
    server.minBuild = 16;
    await data.refresh();
    expect(data.session.update, UpdateNeed.required);
    server
      ..minBuild = null
      ..latestBuild = null;
    await data.refresh();
    expect(data.session.update, UpdateNeed.none);
  });
}
