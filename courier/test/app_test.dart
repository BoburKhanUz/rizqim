import 'dart:io';

import 'package:fake_async/fake_async.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/app.dart';
import 'package:rizqim_courier/src/app_config.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/push.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  testWidgets(
    'the app starts without any Firebase setting: push is off and said so',
    (WidgetTester tester) async {
      // What main() does with a build that was given no FIREBASE_* define
      final PushService push = PushService.fromConfig(
        const PushConfig.fromEnvironment(),
      );
      await push.start();
      expect(push, isA<DisabledPush>());
      expect(push.enabled, isFalse);

      final Harness h = Harness(push: push);
      await tester.pumpWidget(CourierApp(services: h.services));
      await tester.pump();
      expect(find.text('Rizqim Kuryer'), findsOneWidget);
      expect(find.textContaining("Push o'chiq"), findsOneWidget);
      expect(find.text('Versiya ${AppConfig.fullVersion}'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  test('push is on only with all four settings', () {
    expect(const PushConfig().isConfigured, isFalse);
    expect(
      const PushConfig(appId: 'a', apiKey: 'k', senderId: 's').isConfigured,
      isFalse,
    );
    expect(
      const PushConfig(appId: 'a', senderId: 's', projectId: 'p').isConfigured,
      isFalse,
    );
    const PushConfig full = PushConfig(
      appId: 'a',
      apiKey: 'k',
      senderId: 's',
      projectId: 'p',
    );
    expect(full.isConfigured, isTrue);
    expect(PushService.fromConfig(full), isA<FirebasePush>());
  });

  testWidgets(
    'Firebase that fails to start leaves push off and the app running',
    (WidgetTester tester) async {
      // No Firebase platform in a test: initializeApp fails, exactly as with wrong settings on a phone
      final PushService push = PushService.fromConfig(
        const PushConfig(
          appId: 'a',
          apiKey: 'k',
          senderId: 's',
          projectId: 'p',
        ),
      );
      await tester.runAsync(push.start);
      expect(push.enabled, isFalse);
      final Harness h = Harness(push: push);
      await tester.pumpWidget(CourierApp(services: h.services));
      await tester.pump();
      expect(find.text('Rizqim Kuryer'), findsOneWidget);
    },
  );

  test(
    'Firebase that never answers is given up on: push off, start goes on',
    () {
      fakeAsync((FakeAsync async) {
        // Inside fake time the platform call never completes: only the timeout can end the wait
        final FirebasePush push = FirebasePush(
          const PushConfig(
            appId: 'a',
            apiKey: 'k',
            senderId: 's',
            projectId: 'p',
          ),
        );
        bool done = false;
        push.start().then((_) => done = true);
        async.elapse(const Duration(seconds: 4));
        expect(done, isFalse);
        async.elapse(const Duration(seconds: 2));
        expect(done, isTrue);
        expect(push.enabled, isFalse);
      });
    },
  );

  testWidgets('the language switch rewords the app at once', (
    WidgetTester tester,
  ) async {
    final Harness h = Harness();
    await tester.pumpWidget(CourierApp(services: h.services));
    await tester.pump();
    expect(find.text('Dala sinovi'), findsOneWidget);
    await tester.tap(find.text('Русский'));
    await tester.pumpAndSettle();
    expect(find.text('Полевой тест'), findsOneWidget);
    expect(find.text('Rizqim Курьер'), findsOneWidget);
    expect(h.services.language.language, AppLanguage.ru);
    await tester.tap(find.text('English'));
    await tester.pumpAndSettle();
    expect(find.text('Field test'), findsOneWidget);
  });

  testWidgets('an unknown route name does not crash the navigator', (
    WidgetTester tester,
  ) async {
    final Harness h = Harness();
    await tester.pumpWidget(CourierApp(services: h.services));
    await tester.pump();
    final NavigatorState navigator = tester.state(find.byType(Navigator));
    expect(() => navigator.pushNamed('/nowhere'), throwsA(anything));
  });

  test('AppConfig carries the version of pubspec.yaml', () {
    final String pubspec = File('pubspec.yaml').readAsStringSync();
    expect(pubspec, contains('\nversion: ${AppConfig.fullVersion}\n'));
    expect(AppConfig.app, 'courier');
    expect(AppConfig.fieldTestHealthUrl, endsWith('/v1/health'));
  });

  test('the Android manifest asks for what the plan allows, and nothing it forbids', () {
    final String manifest = File('android/app/src/main/AndroidManifest.xml')
        .readAsStringSync();
    final Set<String> permissions = <String>{
      for (final RegExpMatch m in RegExp(
        r'<uses-permission\s+android:name="([^"]+)"',
      ).allMatches(manifest))
        m.group(1)!,
    };
    expect(permissions, <String>{
      'android.permission.INTERNET',
      'android.permission.ACCESS_FINE_LOCATION',
      'android.permission.ACCESS_COARSE_LOCATION',
      'android.permission.FOREGROUND_SERVICE',
      'android.permission.FOREGROUND_SERVICE_LOCATION',
      'android.permission.POST_NOTIFICATIONS',
      'android.permission.WAKE_LOCK',
    });
    expect(manifest, contains('android:allowBackup="false"'));
    expect(manifest, contains('android:foregroundServiceType="location"'));
    // the service and the receiver are never reachable from other apps
    expect(
      RegExp(
        r'<service[^>]*android:exported="false"',
        dotAll: true,
      ).hasMatch(manifest),
      isTrue,
    );
    expect(
      RegExp(
        r'<receiver[^>]*android:exported="false"',
        dotAll: true,
      ).hasMatch(manifest),
      isTrue,
    );
  });

  test('the Android build has the plan\'s SDK levels and no Firebase file', () {
    final String gradle = File('android/app/build.gradle.kts')
        .readAsStringSync();
    expect(gradle, contains('applicationId = "uz.rizqim.courier"'));
    expect(gradle, contains('minSdk = 26'));
    expect(gradle, contains('targetSdk = 36'));
    // the google-services plugin (which needs the JSON file) is not applied
    expect(gradle, isNot(contains('com.google.gms')));
    expect(File('android/app/google-services.json').existsSync(), isFalse);
  });
}
