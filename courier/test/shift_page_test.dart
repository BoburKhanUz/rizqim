import 'dart:async';

import 'package:courier_data/testing.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/orders/routes.dart';
import 'package:rizqim_courier/src/features/shift/routes.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/shell/session_controller.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

Map<Object?, Object?> _lastBody(PhoneWorld w, String path) =>
    w.server.requests.lastWhere((o) => o.uri.path.endsWith(path)).data!
        as Map<Object?, Object?>;

Future<void> _open(WidgetTester tester, PhoneWorld w) async {
  await work(tester, w);
  await tapKey(tester, 'nav-$shiftRoute');
}

/// On shift with an accepted order; the session ended, and [sardor] has signed in again on the same phone.
Future<PhoneWorld> _waiting(
  WidgetTester tester, {
  AppLanguage language = AppLanguage.uz,
  Size size = const Size(412, 860),
  double textScale = 1,
  ThemeMode themeMode = ThemeMode.light,
  Future<void> Function(PhoneWorld w)? before,
}) async {
  final PhoneWorld w = phone(language: language);
  w.server
    ..session(sardor)
    ..addDelivery()
    ..killRefresh();
  expect(w.server.isOnShift(sardor), isFalse);
  await before?.call(w);
  await work(tester, w, size: size, textScale: textScale, themeMode: themeMode);
  await tapKey(tester, 'nav-$shiftRoute');
  expect(w.store.shift!.needsReassign, isTrue);
  return w;
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  group('a shift that waits after a new sign-in', () {
    testWidgets('goes on with one press and is an ordinary one again', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await _waiting(tester);
      final String shift = w.store.shift!.uuid;
      expect(find.text('Smenani davom ettirish'), findsOneWidget);
      expect(byKey('shift-waits'), findsOneWidget);
      expect(byKey('shift-start'), findsNothing);
      expect(byKey('shift-end'), findsOneWidget);

      await tapKey(tester, 'shift-continue');
      expect(w.store.shift!.uuid, shift);
      expect(w.store.shift!.needsReassign, isFalse);
      expect(w.server.isOnShift(sardor), isTrue);
      expect(_lastBody(w, '/shift/start')['notifications_enabled'], isTrue);
      expect(_lastBody(w, '/shift/start')['takeover'], isNot(true));
      expect(byKey('shift-continue'), findsNothing);
      expect(byKey('shift-waits'), findsNothing);
      expect(byKey('shift-end'), findsOneWidget);
      expect(find.text('Smena ochiq'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('pressed twice it asks the server once, nothing else goes', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await _waiting(tester);
      final Completer<void> slow = Completer<void>();
      w.server.fault('/shift/start', kind: FaultKind.slow, gate: slow);
      await tester.tap(byKey('shift-continue'));
      await tester.tap(byKey('shift-continue'));
      await settle(tester);
      expect(enabled(tester, 'shift-continue'), isFalse);
      expect(enabled(tester, 'shift-end'), isFalse);
      slow.complete();
      await settle(tester);
      expect(w.count('/shift/start'), 1);
      expect(w.store.shift!.needsReassign, isFalse);
      await closeApp(tester, w);
    });

    testWidgets('without a connection it is said and nothing is pretended', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await _waiting(tester);
      w.server.offline = true;
      await tapKey(tester, 'shift-continue');
      expect(byKey('shift-error'), findsOneWidget);
      expect(w.store.shift!.needsReassign, isTrue);
      w.server.offline = false;
      await tapKey(tester, 'shift-continue');
      expect(byKey('shift-error'), findsNothing);
      expect(w.store.shift!.needsReassign, isFalse);
      await closeApp(tester, w);
    });

    testWidgets('waits for the sound of an offer, as a start does', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await _waiting(
        tester,
        before: (PhoneWorld w) async => w.notifications.appEnabled = false,
      );
      expect(enabled(tester, 'shift-continue'), isFalse);
      expect(find.text(say(w, 'shift.refused')), findsOneWidget);
      expect(byKey('onboarding-signal-fix'), findsOneWidget);
      // Going home does not depend on it
      expect(enabled(tester, 'shift-end'), isTrue);
      await lifecycle(tester, toBackground);
      w.notifications.appEnabled = true;
      await lifecycle(tester, toFront);
      await tapKey(tester, 'shift-continue');
      expect(w.store.shift!.needsReassign, isFalse);
      await closeApp(tester, w);
    });

    for (final (String fixture, String reason) in <(String, String)>[
      ('error.403.not_courier', 'not_courier'),
      ('error.403.courier_app_off', 'courier_app_off'),
      ('courier.shift_start.426.app_outdated', 'app_outdated'),
      (
        'courier.shift_start.422.notifications_required',
        'notifications_required',
      ),
    ]) {
      testWidgets('refused ($reason): said in words, the shift still waits', (
        WidgetTester tester,
      ) async {
        final PhoneWorld w = await _waiting(tester, language: AppLanguage.ru);
        w.server.fault(
          '/shift/start',
          kind: FaultKind.status,
          fixture: fixture,
        );
        await tapKey(tester, 'shift-continue');
        if (reason == 'notifications_required') {
          // The page that repairs it came up over this one
          tester.state<NavigatorState>(find.byType(Navigator)).pop();
          await settle(tester);
        }
        expect(
          find.descendant(
            of: byKey('shift-error'),
            matching: find.text(say(w, 'reason.$reason')),
          ),
          findsOneWidget,
        );
        expect(w.store.shift!.needsReassign, isTrue);
        expect(byKey('shift-continue'), findsOneWidget);
        await closeApp(tester, w);
      });
    }

    testWidgets('a courier blocked meanwhile is signed out, and told why at '
        'the sign-in', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      w.server
        ..addDelivery(state: 'picked_up')
        ..session(sardor)
        ..killRefresh();
      await work(tester, w);
      await tapKey(tester, 'nav-$shiftRoute');
      w.server.block(sardor);
      await tapKey(tester, 'shift-continue');
      expect(w.session.phase, SessionPhase.signedOut);
      expect(byKey('login-ended'), findsOneWidget);
      expect(w.server.isOnShift(sardor), isFalse);

      await tester.enterText(byKey('login-phone'), '901112233');
      await tapKey(tester, 'login-send');
      await tester.enterText(byKey('login-code'), '123456');
      await settle(tester);
      expect(w.session.phase, SessionPhase.signedOut);
      expect(find.text(say(w, 'login.accountBlocked')), findsOneWidget);
      expect(w.server.isOnShift(sardor), isFalse);
      await closeApp(tester, w);
    });

    testWidgets('open on another phone it is taken over, not continued', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await _waiting(
        tester,
        before: (PhoneWorld w) async =>
            w.server.couriers[sardor]!.shiftDevice = 'another-phone',
      );
      expect(byKey('shift-continue'), findsNothing);
      expect(byKey('shift-end'), findsNothing);
      await tapKey(tester, 'notice-takeover-open');
      await tapKey(tester, 'takeover-yes');
      expect(w.store.shift!.needsReassign, isFalse);
      await closeApp(tester, w);
    });

    testWidgets('ends as any other shift', (WidgetTester tester) async {
      final PhoneWorld w = await _waiting(tester);
      await tapKey(tester, 'shift-end');
      await tapKey(tester, 'shift-end-sure');
      expect(w.store.onShift, isFalse);
      expect(w.store.deliveries, isEmpty);
      expect(byKey('shift-start'), findsOneWidget);
      await closeApp(tester, w);
    });

    for (final AppLanguage language in AppLanguage.values) {
      for (final ThemeMode mode in <ThemeMode>[
        ThemeMode.light,
        ThemeMode.dark,
      ]) {
        for (final bool audible in <bool>[true, false]) {
          testWidgets('fits 320x640 at text scale 2 (${language.code} '
              '${mode.name}${audible ? '' : ', no sound'})', (
            WidgetTester tester,
          ) async {
            final PhoneWorld w = await _waiting(
              tester,
              language: language,
              size: const Size(320, 640),
              textScale: 2,
              themeMode: mode,
              before: (PhoneWorld w) async =>
                  w.notifications.appEnabled = audible,
            );
            expect(tester.takeException(), isNull);
            // Both within reach without scrolling
            for (final String key in <String>['shift-continue', 'shift-end']) {
              expect(byKey(key).hitTestable(), findsOneWidget, reason: key);
              final Rect at = tester.getRect(byKey(key));
              expect(at.top, greaterThanOrEqualTo(0), reason: key);
              expect(at.bottom, lessThanOrEqualTo(640), reason: key);
            }
            await closeApp(tester, w);
          });
        }
      }
    }
  });

  testWidgets('starts, and the server is told that offers can ring', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone(shift: false);
    await _open(tester, w);
    expect(byKey('shift-end'), findsNothing);
    await tapKey(tester, 'shift-start');
    expect(w.store.onShift, isTrue);
    expect(_lastBody(w, '/shift/start')['notifications_enabled'], isTrue);
    expect(byKey('shift-start'), findsNothing);
    expect(byKey('shift-end'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets(
    'does not start while an offer could not ring, and starts once repaired',
    (WidgetTester tester) async {
      final PhoneWorld w = phone(shift: false);
      w.notifications.appEnabled = false;
      await _open(tester, w);
      expect(enabled(tester, 'shift-start'), isFalse);
      expect(byKey('onboarding-signal-fix'), findsOneWidget);
      await tapKey(tester, 'onboarding-signal-fix');
      expect(device(w).notificationSettingsOpened, 1);
      expect(w.count('/shift/start'), 0);

      await lifecycle(tester, toBackground);
      w.notifications.appEnabled = true;
      await lifecycle(tester, toFront);
      expect(enabled(tester, 'shift-start'), isTrue);
      await tapKey(tester, 'shift-start');
      expect(w.store.onShift, isTrue);
      await closeApp(tester, w);
    },
  );

  testWidgets('refused for the sound it fits 320x640 at text scale 2', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone(shift: false, language: AppLanguage.ru);
    w.notifications.appEnabled = false;
    await work(tester, w, size: const Size(320, 640), textScale: 2);
    await tapKey(tester, 'nav-$shiftRoute');
    expect(tester.takeException(), isNull);
    expect(byKey('shift-start').hitTestable(), findsOneWidget);
    expect(find.text(say(w, 'shift.refused')), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('a store that assigns only warns about the sound', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone(shift: false);
    w.server.couriers[sardor]!.settings['offer_mode'] = 'assign';
    w.notifications.appEnabled = false;
    await _open(tester, w);
    expect(byKey('onboarding-signal-fix'), findsOneWidget);
    await tapKey(tester, 'shift-start');
    expect(w.store.onShift, isTrue);
    expect(_lastBody(w, '/shift/start')['notifications_enabled'], isFalse);
    await closeApp(tester, w);
  });

  testWidgets('without a connection it is said and nothing is pretended', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone(shift: false);
    await _open(tester, w);
    w.server.offline = true;
    await tapKey(tester, 'shift-start');
    expect(w.store.onShift, isFalse);
    expect(byKey('shift-error'), findsOneWidget);
    w.server.offline = false;
    await tapKey(tester, 'shift-start');
    expect(w.store.onShift, isTrue);
    expect(byKey('shift-error'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('a shift opened meanwhile on another phone is offered here', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone(shift: false);
    await _open(tester, w);
    w.openShift(sardor, 'another-phone');
    await tapKey(tester, 'shift-start');
    expect(byKey('takeover-yes'), findsOneWidget);
    await tapKey(tester, 'takeover-yes');
    expect(w.store.onShift, isTrue);
    expect(w.store.shiftOnOtherDevice, isFalse);
    await closeApp(tester, w);
  });

  testWidgets('ends after one question', (WidgetTester tester) async {
    final PhoneWorld w = phone();
    await _open(tester, w);
    await tapKey(tester, 'shift-end');
    await tapKey(tester, 'sure-no');
    expect(w.count('/shift/end'), 0);
    await tapKey(tester, 'shift-end');
    await tapKey(tester, 'shift-end-sure');
    expect(w.store.onShift, isFalse);
    expect(byKey('shift-start'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('does not end with food on the way: the orders are named', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
    await _open(tester, w);
    await tapKey(tester, 'shift-end');
    expect(byKey('shift-end-sure'), findsNothing);
    expect(find.textContaining(d.json['order_code']! as String), findsWidgets);
    expect(w.count('/shift/end'), 0);
    await tapKey(tester, 'shift-blocked-ok');
    expect(w.services.tab.value, ordersRoute);
    await closeApp(tester, w);
  });

  testWidgets('the refusals of the server are explained', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await _open(tester, w);
    w.server.fault(
      '/shift/end',
      kind: FaultKind.status,
      fixture: 'courier.shift_end.409.active_deliveries',
    );
    await tapKey(tester, 'shift-end');
    await tapKey(tester, 'shift-end-sure');
    expect(find.textContaining('K7M2QX'), findsOneWidget);
    await tapKey(tester, 'shift-blocked-ok');
    await tapKey(tester, 'nav-$shiftRoute');

    w.server.fault(
      '/shift/end',
      kind: FaultKind.status,
      fixture: 'courier.shift_end.409.cash_in_hand',
    );
    await tapKey(tester, 'shift-end');
    await tapKey(tester, 'shift-end-sure');
    expect(find.textContaining('85\u00a0000'), findsOneWidget);
    expect(w.store.onShift, isTrue);
    await closeApp(tester, w);
  });

  testWidgets('the money still in hand is said before the shift ends', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    w.server.override = (o) {
      if (!o.uri.path.endsWith('/courier/me')) return null;
      final Map<String, Object?> data = w.server.fixtures.data('courier.me');
      data['cash'] = <String, Object?>{
        'balance': '120000.00',
        'held': '0.00',
        'limit': '0.00',
      };
      return FakeResponse(200, <String, Object?>{
        'success': true,
        'message': 'OK',
        'data': data,
      });
    };
    await _open(tester, w);
    await tapKey(tester, 'shift-end');
    expect(find.textContaining('120\u00a0000'), findsOneWidget);
    expect(byKey('shift-end-sure'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('a shift the store ended is explained', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await _open(tester, w);
    w.server.endShift(sardor);
    await reread(tester, w);
    expect(byKey('shift-start'), findsOneWidget);
    await closeApp(tester, w);
  });
}
