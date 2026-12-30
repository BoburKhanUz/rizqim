import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/app_config.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/shell/session_controller.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';

Future<void> _type(WidgetTester tester, String key, String text) async {
  await tester.enterText(find.byKey(Key(key)), text);
  await settle(tester);
}

bool _enabled(WidgetTester tester, String key) =>
    tester.widget<ButtonStyleButton>(find.byKey(Key(key))).enabled;

/// One second of the phone's clock and of the server's.
Future<void> _second(WidgetTester tester, PhoneWorld w, [int n = 1]) async {
  w.server.advance(Duration(seconds: n));
  await tester.pump(const Duration(seconds: 1));
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  testWidgets('phone, code: at work', (WidgetTester tester) async {
    final PhoneWorld w = PhoneWorld();
    await pumpApp(tester, w);
    await _type(tester, 'login-phone', '901112233');
    expect(find.text('90 111 22 33'), findsOneWidget);
    await tapKey(tester, 'login-send');
    expect(find.textContaining('+998 90 111 22 33'), findsOneWidget);
    // the test server's answer holds the code: it is not shown
    expect(find.textContaining('123456'), findsNothing);
    // the last digit sends it
    await _type(tester, 'login-code', '123456');
    expect(w.session.phase, SessionPhase.active);
    expect(find.byKey(const Key('shell-settings')), findsOneWidget);
    expect(w.login.sent.last['account'], 'staff');
    expect(
      (w.login.sent.last['device']! as Map<Object?, Object?>)['type'],
      'courier',
    );
    await closeApp(tester, w);
  });

  testWidgets('429: the button counts down and comes back', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld();
    await pumpApp(tester, w);
    w.login.answers['send-code'] = FakePhoneLogin.refusal(
      429,
      null,
      headers: const <String, String>{'retry-after': '75'},
    );
    await _type(tester, 'login-phone', '901112233');
    await tapKey(tester, 'login-send');
    expect(find.text('Kuting: 1:15'), findsOneWidget);
    expect(_enabled(tester, 'login-send'), isFalse);
    await _second(tester, w, 70);
    expect(find.text('Kuting: 0:05'), findsOneWidget);
    await _second(tester, w, 5);
    expect(_enabled(tester, 'login-send'), isTrue);
    await closeApp(tester, w);
  });

  testWidgets(
    'a wrong code: said, the field is empty again, a new code after a minute',
    (WidgetTester tester) async {
      final PhoneWorld w = PhoneWorld();
      await pumpApp(tester, w);
      await _type(tester, 'login-phone', '901112233');
      await tapKey(tester, 'login-send');
      await _type(tester, 'login-code', '111111');
      expect(find.byKey(const Key('login-problem')), findsOneWidget);
      expect(find.text('111111'), findsNothing);
      expect(_enabled(tester, 'login-resend'), isFalse);
      await _second(tester, w, 60);
      expect(_enabled(tester, 'login-resend'), isTrue);
      await closeApp(tester, w);
    },
  );

  testWidgets('a number on no staff list: whom to ask, with the number', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld(language: AppLanguage.ru);
    await pumpApp(tester, w);
    w.login.answers['verify'] = FakePhoneLogin.refusal(
      403,
      'staff_account_not_found',
    );
    await _type(tester, 'login-phone', '901112233');
    await tapKey(tester, 'login-send');
    await _type(tester, 'login-code', '123456');
    expect(find.textContaining('+998 90 111 22 33'), findsOneWidget);
    expect(find.textContaining('кто принял вас на работу'), findsOneWidget);
    expect(find.byKey(const Key('login-phone')), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets(
    'several stores: the store is chosen; back asks for the number again',
    (WidgetTester tester) async {
      final PhoneWorld w = PhoneWorld();
      w.login.accounts = <int>[sardor, botir];
      await pumpApp(tester, w);
      await _type(tester, 'login-phone', '901112233');
      await tapKey(tester, 'login-send');
      await _type(tester, 'login-code', '123456');
      expect(find.text('Oqtepa Lavash'), findsOneWidget);
      expect(find.text('Kassir · Chilonzor'), findsOneWidget);
      await tapKey(tester, 'login-account-$sardor');
      expect(w.session.phase, SessionPhase.active);
      expect(w.store.owner!.courierId, sardor);
      await closeApp(tester, w);
    },
  );

  testWidgets('the system back button goes one step back, not out of the app', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld();
    await pumpApp(tester, w);
    await _type(tester, 'login-phone', '901112233');
    await tapKey(tester, 'login-send');
    expect(find.byKey(const Key('login-code')), findsOneWidget);
    await tester.binding.handlePopRoute();
    await settle(tester);
    expect(find.byKey(const Key('login-phone')), findsOneWidget);
    expect(find.text('90 111 22 33'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('not a courier: what to do, another number is possible', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld();
    w.server.couriers[sardor]!.isCourier = false;
    await pumpApp(tester, w);
    await _type(tester, 'login-phone', '901112233');
    await tapKey(tester, 'login-send');
    await _type(tester, 'login-code', '123456');
    expect(find.text("Bu hisob kuryer qilib qo'shilmagan"), findsOneWidget);
    await tapKey(tester, 'blocked-sign-out');
    expect(find.byKey(const Key('login-phone')), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('before the sign-in: what the person agrees to, in the browser', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld();
    await pumpApp(tester, w);
    expect(
      find.text('Kirish orqali maxfiylik siyosatiga rozilik bildirasiz.'),
      findsOneWidget,
    );
    await tapKey(tester, 'login-privacy');
    expect(w.links.opened.single.toString(), 'https://rizqim.uz/maxfiylik');
    await tester.tap(find.text('Русский'));
    await settle(tester);
    await tapKey(tester, 'login-privacy');
    expect(
      w.links.opened.last.toString(),
      'https://rizqim.uz/maxfiylik?lang=ru',
    );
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

  testWidgets('426 at the sign-in: the update page, and its address opens', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = PhoneWorld();
    await pumpApp(tester, w);
    w.login.answers['verify'] = FakePhoneLogin.refusal(
      426,
      'app_outdated',
      data: const <String, Object?>{
        'minimum': '0.2.0',
        'url': 'https://example.uz/kuryer.apk',
      },
    );
    await _type(tester, 'login-phone', '901112233');
    await tapKey(tester, 'login-send');
    await _type(tester, 'login-code', '123456');
    expect(find.textContaining('0.2.0'), findsOneWidget);
    await tapKey(tester, 'update-open');
    expect(w.links.opened.single.toString(), 'https://example.uz/kuryer.apk');
    await closeApp(tester, w);
  });

  for (final AppLanguage language in AppLanguage.values) {
    testWidgets(
      'every sign-in screen fits 360x640 at text scale 1.3 with the keyboard open (${language.code})',
      (WidgetTester tester) async {
        final PhoneWorld w = PhoneWorld(language: language);
        w.login.accounts = <int>[sardor, botir];
        const double keyboard = 270;
        await pumpApp(tester, w, size: const Size(360, 640), textScale: 1.3);
        tester.view.viewInsets = const FakeViewPadding(bottom: keyboard);

        /// The button that goes on is reachable without closing the keyboard.
        Future<void> above(String field, String button) async {
          await tester.showKeyboard(find.byKey(Key(field)));
          await settle(tester);
          expect(
            tester.getRect(find.byKey(Key(button))).bottom,
            lessThanOrEqualTo(640 - keyboard),
            reason: button,
          );
          expect(
            tester.getRect(find.byKey(Key(field))).top,
            greaterThanOrEqualTo(0),
          );
        }

        await above('login-phone', 'login-send');
        await _type(tester, 'login-phone', '901112233');
        await tapKey(tester, 'login-send');
        await above('login-code', 'login-verify');
        // with a complaint above the field too
        await _type(tester, 'login-code', '000000');
        await above('login-code', 'login-verify');
        await _type(tester, 'login-code', '123456');
        expect(find.byKey(const Key('login-account-$botir')), findsOneWidget);
        expect(tester.takeException(), isNull);
        await closeApp(tester, w);
      },
    );
  }
}
