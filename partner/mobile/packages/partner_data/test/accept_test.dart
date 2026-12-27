import 'dart:async';
import 'dart:math';

import 'package:dio/dio.dart' show RequestOptions;
import 'package:fake_async/fake_async.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:test/test.dart';

void main() {
  late FakePartnerServer server;
  late PartnerData data;
  late FakeOrder order;

  /// Time goes by on the phone and on the server, a second at a time.
  void pass(FakeAsync async, Duration d) {
    for (int i = 0; i < d.inSeconds; i++) {
      server.advance(const Duration(seconds: 1));
      async.elapse(const Duration(seconds: 1));
    }
  }

  /// Lets every answer that is ready arrive (Dio works with timers of no length).
  void settle(FakeAsync async) => async.elapse(const Duration(milliseconds: 1));

  /// A signed-in phone with one ringing order, in a time of its own.
  void phone(void Function(FakeAsync async) body, {bool timers = false}) {
    fakeAsync((FakeAsync async) {
      server = FakePartnerServer();
      data = server.data(timers: timers);
      order = server.addOrder();
      server.signIn(data);
      settle(async);
      expect(data.alarms.sounding, hasLength(1));
      body(async);
      data.dispose();
      settle(async);
      expect(async.pendingTimers, isEmpty);
    });
  }

  List<RequestOptions> sent() => server.requestsTo('/status');
  AcceptResult? resultOf(AcceptRun run, FakeAsync async) {
    AcceptResult? r;
    run.result.then((AcceptResult x) => r = x);
    settle(async);
    return r;
  }

  test('done at once: the alarm is over, the order is accepted', () {
    phone((FakeAsync async) {
      final AcceptRun run = data.orders.accept(order.uuid);
      expect(data.alarms.sounding, isEmpty, reason: 'quiet while it is sent');
      final AcceptResult r = resultOf(run, async)!;
      expect(r.outcome, AcceptOutcome.done);
      expect(r.by!.name, 'Ali');
      expect(data.alarms.open, isEmpty);
      expect(data.orders.find(order.uuid)!.status, OrderStatus.accepted);
      expect(sent(), hasLength(1));
      expect(
        (sent().single.data as Map<Object?, Object?>)['expect_status'],
        'new',
      );
      expect(data.orders.accepting(order.uuid), isNull);
    });
  });

  test('the connection comes back after 40 seconds: one key, one result', () {
    phone((FakeAsync async) {
      server.offline = true;
      final AcceptRun run = data.orders.accept(order.uuid);
      expect(
        data.orders.accept(order.uuid),
        same(run),
        reason: 'pressed twice',
      );
      final List<AcceptResult> results = <AcceptResult>[];
      run.result.then(results.add);
      pass(async, const Duration(seconds: 40));
      expect(results, isEmpty);
      expect(run.attempts, greaterThan(5));
      server.offline = false;
      pass(async, const Duration(seconds: 6));
      expect(results.single.outcome, AcceptOutcome.done);
      final Set<Object?> keys = <Object?>{
        for (final RequestOptions o in sent()) o.headers['Idempotency-Key'],
      };
      expect(keys, hasLength(1));
      expect(keys.single, isNotNull);
      final int before = sent().length;
      pass(async, const Duration(seconds: 90));
      expect(sent(), hasLength(before));
      expect(results, hasLength(1));
    });
  });

  test('the answer was lost: the repeat finds it accepted by me', () {
    phone((FakeAsync async) {
      server.fault('/status', kind: FaultKind.lostAnswer);
      final AcceptRun run = data.orders.accept(order.uuid);
      expect(resultOf(run, async), isNull);
      pass(async, const Duration(seconds: 2));
      expect(resultOf(run, async)!.outcome, AcceptOutcome.done);
      expect(order.history, hasLength(2), reason: 'accepted once');
    });
  });

  test('somebody else was first', () {
    phone((FakeAsync async) {
      server.offline = true;
      final AcceptRun run = data.orders.accept(order.uuid);
      pass(async, const Duration(seconds: 3));
      server
        ..acceptBy(order.uuid, 32)
        ..offline = false;
      pass(async, const Duration(seconds: 6));
      final AcceptResult r = resultOf(run, async)!;
      expect(r.outcome, AcceptOutcome.byOther);
      expect(r.by!.name, 'Nodira');
      expect(data.alarms.open, isEmpty);
    });
  });

  test('somebody else was first and it is being cooked already', () {
    phone((FakeAsync async) {
      server
        ..acceptBy(order.uuid, 32)
        ..move(order.uuid, OrderStatus.preparing, by: 32);
      final AcceptResult r = resultOf(data.orders.accept(order.uuid), async)!;
      expect(r.outcome, AcceptOutcome.byOther);
      expect(r.status, 'preparing');
      expect(data.orders.find(order.uuid)!.status, OrderStatus.preparing);
    });
  });

  for (final OrderStatus to in <OrderStatus>[
    OrderStatus.canceled,
    OrderStatus.rejected,
  ]) {
    test('it is ${to.wire} meanwhile', () {
      phone((FakeAsync async) {
        server.move(order.uuid, to, by: to == OrderStatus.rejected ? 32 : null);
        final AcceptResult r = resultOf(data.orders.accept(order.uuid), async)!;
        expect(r.outcome, AcceptOutcome.cancelled);
        expect(r.status, to.wire);
        expect(data.alarms.open, isEmpty);
      });
    });
  }

  test(
    'a minute without an answer: not known, and the alarm is heard again',
    () {
      phone((FakeAsync async) {
        server.offline = true;
        final AcceptRun run = data.orders.accept(order.uuid);
        pass(async, const Duration(seconds: 59));
        expect(resultOf(run, async), isNull);
        expect(data.alarms.sounding, isEmpty);
        pass(async, const Duration(seconds: 1));
        expect(resultOf(run, async)!.outcome, AcceptOutcome.unknown);
        expect(data.alarms.sounding, hasLength(1));
        final int before = sent().length;
        pass(async, const Duration(seconds: 60));
        expect(sent(), hasLength(before));
        // A new press is a new key
        server.offline = false;
        expect(
          resultOf(data.orders.accept(order.uuid), async)!.outcome,
          AcceptOutcome.done,
        );
        expect(
          sent().last.headers['Idempotency-Key'],
          isNot(sent().first.headers['Idempotency-Key']),
        );
      });
    },
  );

  test('a server that hangs gets a second request, not a frozen button', () {
    phone((FakeAsync async) {
      final Completer<void> gate = Completer<void>();
      server.fault('/status', kind: FaultKind.slow, gate: gate);
      final AcceptRun run = data.orders.accept(order.uuid);
      pass(async, const Duration(seconds: 14));
      expect(resultOf(run, async)!.outcome, AcceptOutcome.done);
      // The first one arrives after all: nothing changes
      gate.complete();
      settle(async);
      expect(order.history, hasLength(2));
    });
  });

  test('errors of the server and pages of a Wi-Fi are no result', () {
    phone((FakeAsync async) {
      server
        ..fault('/status', kind: FaultKind.status, status: 503)
        ..fault('/status', kind: FaultKind.html, status: 200)
        ..fault('/status', kind: FaultKind.html, status: 403);
      final AcceptRun run = data.orders.accept(order.uuid);
      pass(async, const Duration(seconds: 8));
      expect(resultOf(run, async)!.outcome, AcceptOutcome.done);
    });
  });

  test('429 is waited out', () {
    phone((FakeAsync async) {
      server.fault(
        '/status',
        kind: FaultKind.status,
        status: 429,
        fixture: 'error.429.too_many_requests',
        headers: const <String, String>{'retry-after': '20'},
      );
      final AcceptRun run = data.orders.accept(order.uuid);
      pass(async, const Duration(seconds: 19));
      expect(sent(), hasLength(1));
      pass(async, const Duration(seconds: 2));
      expect(resultOf(run, async)!.outcome, AcceptOutcome.done);
    });
  });

  test('a refusal is final and says why', () {
    phone((FakeAsync async) {
      server.staff[31]!.permissions = <String>{'orders.view'};
      final AcceptResult r = resultOf(data.orders.accept(order.uuid), async)!;
      expect(r.outcome, AcceptOutcome.refused);
      expect(r.error!.statusCode, 403);
      expect(sent(), hasLength(1));
    });
  });

  test('signed out while it is sent: the run ends, no request follows', () {
    phone((FakeAsync async) {
      server.offline = true;
      final AcceptRun run = data.orders.accept(order.uuid);
      pass(async, const Duration(seconds: 3));
      data.session.signOut();
      settle(async);
      expect(resultOf(run, async)!.outcome, AcceptOutcome.signedOut);
      server.offline = false;
      final int before = sent().length;
      pass(async, const Duration(seconds: 60));
      expect(sent(), hasLength(before));
      expect(order.status, OrderStatus.newOrder);
    });
  });

  test('a list that was under way does not bring the alarm back', () {
    phone((FakeAsync async) {
      final Completer<void> gate = Completer<void>();
      server
        ..fault('/staff/alerts', kind: FaultKind.stale, gate: gate)
        ..markChanged();
      data.refresh();
      settle(async);
      expect(
        resultOf(data.orders.accept(order.uuid), async)!.outcome,
        AcceptOutcome.done,
      );
      gate.complete();
      settle(async);
      expect(data.alarms.open, isEmpty);
      expect(data.orders.find(order.uuid)!.status, OrderStatus.accepted);
    });
  });

  // A line that loses requests and answers at random, and another manager who may be faster.
  for (final int seed in <int>[3, 11, 2027]) {
    test('a bad line always ends in one true result, seed $seed', () {
      final Random random = Random(seed);
      for (int round = 0; round < 40; round++) {
        phone((FakeAsync async) {
          final int losses = random.nextInt(9);
          for (int i = 0; i < losses; i++) {
            server.fault(
              '/status',
              kind: random.nextBool()
                  ? FaultKind.noAnswer
                  : FaultKind.lostAnswer,
            );
          }
          final int? rival = random.nextInt(3) == 0 ? random.nextInt(20) : null;
          final List<AcceptResult> results = <AcceptResult>[];
          data.orders.accept(order.uuid).result.then(results.add);
          for (int s = 0; s < 70; s++) {
            if (s == rival && order.status == OrderStatus.newOrder) {
              server.acceptBy(order.uuid, 32);
            }
            pass(async, const Duration(seconds: 1));
          }
          final AcceptResult r = results.single;
          final int? by = order.history.last.by;
          expect(r.outcome, switch (by) {
            31 => AcceptOutcome.done,
            32 => AcceptOutcome.byOther,
            _ => AcceptOutcome.unknown,
          }, reason: 'round $round');
          expect(order.history, hasLength(2));
          expect(data.alarms.open, isEmpty);
        });
      }
    });
  }
}
