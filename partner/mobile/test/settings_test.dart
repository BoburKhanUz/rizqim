import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/features/onboarding/alarm_test_page.dart';
import 'package:rizqim_partner/src/features/onboarding/checks_page.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/shell/store_time.dart';

import 'support/shell_harness.dart';

/// Vali and Ali both hear the branch, each on a phone of their own.
ShellWorld _withListener() {
  final ShellWorld w = ShellWorld();
  w.server.devices['other'] = FakeDevice('other', 32, w.server.now)
    ..pushToken = 'push-of-nodira';
  return w;
}

Future<void> _openAlarm(WidgetTester tester, ShellWorld w, int who) async {
  await openApp(tester, w, signedIn: who);
  await tapKey(tester, 'shell-settings');
  await tapKey(tester, 'settings-alarm');
}

void main() {
  group('settings', () {
    testWidgets('who, which store; the language rewords the app at once', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      await tapKey(tester, 'shell-settings');
      expect(find.text('Ali'), findsOneWidget);
      expect(
        find.text('Menejer · Lifecycle Burger · Chilonzor'),
        findsOneWidget,
      );
      await tester.tap(find.text('Русский'));
      await settle(tester);
      expect(find.text('Настройки'), findsOneWidget);
      // Two pages with "signal" in their names: never the same one
      expect(find.text('Проверка сигнала'), findsOneWidget);
      expect(w.services.language.language, AppLanguage.ru);
      await closeApp(tester, w);
    });

    testWidgets('a new version is offered', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..latestBuild = 16
        ..updateUrl = 'https://rizqim.uz/hamkor';
      await openApp(tester, w, signedIn: 31);
      await tapKey(tester, 'shell-settings');
      await tapKey(tester, 'settings-version');
      expect(w.opened.single, Uri.parse('https://rizqim.uz/hamkor'));
      await closeApp(tester, w);
    });

    testWidgets('an address that is not https is never opened', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..latestBuild = 16
        ..updateUrl = 'http://rizqim.uz/hamkor';
      await openApp(tester, w, signedIn: 31);
      await tapKey(tester, 'shell-settings');
      await tapKey(tester, 'settings-version');
      expect(w.opened, isEmpty);
      expect(find.textContaining('sahifasi ochilmadi'), findsOneWidget);
      await closeApp(tester, w);
    });
  });

  testWidgets('the privacy policy opens in the browser', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w, signedIn: 31);
    await tapKey(tester, 'shell-settings');
    await tapKey(tester, 'settings-privacy');
    expect(w.opened, <Uri>[Uri.parse('https://rizqim.uz/maxfiylik')]);
    await closeApp(tester, w);
  });

  group('the check of the alarm', () {
    testWidgets('is there after a passed test, and starts another one', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.device(31).readyAt = w.server.now;
      w.server.markChanged();
      await read(tester, w);
      expect(w.session.bootstrap!.alertReady, isTrue);
      expect(find.byKey(const Key('notice-not-tested')), findsNothing);
      await tapKey(tester, 'shell-settings');
      await tapKey(tester, 'settings-checks');
      expect(find.byType(ChecksPage), findsOneWidget);
      await tester.tap(find.text('Qayta sinash'));
      await settle(tester);
      expect(find.byType(AlarmTestPage), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('is not offered to who gets no alarm', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.staff[31]!.permissions = <String>{'orders.view'};
      await openApp(tester, w, signedIn: 31);
      await tapKey(tester, 'shell-settings');
      expect(find.byKey(const Key('settings-alarm')), findsOneWidget);
      expect(find.byKey(const Key('settings-checks')), findsNothing);
      await closeApp(tester, w);
    });
  });

  group('my phones', () {
    testWidgets('another phone is signed out from here, after a question', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.devices['old'] = FakeDevice('old', 31, w.server.now)
        ..name = 'Eski telefon';
      await openApp(tester, w, signedIn: 31);
      await tapKey(tester, 'shell-settings');
      await tapKey(tester, 'settings-phones');
      expect(find.text('Shu telefon'), findsOneWidget);
      // Only the other one can be signed out here
      expect(find.text('Chiqarib yuborish'), findsOneWidget);
      await tapKey(tester, 'phone-remove-old');
      await tapKey(tester, 'phone-remove-cancel');
      expect(w.server.devices['old']!.revoked, isFalse);
      await tapKey(tester, 'phone-remove-old');
      w.server.offline = true;
      await tapKey(tester, 'phone-remove-yes');
      expect(find.text('Eski telefon'), findsOneWidget);
      expect(find.textContaining("Internet yo'q"), findsOneWidget);
      w.server.offline = false;
      await tester.pump(const Duration(seconds: 5));
      await settle(tester);
      await tapKey(tester, 'phone-remove-old');
      await tapKey(tester, 'phone-remove-yes');
      expect(w.server.devices['old']!.revoked, isTrue);
      expect(find.text('Eski telefon'), findsNothing);
      expect(find.byKey(const Key('phones-only-this')), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('a list that did not come: said, and read again', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      await tapKey(tester, 'shell-settings');
      w.server.offline = true;
      await tapKey(tester, 'settings-phones');
      expect(find.byKey(const Key('load-problem')), findsOneWidget);
      w.server.offline = false;
      await tapKey(tester, 'load-retry');
      expect(find.text('Redmi Note 11'), findsOneWidget);
      expect(find.byKey(const Key('load-problem')), findsNothing);
      await closeApp(tester, w);
    });
  });

  group('not at work', () {
    testWidgets('for two hours, and back', (WidgetTester tester) async {
      final ShellWorld w = _withListener();
      await _openAlarm(tester, w, 31);
      await tapKey(tester, 'away-2h');
      expect(
        w.server.staff[31]!.awayUntil,
        w.server.now.add(const Duration(hours: 2)),
      );
      // 08:00 UTC is 13:00 in the store
      expect(find.textContaining('15:00 gacha'), findsOneWidget);
      await goBack(tester);
      expect(find.textContaining('15:00 gacha'), findsOneWidget);
      await goBack(tester);
      // The shell says it too, with the way back
      await read(tester, w);
      await tapKey(tester, 'notice-away-back');
      expect(w.server.staff[31]!.awayUntil, isNull);
      expect(find.byKey(const Key('notice-away')), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('until the morning of the store, whatever the phone\'s zone', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _withListener();
      await _openAlarm(tester, w, 31);
      await tapKey(tester, 'away-morning');
      expect(
        w.server.staff[31]!.awayUntil,
        DateTime.utc(2027, 1, 16, 2), // 07:00
      );
      expect(find.textContaining('16.01, soat 07:00'), findsOneWidget);
      await tapKey(tester, 'away-back');
      expect(w.server.staff[31]!.awayUntil, isNull);
      expect(find.byKey(const Key('away-2h')), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('after midnight "the morning" is this one', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _withListener();
      w.server.advance(const Duration(hours: 13)); // 02:00 of the 16th there
      await _openAlarm(tester, w, 31);
      await tapKey(tester, 'away-morning');
      expect(w.server.staff[31]!.awayUntil, DateTime.utc(2027, 1, 16, 2));
      await closeApp(tester, w);
    });

    testWidgets('until a chosen day, a week at most', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _withListener();
      await _openAlarm(tester, w, 31);
      await tapKey(tester, 'away-day');
      final DatePickerDialog dialog = tester.widget<DatePickerDialog>(
        find.byType(DatePickerDialog),
      );
      expect(dialog.firstDate, DateTime(2027, 1, 16));
      expect(dialog.lastDate, DateTime(2027, 1, 22));
      await tester.tap(find.text('18'));
      await tester.pump();
      await tester.tap(find.text('OK'));
      await settle(tester);
      expect(w.server.staff[31]!.awayUntil, DateTime.utc(2027, 1, 18, 2));
      await closeApp(tester, w);
    });

    testWidgets(
      'the last one who hears a branch cannot: the branch is named, nothing changes',
      (WidgetTester tester) async {
        final ShellWorld w = ShellWorld();
        await _openAlarm(tester, w, 31);
        for (final String key in <String>['away-2h', 'away-morning']) {
          await tapKey(tester, key);
          expect(find.byKey(const Key('alarm-problem')), findsOneWidget);
          expect(find.textContaining('Chilonzor uchun'), findsOneWidget);
          expect(find.byKey(const Key('alarm-away')), findsNothing);
          expect(w.server.staff[31]!.awayUntil, isNull);
        }
        // Nor by switching the alarm off
        await tapKey(tester, 'alarm-branch-all');
        await tapKey(tester, 'alarm-mode-off');
        expect(find.textContaining('Chilonzor uchun'), findsOneWidget);
        expect(find.text('Odatdagidek'), findsOneWidget);
        expect(w.server.staff[31]!.modes, isEmpty);
        await closeApp(tester, w);
      },
    );
  });

  group('where it rings', () {
    testWidgets('by branch; a branch goes back to what all have', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _withListener();
      w.server.addBranch(id: 13, name: 'Yunusobod');
      w.server.devices['ali'] = FakeDevice('ali', 31, w.server.now)
        ..pushToken = 'push-of-ali';
      w.server.staff[31]!.branchId = null;
      await _openAlarm(tester, w, 30);
      await tapKey(tester, 'alarm-branch-all');
      await tapKey(tester, 'alarm-mode-escalation');
      await tapKey(tester, 'alarm-branch-13');
      await tapKey(tester, 'alarm-mode-off');
      expect(w.server.staff[30]!.modes, <int?, String>{
        null: 'escalation',
        13: 'off',
      });
      expect(find.text('Chalmaydi'), findsOneWidget);
      expect(find.text('Hech kim javob bermasa chaladi'), findsOneWidget);
      expect(find.text('«Hamma filiallar» dagidek'), findsOneWidget);
      await tapKey(tester, 'alarm-branch-13');
      await tapKey(tester, 'alarm-mode-default');
      expect(w.server.staff[30]!.modes, <int?, String>{null: 'escalation'});
      await closeApp(tester, w);
    });

    testWidgets('a branch the person left does not spoil the change', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _withListener();
      w.server.staff[31]!.modes[99] = 'off';
      await _openAlarm(tester, w, 31);
      await tapKey(tester, 'alarm-branch-all');
      await tapKey(tester, 'alarm-mode-escalation');
      expect(w.server.staff[31]!.modes, <int?, String>{null: 'escalation'});
      await closeApp(tester, w);
    });

    testWidgets('without a connection nothing changes, and it is said', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _withListener();
      await _openAlarm(tester, w, 31);
      w.server.offline = true;
      await tapKey(tester, 'away-2h');
      expect(find.byKey(const Key('alarm-problem')), findsOneWidget);
      expect(find.byKey(const Key('alarm-away')), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('an account without the right hears that it gets no alarm', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.staff[31]!.permissions = <String>{'orders.view'};
      await _openAlarm(tester, w, 31);
      expect(find.byKey(const Key('alarm-no-right')), findsOneWidget);
      expect(find.byKey(const Key('away-2h')), findsNothing);
      await closeApp(tester, w);
    });
  });

  testWidgets(
    'a session from before the SMS proof is linked with no store: told to sign in again',
    (WidgetTester tester) async {
      // The number has two stores, the server links neither (no proof of the code behind this session)
      final ShellWorld w = ShellWorld();
      await _openAlarm(tester, w, 31);
      expect(w.session.bootstrap!.linkedStores, isEmpty);
      expect(find.byKey(const Key('alarm-linked')), findsNothing);
      expect(find.textContaining('SMS kod bilan qayta kiring'), findsOneWidget);
      await tapKey(tester, 'alarm-switch-account');
      await tapKey(tester, 'sign-out-yes');
      expect(find.byKey(const Key('login-phone')), findsOneWidget);
      await closeApp(tester, w);
    },
  );

  testWidgets('away: nothing is linked then, and no new sign-in is asked for', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = _withListener();
    w.server.staff[31]!.awayUntil = w.server.now.add(const Duration(hours: 2));
    await _openAlarm(tester, w, 31);
    expect(find.byKey(const Key('alarm-relink')), findsNothing);
    expect(find.byKey(const Key('alarm-switch-account')), findsOneWidget);
    await tapKey(tester, 'away-back');
    expect(find.byKey(const Key('alarm-relink')), findsOneWidget);
    await closeApp(tester, w);
  });

  test('the store\'s clock, whatever the zone of the phone', () {
    final DateTime at = DateTime.utc(2027, 1, 15, 20, 5);
    expect(storeTime(at, 'Asia/Tashkent').day, 16);
    expect(storeTime(at, 'Asia/Samarkand').hour, 1);
    expect(
      storeMoment(2027, 1, 32, 7, 'Asia/Tashkent'),
      DateTime.utc(2027, 2, 1, 2),
    );
    expect(storeTime(at, 'Europe/Paris'), at.toLocal());
  });
}
