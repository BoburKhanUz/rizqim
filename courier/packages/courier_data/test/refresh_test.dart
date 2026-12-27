import 'dart:async';
import 'dart:math';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:fake_async/fake_async.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

import 'support/fake_socket.dart';
import 'support/world.dart';

/// Moves the server's, the phone's and the timers' clock together.
void pass(FakeAsync async, World w, Duration d) {
  const Duration step = Duration(milliseconds: 500);
  for (Duration left = d; left > Duration.zero; left -= step) {
    w.pass(step);
    async.elapse(step);
  }
}

void main() {
  /// The store with its real timers on a fake clock.
  void run(
    void Function(FakeAsync async, World w) body, {
    bool live = false,
    void Function(World w)? before,
  }) => fakeAsync((FakeAsync async) {
    final World w = World(timers: true)..withLive = live;
    before?.call(w);
    unawaited(() async {
      await w.boot();
      if (live) w.live.connected = true;
      await w.client.auth.signInUser(
        w.server.session(sardor, deviceUuid: w.device),
      );
      await w.store.signIn();
    }());
    async.elapse(Duration.zero);
    expect(w.store.session, CourierSession.active);
    w.server.requests.clear();
    body(async, w);
    unawaited(w.close());
    async.flushMicrotasks();
    expect(async.pendingTimers, isEmpty, reason: 'nothing runs after dispose');
  });

  int lists(World w) => w.requests('/courier/deliveries').length;

  group('the timer', () {
    test('reads every 15 s without the live channel', () {
      run((FakeAsync async, World w) {
        pass(async, w, const Duration(minutes: 5));
        expect(lists(w), inInclusiveRange(19, 21));
      });
    });

    test('and every 60 s with it', () {
      run((FakeAsync async, World w) {
        expect(w.store.isLive, isTrue);
        pass(async, w, const Duration(minutes: 5));
        expect(lists(w), inInclusiveRange(4, 6));
      }, live: true);
    });

    test(
      'the channel goes down: 15 s at once; it comes up: a read at once',
      () {
        run((FakeAsync async, World w) {
          w.live.connected = false;
          pass(async, w, const Duration(seconds: 61));
          expect(lists(w), inInclusiveRange(4, 5));
          w.server.requests.clear();
          w.live.connected = true;
          async.elapse(Duration.zero);
          expect(lists(w), 1);
          pass(async, w, const Duration(seconds: 55));
          expect(lists(w), 1);
        }, live: true);
      },
    );

    test(
      'goes without If-None-Match at least every 110 s or so, otherwise with '
      'the ETag and a 304',
      () {
        run((FakeAsync async, World w) {
          w.server.addDelivery();
          pass(async, w, const Duration(minutes: 10));
          final List<bool> bare = <bool>[
            for (final RequestOptions o in w.requests('/courier/deliveries'))
              o.headers['If-None-Match'] == null,
          ];
          expect(bare.where((bool b) => !b).length, greaterThan(30));
          var since = 0;
          for (final bool b in bare) {
            since = b ? 0 : since + 1;
            expect(since * 15, lessThanOrEqualTo(125));
          }
          expect(w.server.notModified, greaterThan(30));
          expect(w.store.deliveries, hasLength(1));
        });
      },
    );

    test('stops in the background and reads at once in front', () {
      run((FakeAsync async, World w) {
        w.store.setForeground(false);
        pass(async, w, const Duration(minutes: 10));
        expect(w.server.requests, isEmpty);
        w.server.addDelivery();
        w.store.setForeground(true);
        async.elapse(Duration.zero);
        expect(w.store.deliveries, hasLength(1));
      });
    });

    test('a push in the background still reads', () {
      run((FakeAsync async, World w) {
        w.store.setForeground(false);
        final FakeDelivery d = w.server.addDelivery();
        w.store.onPush('assigned');
        async.elapse(Duration.zero);
        expect(w.store.delivery(d.uuid), isNotNull);
        w.server.requests.clear();
        pass(async, w, const Duration(minutes: 10));
        expect(w.server.requests, isEmpty, reason: 'and starts no timer');
      });
    });

    test('backs off while there is no connection, then goes on', () {
      run((FakeAsync async, World w) {
        w.server.offline = true;
        pass(async, w, const Duration(minutes: 10));
        expect(lists(w), inInclusiveRange(10, 22));
        expect(w.store.refreshError!.failure, ApiFailure.network);
        w.server.offline = false;
        pass(async, w, const Duration(seconds: 95));
        expect(w.store.refreshError, isNull);
        w.server.requests.clear();
        pass(async, w, const Duration(minutes: 1));
        expect(lists(w), inInclusiveRange(3, 5));
      });
    });

    test('a 429 is honoured, whatever the events say', () {
      run((FakeAsync async, World w) {
        w.server.fault(
          '/courier/deliveries',
          kind: FaultKind.status,
          fixture: 'error.429.too_many_requests',
          headers: <String, String>{'Retry-After': '40'},
        );
        pass(async, w, const Duration(seconds: 61));
        final int before = lists(w);
        for (var i = 0; i < 30; i++) {
          w.server.addDelivery();
          pass(async, w, const Duration(seconds: 1));
        }
        expect(lists(w), before);
        pass(async, w, const Duration(seconds: 30));
        expect(w.store.deliveries, hasLength(30));
      }, live: true);
    });

    test('ends with the session', () {
      run((FakeAsync async, World w) {
        w.server.revoke(sardor);
        pass(async, w, const Duration(seconds: 20));
        expect(w.store.session, CourierSession.expired);
        w.server.requests.clear();
        pass(async, w, const Duration(minutes: 10));
        expect(w.server.requests, isEmpty);
      });
    });

    test('an error thrown while the answer is taken does not end it', () {
      final List<Object> errors = <Object>[];
      fakeAsync((FakeAsync async) {
        runZonedGuarded(() {
          var reads = 0;
          final CourierRefresher r = CourierRefresher(
            read: ({required bool unconditional}) async {
              if (++reads == 1) throw StateError('a mistake');
              return const RefreshResult.ok();
            },
            isLive: () => false,
            random: Random(1),
            clock: () => DateTime.utc(2027).add(async.elapsed),
          )..start();
          async.elapse(const Duration(minutes: 1));
          expect(reads, greaterThan(3));
          r.stop();
        }, (Object e, StackTrace _) => errors.add(e));
      });
      expect(errors, hasLength(1));
    });

    test('the sending goes on by itself after a failure', () {
      run((FakeAsync async, World w) {
        final FakeDelivery d = w.server.addDelivery();
        async.elapse(Duration.zero);
        w.server.fault('/courier/sync', kind: FaultKind.status, times: 3);
        unawaited(w.store.pickedUp(d.uuid));
        pass(async, w, const Duration(seconds: 1));
        expect(w.store.pendingActions, hasLength(1));
        pass(async, w, const Duration(seconds: 25));
        expect(w.store.pendingActions, isEmpty);
        expect(w.batches, hasLength(4));
      });
    });
  });

  group('live events', () {
    test('an event reads at once; a repeated one changes nothing', () {
      run((FakeAsync async, World w) {
        w.live.mode = FakeLiveMode.duplicate;
        final FakeDelivery d = w.server.addDelivery(state: 'offered');
        async.elapse(Duration.zero);
        expect(w.store.offers.single.uuid, d.uuid);
        expect(lists(w), lessThanOrEqualTo(2));
      }, live: true);
    });

    test('late and in the wrong order: the server is asked, the state is never '
        "the event's", () {
      run((FakeAsync async, World w) {
        final FakeDelivery d = w.server.addDelivery();
        async.elapse(Duration.zero);
        w.live.mode = FakeLiveMode.hold;
        w.server
          ..cancel(d.uuid)
          ..addDelivery();
        final FakeDelivery e = w.server.addDelivery(state: 'picked_up');
        w.server.cancel(e.uuid);
        w.live.releaseHeld(reversed: true);
        async.elapse(Duration.zero);
        expect(w.store.delivery(d.uuid), isNull);
        expect(w.store.deliveries, hasLength(2));
        expect(w.store.delivery(e.uuid)!.mustReturnFood, isTrue);
      }, live: true);
    });

    test('lost: the next poll finds it', () {
      run((FakeAsync async, World w) {
        w.live.mode = FakeLiveMode.drop;
        w.server.addDelivery();
        pass(async, w, const Duration(seconds: 61));
        expect(w.store.deliveries, hasLength(1));
      }, live: true);
    });

    test('a burst is folded into one more read', () {
      run((FakeAsync async, World w) {
        for (var i = 0; i < 20; i++) {
          w.server.addDelivery();
        }
        async.elapse(Duration.zero);
        expect(w.store.deliveries, hasLength(20));
        expect(lists(w), lessThanOrEqualTo(2));
      }, live: true);
    });

    test('an event of an unknown kind is a reason to read', () {
      run((FakeAsync async, World w) {
        w.live.push(CourierLiveEvent.parse('courier.rained', null));
        async.elapse(Duration.zero);
        expect(lists(w), 1);
        expect(w.requests('/courier/me'), hasLength(1));
      }, live: true);
    });
  });

  test(
    'the Reverb channel: live only when subscribed, only its own events',
    () {
      fakeAsync((FakeAsync async) {
        final FakeRealtimeServer server = FakeRealtimeServer();
        final List<String> authorized = <String>[];
        final PusherClient client = PusherClient(
          uri: Uri.parse('ws://reverb.fake/app/x'),
          connector: server.connect,
          authorize: (String socketId, String channel) async {
            authorized.add(channel);
            return 'x:y';
          },
        );
        final PusherCourierLive live = PusherCourierLive(client);
        final List<bool> changes = <bool>[];
        final List<CourierLiveEvent> events = <CourierLiveEvent>[];
        live.liveChanges.listen(changes.add);
        live.events.listen(events.add);

        live.open(41);
        async.flushMicrotasks();
        server.last.establish();
        async.flushMicrotasks();
        expect(authorized, <String>['private-courier.41']);
        expect(live.isLive, isFalse);
        server.last.push(
          'pusher_internal:subscription_succeeded',
          channel: 'private-courier.41',
        );
        async.flushMicrotasks();
        expect(live.isLive, isTrue);
        server.last
          ..push(
            'delivery.updated',
            channel: 'private-courier.41',
            data: <String, Object?>{
              'delivery_uuid': 'd',
              'state': 'picked_up',
              'version': 3,
            },
          )
          ..push('delivery.updated', channel: 'private-courier.42');
        async.flushMicrotasks();
        final DeliveryChangedEvent e = events.single as DeliveryChangedEvent;
        expect(e.version, 3);
        expect(e.state, DeliveryState.pickedUp);

        server.last.drop();
        async.flushMicrotasks();
        expect(live.isLive, isFalse);
        expect(changes, <bool>[true, false]);

        // Another courier signs in at once
        unawaited(live.close());
        live.open(42);
        async.elapse(const Duration(seconds: 1));
        server.last.establish();
        async.flushMicrotasks();
        expect(authorized.last, 'private-courier.42');
        unawaited(live.close());
        unawaited(live.dispose());
        unawaited(client.dispose());
        async.flushMicrotasks();
        expect(async.pendingTimers, isEmpty);
      });
    },
  );
}
