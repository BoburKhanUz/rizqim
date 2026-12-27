import 'dart:async';

import 'package:dio/dio.dart' show RequestOptions;
import 'package:fake_async/fake_async.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart' show RealtimeConfig;
import 'package:test/test.dart';

/// The live channel, the polling plan and the ETags.
void main() {
  late FakePartnerServer server;
  late FakePartnerLive live;
  late PartnerData data;

  void pass(FakeAsync async, Duration d) {
    for (int i = 0; i < d.inSeconds; i++) {
      server.advance(const Duration(seconds: 1));
      async.elapse(const Duration(seconds: 1));
    }
  }

  void settle(FakeAsync async) => async.elapse(const Duration(milliseconds: 1));

  /// A signed-in phone whose timers run.
  void phone(
    void Function(FakeAsync async) body, {
    bool connected = true,
    int staffId = 31,
  }) {
    fakeAsync((FakeAsync async) {
      server = FakePartnerServer();
      live = server.live()..connected = connected;
      data = server.data(live: live, timers: true);
      server.signIn(data, staffId: staffId);
      settle(async);
      expect(data.session.stage, SessionStage.ready);
      server.requests.clear();
      body(async);
      data.dispose();
      settle(async);
      expect(async.pendingTimers, isEmpty);
    });
  }

  List<RequestOptions> reads() =>
      server.requestsTo('/staff/alerts', method: 'GET');

  group('the channel', () {
    test('of the branch for a manager of one, of the store for the owner', () {
      phone((_) => expect(live.opened, <String>['private-branch.12']));
      phone(
        (_) => expect(live.opened, <String>['private-store.7']),
        staffId: 30,
      );
    });

    test('an order is heard at once', () {
      phone((FakeAsync async) {
        final FakeOrder order = server.addOrder();
        settle(async);
        expect(data.alarms.sounding.single.orderUuid, order.uuid);
        expect(data.orders.newOrders.single.uuid, order.uuid);
      });
    });

    test('accepted by somebody else: the sound stops by the event alone', () {
      phone((FakeAsync async) {
        final FakeOrder order = server.addOrder();
        settle(async);
        server
          ..fault('/staff/alerts', times: -1)
          ..acceptBy(order.uuid, 32);
        settle(async);
        expect(data.alarms.sounding, isEmpty);
      });
    });

    for (final FakeLiveMode mode in <FakeLiveMode>[
      FakeLiveMode.duplicate,
      FakeLiveMode.hold,
    ]) {
      test(
        'events that come ${mode.name == 'hold' ? 'late and in another '
                  'order' : 'twice'} end in the truth',
        () {
          phone((FakeAsync async) {
            live.mode = mode;
            final FakeOrder a = server.addOrder();
            final FakeOrder b = server.addOrder();
            settle(async);
            server.acceptBy(a.uuid, 32);
            settle(async);
            live.releaseHeld(reversed: true);
            settle(async);
            expect(data.alarms.open.single.orderUuid, b.uuid);
          });
        },
      );
    }

    test('a lost event is noticed by the next heartbeat', () {
      phone((FakeAsync async) {
        server.heartbeat();
        settle(async);
        live.mode = FakeLiveMode.drop;
        server.addOrder();
        settle(async);
        expect(data.alarms.open, isEmpty);
        // The first one may be ahead of an event on its way
        server.heartbeat();
        settle(async);
        pass(async, const Duration(seconds: 30));
        server.heartbeat();
        settle(async);
        expect(data.alarms.sounding, hasLength(1));
      });
    });

    test('a lost event is found by the poll, without any heartbeat', () {
      phone((FakeAsync async) {
        live.mode = FakeLiveMode.drop;
        server.addOrder();
        pass(async, const Duration(seconds: 59));
        expect(data.alarms.open, isEmpty);
        pass(async, const Duration(seconds: 2));
        expect(data.alarms.sounding, hasLength(1));
      });
    });

    test('closed at the sign-out', () {
      phone((FakeAsync async) {
        data.session.signOut();
        settle(async);
        expect(live.channel, isNull);
      });
    });
  });

  group('the polling plan', () {
    test('60 s with the live channel, 15 s without', () {
      phone((FakeAsync async) {
        pass(async, const Duration(minutes: 5));
        expect(reads().length, inInclusiveRange(4, 5));
        live.connected = false;
        server.requests.clear();
        pass(async, const Duration(minutes: 5));
        expect(reads().length, inInclusiveRange(19, 20));
      });
    });

    test('the connection comes back: read at once', () {
      phone((FakeAsync async) {
        server.addOrder();
        live.connected = true;
        settle(async);
        expect(data.alarms.sounding, hasLength(1));
      }, connected: false);
    });

    test('the server names other intervals; nonsense is cut to size', () {
      phone((FakeAsync async) {
        live.intervals = (
          live: const Duration(seconds: 30),
          poll: const Duration(seconds: 10),
        );
        pass(async, const Duration(seconds: 61));
        server.requests.clear();
        pass(async, const Duration(minutes: 2));
        expect(reads().length, 4);
      });
      ({Duration live, Duration poll})? of(int live, int fallback) =>
          partnerIntervals(
            RealtimeConfig.fromJson(<String, Object?>{
              'status': 'off',
              'live': false,
              'heartbeat_seconds': 30,
              'silence_seconds': 90,
              'poll_seconds': <String, Object?>{
                'live': live,
                'fallback': fallback,
              },
              'reverb': null,
            }),
          );
      expect(of(60, 15), (
        live: const Duration(seconds: 60),
        poll: const Duration(seconds: 15),
      ));
      expect(of(1, 1), (
        live: const Duration(seconds: 5),
        poll: const Duration(seconds: 5),
      ));
      expect(of(100000, 100000), (
        live: const Duration(seconds: 120),
        poll: const Duration(seconds: 30),
      ));
    });

    test('in the background only a push reads; back in front, at once', () {
      phone((FakeAsync async) {
        data.setForeground(false);
        server.addOrder();
        pass(async, const Duration(minutes: 5));
        expect(reads(), isEmpty);
        data.onPush(
          Map<Object?, Object?>.of(
            server.fixtures.fixture('push.ring')['data']!
                as Map<String, Object?>,
          ),
        );
        settle(async);
        expect(reads(), hasLength(1));
        expect(data.alarms.sounding, hasLength(1));
        data.setForeground(true);
        settle(async);
        expect(reads(), hasLength(2));
      }, connected: false);
    });

    test('after a failure soon again, and never later than the poll', () {
      phone((FakeAsync async) {
        server
          ..offline = true
          ..requests.clear();
        pass(async, const Duration(minutes: 10));
        expect(reads().length, greaterThanOrEqualTo(10 * 60 ~/ 16 - 4));
        server
          ..addOrder()
          ..offline = false;
        pass(async, const Duration(seconds: 16));
        expect(data.alarms.sounding, hasLength(1));
      });
    });

    void limited(String seconds) => server.fault(
      '/staff/alerts',
      kind: FaultKind.status,
      fixture: 'error.429.too_many_requests',
      headers: <String, String>{'retry-after': seconds},
    );

    // It was kept in full before (40 s here): a new order was not heard for as long as some limit said. The alarm waits
    // for nothing longer than the poll without a live channel, which is what the server's limits are made for
    test('Retry-After of a 429 is kept up to the poll, also against a burst '
        'of events', () {
      phone((FakeAsync async) {
        limited('40');
        server.addOrder();
        settle(async);
        for (int i = 0; i < 10; i++) {
          server.addOrder();
        }
        pass(async, const Duration(seconds: 14));
        expect(reads(), hasLength(1));
        pass(async, const Duration(seconds: 2));
        expect(reads(), hasLength(2));
        expect(data.alarms.open, hasLength(11));
      });
    });

    test('a shorter Retry-After is kept as it is', () {
      phone((FakeAsync async) {
        limited('9');
        server.addOrder();
        pass(async, const Duration(seconds: 8));
        expect(reads(), hasLength(1));
        pass(async, const Duration(seconds: 2));
        expect(reads(), hasLength(2));
      });
    });

    test('an event after the poll time is heard at once, whatever the '
        'Retry-After was', () {
      phone((FakeAsync async) {
        limited('3600');
        server.addOrder();
        pass(async, const Duration(seconds: 17));
        server.addOrder();
        settle(async);
        expect(data.alarms.open, hasLength(2));
      });
    });

    test('no live channel in the background; back in front, at once', () {
      phone((FakeAsync async) {
        data.setForeground(false);
        settle(async);
        expect(live.channel, isNull);
        // A push may read the bootstrap too: no socket for that either
        pass(async, const Duration(minutes: 6));
        data.onPush(<Object?, Object?>{'type': 'order_alert'});
        settle(async);
        expect(server.requestsTo('/bootstrap'), isNotEmpty);
        expect(live.channel, isNull);
        // It does not wait for a bootstrap that hangs
        final Completer<void> gate = Completer<void>();
        server.fault('/bootstrap', kind: FaultKind.slow, gate: gate);
        data.setForeground(true);
        settle(async);
        expect(live.channel, 'private-branch.12');
        gate.complete();
        settle(async);
        server.addOrder();
        settle(async);
        expect(data.alarms.sounding, hasLength(1));
      });
    });

    test('signed out in the background: no channel when it comes back', () {
      phone((FakeAsync async) {
        data
          ..setForeground(false)
          ..session.signOut();
        settle(async);
        data.setForeground(true);
        settle(async);
        expect(live.channel, isNull);
      });
    });
  });

  group('the ETag', () {
    test('nothing new costs a 304', () {
      phone((FakeAsync async) {
        server.notModified = 0;
        pass(async, const Duration(seconds: 61));
        expect(reads().last.headers['If-None-Match'], isNotNull);
        expect(server.notModified, greaterThanOrEqualTo(1));
      });
    });

    test('a wrong 304 hides an alarm for two minutes at most', () {
      phone((FakeAsync async) {
        live.connected = false;
        pass(async, const Duration(seconds: 16));
        server.override = (RequestOptions o) =>
            o.uri.path.endsWith('/staff/alerts') &&
                o.headers['If-None-Match'] != null
            ? const FakeResponse(304, null)
            : null;
        server.addOrder();
        pass(async, const Duration(seconds: 125));
        expect(data.alarms.sounding, hasLength(1));
      });
    });

    test('a page of a Wi-Fi is no answer: what is shown stays', () {
      phone((FakeAsync async) {
        server.addOrder();
        settle(async);
        server.fault('/staff', kind: FaultKind.html, status: 200, times: -1);
        pass(async, const Duration(minutes: 2));
        expect(data.alarms.sounding, hasLength(1));
        expect(data.orders.active, hasLength(1));
        expect(data.session.problem!.failure, ApiFailure.unexpected);
      });
    });
  });

  group('the alarm waits for nothing', () {
    test('it is read first, and also when the rest fails', () {
      phone((FakeAsync async) {
        server
          ..fault('/bootstrap', kind: FaultKind.status, times: -1)
          ..fault('/staff/orders', kind: FaultKind.status, times: -1)
          ..addOrder();
        settle(async);
        expect(data.alarms.sounding, hasLength(1));
        expect(data.orders.active, isEmpty);
        expect(data.orders.problem!.failure, ApiFailure.server);
      });
    });

    test('a list of orders that hangs does not hold up the next alarm', () {
      phone((FakeAsync async) {
        final Completer<void> gate = Completer<void>();
        server
          ..fault('/staff/orders', kind: FaultKind.slow, gate: gate, times: -1)
          ..addOrder();
        settle(async);
        expect(data.alarms.sounding, hasLength(1));
        server.addOrder();
        settle(async);
        expect(data.alarms.sounding, hasLength(2));
        // Nor the poll
        live.connected = false;
        settle(async);
        server.requests.clear();
        pass(async, const Duration(seconds: 61));
        expect(reads().length, inInclusiveRange(3, 5));
        // One list at a time, and the last word is a list asked for after the last event
        expect(server.requestsTo('/staff/orders'), isEmpty);
        server.faults.clear();
        gate.complete();
        settle(async);
        expect(data.orders.newOrders, hasLength(2));
        expect(data.session.problem, isNull);
      });
    });

    test('nor does it keep the next person waiting', () {
      phone((FakeAsync async) {
        final Completer<void> gate = Completer<void>();
        server.fault('/staff/orders', kind: FaultKind.slow, gate: gate);
        data.refresh();
        settle(async);
        data.session.signOut();
        settle(async);
        server
          ..addOrder()
          ..signIn(data, staffId: 32);
        settle(async);
        expect(data.orders.newOrders, hasLength(1));
        gate.complete();
        settle(async);
        expect(data.orders.newOrders, hasLength(1));
      });
    });

    test('the orders fail, the alarms do not: read again soon, and an event '
        'is not taken for seen', () {
      phone((FakeAsync async) {
        server
          ..fault('/staff/orders', kind: FaultKind.status, times: -1)
          ..addOrder();
        settle(async);
        expect(data.session.problem!.failure, ApiFailure.server);
        server
          ..faults.clear()
          ..requests.clear();
        pass(async, const Duration(seconds: 16));
        expect(reads(), hasLength(1));
        expect(data.orders.newOrders, hasLength(1));
        expect(data.session.problem, isNull);
      });
    });

    test('the till goes first: the phone rings 15 seconds later by itself', () {
      phone((FakeAsync async) {
        server.addOrder(tillFirst: true);
        settle(async);
        expect(data.alarms.open, hasLength(1));
        expect(data.alarms.sounding, isEmpty);
        final List<int> heard = <int>[];
        data.alarms.changes.listen(
          (_) => heard.add(data.alarms.sounding.length),
        );
        server.offline = true;
        pass(async, const Duration(seconds: 16));
        expect(heard.last, 1);
      });
    });

    test('the person hears an order only when nobody answered: silent for '
        'them until the 90th second, then their open app rings', () {
      phone((FakeAsync async) {
        // Somebody else of the branch is on "ring" with a phone that was tested
        server.devices['other'] = FakeDevice('other', 32, server.now)
          ..pushToken = 'push-of-nodira'
          ..readyAt = server.now;
        server.staff[31]!.modes[null] = 'escalation';
        server.addOrder();
        // Without the live channel: by the poll
        pass(async, const Duration(seconds: 16));
        expect(data.alarms.open, hasLength(1));
        expect(data.alarms.sounding, isEmpty);
        pass(async, const Duration(seconds: 73));
        expect(data.alarms.sounding, isEmpty);
        pass(async, const Duration(seconds: 16));
        expect(data.alarms.sounding, hasLength(1));
      }, connected: false);
    });

    test('"off" is silent while another phone may ring; where none can, the '
        'open app sounds', () {
      phone((FakeAsync async) {
        server.devices['other'] = FakeDevice('other', 32, server.now)
          ..pushToken = 'push-of-nodira';
        server.staff[31]!.modes[null] = 'off';
        server.addOrder();
        settle(async);
        expect(data.alarms.open, hasLength(1));
        expect(data.alarms.sounding, isEmpty);
        // No revision tells of it: the next read does
        server.devices['other']!.pushToken = null;
        pass(async, const Duration(seconds: 61));
        expect(data.alarms.sounding, hasLength(1));
      });
    });

    test('after ten minutes it stops, also without a connection', () {
      phone((FakeAsync async) {
        server.addOrder();
        settle(async);
        server.offline = true;
        pass(async, const Duration(minutes: 9, seconds: 58));
        expect(data.alarms.sounding, hasLength(1));
        pass(async, const Duration(seconds: 4));
        expect(data.alarms.sounding, isEmpty);
        server.offline = false;
        pass(async, const Duration(seconds: 16));
        expect(data.alarms.open, isEmpty);
        expect(data.orders.newOrders, hasLength(1), reason: 'the order waits');
      });
    });
  });

  group('only 403 is a refusal', () {
    for (final int status in <int>[400, 404, 409, 422, 426]) {
      test('$status on the alarms: they ring on, and it is said', () {
        phone((FakeAsync async) {
          server.addOrder();
          settle(async);
          server.fault(
            '/staff/alerts',
            kind: FaultKind.status,
            status: status,
            times: -1,
          );
          data.refresh();
          settle(async);
          expect(data.alarms.sounding, hasLength(1));
          expect(data.alarms.allowed, isTrue);
          expect(data.session.stage, SessionStage.ready);
          expect(data.session.problem!.statusCode, status);
          // Soon again, as after every failure
          server
            ..faults.clear()
            ..addOrder();
          pass(async, const Duration(seconds: 16));
          expect(data.alarms.sounding, hasLength(2));
          expect(data.session.problem, isNull);
        });
      });

      test('$status on the bootstrap: the same', () {
        phone((FakeAsync async) {
          server
            ..addOrder()
            ..fault(
              '/bootstrap',
              kind: FaultKind.status,
              status: status,
              times: -1,
            );
          data.refresh();
          settle(async);
          expect(data.session.stage, SessionStage.ready);
          expect(data.session.problem!.statusCode, status);
          expect(data.alarms.sounding, hasLength(1));
          expect(data.orders.active, hasLength(1));
          expect(live.channel, 'private-branch.12');
        });
      });
    }

    test('403 on the alarms empties them', () {
      phone((FakeAsync async) {
        server.addOrder();
        settle(async);
        server.staff[31]!.permissions = <String>{'orders.view'};
        data.refresh();
        settle(async);
        expect(data.alarms.open, isEmpty);
        expect(data.alarms.allowed, isFalse);
        expect(data.orders.active, hasLength(1));
        expect(data.session.problem, isNull);
      });
    });

    test('403 on the orders: nothing of them stays on the phone', () {
      phone((FakeAsync async) {
        final FakeOrder order = server.addOrder();
        settle(async);
        expect(data.orders.find(order.uuid), isNotNull);
        server.staff[31]!.permissions = <String>{'orders.manage'};
        data.refresh();
        settle(async);
        expect(data.orders.active, isEmpty);
        expect(data.orders.find(order.uuid), isNull);
        expect(data.orders.problem!.statusCode, 403);
        // The alarm is another right
        expect(data.alarms.sounding, hasLength(1));
        server.staff[31]!.permissions = FakePartnerServer.managerPermissions;
        data.refresh();
        settle(async);
        expect(data.orders.active, hasLength(1));
        expect(data.orders.problem, isNull);
      });
    });

    test('another failure of the orders takes nothing away', () {
      phone((FakeAsync async) {
        server.addOrder();
        settle(async);
        server.fault(
          '/staff/orders',
          kind: FaultKind.status,
          status: 404,
          times: -1,
        );
        data.refresh();
        settle(async);
        expect(data.orders.active, hasLength(1));
        expect(data.session.problem!.statusCode, 404);
      });
    });
  });

  test('a read asked for while one is running follows it', () {
    phone((FakeAsync async) {
      final Completer<void> gate = Completer<void>();
      server.fault('/staff/alerts', kind: FaultKind.stale, gate: gate);
      bool done = false;
      data.refresh().then((_) => done = true);
      settle(async);
      server.addOrder();
      settle(async);
      expect(reads(), hasLength(1));
      gate.complete();
      settle(async);
      expect(reads(), hasLength(2));
      expect(data.alarms.sounding, hasLength(1));
      expect(done, isTrue);
    });
  });
}
