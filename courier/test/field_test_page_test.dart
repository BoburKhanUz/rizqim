import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/app.dart';
import 'package:rizqim_courier/src/app_config.dart';
import 'package:rizqim_courier/src/features/field_test/field_test_controller.dart';
import 'package:rizqim_courier/src/features/field_test/field_test_stats.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/fake_location_tracker.dart';
import 'package:rizqim_courier/src/platform/location_tracker.dart';
import 'package:rizqim_courier/src/platform/permissions.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'field_test_stats_test.dart' show Journal;
import 'support/harness.dart';

Future<void> openFieldTest(WidgetTester tester, Harness h) async {
  // Tall enough for the whole page: the list builds only what is on screen
  tester.view.physicalSize = const Size(1080, 4800);
  tester.view.devicePixelRatio = 2;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(CourierApp(services: h.services));
  await tester.pump();
  await tester.tap(find.byKey(const Key('home-field-test')));
  await tester.pumpAndSettle();
}

Future<void> leave(WidgetTester tester) async {
  // drops the page's refresh timer
  await tester.pumpWidget(const SizedBox());
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  testWidgets(
    'start: permissions are there, the journal is emptied, the service starts in test mode',
    (WidgetTester tester) async {
      final Harness h = Harness();
      await openFieldTest(tester, h);
      expect(find.text('Dala sinovi'), findsOneWidget);
      expect(find.text('Sinov ishlamayapti'), findsOneWidget);

      await tester.tap(find.byKey(const Key('field-test-start')));
      await tester.pumpAndSettle();

      expect(h.permissions.locationRequests, 0);
      expect(h.tracker.clears, 1);
      expect(h.tracker.starts, hasLength(1));
      final TrackerStart start = h.tracker.starts.single;
      expect(start.mode, TrackerMode.test);
      expect(start.url, 'https://health.test.invalid/v1/health');
      // the field test never has a token
      expect(start.token, isNull);
      expect(start.activeDelivery, isTrue);
      // the run is labelled, so its journal is never read as another scenario
      expect(start.label, 'walk60');
      expect(start.attempt, '1');
      expect(start.keepActive, isTrue);
      expect(find.byKey(const Key('field-test-stop')), findsOneWidget);
      await leave(tester);
    },
  );

  testWidgets(
    'the explanation comes before the system dialog; cancelling asks for nothing',
    (WidgetTester tester) async {
      final Harness h = Harness(
        permissions: FakePermissions(
          locationState: PermissionState.denied,
          locationAfterRequest: PermissionState.granted,
          notificationState: PermissionState.denied,
        ),
      );
      await openFieldTest(tester, h);
      await tester.tap(find.byKey(const Key('field-test-start')));
      await tester.pumpAndSettle();
      expect(find.text('Joylashuvga ruxsat'), findsOneWidget);
      expect(h.permissions.locationRequests, 0);

      await tester.tap(find.text('Bekor qilish'));
      await tester.pumpAndSettle();
      expect(h.permissions.locationRequests, 0);
      expect(h.tracker.starts, isEmpty);

      await tester.tap(find.byKey(const Key('field-test-start')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('field-test-explain-continue')));
      await tester.pumpAndSettle();
      expect(h.permissions.locationRequests, 1);
      expect(h.permissions.notificationRequests, 1);
      expect(h.tracker.starts, hasLength(1));
      await leave(tester);
    },
  );

  testWidgets('a refused permission starts nothing and says why', (
    WidgetTester tester,
  ) async {
    final Harness h = Harness(
      permissions: FakePermissions(locationState: PermissionState.blocked),
    );
    await openFieldTest(tester, h);
    await tester.tap(find.byKey(const Key('field-test-start')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('field-test-explain-continue')));
    await tester.pumpAndSettle();
    expect(h.tracker.starts, isEmpty);
    expect(find.byKey(const Key('field-test-problem')), findsOneWidget);
    expect(find.textContaining('Ilova sozlamalarida yoqing'), findsOneWidget);
    await tester.tap(find.text('Ilova sozlamalari'));
    expect(h.permissions.settingsOpened, 1);
    await leave(tester);
  });

  testWidgets('location switched off on the phone is said in words', (
    WidgetTester tester,
  ) async {
    final Harness h = Harness();
    h.tracker.startResult = TrackerStartResult.locationOff;
    await openFieldTest(tester, h);
    await tester.tap(find.byKey(const Key('field-test-start')));
    await tester.pumpAndSettle();
    expect(find.textContaining("Telefonda joylashuv o'chiq"), findsOneWidget);
    expect(find.byKey(const Key('field-test-start')), findsOneWidget);
    await leave(tester);
  });

  testWidgets(
    'the table is computed from the journal: green rows, and a red one',
    (WidgetTester tester) async {
      final Journal j = Journal()
        ..start()
        ..fixes(5, 3600)
        ..requests(30, 3600)
        ..memory(0, 120)
        ..battery(0, 80)
        ..battery(3600, 70)
        ..stop(3600);
      final Harness h = Harness(clock: () => j.at(3700));
      h.tracker.log = j.toString();
      await openFieldTest(tester, h);

      Icon icon(String row) => tester.widget<Icon>(
        find.descendant(
          of: find.byKey(Key('field-test-row-$row')),
          matching: find.byType(Icon),
        ),
      );
      expect(icon('share').icon, Icons.check_circle);
      expect(icon('gap').icon, Icons.check_circle);
      expect(icon('https').icon, Icons.check_circle);
      // 10% in an hour: over the 6% limit
      expect(icon('battery').icon, Icons.cancel);
      expect(find.text('10.0%/h'), findsOneWidget);
      expect(find.text("O'tmadi"), findsOneWidget);
      await leave(tester);
    },
  );

  testWidgets(
    '"Natijani ulashish" hands the numbers to the share sheet, without anything personal',
    (WidgetTester tester) async {
      final Journal j = Journal()
        ..start(scenario: FieldScenario.reopen, attempt: 2)
        ..resume(100)
        ..fix(104);
      final Harness h = Harness(clock: () => j.at(200));
      h.tracker.log = j.toString();
      SharedPreferences.setMockInitialValues(<String, Object>{
        // what is chosen on the screen now is another test: the result names the journal's own
        'courier.field_test.scenario': 'walk60',
        'courier.field_test.run': 1,
      });
      await openFieldTest(tester, h);
      await tester.ensureVisible(find.byKey(const Key('field-test-share')));
      await tester.tap(find.byKey(const Key('field-test-share')));
      await tester.pumpAndSettle();

      final String shared = h.tracker.shared.single;
      expect(shared, contains('Test Phone'));
      expect(shared, contains('API 34'));
      expect(shared, contains("“Hammasini tozalash”dan keyin"));
      expect(shared, contains('2-urinish: sozlashdan keyin'));
      expect(shared, isNot(contains('1-urinish')));
      // which build was measured
      expect(shared, contains('Rizqim Kuryer 0.3.0+3'));
      expect(
        shared,
        contains('[OK] Qayta ochilgach joylashuv tiklanishi: 4 s (≤ 15 s)'),
      );
      expect(shared, contains('RESULT: PASS'));
      // the health address is not part of the result
      expect(shared, isNot(contains('health.test.invalid')));
      await leave(tester);
    },
  );

  testWidgets('the result carries the regimes and the accuracy without GPS', (
    WidgetTester tester,
  ) async {
    final Journal j = Journal()
      ..start(scenario: FieldScenario.still90)
      ..regime(0, 'active')
      ..regime(180, 'paused')
      ..fix(240, acc: 40)
      ..coarse(300, 500)
      ..regime(420, 'active');
    final Harness h = Harness(clock: () => j.at(500));
    h.tracker.log = j.toString();
    await openFieldTest(tester, h);
    await tester.ensureVisible(find.byKey(const Key('field-test-share')));
    await tester.tap(find.byKey(const Key('field-test-share')));
    await tester.pumpAndSettle();
    final String shared = h.tracker.shared.single;
    expect(
      shared,
      matches(
        RegExp(
          r'regimes: \d\d:\d\d:\d\d active, \d\d:\d\d:\d\d paused, \d\d:\d\d:\d\d active',
        ),
      ),
    );
    expect(shared, contains('paused fixes: 2, median 500 m, over 100 m: 1'));
    await leave(tester);
  });

  testWidgets('a share sheet that cannot open says so', (
    WidgetTester tester,
  ) async {
    final Journal j = Journal()
      ..start()
      ..fix(5);
    final Harness h = Harness(clock: () => j.at(20));
    h.tracker
      ..log = j.toString()
      ..canOpen = false;
    await openFieldTest(tester, h);
    await tester.ensureVisible(find.byKey(const Key('field-test-share')));
    await tester.tap(find.byKey(const Key('field-test-share')));
    await tester.pumpAndSettle();
    expect(find.text("Ulashib bo'lmadi."), findsOneWidget);
    await leave(tester);
  });

  testWidgets('the battery button opens the system page, not a permission', (
    WidgetTester tester,
  ) async {
    final Harness h = Harness();
    await openFieldTest(tester, h);
    await tester.ensureVisible(find.byKey(const Key('field-test-battery')));
    await tester.tap(find.byKey(const Key('field-test-battery')));
    expect(h.tracker.batterySettingsOpened, 1);
    await leave(tester);
  });

  testWidgets(
    'a failed walk stays a failed walk when another test is chosen afterwards',
    (WidgetTester tester) async {
      final Journal j = Journal()
        ..start(scenario: FieldScenario.walk60)
        ..fixes(5, 2100)
        ..requests(30, 2100)
        ..memory(0, 60)
        ..battery(0, 80)
        ..battery(2100, 79)
        ..stop(2100);
      final Harness h = Harness(clock: () => j.at(2200));
      h.tracker.log = j.toString();
      SharedPreferences.setMockInitialValues(<String, Object>{
        'courier.field_test.scenario': 'swiped30',
      });
      await openFieldTest(tester, h);
      expect(find.text("O'tmadi"), findsOneWidget);
      expect(find.text("O'tdi"), findsNothing);
      expect(
        tester.widget<Text>(find.byKey(const Key('field-test-measured'))).data,
        contains("60 daqiqa yurish, ekran o'chiq"),
      );
      await leave(tester);
    },
  );

  testWidgets('the steps of the chosen test are a numbered list', (
    WidgetTester tester,
  ) async {
    final Harness h = Harness();
    await openFieldTest(tester, h);
    final Finder steps = find.byKey(const Key('field-test-steps'));
    for (final String number in <String>['1.', '2.', '3.', '4.', '5.', '6.']) {
      expect(
        find.descendant(of: steps, matching: find.text(number)),
        findsOneWidget,
      );
    }
    expect(
      find.descendant(
        of: steps,
        matching: find.textContaining("60 daqiqa ko'chada yuring"),
      ),
      findsOneWidget,
    );
    // "run" is an attempt, not jogging
    expect(find.textContaining('Yugurish'), findsNothing);
    expect(find.textContaining('yugurish'), findsNothing);
    expect(find.text('1-urinish: zavod sozlamalari'), findsOneWidget);
    await leave(tester);
  });

  testWidgets('only "approximate" location is said in words, with the way to '
      'the settings', (WidgetTester tester) async {
    final Harness h = Harness();
    h.tracker.startResult = TrackerStartResult.permissionCoarse;
    await openFieldTest(tester, h);
    await tester.tap(find.byKey(const Key('field-test-start')));
    await tester.pumpAndSettle();
    expect(find.textContaining('“Aniq joylashuv”ni yoqing'), findsOneWidget);
    await tester.tap(find.text('Ilova sozlamalari'));
    expect(h.permissions.settingsOpened, 1);
    expect(find.byKey(const Key('field-test-start')), findsOneWidget);
    await leave(tester);
  });

  test('a build without an https address starts nothing and says so', () async {
    for (final String url in <String>[
      'http://localhost/api/v1/health',
      'health.test.invalid',
      '',
    ]) {
      final FakeLocationTracker tracker = FakeLocationTracker();
      final Harness h = Harness(tracker: tracker, fieldTestUrl: url);
      final FieldTestController controller = FieldTestController(h.services);
      await controller.open();
      await controller.start();
      expect(controller.problem, FieldTestProblem.config, reason: url);
      expect(tracker.starts, isEmpty, reason: url);
      expect(tracker.clears, 0, reason: 'the last result is kept');
      controller.dispose();
    }
    expect(
      AppConfig.fieldTestUrlAllowed('https://api.test/api/v1/health'),
      isTrue,
    );
    expect(
      AppConfig.fieldTestUrlAllowed('http://api.test/api/v1/health'),
      isFalse,
    );
  });

  test('the build is named by version, label and commit', () {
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

  test('"only this time" ended with the app: the screen says why and offers '
      'Start again', () async {
    final Harness h = Harness();
    final FieldTestController controller = FieldTestController(h.services);
    await controller.open();
    await controller.start();
    expect(controller.running, isTrue);
    // the app was killed; the permission went with it, so the service cannot come back by itself
    h.tracker
      ..running = false
      ..permission = false;
    await controller.refresh();
    expect(controller.running, isFalse);
    expect(controller.problem, FieldTestProblem.permission);

    // killed with the permission still there: it returns when the app is opened, Stop stays
    h.tracker.permission = true;
    await controller.start();
    h.tracker.running = false;
    await controller.refresh();
    expect(controller.running, isTrue);
    controller.dispose();
  });

  test('the chosen scenario and run survive the app being killed', () async {
    final Harness h = Harness();
    final FieldTestController first = FieldTestController(h.services);
    await first.open();
    await first.choose(scenario: FieldScenario.reopen, run: 2);
    first.dispose();

    final FieldTestController second = FieldTestController(h.services);
    await second.open();
    expect(second.scenario, FieldScenario.reopen);
    expect(second.run, 2);
    second.dispose();
  });

  test('a running test cannot be re-labelled, and stop ends it', () async {
    final Harness h = Harness();
    final FieldTestController controller = FieldTestController(h.services);
    await controller.open();
    await controller.start();
    expect(controller.running, isTrue);
    await controller.choose(scenario: FieldScenario.still90);
    expect(controller.scenario, FieldScenario.walk60);
    await controller.start();
    expect(h.tracker.starts, hasLength(1));
    await controller.stop();
    expect(controller.running, isFalse);
    expect(
      h.tracker.stops,
      2,
    ); // one before the run (a clean start), one to end it
    controller.dispose();
  });

  testWidgets('the page is worded in Russian and English too', (
    WidgetTester tester,
  ) async {
    for (final (AppLanguage language, String title) in <(AppLanguage, String)>[
      (AppLanguage.ru, 'Полевой тест'),
      (AppLanguage.en, 'Field test'),
    ]) {
      final Harness h = Harness(language: language);
      await openFieldTest(tester, h);
      expect(find.text(title), findsOneWidget);
      await leave(tester);
    }
  });
}
