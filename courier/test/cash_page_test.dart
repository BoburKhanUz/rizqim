import 'dart:async';

import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/cash/routes.dart';
import 'package:rizqim_courier/src/features/orders/delivery_words.dart';
import 'package:rizqim_courier/src/features/orders/routes.dart';
import 'package:rizqim_courier/src/features/shift/routes.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/private_screen.dart';
import 'package:rizqim_courier/src/platform/push.dart';
import 'package:rizqim_courier/src/registry.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

/// The courier's money (K2-A5): what has to be paid before the pick-up, the page "Pul", the page "Daromad", the end of
/// the shift and the pushes; and nothing of it while the server keeps no cash.
void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  /// A phone whose store keeps the cash.
  PhoneWorld cashPhone({
    String limit = '0.00',
    Map<String, Object?> settings = const <String, Object?>{},
    AppLanguage language = AppLanguage.uz,
  }) {
    final PhoneWorld w = phone(language: language);
    w.server.keepCash(sardor, limit: limit);
    w.server.couriers[sardor]!.settings.addAll(settings);
    return w;
  }

  FakeDelivery add(PhoneWorld w, {String state = 'accepted'}) =>
      w.server.addDelivery(
        state: state,
        cashToCollect: '85000.00',
        deliveryFee: '10000.00',
      );

  IncomingPush push(String event) => IncomingPush(
    data: <String, String>{'type': 'courier_tasks', 'event': event},
  );

  /// [amount] as the app writes it.
  String sum(PhoneWorld w, String amount) =>
      moneyText(AppL10n(w.language, mergedTexts()), amount);

  /// Any text on the screen that has [part] in it.
  Finder has(String part) => find.textContaining(part);

  Future<void> money(WidgetTester tester) => tapKey(tester, 'nav-$cashRoute');

  Future<void> see(WidgetTester tester, String key) async {
    await tester.scrollUntilVisible(
      byKey(key),
      200,
      scrollable: find.descendant(
        of: byKey('cash-list'),
        matching: find.byType(Scrollable),
      ),
    );
    await settle(tester);
  }

  group('the server keeps no cash', () {
    testWidgets('nothing of it is shown', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = add(w);
      await work(tester, w);
      expect(byKey('nav-$cashRoute'), findsNothing);
      expect(byKey('orders-due-${d.uuid}'), findsNothing);
      await tapKey(tester, 'orders-tile-${d.uuid}');
      expect(byKey('money-due'), findsNothing);
      expect(byKey('bar-due'), findsNothing);
      for (var i = 0; i < 3; i++) {
        await tapKey(tester, 'detail-main');
      }
      await tapKey(tester, 'confirm-yes');
      expect(byKey('detail-earned'), findsNothing);
      expect(w.count('/courier/cash'), 0);
      expect(w.count('/courier/earnings'), 0);
      await closeApp(tester, w);
    });

    testWidgets('a push about money opens the shift', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      await work(tester, w);
      w.push.open(push('cash_received'));
      await settle(tester);
      expect(w.services.tab.value, shiftRoute);
      expect(tester.takeException(), isNull);
      await closeApp(tester, w);
    });

    testWidgets('the section goes when the store stops keeping it', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone();
      await work(tester, w);
      await money(tester);
      expect(byKey('cash-standing'), findsOneWidget);
      w.server.couriers[sardor]!.cash = null;
      w.server.markChanged();
      await reread(tester, w);
      expect(byKey('nav-$cashRoute'), findsNothing);
      expect(byKey('cash-standing'), findsNothing);
      expect(find.text(say(w, 'orders.title')), findsWidgets);
      expect(tester.takeException(), isNull);
      await closeApp(tester, w);
    });
  });

  group('pay at the till first', () {
    for (final AppLanguage language in AppLanguage.values) {
      testWidgets('on the list, the order and the button: ${language.code}', (
        WidgetTester tester,
      ) async {
        final PhoneWorld w = cashPhone(language: language);
        final FakeDelivery d = add(w);
        await work(tester, w);
        final String line = say(w, 'cash.due', <String, Object?>{
          'sum': sum(w, '85000.00'),
        });
        expect(
          find.descendant(
            of: byKey('orders-due-${d.uuid}'),
            matching: find.text(line),
          ),
          findsOneWidget,
        );
        await tapKey(tester, 'orders-tile-${d.uuid}');
        expect(
          find.descendant(of: byKey('money-due'), matching: find.text(line)),
          findsOneWidget,
        );
        expect(tester.widget<Text>(byKey('bar-due')).data, line);
        await closeApp(tester, w);
      });
    }

    testWidgets('refused, explained, paid, and the button works', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone();
      final FakeDelivery d = add(w);
      await openFromList(tester, w, d);
      expect(enabled(tester, 'detail-main'), isTrue);
      await tapKey(tester, 'detail-main');
      expect(done(w), <String>['picked_up rejected cash_limit']);
      expect(
        find.text(
          say(w, 'orders.issue.cashDue', <String, Object?>{
            'sum': sum(w, '85000.00'),
          }),
        ),
        findsOneWidget,
      );
      // The order stays, and so does its button
      expect(d.state, 'accepted');
      expect(byKey('detail-main'), findsOneWidget);

      // A part of it: the notice asks for the rest
      w.server.receiveCash(sardor, '50000.00');
      w.push.receive(push('cash_received'));
      await settle(tester);
      expect(has('35\u00a0000'), findsWidgets);
      expect(byKey('money-due'), findsOneWidget);
      expect(
        find.text(
          say(w, 'orders.issue.cashDue', <String, Object?>{
            'sum': sum(w, '35000.00'),
          }),
        ),
        findsOneWidget,
      );

      w.server.receiveCash(sardor, '35000.00');
      w.push.receive(push('cash_received'));
      await settle(tester);
      expect(byKey('money-due'), findsNothing);
      expect(byKey('bar-due'), findsNothing);
      expect(w.store.issues, isEmpty);
      await tapKey(tester, 'detail-main');
      expect(done(w).last, 'picked_up applied');
      expect(d.state, 'picked_up');
      await closeApp(tester, w);
    });

    testWidgets('an offer says it before it is accepted', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone();
      add(w, state: 'offered');
      await work(tester, w);
      expect(byKey('offer-accept'), findsOneWidget);
      expect(byKey('money-due'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('without a connection: the last known sum with its time, and '
        'the food can be taken', (WidgetTester tester) async {
      final PhoneWorld w = cashPhone();
      final FakeDelivery d = add(w);
      await openFromList(tester, w, d);
      expect(byKey('money-due-old'), findsNothing);
      w.server.offline = true;
      await reread(tester, w);
      expect(byKey('money-due-old'), findsOneWidget);
      await tapKey(tester, 'detail-main');
      expect(byKey('money-due'), findsNothing);
      await reconnect(tester, w);
      expect(done(w), <String>['picked_up applied']);
      expect(w.server.couriers[sardor]!.cash!.overLimit, <String>[d.uuid]);
      await closeApp(tester, w);
    });

    testWidgets('a hand-over says it at its own button', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone();
      final FakeDelivery d = w.server.addDelivery(
        courierId: botir,
        state: 'picked_up',
        cashToCollect: '85000.00',
      );
      w.server.reassign(d.uuid, sardor);
      await openFromList(tester, w, d);
      expect(byKey('bar-due'), findsOneWidget);
      await tapKey(tester, 'detail-main');
      expect(done(w), <String>['picked_up rejected cash_limit']);
      expect(d.heldBy, botir);
      await closeApp(tester, w);
    });
  });

  group('the page "Pul"', () {
    for (final (String amount, String title, String shown)
        in <(String, String, String)>[
          ('40000.00', 'cash.owe', '40000.00'),
          ('-15000.00', 'cash.owed', '15000.00'),
        ]) {
      testWidgets('$title is said in words, without a minus', (
        WidgetTester tester,
      ) async {
        final PhoneWorld w = cashPhone(limit: '100000.00');
        w.server.bookCash(sardor, 'adjustment', amount);
        add(w, state: 'picked_up');
        await work(tester, w);
        await money(tester);
        expect(find.text(say(w, title)), findsOneWidget);
        expect(tester.widget<Text>(byKey('cash-balance')).data, sum(w, shown));
        expect(
          tester.widget<Text>(byKey('cash-held')).data,
          sum(w, '85000.00'),
        );
        expect(
          tester.widget<Text>(byKey('cash-limit')).data,
          sum(w, '100000.00'),
        );
        expect(byKey('cash-as-of'), findsOneWidget);
        await see(tester, 'cash-entry-${_last(w)['uuid']}');
        for (final Text t in tester.widgetList<Text>(find.byType(Text))) {
          expect(
            RegExp('[-\u2212]\\s?\\d').hasMatch(t.data ?? ''),
            isFalse,
            reason: t.data,
          );
        }
        await closeApp(tester, w);
      });
    }

    testWidgets('all settled', (WidgetTester tester) async {
      final PhoneWorld w = cashPhone();
      await work(tester, w);
      await money(tester);
      expect(find.text(say(w, 'cash.even')), findsOneWidget);
      expect(byKey('cash-balance'), findsNothing);
      expect(find.text(say(w, 'cash.limit.zero')), findsOneWidget);
      await see(tester, 'cash-empty');
      await closeApp(tester, w);
    });

    testWidgets('a charge by hand with its reason, one in the courier\'s '
        'favour, and a type nobody knows', (WidgetTester tester) async {
      final PhoneWorld w = cashPhone();
      w.server.bookCash(
        sardor,
        'adjustment',
        '20000.00',
        note: "Yo'qolgan termosumka",
      );
      final Object? charge = _last(w)['uuid'];
      w.server.bookCash(sardor, 'adjustment', '-5000.00', note: 'Benzin');
      final Object? favour = _last(w)['uuid'];
      w.server.bookCash(sardor, 'bonus_2030', '-7000.00');
      final Object? unknown = _last(w)['uuid'];
      await work(tester, w);
      await money(tester);
      Future<void> row(Object? uuid, List<String> texts) async {
        await see(tester, 'cash-entry-$uuid');
        for (final String t in texts) {
          expect(
            find.descendant(
              of: byKey('cash-entry-$uuid'),
              matching: find.text(t),
            ),
            findsOneWidget,
            reason: t,
          );
        }
      }

      await row(unknown, <String>[
        say(w, 'cash.type.unknown'),
        sum(w, '7000.00'),
        say(w, 'cash.after.owe', <String, Object?>{'sum': sum(w, '8000.00')}),
      ]);
      await row(favour, <String>[
        say(w, 'cash.type.adjustment.less'),
        say(w, 'cash.reason', <String, Object?>{'text': 'Benzin'}),
      ]);
      await row(charge, <String>[
        say(w, 'cash.type.adjustment.more'),
        sum(w, '20000.00'),
        say(w, 'cash.reason', <String, Object?>{
          'text': "Yo'qolgan termosumka",
        }),
      ]);
      expect(tester.takeException(), isNull);
      await closeApp(tester, w);
    });

    testWidgets('the history goes on by pages, and a failure can be repeated', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone();
      w.server.cashPageSize = 2;
      for (var i = 0; i < 3; i++) {
        w.server.bookCash(sardor, 'collected', '1000.00');
      }
      final Object? first =
          w.server.couriers[sardor]!.cash!.entries.first['uuid'];
      await work(tester, w);
      expect(w.count('/courier/cash'), 0, reason: 'read when looked at');
      await money(tester);
      await see(tester, 'cash-more');
      w.server.fault('/courier/cash');
      await tapKey(tester, 'cash-more');
      await see(tester, 'cash-retry');
      await tapKey(tester, 'cash-retry');
      await see(tester, 'cash-more');
      await tapKey(tester, 'cash-more');
      await see(tester, 'cash-entry-$first');
      expect(byKey('cash-more'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('what the till takes is seen at once', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone();
      w.server.bookCash(sardor, 'collected', '85000.00');
      await work(tester, w);
      await money(tester);
      w.server.receiveCash(sardor, '85000.00');
      w.push.receive(push('cash_received'));
      await settle(tester);
      expect(find.text(say(w, 'cash.even')), findsOneWidget);
      await see(tester, 'cash-entry-${_last(w)['uuid']}');
      expect(find.text(say(w, 'cash.type.handover')), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('without a connection: the last numbers and their time', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone();
      w.server.bookCash(sardor, 'collected', '40000.00');
      await work(tester, w);
      w.server.offline = true;
      w.server.advance(const Duration(hours: 2));
      await reread(tester, w);
      await money(tester);
      expect(
        tester.widget<Text>(byKey('cash-balance')).data,
        sum(w, '40000.00'),
      );
      expect(byKey('cash-old'), findsOneWidget);
      expect(byKey('cash-as-of'), findsNothing);
      await see(tester, 'cash-retry');
      w.server.offline = false;
      await tapKey(tester, 'cash-retry');
      await see(tester, 'cash-entry-${_last(w)['uuid']}');
      await closeApp(tester, w);
    });

    testWidgets(
      'a server without the pages (501): the numbers of `me`, quietly',
      (WidgetTester tester) async {
        final PhoneWorld w = cashPhone();
        w.server.bookCash(sardor, 'collected', '40000.00');
        w.server.override = (RequestOptions o) =>
            o.uri.path.endsWith('/courier/cash') ||
                o.uri.path.endsWith('/courier/earnings')
            ? FakeResponse(
                501,
                w.server.fixtures.response('error.501.not_implemented'),
              )
            : null;
        await work(tester, w);
        await money(tester);
        expect(byKey('cash-balance'), findsOneWidget);
        expect(byKey('cash-error'), findsNothing);
        expect(byKey('cash-empty'), findsNothing);
        await tapKey(tester, 'cash-earnings');
        expect(byKey('earnings-not-yet'), findsOneWidget);
        expect(byKey('earnings-retry'), findsNothing);
        expect(w.errors, isEmpty);
        await closeApp(tester, w);
      },
    );

    testWidgets('the screen is private while it is the section shown', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone();
      await work(tester, w);
      expect(find.byType(PrivateScreen), findsNothing);
      await money(tester);
      expect(find.byType(PrivateScreen), findsOneWidget);
      await tapKey(tester, 'nav-$ordersRoute');
      expect(find.byType(PrivateScreen), findsNothing);
      await closeApp(tester, w);
    });
  });

  for (final String event in <String>['cash_received', 'cash_paid_out']) {
    testWidgets('a tap on the push $event opens the money', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone();
      final FakeDelivery d = add(w);
      await openFromList(tester, w, d);
      w.push.open(push(event));
      await settle(tester);
      expect(w.services.tab.value, cashRoute);
      expect(byKey('cash-standing'), findsOneWidget);
      expect(byKey('detail-main'), findsNothing);
      expect(tester.takeException(), isNull);
      await closeApp(tester, w);
    });
  }

  group('the page "Daromad"', () {
    Future<void> deliver(WidgetTester tester, PhoneWorld w) async {
      final FakeDelivery d = add(w, state: 'at_customer');
      await reread(tester, w);
      unawaited(w.store.delivered(d.uuid, cashCollected: true));
      await settle(tester);
      expect(d.state, 'delivered');
    }

    testWidgets('the shift, the days, another period', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone(
        limit: '1000000.00',
        settings: <String, Object?>{'pay_mode': 'per_delivery'},
      );
      await work(tester, w);
      await deliver(tester, w);
      w.server.endShift(sardor);
      w.server.advance(const Duration(days: 1));
      w.openShift();
      w.server.markChanged();
      await deliver(tester, w);
      await deliver(tester, w);
      await money(tester);
      await tapKey(tester, 'cash-earnings');
      String text(String key) => tester.widget<Text>(byKey(key)).data!;
      expect(text('earnings-shift'), sum(w, '30000.00'));
      expect(text('earnings-total'), sum(w, '45000.00'));
      await tapKey(tester, 'earnings-period-1');
      expect(text('earnings-total'), sum(w, '30000.00'));
      expect(byKey('earnings-no-pay'), findsNothing);
      await tapKey(tester, 'earnings-period-30');
      await tapKey(tester, 'earnings-period-90');
      expect(text('earnings-total'), sum(w, '45000.00'));
      expect(byKey('earnings-retry'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('the last answer asked for is the one shown', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone(
        limit: '1000000.00',
        settings: <String, Object?>{'pay_mode': 'per_delivery'},
      );
      await work(tester, w);
      await deliver(tester, w);
      w.server.advance(const Duration(days: 2));
      await reread(tester, w);
      await money(tester);
      await tapKey(tester, 'cash-earnings');
      final Completer<void> gate = Completer<void>();
      w.server.fault('/courier/earnings', kind: FaultKind.stale, gate: gate);
      await tapKey(tester, 'earnings-period-30');
      await tapKey(tester, 'earnings-period-1');
      expect(tester.widget<Text>(byKey('earnings-total')).data, sum(w, '0.00'));
      gate.complete();
      await settle(tester);
      expect(tester.widget<Text>(byKey('earnings-total')).data, sum(w, '0.00'));
      await closeApp(tester, w);
    });

    testWidgets('a store that does not count the pay says so; a failure can be '
        'repeated', (WidgetTester tester) async {
      final PhoneWorld w = cashPhone(limit: '1000000.00');
      await work(tester, w);
      await deliver(tester, w);
      await money(tester);
      w.server.fault('/courier/earnings');
      await tapKey(tester, 'cash-earnings');
      await tapKey(tester, 'earnings-retry');
      expect(byKey('earnings-no-pay'), findsOneWidget);
      expect(
        has(say(w, 'earnings.count', <String, Object?>{'count': 1})),
        findsWidgets,
      );
      await closeApp(tester, w);
    });

    testWidgets('what one order brought: at its end and in the history', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = cashPhone(
        settings: <String, Object?>{'pay_mode': 'per_delivery'},
      );
      final FakeDelivery d = add(w, state: 'at_customer');
      await openFromList(tester, w, d);
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'confirm-yes');
      expect(
        find.descendant(
          of: byKey('detail-earned'),
          matching: find.text(sum(w, '15000.00')),
        ),
        findsOneWidget,
      );
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'orders-history');
      expect(
        find.text(
          say(w, 'orders.history.earned', <String, Object?>{
            'sum': sum(w, '15000.00'),
          }),
        ),
        findsOneWidget,
      );
      await closeApp(tester, w);
    });
  });

  group('the end of the shift', () {
    Future<PhoneWorld> atShift(
      WidgetTester tester,
      String mode,
      String balance,
    ) async {
      final PhoneWorld w = cashPhone(
        settings: <String, Object?>{'end_shift_with_cash': mode},
      );
      w.server.bookCash(sardor, 'adjustment', balance);
      await work(tester, w);
      await tapKey(tester, 'nav-$shiftRoute');
      return w;
    }

    testWidgets('`warn`: said, and it ends', (WidgetTester tester) async {
      final PhoneWorld w = await atShift(tester, 'warn', '85000.00');
      await tapKey(tester, 'shift-end');
      expect(has('85\u00a0000'), findsOneWidget);
      await tapKey(tester, 'shift-end-sure');
      expect(w.store.onShift, isFalse);
      await closeApp(tester, w);
    });

    testWidgets('`block`: stopped with the sum and the way to the account; '
        'after the till took it, it ends', (WidgetTester tester) async {
      final PhoneWorld w = await atShift(tester, 'block', '85000.00');
      await tapKey(tester, 'shift-end');
      expect(byKey('shift-end-sure'), findsNothing);
      expect(has('85\u00a0000'), findsOneWidget);
      expect(w.count('/shift/end'), 0);
      await tapKey(tester, 'shift-cash-open');
      expect(w.services.tab.value, cashRoute);

      // Nothing told the phone: the press itself asks again
      w.server.receiveCash(sardor, '85000.00');
      await tapKey(tester, 'nav-$shiftRoute');
      await tapKey(tester, 'shift-end');
      await tapKey(tester, 'shift-end-sure');
      expect(w.store.onShift, isFalse);
      await closeApp(tester, w);
    });

    testWidgets('the store owes: said, and nothing is stopped', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = await atShift(tester, 'block', '-15000.00');
      await tapKey(tester, 'shift-end');
      expect(
        has(
          say(w, 'shift.cash.owed', <String, Object?>{
            'sum': sum(w, '15000.00'),
          }),
        ),
        findsOneWidget,
      );
      await tapKey(tester, 'shift-end-sure');
      expect(w.store.onShift, isFalse);
      await closeApp(tester, w);
    });
  });
}

/// The newest line of the account of [sardor].
Map<String, Object?> _last(PhoneWorld w) =>
    w.server.couriers[sardor]!.cash!.entries.last;
