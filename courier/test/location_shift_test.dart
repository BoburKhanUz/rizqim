import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/onboarding/routes.dart';
import 'package:rizqim_courier/src/features/shift/routes.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/fake_location_tracker.dart';
import 'package:rizqim_courier/src/platform/location_tracker.dart';
import 'package:rizqim_courier/src/platform/permissions.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

// The location service with the shift (docs/PHASE7_PLAN.md, K3-A6), through the whole app over the fake server and the
// fake phone.

FakeLocationTracker tracker(PhoneWorld w) =>
    w.services.tracker as FakeLocationTracker;

/// A phone in a store that follows its couriers; [agreed]: the explanation was accepted before.
PhoneWorld followed({
  bool shift = true,
  bool agreed = true,
  bool required = false,
  AppLanguage language = AppLanguage.uz,
}) {
  final PhoneWorld w = phone(shift: shift, language: language);
  w.server.couriers[sardor]!
    ..tracked = true
    ..settings['tracking_required'] = required;
  if (agreed) w.permissionMemory.marks.add('own.location.agreed.$sardor');
  return w;
}

Object? lastStart(PhoneWorld w, String field) =>
    (w.server.requests
            .lastWhere((o) => o.uri.path.endsWith('/shift/start'))
            .data!
        as Map<Object?, Object?>)[field];

bool saidLocation(PhoneWorld w) =>
    (w.server.requests
                .lastWhere((o) => o.uri.path.endsWith('/shift/start'))
                .data!
            as Map<Object?, Object?>)
        .containsKey('location_enabled');

Future<void> openShift(WidgetTester tester, PhoneWorld w) async {
  await work(tester, w);
  await tapKey(tester, 'nav-$shiftRoute');
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  group('a store that does not follow its couriers', () {
    testWidgets('nothing is started, asked, sent or shown', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone(shift: false);
      w.permissions.locationState = PermissionState.denied;
      await openShift(tester, w);
      await tapKey(tester, 'shift-start');
      expect(w.store.onShift, isTrue);
      expect(saidLocation(w), isFalse);
      expect(tracker(w).starts, isEmpty);
      expect(tracker(w).stops, 0);
      expect(w.permissions.locationRequests, 0);
      expect(byKey('location-agree'), findsNothing);
      expect(byKey('shift-location-on'), findsNothing);
      expect(byKey('shift-location-fix'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('a service left from before is stopped with its token', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      tracker(w)
        ..wanted = true
        ..running = true;
      await work(tester, w);
      expect(tracker(w).stops, 1);
      expect(tracker(w).wanted, isFalse);
      await closeApp(tester, w);
    });
  });

  group('the service and the shift', () {
    testWidgets('it starts with the shift and stops with it', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed(shift: false);
      await openShift(tester, w);
      expect(tracker(w).starts, isEmpty);
      await tapKey(tester, 'shift-start');
      expect(lastStart(w, 'location_enabled'), isTrue);
      final TrackerStart sent = tracker(w).starts.single;
      expect(sent.mode, TrackerMode.ingest);
      expect(sent.token, w.store.ingest!.token);
      expect(sent.url, w.store.ingest!.url);
      expect(sent.activeDelivery, isFalse);
      // the fixture's store does not follow a courier without an order
      expect(sent.trackIdle, isFalse);
      expect(sent.settings.toMap(), containsPair('pausedSampleS', 60));
      expect(sent.settings.toMap(), containsPair('activeSampleS', 10));
      expect(byKey('shift-location-on'), findsOneWidget);

      await tapKey(tester, 'shift-end');
      await tapKey(tester, 'shift-end-sure');
      expect(w.store.onShift, isFalse);
      expect(tracker(w).stops, 1);
      expect(tracker(w).running, isFalse);
      expect(byKey('shift-location-on'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('an order makes it active, a new token alone changes nothing', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed();
      await work(tester, w);
      expect(tracker(w).starts, hasLength(1));
      w.server.couriers[sardor]!.ingestSerial++;
      w.store.refresh(unconditional: true).ignore();
      await settle(tester);
      expect(w.store.ingest!.token, isNot(tracker(w).starts.last.token));
      expect(tracker(w).starts, hasLength(1));

      w.server.addDelivery();
      await reread(tester, w);
      expect(tracker(w).starts, hasLength(2));
      expect(tracker(w).starts.last.activeDelivery, isTrue);
      expect(tracker(w).starts.last.token, w.store.ingest!.token);
      await closeApp(tester, w);
    });

    testWidgets('a long shift gets a fresh token in time', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed();
      await work(tester, w);
      final String first = tracker(w).starts.single.token!;
      w.server.advance(const Duration(hours: 7));
      w.server.couriers[sardor]!.ingestSerial++;
      w.store.refresh(unconditional: true).ignore();
      await settle(tester);
      tracker(w).tell();
      await settle(tester);
      expect(tracker(w).starts, hasLength(2));
      expect(tracker(w).starts.last.token, isNot(first));
      await closeApp(tester, w);
    });

    testWidgets('a sign-out stops it', (WidgetTester tester) async {
      final PhoneWorld w = followed();
      await work(tester, w);
      expect(tracker(w).running, isTrue);
      w.session.signOut().ignore();
      await settle(tester);
      expect(tracker(w).running, isFalse);
      expect(tracker(w).wanted, isFalse);
      await closeApp(tester, w);
    });

    testWidgets('another phone takes the shift: it stops here', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed();
      await work(tester, w);
      w.server.couriers[sardor]!.shiftDevice = 'another-phone';
      w.store.refresh(unconditional: true).ignore();
      await settle(tester);
      expect(w.store.shiftOnOtherDevice, isTrue);
      expect(tracker(w).running, isFalse);
      await closeApp(tester, w);
    });

    testWidgets('no connection does not stop it', (WidgetTester tester) async {
      final PhoneWorld w = followed();
      await work(tester, w);
      w.server.offline = true;
      await reread(tester, w);
      expect(tracker(w).running, isTrue);
      expect(tracker(w).stops, 0);
      await closeApp(tester, w);
    });
  });

  group('what the service hears from the server', () {
    testWidgets('401: the app asks who has the shift and goes on with a new '
        'token', (WidgetTester tester) async {
      final PhoneWorld w = followed();
      await work(tester, w);
      final int asked = w.count('/courier/me');
      w.server.couriers[sardor]!.ingestSerial++;
      tracker(w).end(TrackerStop.ingestInvalid);
      await settle(tester);
      expect(w.count('/courier/me'), asked + 1);
      expect(tracker(w).running, isTrue);
      expect(tracker(w).starts, hasLength(2));
      expect(tracker(w).starts.last.token, endsWith('-2'));

      // refused again at once: it is not tried for ever, the courier can still press
      w.server.couriers[sardor]!.ingestSerial++;
      tracker(w).end(TrackerStop.ingestInvalid);
      await settle(tester);
      expect(tracker(w).starts, hasLength(2));
      await tapKey(tester, 'nav-$shiftRoute');
      expect(byKey('shift-location-stopped'), findsOneWidget);
      await tapKey(tester, 'shift-location-fix');
      expect(tracker(w).starts, hasLength(3));
      expect(byKey('shift-location-on'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('the shift was ended elsewhere: nothing starts again', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed();
      await openShift(tester, w);
      w.server.couriers[sardor]!.shift = null;
      tracker(w).end(TrackerStop.shiftEnded);
      await settle(tester);
      expect(w.store.onShift, isFalse);
      expect(tracker(w).starts, hasLength(1));
      expect(byKey('shift-start'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('a new rev reads the server again, once', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed();
      await work(tester, w);
      final int asked = w.count('/courier/me');
      w.server.addDelivery();
      tracker(w)
        ..rev = 'new'
        ..tell();
      await settle(tester);
      expect(w.store.deliveries, hasLength(1));
      expect(w.count('/courier/me'), asked + 1);
      tracker(w).tell();
      await settle(tester);
      expect(w.count('/courier/me'), asked + 1);
      await closeApp(tester, w);
    });
  });

  group('the explanation', () {
    testWidgets('comes before the system asks, and "I agree" starts it all', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed(shift: false, agreed: false);
      w.permissions
        ..locationState = PermissionState.denied
        ..locationAfterRequest = PermissionState.granted;
      await openShift(tester, w);
      await tapKey(tester, 'shift-start');
      expect(byKey('location-main'), findsOneWidget);
      expect(w.permissions.locationRequests, 0);
      expect(w.count('/shift/start'), 0);
      await tapKey(tester, 'location-agree');
      expect(w.permissions.locationRequests, 1);
      expect(w.store.onShift, isTrue);
      expect(lastStart(w, 'location_enabled'), isTrue);
      expect(tracker(w).running, isTrue);
      await closeApp(tester, w);
    });

    testWidgets('"Not now": the shift starts, nothing is asked or collected', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed(shift: false, agreed: false);
      // allowed long ago for another reason: still no yes
      await openShift(tester, w);
      await tapKey(tester, 'shift-start');
      await tapKey(tester, 'location-later');
      expect(w.store.onShift, isTrue);
      expect(lastStart(w, 'location_enabled'), isFalse);
      expect(w.permissions.locationRequests, 0);
      expect(tracker(w).starts, isEmpty);
      expect(byKey('shift-location-consent'), findsOneWidget);

      // not again at the next shift, but the button is there
      await tapKey(tester, 'shift-end');
      await tapKey(tester, 'shift-end-sure');
      await tapKey(tester, 'shift-start');
      expect(byKey('location-main'), findsNothing);
      expect(w.store.onShift, isTrue);
      await tapKey(tester, 'shift-location-fix');
      await tapKey(tester, 'location-agree');
      expect(tracker(w).running, isTrue);
      expect(byKey('shift-location-on'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('the back button is not a yes', (WidgetTester tester) async {
      final PhoneWorld w = followed(shift: false, agreed: false);
      await openShift(tester, w);
      await tapKey(tester, 'shift-start');
      expect(byKey('location-main'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await settle(tester);
      expect(w.store.onShift, isTrue);
      expect(lastStart(w, 'location_enabled'), isFalse);
      expect(tracker(w).starts, isEmpty);
      await closeApp(tester, w);
    });

    testWidgets('the yes of one courier is not the yes of the next', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed(agreed: false);
      w.permissionMemory.marks.add('own.location.agreed.$botir');
      await work(tester, w);
      expect(tracker(w).starts, isEmpty);
      await closeApp(tester, w);
    });

    testWidgets('a store that insists: refused in words, with the way out', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed(
        shift: false,
        agreed: false,
        required: true,
      );
      await openShift(tester, w);
      await tapKey(tester, 'shift-start');
      await tapKey(tester, 'location-later');
      expect(w.store.onShift, isFalse);
      expect(find.text(say(w, 'reason.tracking_required')), findsOneWidget);
      await tapKey(tester, 'shift-location-fix');
      await tapKey(tester, 'location-agree');
      await tapKey(tester, 'shift-start');
      expect(w.store.onShift, isTrue);
      expect(tracker(w).running, isTrue);
      await closeApp(tester, w);
    });

    testWidgets('from the permissions page too', (WidgetTester tester) async {
      final PhoneWorld w = followed(agreed: false);
      w.permissions
        ..locationState = PermissionState.denied
        ..locationAfterRequest = PermissionState.granted;
      await work(tester, w);
      Navigator.of(tester.element(byKey('nav-$shiftRoute')))
          .pushNamed<Object?>(onboardingRoute)
          .ignore();
      await settle(tester);
      await tapKey(tester, 'onboarding-location-act');
      expect(byKey('location-main'), findsOneWidget);
      expect(w.permissions.locationRequests, 0);
      await tapKey(tester, 'location-agree');
      expect(w.permissions.locationRequests, 1);
      expect(tracker(w).running, isTrue);
      await closeApp(tester, w);
    });

    testWidgets('says what Google Play wants to read, in three languages', (
      WidgetTester tester,
    ) async {
      final Map<AppLanguage, List<String>> words = <AppLanguage, List<String>>{
        AppLanguage.uz: <String>['joylashuv', 'Ilova yopiq'],
        AppLanguage.ru: <String>['местоположении', 'приложение закрыто'],
        AppLanguage.en: <String>[
          'location',
          'even when the app is closed or not in use',
        ],
      };
      for (final MapEntry<AppLanguage, List<String>> e in words.entries) {
        final PhoneWorld w = followed(agreed: false, language: e.key);
        for (final String word in e.value) {
          expect(say(w, 'onboarding.consent.main'), contains(word));
        }
        w.session.dispose();
      }
    });
  });

  group('"location is lost"', () {
    Future<PhoneWorld> onShift(
      WidgetTester tester, {
      void Function(PhoneWorld w)? before,
    }) async {
      final PhoneWorld w = followed();
      before?.call(w);
      await openShift(tester, w);
      return w;
    }

    testWidgets('switched off in the phone: opens the switch, goes away by '
        'itself', (WidgetTester tester) async {
      final PhoneWorld w = await onShift(tester);
      expect(byKey('shift-location-on'), findsOneWidget);
      tracker(w)
        ..locationEnabled = false
        ..tell();
      await settle(tester);
      expect(byKey('shift-location-off'), findsOneWidget);
      expect(
        find.textContaining(say(w, 'shift.location.lost')),
        findsOneWidget,
      );
      await tapKey(tester, 'shift-location-fix');
      expect(device(w).locationSettingsOpened, 1);
      tracker(w)
        ..locationEnabled = true
        ..tell();
      await settle(tester);
      expect(byKey('shift-location-on'), findsOneWidget);
      // the service ran all along
      expect(tracker(w).starts, hasLength(1));
      await closeApp(tester, w);
    });

    testWidgets('the permission was taken away: explained, asked, started', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await onShift(
        tester,
        before: (PhoneWorld w) {
          // Android ends the app with the permission; the service is gone, its token is still there
          tracker(w).wanted = true;
          w.permissions
            ..locationState = PermissionState.denied
            ..locationAfterRequest = PermissionState.granted;
        },
      );
      expect(tracker(w).starts, isEmpty);
      expect(byKey('shift-location-permission'), findsOneWidget);
      await tapKey(tester, 'shift-location-fix');
      expect(w.permissions.locationRequests, 0);
      await tapKey(tester, 'location-agree');
      expect(w.permissions.locationRequests, 1);
      expect(tracker(w).running, isTrue);
      expect(byKey('shift-location-on'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('refused for good: the settings page', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await onShift(
        tester,
        before: (PhoneWorld w) {
          w.permissionMemory.marks.add('blocked.location');
          w.permissions.locationState = PermissionState.denied;
        },
      );
      expect(byKey('shift-location-blocked'), findsOneWidget);
      await tapKey(tester, 'shift-location-fix');
      expect(w.permissions.settingsOpened, 1);
      expect(w.permissions.locationRequests, 0);
      await closeApp(tester, w);
    });

    testWidgets('only the approximate location is no location', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = followed(shift: false);
      device(w).approximate = true;
      w.permissionMemory.marks.addAll(<String>['precise.asked']);
      w.permissions.locationState = PermissionState.denied;
      await openShift(tester, w);
      await tapKey(tester, 'shift-start');
      expect(lastStart(w, 'location_enabled'), isFalse);
      expect(tracker(w).starts, isEmpty);
      expect(byKey('shift-location-approximate'), findsOneWidget);
      await tapKey(tester, 'shift-location-fix');
      expect(w.permissions.settingsOpened, 1);
      await closeApp(tester, w);
    });

    testWidgets('the phone had stopped the app: the instructions, once', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await onShift(
        tester,
        before: (PhoneWorld w) {
          tracker(w)
            ..facts = const DeviceFacts(manufacturer: 'Xiaomi')
            ..running = true
            ..wanted = true
            ..wasKilled = true;
        },
      );
      expect(byKey('shift-location-killed'), findsOneWidget);
      await tapKey(tester, 'shift-location-fix');
      expect(find.text(say(w, 'onboarding.phone.xiaomi')), findsOneWidget);
      expect(
        find.textContaining(say(w, 'onboarding.phone.xiaomi.1')),
        findsOneWidget,
      );
      await tapKey(tester, 'phone-autostart');
      expect(device(w).autostartSettingsOpened, 1);
      await tapKey(tester, 'phone-battery');
      expect(device(w).batterySettingsOpened, 1);
      await tapKey(tester, 'phone-huawei');
      expect(
        find.textContaining(say(w, 'onboarding.phone.huawei.3')),
        findsOneWidget,
      );
      await tester.binding.handlePopRoute();
      await settle(tester);
      expect(byKey('shift-location-on'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('orders, money and the end of the shift never wait for it', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await onShift(
        tester,
        before: (PhoneWorld w) {
          w.permissions.locationState = PermissionState.denied;
          tracker(w).startResult = TrackerStartResult.permission;
        },
      );
      expect(byKey('shift-location-permission'), findsOneWidget);
      await tapKey(tester, 'shift-end');
      await tapKey(tester, 'shift-end-sure');
      expect(w.store.onShift, isFalse);
      expect(byKey('shift-location-permission'), findsNothing);
      await closeApp(tester, w);
    });
  });

  testWidgets('a running field test is left alone and gives the service back', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = followed();
    await work(tester, w);
    await tracker(w).start(
      const TrackerStart(mode: TrackerMode.test, url: 'https://h.test/v1'),
    );
    tracker(w).tell();
    w.server.addDelivery();
    await reread(tester, w);
    expect(tracker(w).starts, hasLength(2));
    expect(tracker(w).stops, 0);
    await tracker(w).stop();
    tracker(w).tell();
    await settle(tester);
    expect(tracker(w).starts.last.mode, TrackerMode.ingest);
    expect(tracker(w).running, isTrue);
    await closeApp(tester, w);
  });
}
