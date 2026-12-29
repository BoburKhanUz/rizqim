import 'dart:convert';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:test/test.dart';

import 'support/world.dart';

/// The contract fixtures against the models and the requests the app sends.
void main() {
  final CourierFixtures fixtures = CourierFixtures();

  Delivery delivery(String name) => Delivery.fromJson(fixtures.data(name));

  /// Replaces every value of [j] in turn with something the contract never says and hands the result to [parse].
  void mangle(Json j, void Function(Json) parse) {
    const List<Object?> odd = <Object?>[
      null,
      'zzz',
      -1,
      1.5,
      true,
      <Object?>[1],
      <String, Object?>{'x': 1},
    ];
    void walk(Object? node) {
      final Iterable<Object> keys = switch (node) {
        final Map<String, Object?> m => m.keys.toList(),
        final List<Object?> l => List<int>.generate(l.length, (int i) => i),
        _ => const <Object>[],
      };
      for (final Object k in keys) {
        final dynamic at = node;
        final Object? was = at[k] as Object?;
        for (final Object? o in odd) {
          at[k] = o;
          parse(jsonDecode(jsonEncode(j)) as Json);
        }
        at[k] = was;
        walk(was);
      }
      if (node is Map<String, Object?>) {
        node['a_new_field'] = <Object?>[1];
        parse(jsonDecode(jsonEncode(j)) as Json);
        node.remove('a_new_field');
      }
    }

    walk(j);
    parse(<String, Object?>{});
  }

  test('every courier fixture of a delivery is read whole', () {
    for (final String name in fixtures.names.where(
      (String n) => n.startsWith('courier.delivery'),
    )) {
      if (fixtures.status(name) != 200) continue;
      final Json j = fixtures.data(name);
      final Delivery d = Delivery.fromJson(j);
      expect(d.state, isNot(DeliveryState.unknown), reason: name);
      expect(d.confirmation, isNot(ConfirmationMode.unknown), reason: name);
      expect(d.orderCode, isNotEmpty, reason: name);
      expect(d.payment.total, j['payment'] is Map ? '85000.00' : null);
      expect(d.times.assignedAt!.isUtc, isTrue);
      expect(d.toJson(), j, reason: name);
    }
  });

  test('what each stage of a delivery means', () {
    final Delivery offer = delivery('courier.delivery');
    expect(offer.state, DeliveryState.offered);
    expect(offer.customer, isNull);
    expect(offer.dropoff, isNotNull);
    expect(offer.offerExpiresAt, isNotNull);
    expect(offer.isOnTheWay, isFalse);

    final Delivery accepted = delivery('courier.delivery.accepted');
    expect(accepted.customer!.phone, startsWith('+998'));
    expect(accepted.payment.collectsCash, isTrue);

    expect(delivery('courier.delivery.at_customer').isOnTheWay, isTrue);

    final Delivery failed = delivery('courier.delivery.failed');
    expect(failed.fail!.canReturnAt!.isAfter(failed.fail!.failedAt!), isTrue);
    expect(failed.isOnTheWay, isTrue);

    final Delivery done = delivery('courier.delivery.delivered');
    expect(done.times.endedAt, isNotNull);
    expect(done.isOver, isTrue);

    final Delivery canceled = delivery('courier.delivery.canceled_return');
    expect(canceled.mustReturnFood, isTrue);
    expect(canceled.isOver, isFalse);
    expect(canceled.times.endedAt, isNotNull);
    expect(canceled.hasPersonalData, isFalse);

    final Delivery to = delivery('courier.delivery.handover_from');
    expect(to.isHandingOver, isTrue);
    expect(to.handover!.role, HandoverRole.to);
    expect(to.hasPersonalData, isFalse);
    final Delivery from = delivery('courier.delivery.handover_pending');
    expect(from.isHandingOver, isFalse);
    expect(from.handover!.role, HandoverRole.from);
    expect(from.handover!.phone, startsWith('+998'));
    expect(from.flags.handoverPending, isTrue);
  });

  test('food that was lost, and an older server that does not say so', () {
    final Json json = fixtures.data('courier.delivery.food_lost');
    final Delivery lost = Delivery.fromJson(json);
    expect(lost.state, DeliveryState.failed);
    expect(lost.foodLostAt, lost.times.returnedAt);
    expect(lost.foodLostAt, isNotNull);
    expect(lost.foodLostCharged, '75000.00');

    json
      ..remove('food_lost_at')
      ..remove('food_lost_charged');
    final Delivery before = Delivery.fromJson(json);
    expect(before.times.returnedAt, isNotNull);
    expect((before.foodLostAt, before.foodLostCharged), (null, null));
  });

  test('the lists', () {
    final DeliveryPage active = DeliveryPage.fromJson(
      fixtures.data('courier.deliveries.active'),
    );
    expect(active.rev, isNotEmpty);
    expect(active.deliveries, hasLength(3));
    expect(active.deliveries.where((Delivery d) => d.isOver), isEmpty);
    expect(
      active.deliveries.where((Delivery d) => d.mustReturnFood),
      hasLength(1),
    );
    final DeliveryPage history = DeliveryPage.fromJson(
      fixtures.data('courier.deliveries.history'),
    );
    expect(history.nextCursor, isNotNull);
    expect(history.rev, isNull);
    expect(history.deliveries.single.hasPersonalData, isFalse);
  });

  test('me: with and without a shift, on another phone, with tracking', () {
    final CourierMe me = CourierMe.fromJson(fixtures.data('courier.me'));
    expect(me.shift!.thisDevice, isTrue);
    expect(me.settings.offerMode, OfferMode.offer);
    expect(me.settings.failWaitS, 600);
    expect(me.settings.endShiftWithCash, EndShiftWithCash.warn);
    expect(me.serverTime, isNotNull);
    expect(
      CourierMe.fromJson(fixtures.data('courier.me.no_shift')).shift,
      isNull,
    );
    expect(
      CourierMe.fromJson(fixtures.data('courier.me.other_device'))
          .shift!
          .thisDevice,
      isFalse,
    );
    final CourierMe tracking = CourierMe.fromJson(
      fixtures.data('courier.me.tracking'),
    );
    expect(tracking.ingest, isNotNull);
    expect(tracking.gps, isNotNull);
    expect(tracking.cash, isNotNull);
  });

  test('no value of any answer can break the reading', () {
    var tried = 0;
    mangle(fixtures.data('courier.deliveries.active'), (Json j) {
      tried++;
      for (final Delivery d in DeliveryPage.fromJson(j).deliveries) {
        d
          ..isOver
          ..withoutPersonalData()
          ..toString();
      }
    });
    mangle(fixtures.data('courier.me.tracking'), (Json j) {
      tried++;
      CourierMe.fromJson(j);
    });
    mangle(fixtures.data('courier.sync'), (Json j) {
      tried++;
      SyncResponse.fromJson(j);
    });
    mangle(fixtures.data('courier.shift_start'), ShiftStartResult.fromJson);
    mangle(fixtures.data('courier.accept'), AcceptResult.fromJson);
    expect(tried, greaterThan(1000));
  });

  test('every rejection of the contract is known', () {
    final Set<SyncRejectReason> seen = <SyncRejectReason>{};
    for (final String name in fixtures.names.where(
      (String n) => n.startsWith('courier.sync.result.'),
    )) {
      for (final SyncResult r in SyncResponse.fromJson(
        fixtures.data(name),
      ).results) {
        expect(r.status, isNot(SyncStatus.unknown), reason: name);
        expect(r.reason, isNot(SyncRejectReason.unknown), reason: name);
        if (r.status == SyncStatus.rejected) {
          seen.add(r.reason!);
        } else {
          expect(r.reason, isNull);
        }
      }
    }
    // The three others are this app's own
    expect(SyncRejectReason.values.toSet().difference(seen), <SyncRejectReason>{
      SyncRejectReason.validation,
      SyncRejectReason.unknownStatus,
      SyncRejectReason.unknown,
    });
  });

  // The pushes: the app's test/push_center_test.dart (one class for them, `TaskPush`)
  test('every live event of the contract is known', () {
    for (final String name in fixtures.names) {
      final Json data =
          (fixtures.fixture(name)['data'] as Json?) ?? <String, Object?>{};
      if (name.startsWith('event.')) {
        expect(
          CourierLiveEvent.parse(
            fixtures.fixture(name)['event']! as String,
            data,
          ),
          isNot(isA<UnknownLiveEvent>()),
          reason: name,
        );
      }
    }
  });

  test('every refusal of the contract is read with its reason', () async {
    final World w = World();
    await w.start();
    final CourierApi api = w.store.api;
    for (final String name in fixtures.names) {
      final int status = fixtures.status(name);
      if (status < 400 ||
          // The staff's, the till's and the order's own routes: not the courier app's
          name.startsWith('dispatch.') ||
          name.startsWith('pos.') ||
          name.startsWith('order.') ||
          // The Kotlin tracker's route, not this client's: it goes by the status alone (nginx's own 429 and 503)
          name.startsWith('courier.locations.') ||
          name.startsWith('error.401')) {
        continue;
      }
      w.server.fault('/accept', kind: FaultKind.status, fixture: name);
      try {
        await api.accept('x', idempotencyKey: 'k');
        fail('$name was not refused');
      } on CourierApiException catch (e) {
        expect(e.statusCode, status, reason: name);
        expect(e.message, isNotEmpty, reason: name);
        final Object? reason = fixtures.data(name)['reason'];
        expect(e.reasonCode, reason, reason: name);
        expect(e.reason == RefusalReason.unknown, reason == null, reason: name);
        expect(e.failure, switch (status) {
          429 => ApiFailure.rateLimited,
          >= 500 => ApiFailure.server,
          _ => ApiFailure.refused,
        }, reason: name);
        if (status == 422 && reason == 'validation') {
          expect(e.errors, isNotEmpty);
        }
      }
    }
    await w.close();
  });

  test('a page that is not the API (a hotel Wi-Fi) is no answer', () async {
    final World w = World();
    final FakeDelivery d = w.server.addDelivery();
    await w.start();
    w.server.override = (RequestOptions _) =>
        const FakeResponse(200, '<html>Welcome</html>');
    await w.store.pickedUp(d.uuid);
    await w.idle();
    await w.store.refresh(unconditional: true);
    expect(w.store.refreshError!.failure, ApiFailure.unexpected);
    expect(w.store.deliveries, hasLength(1));
    expect(w.store.pendingActions, hasLength(1));
    w.server.override = null;
    await w.store.syncNow();
    expect(w.store.pendingActions, isEmpty);
    await w.close();
  });

  test('the bodies of the writes are the frozen ones', () async {
    final World w = World(shift: false);
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    final FakeDelivery e = w.server.addDelivery(state: 'offered');
    await w.start();
    Set<String> keys(Object? body) =>
        (body as Json? ?? const <String, Object?>{}).keys.toSet();
    Object? frozen(String name) =>
        (fixtures.fixture(name)['request']! as Json)['body'];

    await w.store.startShift(
      notificationsEnabled: true,
      at: const CourierPoint(41.2756, 69.2034, acc: 5),
    );
    expect(
      keys(w.requests('/shift/start').single.data),
      keys(frozen('courier.shift_start')),
    );
    await w.store.accept(d.uuid);
    expect(w.requests('/accept').single.data, frozen('courier.accept'));
    await w.store.decline(e.uuid, reason: 'too_far', note: 'uzoq');
    expect(
      keys(frozen('courier.decline'))
          .containsAll(keys(w.requests('/decline').single.data)),
      isTrue,
    );
    await w.store.endShift();
    expect(w.requests('/shift/end').single.data, frozen('courier.shift_end'));
    for (final RequestOptions o in w.server.requests) {
      expect(
        o.headers.containsKey('Idempotency-Key'),
        o.method == 'POST' && !o.uri.path.endsWith('/sync'),
        reason: o.uri.path,
      );
    }
    await w.close();
  });

  test(
    'the token of the location service is not in the copy on the disk',
    () async {
      final World w = World();
      await w.boot();
      final Json me = fixtures.data('courier.me.tracking');
      final String token = CourierMe.fromJson(me).ingest!.token;
      w.server.override = (RequestOptions o) =>
          o.uri.path.endsWith('/courier/me')
          ? FakeResponse(200, <String, Object?>{
              'success': true,
              'message': 'OK',
              'data': me,
            })
          : null;
      await w.signIn();
      expect(w.store.me!.ingest!.token, token);
      expect(w.disk.everything, isNot(contains(token)));
      await w.close();
    },
  );
}
