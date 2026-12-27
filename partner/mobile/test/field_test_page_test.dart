import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_partner/src/features/field_test/field_test_controller.dart';
import 'package:rizqim_partner/src/features/field_test/field_test_page.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/platform/alert_platform.dart';
import 'package:rizqim_partner/src/platform/fake_alert_platform.dart';
import 'package:rizqim_partner/src/registry.dart';
import 'package:rizqim_partner/src/services.dart';
import 'package:rizqim_partner/src/theme.dart';

import 'support/harness.dart';

Future<void> pump(
  WidgetTester tester,
  Harness h, {
  AppLanguage language = AppLanguage.uz,
}) async {
  // Tall enough for the whole list to be built: the tests read rows that a phone would have to scroll to
  tester.view.physicalSize = const Size(1080, 15000);
  tester.view.devicePixelRatio = 3;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    MaterialApp(
      theme: partnerLightTheme(),
      home: PartnerScope(
        services: h.services,
        child: L10nScope(
          l10n: AppL10n(language, mergedTexts()),
          child: const FieldTestPage(),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> tapKey(WidgetTester tester, String key) async {
  final Finder finder = find.byKey(Key(key));
  await tester.scrollUntilVisible(
    finder,
    200,
    scrollable: find.byType(Scrollable).first,
  );
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

String stat(WidgetTester tester, String name) => tester
    .widget<Text>(find.byKey(Key('field-stat-$name'), skipOffstage: false))
    .data!;

void main() {
  testWidgets(
    'the three switches and the full-token button exist only in a field-test build',
    (WidgetTester tester) async {
      const List<String> fieldTestOnly = <String>[
        'field-path',
        'field-variant',
        'field-dnd-check',
        'field-token-share',
      ];
      await pump(tester, Harness(push: FakePush()));
      for (final String key in fieldTestOnly) {
        expect(
          find.byKey(Key(key), skipOffstage: false),
          findsOneWidget,
          reason: key,
        );
      }
      // a normal build: the same screen without them; the phone's state and the counters stay
      await tester.pumpWidget(const SizedBox.shrink());
      await pump(tester, Harness(push: FakePush(), fieldTest: false));
      for (final String key in fieldTestOnly) {
        expect(
          find.byKey(Key(key), skipOffstage: false),
          findsNothing,
          reason: key,
        );
      }
      expect(
        find.byKey(const Key('field-token'), skipOffstage: false),
        findsOneWidget,
      );
      expect(
        find.byKey(const Key('field-channel'), skipOffstage: false),
        findsOneWidget,
      );
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('with no server the screen says so, and push off is said too', (
    WidgetTester tester,
  ) async {
    final Harness h = Harness();
    await pump(tester, h);
    expect(find.byKey(const Key('field-server-fake')), findsOneWidget);
    expect(find.byKey(const Key('field-server-real')), findsNothing);
    expect(find.textContaining("Push o'chiq"), findsOneWidget);
    expect(find.byKey(const Key('field-token')), findsNothing);
    expect(
      find.textContaining('0.1.0+1 · field-test · 1a2b3c4'),
      findsOneWidget,
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'sign-in on the screen: code, then the device uuid the server command needs',
    (WidgetTester tester) async {
      final Harness h = Harness(push: FakePush());
      await pump(tester, h);
      expect(find.textContaining('fcm-toke…ghij'), findsOneWidget);
      expect(find.textContaining('serverga yuborilmagan'), findsOneWidget);
      expect(find.byKey(const Key('field-code')), findsNothing);
      await tester.enterText(
        find.byKey(const Key('field-phone')),
        '+998901112233',
      );
      await tapKey(tester, 'field-send-code');
      await tester.enterText(find.byKey(const Key('field-code')), '99999');
      await tapKey(tester, 'field-verify');
      expect(find.byKey(const Key('field-error')), findsOneWidget);
      await tester.enterText(
        find.byKey(const Key('field-code')),
        h.server.code,
      );
      await tapKey(tester, 'field-verify');
      expect(find.byKey(const Key('field-error')), findsNothing);
      expect(
        find.textContaining(DemoPartnerServer.fakeDeviceUuid),
        findsOneWidget,
      );
      expect(find.textContaining('serverga yuborilgan'), findsOneWidget);
      expect(find.byKey(const Key('field-phone')), findsNothing);
      // the phone number is not on the screen any more
      expect(find.textContaining('901112233'), findsNothing);
      await tapKey(tester, 'field-sign-out');
      expect(find.byKey(const Key('field-phone')), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'the counters show the journal, and a problem is not shown as fine',
    (WidgetTester tester) async {
      final Harness h = Harness();
      h.alerts.journal =
          receiptLine() +
          receiptLine(seq: 3, priority: 'normal') +
          receiptLine(id: '42', outcome: 'silent_dnd', dnd: 1, flutter: 1) +
          receiptLine(id: '43', shown: 0, outcome: 'blocked') +
          receiptLine(id: '900', source: 'local');
      await pump(tester, h);
      expect(stat(tester, 'rings'), '4');
      // the blocked one was posted and is not a ring
      expect(stat(tester, 'rang'), '2');
      expect(stat(tester, 'silent'), '1 / 0');
      expect(stat(tester, 'not-shown'), '1');
      expect(stat(tester, 'priority'), '3 / 1 / 1');
      expect(stat(tester, 'missing'), '1');
      expect(stat(tester, 'engine'), '3 / 1');
      expect(stat(tester, 'local'), '1');
      final BuildContext context = tester.element(find.byType(FieldTestPage));
      final Color error = Theme.of(context).colorScheme.error;
      Color? colorOf(String name) => tester
          .widget<Text>(
            find.byKey(Key('field-stat-$name'), skipOffstage: false),
          )
          .style
          ?.color;
      expect(colorOf('not-shown'), error);
      expect(colorOf('missing'), error);
      expect(colorOf('priority'), error);
      expect(colorOf('rang'), isNot(error));
    },
  );

  testWidgets(
    'a phone that cannot ring is shown in red, with the way to fix it',
    (WidgetTester tester) async {
      final Harness h = Harness(
        alerts: FakeAlertPlatform(
          status: const AlertStatus(
            known: true,
            interruptionFilter: 2,
            dnd: true,
            alarm: AlertChannelState(exists: true, importance: 2, sound: true),
            manufacturer: 'Tecno',
            model: 'KI5q',
            release: '13',
          ),
        ),
      );
      await pump(tester, h);
      expect(find.textContaining("Bildirishnomalar o'chiq"), findsOneWidget);
      expect(find.textContaining("ovoz chiqmaydi"), findsOneWidget);
      expect(find.textContaining('Budilnik ovozi nolda'), findsOneWidget);
      expect(find.textContaining('yoqiq (filtr 2)'), findsOneWidget);
      await tapKey(tester, 'field-allow');
      expect(h.alerts.calls, contains('requestNotifications'));
      await tapKey(tester, 'field-channel-settings');
      expect(h.alerts.calls, contains('openNotificationSettings:alarm'));
      await tapKey(tester, 'field-battery-settings');
      expect(h.alerts.calls, contains('openBatterySettings'));
    },
  );

  testWidgets(
    'a platform that does not answer is said, not shown as a healthy phone',
    (WidgetTester tester) async {
      final Harness h = Harness(alerts: FakeAlertPlatform());
      await pump(tester, h);
      expect(find.byKey(const Key('field-state-unknown')), findsOneWidget);
      expect(find.byKey(const Key('field-notifications')), findsNothing);
    },
  );

  testWidgets(
    'mode switches, the local ring and stop, and share work from the screen',
    (WidgetTester tester) async {
      final Harness h = Harness();
      await pump(tester, h);
      await tester.tap(find.text('Oddiy bildirishnoma'));
      await tester.pumpAndSettle();
      expect(h.alerts.current.path, 'plain');
      await tester.tap(find.text('V2 (xizmat)'));
      await tester.pumpAndSettle();
      expect(h.alerts.current.v2, isTrue);
      await tapKey(tester, 'field-dnd-check');
      expect(h.alerts.current.dndCheck, isFalse);
      // stop is disabled until something rang
      expect(
        tester
            .widget<OutlinedButton>(
              find.byKey(const Key('field-local-stop'), skipOffstage: false),
            )
            .onPressed,
        isNull,
      );
      await tapKey(tester, 'field-local-ring');
      expect(h.alerts.simulated.single['title'], 'Sinov: yangi buyurtma');
      expect(find.byKey(const Key('field-notice')), findsOneWidget);
      await tapKey(tester, 'field-local-stop');
      expect(h.alerts.simulated.last['event'], 'stop');
      // signed out: nothing of the server is offered
      expect(
        find.byKey(const Key('field-server-test'), skipOffstage: false),
        findsNothing,
      );
      expect(
        find.byKey(const Key('field-send-receipts'), skipOffstage: false),
        findsNothing,
      );
      await tapKey(tester, 'field-share');
      expect(h.alerts.shared.single, contains('RIZQIM partner field test'));
      expect(
        h.alerts.shared.single,
        contains('path=plain v2=yes v2_mode=on dnd_check=no'),
      );
      h.alerts.shareWorks = false;
      await tapKey(tester, 'field-share');
      expect(find.text("Ulashib bo'lmadi"), findsOneWidget);
    },
  );

  testWidgets('a new run asks before it clears the journal', (
    WidgetTester tester,
  ) async {
    final Harness h = Harness();
    h.alerts.journal = receiptLine();
    await pump(tester, h);
    await tapKey(tester, 'field-new-run');
    await tester.tap(find.text('Bekor qilish'));
    await tester.pumpAndSettle();
    expect(h.alerts.journal, isNotEmpty);
    await tapKey(tester, 'field-new-run');
    await tester.tap(find.byKey(const Key('field-new-run-yes')));
    await tester.pumpAndSettle();
    expect(h.alerts.journal, '');
    expect(stat(tester, 'rings'), '0');
  });

  testWidgets(
    'every scenario has a text in every language, and the screen fits a narrow phone',
    (WidgetTester tester) async {
      for (final AppLanguage language in AppLanguage.values) {
        final AppL10n l10n = AppL10n(language, mergedTexts());
        for (final String name in fieldTestScenarios) {
          expect(l10n.has('fieldTest.scenario.$name'), isTrue, reason: name);
        }
      }
      final Harness h = Harness(push: FakePush());
      tester.view.physicalSize = const Size(720, 1280);
      tester.view.devicePixelRatio = 2.25;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(
        MaterialApp(
          theme: partnerLightTheme(),
          home: MediaQuery(
            data: const MediaQueryData(
              size: Size(320, 569),
              textScaler: TextScaler.linear(1.3),
            ),
            child: PartnerScope(
              services: h.services,
              child: L10nScope(
                l10n: AppL10n(AppLanguage.ru, mergedTexts()),
                child: const FieldTestPage(),
              ),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      await tester.drag(find.byType(Scrollable).first, const Offset(0, -3000));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    },
  );
}
