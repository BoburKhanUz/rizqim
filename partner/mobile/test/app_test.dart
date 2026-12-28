import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_partner/src/app.dart';
import 'package:rizqim_partner/src/app_config.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/platform/push.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'support/harness.dart';

String _read(String path) => File(path).readAsStringSync();

List<File> _files(String dir, String extension) => <File>[
  for (final FileSystemEntity e in Directory(dir).listSync(recursive: true))
    if (e is File && e.path.endsWith(extension)) e,
];

void main() {
  testWidgets(
    'the home page: the app name in the Rizqim theme, three languages',
    (WidgetTester tester) async {
      final Harness h = Harness();
      await tester.pumpWidget(
        PartnerApp(services: h.services, themeMode: ThemeMode.light),
      );
      expect(find.text('Rizqim Hamkor'), findsOneWidget);
      final BuildContext context = tester.element(find.text('Rizqim Hamkor'));
      expect(Theme.of(context).colorScheme, RzTheme.light().colorScheme);
      expect(
        find.text('Versiya 0.1.0+1 · field-test · 1a2b3c4'),
        findsOneWidget,
      );
      await tester.tap(find.text('Русский'));
      await tester.pumpAndSettle();
      expect(find.text('Rizqim Партнёр'), findsOneWidget);
      expect(h.services.language.language, AppLanguage.ru);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('the home page leads to the field test', (
    WidgetTester tester,
  ) async {
    final Harness h = Harness();
    await tester.pumpWidget(PartnerApp(services: h.services));
    await tester.tap(find.byKey(const Key('home-field-test')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('field-build')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'every start names the server to the phone and uploads the push token; a resume uploads a changed one',
    (WidgetTester tester) async {
      final FakePush push = FakePush();
      final Harness h = Harness(push: push);
      await h.server.sendCode('+998901112233');
      await h.server.verifyCode(
        phone: '+998901112233',
        code: h.server.code,
        device: const PartnerDevice(),
      );
      await tester.pumpWidget(PartnerApp(services: h.services));
      await tester.pumpAndSettle();
      expect(h.alerts.calls, contains('setServer:fake'));
      expect(h.server.pushToken, push.value);
      // the app comes back from the background with another token
      push.value = 'rotated-token-0123456789';
      for (final AppLifecycleState state in <AppLifecycleState>[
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
      expect(h.server.pushToken, 'rotated-token-0123456789');
      expect(tester.takeException(), isNull);
    },
  );

  test('the server\'s name for the phone\'s memory of alerts', () {
    expect(AppConfig.serverNameOf(''), 'fake');
    expect(AppConfig.serverNameOf('http://10.0.2.2:8000/api'), 'fake');
    expect(
      AppConfig.serverNameOf('https://api.rizqim.uz/api'),
      'api.rizqim.uz',
    );
    expect(
      AppConfig.serverNameOf(' https://Staging.Rizqim.uz:8443/api/ '),
      'staging.rizqim.uz:8443',
    );
  });

  test(
    'only a build labelled field-test is a field-test build, on both sides',
    () {
      expect(AppConfig.isFieldTest('field-test'), isTrue);
      for (final String other in <String>[
        '',
        'release',
        'Field-Test',
        'field-test2',
      ]) {
        expect(AppConfig.isFieldTest(other), isFalse, reason: other);
      }
      // the same dart-define becomes the one resource the Kotlin side reads
      final String gradle = _read('android/app/build.gradle.kts');
      expect(
        gradle,
        contains('dartDefines["RIZQIM_BUILD_LABEL"] == "field-test"'),
      );
      expect(
        gradle,
        contains(
          'resValue("bool", "alert_field_test", fieldTestBuild.toString())',
        ),
      );
      final String settings = _read(
        'android/app/src/main/kotlin/uz/rizqim/partner/alert/AlertSettings.kt',
      );
      expect(settings, contains('R.bool.alert_field_test'));
      // every read of a stored switch goes through the one rule that ignores it in a normal build
      expect(settings, contains('AlertModels.modes('));
      expect(
        RegExp(r'prefs\.get(String|Boolean)\(').allMatches(settings),
        hasLength(3),
      );
    },
  );

  test('the fallback service: one way out, a wake lock with a limit, no call that could strand a start', () {
    final String service =
        _read(
              'android/app/src/main/kotlin/uz/rizqim/partner/alert/RingService.kt',
            )
            .replaceAll(RegExp(r'/\*.*?\*/', dotAll: true), '')
            .replaceAll(RegExp(r'//.*'), '');
    // stopped only with the id of the last start it received: the system ignores it when a newer start is queued
    expect('stopSelf('.allMatches(service), hasLength(1));
    expect(service, contains('stopSelf(lastStartId)'));
    expect(service, isNot(contains('stopService(')));
    // startForeground is the first thing a foreground start does
    final String command = service.substring(
      service.indexOf('override fun onStartCommand'),
      service.indexOf('override fun onTimeout'),
    );
    expect(
      command.indexOf('startForeground('),
      lessThan(command.indexOf('wanted.isEmpty()')),
    );
    expect(
      command.indexOf('startForeground('),
      lessThan(command.indexOf('play()')),
    );
    // the wake lock always has a timeout, and the way out lets it go
    expect('.acquire('.allMatches(service), hasLength(1));
    expect(service, contains('lock.acquire(AlertLimits.WAKE_LOCK_MS)'));
    expect(service, contains('it.release()'));
    expect(service, contains('PowerManager.PARTIAL_WAKE_LOCK'));
    // start and stop are carried out on the main thread, in order
    expect(service, contains('main.post {'));
  });

  test('AppConfig carries the version of pubspec.yaml', () {
    expect(
      _read('pubspec.yaml'),
      contains('\nversion: ${AppConfig.fullVersion}\n'),
    );
  });

  test('the build name lists the version, the label and the commit', () {
    expect(
      AppConfig.describeBuild(version: '0.1.0+1', label: '', commit: ''),
      '0.1.0+1',
    );
    expect(
      AppConfig.describeBuild(
        version: '0.1.0+1',
        label: 'field-test',
        commit: '1a2b3c4',
      ),
      '0.1.0+1 · field-test · 1a2b3c4',
    );
  });

  test(
    'only an https address counts as a server; the default build has none',
    () {
      expect(AppConfig.serverUrlAllowed('https://api.example.uz/api'), isTrue);
      for (final String url in <String>[
        '',
        'http://localhost/api',
        'http://10.0.2.2/api',
        'api.example.uz',
        'https://',
        'ftp://example.uz',
      ]) {
        expect(AppConfig.serverUrlAllowed(url), isFalse, reason: url);
      }
      expect(AppConfig.hasServer, isFalse);
      expect(AppConfig.app, 'partner');
    },
  );

  test('push is off unless all four Firebase values are given', () {
    expect(const PushConfig.fromEnvironment().isConfigured, isFalse);
    expect(
      PushService.fromConfig(const PushConfig(appId: 'a', apiKey: 'b')),
      isA<DisabledPush>(),
    );
    expect(
      PushService.fromConfig(
        const PushConfig(
          appId: 'a',
          apiKey: 'b',
          senderId: 'c',
          projectId: 'd',
        ),
      ),
      isA<FirebasePush>(),
    );
    expect(shortToken(null), '-');
    expect(shortToken('abcdefghijklmnopqrstuvwxyz'), 'abcdefgh…wxyz');
    expect(shortToken('short'), 'sh…');
  });

  test('the Android manifest asks for notifications and the foreground service, nothing else', () {
    final String manifest = _read('android/app/src/main/AndroidManifest.xml');
    // `tools:node="remove"` entries take a permission out of the merged manifest: they are the opposite of asking
    final Set<String> permissions = <String>{
      for (final RegExpMatch m in RegExp(
        r'<uses-permission\s+android:name="([^"]+)"([^>]*)>',
      ).allMatches(manifest))
        if (!m.group(2)!.contains('tools:node="remove"')) m.group(1)!,
    };
    expect(permissions, <String>{
      'android.permission.POST_NOTIFICATIONS',
      // V2 (alert/RingService.kt): `shortService` has no type permission of its own but needs this one
      'android.permission.FOREGROUND_SERVICE',
      // V2: a partial wake lock while the player plays (the push library brings the same permission anyway)
      'android.permission.WAKE_LOCK',
    });
    expect(manifest, contains('android:allowBackup="false"'));
    // comments aside, none of the permissions the plan rules out is named
    final String code = manifest.replaceAll(
      RegExp(r'<!--.*?-->', dotAll: true),
      '',
    );
    for (final String forbidden in <String>[
      'USE_FULL_SCREEN_INTENT',
      'SYSTEM_ALERT_WINDOW',
      'REQUEST_IGNORE_BATTERY_OPTIMIZATIONS',
      'ACCESS_NOTIFICATION_POLICY',
      'SCHEDULE_EXACT_ALARM',
      'USE_EXACT_ALARM',
      'FOREGROUND_SERVICE_',
      'ACCESS_FINE_LOCATION',
      'READ_PHONE_STATE',
    ]) {
      expect(code, isNot(contains(forbidden)), reason: forbidden);
    }
  });

  test('the manifest replaces the plugin\'s messaging service and starts no engine for a push', () {
    final String manifest = _read('android/app/src/main/AndroidManifest.xml');
    expect(manifest, contains('android:name=".alert.AlertMessagingService"'));
    expect(
      manifest,
      matches(
        RegExp(
          r'<service\s+android:name="io\.flutter\.plugins\.firebase\.messaging\.FlutterFirebaseMessagingService"\s+tools:node="remove"\s*/>',
        ),
      ),
    );
    // the plugin's own switch for its Dart background handler (FlutterFirebaseMessagingBackgroundGate)
    expect(
      manifest,
      matches(
        RegExp(
          r'android:name="firebase_messaging_background_handler_enabled"\s+android:value="false"',
        ),
      ),
    );
    // the fallback service: a short service, not exported, and no receiver starts anything at boot
    expect(
      manifest,
      matches(
        RegExp(
          r'android:name="\.alert\.RingService"\s+android:exported="false"\s+android:foregroundServiceType="shortService"',
        ),
      ),
    );
    final String code = manifest.replaceAll(
      RegExp(r'<!--.*?-->', dotAll: true),
      '',
    );
    expect(code, isNot(contains('BOOT_COMPLETED"/>\n        <')));
    expect(code, isNot(contains('<receiver')));
    // the process starts with the plain Application class: nothing creates an engine before an activity does
    expect(manifest, contains(r'android:name="${applicationName}"'));
  });

  test('no Dart code registers a background message handler', () {
    for (final File file in _files('lib', '.dart')) {
      final String code = file.readAsStringSync().replaceAll(
        RegExp(r'^\s*///?.*$', multiLine: true),
        '',
      );
      expect(code, isNot(contains('onBackgroundMessage')), reason: file.path);
      expect(code, isNot(contains('vm:entry-point')), reason: file.path);
    }
  });

  test('the alert path names no Flutter class: only the channel and the activity do', () {
    const String dir = 'android/app/src/main/kotlin/uz/rizqim/partner/alert';
    final List<File> files = _files(dir, '.kt');
    expect(files.length, greaterThanOrEqualTo(9));
    for (final File file in files) {
      final String name = file.uri.pathSegments.last;
      final String code = file.readAsStringSync().replaceAll(
        RegExp(r'^\s*(/\*\*|\*|//).*$', multiLine: true),
        '',
      );
      final Iterable<String> flutter = RegExp(r'io\.flutter[\w.]*')
          .allMatches(code)
          .map((RegExpMatch m) => m.group(0)!);
      switch (name) {
        case 'AlertChannel.kt':
          // the method channel, created by the activity only
          expect(flutter, isNotEmpty);
        case 'AlertMessagingService.kt':
          // its parent class and nothing else: the plugin's service, which holds no engine
          expect(flutter.toSet(), <String>{
            'io.flutter.plugins.firebase.messaging.FlutterFirebaseMessagingService',
          });
        default:
          expect(flutter, isEmpty, reason: name);
      }
      // and nothing but the activity reaches the channel class
      if (name != 'AlertChannel.kt') {
        expect(code, isNot(contains('AlertChannel')), reason: name);
        expect(code, isNot(contains('FlutterEngine')), reason: name);
      }
    }
  });

  test('every alarm is watched for Do Not Disturb and a call, and no quiet notice stays for ever', () {
    const String dir = 'android/app/src/main/kotlin/uz/rizqim/partner/alert';
    final String notifier = _read('$dir/AlertNotifier.kt');
    String body(String signature) {
      final int from = notifier.indexOf(signature);
      expect(from, isNonNegative, reason: signature);
      final int to = notifier.indexOf('\n    }\n', from);
      return notifier.substring(from, to);
    }

    expect(body('fun postAlarm('), contains('PhoneWatch.ringing(app)'));
    expect(body('fun startRingService('), contains('PhoneWatch.ringing(app)'));
    expect(
      body('fun quieten('),
      contains('.setTimeoutAfter(AlertLimits.QUIET_NOTICE_MS)'),
    );
    // Listened to while something can sound, and no longer; never in the manifest
    final String watch = _read('$dir/PhoneWatch.kt');
    expect(
      watch,
      contains('main.postDelayed(end, AlertLimits.RING_TIMEOUT_MS)'),
    );
    expect(watch, contains('unregisterReceiver(filter)'));
    expect(watch, contains('removeOnModeChangedListener(listener)'));
  });

  test('the Android build has the plan\'s identifiers and SDK levels and no Firebase file', () {
    final String gradle = _read('android/app/build.gradle.kts');
    expect(gradle, contains('applicationId = "uz.rizqim.partner"'));
    expect(gradle, contains('minSdk = 26'));
    expect(gradle, contains('targetSdk = 36'));
    // the google-services plugin (which needs the JSON file) is not applied
    expect(gradle, isNot(contains('com.google.gms')));
    expect(File('android/app/google-services.json').existsSync(), isFalse);
    // Firebase reaches the native side through the four defines only
    for (final String resource in <String>[
      'google_app_id',
      'google_api_key',
      'gcm_defaultSenderId',
      'project_id',
    ]) {
      expect(gradle, contains('"$resource" to "FIREBASE_'));
    }
    // no new library ships: Firebase is compile-only (the plugin brings it), tests use JUnit alone
    final List<String> dependencies = <String>[
      for (final RegExpMatch m in RegExp(
        r'^\s*(\w+)\((?:platform\()?"([^"]+)"',
        multiLine: true,
      ).allMatches(gradle.substring(gradle.indexOf('\ndependencies {'))))
        '${m.group(1)} ${m.group(2)!.replaceAll(RegExp(r':[^:]*\$?[\w.]*$'), '')}',
    ];
    expect(dependencies, <String>[
      'coreLibraryDesugaring com.android.tools:desugar_jdk_libs',
      'compileOnly com.google.firebase:firebase-bom',
      'compileOnly com.google.firebase',
      'testImplementation junit:junit',
    ]);
  });

  test('Kotlin unit tests use only what the JVM and JUnit give', () {
    // android.jar on the unit-test classpath has no javax/com.sun; a test that needs more would not compile in CI
    for (final File file in _files('android/app/src/test', '.kt')) {
      for (final RegExpMatch m in RegExp(
        r'^import\s+([\w.]+)',
        multiLine: true,
      ).allMatches(file.readAsStringSync())) {
        final String name = m.group(1)!;
        expect(
          name.startsWith('java.io.') ||
              name.startsWith('java.util.') ||
              name.startsWith('org.junit.'),
          isTrue,
          reason: '${file.path}: $name',
        );
      }
    }
  });

  test('alert texts for the system exist in the three languages and name no customer data', () {
    Map<String, String> strings(String dir) => <String, String>{
      for (final RegExpMatch m in RegExp(
        r'<string name="(\w+)">(.*?)</string>',
        dotAll: true,
      ).allMatches(_read('android/app/src/main/res/$dir/strings.xml')))
        m.group(1)!: m.group(2)!,
    };
    final Map<String, String> uz = strings('values');
    expect(uz.keys, hasLength(16));
    for (final String dir in <String>['values-ru', 'values-en']) {
      final Map<String, String> other = strings(dir);
      expect(other.keys.toSet(), uz.keys.toSet(), reason: dir);
      for (final String value in other.values) {
        expect(value.trim(), isNotEmpty);
      }
    }
    final RegExp cyrillic = RegExp('[\u0400-\u04FF]');
    for (final String value in uz.values) {
      expect(cyrillic.hasMatch(value), isFalse, reason: value);
    }
    expect(strings('values-ru').values.every(cyrillic.hasMatch), isTrue);
  });
}
