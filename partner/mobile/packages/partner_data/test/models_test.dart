import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:test/test.dart';

void main() {
  final PartnerFixtures fixtures = PartnerFixtures();

  /// Every string of a JSON value replaced by one no build knows, numbers and flags kept.
  Object? strange(Object? v) => switch (v) {
    final Map<String, Object?> m => <String, Object?>{
      for (final MapEntry<String, Object?> e in m.entries)
        e.key: strange(e.value),
    },
    final List<Object?> l => l.map(strange).toList(),
    String() => 'from_the_future',
    _ => v,
  };

  test("the refusals of a courier's cash limit are read", () {
    final PartnerFixtures courier = PartnerFixtures.courier();
    final List<String> names = <String>[
      for (final String n in courier.names)
        if (RegExp(r'409\.cash_limit').hasMatch(n)) n,
    ];
    expect(names, contains('order.status.409.cash_limit'));
    for (final String name in names) {
      final Map<String, Object?> body = courier.response(name);
      final Map<String, Object?> data = courier.data(name);
      PartnerException read(Map<String, Object?> data) =>
          PartnerException.fromResponse(
            Response<Object?>(
              requestOptions: RequestOptions(),
              statusCode: courier.status(name),
              data: <String, Object?>{...body, 'data': data},
            ),
          );
      final PartnerException e = read(data);
      expect(e.failure, ApiFailure.refused, reason: name);
      expect(e.reason, PartnerRefusal.cashLimit, reason: name);
      expect(e.cashDue, data['due'], reason: name);
      expect(e.assignFirst, data['assign_first'], reason: name);
      expect(e.courierId, data['courier_id'], reason: name);
      expect(e.message, body['message'], reason: name);
      // The delivery may be missing, and so may everything else
      expect(
        read(<String, Object?>{...data, 'delivery_uuid': null}).cashDue,
        data['due'],
      );
      final PartnerException bare = read(<String, Object?>{
        'reason': data['reason'],
      });
      expect(bare.reason, PartnerRefusal.cashLimit);
      expect(bare.cashDue, isNull);
      expect(bare.assignFirst, isFalse);
      expect(bare.courierId, isNull);
    }
  });

  test('every answer of the contract is read by its model', () {
    final Set<String> read = <String>{};
    for (final String name in fixtures.names) {
      final Map<String, Object?> file = fixtures.fixture(name);
      final void Function(Map<String, Object?> data)? check = switch (name) {
        _ when fixtures.names.isEmpty => null,
        _ when !file.containsKey('response') => null,
        _ when fixtures.status(name) >= 400 => (_) {},
        'app.bootstrap' || 'app.bootstrap.not_ready' => (d) {
          final Bootstrap b = Bootstrap.fromJson(d);
          expect(b.userId, isPositive);
          expect(b.storeId, isPositive);
          expect(b.role, isNot(PartnerRole.unknown));
          expect(b.branches, isNotEmpty);
          expect(b.can(PartnerPermission.ordersManage), isTrue);
          expect(b.serverTime, isNotNull);
        },
        'alerts.list' || 'alerts.list.empty' => (d) {
          final List<Object?> rows = d['alerts']! as List<Object?>;
          for (final Object? r in rows) {
            final OpenAlert a = OpenAlert.tryParse(r)!;
            expect(a.kindOf, isNot(AlertKind.unknown));
            expect(a.stateOf, AlertState.ringing);
            expect(a.version, isPositive);
            expect(a.startedAt, isNotNull);
            expect(a.phoneRingAt, isNotNull);
            expect(a.ringUntil, isNotNull);
          }
        },
        _
            when name.startsWith('alerts.ack') ||
                name.startsWith('pos_alerts.ack') =>
          (d) {
            final AlertAck a = AlertAck.fromJson(d);
            expect(a.alertId, isPositive);
            expect(a.state, isNot(AlertState.unknown));
            expect(a.version, isPositive);
            expect(a.by == null, d['acked_by'] == null);
          },
        'alerts.test' || 'alerts.test.no_device' => (d) {
          expect(d['send_at'], isNotNull);
          expect(d['devices'], isA<int>());
        },
        _ when name.startsWith('orders.cancel_preview') => (d) {
          final CancelPreview p = CancelPreview.fromJson(
            d,
            orderUuid: 'x',
            rejecting: false,
          );
          expect(p.allowed, d['allowed']);
          expect(p.refund, isNot(RefundRoute.unknown));
          expect(p.holdRequired, d['hold_required']);
          expect(p.reasons.length, (d['reasons']! as List<Object?>).length);
          expect(p.refunds.length, (d['refunds']! as List<Object?>).length);
          expect(p.text, isNotEmpty);
        },
        _ when name.startsWith('subscriptions.') => (d) {
          final AlertPreferences p = AlertPreferences.fromJson(d);
          expect(
            p.subscriptions.length,
            (d['subscriptions']! as List<Object?>).length,
          );
        },
        'away.set' || 'away.set.minutes' || 'away.clear' => (d) {
          expect(d, contains('away_until'));
        },
        'alerts.mute' ||
        'alerts.receipts' ||
        'alerts.receipts.empty' ||
        'alerts.test_confirm' => (_) {},
        // Wave H2: frozen by H2-S0
        _ when name.startsWith('pause.') => (d) {
          final StoreBranch before = StoreBranch.tryParse(<String, Object?>{
            'id': 12,
            'name': 'Chilonzor',
            'status': 'active',
            'is_active': true,
            'is_open_now': true,
            'pause': null,
          })!;
          final StoreBranch b = before.withPause(d);
          expect(d['branch_id'], before.id);
          expect(
            (b.state, b.pausedUntil),
            switch (name) {
              'pause.start' => (
                BranchState.paused,
                DateTime.utc(2027, 1, 15, 8, 30),
              ),
              'pause.start.replaced' => (
                BranchState.paused,
                DateTime.parse(
                  (d['pause']! as Map<String, Object?>)['until']! as String,
                ),
              ),
              'pause.start.until_close' => (
                BranchState.paused,
                DateTime.utc(2027, 1, 15, 18),
              ),
              'pause.end' => (BranchState.open, null),
              'pause.end.not_paused' => (BranchState.closedByHand, null),
              _ => throw StateError('$name: no model'),
            },
          );
          if (b.isPaused) {
            expect(
              b.pauseLeft(DateTime.parse(d['server_time']! as String))!,
              greaterThan(Duration.zero),
            );
          }
        },
        _ when name.startsWith('day_story') => (d) {
          final DayStory s = DayStory.tryParse(d)!;
          expect(s.state, isNot(DayStoryState.unknown));
          expect(s.hasNewerReasons, isFalse);
        },
        'today' || 'today.all_branches' || 'today.empty' => (d) {
          final TodaySummary t = TodaySummary.tryParse(d)!;
          final Map<String, Object?> alarm =
              d['alarm']! as Map<String, Object?>;
          expect(t.day, d['date']);
          expect(t.branchId, d['branch_id']);
          expect(t.ordersCount, d['orders_count']);
          expect(t.deliveredCount, d['delivered_count']);
          expect(t.canceledCount, d['canceled_count']);
          expect(t.refundedCount, d['refunded_count']);
          expect(t.activeCount, d['active_count']);
          expect(t.revenue, d['revenue']);
          expect(t.averageCheck, d['average_check']);
          expect(t.byStatus.length, (d['by_status']! as List<Object?>).length);
          expect(t.answeredAlarms, alarm['answered_count']);
          expect(t.missedAlarms, alarm['missed_count']);
          expect(t.answerTime?.inSeconds, alarm['median_seconds']);
        },
        'sms_phones.send' => (d) {
          final SmsCode c = SmsCode.fromJson(d);
          expect(c.phone, d['phone']);
          expect(c.resendIn.inSeconds, d['resend_in']);
          expect(c.expiresIn.inSeconds, d['expires_in']);
        },
        _
            when name.startsWith('alert_settings.') ||
                name.startsWith('sms_phones.') =>
          (d) {
            final SmsSettings s = SmsSettings.tryParse(d)!;
            expect(s.branchId, d['branch_id']);
            expect(s.enabled, d['sms_enabled']);
            expect(s.maxPhones, d['max_sms_phones']);
            expect(s.phones.length, (d['sms_phones']! as List<Object?>).length);
            for (final SmsPhone p in s.phones) {
              expect(p.n, isPositive);
              expect(p.phone, contains('*****'));
              expect(p.verifiedAt, isNotNull);
            }
          },
        // An older route; its `data` is a list
        'branches.list' => (_) {
          final List<StoreBranch> all = <StoreBranch>[
            for (final Object? b
                in fixtures.response(name)['data']! as List<Object?>)
              StoreBranch.tryParse(b)!,
          ];
          expect(all.map((StoreBranch b) => (b.id, b.name, b.state)), const [
            (12, 'Chilonzor', BranchState.paused),
            (13, 'Yunusobod', BranchState.open),
          ]);
          expect(all.first.pausedUntil, DateTime.utc(2027, 1, 15, 8, 30));
          for (final StoreBranch b in all) {
            expect(b.knowsPause, isTrue);
            expect(b.hours.toString(), '09:00-23:00');
          }
        },
        'stop_list.list' => (d) {
          final List<StopEntry> all = <StopEntry>[
            for (final Object? e in d['entries']! as List<Object?>)
              StopEntry.tryParse(e)!,
          ];
          expect(all.map((StopEntry e) => (e.type, e.name, e.by)), const [
            (StopSubject.modifier, 'Pishloq', 'Ali'),
            (StopSubject.ingredient, "Go'sht", 'Ali'),
          ]);
          expect(all.first.until, DateTime.utc(2027, 1, 15, 12));
          expect(all.first.closes, isEmpty);
          expect(all.last.closes, <int>[501, 504]);
        },
        _ => null,
      };
      if (check == null) {
        expect(
          file.containsKey('response'),
          isFalse,
          reason: 'a new fixture without a model: $name',
        );
        continue;
      }
      check(fixtures.data(name));
      read.add(name);
    }
    expect(read.length, greaterThan(30));
  });

  test('every refusal of the contract has a reason the app knows', () {
    for (final String name in fixtures.names) {
      if (!fixtures.fixture(name).containsKey('response')) continue;
      if (fixtures.status(name) < 400) continue;
      final Object? raw = fixtures.data(name)['reason'];
      if (raw == null || raw == 'too_many_requests') continue;
      if (fixtures.status(name) == 401) continue;
      expect(
        PartnerRefusal.parse(raw),
        isNot(PartnerRefusal.unknown),
        reason: '$name: $raw',
      );
    }
  });

  test('values of a newer server crash nothing', () {
    final Bootstrap b = Bootstrap.fromJson(
      strange(fixtures.data('app.bootstrap'))! as Map<String, Object?>,
    );
    expect(b.role, PartnerRole.unknown);
    expect(b.roleCode, 'from_the_future');
    expect(b.serverTime, isNull);
    expect(b.can(PartnerPermission.ordersManage), isFalse);

    final OpenAlert a = OpenAlert.tryParse(
      strange((fixtures.data('alerts.list')['alerts']! as List<Object?>).first),
    )!;
    expect(a.kindOf, AlertKind.unknown);
    expect(a.stateOf, AlertState.unknown);
    expect(a.phoneRingAt, isNull);

    expect(a.ring, isTrue, reason: 'an odd value never makes it silent');

    final CancelPreview p = CancelPreview.fromJson(
      strange(fixtures.data('orders.cancel_preview'))! as Map<String, Object?>,
      orderUuid: 'x',
      rejecting: false,
    );
    expect(p.refund, RefundRoute.unknown);
    final StoreBranch branch = StoreBranch.tryParse(
      (strange(fixtures.response('branches.list')['data'])! as List<Object?>)
          .first,
    )!;
    expect(
      (branch.state, branch.hours.isAllDay),
      (BranchState.closedByHand, true),
    );
    expect(StoreBranch.tryParse(const <String, Object?>{'name': 'x'}), isNull);
    final StopEntry e = StopEntry.tryParse(const <String, Object?>{
      'id': 1,
      'type': 'combo',
      'until': 'soon',
    })!;
    expect((e.type, e.until, e.by), (StopSubject.unknown, null, null));
    expect(MenuDish.tryParse('nonsense'), isNull);
    expect(
      AlertAck.fromJson(const <String, Object?>{}).state,
      AlertState.unknown,
    );
  });

  test('an order with a status, type and payment no build knows is shown, '
      'without buttons', () async {
    final FakePartnerServer server = FakePartnerServer();
    final PartnerData data = server.data();
    addTearDown(data.dispose);
    final FakeOrder order = server.addOrder();
    await server.signIn(data);
    final PartnerOrder known = data.orders.find(order.uuid)!;
    expect(known.status, OrderStatus.newOrder);

    final PartnerOrder o = PartnerOrder.tryParse(<String, Object?>{
      'uuid': 'u',
      'status': 'teleporting',
      'status_label': 'Uchmoqda',
      'type': 'drone',
      'payment_method': 'shells',
      'items': <Object?>[
        <String, Object?>{'id': 1, 'modifiers': null, 'quantity': 2},
        'nonsense',
      ],
      'customer': 'nobody',
      'courier': <String, Object?>{},
      'created_at': 'yesterday',
    })!;
    expect(o.status, isNull);
    expect(o.statusLabel, 'Uchmoqda');
    expect(o.isFinished, isFalse);
    expect(o.nextSteps, isEmpty);
    expect(o.canAssignCourier, isFalse);
    expect(o.lines, hasLength(1));
    expect(o.customer, isNull);
    expect(o.createdAt, isNull);
    expect(PartnerOrder.tryParse(<String, Object?>{'id': 1}), isNull);
  });

  test('pushes: a ring is read, a stop, a test and rubbish are not', () {
    final RingPush ring = RingPush.tryParse(
      fixtures.fixture('push.ring')['data']! as Map<Object?, Object?>,
    )!;
    expect(ring.alertId, isPositive);
    expect(ring.storeId, isPositive);
    expect(ring.kind, isNot(AlertKind.unknown));
    for (final String name in <String>['push.stop', 'push.test']) {
      expect(
        RingPush.tryParse(
          fixtures.fixture(name)['data']! as Map<Object?, Object?>,
        ),
        isNull,
      );
    }
    expect(RingPush.tryParse(const <Object?, Object?>{}), isNull);
  });

  test('the fixtures hold no key and no real customer', () {
    for (final String name in fixtures.names) {
      final String text = File('${fixtures.directory}/$name.json')
          .readAsStringSync();
      expect(jsonDecode(text), isA<Map<String, Object?>>());
      expect(text, isNot(contains('"customer"')), reason: name);
    }
  });
}
