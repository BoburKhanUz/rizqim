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

  /// Presses made without a connection.
  Future<List<QueuedAction>> pressOffline(
    Iterable<Future<QueuedAction> Function()> presses,
  ) async {
    w.server.offline = true;
    await w.store.refresh();
    final List<QueuedAction> all = <QueuedAction>[];
    for (final Future<QueuedAction> Function() p in presses) {
      all.add(await p());
      await w.idle();
    }
    w.server.offline = false;
    w.server.requests.clear();
    return all;
  }

  List<String> ids(Iterable<QueuedAction> all) => <String>[
    for (final QueuedAction a in all) a.opId,
  ];
  List<String> applied() => <String>[
    for (final FakeAppliedOp o in w.server.applied) o.opId,
  ];

  group('a batch', () {
    test('goes in seq order in the shape of the contract', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'accepted');
      final FakeDelivery e = w.server.addDelivery(state: 'accepted');
      await w.start();
      final List<QueuedAction> all = await pressOffline(
        <Future<QueuedAction> Function()>[
          () => w.store.pickedUp(d.uuid),
          () => w.store.pickedUp(e.uuid),
          () => w.store.arrived(
            d.uuid,
            at: const CourierPoint(41.2861, 69.2112, acc: 12),
            far: false,
          ),
          () => w.store.delivered(d.uuid, cashCollected: true),
        ],
      );
      final FlushOutcome out = await w.store.syncNow();
      expect(out.state, FlushState.empty);
      expect(w.batches, hasLength(1));
      expect(w.opIdsOf(w.batches.single), ids(all));
      // The server takes them delivery by delivery, each in seq order
      expect(applied(), unorderedEquals(ids(all)));
      for (final FakeDelivery x in <FakeDelivery>[d, e]) {
        expect(
          <String>[
            for (final FakeAppliedOp o in w.server.applied)
              if (o.deliveryUuid == x.uuid) o.opId,
          ],
          <String>[
            for (final QueuedAction a in all)
              if (a.deliveryUuid == x.uuid) a.opId,
          ],
        );
      }

      // The very keys and kinds the fixture's request has
      final Json frozen =
          (w.server.fixtures.fixture('courier.sync')['request']!
                  as Json)['body']!
              as Json;
      final Json sent = jsonDecode(jsonEncode(w.batches.single)) as Json;
      expect(sent.keys.toSet(), frozen.keys.toSet());
      final Json op = (sent['ops']! as List<Object?>)[2]! as Json;
      final Json frozenOp = (frozen['ops']! as List<Object?>)[1]! as Json;
      expect(op.keys.toSet(), frozenOp.keys.toSet());
      expect(
        (op['payload']! as Json).keys.toSet(),
        (frozenOp['payload']! as Json).keys.toSet(),
      );
      expect(op['offline'], isTrue);
      expect(sent['device_uuid'], w.device);
      expect(w.server.violations, isEmpty);
    });

    test('has at most 50 ops', () async {
      final List<FakeDelivery> all = <FakeDelivery>[
        for (var i = 0; i < 60; i++) w.server.addDelivery(),
      ];
      await w.start();
      final List<QueuedAction> presses = await pressOffline(
        all.map(
          (FakeDelivery d) =>
              () => w.store.pickedUp(d.uuid),
        ),
      );
      await w.store.syncNow();
      expect(
        <int>[for (final Json b in w.batches) w.opIdsOf(b).length],
        <int>[50, 10],
      );
      expect(applied(), ids(presses));
      expect(w.server.violations, isEmpty);
    });

    test('and at most 64 KB', () async {
      final List<FakeDelivery> all = <FakeDelivery>[
        for (var i = 0; i < 50; i++) w.server.addDelivery(state: 'picked_up'),
      ];
      await w.start();
      // Four bytes a letter: about 1.3 KB an op
      await pressOffline(
        all.map(
          (FakeDelivery d) =>
              () => w.store.failed(
                d.uuid,
                reason: 'wrong_address',
                note: '\u{1F6F5}' * 300,
              ),
        ),
      );
      await w.store.syncNow();
      expect(w.batches.length, greaterThan(1));
      for (final Json b in w.batches) {
        expect(utf8.encode(jsonEncode(b)).length, lessThan(64 * 1024));
      }
      expect(w.server.applied, hasLength(50));
      expect(w.server.violations, isEmpty);
    });

    test('one connection at a time: a second call joins the first', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      final Completer<void> slow = Completer<void>();
      w.server.fault('/courier/sync', kind: FaultKind.lostAnswer, gate: slow);
      final QueuedAction a = await w.store.pickedUp(d.uuid);
      final Future<FlushOutcome> one = w.store.syncNow();
      final Future<FlushOutcome> two = w.store.syncNow();
      await w.until(() => w.batches.isNotEmpty);
      expect(w.batches, hasLength(1));
      slow.complete();
      await Future.wait(<Future<Object?>>[one, two]);
      expect(applied(), <String>[a.opId]);
    });

    test(
      'a press while a batch is on its way goes out right after it',
      () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        final Completer<void> slow = Completer<void>();
        w.server.fault('/courier/sync', kind: FaultKind.slow, gate: slow);
        final QueuedAction a = await w.store.pickedUp(d.uuid);
        final QueuedAction b = await w.store.arrived(d.uuid);
        slow.complete();
        await w.idle();
        expect(applied(), <String>[a.opId, b.opId]);
        expect(w.store.pendingActions, isEmpty);
      },
    );
  });

  test(
    'a press in the moment the sending ends goes out (no lost wake-up)',
    () async {
      final List<FakeDelivery> all = <FakeDelivery>[
        for (var i = 0; i < 60; i++) w.server.addDelivery(),
      ];
      await w.start();
      for (var gap = 0; gap < all.length; gap++) {
        final String uuid = all[gap].uuid;
        final Completer<QueuedAction> second = Completer<QueuedAction>();
        void afterTheAnswer() {
          if (w.store.pendingFor(uuid).isNotEmpty ||
              w.store.confirmed(uuid)!.state != DeliveryState.pickedUp) {
            return;
          }
          w.store.removeListener(afterTheAnswer);
          // The last batch is settled, the sender is about to stop: so many microtasks later comes the press
          unawaited(() async {
            for (var i = 0; i < gap; i++) {
              await Future<void>.value();
            }
            second.complete(w.store.arrived(uuid));
          }());
        }

        w.store.addListener(afterTheAnswer);
        await w.store.pickedUp(uuid);
        await second.future;
        await w.until(() => !w.store.sending);
        expect(w.store.pendingActions, isEmpty, reason: 'gap $gap');
      }
    },
  );

  group('retry', () {
    test('the sender stops at the first one, keeps what was applied and sends '
        'the rest in order later', () async {
      final FakeDelivery d = w.server.addDelivery();
      final FakeDelivery e = w.server.addDelivery();
      await w.start();
      final List<QueuedAction> all = await pressOffline(
        <Future<QueuedAction> Function()>[
          () => w.store.pickedUp(d.uuid),
          () => w.store.arrived(d.uuid),
          () => w.store.pickedUp(e.uuid),
        ],
      );
      w.server.lockDelivery(d.uuid);
      final FlushOutcome out = await w.store.syncNow();
      expect(out.state, FlushState.retry);
      expect(w.batches, hasLength(1), reason: 'waits, no busy loop');
      expect(applied(), <String>[all[2].opId]);
      expect(ids(w.store.pendingActions), <String>[all[0].opId, all[1].opId]);
      expect((await w.store.syncNow()).state, FlushState.empty);
      expect(applied(), <String>[all[2].opId, all[0].opId, all[1].opId]);
      expect(w.server.violations, isEmpty);
    });

    test(
      'waits 2, 4, 8 ... 60 s with jitter, and a success starts over',
      () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        w.server.fault('/courier/sync', times: -1);
        await w.store.pickedUp(d.uuid);
        await w.idle();
        final List<int> waits = <int>[];
        for (var i = 0; i < 8; i++) {
          waits.add(
            w.store.nextSendAt!.difference(w.phoneNow()).inMilliseconds,
          );
          await w.store.syncNow();
        }
        var full = 2000;
        for (final int ms in waits) {
          expect(ms, inInclusiveRange(full ~/ 2, full * 3 ~/ 2));
          full = full * 2 > 60000 ? 60000 : full * 2;
        }
        expect(waits.toSet().length, greaterThan(6), reason: 'jitter');
        w.server.faults.clear();
        await w.store.syncNow();
        expect(w.store.nextSendAt, isNull);
        w.server.fault('/courier/sync', kind: FaultKind.status);
        await w.store.arrived(d.uuid);
        await w.idle();
        expect(
          w.store.nextSendAt!.difference(w.phoneNow()).inMilliseconds,
          lessThanOrEqualTo(3000),
        );
      },
    );

    test("honours the server's Retry-After on 429, also when the courier "
        'presses again', () async {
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
      expect(
        w.store.nextSendAt!.difference(w.phoneNow()).inSeconds,
        greaterThanOrEqualTo(45),
      );
      await w.store.arrived(d.uuid);
      await w.idle();
      expect(w.batches, hasLength(1));
      w.pass(const Duration(seconds: 46));
      w.store.sender.kick();
      await w.idle();
      expect(w.server.applied, hasLength(2));
    });

    test('a 5xx keeps its back-off while the reads go well; a lost connection '
        'ends the wait as soon as a read succeeds', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.fault('/courier/sync', kind: FaultKind.status, status: 503);
      await w.store.pickedUp(d.uuid);
      await w.idle();
      await w.store.refresh(unconditional: true);
      await w.idle();
      expect(w.batches, hasLength(1));
      w.server.fault('/courier/sync');
      await w.store.syncNow();
      expect(w.batches, hasLength(2));
      await w.store.refresh(unconditional: true);
      await w.idle();
      expect(w.batches, hasLength(3));
      expect(w.store.pendingActions, isEmpty);
    });
  });

  group('op_id', () {
    test('a timeout after the server did the work: the same op goes again, is '
        'answered from the store and happens once', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.fault('/courier/sync', kind: FaultKind.lostAnswer);
      final QueuedAction a = await w.store.pickedUp(d.uuid);
      await w.idle();
      expect(ids(w.store.pendingActions), <String>[a.opId]);
      await w.store.syncNow();
      expect(w.store.pendingActions, isEmpty);
      expect(a.outcome!.statusCode, 'duplicate');
      expect(w.server.applied, hasLength(1));
      final List<Json> ops = <Json>[
        for (final Json b in w.batches)
          (b['ops']! as List<Object?>).single! as Json,
      ];
      expect(ops[1], <String, Object?>{
        ...ops[0],
        'offline': true,
      }, reason: 'the same body but for the one flag');
      expect(w.store.issues, isEmpty);
    });

    test('a repeated rejected op gives the stored reason and data', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      await w.start();
      w.pass(const Duration(seconds: 400));
      w.server.fault('/courier/sync', kind: FaultKind.lostAnswer);
      await w.store.failed(d.uuid, reason: 'absent');
      await w.idle();
      w.pass(const Duration(seconds: 100));
      await w.store.syncNow();
      final ActionOutcome o = w.store.issues.single.outcome!;
      expect(o.reason, SyncRejectReason.waitRequired);
      expect(o.data, <String, Object?>{'wait_s': 200});
      expect(w.server.applied, hasLength(1));
    });

    test('pressing twice makes one op; after a rejection that may pass a new '
        'press is a new op', () async {
      final FakeDelivery d = w.server.addDelivery(ready: false);
      w.server.pickupRequiresReady = true;
      await w.start();
      final List<QueuedAction> two = await Future.wait(<Future<QueuedAction>>[
        w.store.pickedUp(d.uuid),
        w.store.pickedUp(d.uuid),
      ]);
      expect(two[0].opId, two[1].opId);
      await w.idle();
      expect(w.store.issues.single.outcome!.reason, SyncRejectReason.notReady);
      w.server.markReady(d.uuid);
      final QueuedAction again = await w.store.pickedUp(d.uuid);
      expect(again.opId, isNot(two[0].opId));
      await w.idle();
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.pickedUp);
    });
  });

  group('the session', () {
    Future<List<QueuedAction>> threeWaiting() async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      return pressOffline(<Future<QueuedAction> Function()>[
        () => w.store.pickedUp(d.uuid),
        () => w.store.arrived(d.uuid),
        () => w.store.delivered(d.uuid, cashCollected: true),
      ]);
    }

    for (final String death in <String>['401', 'refresh_reused']) {
      test('$death with 3 waiting actions: the journal stays, a new sign-in '
          'sends exactly those 3', () async {
        final List<QueuedAction> three = await threeWaiting();
        if (death == '401') {
          w.server.revoke(sardor);
        } else {
          w.server.killRefresh();
        }
        await w.store.syncNow();
        await w.idle();
        expect(w.store.session, CourierSession.expired);
        expect(w.server.applied, isEmpty);
        expect(ids(w.store.queue.pendingAll), ids(three));

        // The app is even killed in between
        await w.restart();
        expect(w.store.session, CourierSession.signedOut);
        await w.signIn();
        expect(applied(), ids(three));
        expect(w.store.pendingActions, isEmpty);
        expect(w.server.violations, isEmpty);
      });
    }

    test(
      'an expired access token is refreshed and nothing is seen of it',
      () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        w.server.expireAccess();
        await w.store.pickedUp(d.uuid);
        await w.idle();
        expect(w.server.applied, hasLength(1));
        expect(w.store.session, CourierSession.active);
      },
    );

    test('a refresh that gets no answer is a lost connection, not the end of '
        'the session', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.expireAccess();
      w.server.fault('/auth/refresh', times: 2);
      await w.store.pickedUp(d.uuid);
      await w.idle();
      await w.store.refresh();
      expect(w.store.session, CourierSession.active);
      expect(w.store.deliveries, isNotEmpty);
      w.server.faults.clear();
      await w.store.syncNow();
      expect(w.server.applied, hasLength(1));
    });

    test("another courier's actions wait on the phone and go out only when "
        'they sign in again', () async {
      final List<QueuedAction> three = await threeWaiting();
      w.server.offline = true;
      await w.signOut();
      w.server.offline = false;
      final FakeDelivery his = w.server.addDelivery(courierId: botir);
      w.openShift(botir);
      await w.signIn(botir);
      final QueuedAction b = await w.store.pickedUp(his.uuid);
      await w.idle();
      expect(applied(), <String>[b.opId]);
      expect(w.store.othersWaiting, 3);
      expect(w.store.pendingActions, isEmpty);
      await w.signOut();
      await w.signIn();
      expect(applied(), <String>[b.opId, ...ids(three)]);
      expect(w.store.queue.pendingAll, isEmpty);
    });

    for (final bool duringRefresh in <bool>[true, false]) {
      test(
        'a batch that was on its way when the couriers changed never leaves '
        "with the new one's token (${duringRefresh ? 'refresh' : '401'})",
        () async {
          final FakeDelivery d = w.server.addDelivery();
          await w.start();
          final Completer<void> slow = Completer<void>();
          if (duringRefresh) {
            w.server.expireAccess();
            w.server.fault(
              '/auth/refresh',
              kind: FaultKind.lostAnswer,
              gate: slow,
            );
          } else {
            w.server.fault('/courier/sync', kind: FaultKind.slow, gate: slow);
          }
          final QueuedAction a = await w.store.pickedUp(d.uuid);
          await w.until(
            () => w
                .requests(duringRefresh ? '/auth/refresh' : '/courier/sync')
                .isNotEmpty,
          );
          if (duringRefresh) {
            // The sign-out needs a new token too and would wait for the same answer
            w.server.fault('/auth/logout', kind: FaultKind.noAnswer);
          }
          await w.signOut();
          // The 401 that comes now makes the client send the request again with the tokens it has by then
          w.server.revoke(sardor);
          w.openShift(botir);
          await w.client.auth.signInUser(
            w.server.session(botir, deviceUuid: w.device),
          );
          await w.store.signIn();
          await w.until(() => !w.store.refresher.running);
          slow.complete();
          await w.idle();
          expect(w.server.applied, isEmpty);
          expect(ids(w.store.queue.pendingAll), <String>[a.opId]);
          expect(w.store.senderHalt, SenderHalt.none);
          expect(w.store.session, CourierSession.active);
        },
      );
    }

    test('the answer to a batch of the former courier is kept, and decides '
        'nothing for the new one', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      final Completer<void> slow = Completer<void>();
      w.server.fault(
        '/courier/sync',
        kind: FaultKind.status,
        fixture: 'error.403.courier_app_off',
        gate: slow,
      );
      await w.store.pickedUp(d.uuid);
      await w.until(() => w.batches.isNotEmpty);
      await w.signOut();
      await w.client.auth.signInUser(
        w.server.session(botir, deviceUuid: w.device),
      );
      await w.store.signIn();
      // The reads of the new session are done: nothing else would lift a wrong halt
      await w.until(() => !w.store.refresher.running);
      slow.complete();
      await w.idle();
      expect(w.store.senderHalt, SenderHalt.none);
      final FakeDelivery his = w.server.addDelivery(courierId: botir);
      await w.store.refresh();
      await w.store.pickedUp(his.uuid);
      await w.idle();
      expect(w.server.appliedBy(botir), hasLength(1));
    });

    test(
      '403 device_invalid: the queue stays, the courier signs in again',
      () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        w.server.fault(
          '/courier/sync',
          kind: FaultKind.status,
          fixture: 'courier.sync.403.device_invalid',
        );
        final QueuedAction a = await w.store.pickedUp(d.uuid);
        await w.idle();
        expect(w.store.session, CourierSession.expired);
        expect(ids(w.store.queue.pendingAll), <String>[a.opId]);
        await w.signIn();
        expect(applied(), <String>[a.opId]);
      },
    );

    test('403 device_mismatch: the queue stays, takeover is offered and sends '
        'it', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.couriers[sardor]!.shiftDevice =
          '7b6d1f1e-52a4-4d0e-9f0b-3f5d7c9e1a02';
      final QueuedAction a = await w.store.pickedUp(d.uuid);
      await w.idle();
      expect(w.store.senderHalt, SenderHalt.deviceMismatch);
      expect(w.store.shiftOnOtherDevice, isTrue);
      expect(w.store.session, CourierSession.active);
      expect(ids(w.store.pendingActions), <String>[a.opId]);
      final int sent = w.batches.length;
      await w.store.arrived(d.uuid);
      await w.idle();
      expect(w.batches, hasLength(sent), reason: 'it stands still');
      await w.store.startShift(takeover: true);
      await w.idle();
      expect(w.store.shiftOnOtherDevice, isFalse);
      expect(w.server.applied, hasLength(2));
      expect(w.store.pendingActions, isEmpty);
    });

    test('the store switched the app off: the queue stays and goes on when it '
        'is on again', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.couriers[sardor]!.appOn = false;
      await w.store.pickedUp(d.uuid);
      await w.idle();
      expect(w.store.senderHalt, SenderHalt.refused);
      expect(w.store.pendingActions, hasLength(1));
      w.server.couriers[sardor]!.appOn = true;
      await w.store.refresh(unconditional: true);
      await w.idle();
      expect(w.store.senderHalt, SenderHalt.none);
      expect(w.store.pendingActions, isEmpty);
    });
  });

  group('a batch refused for its shape', () {
    test('422: found op by op; the bad one becomes an issue, the rest is '
        'applied in order', () async {
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      final FakeDelivery e = w.server.addDelivery();
      await w.start();
      final List<QueuedAction> all = await pressOffline(
        <Future<QueuedAction> Function()>[
          () => w.store.pickedUp(e.uuid),
          () => w.store.delivered(
            d.uuid,
            cashCollected: true,
            code: '1234567890',
          ),
          () => w.store.arrived(e.uuid),
        ],
      );
      await w.store.syncNow();
      expect(applied(), <String>[all[0].opId, all[2].opId]);
      final QueuedAction bad = w.store.issues.single;
      expect(bad.opId, all[1].opId);
      expect(bad.outcome!.reason, SyncRejectReason.validation);
      expect(w.problems.single.kind, 'op_refused');
      expect(
        jsonEncode(w.problems.single.details),
        isNot(contains('1234567890')),
      );
      // The delivery is back in the server's state
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.atCustomer);
      expect(w.store.pendingActions, isEmpty);
    });

    test('413 (nginx): split, nothing is lost', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      final List<QueuedAction> all = await pressOffline(
        <Future<QueuedAction> Function()>[
          () => w.store.pickedUp(d.uuid),
          () => w.store.arrived(d.uuid),
        ],
      );
      w.server.fault('/courier/sync', kind: FaultKind.status, status: 413);
      await w.store.syncNow();
      expect(applied(), ids(all));
      expect(w.store.issues, isEmpty);
    });

    test(
      'a single op refused without a word of the API is not thrown away',
      () async {
        final FakeDelivery d = w.server.addDelivery();
        await w.start();
        w.server.fault('/courier/sync', kind: FaultKind.status, status: 413);
        await w.store.pickedUp(d.uuid);
        await w.idle();
        expect(w.store.pendingActions, hasLength(1));
        expect(w.store.issues, isEmpty);
      },
    );
  });

  group('answers this build does not know', () {
    FakeResponse answer(RequestOptions o, String status, {String? reason}) {
      final Json data = w.server.fixtures.data('courier.sync');
      data['results'] = <Json>[
        for (final Object? op in (o.data! as Json)['ops']! as List<Object?>)
          <String, Object?>{
            'op_id': (op! as Json)['op_id'],
            'status': status,
            'reason': reason,
            'data': null,
            'delivery': null,
            'new_field': <String>['x'],
          },
      ];
      return FakeResponse(200, <String, Object?>{
        'success': true,
        'message': 'OK',
        'data': data,
      });
    }

    test('an unknown status keeps the action waiting, and after three answers '
        'it is shown instead of holding the queue for ever', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.override = (RequestOptions o) =>
          o.uri.path.endsWith('/courier/sync') ? answer(o, 'postponed') : null;
      await w.store.pickedUp(d.uuid);
      await w.idle();
      expect(w.store.pendingActions, hasLength(1));
      await w.store.syncNow();
      expect(w.store.pendingActions, hasLength(1));
      await w.store.syncNow();
      expect(w.store.pendingActions, isEmpty);
      expect(
        w.store.issues.single.outcome!.reason,
        SyncRejectReason.unknownStatus,
      );
    });

    test('an unknown reason is an issue with its code', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.server.override = (RequestOptions o) =>
          o.uri.path.endsWith('/courier/sync')
          ? answer(o, 'rejected', reason: 'moon_phase')
          : null;
      await w.store.pickedUp(d.uuid);
      await w.idle();
      final ActionOutcome o = w.store.issues.single.outcome!;
      expect(o.reason, SyncRejectReason.unknown);
      expect(o.reasonCode, 'moon_phase');
    });
  });

  test('when the disk refuses the answers the actions are sent again and the '
      'server says duplicate', () async {
    final FakeDelivery d = w.server.addDelivery();
    await w.start();
    final Completer<void> slow = Completer<void>();
    w.server.fault('/courier/sync', kind: FaultKind.slow, gate: slow);
    await w.store.pickedUp(d.uuid);
    w.disk.failNext.add(WriteFault.before);
    slow.complete();
    await w.idle();
    expect(w.store.pendingActions, hasLength(1));
    await w.store.syncNow();
    expect(w.store.pendingActions, isEmpty);
    expect(w.server.applied, hasLength(1));
  });

  test('actions waiting for more than 72 hours are reported once, still sent, '
      "and the server's too_old is an issue", () async {
    final FakeDelivery d = w.server.addDelivery();
    await w.start();
    await pressOffline(<Future<QueuedAction> Function()>[
      () => w.store.pickedUp(d.uuid),
    ]);
    w.server.offline = true;
    w.pass(const Duration(hours: 71));
    await w.store.refresh();
    expect(w.problems, isEmpty);
    w.pass(const Duration(hours: 2));
    await w.restart();
    await w.store.refresh();
    expect(w.problems.map((CourierProblem p) => p.kind), <String>[
      'stale_actions',
    ]);
    expect(w.problems.single.details['count'], 1);
    expect(jsonEncode(w.problems.single.details), isNot(contains(d.uuid)));
    await w.restart();
    expect(w.problems, hasLength(1));
    w.server.offline = false;
    // The first `me` after the start lets the sender go
    await w.store.refresh();
    await w.idle();
    expect(w.store.issues.single.outcome!.reason, SyncRejectReason.tooOld);
  });

  group('the clock', () {
    test('a phone 40 minutes ahead learns the skew from the sync answer and '
        'the times of the presses are right on the server', () async {
      w.phoneError = const Duration(minutes: 40);
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      final DateTime at = w.server.now;
      await pressOffline(<Future<QueuedAction> Function()>[
        () => w.store.pickedUp(d.uuid),
      ]);
      w.pass(const Duration(minutes: 25));
      await w.store.syncNow();
      expect(w.store.clock.skewMs, -const Duration(minutes: 40).inMilliseconds);
      expect(
        w.server.applied.single.occurredAt.difference(at).abs(),
        lessThan(const Duration(seconds: 2)),
      );
      expect(
        w.store.now().difference(w.server.now).abs(),
        lessThan(const Duration(seconds: 2)),
      );
    });

    test('the sync answer alone corrects it', () async {
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      w.phoneError = const Duration(minutes: -7);
      w.server.fault('/courier/me', times: -1);
      await w.store.pickedUp(d.uuid);
      await w.idle();
      expect(w.store.clock.skewMs, const Duration(minutes: 7).inMilliseconds);
      expect(jsonDecode(w.disk.docs['clock']!), <String, Object?>{
        'skew_ms': 420000,
      });
    });

    test('the clock is set between the press and the sending: the press keeps '
        'its own time', () async {
      w.phoneError = const Duration(hours: -5);
      final FakeDelivery d = w.server.addDelivery();
      await w.start();
      final DateTime at = w.server.now;
      await pressOffline(<Future<QueuedAction> Function()>[
        () => w.store.pickedUp(d.uuid),
      ]);
      w.pass(const Duration(minutes: 10));
      w.phoneError = Duration.zero;
      // The connection is back: the read brings the new skew, then the queue goes
      await w.store.refresh();
      await w.idle();
      expect(
        w.server.applied.single.occurredAt.difference(at).abs(),
        lessThan(const Duration(seconds: 2)),
      );
    });

    test(
      'the skew is known again after a restart without a connection',
      () async {
        w.phoneError = const Duration(minutes: 40);
        await w.start();
        w.server.offline = true;
        await w.restart();
        expect(
          w.store.now().difference(w.server.now).abs(),
          lessThan(const Duration(seconds: 2)),
        );
      },
    );
  });
}
