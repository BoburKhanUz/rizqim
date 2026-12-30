import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/onboarding/onboarding_page.dart';
import 'package:rizqim_courier/src/features/order_detail/order_detail_page.dart';
import 'package:rizqim_courier/src/features/orders/routes.dart';
import 'package:rizqim_courier/src/features/settings/routes.dart';
import 'package:rizqim_courier/src/features/settings/settings_page.dart';
import 'package:rizqim_courier/src/features/shift/routes.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/courier_platform.dart';
import 'package:rizqim_courier/src/platform/links.dart';
import 'package:rizqim_courier/src/platform/notifications.dart' as notes;
import 'package:rizqim_courier/src/platform/permissions.dart';
import 'package:rizqim_courier/src/platform/push.dart';
import 'package:rizqim_courier/src/shell/session_controller.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';

/// The app with [sardor] at work, the token kept from an earlier run.
Future<PhoneWorld> _atWork(
  WidgetTester tester, {
  PhoneWorld? world,
  Size size = const Size(412, 860),
  double textScale = 1,
}) async {
  final PhoneWorld w = world ?? PhoneWorld();
  await w.giveToken();
  await pumpApp(tester, w, size: size, textScale: textScale);
  return w;
}

Finder _key(String key) => find.byKey(Key(key));

Map<String, String> _push(
  PhoneWorld w,
  String fixture, {
  String? delivery,
}) => <String, String>{
  for (final MapEntry<Object?, Object?> e
      in (w.server.fixtures.fixture(fixture)['data']! as Map<Object?, Object?>)
          .entries)
    '${e.key}': '${e.value}',
  'delivery_uuid': ?delivery,
};

NavigatorState _navigator(WidgetTester tester) =>
    tester.state(find.byType(Navigator));

Future<void> _lifecycle(
  WidgetTester tester,
  List<AppLifecycleState> states,
) async {
  for (final AppLifecycleState s in states) {
    tester.binding.handleAppLifecycleStateChanged(s);
    await tester.pump();
  }
  await settle(tester);
}

const List<AppLifecycleState> _away = <AppLifecycleState>[
  AppLifecycleState.inactive,
  AppLifecycleState.hidden,
  AppLifecycleState.paused,
];
const List<AppLifecycleState> _back = <AppLifecycleState>[
  AppLifecycleState.hidden,
  AppLifecycleState.inactive,
  AppLifecycleState.resumed,
];

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  group('signing out', () {
    testWidgets('refused with a delivery in hand, and the order is named', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = PhoneWorld()..openShift();
      final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
      await _atWork(tester, world: w);
      await tapKey(tester, 'shell-settings');
      await tapKey(tester, 'settings-sign-out');
      expect(_key('sign-out-refused'), findsOneWidget);
      expect(
        find.textContaining(d.json['order_code']! as String),
        findsOneWidget,
      );
      await tapKey(tester, 'sign-out-refused-ok');
      expect(w.session.phase, SessionPhase.active);
      expect(w.count('/auth/logout'), 0);
      await closeApp(tester, w);
    });

    testWidgets('one question; back to the sign-in without a complaint', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await _atWork(tester);
      await tapKey(tester, 'shell-settings');
      await tapKey(tester, 'settings-sign-out');
      await tapKey(tester, 'sign-out-cancel');
      expect(w.session.phase, SessionPhase.active);
      await tapKey(tester, 'settings-sign-out');
      await tapKey(tester, 'sign-out-yes');
      expect(w.session.phase, SessionPhase.signedOut);
      expect(find.byType(SettingsPage), findsNothing);
      expect(_key('login-phone'), findsOneWidget);
      expect(_key('login-ended'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('waiting actions: a second question with their number', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = PhoneWorld()..openShift();
      final String uuid = w.server.addDelivery(state: 'at_customer').uuid;
      await _atWork(tester, world: w);
      w.server.offline = true;
      unawaited(w.store.delivered(uuid, cashCollected: true));
      await settle(tester);
      expect(_key('notice-offline'), findsOneWidget);
      expect(find.textContaining('1 ta yozuv'), findsOneWidget);

      await tapKey(tester, 'shell-settings');
      await tapKey(tester, 'settings-sign-out');
      await tapKey(tester, 'sign-out-yes');
      expect(w.session.phase, SessionPhase.active);
      expect(find.text('Yuborilmagan yozuvlar bor'), findsOneWidget);
      expect(find.textContaining('1 ta yozuv'), findsOneWidget);
      await tapKey(tester, 'sign-out-yes');
      expect(w.session.phase, SessionPhase.signedOut);
      expect(w.disk.lines.join(), contains(uuid));
      await closeApp(tester, w);
    });

    testWidgets(
      'thrown out by the server: open screens close, the reason is said',
      (WidgetTester tester) async {
        final PhoneWorld w = await _atWork(tester);
        await tapKey(tester, 'shell-settings');
        w.server.killRefresh();
        unawaited(w.store.refresh());
        await settle(tester);
        expect(find.byType(SettingsPage), findsNothing);
        expect(_key('login-phone'), findsOneWidget);
        expect(_key('login-ended'), findsOneWidget);
        await closeApp(tester, w);
      },
    );
  });

  group('the shift on another phone', () {
    testWidgets('is said, and taken over after a question', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = PhoneWorld()..openShift(sardor, 'another-phone');
      await _atWork(tester, world: w);
      expect(w.store.shiftOnOtherDevice, isTrue);
      await tapKey(tester, 'notice-takeover-open');
      expect(w.count('/shift/start'), 0);
      await tapKey(tester, 'takeover-yes');
      expect(w.store.shiftOnOtherDevice, isFalse);
      expect(_key('notice-takeover'), findsNothing);
      final Map<Object?, Object?> body =
          w.server.requests
                  .lastWhere((o) => o.uri.path.endsWith('/shift/start'))
                  .data!
              as Map<Object?, Object?>;
      expect(body['takeover'], isTrue);
      expect(body['notifications_enabled'], isTrue);
      await closeApp(tester, w);
    });

    testWidgets('a refusal is said and leads to where it is repaired', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = PhoneWorld()..openShift(sardor, 'another-phone');
      w.notifications.appEnabled = false;
      await _atWork(tester, world: w);
      w.server.fault(
        '/shift/start',
        kind: FaultKind.status,
        fixture: 'courier.shift_start.422.notifications_required',
      );
      await tapKey(tester, 'notice-takeover-open');
      await tapKey(tester, 'takeover-yes');
      expect(find.byType(OnboardingPage), findsOneWidget);
      expect(w.store.shiftOnOtherDevice, isTrue);
      await closeApp(tester, w);
    });
  });

  group('the update gate', () {
    testWidgets(
      'nothing in hand: the whole screen, until the server is content',
      (WidgetTester tester) async {
        final PhoneWorld w = await _atWork(tester);
        w.server.couriers[sardor]!.outdated = true;
        unawaited(w.store.refresh(unconditional: true));
        await settle(tester);
        expect(_key('update-open'), findsOneWidget);
        expect(_key('shell-settings'), findsNothing);
        await tapKey(tester, 'update-open');
        expect(w.links.opened.single.scheme, 'https');

        w.server.couriers[sardor]!.outdated = false;
        await tapKey(tester, 'update-recheck');
        expect(_key('shell-settings'), findsOneWidget);
        await closeApp(tester, w);
      },
    );

    testWidgets('on a shift: a notice, the work goes on', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = PhoneWorld()..openShift();
      w.server.addDelivery(state: 'picked_up');
      await _atWork(tester, world: w);
      w.server.couriers[sardor]!.outdated = true;
      unawaited(w.store.refresh(unconditional: true));
      await settle(tester);
      expect(_key('notice-update'), findsOneWidget);
      expect(_key('shell-settings'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('an unsent action keeps the gate open, and it is sent', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = PhoneWorld();
      final String uuid = w.server.addDelivery(state: 'at_customer').uuid;
      await _atWork(tester, world: w);
      w.server.fault('/courier/sync', kind: FaultKind.noAnswer, times: -1);
      unawaited(w.store.delivered(uuid, cashCollected: true));
      await settle(tester);
      w.server.release(uuid);
      w.server.couriers[sardor]!.outdated = true;
      unawaited(w.store.refresh(unconditional: true));
      await settle(tester);
      expect(w.store.onShift, isFalse);
      expect(w.store.pendingActions, hasLength(1));
      expect(_key('notice-update'), findsOneWidget);
      expect(_key('shell-settings'), findsOneWidget);

      w.server.faults.clear();
      unawaited(w.store.syncNow());
      await tester.pump(const Duration(minutes: 1));
      await settle(tester);
      expect(w.store.pendingActions, isEmpty);
      expect(_key('shell-settings'), findsNothing);
      expect(_key('update-open'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets(
      'a newer version that is not required is only mentioned in the settings',
      (WidgetTester tester) async {
        final PhoneWorld w = PhoneWorld();
        w.server.override = (o) {
          if (!o.uri.path.endsWith('/courier/me')) return null;
          final Map<String, Object?> data = w.server.fixtures.data(
            'courier.me',
          );
          data['shift'] = null;
          data['release'] = <String, Object?>{
            'state': 'update_available',
            'latest': '0.3.0',
            'url': 'https://example.uz/kuryer.apk',
          };
          return FakeResponse(200, <String, Object?>{
            'success': true,
            'message': 'OK',
            'data': data,
          });
        };
        await _atWork(tester, world: w);
        expect(_key('notice-update'), findsNothing);
        await tapKey(tester, 'shell-settings');
        expect(find.text('Yangi versiya bor: 0.3.0'), findsOneWidget);
        await tapKey(tester, 'settings-version');
        expect(w.links.opened.single.path, '/kuryer.apk');
        await closeApp(tester, w);
      },
    );
  });

  group('pushes', () {
    testWidgets('a tap opens the delivery, above the list', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = PhoneWorld()..openShift();
      await _atWork(tester, world: w);
      w.services.tab.value = shiftRoute;
      await tapKey(tester, 'shell-settings');
      final String uuid = w.server.addDelivery(state: 'offered').uuid;
      w.push.open(IncomingPush(data: _push(w, 'push.offer', delivery: uuid)));
      await settle(tester);
      expect(
        tester
            .widget<OrderDetailPage>(find.byType(OrderDetailPage))
            .args
            .deliveryUuid,
        uuid,
      );
      _navigator(tester).pop();
      await settle(tester);
      expect(find.byType(SettingsPage), findsNothing);
      expect(w.services.tab.value, ordersRoute);
      await closeApp(tester, w);
    });

    testWidgets('the tap that started the app waits for the session', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = PhoneWorld();
      final String uuid = w.server.addDelivery().uuid;
      w.push.initialMessage = IncomingPush(
        data: _push(w, 'push.assigned', delivery: uuid),
      );
      await _atWork(tester, world: w);
      expect(find.byType(OrderDetailPage), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('every kind of tap leads somewhere', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await _atWork(tester);
      for (final (String fixture, String tab) in <(String, String)>[
        ('push.shift_ended', shiftRoute),
        ('push.released', ordersRoute),
      ]) {
        w.push.open(IncomingPush(data: _push(w, fixture)));
        await settle(tester);
        expect(w.services.tab.value, tab, reason: fixture);
        expect(tester.takeException(), isNull);
      }
      // This server keeps no cash: there is no money section to open (test/cash_page_test.dart has the other case)
      w.push.open(
        const IncomingPush(
          data: <String, String>{
            'type': 'courier_tasks',
            'event': 'cash_received',
          },
        ),
      );
      await settle(tester);
      expect(w.services.tab.value, shiftRoute);
      // a late one, about the session before this one: the server is asked, nobody is thrown out
      final int before = w.count('/courier/me');
      w.push.open(IncomingPush(data: _push(w, 'push.session_revoked')));
      await settle(tester);
      expect(w.count('/courier/me'), greaterThan(before));
      expect(w.session.phase, SessionPhase.active);
      await closeApp(tester, w);
    });

    testWidgets(
      'a tap about the courier who left is not opened for the next one',
      (WidgetTester tester) async {
        final PhoneWorld w = await _atWork(tester);
        w.server.killRefresh();
        unawaited(w.store.refresh());
        await settle(tester);
        expect(_key('login-phone'), findsOneWidget);
        unawaited(w.signIn(botir));
        await settle(tester);
        expect(w.session.phase, SessionPhase.active);
        expect(find.byType(OrderDetailPage), findsNothing);
        await closeApp(tester, w);
      },
    );

    testWidgets('a push while the app is open makes the list be read', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await _atWork(tester);
      final String uuid = w.server.addDelivery(state: 'offered').uuid;
      expect(w.store.deliveries, isEmpty);
      w.push.receive(
        IncomingPush(data: _push(w, 'push.offer', delivery: uuid)),
      );
      await settle(tester);
      expect(w.store.deliveries.single.uuid, uuid);
      await closeApp(tester, w);
    });

    testWidgets(
      'notifications of deliveries that ended go, the live one stays',
      (WidgetTester tester) async {
        final PhoneWorld w = PhoneWorld();
        // Not an offer: its window takes the place of the notification (offer_window_test.dart)
        final String live = w.server.addDelivery().uuid;
        const String over = '0198c0de-1111-7000-8000-0000000000ff';
        for (final String uuid in <String>[live, over]) {
          w.notifications.active['delivery-$uuid'] = notes.Notice(
            tag: 'delivery-$uuid',
            channelId: CourierPlatform.offersChannelId,
            title: '',
            body: '',
            payload: const <String, String>{},
          );
        }
        await _atWork(tester, world: w);
        expect(w.notifications.active.keys, <String>['delivery-$live']);

        // it is taken away while the app is open
        w.server.release(live);
        unawaited(w.store.refresh());
        await settle(tester);
        expect(w.notifications.active, isEmpty);
        await closeApp(tester, w);
      },
    );

    testWidgets('a list that could not be read clears nothing', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await _atWork(tester);
      const String uuid = '0198c0de-1111-7000-8000-0000000000ff';
      w.notifications.active['delivery-$uuid'] = const notes.Notice(
        tag: 'delivery-$uuid',
        channelId: CourierPlatform.offersChannelId,
        title: '',
        body: '',
        payload: <String, String>{},
      );
      w.server.offline = true;
      await _lifecycle(tester, _away);
      await _lifecycle(tester, _back);
      expect(w.notifications.active, hasLength(1));
      w.server.offline = false;
      await _lifecycle(tester, _away);
      await _lifecycle(tester, _back);
      expect(w.notifications.active, isEmpty);
      await closeApp(tester, w);
    });
  });

  group('permissions', () {
    testWidgets(
      'are explained once at the first start, and again when one is lost',
      (WidgetTester tester) async {
        final PhoneWorld w = PhoneWorld(onboarded: false);
        await _atWork(tester, world: w);
        expect(find.byType(OnboardingPage), findsOneWidget);
        await tapKey(tester, 'onboarding-done');
        expect(find.byType(OnboardingPage), findsNothing);
        expect(_key('shell-settings'), findsOneWidget);

        w.permissions.notificationState = PermissionState.denied;
        unawaited(w.platform.resumed());
        await settle(tester);
        expect(find.byType(OnboardingPage), findsOneWidget);
        await tapKey(tester, 'onboarding-done');
        unawaited(w.platform.resumed());
        await settle(tester);
        expect(find.byType(OnboardingPage), findsNothing);
        await closeApp(tester, w);
      },
    );

    testWidgets('are not asked about before the sign-in', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = PhoneWorld(onboarded: false);
      await pumpApp(tester, w);
      expect(_key('login-phone'), findsOneWidget);
      unawaited(w.platform.resumed());
      await settle(tester);
      expect(find.byType(OnboardingPage), findsNothing);
      await closeApp(tester, w);
    });
  });

  testWidgets('the background stops the reads, the way back reads at once', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = await _atWork(tester);
    await _lifecycle(tester, _away);
    final int before = w.count('/courier/deliveries');
    w.server.addDelivery();
    await _lifecycle(tester, _back);
    expect(w.count('/courier/deliveries'), greaterThan(before));
    expect(w.store.deliveries, hasLength(1));
    await closeApp(tester, w);
  });

  testWidgets('no answer after the sign-in: asked again when the app is back', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld();
    w.server.offline = true;
    await _atWork(tester, world: w);
    expect(find.text("Aloqa yo'q"), findsOneWidget);
    w.server.offline = false;
    await _lifecycle(tester, _away);
    await _lifecycle(tester, _back);
    expect(w.session.phase, SessionPhase.active);
    await closeApp(tester, w);
  });

  testWidgets(
    '429 after the sign-in: the button waits as long as the server said',
    (WidgetTester tester) async {
      final PhoneWorld w = PhoneWorld();
      w.server.fault(
        '/courier/me',
        kind: FaultKind.status,
        status: 429,
        headers: const <String, String>{'retry-after': '30'},
      );
      await _atWork(tester, world: w);
      final int asked = w.count('/courier/me');
      unawaited(w.session.retry());
      await settle(tester);
      expect(w.count('/courier/me'), asked);
      expect(find.text('Kuting: 0:30'), findsOneWidget);
      w.server.advance(const Duration(seconds: 30));
      await tester.pump(const Duration(seconds: 1));
      await tapKey(tester, 'blocked-retry');
      expect(w.session.phase, SessionPhase.active);
      await closeApp(tester, w);
    },
  );

  testWidgets(
    'the server does not know the phone any more: sign in again, the queue stays',
    (WidgetTester tester) async {
      final PhoneWorld w = PhoneWorld()..openShift();
      final String uuid = w.server.addDelivery().uuid;
      await _atWork(tester, world: w);
      w.server.fault(
        '/courier/sync',
        kind: FaultKind.status,
        fixture: 'courier.sync.403.device_invalid',
        times: -1,
      );
      unawaited(w.store.pickedUp(uuid));
      await settle(tester);
      // the food is in hand: the way back in is open all the same
      expect(w.session.phase, SessionPhase.signedOut);
      expect(_key('login-ended'), findsOneWidget);
      expect(w.disk.lines.join(), contains(uuid));

      w.server.faults.clear();
      unawaited(w.signIn());
      await settle(tester);
      expect(w.server.appliedBy(sardor).single.type, 'picked_up');
      await closeApp(tester, w);
    },
  );

  testWidgets(
    'the right was taken away in the middle of the work: said above the lists',
    (WidgetTester tester) async {
      final PhoneWorld w = await _atWork(tester);
      w.server.couriers[sardor]!.isCourier = false;
      unawaited(w.store.refresh(unconditional: true));
      await settle(tester);
      expect(_key('notice-refused'), findsOneWidget);
      expect(
        find.textContaining("kuryerlar ro'yxatida emassiz"),
        findsOneWidget,
      );
      await closeApp(tester, w);
    },
  );

  for (final (int status, String what) in <(int, String)>[
    (503, '5xx'),
    (429, '429'),
  ]) {
    testWidgets('$what: the server does not answer, not "no connection"', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = PhoneWorld()..openShift();
      final String uuid = w.server.addDelivery().uuid;
      await _atWork(tester, world: w);
      expect(_key('notice-silent'), findsNothing);
      w.server.fault(
        RegExp('/courier/(deliveries|sync)'),
        kind: FaultKind.status,
        status: status,
        times: -1,
      );
      unawaited(w.store.refresh());
      await settle(tester);
      expect(_key('notice-offline'), findsNothing);
      expect(_key('notice-silent'), findsOneWidget);
      expect(find.textContaining('Server javob bermayapti'), findsOneWidget);
      unawaited(w.store.pickedUp(uuid));
      await settle(tester);
      expect(find.textContaining('1 ta yozuv'), findsOneWidget);
      expect(find.textContaining("Aloqa yo'q"), findsNothing);
      w.server.faults.clear();
      await closeApp(tester, w);
    });
  }

  testWidgets('after a restart, before the server has named the courier: no '
      'complaint', (WidgetTester tester) async {
    final PhoneWorld w = PhoneWorld()..openShift();
    w.server.addDelivery();
    await w.giveToken();
    await tester.runAsync(() async {
      await w.session.start();
      await w.idle();
      await w.kill();
    });
    w.boot();
    await tester.runAsync(w.services.auth.restore);
    final Completer<void> slow = Completer<void>();
    w.server.fault('/courier/', kind: FaultKind.slow, gate: slow, times: -1);
    await pumpApp(tester, w);
    expect(w.session.phase, SessionPhase.active);
    expect(w.store.senderHalt, SenderHalt.unconfirmed);
    expect(_key('notice-offline'), findsNothing);
    expect(_key('notice-silent'), findsNothing);
    expect(_key('notice-refused'), findsNothing);
    w.server.faults.clear();
    slow.complete();
    await settle(tester);
    expect(w.store.senderHalt, SenderHalt.none);
    await closeApp(tester, w);
  });

  testWidgets('the app is open twice: said so, nothing is reported', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld()
      ..diskError = const JournalInUseException('courier/journal');
    await _atWork(tester, world: w);
    expect(find.text('Ilova ikki marta ochilgan'), findsOneWidget);
    expect(find.textContaining('Yozuvlaringiz saqlangan'), findsOneWidget);
    expect(_key('storage-sign-in'), findsNothing);
    expect(w.errors, isEmpty);
    // Another reason the next time: that one is said
    w.diskError = StateError('disk');
    await tapKey(tester, 'storage-retry');
    expect(find.text('Ilova ikki marta ochilgan'), findsNothing);
    expect(w.errors, hasLength(1));
    w.diskError = null;
    await tapKey(tester, 'storage-retry');
    expect(w.session.phase, SessionPhase.active);
    await closeApp(tester, w);
  });

  testWidgets('the journal cannot be opened: said, and tried again', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld()..diskError = StateError('disk');
    await _atWork(tester, world: w);
    expect(_key('storage-retry'), findsOneWidget);
    expect(_key('storage-sign-in'), findsNothing);
    w.diskError = null;
    await tapKey(tester, 'storage-retry');
    expect(w.session.phase, SessionPhase.active);
    await closeApp(tester, w);
  });

  testWidgets('settings: who, the language, the navigator, the permissions', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld()..navigator.value = NavApp.otherMap.name;
    await _atWork(tester, world: w);
    await tapKey(tester, 'shell-settings');
    expect(find.text('Sardor Aliyev'), findsOneWidget);
    expect(find.text('Rizqim Burger · Chilonzor filiali'), findsOneWidget);
    expect(_key('settings-push-off'), findsNothing);

    expect(find.text('Boshqa xarita ilovasi'), findsOneWidget);
    await tapKey(tester, 'settings-navigator');
    await tapKey(tester, 'settings-navigator-ask');
    expect(w.navigator.value, isNull);

    await tester.tap(find.text('Русский'));
    await settle(tester);
    expect(find.text('Настройки'), findsOneWidget);
    expect(w.services.language.language, AppLanguage.ru);

    await tapKey(tester, 'settings-privacy');
    expect(
      w.links.opened.single.toString(),
      'https://rizqim.uz/maxfiylik?lang=ru',
    );

    await tapKey(tester, 'settings-permissions');
    expect(find.byType(OnboardingPage), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('settings say that push is off in a build without Firebase', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld();
    w.push.on = false;
    await _atWork(tester, world: w);
    await tapKey(tester, 'shell-settings');
    expect(_key('settings-push-off'), findsOneWidget);
    await tapKey(tester, 'settings-field-test');
    expect(find.text('Dala sinovi'), findsOneWidget);
    await closeApp(tester, w);
  });

  for (final AppLanguage language in AppLanguage.values) {
    testWidgets(
      'the shell, the settings and every notice fit 360x640 at text scale 1.3 (${language.code})',
      (WidgetTester tester) async {
        final PhoneWorld w = PhoneWorld(language: language)
          ..openShift(sardor, 'another-phone');
        const Size small = Size(360, 640);
        final String uuid = w.server.addDelivery().uuid;
        await _atWork(tester, world: w, size: small, textScale: 1.3);
        w.server.offline = true;
        unawaited(w.store.pickedUp(uuid));
        await settle(tester);
        expect(_key('notice-takeover'), findsOneWidget);
        expect(_key('notice-offline'), findsOneWidget);
        await tapKey(tester, 'notice-takeover-open');
        expect(_key('takeover-yes'), findsOneWidget);
        _navigator(tester).pop(false);
        await settle(tester);

        unawaited(_navigator(tester).pushNamed(settingsRoute));
        await settle(tester);
        await tester.scrollUntilVisible(
          _key('settings-sign-out'),
          200,
          scrollable: find.byType(Scrollable).last,
        );
        await tapKey(tester, 'settings-sign-out');
        expect(_key('sign-out-refused'), findsOneWidget);
        expect(tester.takeException(), isNull);
        await closeApp(tester, w);
      },
    );

    testWidgets(
      'the screens that stop the app fit 360x640 at text scale 1.3 (${language.code})',
      (WidgetTester tester) async {
        final PhoneWorld w = PhoneWorld(language: language);
        w.server.couriers[sardor]!.outdated = true;
        await _atWork(
          tester,
          world: w,
          size: const Size(360, 640),
          textScale: 1.3,
        );
        expect(_key('update-open'), findsOneWidget);
        w.server.couriers[sardor]!
          ..outdated = false
          ..isCourier = false;
        await tapKey(tester, 'update-recheck');
        expect(_key('blocked-sign-out'), findsOneWidget);
        w.server.couriers[sardor]!.appOn = false;
        await tapKey(tester, 'blocked-retry');
        w.server.offline = true;
        await tapKey(tester, 'blocked-retry');
        expect(tester.takeException(), isNull);
        await closeApp(tester, w);
      },
    );
  }
}
