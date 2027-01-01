import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_core/rizqim_core.dart' show OrderStatus, nbsp;
import 'package:rizqim_partner/src/features/today/today_words.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/registry.dart';

import 'support/shell_harness.dart';

Finder _key(String k) => find.byKey(Key(k));

/// Every text under [key], in one string, with plain spaces.
String _textIn(WidgetTester tester, String key) => tester
    .widgetList<Text>(
      find.descendant(of: _key(key), matching: find.byType(Text)),
    )
    .map((Text t) => t.data ?? '')
    .join(' | ')
    .replaceAll(nbsp, ' ');

/// The whole page at once: what is below the screen is not built.
const Size _tall = Size(412, 2400);

Future<void> _toToday(WidgetTester tester) => tapKey(tester, 'nav-/today');

int _reads(ShellWorld w) => w.server.requestsTo('/partner/today').length;

void main() {
  group('words', () {
    AppL10n tr(AppLanguage l) => AppL10n(l, mergedTexts());

    test('money to the tiyin, exactly as the server sent it', () {
      String uz(String s) =>
          exactMoney(tr(AppLanguage.uz), s).replaceAll(nbsp, ' ');
      expect(uz('2975000.00'), "2 975 000 so'm");
      expect(uz('100000.01'), "100 000,01 so'm");
      expect(uz('0.00'), "0 so'm");
      // Beyond what a double holds
      expect(uz('99999999999999.99'), "99 999 999 999 999,99 so'm");
      expect(uz('n/a'), 'n/a');
      expect(
        exactMoney(tr(AppLanguage.ru), '100000.01').replaceAll(nbsp, ' '),
        '100 000,01 сум',
      );
      expect(exactMoney(tr(AppLanguage.en), '100000.01'), contains('.01'));
    });

    test('the time to answer', () {
      final AppL10n uz = tr(AppLanguage.uz);
      expect(answerTimeWord(uz, const Duration(seconds: 38)), '38 soniya');
      expect(answerTimeWord(uz, Duration.zero), '0 soniya');
      expect(answerTimeWord(uz, const Duration(minutes: 3)), '3 daqiqa');
      expect(
        answerTimeWord(uz, const Duration(seconds: 190)),
        '3 daqiqa 10 soniya',
      );
    });
  });

  testWidgets('the figures of the day, and from when they are', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    w.server
      ..addOrder(status: OrderStatus.delivered, total: '100000.01')
      ..addOrder(status: OrderStatus.delivered, total: '50000.00')
      ..addOrder(status: OrderStatus.canceled)
      ..addOrder(status: OrderStatus.rejected)
      ..addOrder(status: OrderStatus.refunded)
      ..addOrder(status: OrderStatus.preparing);
    await openApp(tester, w, signedIn: 31, size: _tall);
    // Not read before somebody looks
    expect(_reads(w), 0);
    await _toToday(tester);
    expect(_reads(w), 1);
    expect(_textIn(tester, 'today-revenue'), contains("150 000,01 so'm"));
    expect(_textIn(tester, 'today-average'), contains("75 000,01 so'm"));
    expect(_textIn(tester, 'today-status-delivered'), endsWith('2'));
    // The count is over deliveries and pickups alike
    expect(
      _textIn(tester, 'today-status-delivered'),
      contains('Yetkazildi / topshirildi'),
    );
    expect(_textIn(tester, 'today-status-preparing'), endsWith('1'));
    expect(_key('today-status-new'), findsNothing);
    expect(_textIn(tester, 'today-canceled'), endsWith('2'));
    expect(_textIn(tester, 'today-refunded'), endsWith('1'));
    expect(find.text('Buyurtmalar: 6'), findsOneWidget);
    expect(tester.widget<Text>(_key('today-computed')).data, contains('13:00'));
    expect(tester.widget<Text>(_key('today-scope')).data, '15.01 · Chilonzor');
    await closeApp(tester, w);
  });

  testWidgets('alarms: the time, answered, missed; nobody answered yet', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    final FakeOrder o = w.server.addOrder();
    w.server
      ..advance(const Duration(seconds: 38))
      ..acceptBy(o.uuid, 31);
    await openApp(tester, w, signedIn: 31, size: _tall);
    await _toToday(tester);
    expect(_textIn(tester, 'today-alarm-time'), contains('38 soniya'));
    expect(_textIn(tester, 'today-alarm-answered'), endsWith('1'));
    expect(_textIn(tester, 'today-alarm-missed'), contains('| 0 |'));
    await closeApp(tester, w);

    final ShellWorld nobody = ShellWorld();
    nobody.server
      ..addOrder()
      ..advance(const Duration(minutes: 11));
    await openApp(tester, nobody, signedIn: 31, size: _tall);
    await _toToday(tester);
    expect(_textIn(tester, 'today-alarm-time'), contains("hali javob yo'q"));
    expect(_textIn(tester, 'today-alarm-missed'), contains('| 1 |'));
    await closeApp(tester, nobody);
  });

  testWidgets('an empty day and a failed load do not look alike', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w, signedIn: 31);
    w.server.fault('/partner/today');
    await _toToday(tester);
    expect(_key('load-problem'), findsOneWidget);
    expect(_key('today-empty'), findsNothing);
    expect(_key('today-revenue'), findsNothing);
    await tapKey(tester, 'load-retry');
    expect(_key('load-problem'), findsNothing);
    expect(_key('today-empty'), findsOneWidget);
    expect(_key('today-computed'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('pulled down it is read again; a failure keeps the old figures '
      'with their time', (WidgetTester tester) async {
    final ShellWorld w = ShellWorld();
    w.server.addOrder(status: OrderStatus.delivered, total: '50000.00');
    await openApp(tester, w, signedIn: 31);
    await _toToday(tester);
    w.server
      ..addOrder(status: OrderStatus.delivered, total: '50000.00')
      ..advance(const Duration(minutes: 2))
      ..fault('/partner/today');
    Future<void> pull() async {
      await tester.fling(_key('today-computed'), const Offset(0, 400), 1000);
      await settle(tester);
      await settle(tester);
    }

    await pull();
    expect(_key('load-problem'), findsOneWidget);
    expect(_textIn(tester, 'today-revenue'), contains("50 000 so'm"));
    expect(tester.widget<Text>(_key('today-computed')).data, contains('13:00'));
    await pull();
    expect(_key('load-problem'), findsNothing);
    expect(_textIn(tester, 'today-revenue'), contains("100 000 so'm"));
    expect(tester.widget<Text>(_key('today-computed')).data, contains('13:02'));
    await closeApp(tester, w);
  });

  testWidgets(
    'another branch: its own figures, never those of the one before',
    (WidgetTester tester) async {
      final ShellWorld w = ShellWorld();
      w.server
        ..addBranch(id: 13, name: 'Yunusobod')
        ..addOrder(status: OrderStatus.delivered, total: '50000.00')
        ..addOrder(
          branchId: 13,
          status: OrderStatus.delivered,
          total: '70000.00',
        );
      await openApp(tester, w, signedIn: 30);
      await _toToday(tester);
      expect(
        tester.widget<Text>(_key('today-scope')).data,
        '15.01 · Hamma filiallar',
      );
      expect(_textIn(tester, 'today-revenue'), contains('120 000'));

      // The answer for branch 12 comes after 13 was chosen
      final Completer<void> gate = Completer<void>();
      w.server.fault('/partner/today', kind: FaultKind.slow, gate: gate);
      w.session.selectBranch(12);
      await settle(tester);
      expect(_key('today-revenue'), findsNothing);
      w.session.selectBranch(13);
      await settle(tester);
      gate.complete();
      await settle(tester);
      expect(
        tester.widget<Text>(_key('today-scope')).data,
        '15.01 · Yunusobod',
      );
      expect(_textIn(tester, 'today-revenue'), contains("70 000 so'm"));
      await closeApp(tester, w);
    },
  );

  testWidgets('without reports.view there is no "Bugun"', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    w.server.staff[31]!.permissions = <String>{'orders.view', 'orders.manage'};
    await openApp(tester, w, signedIn: 31);
    expect(find.byType(NavigationBar), findsNothing);
    expect(_key('tab-/today'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('the right is taken away: the figures go at once, then the '
      'section', (WidgetTester tester) async {
    final ShellWorld w = ShellWorld();
    w.server.addOrder(status: OrderStatus.delivered);
    await openApp(tester, w, signedIn: 31);
    await _toToday(tester);
    expect(_key('today-revenue'), findsOneWidget);
    w.server.staff[31]!.permissions = <String>{'orders.view', 'orders.manage'};
    final Completer<void> gate = Completer<void>();
    w.server.fault('/bootstrap', kind: FaultKind.slow, gate: gate);
    await tester.fling(_key('today-computed'), const Offset(0, 400), 1000);
    await settle(tester);
    await settle(tester);
    expect(_key('today-revenue'), findsNothing);
    expect(_key('today-refused'), findsOneWidget);
    gate.complete();
    await settle(tester);
    expect(_key('tab-/today'), findsNothing);
    expect(_key('tab-/orders'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('back in the app after a minute: read again, not before', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w, signedIn: 31);
    await _toToday(tester);
    Future<void> away(Duration time) async {
      setAppState(tester, toBackground);
      await settle(tester);
      w.server.advance(time);
      setAppState(tester, toFront);
      await settle(tester);
    }

    await away(const Duration(seconds: 20));
    expect(_reads(w), 1);
    await away(const Duration(seconds: 50));
    expect(_reads(w), 2);
    // Not on screen: nobody asks
    await tapKey(tester, 'nav-/orders');
    await away(const Duration(minutes: 5));
    expect(_reads(w), 2);
    await _toToday(tester);
    expect(_reads(w), 3);
    await closeApp(tester, w);
  });

  testWidgets('a late refusal of an earlier request changes nothing', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w, signedIn: 30);
    await tapKey(tester, 'nav-/today');
    final Completer<void> gate = Completer<void>();
    w.server.fault(
      '/partner/today',
      kind: FaultKind.status,
      status: 403,
      gate: gate,
    );
    await _back(tester, w);
    await _back(tester, w);
    gate.complete();
    await settle(tester);
    expect(find.byKey(const Key('today-computed')), findsOneWidget);
    expect(find.byKey(const Key('today-refused')), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('the first answer is shown although a later request is on its '
      'way, and stays when that one fails', (WidgetTester tester) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w, signedIn: 30);
    final Completer<void> first = Completer<void>();
    final Completer<void> second = Completer<void>();
    w.server
      ..fault('/partner/today', kind: FaultKind.stale, gate: first)
      ..fault('/partner/today', gate: second);
    await tapKey(tester, 'nav-/today');
    await _back(tester, w);
    expect(find.byKey(const Key('today-computed')), findsNothing);
    first.complete();
    await settle(tester);
    expect(find.byKey(const Key('today-computed')), findsOneWidget);
    second.complete();
    await settle(tester);
    expect(find.byKey(const Key('today-computed')), findsOneWidget);
    expect(find.byKey(const Key('load-problem')), findsOneWidget);
    await closeApp(tester, w);
  });
}

/// Away for two minutes, and back.
Future<void> _back(WidgetTester tester, ShellWorld w) async {
  setAppState(tester, toBackground);
  w.server.advance(const Duration(minutes: 2));
  setAppState(tester, toFront);
  await settle(tester);
}
