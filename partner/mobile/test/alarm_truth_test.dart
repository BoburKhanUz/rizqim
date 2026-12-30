import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/shell_harness.dart';

/// What the app says of the person's own alarm is true: whether the server can ring this phone, what "not at work" and
/// the branches are set to, and that it does not know when it does not.
Finder _key(String name) => find.byKey(Key(name));

/// Somebody else hears the branch too: the server lets Ali switch off.
ShellWorld _withListener({AppLanguage language = AppLanguage.uz}) {
  final ShellWorld w = ShellWorld(language: language);
  w.server.devices['other'] = FakeDevice('other', 32, w.server.now)
    ..pushToken = 'push-of-nodira';
  return w;
}

Future<void> _openSettings(WidgetTester tester, ShellWorld w) async {
  await openApp(tester, w, signedIn: 31);
  await tapKey(tester, 'shell-settings');
}

Future<void> _heard(WidgetTester tester, ShellWorld w) async {
  unawaited(w.data.alertSettings.confirmHeard());
  await settle(tester);
}

/// The time the backoff counts with goes on, and a read of the timer comes.
Future<void> _later(WidgetTester tester, ShellWorld w, Duration by) async {
  w.server.advance(by);
  await read(tester, w);
}

void main() {
  group('the push token', () {
    testWidgets(
      'a failed upload at the sign-in is tried again while the app stays in front; until the server has it, it is said',
      (WidgetTester tester) async {
        final ShellWorld w = ShellWorld();
        await openApp(tester, w);
        w.server.fault('/push-token', kind: FaultKind.status, times: -1);
        await signInByHand(tester, w);
        await leaveChecks(tester);
        expect(w.device(31).pushToken, isNull);
        expect(_key('notice-no-token'), findsOneWidget);
        expect(find.textContaining("ilova yopiq bo'lsa"), findsOneWidget);
        w.server.faults.clear();
        await _later(tester, w, const Duration(minutes: 10));
        expect(w.device(31).pushToken, w.push!.value);
        expect(_key('notice-no-token'), findsNothing);
        await closeApp(tester, w);
      },
    );

    testWidgets('not with every read: the pauses grow', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.fault('/push-token', kind: FaultKind.status, times: -1);
      await openApp(tester, w, signedIn: 31);
      int tried() => w.server.requestsTo('/push-token').length;
      final int before = tried();
      for (int i = 0; i < 120; i++) {
        await _later(tester, w, const Duration(seconds: 15));
      }
      // Half an hour
      expect(tried() - before, inInclusiveRange(7, 16));
      await closeApp(tester, w);
    });

    testWidgets('a failed read is no reason to try', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.fault('/push-token', kind: FaultKind.status, times: -1);
      await openApp(tester, w, signedIn: 31);
      w.server.fault('/staff/alerts', kind: FaultKind.status, times: -1);
      final int before = w.server.requestsTo('/push-token').length;
      for (int i = 0; i < 5; i++) {
        await _later(tester, w, const Duration(minutes: 10));
      }
      expect(w.server.requestsTo('/push-token').length, before);
      await closeApp(tester, w);
    });

    testWidgets('a token that Firebase replaced and that did not get through', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      expect(_key('notice-no-token'), findsNothing);
      w.server.fault('/push-token', kind: FaultKind.noAnswer);
      w.push!
        ..value = 'rotated-token-0123456789'
        ..changes.add('rotated-token-0123456789');
      await settle(tester);
      expect(_key('notice-no-token'), findsOneWidget);
      await _later(tester, w, const Duration(minutes: 10));
      expect(w.device(31).pushToken, 'rotated-token-0123456789');
      expect(_key('notice-no-token'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('Firebase that gave none at the start is asked again', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.push!.value = null;
      await openApp(tester, w, signedIn: 31);
      expect(_key('notice-no-token'), findsOneWidget);
      w.push!.value = 'late-token-0123456789';
      await _later(tester, w, const Duration(minutes: 10));
      expect(w.device(31).pushToken, 'late-token-0123456789');
      expect(_key('notice-no-token'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('another sign-in over a live session begins afresh', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await _openSettings(tester, w);
      w.alerts.calls.clear();
      // The field test signs in with its own form; here Firebase had no token for it
      unawaited(w.server.signIn(w.data, staffId: 30));
      await settle(tester);
      expect(w.device(30).pushToken, w.push!.value);
      expect(w.services.tokens.sent, isTrue);
      // The screens and the remembered alerts were Ali's
      expect(_key('settings-profile'), findsNothing);
      expect(w.alerts.calls, contains('forget'));
      await closeApp(tester, w);
    });

    testWidgets('a store where the app is off keeps it: nobody rings such a '
        'store, and the alarm is there when the app comes back', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.server.stores[7]!.appOn = false;
      w.server.markChanged();
      await read(tester, w);
      await read(tester, w);
      expect(w.session.stage, SessionStage.refused);
      expect(w.device(31).pushToken, w.push!.value);
      expect(w.alerts.signedInHere, isTrue);
      await closeApp(tester, w);
    });
  });

  testWidgets('... until the person themselves may not hear it any more', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w, signedIn: 31);
    w.server.stores[7]!.appOn = false;
    w.server.markChanged();
    await read(tester, w);
    w.server.stores[7]!.appOn = true;
    w.server.staff[31]!.role = 'cashier';
    await tapKey(tester, 'blocked-retry');
    expect(w.session.refusal!.reason, PartnerRefusal.roleNotSupported);
    expect(w.device(31).pushToken, isNull);
    expect(w.alerts.signedInHere, isFalse);
    await closeApp(tester, w);
  });

  group('the green line of the settings', () {
    Future<void> show(WidgetTester tester, ShellWorld w) async {
      await openApp(tester, w, signedIn: 31);
      await _heard(tester, w);
      await tapKey(tester, 'shell-settings');
    }

    const String green = "Bu telefonda sinab ko'rilgan, signal chaladi";

    testWidgets('all is well', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      await show(tester, w);
      expect(find.text(green), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('no branch rings', (WidgetTester tester) async {
      final ShellWorld w = _withListener();
      w.server.staff[31]!.modes[null] = 'off';
      await show(tester, w);
      expect(find.text(green), findsNothing);
      expect(find.textContaining("o'chirib qo'ygansiz"), findsOneWidget);
      // Switched on again on the page of the alarm
      await tapKey(tester, 'settings-alarm');
      await tapKey(tester, 'alarm-branch-all');
      await tapKey(tester, 'alarm-mode-ring');
      await goBack(tester);
      expect(find.text(green), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('one of two branches is enough', (WidgetTester tester) async {
      final ShellWorld w = _withListener();
      w.server.addBranch(id: 13);
      w.server.staff[31]!
        ..branchId = null
        ..modes[null] = 'off'
        ..modes[13] = 'escalation';
      await show(tester, w);
      expect(find.text(green), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('no right to handle orders', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      w.server.staff[31]!.permissions = <String>{'orders.view'};
      await show(tester, w);
      expect(find.text(green), findsNothing);
      expect(find.textContaining("ruxsati yo'q"), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('the server has no token of this phone', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      await _heard(tester, w);
      w.server.fault('/push-token', kind: FaultKind.status, times: -1);
      w.push!
        ..value = 'rotated-token-0123456789'
        ..changes.add('rotated-token-0123456789');
      await settle(tester);
      await tapKey(tester, 'shell-settings');
      expect(w.session.bootstrap!.alertReady, isTrue);
      expect(find.text(green), findsNothing);
      expect(find.textContaining("Ilova yopiq bo'lsa"), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('where it rings could not be read: nothing is promised', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      await _heard(tester, w);
      w.server.fault('alert-subscriptions', times: -1);
      await tapKey(tester, 'shell-settings');
      expect(find.text(green), findsNothing);
      await closeApp(tester, w);
    });
  });

  group('a change whose answer was lost', () {
    testWidgets('"not at work": read again at once, the page shows what is', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _withListener();
      await _openSettings(tester, w);
      await tapKey(tester, 'settings-alarm');
      w.server.fault('/me/order-alert-away', kind: FaultKind.lostAnswer);
      await tapKey(tester, 'away-2h');
      expect(w.server.staff[31]!.awayUntil, isNotNull);
      expect(_key('alarm-away'), findsOneWidget);
      expect(_key('alarm-unsure'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('until it could be read nothing old is shown, nowhere', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _withListener();
      await _openSettings(tester, w);
      await tapKey(tester, 'settings-alarm');
      w.server
        ..fault('/me/order-alert-away', kind: FaultKind.lostAnswer)
        ..fault('/bootstrap', times: -1)
        ..fault('alert-subscriptions', times: -1);
      await tapKey(tester, 'away-2h');
      expect(_key('alarm-unsure'), findsOneWidget);
      expect(_key('away-2h'), findsNothing);
      expect(_key('alarm-branch-all'), findsNothing);
      await goBack(tester);
      expect(find.textContaining("noma'lum"), findsOneWidget);
      await goBack(tester);
      expect(_key('notice-unsure'), findsOneWidget);
      // The connection is back: nobody has to press anything
      w.server.faults.clear();
      await read(tester, w);
      expect(_key('notice-unsure'), findsNothing);
      expect(_key('notice-away'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('the open page reads by itself when the connection is back', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = _withListener();
      await _openSettings(tester, w);
      await tapKey(tester, 'settings-alarm');
      final Completer<void> gate = Completer<void>();
      w.server.fault(
        'alert-subscriptions',
        method: 'PUT',
        kind: FaultKind.lostAnswer,
        gate: gate,
      );
      await tapKey(tester, 'alarm-branch-all');
      await tapKey(tester, 'alarm-mode-off');
      // The list was read for the change; from now on nothing comes
      w.server
        ..fault('/bootstrap', times: -1)
        ..fault('alert-subscriptions', method: 'GET', times: -1);
      gate.complete();
      await settle(tester);
      expect(w.server.staff[31]!.modes, <int?, String>{null: 'off'});
      expect(_key('alarm-unsure'), findsOneWidget);
      expect(find.text('Odatdagidek'), findsNothing);
      w.server.faults.clear();
      await read(tester, w);
      expect(_key('alarm-unsure'), findsNothing);
      expect(find.text('Chalmaydi'), findsOneWidget);
      await closeApp(tester, w);
    });
  });

  for (final (AppLanguage language, String words) in <(AppLanguage, String)>[
    (AppLanguage.uz, "qabul qilishga tayyor telefon yo'q"),
    (AppLanguage.ru, 'Нет телефона, готового принять заказ'),
    (AppLanguage.en, 'No phone is ready to accept an order'),
  ]) {
    testWidgets('only a linked phone rings: not "nobody hears", but that no '
        'phone here can accept (${language.name})', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld(language: language);
      // Ali's other account (Osh Markazi, 51) is on a phone where the test was heard: it rings for this store too
      w.server.devices['linked'] = FakeDevice('linked', 51, w.server.now)
        ..pushToken = 'push-of-the-other-store'
        ..readyAt = w.server.now;
      await openApp(tester, w, signedIn: 31);
      expect(_key('notice-no-phone'), findsOneWidget);
      expect(find.textContaining(words), findsOneWidget);
      expect(find.textContaining('eshitmaydi'), findsNothing);
      expect(find.textContaining('не услышит'), findsNothing);
      expect(find.textContaining('hear a new order'), findsNothing);
      await closeApp(tester, w);
    });
  }

  testWidgets('a choice made on another phone meanwhile stays', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = _withListener();
    w.server.addBranch(id: 13, name: 'Yunusobod');
    w.server.staff[31]!.branchId = null;
    await _openSettings(tester, w);
    await tapKey(tester, 'settings-alarm');
    w.server.staff[31]!.modes[null] = 'escalation';
    await tapKey(tester, 'alarm-branch-13');
    await tapKey(tester, 'alarm-mode-ring');
    expect(w.server.staff[31]!.modes, <int?, String>{
      null: 'escalation',
      13: 'ring',
    });
    expect(find.text('Hech kim javob bermasa chaladi'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('an outdated app keeps the settings of the alarm, and leads to '
      'them', (WidgetTester tester) async {
    final ShellWorld w = _withListener();
    w.server.minBuild = 16;
    await _openSettings(tester, w);
    await tapKey(tester, 'update-alarm');
    await tapKey(tester, 'away-2h');
    expect(w.server.staff[31]!.awayUntil, isNotNull);
    await closeApp(tester, w);
  });

  group('what stands between the app and the server', () {
    testWidgets('a silent server: the alarm may not come', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.server.fault('/staff/alerts', kind: FaultKind.status, times: -1);
      await read(tester, w);
      expect(_key('notice-silent-server'), findsOneWidget);
      expect(find.textContaining('signal kelmasligi mumkin'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('a Wi-Fi sign-in page has its own words', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.server.fault('/v1/', kind: FaultKind.html, status: 200, times: -1);
      await read(tester, w);
      expect(_key('notice-wifi'), findsOneWidget);
      expect(find.textContaining('Wi-Fi'), findsOneWidget);
      expect(_key('notice-silent-server'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('... at the sign-in', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w);
      w.server.fault('/v1/', kind: FaultKind.html, status: 200, times: -1);
      await typeIn(tester, 'login-phone', '901112233');
      await tapKey(tester, 'login-send');
      expect(find.textContaining('Wi-Fi'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('... and before the store came', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      w.server.fault(
        '/bootstrap',
        kind: FaultKind.html,
        status: 200,
        times: -1,
      );
      await openApp(tester, w, signedIn: 31);
      expect(find.textContaining('Wi-Fi'), findsWidgets);
      expect(find.textContaining('Server javob bermadi'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('an answer that is no refusal of the person is said', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.server.fault(
        '/staff/alerts',
        kind: FaultKind.status,
        status: 422,
        times: -1,
      );
      await read(tester, w);
      expect(_key('notice-server-error'), findsOneWidget);
      expect(find.textContaining('signal kelmasligi mumkin'), findsOneWidget);
      expect(w.device(31).pushToken, w.push!.value);
      await closeApp(tester, w);
    });

    testWidgets('... and before the store came', (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      w.server.fault(
        '/bootstrap',
        kind: FaultKind.status,
        status: 404,
        times: -1,
      );
      await openApp(tester, w, signedIn: 31);
      expect(w.session.stage, SessionStage.starting);
      expect(find.textContaining('404'), findsOneWidget);
      await closeApp(tester, w);
    });
  });
}
