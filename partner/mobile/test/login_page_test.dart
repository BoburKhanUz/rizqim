import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/app_config.dart';
import 'package:rizqim_partner/src/features/login/phone_input.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/shell_harness.dart';

bool _enabled(WidgetTester tester, String key) =>
    tester.widget<ButtonStyleButton>(find.byKey(Key(key))).enabled;

/// Time goes by on the server and on the phone.
Future<void> _seconds(WidgetTester tester, ShellWorld w, int n) async {
  w.server.advance(Duration(seconds: n));
  await tester.pump(const Duration(seconds: 1));
}

void main() {
  testWidgets('phone, code: the shell; the phone gets the push token', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w);
    expect(find.byKey(const Key('login-phone')), findsOneWidget);
    await typeIn(tester, 'login-phone', '901000031');
    expect(find.text('90 100 00 31'), findsOneWidget);
    await tapKey(tester, 'login-send');
    expect(find.textContaining('+998 90 100 00 31'), findsOneWidget);
    // the last digit sends it
    await typeIn(tester, 'login-code', w.server.code);
    expect(w.session.stage, SessionStage.ready);
    await leaveChecks(tester);
    expect(find.byKey(const Key('shell-settings')), findsOneWidget);
    expect(find.text('Lifecycle Burger'), findsOneWidget);
    expect(w.device(31).pushToken, w.push!.value);
    expect(w.device(31).name, 'Redmi Note 11');
    expect(w.alerts.calls, contains('forget'));
    await closeApp(tester, w);
  });

  testWidgets('429: the button counts the seconds down and comes back', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w);
    w.server.fault(
      'send-code',
      kind: FaultKind.status,
      status: 429,
      headers: const <String, String>{'retry-after': '75'},
    );
    await typeIn(tester, 'login-phone', '901000031');
    await tapKey(tester, 'login-send');
    expect(find.text('Kuting: 1:15'), findsOneWidget);
    expect(find.byKey(const Key('login-problem')), findsOneWidget);
    expect(_enabled(tester, 'login-send'), isFalse);
    await _seconds(tester, w, 70);
    expect(find.text('Kuting: 0:05'), findsOneWidget);
    await _seconds(tester, w, 5);
    expect(_enabled(tester, 'login-send'), isTrue);
    await closeApp(tester, w);
  });

  testWidgets('429 on the code: that button waits', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w);
    await typeIn(tester, 'login-phone', '901000031');
    await tapKey(tester, 'login-send');
    w.server.fault(
      'verify',
      kind: FaultKind.status,
      status: 429,
      headers: const <String, String>{'retry-after': '30'},
    );
    await typeIn(tester, 'login-code', '222222');
    expect(find.text('Kuting: 0:30'), findsOneWidget);
    expect(_enabled(tester, 'login-verify'), isFalse);
    await _seconds(tester, w, 30);
    expect(_enabled(tester, 'login-verify'), isTrue);
    await closeApp(tester, w);
  });

  testWidgets(
    'a wrong code: said, the field is empty, a new one after a minute',
    (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w);
      await typeIn(tester, 'login-phone', '901000031');
      await tapKey(tester, 'login-send');
      await typeIn(tester, 'login-code', '222222');
      expect(find.byKey(const Key('login-problem')), findsOneWidget);
      expect(find.text('222222'), findsNothing);
      expect(_enabled(tester, 'login-resend'), isFalse);
      await _seconds(tester, w, 60);
      expect(_enabled(tester, 'login-resend'), isTrue);
      await closeApp(tester, w);
    },
  );

  testWidgets('not a staff account: the number and whom to ask', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld(language: AppLanguage.ru);
    await openApp(tester, w);
    await typeIn(tester, 'login-phone', '901112233');
    await tapKey(tester, 'login-send');
    await typeIn(tester, 'login-code', w.server.code);
    expect(find.textContaining('+998 90 111 22 33'), findsOneWidget);
    expect(find.textContaining('владельца'), findsOneWidget);
    expect(find.byKey(const Key('login-phone')), findsOneWidget);
    expect(w.session.stage, SessionStage.signedOut);
    await closeApp(tester, w);
  });

  testWidgets('no connection: said, the number stays', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w);
    w.server.offline = true;
    await typeIn(tester, 'login-phone', '901000031');
    await tapKey(tester, 'login-send');
    expect(find.textContaining("Internet yo'q"), findsOneWidget);
    expect(find.text('90 100 00 31'), findsOneWidget);
    expect(_enabled(tester, 'login-send'), isTrue);
    await closeApp(tester, w);
  });

  testWidgets('an incomplete number is not sent', (WidgetTester tester) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w);
    await typeIn(tester, 'login-phone', '90111');
    await tapKey(tester, 'login-send');
    expect(find.textContaining('9 ta raqam'), findsOneWidget);
    expect(w.server.requests, isEmpty);
    await closeApp(tester, w);
  });

  testWidgets('426: this version cannot sign in, with the way to a new one', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w);
    w.server.override = (dynamic o) =>
        const FakeResponse(426, <String, Object?>{
          'success': false,
          'message': 'eski',
          'data': <String, Object?>{
            'reason': 'app_outdated',
            'minimum': '2.0.0',
            'url': 'https://rizqim.uz/hamkor',
          },
        });
    await typeIn(tester, 'login-phone', '901000031');
    await tapKey(tester, 'login-send');
    await tapKey(tester, 'update-open');
    expect(w.opened.single, Uri.parse('https://rizqim.uz/hamkor'));
    // No browser: said
    w.linkOpens = false;
    await tapKey(tester, 'update-open');
    expect(find.textContaining('sahifasi ochilmadi'), findsOneWidget);
    await tester.pump(const Duration(seconds: 5)); // the message goes
    await settle(tester);
    await tapKey(tester, 'update-recheck');
    expect(find.byKey(const Key('login-phone')), findsOneWidget);
    await closeApp(tester, w);
  });

  group('two stores with one number', () {
    ShellWorld two({String role = 'manager'}) {
      final ShellWorld w = ShellWorld();
      w.server
        ..addStore(id: 9, name: 'Osh Markazi')
        ..addBranch(id: 21, storeId: 9, name: 'Yunusobod')
        ..addStaff(
          id: 51,
          name: 'Ali',
          role: role,
          storeId: 9,
          branchId: 21,
          phone: w.server.staff[31]!.phone,
        );
      return w;
    }

    testWidgets(
      'the store is chosen; the other one\'s alarm rings here too, and how to accept is said',
      (WidgetTester tester) async {
        final ShellWorld w = two();
        await openApp(tester, w);
        await signInByHand(tester, w);
        expect(find.text('Menejer · Chilonzor'), findsOneWidget);
        expect(find.text('Menejer · Yunusobod'), findsOneWidget);
        expect(find.byKey(const Key('login-account-both')), findsOneWidget);
        expect(
          find.textContaining("signali ham shu telefonda chaladi"),
          findsOneWidget,
        );
        expect(find.textContaining('hisobni almashtirasiz'), findsOneWidget);
        await tapKey(tester, 'login-account-51');
        expect(w.session.bootstrap!.storeId, 9);
        // Known at once, not five minutes later: the token was given after the sign-in
        expect(
          w.session.bootstrap!.linkedStores.single.name,
          'Lifecycle Burger',
        );
        await leaveChecks(tester);
        await tapKey(tester, 'shell-settings');
        await tapKey(tester, 'settings-alarm');
        expect(find.textContaining('Lifecycle Burger'), findsOneWidget);
        expect(find.textContaining('hisobni almashtiring'), findsOneWidget);
        await closeApp(tester, w);
      },
    );

    testWidgets('a till\'s account in the other store promises no alarm', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = two(role: 'cashier');
      await openApp(tester, w);
      await signInByHand(tester, w);
      expect(find.text('Kassir · Yunusobod'), findsOneWidget);
      expect(find.byKey(const Key('login-account-both')), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('a choice that came too late: a new code', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = two();
      await openApp(tester, w);
      await signInByHand(tester, w);
      w.server.advance(const Duration(minutes: 6));
      await tapKey(tester, 'login-account-31');
      expect(find.textContaining("Tanlash vaqti o'tib ketdi"), findsOneWidget);
      expect(find.byKey(const Key('login-phone')), findsOneWidget);
      await closeApp(tester, w);
    });
  });

  testWidgets('the system back button goes a step back, not out of the app', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w);
    await typeIn(tester, 'login-phone', '901000031');
    await tapKey(tester, 'login-send');
    expect(find.byKey(const Key('login-code')), findsOneWidget);
    await tester.binding.handlePopRoute();
    await settle(tester);
    expect(find.text('90 100 00 31'), findsOneWidget);
    // On again within the minute: the code that was sent is still good, none is asked for
    await tapKey(tester, 'login-send');
    expect(find.byKey(const Key('login-code')), findsOneWidget);
    expect(w.server.requestsTo('send-code'), hasLength(1));
    await closeApp(tester, w);
  });

  testWidgets('before the sign-in: what the person agrees to, in the browser', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w);
    expect(
      find.text('Kirish orqali maxfiylik siyosatiga rozilik bildirasiz.'),
      findsOneWidget,
    );
    await tapKey(tester, 'login-privacy');
    expect(w.opened, <Uri>[Uri.parse('https://rizqim.uz/maxfiylik')]);
    await tester.tap(find.text('Русский'));
    await settle(tester);
    await tapKey(tester, 'login-privacy');
    expect(w.opened.last, Uri.parse('https://rizqim.uz/maxfiylik?lang=ru'));
    w.linkOpens = false;
    await tapKey(tester, 'login-privacy');
    expect(find.textContaining('rizqim.uz/maxfiylik'), findsOneWidget);
    await closeApp(tester, w);
  });

  test('the privacy policy is a page of the configured site, https only', () {
    expect(
      AppConfig.privacyPageOf('https://staging.example.uz/').toString(),
      'https://staging.example.uz/maxfiylik',
    );
    expect(
      AppConfig.privacyPageOf('', russian: true).toString(),
      'https://rizqim.uz/maxfiylik?lang=ru',
    );
    for (final String bad in <String>['http://rizqim.uz', 'rizqim.uz']) {
      expect(AppConfig.privacyPageOf(bad), isNull, reason: bad);
    }
  });

  testWidgets('the field test opens without a sign-in', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w);
    await tapKey(tester, 'home-field-test');
    expect(find.byKey(const Key('field-build')), findsOneWidget);
    await closeApp(tester, w);
  });

  test('a number typed, pasted or filled in with the country code', () {
    expect(PhoneInput.format('+998 90 111-22-33'), '90 111 22 33');
    expect(PhoneInput.format('901112233'), '90 111 22 33');
    expect(PhoneInput.format('998901112'), '99 890 11 12');
    expect(PhoneInput.full('90 111 22 33'), '+998901112233');
  });
}
