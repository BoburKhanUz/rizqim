import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/app.dart';
import 'package:rizqim_courier/src/features/onboarding/l10n.dart';
import 'package:rizqim_courier/src/features/onboarding/nav_sheet.dart';
import 'package:rizqim_courier/src/features/onboarding/routes.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/courier_platform.dart';
import 'package:rizqim_courier/src/platform/device_settings.dart';
import 'package:rizqim_courier/src/platform/links.dart';
import 'package:rizqim_courier/src/platform/notifications.dart';
import 'package:rizqim_courier/src/platform/offer_readiness.dart';
import 'package:rizqim_courier/src/platform/permission_flow.dart';
import 'package:rizqim_courier/src/platform/permissions.dart';
import 'package:rizqim_courier/src/platform/push_payload.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';

Future<CourierPlatform> _open(
  WidgetTester tester, {
  FakePermissions? permissions,
  FakeDeviceSettings? device,
  FakeNotifications? notifications,
  AppLanguage language = AppLanguage.uz,
  Size size = const Size(412, 860),
  double textScale = 1,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  tester.platformDispatcher.textScaleFactorTestValue = textScale;
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
  final Harness h = Harness(language: language);
  final CourierPlatform platform = CourierPlatform.fake(
    permissions: permissions ?? FakePermissions(),
    device: device ?? FakeDeviceSettings(),
    notifications:
        notifications ??
        (FakeNotifications()
          ..channels[CourierPlatform.offersChannelId] = const ChannelState(
            importance: 4,
            hasSound: true,
          )),
  );
  await tester.pumpWidget(
    PlatformScope(
      platform: platform,
      child: CourierApp(services: h.services),
    ),
  );
  final NavigatorState navigator = tester.state(find.byType(Navigator));
  navigator.pushNamed(onboardingRoute);
  await tester.pumpAndSettle();
  return platform;
}

/// Scrolls to the widget and taps it.
Future<void> _tap(WidgetTester tester, String key) async {
  await tester.ensureVisible(find.byKey(Key(key)));
  await tester.pumpAndSettle();
  await tester.tap(find.byKey(Key(key)));
  await tester.pumpAndSettle();
}

/// The app goes to the background and comes back, through every state the system reports on the way.
Future<void> _leaveAndReturn(WidgetTester tester) async {
  for (final AppLifecycleState state in const <AppLifecycleState>[
    AppLifecycleState.inactive,
    AppLifecycleState.hidden,
    AppLifecycleState.paused,
    AppLifecycleState.hidden,
    AppLifecycleState.inactive,
    AppLifecycleState.resumed,
  ]) {
    tester.binding.handleAppLifecycleStateChanged(state);
  }
  await tester.pumpAndSettle();
}

/// Every text on the page, scrolled through from top to bottom without an overflow.
Future<void> _scrollThrough(WidgetTester tester) async {
  expect(tester.takeException(), isNull);
  for (int i = 0; i < 12; i++) {
    await tester.drag(find.byType(Scrollable).first, const Offset(0, -400));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  }
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  testWidgets(
    'each permission is explained before it is asked, with what works without it',
    (WidgetTester tester) async {
      final FakePermissions p = FakePermissions(
        locationState: PermissionState.denied,
        notificationState: PermissionState.denied,
      );
      await _open(
        tester,
        permissions: p,
        device: FakeDeviceSettings(batteryUnrestricted: false),
      );
      expect(
        p.notificationRequests + p.locationRequests,
        0,
        reason: 'no dialog before a tap',
      );
      for (final String kind in <String>[
        'notifications',
        'location',
        'battery',
      ]) {
        expect(find.byKey(Key('onboarding-$kind')), findsOneWidget);
        expect(find.byKey(Key('onboarding-$kind-why')), findsOneWidget);
        expect(find.byKey(Key('onboarding-$kind-without')), findsOneWidget);
      }
      expect(find.textContaining('Yangi buyurtma'), findsWidgets);
      // the plan: only "while the app is in use" is asked, never "all the time"
      expect(find.textContaining('Ilovadan foydalanilganda'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('a tap asks the system; a grant is shown at once', (
    WidgetTester tester,
  ) async {
    final FakePermissions p = FakePermissions(
      notificationState: PermissionState.denied,
      notificationsAfterRequest: PermissionState.granted,
    );
    await _open(tester, permissions: p);
    await _tap(tester, 'onboarding-notifications-act');
    expect(p.notificationRequests, 1);
    expect(find.byKey(const Key('onboarding-notifications-act')), findsNothing);
    expect(
      find.descendant(
        of: find.byKey(const Key('onboarding-notifications')),
        matching: find.text('Ruxsat berilgan'),
      ),
      findsOneWidget,
    );
  });

  testWidgets(
    'refused, then refused for good: the button leads to the settings',
    (WidgetTester tester) async {
      final FakePermissions p = FakePermissions(
        locationState: PermissionState.denied,
      );
      await _open(tester, permissions: p);
      await _tap(tester, 'onboarding-location-act');
      expect(
        find.descendant(
          of: find.byKey(const Key('onboarding-location')),
          matching: find.text('Rad etilgan'),
        ),
        findsOneWidget,
      );
      p.locationAfterRequest = PermissionState.blocked;
      await _tap(tester, 'onboarding-location-act');
      expect(
        find.descendant(
          of: find.byKey(const Key('onboarding-location')),
          matching: find.text('Sozlamalarni ochish'),
        ),
        findsOneWidget,
      );
      await _tap(tester, 'onboarding-location-act');
      expect(p.settingsOpened, 1);
      expect(p.locationRequests, 2);
    },
  );

  testWidgets('coming back from the settings rereads the state', (
    WidgetTester tester,
  ) async {
    final FakePermissions p = FakePermissions(
      locationState: PermissionState.blocked,
    );
    await _open(tester, permissions: p);
    expect(find.byKey(const Key('onboarding-location-act')), findsOneWidget);
    p.locationState = PermissionState.granted;
    await _leaveAndReturn(tester);
    expect(find.byKey(const Key('onboarding-location-act')), findsNothing);
  });

  testWidgets(
    'never a dead end: with everything refused the courier still goes on',
    (WidgetTester tester) async {
      final FakePermissions p = FakePermissions(
        locationState: PermissionState.blocked,
        notificationState: PermissionState.blocked,
      );
      final CourierPlatform platform = await _open(
        tester,
        permissions: p,
        device: FakeDeviceSettings(batteryUnrestricted: false),
      );
      await _tap(tester, 'onboarding-done');
      expect(
        find.byKey(const Key('onboarding-done')),
        findsNothing,
        reason: 'the page closed',
      );
      expect(platform.permissions.seen, isTrue);
    },
  );

  testWidgets('a permission taken back later is said in words', (
    WidgetTester tester,
  ) async {
    final FakePermissions p = FakePermissions();
    final FakeDeviceSettings d = FakeDeviceSettings();
    final CourierPlatform platform = await _open(
      tester,
      permissions: p,
      device: d,
    );
    expect(find.byKey(const Key('onboarding-notifications-act')), findsNothing);
    p.notificationState = PermissionState.blocked;
    await platform.permissions.refresh();
    await tester.pumpAndSettle();
    expect(
      find.descendant(
        of: find.byKey(const Key('onboarding-notifications')),
        matching: find.text('Ruxsat olib qo\'yilgan'),
      ),
      findsOneWidget,
    );
    await _tap(tester, 'onboarding-notifications-act');
    expect(d.notificationSettingsOpened, 1);
  });

  testWidgets(
    'notifications allowed but the offers channel lowered: said, with the way to its page',
    (WidgetTester tester) async {
      final FakeDeviceSettings d = FakeDeviceSettings();
      await _open(
        tester,
        device: d,
        notifications: FakeNotifications()
          ..channels[CourierPlatform.offersChannelId] = const ChannelState(
            importance: 2,
            hasSound: true,
          ),
      );
      expect(find.byKey(const Key('onboarding-signal')), findsOneWidget);
      await _tap(tester, 'onboarding-signal-fix');
      expect(d.lastChannelOpened, CourierPlatform.offersChannelId);
    },
  );

  group('360x640 with text scale 1.3: nothing overflows', () {
    for (final AppLanguage language in AppLanguage.values) {
      testWidgets(language.code, (WidgetTester tester) async {
        // every permission in its longest state, and every line of the sound card
        for (final (FakePermissions p, FakeDeviceSettings d, int importance)
            in <(FakePermissions, FakeDeviceSettings, int)>[
              (
                FakePermissions(
                  locationState: PermissionState.blocked,
                  notificationState: PermissionState.blocked,
                ),
                FakeDeviceSettings(batteryUnrestricted: false),
                4,
              ),
              (
                FakePermissions(),
                FakeDeviceSettings(
                  approximate: true,
                  sound: const SoundState(
                    interruptionFilter: 3,
                    alarmVolume: 0,
                  ),
                ),
                2,
              ),
            ]) {
          await _open(
            tester,
            permissions: p,
            device: d,
            language: language,
            size: const Size(360, 640),
            textScale: 1.3,
            notifications: FakeNotifications()
              ..channels[CourierPlatform.offersChannelId] = ChannelState(
                importance: importance,
                hasSound: true,
              ),
          );
          expect(
            MediaQuery.textScalerOf(
              tester.element(find.byKey(const Key('onboarding-done'))),
            ).scale(10),
            13,
          );
          await _scrollThrough(tester);
          await tester.pumpWidget(const SizedBox());
        }
      });
    }
  });

  testWidgets('nothing is asked by a refresh or by leaving and coming back', (
    WidgetTester tester,
  ) async {
    final FakePermissions p = FakePermissions(
      locationState: PermissionState.denied,
      notificationState: PermissionState.denied,
    );
    await _open(tester, permissions: p);
    await _leaveAndReturn(tester);
    expect(p.notificationRequests + p.locationRequests, 0);
  });

  testWidgets('approximate location is told apart from precise', (
    WidgetTester tester,
  ) async {
    await _open(tester, device: FakeDeviceSettings(approximate: true));
    expect(find.text('Taxminiy, aniq emas'), findsOneWidget);
    expect(find.byKey(const Key('onboarding-location-act')), findsOneWidget);
  });

  testWidgets('the battery list opens; a page that does not open is said', (
    WidgetTester tester,
  ) async {
    final FakeDeviceSettings d = FakeDeviceSettings(batteryUnrestricted: false);
    await _open(tester, device: d);
    expect(find.byKey(const Key('onboarding-battery-how')), findsOneWidget);
    await _tap(tester, 'onboarding-battery-act');
    expect(d.batterySettingsOpened, 1);
    expect(find.byType(SnackBar), findsNothing);
    d.noPages = true;
    await _tap(tester, 'onboarding-battery-act');
    expect(find.byType(SnackBar), findsOneWidget);
    d.batteryUnrestricted = true;
    await _leaveAndReturn(tester);
    expect(find.text('Cheklanmagan'), findsOneWidget);
  });

  testWidgets(
    'Do Not Disturb and a silent alarm stream are said, without a repair button',
    (WidgetTester tester) async {
      await _open(
        tester,
        device: FakeDeviceSettings(
          sound: const SoundState(interruptionFilter: 2, alarmVolume: 0),
        ),
      );
      expect(
        find.byKey(const Key('onboarding-signal-doNotDisturb')),
        findsOneWidget,
      );
      expect(
        find.byKey(const Key('onboarding-signal-alarmVolumeZero')),
        findsOneWidget,
      );
      expect(find.byKey(const Key('onboarding-signal-fix')), findsNothing);
    },
  );

  testWidgets('the back button counts as seen too', (
    WidgetTester tester,
  ) async {
    final CourierPlatform platform = await _open(tester);
    expect(platform.permissions.seen, isFalse);
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('onboarding-done')), findsNothing);
    expect(platform.permissions.seen, isTrue);
  });

  test('every state, problem, warning, app and push event has its words', () {
    final List<String> keys = <String>[
      for (final PermissionPhase phase in PermissionPhase.values)
        'phase.${phase.name}',
      for (final PermissionKind kind in PermissionKind.values)
        for (final String part in <String>['title', 'why', 'without', 'how'])
          '${kind.name}.$part',
      for (final OfferProblem problem in OfferProblem.values)
        'signal.${problem.name}',
      for (final OfferWarning warning in OfferWarning.values)
        'signal.${warning.name}',
      for (final NavApp app in NavApp.values) 'nav.app.${app.name}',
      for (final TaskPushKind kind in TaskPushKind.values)
        for (final String part in <String>['title', 'body'])
          'push.${kind == TaskPushKind.unknown ? 'other' : kind.event}.$part',
      for (final ChannelSpec channel
          in CourierPlatform.pushSetup.channels) ...<String>[
        channel.nameKey.substring('onboarding.'.length),
        channel.descriptionKey.substring('onboarding.'.length),
      ],
    ];
    expect(<String>[
      for (final String key in keys)
        if (!onboardingL10n.containsKey('onboarding.$key')) key,
    ], isEmpty);
  });

  group('navigator choice', () {
    const NavTarget target = NavTarget(
      lat: 41.2756,
      lng: 69.2034,
      address: 'Chilonzor 5',
    );

    Future<(CourierPlatform, FakeLinkLauncher)> open(
      WidgetTester tester,
      Set<String> schemes, {
      AppLanguage language = AppLanguage.uz,
    }) async {
      final FakeLinkLauncher launcher = FakeLinkLauncher(schemes: schemes);
      final Harness h = Harness(language: language);
      final CourierPlatform platform = CourierPlatform.fake(launcher: launcher);
      await tester.pumpWidget(
        PlatformScope(
          platform: platform,
          child: CourierApp(services: h.services),
        ),
      );
      // the journal opens first; the page the choice is asked from comes after it
      await tester.pumpAndSettle();
      return (platform, launcher);
    }

    testWidgets('several installed: asked once, remembered, not asked again', (
      WidgetTester tester,
    ) async {
      final (CourierPlatform platform, FakeLinkLauncher launcher) = await open(
        tester,
        <String>{'yandexnavi', 'dgis', 'https'},
      );
      final BuildContext context = tester.element(find.byType(Scaffold).first);
      final Future<bool> first = openNavigation(context, target);
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('nav-yandexNavi')), findsOneWidget);
      expect(find.byKey(const Key('nav-dgis')), findsOneWidget);
      expect(find.byKey(const Key('nav-browser')), findsOneWidget);
      expect(
        find.byKey(const Key('nav-googleMaps')),
        findsNothing,
        reason: 'not installed',
      );
      await tester.tap(find.byKey(const Key('nav-dgis')));
      await tester.pumpAndSettle();
      expect(await first, isTrue);
      expect(launcher.opened.single.scheme, 'dgis');
      expect(await platform.links.remembered(), NavApp.dgis);

      final Future<bool> second = openNavigation(context, target);
      await tester.pumpAndSettle();
      expect(await second, isTrue);
      expect(launcher.opened, hasLength(2));
      expect(find.byKey(const Key('nav-dgis')), findsNothing);

      // the courier can change their mind
      final Future<bool> third = openNavigation(context, target, ask: true);
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('nav-yandexNavi')));
      await tester.pumpAndSettle();
      expect(await third, isTrue);
      expect(await platform.links.remembered(), NavApp.yandexNavi);
    });

    testWidgets(
      'one app: opened without a question; none: said, with the address to read',
      (WidgetTester tester) async {
        final (CourierPlatform _, FakeLinkLauncher launcher) = await open(
          tester,
          <String>{'geo'},
        );
        final BuildContext context = tester.element(
          find.byType(Scaffold).first,
        );
        final Future<bool> one = openNavigation(context, target);
        await tester.pumpAndSettle();
        expect(await one, isTrue);
        expect(launcher.opened.single.scheme, 'geo');

        launcher.schemes.clear();
        final Future<bool> none = openNavigation(context, target);
        await tester.pumpAndSettle();
        expect(await none, isFalse);
        expect(find.textContaining('Chilonzor 5'), findsOneWidget);
      },
    );

    testWidgets(
      'the sheet fits 360x640 with text scale 1.3, and says that there is no point on the map',
      (WidgetTester tester) async {
        for (final AppLanguage language in AppLanguage.values) {
          tester.view.physicalSize = const Size(360, 640);
          tester.view.devicePixelRatio = 1;
          addTearDown(tester.view.reset);
          tester.platformDispatcher.textScaleFactorTestValue = 1.3;
          addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
          final (CourierPlatform _, FakeLinkLauncher launcher) = await open(
            tester,
            <String>{for (final NavApp app in NavApp.values) app.scheme},
            language: language,
          );
          final Future<bool> opened = openNavigation(
            tester.element(find.byType(Scaffold).first),
            const NavTarget(
              address: "Toshkent shahri, Chilonzor tumani, 5-mavze, 12-uy, 3-podyezd, 47-xonadon",
            ),
          );
          await tester.pumpAndSettle();
          expect(
            find.text(onboardingL10n['onboarding.nav.noPoint']!.of(language)),
            findsOneWidget,
          );
          expect(tester.takeException(), isNull);
          await tester.ensureVisible(find.byKey(const Key('nav-browser')));
          await tester.pumpAndSettle();
          await tester.tap(find.byKey(const Key('nav-browser')));
          await tester.pumpAndSettle();
          expect(await opened, isTrue);
          expect(launcher.opened.single.toString(), contains('Chilonzor'));
          expect(tester.takeException(), isNull);
          await tester.pumpWidget(const SizedBox());
        }
      },
    );

    testWidgets(
      'the remembered app does not open: the choice is offered again; an app that fails leaves the address',
      (WidgetTester tester) async {
        final (CourierPlatform platform, FakeLinkLauncher launcher) =
            await open(tester, <String>{'dgis', 'https'});
        await platform.links.remember(NavApp.dgis);
        launcher.failOpen = true;
        final Future<bool> opened = openNavigation(
          tester.element(find.byType(Scaffold).first),
          target,
        );
        await tester.pumpAndSettle();
        await tester.tap(find.byKey(const Key('nav-dgis')));
        await tester.pumpAndSettle();
        expect(await opened, isFalse);
        expect(find.text('Chilonzor 5'), findsOneWidget);
        expect(find.byKey(const Key('read-copy')), findsOneWidget);
      },
    );

    testWidgets('closing the sheet opens nothing and remembers nothing', (
      WidgetTester tester,
    ) async {
      final (CourierPlatform platform, FakeLinkLauncher launcher) = await open(
        tester,
        <String>{'dgis', 'https'},
      );
      final Future<bool> opened = openNavigation(
        tester.element(find.byType(Scaffold).first),
        target,
      );
      await tester.pumpAndSettle();
      await tester.tapAt(const Offset(10, 10));
      await tester.pumpAndSettle();
      expect(await opened, isFalse);
      expect(launcher.opened, isEmpty);
      expect(await platform.links.remembered(), isNull);
    });

    testWidgets('neither a point nor an address: said, no app is asked for', (
      WidgetTester tester,
    ) async {
      await open(tester, <String>{'dgis', 'https'});
      final Future<bool> opened = openNavigation(
        tester.element(find.byType(Scaffold).first),
        const NavTarget(address: ' '),
      );
      await tester.pumpAndSettle();
      expect(await opened, isFalse);
      expect(find.byType(SnackBar), findsOneWidget);
      expect(find.byKey(const Key('nav-dgis')), findsNothing);
    });

    testWidgets(
      'a call: the dialer; without one the number to read; a bad number is said',
      (WidgetTester tester) async {
        final (CourierPlatform _, FakeLinkLauncher launcher) = await open(
          tester,
          <String>{'tel'},
        );
        final BuildContext context = tester.element(
          find.byType(Scaffold).first,
        );
        expect(await openCall(context, '+998 90 111 22 33'), isTrue);
        expect(launcher.opened.single.toString(), 'tel:+998901112233');
        if (!context.mounted) return;
        expect(await openCall(context, '*#06#'), isFalse);
        await tester.pumpAndSettle();
        expect(find.byType(SnackBar), findsOneWidget);
        launcher.schemes.clear();
        if (!context.mounted) return;
        expect(await openCall(context, '+998 90 111 22 33'), isFalse);
        await tester.pumpAndSettle();
        expect(find.text('+998 90 111 22 33'), findsOneWidget);
      },
    );
  });
}
