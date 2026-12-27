import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:fake_async/fake_async.dart';
import 'package:test/test.dart';

import 'support/crash_storage.dart';
import 'support/world.dart';

/// The rules settled by the independent review of the queue (docs/PHASE7_PLAN.md 4; README): one group each.
const String phone = '+998901234567';
const String code = '735908';

void main() {
  late World w;
  setUp(() => w = World());
  tearDown(() => w.close());

  /// The op as it was in every request, in order.
  List<Json> sent(String opId) => <Json>[
    for (final Json b in w.batches)
      for (final Object? op in b['ops']! as List<Object?>)
        if ((op! as Json)['op_id'] == opId) op as Json,
  ];
  List<bool> flags(String opId) => <bool>[
    for (final Json op in sent(opId)) op['offline']! as bool,
  ];

  group(
    'an action whose first attempt got no final answer is offline (M1)',
    () {
      FakeDelivery atTheDoor() => w.server.addDelivery(
        state: 'at_customer',
        confirmation: 'code',
        code: code,
      );

      test('the network died unnoticed: the wrong code is applied and marked, '
          'not refused hours later', () async {
        final FakeDelivery d = atTheDoor();
        await w.start();
        expect(w.store.online, isTrue);
        w.server.offline = true;
        final QueuedAction a = await w.store.delivered(
          d.uuid,
          cashCollected: true,
          code: '000000',
        );
        expect(a.offline, isFalse);
        expect(await w.store.settled(a), isNull);
        expect(a.offline, isTrue, reason: 'the food is given by now');
        w.pass(const Duration(hours: 1));
        w.server.offline = false;
        await w.store.syncNow();
        expect(d.state, 'delivered');
        expect(d.flags['disputed'], isTrue);
        expect(w.store.issues, isEmpty);
        expect(flags(a.opId), <bool>[false, true]);
      });

      for (final (String name, void Function() trouble)
          in <(String, void Function())>[
            ('no connection', () => w.server.fault('/courier/sync')),
            (
              '503',
              () => w.server.fault(
                '/courier/sync',
                kind: FaultKind.status,
                status: 503,
              ),
            ),
            (
              '429',
              () => w.server.fault(
                '/courier/sync',
                kind: FaultKind.status,
                fixture: 'error.429.too_many_requests',
              ),
            ),
            (
              "a page that is not the server's",
              () => w.server.fault(
                '/courier/sync',
                kind: FaultKind.html,
                status: 200,
              ),
            ),
            (
              'retry',
              () => w.server.lockDelivery(w.store.deliveries.single.uuid),
            ),
          ]) {
        test('$name: the flag changes, nothing else does', () async {
          final FakeDelivery d = atTheDoor();
          await w.start();
          trouble();
          final QueuedAction a = await w.store.delivered(
            d.uuid,
            cashCollected: true,
            code: code,
            at: const CourierPoint(41.2861, 69.2112, acc: 9),
          );
          expect(await w.store.settled(a), isNull);
          w.pass(const Duration(minutes: 2));
          await w.store.syncNow();
          expect(flags(a.opId), <bool>[false, true]);
          final List<Json> ops = sent(a.opId);
          expect(<String, Object?>{...ops[1], 'offline': false}, ops[0]);
          expect(d.state, 'delivered');
          expect(d.flags['disputed'], isFalse);
        });
      }

      test(
        'the first attempt was refused after all, the courier never heard it '
        'and went on: decided anew as an offline one (7.2)',
        () async {
          final FakeDelivery d = atTheDoor();
          await w.start();
          w.server.fault('/courier/sync', kind: FaultKind.lostAnswer);
          final QueuedAction a = await w.store.delivered(
            d.uuid,
            cashCollected: true,
            code: '000000',
          );
          await w.store.settled(a);
          await w.store.syncNow();
          expect(flags(a.opId), <bool>[false, true]);
          expect(w.store.issues, isEmpty);
          expect(d.state, 'delivered');
          expect(d.flags['disputed'], isTrue);
          // Both looked at the code, both times it was wrong
          expect(d.codeAttemptsLeft, 3);
        },
      );

      test('the first attempt was refused for something else: its answer '
          'counts', () async {
        final FakeDelivery d = atTheDoor();
        await w.start();
        w.server.fault('/courier/sync', kind: FaultKind.lostAnswer);
        final QueuedAction a = await w.store.delivered(
          d.uuid,
          cashCollected: false,
          code: '000000',
        );
        await w.store.settled(a);
        await w.store.syncNow();
        expect(flags(a.opId), <bool>[false, true]);
        expect(
          w.store.issues.single.outcome!.reason,
          SyncRejectReason.cashRequired,
        );
        expect(d.state, 'at_customer');
        expect(d.codeAttemptsLeft, 5);
      });

      test('pressed while the batch before it was failing: it was never tried, '
          'and is offline too', () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        final Completer<void> slow = Completer<void>();
        w.server.fault('/courier/sync', gate: slow);
        await w.store.pickedUp(d.uuid);
        final QueuedAction b = await w.store.arrived(d.uuid);
        expect(b.offline, isFalse);
        slow.complete();
        expect(await w.store.settled(b), isNull);
        expect(b.offline, isTrue);
        await w.store.syncNow();
        expect(flags(b.opId), <bool>[true]);
      });

      test('nobody is sending (the server asked to wait) although the reads go '
          'well', () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        w.server.fault(
          '/courier/sync',
          kind: FaultKind.status,
          fixture: 'error.429.too_many_requests',
          headers: <String, String>{'Retry-After': '45'},
        );
        await w.store.pickedUp(d.uuid);
        await w.idle();
        await w.store.refresh();
        final QueuedAction b = await w.store.arrived(d.uuid);
        expect(w.store.sending, isFalse);
        expect(b.offline, isTrue);
      });

      test('a new press after 503, 429 or before any answer of this process is '
          'offline; after a good read it is not', () async {
        final List<FakeDelivery> d = <FakeDelivery>[
          for (var i = 0; i < 4; i++) w.server.addDelivery(),
        ];
        await w.start();
        Future<bool> press(int i) async {
          final Completer<void> hang = Completer<void>();
          w.server.fault('/courier/sync', kind: FaultKind.slow, gate: hang);
          final bool offline = (await w.store.pickedUp(d[i].uuid)).offline;
          hang.complete();
          await w.idle();
          return offline;
        }

        expect(await press(0), isFalse);
        w.server.fault('/courier/deliveries', kind: FaultKind.status);
        await w.store.refresh();
        expect(w.store.online, isFalse);
        expect(await press(1), isTrue);
        w.server.fault(
          '/courier/deliveries',
          kind: FaultKind.status,
          fixture: 'error.429.too_many_requests',
        );
        await w.store.refresh();
        expect(await press(2), isTrue);
        await w.store.refresh();

        await w.store.dispose();
        await w.boot();
        final Completer<void> slow = Completer<void>();
        w.server.fault('/courier/deliveries', kind: FaultKind.slow, gate: slow);
        await w.store.restore();
        expect(w.store.online, isFalse);
        expect((await w.store.pickedUp(d[3].uuid)).offline, isTrue);
        slow.complete();
        await w.idle();
        expect(w.store.online, isTrue);
      });

      test('the mark is on the disk', () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        w.server.offline = true;
        final QueuedAction a = await w.store.pickedUp(d.uuid);
        await w.store.settled(a);
        final CourierActionQueue again = await CourierActionQueue.open(w.disk);
        expect(again.pendingAll.single.offline, isTrue);
        expect(again.foreignLines + again.damagedLines, 0);
      });

      test('killed in the middle of the first attempt: offline from the next '
          'start on', () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        final Completer<void> slow = Completer<void>();
        w.server.fault('/courier/sync', gate: slow);
        final QueuedAction a = await w.store.pickedUp(d.uuid);
        await w.until(() => w.batches.isNotEmpty);
        await w.restart();
        slow.complete();
        await w.idle();
        expect(flags(a.opId), <bool>[false, true]);
      });

      test('a disk that refuses the mark does not change the rule', () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        final Completer<void> slow = Completer<void>();
        w.server.fault('/courier/sync', gate: slow);
        final QueuedAction a = await w.store.pickedUp(d.uuid);
        w.disk.full = true;
        slow.complete();
        await w.idle();
        w.disk.full = false;
        await w.store.syncNow();
        expect(flags(a.opId), <bool>[false, true]);
      });
    },
  );

  group('422 (M2)', () {
    Future<void> threeWaiting() async {
      final List<FakeDelivery> all = <FakeDelivery>[
        for (var i = 0; i < 3; i++) w.server.addDelivery(state: 'at_customer'),
      ];
      await w.start();
      w.server.offline = true;
      await w.store.refresh();
      for (final FakeDelivery d in all) {
        await w.store.delivered(d.uuid, cashCollected: true);
      }
      await w.idle();
      w.server
        ..offline = false
        ..requests.clear();
    }

    for (final List<String> fields in <List<String>>[
      <String>['sent_at'],
      <String>['ops.0.type', 'device_uuid'],
      <String>['ops'],
    ]) {
      test('$fields: the sender halts, every action waits, a good read does '
          'not hurry it', () async {
        await threeWaiting();
        w.server.envelopeErrors = fields;
        final FlushOutcome out = await w.store.syncNow();
        expect(out.state, FlushState.halted);
        expect(out.retryIn, isNotNull);
        expect(w.store.senderHalt, SenderHalt.refused);
        expect(w.store.pendingActions, hasLength(3));
        expect(w.store.issues, isEmpty);
        expect(w.problems, isEmpty);
        expect(w.store.nextSendAt, isNotNull);
        final int before = w.batches.length;
        await w.store.refresh(unconditional: true);
        await w.idle();
        expect(w.batches, hasLength(before));
        w.server.envelopeErrors = const <String>[];
        await w.store.syncNow();
        expect(w.store.senderHalt, SenderHalt.none);
        expect(w.server.applied, hasLength(3));
        expect(w.store.pendingActions, isEmpty);
      });
    }

    test('the next start tries again', () async {
      await threeWaiting();
      w.server.envelopeErrors = <String>['sent_at'];
      await w.store.syncNow();
      w.server.envelopeErrors = const <String>[];
      await w.restart();
      expect(w.server.applied, hasLength(3));
    });

    test('and so does the sender by itself, slower and slower', () async {
      await w.boot(); // The one the tearDown closes
      fakeAsync((FakeAsync async) {
        final World w = World(timers: true);
        final FakeDelivery d = w.server.addDelivery();
        void pass(Duration t) {
          for (var i = 0; i < t.inSeconds; i++) {
            w.pass(const Duration(seconds: 1));
            async.elapse(const Duration(seconds: 1));
          }
        }

        unawaited(w.start());
        async.elapse(const Duration(seconds: 1));
        w.server.envelopeErrors = <String>['sent_at'];
        unawaited(w.store.pickedUp(d.uuid));
        pass(const Duration(minutes: 5));
        expect(w.batches.length, inInclusiveRange(7, 14));
        expect(w.store.senderHalt, SenderHalt.refused);
        w.server.envelopeErrors = const <String>[];
        pass(const Duration(seconds: 90));
        expect(w.store.pendingActions, isEmpty);
        expect(w.store.senderHalt, SenderHalt.none);
        unawaited(w.close());
        async.flushMicrotasks();
      });
    });

    test('an action closed here keeps what the courier entered until they have '
        'seen it, also over a restart', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      final QueuedAction a = await w.store.delivered(
        d.uuid,
        cashCollected: true,
        code: '1234567890',
      );
      await w.idle();
      expect(a.outcome!.reason, SyncRejectReason.validation);
      expect(a.outcome!.data, <String, Object?>{
        'fields': <String>['ops.0.payload.code'],
      });
      expect(w.store.issues.single.payload['code'], '1234567890');
      await w.restart();
      expect(w.store.issues.single.payload['code'], '1234567890');
      expect(w.store.issues.single.payload['cash_collected'], isTrue);
      await w.store.acknowledgeIssue(a.opId);
      expect(w.disk.everything, isNot(contains('1234567890')));
    });
  });

  group('pressed again with other content (m1)', () {
    late FakeDelivery d;
    Future<QueuedAction> deliver(String code, {CourierPoint? at}) =>
        w.store.delivered(d.uuid, cashCollected: true, code: code, at: at);

    setUp(() async {
      d = w.server.addDelivery(
        state: 'at_customer',
        confirmation: 'code',
        code: code,
      );
      await w.start();
    });

    /// The queue stands still: a press is not put into a request.
    Future<void> halt() async {
      w.server.couriers[sardor]!.shiftDevice = 'another';
      await w.store.arrived(d.uuid);
      await w.idle();
      expect(w.store.senderHalt, SenderHalt.deviceMismatch);
    }

    test('never sent: the content is replaced, the op stays', () async {
      await halt();
      final QueuedAction a = await deliver('735909');
      final QueuedAction b = await deliver(code);
      expect(b.opId, a.opId);
      expect(b.payload['code'], code);
      expect(w.disk.everything, isNot(contains('735909')));
      final CourierActionQueue again = await CourierActionQueue.open(w.disk);
      expect(again.pendingAll.last.payload['code'], code);
      await w.store.startShift(takeover: true);
      await w.idle();
      expect(d.state, 'delivered');
      expect(d.flags['disputed'], isFalse);
    });

    test('never sent, and the disk refuses the new content: an error, the old '
        'content stays and goes out', () async {
      await halt();
      final QueuedAction a = await deliver('735909');
      w.disk.full = true;
      await expectLater(deliver(code), throwsA(isA<SyncStorageCrash>()));
      w.disk.full = false;
      expect(a.payload['code'], '735909');
      await w.store.startShift(takeover: true);
      await w.idle();
      expect(w.server.applied.last.payload['code'], '735909');
    });

    test('refused, but the new content is on the disk: nothing is sent until '
        'the disk has the old one again', () async {
      await halt();
      final QueuedAction a = await deliver('735909');
      w.disk
        ..failNext.addAll(<WriteFault>[WriteFault.landed])
        ..failRewritesAfter = 1;
      await expectLater(deliver(code), throwsA(isA<SyncStorageCrash>()));
      expect(a.payload['code'], '735909');
      expect(w.disk.journal, contains(code));
      w.disk.full = true;
      await w.store.startShift(takeover: true);
      await w.idle();
      expect(sent(a.opId), isEmpty);
      expect(w.store.nextSendAt, isNotNull);
      w.disk
        ..full = false
        ..failRewritesAfter = null;
      await w.store.syncNow();
      expect(sent(a.opId), hasLength(1));
      expect(w.server.applied.last.payload['code'], '735909');
    });

    test('sent already: a typed error, nothing changes', () async {
      w.server.offline = true;
      final QueuedAction a = await deliver('735909');
      await w.idle();
      await expectLater(
        deliver(code),
        throwsA(
          isA<ActionAlreadySentException>().having(
            (ActionAlreadySentException e) => e.action,
            'action',
            a,
          ),
        ),
      );
      expect(a.payload['code'], '735909');
      expect(w.store.pendingActions, hasLength(1));
      // After a restart nobody knows any more whether it was sent: the same
      await w.restart();
      await expectLater(
        deliver(code),
        throwsA(isA<ActionAlreadySentException>()),
      );
    });

    test(
      'a double tap is no other content, wherever the phone thinks it is',
      () async {
        w.server.offline = true;
        final QueuedAction a = await deliver(
          code,
          at: const CourierPoint(41.28, 69.21, acc: 9),
        );
        final QueuedAction b = await deliver(
          code,
          at: const CourierPoint(41.29, 69.22, acc: 5),
        );
        expect(b, same(a));
        expect(a.payload['lat'], 41.28);
      },
    );
  });

  group("after a start from the phone's copy (m2)", () {
    test('nothing is sent under a token that is another courier\'s', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      w.server.offline = true;
      await w.store.refresh();
      final QueuedAction a = await w.store.delivered(
        d.uuid,
        cashCollected: true,
      );
      await w.store.dispose();
      await w.client.auth.signInUser(
        w.server.session(botir, deviceUuid: w.device),
      );
      w.server
        ..offline = false
        ..requests.clear();
      await w.boot();
      expect(await w.store.restore(), isTrue);
      await w.idle();
      expect(w.batches, isEmpty);
      expect(w.store.session, CourierSession.expired);
      await w.signIn();
      expect(w.server.applied.single.opId, a.opId);
      expect(w.server.applied.single.courierId, sardor);
      expect(d.state, 'delivered');
    });

    test('without a connection actions are taken and shown, and go out with '
        'the first me', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.offline = true;
      await w.restart();
      w.server.requests.clear();
      expect(w.store.senderHalt, SenderHalt.unconfirmed);
      final QueuedAction a = await w.store.pickedUp(d.uuid);
      expect(a.offline, isTrue);
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.pickedUp);
      w.server.offline = false;
      // The list alone does not say whose it is
      w.server.fault('/courier/me', kind: FaultKind.status, times: -1);
      await w.store.refresh();
      expect((await w.store.syncNow()).state, FlushState.halted);
      // Taking the shift over does not either
      await w.store.startShift(takeover: true);
      await w.idle();
      expect(w.batches, isEmpty);
      w.server.faults.clear();
      await w.store.refresh();
      await w.idle();
      expect(w.store.senderHalt, SenderHalt.none);
      expect(w.server.applied.single.opId, a.opId);
    });
  });

  group('the courier may not use the app any more (m4)', () {
    for (final (String name, void Function(bool) set)
        in <(String, void Function(bool))>[
          (
            'courier_app_off',
            (bool on) => w.server.couriers[sardor]!.appOn = !on,
          ),
          (
            'not_courier',
            (bool on) => w.server.couriers[sardor]!.isCourier = !on,
          ),
        ]) {
      test('$name: the customers go, the journal stays, and all of it comes '
          'back', () async {
        final FakeDelivery d = w.server.addDelivery();
        final FakeDelivery e = w.server.addDelivery(state: 'at_customer');
        await w.start();
        w.server.offline = true;
        await w.store.refresh();
        final QueuedAction a = await w.store.pickedUp(d.uuid);
        w.server.offline = false;
        set(true);
        await w.store.refresh();
        await w.idle();
        expect(w.store.refreshError!.reasonCode, name);
        expect(w.store.session, CourierSession.active);
        expect(w.disk.everything, isNot(contains(phone)));
        expect(w.disk.everything, isNot(contains('Bunyodkor')));
        expect(w.store.delivery(e.uuid), isNull);
        // What waits is still named, without the customer
        expect(w.store.delivery(d.uuid)!.hasPersonalData, isFalse);
        expect(w.store.pendingActions.single.opId, a.opId);
        expect(w.disk.journal, contains(a.opId));
        set(false);
        await w.store.refresh();
        await w.idle();
        expect(w.server.applied.single.opId, a.opId);
        expect(w.store.deliveries, hasLength(2));
        expect(w.store.delivery(e.uuid)!.hasPersonalData, isTrue);
      });
    }

    test('heard from another read', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.couriers[sardor]!.appOn = false;
      await expectLater(
        w.store.fetchDelivery(d.uuid),
        refusal(RefusalReason.courierAppOff),
      );
      await w.idle();
      expect(w.disk.everything, isNot(contains(phone)));
      expect(w.store.deliveries, isEmpty);
    });
  });

  test(
    'an action closed here after more than two hours: the customer is back',
    () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      w.server.fault('/courier/sync', kind: FaultKind.status, times: -1);
      await w.store.delivered(d.uuid, cashCollected: true, code: '1234567890');
      await w.idle();
      w.pass(const Duration(hours: 3));
      await w.store.refresh();
      await w.idle();
      expect(w.store.delivery(d.uuid)!.hasPersonalData, isFalse);
      w.server.faults.clear();
      await w.store.syncNow();
      await w.store.refresh();
      await w.idle();
      expect(w.store.issues, hasLength(1));
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.atCustomer);
      expect(w.store.delivery(d.uuid)!.hasPersonalData, isTrue);
    },
  );

  test('taken away while an action waits: the entry stays without the customer '
      '(m5)', () async {
    final FakeDelivery d = w.server.addDelivery();
    final FakeDelivery e = w.server.addDelivery();
    await w.start();
    w.server.fault('/courier/sync', kind: FaultKind.status, times: -1);
    await w.store.pickedUp(d.uuid);
    await w.store.pickedUp(e.uuid);
    w.server
      ..release(d.uuid)
      ..release(e.uuid);
    await w.store.fetchDelivery(d.uuid);
    expect(w.store.delivery(d.uuid)!.hasPersonalData, isFalse);
    await w.store.refresh();
    await w.idle();
    expect(w.store.deliveries, hasLength(2));
    expect(w.store.delivery(e.uuid)!.state, DeliveryState.pickedUp);
    expect(w.store.delivery(e.uuid)!.hasPersonalData, isFalse);
    expect(w.disk.everything, isNot(contains(phone)));
    // Given back: all of it is there again
    w.server.reassign(d.uuid, sardor);
    await w.store.refresh();
    expect(w.store.delivery(d.uuid)!.hasPersonalData, isTrue);
  });

  group('a copy that cannot be written again is deleted (m6)', () {
    test('the customer of a finished delivery does not stay', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      expect(w.disk.everything, contains(phone));
      w.disk.docsFail = true;
      await w.store.delivered(d.uuid, cashCollected: true);
      await w.idle();
      expect(w.disk.everything, isNot(contains(phone)));
      w.disk.docsFail = false;
      w.server.addDelivery();
      await w.store.refresh();
      await w.idle();
      expect(w.disk.docs['snapshot_7_41'], contains(phone));
    });

    test('nor does half of a new copy on a real disk', () async {
      final Directory dir = Directory.systemTemp.createTempSync('courier_s');
      addTearDown(() => dir.deleteSync(recursive: true));
      w.server.addDelivery();
      await w.boot();
      Future<CourierStore> open() => CourierStore.open(
        api: w.store.api,
        storage: FileSyncStorage(dir),
        deviceUuid: () => w.device,
        clock: w.phoneNow,
        timers: false,
      );
      CourierStore store = await open();
      await w.client.auth.signInUser(
        w.server.session(sardor, deviceUuid: w.device),
      );
      final File half = File('${dir.path}/doc_snapshot_7_41.json.tmp')
        ..writeAsStringSync('{"v":1,"deliveries":[{"phone":"$phone"');
      // The new copy cannot take the place of the old one
      Directory('${dir.path}/doc_snapshot_7_41.json').createSync();
      await store.signIn();
      await store.refresh();
      await store.dispose();
      expect(half.existsSync(), isFalse);

      half.writeAsStringSync(phone);
      store = await open();
      await store.signOut();
      expect(half.existsSync(), isFalse);
      await store.dispose();
    });
  });

  group('after a failed fsync (m8)', () {
    test('an acknowledged press survives the power loss', () async {
      final FakeDelivery d = w.server.addDelivery();
      final FakeDelivery e = w.server.addDelivery();
      await w.start();
      w.server.offline = true;
      await w.store.refresh();
      w.disk.failNext.add(WriteFault.landed);
      final QueuedAction a = await w.store.pickedUp(d.uuid);
      final QueuedAction b = await w.store.pickedUp(e.uuid);
      w.disk.powerOn();
      expect(
        (await CourierActionQueue.open(w.disk)).pendingAll
            .map((QueuedAction x) => x.opId),
        <String>[a.opId, b.opId],
      );
    });

    test('no rewrite, no acknowledgement; the presses after it wait for one '
        'too', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.offline = true;
      await w.store.refresh();
      w.disk
        ..failNext.add(WriteFault.landed)
        ..failRewrites = 2;
      for (var i = 0; i < 2; i++) {
        await expectLater(
          w.store.pickedUp(d.uuid),
          throwsA(isA<SyncStorageCrash>()),
        );
        expect(w.store.pendingActions, isEmpty);
      }
      final QueuedAction a = await w.store.pickedUp(d.uuid);
      w.disk.powerOn();
      expect(
        (await CourierActionQueue.open(w.disk)).pendingAll.single.opId,
        a.opId,
      );
    });
  });

  group('in the background (m9)', () {
    test('the live channel is closed and nothing is read', () async {
      w.withLive = true;
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      expect(w.live.courierId, sardor);
      w.store.setForeground(false);
      await w.idle();
      expect(w.live.courierId, isNull);
      w.server.requests.clear();
      // The sending goes on, and what it brings is read only in front
      await w.store.pickedUp(d.uuid);
      w.server.markChanged();
      await w.store.arrived(d.uuid);
      await w.idle();
      expect(w.batches, hasLength(2));
      expect(w.requests('/courier/deliveries'), isEmpty);
      w.store.setForeground(true);
      await w.idle();
      expect(w.live.courierId, sardor);
      expect(w.requests('/courier/deliveries'), isNotEmpty);
    });

    test('a session that begins there opens the channel in front', () async {
      w.withLive = true;
      await w.boot();
      w.store.setForeground(false);
      await w.signIn();
      expect(w.live.courierId, isNull);
      w.store.setForeground(true);
      expect(w.live.courierId, sardor);
      await w.signOut();
      w.store
        ..setForeground(false)
        ..setForeground(true);
      expect(w.live.courierId, isNull);
    });
  });

  test('a store that was closed reads nothing more', () async {
    await w.start();
    final Completer<void> slow = Completer<void>();
    w.server.fault('/courier/deliveries', kind: FaultKind.slow, gate: slow);
    final CourierStore old = w.store;
    unawaited(old.refresh(unconditional: true));
    await w.until(() => w.server.faults.isEmpty);
    await old.dispose();
    w.server.requests.clear();
    slow.complete();
    for (var i = 0; i < 30; i++) {
      await Future<void>.delayed(Duration.zero);
    }
    expect(w.server.requests, isEmpty);
  });

  test(
    'Retry-After ends with the next answer, also when the clock was set back '
    'meanwhile',
    () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.fault(
        '/courier/sync',
        kind: FaultKind.status,
        fixture: 'error.429.too_many_requests',
        headers: <String, String>{'Retry-After': '45'},
      );
      await w.store.pickedUp(d.uuid);
      await w.idle();
      await w.store.syncNow();
      expect(w.store.pendingActions, isEmpty);
      w.phoneError = const Duration(hours: -3);
      final QueuedAction b = await w.store.arrived(d.uuid);
      expect(b.offline, isFalse);
      expect(await w.store.settled(b), isNotNull);
    },
  );

  test('good reads do not cancel the back-off of a sending that fails again '
      'and again (m9)', () async {
    final FakeDelivery d = w.server.addDelivery();
    await w.start();
    w.server.fault('/courier/sync', times: -1);
    await w.store.pickedUp(d.uuid);
    await w.idle();
    for (var i = 0; i < 6; i++) {
      await w.store.refresh(unconditional: true);
      await w.idle();
    }
    // The first good read may mean that the connection is back; the next five say nothing new
    expect(w.batches.length, lessThanOrEqualTo(2));
    // The connection was really away meanwhile: then a good read is news
    final int before = w.batches.length;
    w.server.faults.clear();
    w.server.offline = true;
    await w.store.refresh();
    w.server.offline = false;
    await w.store.refresh();
    await w.idle();
    expect(w.batches, hasLength(before + 1));
    expect(w.store.pendingActions, isEmpty);
  });

  test('the journal without a courier at work names nobody (m7)', () async {
    final FakeDelivery d = w.server.addDelivery(
      state: 'at_customer',
      confirmation: 'code',
      code: code,
    );
    await w.start();
    w.server.offline = true;
    await w.store.refresh();
    await w.store.delivered(d.uuid, cashCollected: true, code: code);
    await w.signOut();
    // The code waits with its action, and goes with the answer
    expect(w.disk.journal, contains(code));
    expect(w.disk.everything, isNot(contains(phone)));
    w.server.offline = false;
    await w.signIn();
    expect(d.state, 'delivered');
    expect(jsonEncode(w.disk.everything), isNot(contains(code)));
  });
}
