import 'dart:async';
import 'dart:io';

import 'package:fake_async/fake_async.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/app.dart';
import 'package:rizqim_courier/src/app_config.dart';
import 'package:rizqim_courier/src/features/settings/routes.dart';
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
      expect(find.text('Versiya ${AppConfig.fullVersion}'), findsOneWidget);
      final NavigatorState navigator = tester.state(find.byType(Navigator));
      unawaited(navigator.pushNamed(settingsRoute));
      await tester.pumpAndSettle();
      expect(find.text("Bu telefonga bildirishnoma kelmaydi"), findsOneWidget);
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
    // `tools:node="remove"` entries take a permission out of the merged manifest: they are the opposite of asking
    final Set<String> permissions = <String>{};
    final Set<String> removed = <String>{};
    for (final RegExpMatch m in RegExp(
      r'<uses-permission\s+android:name="([^"]+)"([^>]*)>',
    ).allMatches(manifest)) {
      (m.group(2)!.contains('tools:node="remove"') ? removed : permissions).add(
        m.group(1)!,
      );
    }
    expect(removed, <String>{
      'android.permission.RECEIVE_BOOT_COMPLETED',
      'android.permission.ACCESS_BACKGROUND_LOCATION',
      'com.google.android.gms.permission.AD_ID',
    });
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

  test('the field test has its own notification text in every language', () {
    // the shift's text says the location goes to the store; in the field test nothing is sent
    for (final String folder in <String>['values', 'values-ru', 'values-en']) {
      final String strings = File(
        'android/app/src/main/res/$folder/strings.xml',
      ).readAsStringSync();
      for (final String name in <String>[
        'tracking_title',
        'tracking_text',
        'tracking_test_title',
        'tracking_test_text',
        // no order in a store that follows only orders; switched off in the phone; news from the server
        'tracking_idle_title',
        'tracking_idle_text',
        'tracking_off_title',
        'tracking_off_text',
        'news_title',
        'news_text',
      ]) {
        expect(strings, contains('name="$name"'), reason: '$folder: $name');
      }
    }
    final String service = File(
      'android/app/src/main/kotlin/uz/rizqim/courier/LocationService.kt',
    ).readAsStringSync();
    expect(service, contains('R.string.tracking_test_title'));
    expect(service, contains('R.string.tracking_test_text'));
  });

  test('the token of the location service is never in a log line', () {
    for (final FileSystemEntity entry in Directory(
      'android/app/src/main/kotlin',
    ).listSync(recursive: true)) {
      if (entry is! File || !entry.path.endsWith('.kt')) continue;
      final String source = entry.readAsStringSync();
      for (final RegExpMatch m in RegExp(
        r'Log\.\w\(TAG, (.*)\)',
      ).allMatches(source)) {
        // the class of an error only: its message may hold an address or a header
        expect(
          m.group(1),
          matches(RegExp(r'^"[a-z :]+(\$\{e\.javaClass\.simpleName\})?"$')),
          reason: entry.path,
        );
      }
      expect(source, isNot(contains('println(')), reason: entry.path);
      expect(source, isNot(contains('printStackTrace')), reason: entry.path);
    }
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

  test('the Kotlin unit tests and the pure track package use only classes an Android unit test can compile', () {
    // CI compiles them against android.jar (no com.sun.*, no javax.* beyond Android's); the local JVM run would not notice
    const List<String> allowed = <String>[
      'java.io.',
      'java.net.',
      'java.text.',
      'java.util.',
      'org.json.',
      'org.junit.',
      'uz.rizqim.courier.track.',
      // An interface of android.jar: a test may fake it in memory
      'android.content.SharedPreferences',
    ];
    final List<String> problems = <String>[];
    for (final String dir in <String>[
      'android/app/src/test/kotlin',
      'android/app/src/main/kotlin/uz/rizqim/courier/track',
    ]) {
      for (final FileSystemEntity entry in Directory(
        dir,
      ).listSync(recursive: true)) {
        if (entry is! File || !entry.path.endsWith('.kt')) continue;
        final String source = entry.readAsStringSync();
        for (final RegExpMatch m in RegExp(
          r'^import\s+([\w.]+)',
          multiLine: true,
        ).allMatches(source)) {
          final String name = m.group(1)!;
          if (!allowed.any(name.startsWith)) {
            problems.add('${entry.path}: $name');
          }
        }
        // fully qualified uses slip past the imports
        if (RegExp(r'\b(com\.sun|sun|jdk|javax)\.\w').hasMatch(source)) {
          problems.add('${entry.path}: JDK-only class');
        }
      }
    }
    expect(problems, isEmpty);
  });
}
