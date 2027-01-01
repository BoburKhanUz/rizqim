import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/feature.dart';
import 'package:rizqim_partner/src/registry.dart';
import 'package:rizqim_partner/src/services.dart';
import 'package:rizqim_partner/src/shell/route_gate.dart';
import 'package:rizqim_partner/src/shell/tabs.dart';

import 'support/shell_harness.dart';

void main() {
  NavigatorState navigator(WidgetTester tester) =>
      tester.state<NavigatorState>(find.byType(Navigator).first);

  group('a cashier', () {
    ShellWorld withCashier() {
      final ShellWorld w = ShellWorld();
      w.server
        ..addStaff(id: 40, name: 'Sardor', role: 'cashier', branchId: 12)
        ..addOrder();
      return w;
    }

    testWidgets(
      'is told whom the app is for; no alarm, no push token, not for a moment',
      (WidgetTester tester) async {
        final ShellWorld w = withCashier();
        await openApp(tester, w);
        await signInByHand(tester, w, staffId: 40);
        expect(w.session.stage, SessionStage.refused);
        expect(
          find.textContaining('biznes egasi va menejerlar uchun'),
          findsOneWidget,
        );
        expect(find.byKey(const Key('shell-settings')), findsNothing);
        expect(w.loudest, 0);
        expect(w.server.requestsTo('/staff/alerts'), isEmpty);
        // The server never had anything to ring
        expect(w.device(40).pushToken, isNull);
        for (final dynamic o in w.server.requests) {
          expect('${o.data}', isNot(contains(w.push!.value!)));
        }
        await closeApp(tester, w);
      },
    );

    testWidgets('becomes a manager: "check again" lets them in', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = withCashier();
      await openApp(tester, w);
      await signInByHand(tester, w, staffId: 40);
      w.server.staff[40]!.role = 'manager';
      await tapKey(tester, 'blocked-retry');
      await muteAll(tester);
      await leaveChecks(tester);
      expect(find.byKey(const Key('shell-settings')), findsOneWidget);
      expect(w.device(40).pushToken, w.push!.value);
      await closeApp(tester, w);
    });

    testWidgets(
      'who was a manager a moment ago: every screen closes, the push token goes',
      (WidgetTester tester) async {
        final ShellWorld w = ShellWorld();
        await openApp(tester, w, signedIn: 31);
        await tapKey(tester, 'shell-settings');
        await tapKey(tester, 'settings-alarm');
        w.server.staff[31]!.role = 'cashier';
        w.server.markChanged();
        // The first time the server does not hear it
        w.server.fault('/push-token', kind: FaultKind.noAnswer);
        await read(tester, w);
        expect(
          find.textContaining('biznes egasi va menejerlar uchun'),
          findsOneWidget,
        );
        expect(find.byKey(const Key('settings-alarm')), findsNothing);
        expect(w.device(31).pushToken, isNotNull);
        await read(tester, w);
        expect(w.device(31).pushToken, isNull);
        await closeApp(tester, w);
      },
    );

    testWidgets('can go to another number', (WidgetTester tester) async {
      final ShellWorld w = withCashier();
      await openApp(tester, w);
      await signInByHand(tester, w, staffId: 40);
      await tapKey(tester, 'blocked-sign-out');
      expect(find.byKey(const Key('login-phone')), findsOneWidget);
      expect(find.byKey(const Key('login-ended')), findsNothing);
      await closeApp(tester, w);
    });
  });

  testWidgets('the app is off in the store: said, and back when it is on', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    w.server.stores[7]!.appOn = false;
    await openApp(tester, w, signedIn: 31);
    expect(find.textContaining('yoqilmagan'), findsOneWidget);
    w.server.stores[7]!.appOn = true;
    await tapKey(tester, 'blocked-retry');
    expect(find.byKey(const Key('shell-settings')), findsOneWidget);
    await closeApp(tester, w);
  });

  group('the store did not come', () {
    testWidgets('no connection at the start: said, no new code is needed', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.fault('/bootstrap', times: -1);
      await openApp(tester, w, signedIn: 31);
      expect(find.text("Aloqa yo'q"), findsOneWidget);
      expect(find.textContaining('yangi kod kerak emas'), findsOneWidget);
      w.server.faults.clear();
      await tapKey(tester, 'blocked-retry');
      expect(find.byKey(const Key('shell-settings')), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('429: "check again" waits the time the server named', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.fault(
        '/bootstrap',
        kind: FaultKind.status,
        status: 429,
        headers: const <String, String>{'retry-after': '20'},
        times: -1,
      );
      await openApp(tester, w, signedIn: 31);
      expect(find.text('Kuting: 0:20'), findsOneWidget);
      w.server
        ..faults.clear()
        ..advance(const Duration(seconds: 20));
      await tester.pump(const Duration(seconds: 1));
      await tapKey(tester, 'blocked-retry');
      expect(find.byKey(const Key('shell-settings')), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('while it is under way a spinner says so', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      final Completer<void> gate = Completer<void>();
      await openApp(tester, w);
      w.server.fault('/bootstrap', kind: FaultKind.slow, gate: gate);
      await signInByHand(tester, w);
      expect(
        find.textContaining("Restoran ma'lumoti olinmoqda"),
        findsOneWidget,
      );
      gate.complete();
      await settle(tester);
      await leaveChecks(tester);
      expect(find.byKey(const Key('shell-settings')), findsOneWidget);
      await closeApp(tester, w);
    });
  });

  group('the shell', () {
    testWidgets('shows the orders section as its first page', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      expect(find.byKey(Key('tab-${PartnerServices.homeTab}')), findsOneWidget);
      expect(findRoute(shellTabs.first.route), isNotNull);
      expect(
        tester.widget<NavigationBar>(find.byType(NavigationBar)).selectedIndex,
        0,
      );
      await closeApp(tester, w);
    });

    testWidgets('a section is there only for who may use it', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      expect(find.byKey(const Key('nav-/stoplist')), findsOneWidget);
      w.server.staff[31]!.permissions = <String>{
        ...w.server.staff[31]!.permissions,
      }..remove('stoplist.manage');
      await read(tester, w);
      expect(find.byKey(const Key('nav-/stoplist')), findsNothing);
      expect(find.byKey(const Key('tab-/stoplist')), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('one section only: no bar with one button', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.staff[31]!.permissions = <String>{
        'orders.view',
        'orders.manage',
      };
      await openApp(tester, w, signedIn: 31);
      expect(find.byKey(Key('tab-${PartnerServices.homeTab}')), findsOneWidget);
      expect(find.byType(NavigationBar), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('no connection: said, what is known stays on the screen', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      expect(find.byKey(const Key('notice-offline')), findsNothing);
      w.server.offline = true;
      await read(tester, w);
      expect(find.byKey(const Key('notice-offline')), findsOneWidget);
      expect(find.textContaining('signal kelmaydi'), findsOneWidget);
      expect(find.text('Lifecycle Burger'), findsOneWidget);
      w.server.offline = false;
      await read(tester, w);
      expect(find.byKey(const Key('notice-offline')), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets(
      'a branch with no ready phone is named in red until there is one',
      (WidgetTester tester) async {
        final ShellWorld w = ShellWorld();
        w.server
          ..addBranch(id: 13, name: 'Yunusobod')
          ..addBranch(id: 14, name: 'Sergeli', status: 'temporarily_closed');
        await openApp(tester, w, signedIn: 30);
        final Finder notice = find.byKey(const Key('notice-no-phone'));
        expect(notice, findsOneWidget);
        expect(find.textContaining('Chilonzor, Yunusobod.'), findsOneWidget);
        expect(
          find.descendant(of: notice, matching: find.textContaining('Sergeli')),
          findsNothing,
        );
        await tapKey(tester, 'notice-no-phone-open');
        expect(find.byKey(const Key('notice-no-phone')), findsNothing);
        navigator(tester).pop();
        unawaited(w.data.alertSettings.confirmHeard());
        await read(tester, w);
        expect(notice, findsNothing);
        await closeApp(tester, w);
      },
    );

    testWidgets('the owner chooses a branch; the alarm stays of all of them', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..addBranch(id: 13, name: 'Yunusobod')
        ..addOrder()
        ..addOrder(branchId: 13);
      await openApp(tester, w, signedIn: 30);
      await muteAll(tester);
      expect(find.text('Hamma filiallar'), findsOneWidget);
      expect(w.data.orders.active, hasLength(2));
      await tapKey(tester, 'branch-picker');
      expect(find.textContaining('hamma filialdan keladi'), findsOneWidget);
      await tapKey(tester, 'branch-13');
      expect(w.session.branchId, 13);
      expect(find.text('Yunusobod'), findsWidgets);
      expect(w.data.orders.active, hasLength(1));
      expect(w.data.alarms.open, hasLength(2));
      await tapKey(tester, 'branch-picker');
      await tapKey(tester, 'branch-all');
      expect(w.session.branchId, isNull);
      await closeApp(tester, w);
    });

    testWidgets('a manager of one branch has nothing to choose', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.addBranch(id: 13, name: 'Yunusobod');
      await openApp(tester, w, signedIn: 31);
      expect(find.byKey(const Key('branch-picker')), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('in the background nothing is read; back in front, at once', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      setAppState(tester, toBackground);
      await settle(tester);
      w.server.requests.clear();
      w.push!.value = 'rotated-token-0123456789';
      setAppState(tester, toFront);
      await settle(tester);
      expect(w.server.requestsTo('/staff/alerts'), isNotEmpty);
      expect(w.server.requestsTo('/bootstrap'), isNotEmpty);
      expect(w.device(31).pushToken, 'rotated-token-0123456789');
      await closeApp(tester, w);
    });

    testWidgets('a kept session: the token is given again at every start', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      expect(w.server.requestsTo('/push-token'), hasLength(1));
      // Not a sign-in: what the phone remembers of alerts stays
      expect(w.alerts.calls, isNot(contains('forget')));
      expect(w.alerts.calls, contains('setServer:fake'));
      await closeApp(tester, w);
    });

    testWidgets('and when the store does not come, if this phone knows them', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.fault('/bootstrap', kind: FaultKind.status, times: -1);
      final PartnerData before = w.server.data(store: w.disk);
      w.server.faults.clear();
      unawaited(w.server.signIn(before));
      await tester.pump(const Duration(seconds: 1));
      w.server.fault('/bootstrap', kind: FaultKind.status, times: -1);
      await openApp(tester, w);
      expect(w.session.stage, SessionStage.starting);
      expect(w.device(31).pushToken, w.push!.value);
      await closeApp(tester, w);
      unawaited(before.dispose());
      await tester.pump();
    });
  });

  group('an outdated app', () {
    ShellWorld old() => ShellWorld()
      ..server.minBuild = 16
      ..server.updateUrl = 'https://rizqim.uz/hamkor';

    testWidgets(
      'keeps the alarm, the orders and accepting; the settings give way to "update"',
      (WidgetTester tester) async {
        final ShellWorld w = old();
        final FakeOrder order = w.server.addOrder();
        await openApp(tester, w, signedIn: 31);
        expect(w.session.update, UpdateNeed.required);
        expect(find.byKey(const Key('notice-update')), findsOneWidget);
        expect(
          find.byKey(Key('tab-${PartnerServices.homeTab}')),
          findsOneWidget,
        );
        expect(w.data.alarms.sounding.single.orderUuid, order.uuid);
        final AcceptRun run = w.data.orders.accept(order.uuid);
        AcceptOutcome? outcome;
        unawaited(run.result.then((AcceptResult r) => outcome = r.outcome));
        await settle(tester);
        expect(outcome, AcceptOutcome.done);

        await tapKey(tester, 'shell-settings');
        expect(find.byKey(const Key('settings-sign-out')), findsNothing);
        expect(find.textContaining("bu bo'lim yopildi"), findsOneWidget);
        await tapKey(tester, 'update-open');
        expect(w.opened.single.host, 'rizqim.uz');
        await tapKey(tester, 'update-back');
        expect(
          find.byKey(Key('tab-${PartnerServices.homeTab}')),
          findsOneWidget,
        );
        await closeApp(tester, w);
      },
    );

    testWidgets('can still sign out', (WidgetTester tester) async {
      final ShellWorld w = old();
      await openApp(tester, w, signedIn: 31);
      await tapKey(tester, 'shell-settings');
      await tapKey(tester, 'update-sign-out');
      await tapKey(tester, 'sign-out-yes');
      expect(find.byKey(const Key('login-phone')), findsOneWidget);
      await closeApp(tester, w);
    });

    test('which features stay open is a closed list of real ones', () {
      final Set<String> all = <String>{
        for (final PartnerFeature f in partnerFeatures) f.name,
      };
      expect(all.containsAll(keptWhenOutdated), isTrue);
      expect(
        keptWhenOutdated,
        containsAll(<String>['alert', 'orders', 'order_detail', 'cancel']),
      );
      // It still rings, so it must still be possible to say "not at work" and to choose where it rings: closed, the
      // only way to a quiet night was to sign out
      expect(keptWhenOutdated, contains('alert_settings'));
      for (final String closed in <String>[
        'settings',
        'stoplist',
        'hours',
        'today',
      ]) {
        expect(keptWhenOutdated, isNot(contains(closed)));
      }
      expect(featureOf('/order_detail/x'), 'order_detail');
    });
  });

  group('the session ends', () {
    testWidgets(
      'signing out by hand: asked, then nothing of the person is left',
      (WidgetTester tester) async {
        final ShellWorld w = ShellWorld();
        w.server.addOrder();
        await openApp(tester, w, signedIn: 31);
        await muteAll(tester);
        await tapKey(tester, 'shell-settings');
        await tapKey(tester, 'settings-sign-out');
        expect(find.textContaining('chalmay qoladi'), findsOneWidget);
        await tapKey(tester, 'sign-out-cancel');
        expect(w.session.stage, SessionStage.ready);
        await tapKey(tester, 'settings-sign-out');
        await tapKey(tester, 'sign-out-yes');
        expect(find.byKey(const Key('login-phone')), findsOneWidget);
        expect(find.byKey(const Key('login-ended')), findsNothing);
        expect(find.text('Lifecycle Burger'), findsNothing);
        expect(w.data.orders.active, isEmpty);
        expect(w.data.alarms.open, isEmpty);
        expect(w.data.client.auth.user, isNull);
        expect(w.device(31).pushToken, isNull);
        expect(w.alerts.calls.last, 'forget');
        // Opened again: signed out
        final ShellWorld again = w.again();
        await closeApp(tester, w);
        await openApp(tester, again);
        expect(find.byKey(const Key('login-phone')), findsOneWidget);
        await closeApp(tester, again);
      },
    );

    testWidgets('without a connection too, and the server is told later', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.server.offline = true;
      await read(tester, w);
      await tapKey(tester, 'shell-settings');
      await tapKey(tester, 'settings-sign-out');
      expect(find.textContaining("Hozir internet yo'q"), findsOneWidget);
      await tapKey(tester, 'sign-out-yes');
      expect(find.byKey(const Key('login-phone')), findsOneWidget);
      expect(w.device(31).pushToken, isNotNull);
      final ShellWorld again = w.again();
      await closeApp(tester, w);
      w.server.offline = false;
      await openApp(tester, again);
      expect(find.byKey(const Key('login-phone')), findsOneWidget);
      expect(w.device(31).pushToken, isNull);
      await closeApp(tester, again);
    });

    testWidgets(
      'by the server: every open screen closes, the sign-in says why',
      (WidgetTester tester) async {
        final ShellWorld w = ShellWorld();
        await openApp(tester, w, signedIn: 31);
        await tapKey(tester, 'shell-settings');
        await tapKey(tester, 'settings-sign-out'); // a question is open too
        w.server.revoke(31);
        await read(tester, w);
        expect(find.byType(AlertDialog), findsNothing);
        expect(find.byKey(const Key('settings-sign-out')), findsNothing);
        expect(find.byKey(const Key('login-ended')), findsOneWidget);
        await closeApp(tester, w);
      },
    );

    testWidgets(
      'under an open field test: it stays, and leads back to the sign-in',
      (WidgetTester tester) async {
        final ShellWorld w = ShellWorld();
        await openApp(tester, w, signedIn: 31);
        await tapKey(tester, 'shell-settings');
        await tapKey(tester, 'settings-field-test');
        expect(find.byKey(const Key('field-build')), findsOneWidget);
        w.server.revoke(31);
        await read(tester, w);
        expect(find.byKey(const Key('field-build')), findsOneWidget);
        navigator(tester).pop();
        await settle(tester);
        await settle(tester);
        expect(find.byKey(const Key('login-phone')), findsOneWidget);
        expect(find.byKey(const Key('settings-sign-out')), findsNothing);
        await closeApp(tester, w);
      },
    );
  });
}
