import 'dart:async';
import 'dart:convert';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:test/test.dart';

import 'support/crash_storage.dart';
import 'support/world.dart';

void main() {
  late World w;
  setUp(() => w = World());
  tearDown(() => w.close());

  Future<void> goOffline() async {
    w.server.offline = true;
    await w.store.refresh();
  }

  Future<void> goOnline() async {
    w.server.offline = false;
    await w.store.refresh();
    await w.idle();
  }

  DeliveryState? state(String uuid) => w.store.delivery(uuid)?.state;

  /// The server's state and version of what the phone holds are the server's own.
  void agrees() {
    final Map<String, int> server = <String, int>{
      for (final FakeDelivery d in w.server.deliveries.values)
        if (d.courierId == w.store.owner!.courierId &&
            !<String>['delivered', 'released'].contains(d.state) &&
            !(d.state == 'canceled' && d.flags['return_pending'] != true))
          d.uuid: d.version,
    };
    expect(<String, int>{
      for (final Delivery d in w.store.deliveries) d.uuid: d.version,
    }, server);
  }

  group('sign-in', () {
    test(
      'brings the courier, the shift, the list and nothing of others',
      () async {
        final FakeDelivery d = w.server.addDelivery();
        w.server.addDelivery(courierId: botir);
        await w.start();
        expect(w.store.session, CourierSession.active);
        expect(w.store.owner, const CourierOwner(storeId: 7, courierId: 41));
        expect(w.store.me!.courier.id, sardor);
        expect(w.store.onShift, isTrue);
        expect(w.store.shiftOnOtherDevice, isFalse);
        expect(w.store.deliveries.map((Delivery d) => d.uuid), <String>[
          d.uuid,
        ]);
      },
    );

    test('a refusal starts nothing', () async {
      w.server.couriers[sardor]!.isCourier = false;
      await w.boot();
      await w.client.auth.signInUser(
        w.server.session(sardor, deviceUuid: w.device),
      );
      await expectLater(w.store.signIn(), refusal(RefusalReason.notCourier));
      expect(w.store.owner, isNull);
      expect(w.disk.docs.keys, isNot(contains('session')));
    });

    test('426 tells the version and the link', () async {
      w.server.couriers[sardor]!.outdated = true;
      await w.boot();
      await w.client.auth.signInUser(
        w.server.session(sardor, deviceUuid: w.device),
      );
      await expectLater(w.store.signIn(), refusal(RefusalReason.appOutdated));
      expect(w.store.outdated!.minimumVersion, '1.0.0+1');
      expect(w.store.outdated!.updateUrl, startsWith('https://'));
    });

    test(
      '426 during the day: the work goes on, a new shift does not start',
      () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        w.server.couriers[sardor]!.outdated = true;
        await w.store.refresh(unconditional: true);
        expect(w.store.outdated, isNotNull);
        expect(w.store.session, CourierSession.active);
        await w.store.pickedUp(d.uuid);
        await w.idle();
        expect(w.store.confirmed(d.uuid)!.state, DeliveryState.pickedUp);
        await expectLater(
          w.store.startShift(),
          refusal(RefusalReason.appOutdated),
        );
      },
    );

    group('426 after a restart, with an action that waits:', () {
      late FakeDelivery d;
      setUp(() async {
        d = w.server.addDelivery();
        await w.start();
        w.server.offline = true;
        await w.store.pickedUp(d.uuid);
        await w.idle();
        w.server.offline = false;
        w.server.couriers[sardor]!.outdated = true;
      });

      test('the answer names nobody: kept until the update', () async {
        w.server.outdatedNamesCourier = false;
        await w.restart();
        await w.store.refresh();
        await w.idle();
        expect(w.store.outdated, isNotNull);
        expect(w.store.senderHalt, SenderHalt.unconfirmed);
        expect(w.store.pendingActions, hasLength(1));
        expect(d.state, 'accepted');
      });

      test('it names this courier: the action goes out', () async {
        await w.restart();
        await w.store.refresh();
        await w.idle();
        expect(w.store.outdated, isNotNull);
        expect(w.store.session, CourierSession.active);
        expect(w.store.senderHalt, SenderHalt.none);
        expect(w.store.pendingActions, isEmpty);
        expect(d.state, 'picked_up');
      });

      test('it names another one: the session is over, nothing is '
          'sent', () async {
        w.server.couriers[botir]!.outdated = true;
        await w.store.dispose();
        await w.client.auth.signInUser(
          w.server.session(botir, deviceUuid: w.device),
        );
        await w.boot();
        w.server.requests.clear();
        expect(await w.store.restore(), isTrue);
        await w.store.refresh();
        await w.idle();
        expect(w.store.session, CourierSession.expired);
        expect(w.store.othersWaiting, 1);
        expect(w.batches, isEmpty);
        expect(d.state, 'accepted');
      });
    });

    test('why there was no answer', () async {
      await w.boot();
      expect(w.store.unanswered, isNull, reason: 'nothing was asked yet');
      await w.signIn();
      expect(w.store.unanswered, isNull);
      w.server.offline = true;
      await w.store.refresh();
      expect(w.store.online, isFalse);
      expect(w.store.unanswered, ApiFailure.network);
      w.server.offline = false;
      for (final (int status, ApiFailure failure) in <(int, ApiFailure)>[
        (503, ApiFailure.server),
        (429, ApiFailure.rateLimited),
      ]) {
        w.server.fault(
          '/courier/deliveries',
          kind: FaultKind.status,
          status: status,
        );
        await w.store.refresh();
        expect(w.store.online, isFalse);
        expect(w.store.unanswered, failure);
        await w.store.refresh();
        expect(w.store.online, isTrue);
        expect(w.store.unanswered, isNull);
      }
      // Also when it is the batch that got none
      final FakeDelivery d = w.server.addDelivery();
      await w.store.refresh();
      w.server.fault('/courier/sync', kind: FaultKind.status, status: 500);
      await w.store.pickedUp(d.uuid);
      await w.idle();
      expect(w.store.unanswered, ApiFailure.server);
      await w.signOut();
      expect(w.store.unanswered, isNull);
    });

    test(
      'the shift on another phone is seen in me and can be taken over',
      () async {
        w.openShift(sardor, onDevice: '7b6d1f1e-52a4-4d0e-9f0b-3f5d7c9e1a02');
        await w.start();
        expect(w.store.shiftOnOtherDevice, isTrue);
        await expectLater(
          w.store.startShift(),
          throwsA(
            isA<CourierApiException>().having(
              (CourierApiException e) => e.canTakeOver,
              'canTakeOver',
              isTrue,
            ),
          ),
        );
        final Shift s = await w.store.startShift(takeover: true);
        expect(s.thisDevice, isTrue);
        expect(w.store.shiftOnOtherDevice, isFalse);
        expect(
          w.server.violations,
          isEmpty,
          reason: 'a new key for the takeover',
        );
      },
    );
  });

  group('the optimistic state', () {
    test(
      'shows at once, survives a restart and is replaced by the server',
      () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        await goOffline();
        final QueuedAction a = await w.store.pickedUp(d.uuid);
        expect(a.offline, isTrue);
        expect(state(d.uuid), DeliveryState.pickedUp);
        await w.store.arrived(d.uuid);
        expect(state(d.uuid), DeliveryState.atCustomer);
        expect(w.store.confirmed(d.uuid)!.state, DeliveryState.accepted);
        expect(w.store.pendingFor(d.uuid), hasLength(2));

        await w.restart();
        expect(state(d.uuid), DeliveryState.atCustomer);
        expect(w.store.deliveries.single.customer!.phone, isNotEmpty);

        await goOnline();
        expect(w.store.pendingActions, isEmpty);
        expect(w.store.confirmed(d.uuid)!.state, DeliveryState.atCustomer);
        expect(w.store.delivery(d.uuid)!.version, d.version);
        agrees();
      },
    );

    test('never falls back to the old state in between', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      final List<DeliveryState?> seen = <DeliveryState?>[];
      w.store.addListener(() => seen.add(state(d.uuid)));
      await w.store.pickedUp(d.uuid);
      await w.idle();
      await w.store.arrived(d.uuid);
      await w.idle();
      expect(seen.toSet(), <DeliveryState>{
        DeliveryState.pickedUp,
        DeliveryState.atCustomer,
      });
      expect(
        seen.lastIndexOf(DeliveryState.pickedUp),
        lessThan(seen.indexOf(DeliveryState.atCustomer)),
      );
    });

    test('a rejected action falls back to the server and is shown', () async {
      final FakeDelivery d = w.server.addDelivery(ready: false);
      w.server.pickupRequiresReady = true;
      await w.start();
      await w.store.pickedUp(d.uuid);
      await w.idle();
      expect(state(d.uuid), DeliveryState.accepted);
      final QueuedAction issue = w.store.issues.single;
      expect(issue.orderCode, d.json['order_code']);
      await w.store.acknowledgeIssue(issue.opId);
      expect(w.store.issues, isEmpty);
    });

    test('the whole course of a failed delivery offline', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      await goOffline();
      await w.store.pickedUp(d.uuid);
      w.pass(const Duration(minutes: 20));
      await w.store.arrived(d.uuid);
      // Too early for "absent" from the way: the screen shows what the server will do
      w.pass(const Duration(minutes: 11));
      await w.store.failed(d.uuid, reason: 'absent', callAttempts: 99);
      final Delivery failed = w.store.delivery(d.uuid)!;
      expect(failed.state, DeliveryState.failed);
      expect(failed.isOnTheWay, isTrue);
      expect(
        failed.fail!.canReturnAt!.difference(failed.fail!.failedAt!),
        const Duration(seconds: 1200),
      );
      w.pass(const Duration(minutes: 21));
      await w.store.returned(d.uuid);
      expect(w.store.delivery(d.uuid)!.isOnTheWay, isFalse);
      await goOnline();
      expect(w.store.issues, isEmpty);
      expect(d.state, 'failed');
      expect(d.times['returned_at'], isNotNull);
      agrees();
    });

    test('"failed" on the way only for a wrong address', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
      await w.start();
      await goOffline();
      await w.store.failed(d.uuid, reason: 'absent');
      expect(state(d.uuid), DeliveryState.pickedUp);
    });

    test('an action the disk refused was never made', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.disk.failNext.add(WriteFault.before);
      await expectLater(
        w.store.pickedUp(d.uuid),
        throwsA(isA<SyncStorageCrash>()),
      );
      expect(state(d.uuid), DeliveryState.accepted);
      expect(w.server.applied, isEmpty);
    });

    test('a listener that throws stops nothing', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      final List<Object> errors = <Object>[];
      await runZonedGuarded(() async {
        w.store.addListener(() => throw StateError('screen'));
        await w.store.pickedUp(d.uuid);
        await w.idle();
      }, (Object e, StackTrace _) => errors.add(e));
      expect(errors, isNotEmpty);
      expect(w.server.applied, hasLength(1));
      expect(w.store.pendingActions, isEmpty);
    });
  });

  group('settled', () {
    test(
      'gives the answer for a code that is right, wrong and locked',
      () async {
        final FakeDelivery d = w.server.addDelivery(
          state: 'at_customer',
          confirmation: 'code',
          code: '736251',
        );
        await w.start();
        Future<ActionOutcome?> code(String c) async => w.store.settled(
          await w.store.delivered(d.uuid, cashCollected: true, code: c),
        );
        final ActionOutcome wrong = (await code('0000'))!;
        expect(wrong.reason, SyncRejectReason.codeInvalid);
        expect(wrong.data!['attempts_left'], 4);
        // The same version of the delivery, but the server's newer word on the attempts
        expect(w.store.delivery(d.uuid)!.codeAttemptsLeft, 4);
        expect(state(d.uuid), DeliveryState.atCustomer);
        for (var i = 0; i < 4; i++) {
          await code('000$i');
        }
        expect((await code('736251'))!.reason, SyncRejectReason.codeLocked);
        expect(w.disk.everything, isNot(contains('736251')));
        expect(w.server.applied, hasLength(6));

        final FakeDelivery e = w.server.addDelivery(
          state: 'at_customer',
          confirmation: 'code',
          code: '736251',
        );
        await w.store.refresh();
        final ActionOutcome right = (await w.store.settled(
          await w.store.delivered(e.uuid, cashCollected: true, code: '736251'),
        ))!;
        expect(right.isRejected, isFalse);
      },
    );

    test('is null when there is no connection: the action waits', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      w.server.offline = true;
      final QueuedAction a = await w.store.delivered(
        d.uuid,
        cashCollected: true,
      );
      expect(await w.store.settled(a), isNull);
      expect(a.isPending, isTrue);
      expect(await w.store.settled(a), isNull);
    });

    test('is answered when the session ends', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      final Completer<void> slow = Completer<void>();
      w.server.fault('/courier/sync', kind: FaultKind.slow, gate: slow);
      final Future<ActionOutcome?> answer = w.store.settled(
        await w.store.pickedUp(d.uuid),
      );
      await w.signOut();
      expect(await answer, isNull);
      slow.complete();
      await w.idle();
    });

    test('offline without a code: applied and marked by the server', () async {
      final FakeDelivery d = w.server.addDelivery(
        state: 'at_customer',
        confirmation: 'code',
      );
      await w.start();
      await goOffline();
      await w.store.delivered(d.uuid, cashCollected: true);
      await goOnline();
      expect(d.state, 'delivered');
      expect(d.flags['disputed'], isTrue);
      expect(w.store.issues, isEmpty);
    });
  });

  group('versions', () {
    test(
      'an old answer that comes late never replaces a newer state',
      () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        // The list is read (accepted) but its answer is slow; the action is answered first
        final Completer<void> slow = Completer<void>();
        w.server.addDelivery();
        w.server.fault(
          '/courier/deliveries',
          kind: FaultKind.stale,
          gate: slow,
        );
        final Future<void> read = w.store.refresh();
        await w.until(() => w.server.faults.isEmpty);
        await w.store.pickedUp(d.uuid);
        await w.until(() => !w.store.sending);
        expect(w.store.confirmed(d.uuid)!.state, DeliveryState.pickedUp);
        final List<DeliveryState?> seen = <DeliveryState?>[];
        w.store.addListener(() => seen.add(state(d.uuid)));
        slow.complete();
        await read;
        await w.idle();
        expect(seen.toSet(), <DeliveryState>{DeliveryState.pickedUp});
        agrees();
      },
    );

    test(
      'the attempts left (no new version) follow the later request',
      () async {
        final FakeDelivery d = w.server.addDelivery(
          state: 'at_customer',
          confirmation: 'code',
        );
        await w.start();
        final Completer<void> slow = Completer<void>();
        w.server.markChanged();
        w.server.fault(
          '/courier/deliveries',
          kind: FaultKind.stale,
          gate: slow,
        );
        final Future<void> read = w.store.refresh();
        await w.until(() => w.server.faults.isEmpty);
        await w.store.delivered(d.uuid, cashCollected: true, code: '0000');
        await w.until(() => !w.store.sending);
        expect(w.store.delivery(d.uuid)!.codeAttemptsLeft, 4);
        final Set<int?> seen = <int?>{};
        w.store.addListener(
          () => seen.add(w.store.delivery(d.uuid)!.codeAttemptsLeft),
        );
        slow.complete();
        await read;
        await w.idle();
        expect(seen, <int?>{4});
      },
    );

    test('a delivery finished while an old list was on its way does not come '
        'back', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      final Completer<void> slow = Completer<void>();
      w.server.addDelivery();
      w.server.fault('/courier/deliveries', kind: FaultKind.stale, gate: slow);
      final Future<void> read = w.store.refresh();
      await w.until(() => w.server.faults.isEmpty);
      await w.store.delivered(d.uuid, cashCollected: true);
      await w.until(() => !w.store.sending);
      expect(state(d.uuid), isNull);
      final List<DeliveryState?> seen = <DeliveryState?>[];
      w.store.addListener(() => seen.add(state(d.uuid)));
      slow.complete();
      await read;
      await w.idle();
      expect(seen.toSet(), <DeliveryState?>{null});
      agrees();
    });

    test('a delivery accepted while an old list was on its way does not '
        'vanish', () async {
      await w.start();
      final Completer<void> slow = Completer<void>();
      w.server.markChanged();
      w.server.fault('/courier/deliveries', kind: FaultKind.stale, gate: slow);
      final Future<void> read = w.store.refresh();
      await w.until(() => w.server.faults.isEmpty);
      final FakeDelivery d = w.server.addDelivery();
      await w.store.fetchDelivery(d.uuid);
      expect(state(d.uuid), DeliveryState.accepted);
      slow.complete();
      await read;
      expect(state(d.uuid), DeliveryState.accepted);
      await w.store.refresh();
      agrees();
    });

    test('taken away and given back: it is there again', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.reassign(d.uuid, botir);
      await w.store.refresh();
      expect(state(d.uuid), isNull);
      w.server.reassign(d.uuid, sardor);
      await w.store.refresh();
      // On shift in a store with offers: offered again, like the first time
      expect(state(d.uuid), DeliveryState.offered);
      agrees();
    });
  });

  group('offers', () {
    test('accept is online only, with a key that survives a timeout', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'offered');
      await w.start();
      expect(w.store.offers.single.uuid, d.uuid);
      expect(w.store.offers.single.customer, isNull);
      w.server.fault('/accept', kind: FaultKind.lostAnswer);
      await w.store.accept(d.uuid);
      await w.idle();
      final List<RequestOptions> sent = w.requests('/accept');
      expect(sent, hasLength(2));
      expect(
        sent.map((RequestOptions o) => o.headers['Idempotency-Key']).toSet(),
        hasLength(1),
      );
      expect(w.waits, <Duration>[const Duration(seconds: 1)]);
      expect(state(d.uuid), DeliveryState.accepted);
      expect(w.store.delivery(d.uuid)!.customer, isNotNull);
      expect(w.store.offers, isEmpty);
      expect(w.store.queue.pendingAll, isEmpty);
      expect(w.server.violations, isEmpty);
    });

    test('pressed again after no connection at all: the same key', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'offered');
      await w.start();
      w.server.offline = true;
      await expectLater(w.store.accept(d.uuid), failure(ApiFailure.network));
      expect(state(d.uuid), DeliveryState.offered, reason: 'nothing pretended');
      w.server.offline = false;
      await w.store.accept(d.uuid);
      expect(
        w
            .requests('/accept')
            .map((RequestOptions o) => o.headers['Idempotency-Key'])
            .toSet(),
        hasLength(1),
      );
      expect(d.state, 'accepted');
    });

    test(
      '409 without a reason (the first request still runs) keeps the key and '
      'tries again',
      () async {
        final FakeDelivery d = w.server.addDelivery(state: 'offered');
        await w.start();
        w.server.fault('/accept', kind: FaultKind.status, status: 409);
        await w.store.accept(d.uuid);
        expect(
          w
              .requests('/accept')
              .map((RequestOptions o) => o.headers['Idempotency-Key'])
              .toSet(),
          hasLength(1),
        );
        expect(d.state, 'accepted');
      },
    );

    test('an expired offer leaves the list with the reason', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'offered');
      await w.start();
      w.pass(const Duration(seconds: 181));
      expect(w.store.offers, isEmpty, reason: 'nothing left to press');
      await expectLater(
        w.store.accept(d.uuid),
        refusal(RefusalReason.offerExpired),
      );
      expect(w.requests('/accept'), hasLength(1));
    });

    test('decline: gone at once; refused when switched off or taken', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'offered');
      final FakeDelivery e = w.server.addDelivery();
      await w.start();
      await w.store.decline(d.uuid, reason: 'too_far');
      expect(state(d.uuid), isNull);
      await w.idle();
      expect(state(d.uuid), isNull);
      w.server.couriers[sardor]!.settings['decline_enabled'] = false;
      await expectLater(
        w.store.decline(e.uuid, reason: 'too_far'),
        refusal(RefusalReason.declineDisabled),
      );
      expect(state(e.uuid), DeliveryState.accepted);
      w.server.couriers[sardor]!.settings['decline_enabled'] = true;
      w.server.reassign(e.uuid, botir);
      await expectLater(
        w.store.decline(e.uuid, reason: 'too_far'),
        refusal(RefusalReason.notAssigned),
      );
      expect(state(e.uuid), isNull);
      expect(w.server.violations, isEmpty);
    });

    test('declined, offered again and declined again: a new key', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'offered');
      await w.start();
      w.server.fault('/decline', kind: FaultKind.lostAnswer, times: 3);
      await expectLater(
        w.store.decline(d.uuid, reason: 'too_far'),
        failure(ApiFailure.network),
      );
      w.pass(const Duration(minutes: 5));
      w.server.reassign(d.uuid, sardor);
      await w.store.refresh();
      await w.store.decline(d.uuid, reason: 'too_far');
      expect(d.state, 'released');
    });
  });

  group('the shift', () {
    test('start, end, start again: each with its own key', () async {
      w = World(shift: false);
      await w.start();
      expect(w.store.onShift, isFalse);
      w.server.fault('/shift/start', kind: FaultKind.lostAnswer);
      final Shift one = await w.store.startShift(
        notificationsEnabled: true,
        at: const CourierPoint(41.2756, 69.2034),
      );
      expect(w.store.onShift, isTrue);
      await w.idle();
      expect(w.store.shift!.uuid, one.uuid);
      await w.store.endShift();
      expect(w.store.onShift, isFalse);
      await w.idle();
      expect(w.store.onShift, isFalse);
      final Shift two = await w.store.startShift(
        notificationsEnabled: true,
        at: const CourierPoint(41.2756, 69.2034),
      );
      expect(two.uuid, isNot(one.uuid));
      expect(w.server.violations, isEmpty);
    });

    test(
      'a me that was read before the start does not close it again',
      () async {
        w = World(shift: false);
        await w.start();
        final Completer<void> slow = Completer<void>();
        w.server.fault('/courier/me', kind: FaultKind.stale, gate: slow);
        final Future<void> read = w.store.refresh(unconditional: true);
        await w.until(() => w.server.faults.isEmpty);
        await w.store.startShift();
        final Set<bool> seen = <bool>{};
        w.store.addListener(() => seen.add(w.store.onShift));
        slow.complete();
        await read;
        await w.idle();
        expect(seen, <bool>{true});
      },
    );

    test(
      'an end whose answer was lost does not answer for the next shift',
      () async {
        await w.start();
        w.server.fault('/shift/end', kind: FaultKind.lostAnswer, times: 3);
        await expectLater(w.store.endShift(), failure(ApiFailure.network));
        await w.store.refresh(unconditional: true);
        expect(w.store.onShift, isFalse);
        await w.store.startShift();
        await w.store.endShift();
        expect(w.server.couriers[sardor]!.shift!['state'], 'ended');
        expect(w.store.onShift, isFalse);
      },
    );

    test(
      'end: the waiting actions go first; a delivery in hand refuses it',
      () async {
        final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
        final FakeDelivery e = w.server.addDelivery(state: 'picked_up');
        await w.start();
        w.server.fault('/courier/sync', kind: FaultKind.status);
        await w.store.delivered(d.uuid, cashCollected: true);
        await w.idle();
        await expectLater(
          w.store.endShift(),
          throwsA(
            isA<CourierApiException>()
                .having(
                  (CourierApiException x) => x.reason,
                  'reason',
                  RefusalReason.activeDeliveries,
                )
                .having(
                  (CourierApiException x) =>
                      x.deliveries.map((DeliveryRef r) => r.uuid).toList(),
                  'deliveries',
                  <String>[e.uuid],
                ),
          ),
        );
        expect(d.state, 'delivered');
        expect(w.store.onShift, isTrue);
      },
    );

    test('notifications off in a store that offers: the reason', () async {
      w = World(shift: false);
      await w.start();
      await expectLater(
        w.store.startShift(notificationsEnabled: false),
        refusal(RefusalReason.notificationsRequired),
      );
      await w.store.startShift(notificationsEnabled: true);
      expect(w.store.onShift, isTrue);
      expect(w.server.violations, isEmpty);
    });

    test('ended from outside: seen with the push', () async {
      await w.start();
      w.server.endShift(sardor);
      w.store.onPush('shift_ended');
      await w.idle();
      expect(w.store.onShift, isFalse);
    });
  });

  group('cancelled and reassigned', () {
    test('cancelled with the food on the way: it stays, without the customer, '
        'until the food is back', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
      await w.start();
      w.server.cancel(d.uuid);
      await w.store.refresh();
      await w.idle();
      final Delivery c = w.store.delivery(d.uuid)!;
      expect(c.mustReturnFood, isTrue);
      expect(c.hasPersonalData, isFalse);
      expect(w.disk.everything, isNot(contains('+998901234567')));
      await w.restart();
      expect(w.store.delivery(d.uuid)!.mustReturnFood, isTrue);
      await w.store.returned(d.uuid);
      await w.idle();
      expect(d.times['returned_at'], isNotNull);
      expect(state(d.uuid), isNull);
      agrees();
    });

    test('cancelled before the pick-up: it leaves', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.cancel(d.uuid);
      await w.store.refresh();
      expect(w.store.deliveries, isEmpty);
    });

    test('delivered offline, cancelled meanwhile: an issue, and the food is to '
        'be brought back', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      await goOffline();
      await w.store.delivered(d.uuid, cashCollected: true);
      expect(state(d.uuid), DeliveryState.delivered);
      w.server.cancel(d.uuid);
      await goOnline();
      expect(
        w.store.issues.single.outcome!.reason,
        SyncRejectReason.orderCanceled,
      );
      expect(w.store.delivery(d.uuid)!.mustReturnFood, isTrue);
    });

    test(
      'given to another courier on the way: the former one sees whom to give '
      'the food, the new one confirms',
      () async {
        final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
        await w.start();
        await goOffline();
        await w.store.arrived(d.uuid);
        w.server.reassign(d.uuid, botir);
        await goOnline();
        expect(
          w.store.issues.single.outcome!.reason,
          SyncRejectReason.notAssigned,
        );
        final Delivery mine = w.store.delivery(d.uuid)!;
        expect(mine.isHandingOver, isTrue);
        expect(mine.handover!.name, isNotEmpty);
        expect(mine.hasPersonalData, isFalse);
        expect(mine.state, DeliveryState.pickedUp);
        await w.signOut();

        w.openShift(botir);
        await w.signIn(botir);
        final Delivery his = w.store.delivery(d.uuid)!;
        expect(his.handover!.role, HandoverRole.from);
        expect(his.flags.handoverPending, isTrue);
        expect(his.hasPersonalData, isTrue);
        await goOffline();
        await w.store.pickedUp(d.uuid);
        expect(w.store.delivery(d.uuid)!.handover, isNull);
        await goOnline();
        expect(d.flags['handover_pending'], isFalse);
        expect(w.store.delivery(d.uuid)!.handover, isNull);
        await w.signOut();
        await w.signIn();
        expect(state(d.uuid), isNull);
      },
    );

    test('an action of the former courier is refused, the food to hand over is '
        'still shown', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
      await w.start();
      w.server.reassign(d.uuid, botir);
      await w.store.refresh();
      expect(w.store.delivery(d.uuid)!.isHandingOver, isTrue);
      final Set<DeliveryState?> seen = <DeliveryState?>{};
      w.store.addListener(() => seen.add(state(d.uuid)));
      await w.store.arrived(d.uuid);
      expect(seen, <DeliveryState>{DeliveryState.pickedUp});
      await w.idle();
      expect(
        w.store.issues.single.outcome!.reason,
        SyncRejectReason.notAssigned,
      );
      expect(w.store.delivery(d.uuid)!.isHandingOver, isTrue);
    });

    test('taken away with actions waiting: it stays until the server answered '
        'them', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.fault('/courier/sync', kind: FaultKind.status, times: -1);
      await w.store.pickedUp(d.uuid);
      w.server.release(d.uuid);
      await w.store.refresh();
      expect(state(d.uuid), DeliveryState.pickedUp);
      w.server.faults.clear();
      await w.store.syncNow();
      await w.idle();
      expect(state(d.uuid), isNull);
      expect(w.store.issues, hasLength(1));
    });
  });

  group('privacy', () {
    const String phone = '+998901234567';
    const String street = 'Bunyodkor';

    test(
      'a finished delivery leaves the phone with the confirmation',
      () async {
        final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
        await w.start();
        expect(w.disk.everything, contains(phone));
        await w.store.delivered(d.uuid, cashCollected: true);
        await w.idle();
        expect(w.disk.everything, isNot(contains(phone)));
        expect(w.disk.everything, isNot(contains(street)));
      },
    );

    test(
      'finished offline: two hours at most, on the screen and on the disk',
      () async {
        final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
        await w.start();
        await goOffline();
        await w.store.delivered(
          d.uuid,
          cashCollected: true,
          at: const CourierPoint(41.2861, 69.2112),
        );
        w.pass(const Duration(minutes: 119));
        await w.store.refresh();
        expect(w.store.delivery(d.uuid)!.hasPersonalData, isTrue);
        w.pass(const Duration(minutes: 2));
        await w.store.refresh();
        await w.idle();
        expect(w.store.delivery(d.uuid)!.hasPersonalData, isFalse);
        expect(w.disk.everything, isNot(contains(phone)));
        expect(w.disk.everything, isNot(contains(street)));
        expect(w.store.pendingActions, hasLength(1));
        await goOnline();
        expect(d.state, 'delivered');
      },
    );

    test('the same when the app was closed meanwhile', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      await goOffline();
      await w.store.delivered(d.uuid, cashCollected: true);
      w.pass(const Duration(hours: 3));
      await w.restart();
      expect(w.disk.everything, isNot(contains(phone)));
    });

    test('the code is on the disk only while its action waits', () async {
      final FakeDelivery d = w.server.addDelivery(
        state: 'at_customer',
        confirmation: 'code',
        code: '736251',
      );
      await w.start();
      await goOffline();
      await w.store.delivered(d.uuid, cashCollected: true, code: '736251');
      expect(w.disk.everything, contains('736251'));
      await goOnline();
      expect(d.state, 'delivered');
      expect(d.flags['disputed'], isFalse);
      expect(w.disk.everything, isNot(contains('736251')));
    });

    test('a clean-up that failed is made good by the next read', () async {
      final FakeDelivery d = w.server.addDelivery(
        state: 'at_customer',
        confirmation: 'code',
        code: '736251',
      );
      await w.start();
      w.disk.failRewrites = 1;
      await w.store.delivered(d.uuid, cashCollected: true, code: '736251');
      await w.until(() => !w.store.sending);
      expect(d.state, 'delivered');
      await w.store.refresh();
      await w.idle();
      expect(w.disk.failRewrites, 0);
      expect(w.disk.everything, isNot(contains('736251')));
    });

    test('sign-out leaves the journal and nothing of a customer', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      await goOffline();
      await w.store.delivered(d.uuid, cashCollected: true);
      expect(w.store.signOutCheck.waitingActions, 1);
      await w.signOut();
      expect(w.disk.everything, isNot(contains(phone)));
      expect(w.disk.everything, isNot(contains(street)));
      expect(w.disk.docs.keys.toSet(), <String>{'clock'});
      expect(w.store.deliveries, isEmpty);
      expect(w.store.me, isNull);
      expect(w.store.queue.pendingAll, hasLength(1));
      expect(w.disk.journal, isNot(matches(RegExp(r'998\d{6}'))));
    });

    test('so does an expired session', () async {
      w.server.addDelivery();
      await w.start();
      w.server.revoke(sardor);
      await w.store.refresh();
      await w.idle();
      expect(w.store.session, CourierSession.expired);
      expect(w.disk.everything, isNot(contains(phone)));
    });

    test(
      'a sign-out cut off by the power leaves nothing after the next start',
      () async {
        for (var at = 0; at < 3; at++) {
          w.server.addDelivery();
          await w.start();
          w.disk.powerOffAt = w.disk.writes + at;
          await w.store.signOut();
          w.disk.powerOn();
          if (!w.disk.docs.containsKey('session')) {
            await w.boot();
            expect(w.disk.everything, isNot(contains(phone)), reason: '$at');
          }
        }
      },
    );

    test(
      "the other courier's customers go when somebody else signs in",
      () async {
        w.server.addDelivery();
        await w.start();
        final String left = w.disk.docs['snapshot_7_41']!;
        await w.signOut();
        w.disk.docs['snapshot_7_41'] = left;
        await w.signIn(botir);
        await w.idle();
        expect(w.disk.docs.keys, isNot(contains('snapshot_7_41')));
      },
    );

    test('history is never written to the phone', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      await w.store.delivered(d.uuid, cashCollected: true);
      await w.idle();
      await w.store.loadHistory();
      expect(w.store.history.single.uuid, d.uuid);
      expect(w.store.history.single.hasPersonalData, isFalse);
      await w.idle();
      expect(w.disk.everything, isNot(contains(d.uuid)));
    });

    test('sign-out by hand is refused with a delivery in hand, and asked twice '
        'with a queue', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      expect(w.store.signOutCheck.refused, isFalse);
      expect(w.store.signOutCheck.needsConfirmation, isFalse);
      await goOffline();
      await w.store.pickedUp(d.uuid);
      expect(w.store.signOutCheck.onTheWay.single.uuid, d.uuid);
      expect(w.store.signOutCheck.waitingActions, 1);
      expect(w.store.signOutCheck.refused, isTrue);
    });
  });

  group('two sessions one after another', () {
    test(
      'a read of the old one that ends late does not stop the new one',
      () async {
        w.server.addDelivery();
        await w.start();
        final Completer<void> slow = Completer<void>();
        w.server.fault(
          '/courier/deliveries',
          kind: FaultKind.stale,
          gate: slow,
        );
        unawaited(w.store.refresh(unconditional: true));
        await w.until(() => w.server.faults.isEmpty);
        await w.signOut();
        final FakeDelivery his = w.server.addDelivery(courierId: botir);
        await w.client.auth.signInUser(
          w.server.session(botir, deviceUuid: w.device),
        );
        await w.store.signIn();
        slow.complete();
        await w.idle();
        expect(w.store.deliveries.map((Delivery d) => d.uuid), <String>[
          his.uuid,
        ]);
      },
    );

    test(
      "tokens that turn out to be another courier's end the session",
      () async {
        w.server.addDelivery();
        await w.start();
        await w.client.auth.signInUser(
          w.server.session(botir, deviceUuid: w.device),
        );
        await w.store.refresh(unconditional: true);
        await w.idle();
        expect(w.store.session, CourierSession.expired);
        expect(w.store.deliveries, isEmpty);
      },
    );

    test('a push of the session before this one ends nothing', () async {
      await w.start();
      w.store.onPush('session_revoked');
      await w.idle();
      expect(w.store.session, CourierSession.active);
      w.server.revoke(sardor);
      w.store.onPush('session_revoked');
      await w.idle();
      expect(w.store.session, CourierSession.expired);
    });
  });

  group('a newer server', () {
    test('unknown states, fields and types never break a read', () async {
      final FakeDelivery d = w.server.addDelivery();
      d.json['state'] = 'teleported';
      d.json['drone'] = <String, Object?>{'id': 1};
      (d.json['flags']! as Json)['fragile'] = true;
      d.json['confirmation'] = 'retina';
      d.json['sequence'] = 'one';
      (d.json['payment']! as Json)['method'] = 'shells';
      await w.start();
      final Delivery got = w.store.deliveries.single;
      expect(got.state, DeliveryState.unknown);
      expect(got.stateCode, 'teleported');
      expect(got.confirmation, ConfirmationMode.unknown);
      expect(got.isOver, isFalse);
      await goOffline();
      await w.store.delivered(d.uuid, cashCollected: true);
      // Survives the phone's copy with everything this build does not know
      await w.restart();
      expect(w.store.confirmed(d.uuid)!.raw['drone'], isNotNull);
    });
  });

  test('the copy on the disk is written only when it changed', () async {
    w.server.addDelivery();
    await w.start();
    final int before = w.disk.writes;
    for (var i = 0; i < 5; i++) {
      await w.store.refresh();
      await w.idle();
    }
    expect(w.disk.writes, before);
  });

  test('a broken copy on the disk is as good as none', () async {
    final FakeDelivery d = w.server.addDelivery();
    await w.start();
    await w.store.dispose();
    w.disk.docs['snapshot_7_41'] = '{"v":1,"me":[],"deliver';
    w.disk.docs['clock'] = jsonEncode(<Object>[1]);
    await w.boot();
    expect(await w.store.restore(), isTrue);
    await w.idle();
    expect(state(d.uuid), DeliveryState.accepted);
  });
}
