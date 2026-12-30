import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/platform/alert_platform.dart';

import 'support/harness.dart';
import 'support/shell_harness.dart';

/// The alarm of the open app: what the window shows, what is heard, and that every answer stops it. [heard] is what the
/// phone does by the rules of the Kotlin side (`FakeAlertPlatform`); those rules have their own tests there.
void main() {
  Finder key(String k) => find.byKey(Key(k));
  int heard(ShellWorld w) => w.alerts.sounds;
  String shownCode(WidgetTester tester) =>
      tester.widget<Text>(key('alarm-code')).data!;

  Future<(ShellWorld, FakeOrder)> withOrder(
    WidgetTester tester, {
    String paymentMethod = 'cash',
    int staff = 31,
  }) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w, signedIn: staff);
    expect(heard(w), 0);
    final FakeOrder o = w.server.addOrder(paymentMethod: paymentMethod);
    await read(tester, w);
    expect(key('alarm'), findsOneWidget);
    expect(heard(w), 1);
    return (w, o);
  }

  void silent(ShellWorld w) {
    expect(key('alarm'), findsNothing);
    expect(heard(w), 0);
  }

  group('an answer stops the sound at once', () {
    testWidgets('accept', (WidgetTester tester) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      expect(shownCode(tester), o.shortCode);
      // Quiet from the press on, not from the server's answer
      final Completer<void> gate = Completer<void>();
      w.server.fault('/status', kind: FaultKind.slow, gate: gate);
      await tapKey(tester, 'alarm-accept');
      expect(heard(w), 0);
      expect(key('alarm'), findsOneWidget);
      expect(find.text('Qabul qilinmoqda…'), findsOneWidget);
      expect(
        tester.widget<FilledButton>(key('alarm-accept')).onPressed,
        isNull,
      );
      gate.complete();
      await settle(tester);
      silent(w);
      expect(o.status, OrderStatus.accepted);
      expect(find.byType(SnackBar), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('an accept nobody answered for a minute sounds again', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      w.server.fault('/status', kind: FaultKind.noAnswer, times: -1);
      await tapKey(tester, 'alarm-accept');
      expect(heard(w), 0);
      await tester.pump(const Duration(seconds: 61));
      await settle(tester);
      expect(heard(w), 1);
      expect(key('alarm-note'), findsOneWidget);
      // ... and the next press gets through
      w.server.faults.clear();
      await tapKey(tester, 'alarm-accept');
      silent(w);
      expect(o.status, OrderStatus.accepted);
      await closeApp(tester, w);
    });

    testWidgets('"Ko\'rdim" of a paid order', (WidgetTester tester) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(
        tester,
        paymentMethod: 'click',
      );
      expect(key('alarm-accept'), findsNothing);
      await tapKey(tester, 'alarm-seen');
      silent(w);
      final FakeAlert a = w.server.alertOf(o.uuid)!;
      expect(a.state, AlertState.acked);
      expect(a.ackedBy, 31);
      await closeApp(tester, w);
    });

    testWidgets('"Ko\'rdim" that failed: it sounds on, and why is said', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, _) = await withOrder(tester, paymentMethod: 'click');
      w.server.fault('/ack', kind: FaultKind.noAnswer);
      await tapKey(tester, 'alarm-seen');
      expect(heard(w), 1);
      expect(key('alarm-note'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('another manager was first', (WidgetTester tester) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      w.server.acceptBy(o.uuid, 32);
      await read(tester, w);
      silent(w);
      await closeApp(tester, w);
    });

    testWidgets('pressed at the same moment as another manager: who it was', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      final Completer<void> gate = Completer<void>();
      w.server.fault('/status', kind: FaultKind.slow, gate: gate);
      await tapKey(tester, 'alarm-accept');
      w.server.acceptBy(o.uuid, 32);
      gate.complete();
      await settle(tester);
      expect(find.textContaining('Nodira'), findsWidgets);
      silent(w);
      await closeApp(tester, w);
    });

    testWidgets('the customer cancelled', (WidgetTester tester) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      w.server.move(o.uuid, OrderStatus.canceled);
      await read(tester, w);
      silent(w);
      await closeApp(tester, w);
    });

    testWidgets('its time ran out', (WidgetTester tester) async {
      final (ShellWorld w, _) = await withOrder(tester);
      w.server.advance(const Duration(minutes: 11));
      await read(tester, w);
      silent(w);
      await closeApp(tester, w);
    });

    testWidgets('its time ran out and the server cannot be asked', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, _) = await withOrder(tester);
      w.server.offline = true;
      w.server.advance(const Duration(minutes: 11));
      await read(tester, w);
      // The timer of the store, off in tests
      setAppState(tester, toBackground);
      setAppState(tester, toFront);
      await settle(tester);
      expect(key('alarm'), findsNothing);
      expect(w.alerts.inAppSounds, isFalse);
      await closeApp(tester, w);
    });

    testWidgets('a stop push is quicker than the list; the list decides', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      final String id = '${w.server.alertOf(o.uuid)!.id}';
      w.server.offline = true;
      w.alerts.pushStop(id);
      await settle(tester);
      silent(w);
      // It was a mistake: the list still has it
      w.server.offline = false;
      w.alerts.stopped.clear();
      await read(tester, w);
      expect(key('alarm'), findsOneWidget);
      expect(heard(w), 1);
      await closeApp(tester, w);
    });
  });

  testWidgets('mute: this alarm on this phone only', (
    WidgetTester tester,
  ) async {
    final (ShellWorld w, FakeOrder first) = await withOrder(tester);
    await tapKey(tester, 'alarm-mute');
    silent(w);
    final FakeAlert a = w.server.alertOf(first.uuid)!;
    expect(a.mutedOn, hasLength(1));
    expect(a.state, AlertState.ringing);
    // Quiet through reads, and the next order is heard
    await read(tester, w);
    silent(w);
    final FakeOrder second = w.server.addOrder();
    await read(tester, w);
    expect(heard(w), 1);
    expect(shownCode(tester), second.shortCode);
    expect(key('alarm-count'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('several: one sound, the oldest first, counted', (
    WidgetTester tester,
  ) async {
    final (ShellWorld w, FakeOrder first) = await withOrder(tester);
    w.server.advance(const Duration(seconds: 20));
    final FakeOrder second = w.server.addOrder(paymentMethod: 'click');
    w.server.advance(const Duration(seconds: 20));
    final FakeOrder third = w.server.addOrder();
    await read(tester, w);
    expect(heard(w), 1);
    expect(find.text('3 ta buyurtma kutmoqda'), findsOneWidget);
    expect(shownCode(tester), first.shortCode);
    await tapKey(tester, 'alarm-accept');
    expect(shownCode(tester), second.shortCode);
    expect(heard(w), 1);
    await tapKey(tester, 'alarm-seen');
    expect(shownCode(tester), third.shortCode);
    expect(heard(w), 1);
    await tapKey(tester, 'alarm-accept');
    silent(w);
    await closeApp(tester, w);
  });

  group('a press that was meant for something else', () {
    /// Until the window is there, and no longer.
    Future<void> appears(WidgetTester tester, ShellWorld w) async {
      unawaited(w.data.refresh());
      for (int i = 0; i < 100 && key('alarm').evaluate().isEmpty; i++) {
        await tester.pump(const Duration(milliseconds: 5));
      }
      expect(key('alarm'), findsOneWidget);
    }

    bool ready(WidgetTester tester, String k) =>
        tester.widget<ButtonStyleButton>(key(k)).onPressed != null;

    for (final String button in <String>[
      'alarm-accept',
      'alarm-reject',
      'alarm-open',
      'alarm-mute',
    ]) {
      testWidgets('$button does nothing in the moment the window appears', (
        WidgetTester tester,
      ) async {
        final ShellWorld w = ShellWorld();
        await openApp(tester, w, signedIn: 31);
        final FakeOrder o = w.server.addOrder();
        await appears(tester, w);
        expect(ready(tester, button), isFalse, reason: 'seen as not ready');
        await tester.tap(key(button), warnIfMissed: false);
        await tester.pump(const Duration(milliseconds: 400));
        await tester.tap(key(button), warnIfMissed: false);
        await tester.pump(const Duration(milliseconds: 100));
        expect(key('alarm'), findsOneWidget);
        expect(heard(w), 1);
        expect(o.status, OrderStatus.newOrder);
        // A moment later it is a button like any other
        await tester.pump(const Duration(milliseconds: 150));
        expect(ready(tester, button), isTrue);
        await tapKey(tester, button);
        expect(key('alarm'), findsNothing);
        await closeApp(tester, w);
      });
    }

    testWidgets('nor on the next alarm that takes the place of the first', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, FakeOrder first) = await withOrder(tester);
      w.server.advance(const Duration(seconds: 20));
      final FakeOrder second = w.server.addOrder();
      await read(tester, w);
      // Two quick presses: the second one is for the first order too
      await tester.tap(key('alarm-mute'));
      await tester.pump(const Duration(milliseconds: 60));
      expect(shownCode(tester), second.shortCode);
      await tester.tap(key('alarm-mute'), warnIfMissed: false);
      await tester.pump(const Duration(milliseconds: 60));
      await tester.tap(key('alarm-accept'), warnIfMissed: false);
      await settle(tester);
      expect(w.server.alertOf(first.uuid)!.mutedOn, hasLength(1));
      expect(w.server.alertOf(second.uuid)!.mutedOn, isEmpty);
      expect(second.status, OrderStatus.newOrder);
      expect(shownCode(tester), second.shortCode);
      expect(heard(w), 1);
      await tapKey(tester, 'alarm-accept');
      expect(second.status, OrderStatus.accepted);
      await closeApp(tester, w);
    });

    testWidgets('a slow phone: the time counts from the first picture', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.server.addOrder();
      await appears(tester, w);
      // Nothing was drawn for two seconds, then the press comes at once
      await tester.pump(const Duration(seconds: 2));
      await tester.pump(const Duration(milliseconds: 10));
      expect(ready(tester, 'alarm-mute'), isTrue);
      await closeApp(tester, w);
    });

    testWidgets('a new read of the same alarm takes no button away', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, _) = await withOrder(tester);
      await tester.pump(const Duration(milliseconds: 600));
      unawaited(w.data.refresh());
      for (int i = 0; i < 30; i++) {
        await tester.pump(const Duration(milliseconds: 20));
        expect(ready(tester, 'alarm-accept'), isTrue);
      }
      await closeApp(tester, w);
    });

    testWidgets('a screen reader hears of the button, and that it waits', (
      WidgetTester tester,
    ) async {
      final SemanticsHandle semantics = tester.ensureSemantics();
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.server.addOrder();
      await appears(tester, w);
      Matcher button({required bool enabled}) => isSemantics(
        label: 'Qabul qilish',
        isButton: true,
        hasEnabledState: true,
        isEnabled: enabled,
        hasTapAction: enabled,
      );
      expect(tester.getSemantics(key('alarm-accept')), button(enabled: false));
      await tester.pump(const Duration(milliseconds: 650));
      expect(tester.getSemantics(key('alarm-accept')), button(enabled: true));
      semantics.dispose();
      await closeApp(tester, w);
    });
  });

  group('who the alarm is for', () {
    /// Somebody else of the branch is on "ring", with a phone that was tested.
    ShellWorld withNodira() {
      final ShellWorld w = ShellWorld();
      w.server.devices['other'] = FakeDevice('other', 32, w.server.now)
        ..pushToken = 'push-of-nodira'
        ..readyAt = w.server.now;
      return w;
    }

    testWidgets('only when nobody answered: the order waits in the list, and '
        'when it is this person\'s turn the open app rings', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = withNodira();
      w.server.staff[31]!.modes[null] = 'escalation';
      await openApp(tester, w, signedIn: 31);
      final FakeOrder o = w.server.addOrder();
      await read(tester, w);
      silent(w);
      expect(w.data.alarms.open, hasLength(1));
      expect(w.alerts.quiet, <String>['${w.server.alertOf(o.uuid)!.id}']);
      expect(w.data.orders.newOrders, hasLength(1));
      w.server.advance(const Duration(seconds: 91));
      await read(tester, w);
      expect(heard(w), 1);
      expect(shownCode(tester), o.shortCode);
      await closeApp(tester, w);
    });

    testWidgets('its push rings this phone before the list could be read', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = withNodira();
      w.server.staff[31]!.modes[null] = 'escalation';
      await openApp(tester, w, signedIn: 31);
      final FakeOrder o = w.server.addOrder();
      await read(tester, w);
      silent(w);
      w.server.offline = true;
      w.alerts.push(
        RingingAlert(
          alertId: '${w.server.alertOf(o.uuid)!.id}',
          orderUuid: o.uuid,
          storeId: '7',
        ),
      );
      await settle(tester);
      expect(heard(w), 1);
      expect(shownCode(tester), o.shortCode);
      await closeApp(tester, w);
    });

    testWidgets('an older server does not say: it rings', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = withNodira();
      w.server
        ..tellsRing = false
        ..staff[31]!.modes[null] = 'escalation';
      await openApp(tester, w, signedIn: 31);
      w.server.addOrder();
      await read(tester, w);
      expect(heard(w), 1);
      expect(key('alarm'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('back at work while somebody else hears the branch: what was '
        'read off work is asked for again', (WidgetTester tester) async {
      final ShellWorld w = withNodira();
      w.server.staff[31]!.awayUntil = w.server.now.add(
        const Duration(minutes: 5),
      );
      await openApp(tester, w, signedIn: 31);
      w.server.addOrder();
      await read(tester, w);
      silent(w);
      w.server.advance(const Duration(minutes: 5));
      await tester.pump(const Duration(minutes: 5, seconds: 1));
      await settle(tester);
      expect(heard(w), 1);
      expect(key('alarm'), findsOneWidget);
      await closeApp(tester, w);
    });
  });

  testWidgets('the till has the first 15 seconds: no window, no sound', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w, signedIn: 31);
    w.server.addOrder(tillFirst: true);
    await read(tester, w);
    expect(w.data.alarms.open, hasLength(1));
    silent(w);
    w.server.advance(const Duration(seconds: 15));
    await read(tester, w);
    expect(heard(w), 1);
    expect(key('alarm'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('a phone clock hours ahead changes nothing', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    w.server.phoneAhead = const Duration(hours: 5);
    await openApp(tester, w, signedIn: 31);
    w.server
      ..addOrder(tillFirst: true)
      ..phoneAhead = const Duration(hours: 5);
    await read(tester, w);
    silent(w);
    w.server.advance(const Duration(seconds: 15));
    await read(tester, w);
    expect(heard(w), 1);
    expect(find.textContaining('Kutmoqda: 0'), findsNothing);
    expect(find.textContaining('soat'), findsNothing);
    await closeApp(tester, w);
  });

  group('the app and the screen', () {
    testWidgets('one sound in front, never none when the app leaves', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      expect(w.alerts.inAppSounds, isTrue);
      expect(w.alerts.notified, isEmpty);
      w.alerts.background();
      setAppState(tester, toBackground);
      await settle(tester);
      expect(heard(w), 1);
      expect(w.alerts.notified, <String>{'${w.server.alertOf(o.uuid)!.id}'});
      w.alerts.foreground();
      setAppState(tester, toFront);
      await settle(tester);
      expect(heard(w), 1);
      expect(w.alerts.inAppSounds, isTrue);
      // By the list again, which sounds until it is answered: a push alone ends after 45 s
      expect(w.alerts.listed, hasLength(1));
      expect(key('alarm'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('answered elsewhere while away: quiet when it comes back', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      w.alerts.background();
      setAppState(tester, toBackground);
      await settle(tester);
      w.server.acceptBy(o.uuid, 32);
      w.alerts.foreground();
      setAppState(tester, toFront);
      await settle(tester);
      silent(w);
      await closeApp(tester, w);
    });

    testWidgets('the window goes, the sound goes on as notifications', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, _) = await withOrder(tester);
      await closeApp(tester, w);
      expect(w.alerts.inAppRinger, isFalse);
      expect(w.alerts.notified, hasLength(1));
    });

    testWidgets(
      'no sound in Do Not Disturb and in a call: the window says so',
      (WidgetTester tester) async {
        final (ShellWorld w, _) = await withOrder(tester);
        w.alerts.change(healthyPhone.copyWith(dnd: true));
        await settle(tester);
        expect(heard(w), 0);
        // In the window itself: the shell under it says it too
        Finder inWindow(String text) => find.descendant(
          of: key('alarm'),
          matching: find.textContaining(text),
        );
        expect(inWindow('«Bezovta qilmang» yoqiq'), findsOneWidget);
        w.alerts.change(healthyPhone.copyWith(inCall: true));
        await settle(tester);
        expect(heard(w), 0);
        expect(inWindow('suhbat ketmoqda'), findsOneWidget);
        w.alerts.change(healthyPhone);
        await settle(tester);
        expect(heard(w), 1);
        expect(key('alarm-silent'), findsNothing);
        await closeApp(tester, w);
      },
    );

    testWidgets('the back button does not reach the page under the window', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      await tapKey(tester, 'shell-settings');
      w.server.addOrder();
      await read(tester, w);
      await tester.binding.handlePopRoute();
      await settle(tester);
      await tapKey(tester, 'alarm-mute');
      expect(key('settings-phones'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await settle(tester);
      expect(key('settings-phones'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('it opens above the problem page of a start that failed', (
      WidgetTester tester,
    ) async {
      final ShellWorld before = ShellWorld(live: FakePartnerLive());
      await openApp(tester, before, signedIn: 31);
      await closeApp(tester, before);
      final ShellWorld w = before.again();
      final FakeOrder o = w.server.addOrder();
      w.server.fault('/bootstrap', times: -1);
      await openApp(tester, w);
      expect(shownCode(tester), o.shortCode);
      expect(heard(w), 1);
      await tapKey(tester, 'alarm-accept');
      expect(o.status, OrderStatus.accepted);
      silent(w);
      await closeApp(tester, w);
    });
  });

  group('the order of the alarm', () {
    testWidgets('opened: the window becomes a bar, the sound goes on', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      await tapKey(tester, 'alarm-open');
      expect(key('alarm'), findsNothing);
      expect(key('alarm-bar'), findsOneWidget);
      expect(find.textContaining(o.shortCode), findsWidgets);
      expect(heard(w), 1);
      await tapKey(tester, 'alarm-bar-open');
      expect(key('alarm'), findsOneWidget);
      await tapKey(tester, 'alarm-open');
      await goBack(tester);
      expect(key('alarm'), findsOneWidget);
      expect(key('alarm-bar'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('another order comes meanwhile: its window opens', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, _) = await withOrder(tester);
      await tapKey(tester, 'alarm-open');
      w.server.advance(const Duration(seconds: 5));
      final FakeOrder second = w.server.addOrder();
      await read(tester, w);
      expect(shownCode(tester), second.shortCode);
      expect(heard(w), 1);
      await closeApp(tester, w);
    });

    testWidgets('reject opens the page of reasons and answers nothing yet', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      await tapKey(tester, 'alarm-reject');
      expect(key('alarm-bar'), findsOneWidget);
      expect(o.status, OrderStatus.newOrder);
      expect(heard(w), 1);
      await closeApp(tester, w);
    });

    testWidgets('who may not cancel sees no "reject"', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.staff[31]!.permissions = <String>{
        'orders.view',
        'orders.manage',
      };
      w.server.addOrder();
      await openApp(tester, w, signedIn: 31);
      expect(key('alarm-accept'), findsOneWidget);
      expect(key('alarm-reject'), findsNothing);
      await closeApp(tester, w);
    });
  });

  group('pushes', () {
    ShellWorld twoStores() {
      final ShellWorld w = ShellWorld();
      w.server
        ..addStore(id: 9, name: 'Osh Markazi')
        ..addBranch(id: 21, storeId: 9, name: 'Sergeli')
        ..addStaff(
          id: 51,
          name: 'Ali',
          storeId: 9,
          branchId: 21,
          phone: w.server.staff[31]!.phone,
        );
      return w;
    }

    testWidgets('another store: which, what to do, and no "accept"', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = twoStores();
      await openApp(tester, w, signedIn: 31);
      w.alerts.push(
        const RingingAlert(
          alertId: '9001',
          orderUuid: 'aaaa',
          storeId: '9',
          title: 'Yangi buyurtma',
        ),
      );
      await settle(tester);
      expect(heard(w), 1);
      expect(find.text("Boshqa restoranda buyurtma"), findsOneWidget);
      expect(
        tester.widget<Text>(key('alarm-what-to-do')).data,
        allOf(contains('almashtiring'), contains('Telegram')),
      );
      expect(key('alarm-accept'), findsNothing);
      expect(key('alarm-seen'), findsNothing);
      expect(key('alarm-open'), findsNothing);
      // This store's list says nothing about it
      await read(tester, w);
      expect(key('alarm'), findsOneWidget);
      await tapKey(tester, 'alarm-mute');
      silent(w);
      await closeApp(tester, w);
    });

    testWidgets('another store: "switch" asks, then signs out', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = twoStores();
      await openApp(tester, w, signedIn: 31);
      w.alerts.push(const RingingAlert(alertId: '9001', storeId: '9'));
      await settle(tester);
      await tapKey(tester, 'alarm-switch');
      expect(find.byType(AlertDialog), findsOneWidget);
      await tapKey(tester, 'sign-out-yes');
      expect(key('login-phone'), findsOneWidget);
      silent(w);
      await closeApp(tester, w);
    });

    testWidgets('off work here, an order at the other store: a window and a '
        'way to silence it', (WidgetTester tester) async {
      final ShellWorld w = twoStores();
      w.server.staff[31]!.awayUntil = w.server.now.add(
        const Duration(hours: 1),
      );
      await openApp(tester, w, signedIn: 31);
      w.server.addOrder();
      await read(tester, w);
      silent(w);
      w.alerts.push(
        const RingingAlert(
          alertId: '9001',
          orderUuid: 'aaaa',
          storeId: '9',
          title: 'Yangi buyurtma',
        ),
      );
      await settle(tester);
      expect(heard(w), 1);
      expect(find.text("Boshqa restoranda buyurtma"), findsOneWidget);
      // The own store's order is not counted: off work means off work
      expect(key('alarm-count'), findsNothing);
      await tapKey(tester, 'alarm-mute');
      silent(w);
      await closeApp(tester, w);
    });

    testWidgets('the list does not have it: the list wins', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.alerts.push(const RingingAlert(alertId: '9001', storeId: '7'));
      expect(heard(w), 1);
      await settle(tester);
      silent(w);
      expect(w.alerts.calls, contains('closed:9001:false'));
      await closeApp(tester, w);
    });

    testWidgets('the push brings the list, which has it', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      final FakeOrder o = w.server.addOrder();
      w.alerts.push(
        RingingAlert(
          alertId: '${w.server.alertOf(o.uuid)!.id}',
          orderUuid: o.uuid,
          storeId: '7',
        ),
      );
      await settle(tester);
      expect(shownCode(tester), o.shortCode);
      expect(key('alarm-count'), findsNothing);
      expect(heard(w), 1);
      await closeApp(tester, w);
    });

    testWidgets('no connection: the push stands by itself, for a minute', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.server.offline = true;
      w.alerts.push(
        const RingingAlert(alertId: '9001', orderUuid: 'x', storeId: '7'),
      );
      await settle(tester);
      expect(heard(w), 1);
      expect(find.text('Buyurtma signali keldi'), findsOneWidget);
      expect(key('alarm-accept'), findsNothing);
      await tester.pump(const Duration(seconds: 60));
      await settle(tester);
      expect(key('alarm'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('a tapped notification of an order nobody waits for opens it', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, FakeOrder o) = await withOrder(tester);
      final String id = '${w.server.alertOf(o.uuid)!.id}';
      w.server.acceptBy(o.uuid, 32);
      await read(tester, w);
      w.alerts
        ..opened = OpenedAlert(alertId: id, orderUuid: o.uuid, storeId: '7')
        ..tell(const AlertOpened());
      await settle(tester);
      expect(key('alarm'), findsNothing);
      expect(
        tester.state<NavigatorState>(find.byType(Navigator).first).canPop(),
        isTrue,
      );
      await closeApp(tester, w);
    });
  });

  group('nobody to ring for', () {
    testWidgets('off work: no window, no sound; back at work it rings', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.staff[31]!.awayUntil = w.server.now.add(
        const Duration(minutes: 5),
      );
      await openApp(tester, w, signedIn: 31);
      w.server.addOrder();
      await read(tester, w);
      silent(w);
      w.server.advance(const Duration(minutes: 5));
      await tester.pump(const Duration(minutes: 5, seconds: 1));
      await settle(tester);
      expect(heard(w), 1);
      expect(key('alarm'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets(
      'signed out by hand: the phone knows before the server is asked',
      (WidgetTester tester) async {
        final (ShellWorld w, _) = await withOrder(tester);
        await tapKey(tester, 'alarm-mute');
        expect(w.alerts.signedInHere, isTrue);
        w.server.requests.clear();
        final Completer<void> gate = Completer<void>();
        w.server.fault('logout', kind: FaultKind.slow, gate: gate);
        final List<int> asked = <int>[];
        final List<SessionStage> stages = <SessionStage>[];
        w.alerts.onSignedIn = (bool value) {
          if (value) return;
          asked.add(w.server.requestsTo('logout').length);
          stages.add(w.session.stage);
        };
        await tapKey(tester, 'shell-settings');
        await tapKey(tester, 'settings-sign-out');
        await tapKey(tester, 'sign-out-yes');
        expect(asked.first, 0);
        // Also before the phone itself lets go of the session
        expect(stages.first, SessionStage.ready);
        expect(w.alerts.signedInHere, isFalse);
        gate.complete();
        await settle(tester);
        expect(w.server.requestsTo('logout'), isNotEmpty);
        w.alerts.push(const RingingAlert(alertId: '9002', storeId: '7'));
        silent(w);
        await closeApp(tester, w);
      },
    );

    testWidgets('signed out with no connection: no push rings any more', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      await openApp(tester, w, signedIn: 31);
      w.server.offline = true;
      await read(tester, w);
      await tapKey(tester, 'shell-settings');
      await tapKey(tester, 'settings-sign-out');
      await tapKey(tester, 'sign-out-yes');
      expect(w.device(31).pushToken, isNotNull);
      w.alerts
        ..background()
        ..push(const RingingAlert(alertId: '9002', storeId: '7'));
      expect(heard(w), 0);
      // Somebody signs in again: it rings again
      w.alerts.foreground();
      w.server
        ..offline = false
        ..advance(const Duration(minutes: 1));
      await signInByHand(tester, w);
      // The sign-in waits for the sign-out that is still on its way (SignOuts.patience)
      await tester.pump(const Duration(seconds: 13));
      await settle(tester);
      expect(w.alerts.signedInHere, isTrue);
      await closeApp(tester, w);
    });

    testWidgets('signed out by the server, and a cashier: the same', (
      WidgetTester tester,
    ) async {
      final (ShellWorld w, _) = await withOrder(tester);
      w.server.revoke(31);
      await read(tester, w);
      silent(w);
      expect(w.alerts.signedInHere, isFalse);
      await closeApp(tester, w);

      final (ShellWorld x, _) = await withOrder(tester);
      x.server.staff[31]!.role = 'cashier';
      x.server.markChanged();
      await read(tester, x);
      silent(x);
      expect(x.alerts.signedInHere, isFalse);
      await closeApp(tester, x);
    });
  });

  group('the alarm cannot ring on this phone', () {
    for (final (String name, AlertStatus status, String word, String call)
        in <(String, AlertStatus, String, String)>[
          (
            'notifications refused',
            healthyPhone.copyWith(notificationsEnabled: false),
            'ruxsat berilmagan',
            'requestNotifications',
          ),
          (
            'the channel switched off',
            healthyPhone.copyWith(
              alarm: const AlertChannelState(
                exists: true,
                importance: 0,
                sound: true,
              ),
            ),
            "o'chirilgan",
            'openNotificationSettings:alarm',
          ),
          (
            'the channel without a sound',
            healthyPhone.copyWith(
              alarm: const AlertChannelState(exists: true, importance: 4),
            ),
            "o'chirilgan",
            'openNotificationSettings:alarm',
          ),
        ]) {
      testWidgets('$name: a page over the app, and the server knows', (
        WidgetTester tester,
      ) async {
        final ShellWorld w = ShellWorld();
        w.alerts.current = status;
        await openApp(tester, w, signedIn: 31);
        expect(key('alarm-blocked'), findsOneWidget);
        expect(find.textContaining(word), findsOneWidget);
        expect(w.device(31).blocked, isTrue);
        final Map<Object?, Object?> body =
            w.server.requestsTo('/receipts').last.data as Map<Object?, Object?>;
        expect(body['channel_enabled'], isFalse);
        // Put right in the system's settings: away with the page, and the server knows
        await tapKey(tester, 'alarm-blocked-fix');
        expect(w.alerts.calls, contains(call));
        w.alerts.change(healthyPhone);
        setAppState(tester, toBackground);
        setAppState(tester, toFront);
        await settle(tester);
        expect(key('alarm-blocked'), findsNothing);
        expect(w.device(31).blocked, isFalse);
        await closeApp(tester, w);
      });
    }

    testWidgets('refused for good: the system page opens', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.alerts
        ..current = healthyPhone.copyWith(notificationsEnabled: false)
        ..grantNotifications = false;
      await openApp(tester, w, signedIn: 31);
      await tapKey(tester, 'alarm-blocked-fix');
      expect(w.alerts.calls, contains('openNotificationSettings:app'));
      await closeApp(tester, w);
    });

    testWidgets('the person may go on; an order is above the page', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.alerts.current = healthyPhone.copyWith(notificationsEnabled: false);
      await openApp(tester, w, signedIn: 31);
      w.server.addOrder();
      await read(tester, w);
      expect(key('alarm'), findsOneWidget);
      await tapKey(tester, 'alarm-mute');
      expect(key('alarm-blocked'), findsOneWidget);
      await tapKey(tester, 'alarm-blocked-go-on');
      expect(key('alarm-blocked'), findsNothing);
      await read(tester, w);
      expect(key('alarm-blocked'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('signed out or off work nothing is asked', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.alerts.current = healthyPhone.copyWith(notificationsEnabled: false);
      w.server.staff[31]!.awayUntil = w.server.now.add(
        const Duration(hours: 1),
      );
      await openApp(tester, w);
      expect(key('alarm-blocked'), findsNothing);
      await closeApp(tester, w);
      final ShellWorld x = ShellWorld(server: w.server);
      x.alerts.current = w.alerts.current;
      await openApp(tester, x, signedIn: 31);
      expect(key('alarm-blocked'), findsNothing);
      await closeApp(tester, x);
    });
  });
}
