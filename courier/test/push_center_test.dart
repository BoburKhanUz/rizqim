import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/platform/notifications.dart';
import 'package:rizqim_courier/src/platform/push.dart';
import 'package:rizqim_courier/src/platform/push_center.dart';
import 'package:rizqim_courier/src/platform/push_payload.dart';
import 'package:rizqim_courier/src/platform/token_sync.dart';

const String _offers = 'offers_test_v1';
const String _plain = 'plain_test';
const String _delivery = '0198c0de-1111-7000-8000-000000000001';
const String _order = '5f0c7a52-8d1b-4a53-9a55-1c2f6f1a0001';

Map<String, String> _fixture(String name) {
  final Map<String, Object?> json = jsonDecode(
    File('../packages/api-spec/fixtures/courier/$name.json').readAsStringSync(),
  ) as Map<String, Object?>;
  return (json['data']! as Map<String, Object?>).map(
    (String k, Object? v) => MapEntry<String, String>(k, v! as String),
  );
}

class _World {
  _World({DateTime? now}) : now = now ?? DateTime.utc(2027, 1, 15, 9) {
    center = PushCenter(
      push: push,
      notifications: notifications,
      setup: const PushSetup(
        type: 'tasks_test',
        channels: <ChannelSpec>[
          ChannelSpec(
            id: _offers,
            nameKey: 'c.offers',
            descriptionKey: 'c.offers.d',
            ring: 'ring_test',
          ),
          ChannelSpec(
            id: _plain,
            nameKey: 'c.plain',
            descriptionKey: 'c.plain.d',
          ),
        ],
        ringingChannelId: _offers,
        plainChannelId: _plain,
        textPrefix: 'onboarding.push',
      ),
      text: (String key) => 'text:$key',
      clock: () => this.now,
    );
  }

  DateTime now;
  final FakePush push = FakePush();
  final FakeNotifications notifications = FakeNotifications();
  late final PushCenter center;

  Map<String, String> data(String fixture) =>
      Map<String, String>.of(_fixture(fixture))..['type'] = 'tasks_test';
}

void main() {
  group('payload', () {
    test('every push fixture of the contract is read', () {
      final Directory dir = Directory('../packages/api-spec/fixtures/courier');
      final List<File> files = dir
          .listSync()
          .whereType<File>()
          .where((File f) => f.uri.pathSegments.last.startsWith('push.'))
          .toList();
      expect(files.length, greaterThanOrEqualTo(8));
      for (final File file in files) {
        final Map<String, Object?> json =
            jsonDecode(file.readAsStringSync()) as Map<String, Object?>;
        final Map<String, Object?> data = json['data']! as Map<String, Object?>;
        final TaskPush? push = TaskPush.parse(data, type: 'courier_tasks');
        expect(push, isNotNull, reason: file.path);
        expect(push!.kind, isNot(TaskPushKind.unknown), reason: file.path);
        expect(push.event, data['event']);
        if (data.containsKey('delivery_uuid')) {
          expect(push.deliveryUuid, data['delivery_uuid']);
        }
      }
    });

    test('the offer carries its delivery, order and end', () {
      final TaskPush push = TaskPush.parse(
        _fixture('push.offer'),
        type: 'courier_tasks',
      )!;
      expect(push.kind, TaskPushKind.offer);
      expect(push.deliveryUuid, _delivery);
      expect(push.orderUuid, _order);
      expect(push.expiresAt, DateTime.utc(2027, 1, 15, 9, 3));
      expect(push.opens, PushOpens.delivery);
      expect(push.tag, 'delivery-$_delivery');
    });

    test('another type, no event, or an id that is not a UUID', () {
      expect(TaskPush.parse(_fixture('push.offer'), type: 'other'), isNull);
      expect(TaskPush.parse(<String, Object?>{'type': 't'}, type: 't'), isNull);
      final TaskPush odd = TaskPush.parse(<String, Object?>{
        'type': 't',
        'event': 'offer',
        'delivery_uuid': '../../etc',
        'expires_at': 'soon',
      }, type: 't')!;
      expect(odd.deliveryUuid, isNull);
      expect(odd.expiresAt, isNull);
      expect(odd.opens, PushOpens.list);
      final TaskPush later = TaskPush.parse(<String, Object?>{
        'type': 't',
        'event': 'something_new',
      }, type: 't')!;
      expect(later.kind, TaskPushKind.unknown);
      expect(later.opens, PushOpens.list);
    });

    test('where a tap leads', () {
      PushOpens of(String event) => TaskPush.parse(<String, Object?>{
        'type': 't',
        'event': event,
        'delivery_uuid': _delivery,
      }, type: 't')!.opens;
      expect(of('offer'), PushOpens.delivery);
      expect(of('assigned'), PushOpens.delivery);
      expect(
        of('canceled'),
        PushOpens.delivery,
        reason: 'the food may have to go back',
      );
      expect(of('return_food'), PushOpens.delivery);
      expect(
        of('released'),
        PushOpens.list,
        reason: 'no longer this courier\'s order',
      );
      expect(of('reassigned'), PushOpens.list);
      expect(of('cash_received'), PushOpens.cash);
      expect(of('cash_paid_out'), PushOpens.cash);
      expect(of('shift_ended'), PushOpens.shift);
      expect(of('location_lost'), PushOpens.shift);
      expect(of('session_revoked'), PushOpens.signIn);
    });
  });

  group('channels', () {
    test('created at start, with the ring on the offers channel only, also with push off', () async {
      final _World w = _World();
      w.push.on = false;
      await w.center.start();
      expect(w.notifications.created.map((ChannelSpec c) => c.id), <String>[
        _offers,
        _plain,
      ]);
      expect(w.notifications.createdNames[_offers], 'text:c.offers');
      expect(w.notifications.created.first.ring, 'ring_test');
      expect(w.notifications.created.last.ring, isNull);
    });
  });

  group('app in front', () {
    test('an offer is shown on the offers channel, with the server\'s words, until it ends', () async {
      final _World w = _World();
      await w.center.start();
      final List<TaskPush> events = <TaskPush>[];
      w.center.events.listen(events.add);
      w.push.receive(
        IncomingPush(
          data: w.data('push.offer'),
          title: 'Yangi buyurtma #A-17',
          body: 'Chilonzor filiali',
          channelId: _offers,
        ),
      );
      await pumpEventQueue();
      expect(events.single.kind, TaskPushKind.offer);
      final Notice shown = w.notifications.active.values.single;
      expect(shown.tag, 'delivery-$_delivery');
      expect(shown.channelId, _offers);
      expect(shown.title, 'Yangi buyurtma #A-17');
      expect(shown.body, 'Chilonzor filiali');
      expect(shown.timeout, const Duration(minutes: 3));
      expect(shown.payload['delivery_uuid'], _delivery);
    });

    test(
      'the second push of the same offer updates the one notification',
      () async {
        final _World w = _World();
        await w.center.start();
        w.push.receive(
          IncomingPush(data: w.data('push.offer'), title: 'a', body: 'b'),
        );
        await pumpEventQueue();
        w.now = w.now.add(const Duration(seconds: 90));
        w.push.receive(
          IncomingPush(data: w.data('push.offer'), title: 'a', body: 'b'),
        );
        await pumpEventQueue();
        expect(w.notifications.active, hasLength(1));
        expect(w.notifications.shown, hasLength(2));
        expect(
          w.notifications.active.values.single.timeout,
          const Duration(seconds: 90),
        );
      },
    );

    test(
      'an offer that is already over is not shown, and removes what was shown',
      () async {
        final _World w = _World();
        await w.center.start();
        w.push.receive(
          IncomingPush(data: w.data('push.offer'), title: 'a', body: 'b'),
        );
        await pumpEventQueue();
        w.now = DateTime.utc(2027, 1, 15, 9, 3, 1);
        w.push.receive(
          IncomingPush(data: w.data('push.offer'), title: 'a', body: 'b'),
        );
        await pumpEventQueue();
        expect(w.notifications.active, isEmpty);
      },
    );

    test('released, canceled, reassigned: the ringing notification goes, a quiet one says why', () async {
      for (final String fixture in <String>[
        'push.released',
        'push.canceled',
        'push.reassigned',
      ]) {
        final _World w = _World();
        await w.center.start();
        w.push.receive(
          IncomingPush(data: w.data('push.offer'), title: 'a', body: 'b'),
        );
        await pumpEventQueue();
        w.push.receive(
          IncomingPush(
            data: w.data(fixture),
            title: 'Buyurtma #A-17',
            body: 'x',
            channelId: _plain,
          ),
        );
        await pumpEventQueue();
        expect(w.notifications.active, hasLength(1), reason: fixture);
        final Notice left = w.notifications.active.values.single;
        expect(left.channelId, _plain, reason: fixture);
        expect(left.tag, 'delivery-$_delivery');
        expect(left.timeout, isNull);
      }
    });

    test('a channel the app does not have falls back by the event; no words from the server: the app\'s own', () async {
      final _World w = _World();
      await w.center.start();
      w.push.receive(
        IncomingPush(data: w.data('push.assigned'), channelId: 'made_up'),
      );
      w.push.receive(IncomingPush(data: w.data('push.shift_ended')));
      await pumpEventQueue();
      final Notice assigned = w.notifications.active['delivery-$_delivery']!;
      expect(assigned.channelId, _offers);
      expect(assigned.title, 'text:onboarding.push.assigned.title');
      expect(assigned.body, 'text:onboarding.push.assigned.body');
      final Notice ended = w.notifications.active['event-shift_ended']!;
      expect(ended.channelId, _plain);
    });

    test('the screen shows the offer itself: no notification, the event still arrives', () async {
      final _World w = _World();
      await w.center.start();
      final List<TaskPush> seen = <TaskPush>[];
      w.center.inApp = (TaskPush push) {
        seen.add(push);
        return push.kind == TaskPushKind.offer;
      };
      w.push.receive(
        IncomingPush(data: w.data('push.offer'), title: 'a', body: 'b'),
      );
      w.push.receive(
        IncomingPush(data: w.data('push.shift_ended'), title: 'a', body: 'b'),
      );
      await pumpEventQueue();
      expect(seen, hasLength(2));
      expect(w.notifications.active.keys, <String>['event-shift_ended']);
    });

    test('a push of another type, or one that cannot be read, shows nothing and breaks nothing', () async {
      final _World w = _World();
      await w.center.start();
      w.push.receive(
        const IncomingPush(
          data: <String, String>{'type': 'order_updates', 'event': 'offer'},
        ),
      );
      w.push.receive(const IncomingPush(data: <String, String>{}));
      w.notifications.fail = true;
      w.push.receive(IncomingPush(data: w.data('push.offer')));
      await pumpEventQueue();
      expect(w.notifications.active, isEmpty);
    });

    test(
      'nothing but the push\'s own words and ids can reach a notification',
      () async {
        // The lock screen shows these notifications whole: the center has no way to put a name, a phone or an
        // address there, because it never sees a delivery, only the push
        final _World w = _World();
        await w.center.start();
        w.push.receive(
          IncomingPush(
            data: w.data('push.offer')..['customer_phone'] = '+998901112233',
            title: 'Yangi buyurtma #A-17',
            body: 'Chilonzor filiali',
          ),
        );
        await pumpEventQueue();
        final Notice shown = w.notifications.active.values.single;
        expect('${shown.title} ${shown.body}', isNot(contains('+998')));
        expect(shown.payload.keys.toSet(), <String>{
          'type',
          'event',
          'delivery_uuid',
          'order_uuid',
          'expires_at',
        });
      },
    );
  });

  group('removal', () {
    test('a delivery that ended is cleared, whoever posted its notification and under whatever tag', () async {
      final _World w = _World();
      await w.center.start();
      // posted by the push library while the app was closed: the server's tag, not ours
      w.notifications.active['srv:$_delivery'] = const Notice(
        tag: 'srv:$_delivery',
        channelId: _offers,
        title: 't',
        body: 'b',
      );
      w.notifications.active['delivery-other'] = const Notice(
        tag: 'delivery-other',
        channelId: _offers,
        title: 't',
        body: 'b',
      );
      await w.center.clearDelivery(_delivery);
      expect(w.notifications.active.keys, <String>['delivery-other']);
      await w.center.clearAll();
      expect(w.notifications.active, isEmpty);
    });

    test('released: what the push library posted under its own tag goes too, also when a screen shows the news', () async {
      final _World w = _World();
      await w.center.start();
      w.center.inApp = (TaskPush push) => true;
      w.notifications.active['srv:$_delivery'] = const Notice(
        tag: 'srv:$_delivery',
        channelId: _offers,
        title: 't',
        body: 'b',
      );
      w.push.receive(IncomingPush(data: w.data('push.released')));
      await pumpEventQueue();
      expect(w.notifications.active, isEmpty);
    });
  });

  group('offers that ended while the app was closed', () {
    Notice notice(String uuid, {String channel = _offers}) => Notice(
      tag: 'delivery-$uuid',
      channelId: channel,
      title: 't',
      body: 'b',
    );
    const String second = '0198c0de-1111-7000-8000-000000000002';
    const String third = '0198c0de-1111-7000-8000-000000000003';

    test('what the server no longer lists is removed; what came during the read stays', () async {
      final _World w = _World();
      await w.center.start();
      final Map<String, Notice> active = w.notifications.active;
      active['delivery-$_delivery'] = notice(_delivery);
      active['delivery-$second'] = notice(second);
      active['delivery-$third'] = notice(third, channel: _plain);
      await w.center.clearEnded(() async {
        // a new offer arrives while the list is being read: the answer does not know it yet
        active['delivery-0198c0de-1111-7000-8000-000000000009'] = notice(
          '0198c0de-1111-7000-8000-000000000009',
        );
        return <String>{second.toUpperCase()};
      });
      expect(active.keys, <String>[
        'delivery-$second',
        'delivery-$third',
        'delivery-0198c0de-1111-7000-8000-000000000009',
      ]);
    });

    test('a list that could not be read removes nothing', () async {
      final _World w = _World();
      await w.center.start();
      w.notifications.active['delivery-$_delivery'] = notice(_delivery);
      await w.center.clearEnded(() async => null);
      await w.center.clearEnded(() async => throw StateError('offline'));
      expect(w.notifications.active, hasLength(1));
    });
  });

  group('taps', () {
    test(
      'a tap with the app killed is kept until somebody takes it, once',
      () async {
        final _World w = _World();
        w.push.initialMessage = IncomingPush(data: w.data('push.offer'));
        await w.center.start();
        final TaskPush? tap = w.center.takePendingTap();
        expect(tap!.deliveryUuid, _delivery);
        expect(tap.opens, PushOpens.delivery);
        expect(w.center.takePendingTap(), isNull);
      },
    );

    test(
      'a tap on a notification the app posted itself, with the app killed',
      () async {
        final _World w = _World();
        w.notifications.launchPayload = w.data('push.assigned');
        await w.center.start();
        expect(w.center.takePendingTap()!.kind, TaskPushKind.assigned);
      },
    );

    test(
      'taps while the app runs reach the listener; without one they wait',
      () async {
        final _World w = _World();
        await w.center.start();
        w.push.open(IncomingPush(data: w.data('push.return_food')));
        await pumpEventQueue();
        expect(w.center.takePendingTap()!.kind, TaskPushKind.returnFood);

        final List<TaskPush> taps = <TaskPush>[];
        w.center.taps.listen(taps.add);
        w.notifications.tap(w.data('push.offer'));
        w.push.open(const IncomingPush(data: <String, String>{'type': 'else'}));
        await pumpEventQueue();
        expect(taps.single.kind, TaskPushKind.offer);
        expect(
          w.center.takePendingTap(),
          isNull,
          reason: 'delivered to the listener',
        );
      },
    );

    test('a tap removes the notification it came from', () async {
      final _World w = _World();
      await w.center.start();
      w.push.receive(
        IncomingPush(data: w.data('push.offer'), title: 'a', body: 'b'),
      );
      await pumpEventQueue();
      w.notifications.tap(w.data('push.offer'));
      await pumpEventQueue();
      expect(w.notifications.active, isEmpty);
    });
  });

  group('token', () {
    test('uploaded at start, changed or not', () async {
      final FakePush push = FakePush()..currentToken = 'token-1';
      final FakeTokenTarget target = FakeTokenTarget();
      final TokenSync sync = TokenSync(push: push, target: target);
      await sync.start();
      expect(target.uploads, <String>['token-1']);
      expect(sync.sent, isTrue);
    });

    test('rotation while the app runs is uploaded at once', () async {
      final FakePush push = FakePush()..currentToken = 'token-1';
      final FakeTokenTarget target = FakeTokenTarget();
      final TokenSync sync = TokenSync(push: push, target: target);
      await sync.start();
      push.rotate('token-2');
      await pumpEventQueue();
      expect(target.uploads, <String>['token-1', 'token-2']);
    });

    test('on resume: only when it is not the one the server has', () async {
      final FakePush push = FakePush()..currentToken = 'token-1';
      final FakeTokenTarget target = FakeTokenTarget();
      final TokenSync sync = TokenSync(push: push, target: target);
      await sync.start();
      await sync.resumed();
      expect(target.uploads, hasLength(1));
      push.currentToken = 'token-2';
      await sync.resumed();
      expect(target.uploads, <String>['token-1', 'token-2']);
    });

    test('not signed in: nothing is sent; after the sign-in it is', () async {
      final FakePush push = FakePush()..currentToken = 'token-1';
      final FakeTokenTarget target = FakeTokenTarget()..ready = false;
      final TokenSync sync = TokenSync(push: push, target: target);
      await sync.start();
      expect(target.uploads, isEmpty);
      target.ready = true;
      await sync.sessionChanged();
      expect(target.uploads, <String>['token-1']);
      // another sign-in on the same phone: the server must be told again
      await sync.sessionChanged();
      expect(target.uploads, hasLength(2));
    });

    test('a failed upload is tried again on the next resume; push off sends nothing', () async {
      final FakePush push = FakePush()..currentToken = 'token-1';
      final FakeTokenTarget target = FakeTokenTarget()..fail = true;
      final TokenSync sync = TokenSync(push: push, target: target);
      await sync.start();
      expect(sync.sent, isFalse);
      target.fail = false;
      await sync.resumed();
      expect(target.uploads, <String>['token-1']);

      final FakeTokenTarget none = FakeTokenTarget();
      final TokenSync off = TokenSync(push: const DisabledPush(), target: none);
      await off.start();
      await off.resumed();
      expect(none.uploads, isEmpty);
    });
  });
}
