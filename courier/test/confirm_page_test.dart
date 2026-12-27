import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/confirm/confirm_page.dart';
import 'package:rizqim_courier/src/features/orders/work_widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

Future<FakeDelivery> _atTheDoor(
  WidgetTester tester,
  PhoneWorld w, {
  String confirmation = 'none',
  bool cash = true,
  bool paid = false,
}) async {
  final FakeDelivery d = w.server.addDelivery(
    state: 'at_customer',
    confirmation: confirmation,
    cash: cash,
    paid: paid,
  );
  await openFromList(tester, w, d);
  await tapKey(tester, 'detail-main');
  expect(find.byType(ConfirmPage), findsOneWidget);
  return d;
}

Future<void> _code(WidgetTester tester, String code) async {
  await tester.enterText(byKey('confirm-code'), code);
  await settle(tester);
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  testWidgets('one tap delivers nothing; "no" goes back', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = await _atTheDoor(tester, w);
    expect(d.state, 'at_customer');
    expect(w.store.pendingActions, isEmpty);
    expect(byKey('money-collect'), findsOneWidget);
    await tapKey(tester, 'confirm-no');
    expect(find.byType(ConfirmPage), findsNothing);
    expect(d.state, 'at_customer');
    await closeApp(tester, w);
  });

  testWidgets('cash: the button says the sum, and the server hears it', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await _atTheDoor(tester, w);
    expect(
      find.descendant(
        of: byKey('confirm-yes'),
        matching: find.textContaining('85\u00a0000'),
      ),
      findsOneWidget,
    );
    await tapKey(tester, 'confirm-yes');
    expect(w.server.applied.single.payload['cash_collected'], isTrue);
    await closeApp(tester, w);
  });

  testWidgets('paid already: no word about taking money', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await _atTheDoor(tester, w, cash: false);
    expect(byKey('money-paid'), findsOneWidget);
    await tapKey(tester, 'confirm-yes');
    expect(w.server.applied.single.payload['cash_collected'], isFalse);
    await closeApp(tester, w);
  });

  testWidgets('a cash order paid at the store: nothing to take, nothing said', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = await _atTheDoor(tester, w, paid: true);
    expect(byKey('money-paid'), findsOneWidget);
    expect(byKey('money-collect'), findsNothing);
    await tapKey(tester, 'confirm-yes');
    expect(w.server.applied.single.payload['cash_collected'], isFalse);
    expect(d.state, 'delivered');
    await closeApp(tester, w);
  });

  group('the code', () {
    testWidgets('right', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = await _atTheDoor(tester, w, confirmation: 'code');
      expect(enabled(tester, 'confirm-yes'), isFalse);
      await _code(tester, '482');
      expect(enabled(tester, 'confirm-yes'), isFalse);
      await _code(tester, '4821');
      await tapKey(tester, 'confirm-yes');
      expect(d.state, 'delivered');
      expect(byKey('detail-done'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('wrong: how many tries are left, and again', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = await _atTheDoor(tester, w, confirmation: 'code');
      await _code(tester, '1111');
      await tapKey(tester, 'confirm-yes');
      expect(d.state, 'at_customer');
      expect(
        find.text(say(w, 'confirm.code.wrong', <String, Object?>{'count': 4})),
        findsOneWidget,
      );
      // said here, not once more on the list
      expect(w.store.issues, isEmpty);
      await _code(tester, '4821');
      await tapKey(tester, 'confirm-yes');
      expect(d.state, 'delivered');
      await closeApp(tester, w);
    });

    testWidgets('five wrong: locked, the store is the way out', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = await _atTheDoor(tester, w, confirmation: 'code');
      for (var i = 0; i < 5; i++) {
        await _code(tester, '111$i');
        await tapKey(tester, 'confirm-yes');
      }
      expect(byKey('confirm-locked'), findsOneWidget);
      expect(byKey('confirm-yes'), findsNothing);
      expect(byKey('confirm-code'), findsNothing);
      await tapKey(tester, 'confirm-call-store');
      expect(w.links.opened.single.scheme, 'tel');
      expect(d.state, 'at_customer');
      await closeApp(tester, w);
    });

    testWidgets('offline it cannot be checked: kept, and sent later', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = await _atTheDoor(tester, w, confirmation: 'code');
      w.server.offline = true;
      await reread(tester, w);
      await _code(tester, '4821');
      await tapKey(tester, 'confirm-yes');
      expect(byKey('detail-done'), findsOneWidget);
      expect(byKey('detail-pending'), findsOneWidget);
      await reconnect(tester, w);
      expect(d.state, 'delivered');
      expect(d.flags['disputed'], isFalse);
      await closeApp(tester, w);
    });

    testWidgets('the server does not answer: not "no connection"', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = await _atTheDoor(tester, w, confirmation: 'code');
      w.server.fault(
        '/courier/deliveries',
        kind: FaultKind.status,
        status: 503,
      );
      await reread(tester, w);
      expect(find.text(say(w, 'confirm.code.unchecked')), findsOneWidget);
      expect(find.text(say(w, 'confirm.code.offline')), findsNothing);
      await reread(tester, w);
      expect(byKey('confirm-offline-code'), findsNothing);
      expect(d.state, 'at_customer');
      await closeApp(tester, w);
    });

    testWidgets('another code while the first press is on its way: wait for '
        'its answer', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = await _atTheDoor(tester, w, confirmation: 'code');
      final Completer<void> slow = Completer<void>();
      w.server.fault('/courier/sync', kind: FaultKind.slow, gate: slow);
      final Future<QueuedAction?> first = act(
        tester.element(byKey('confirm-yes')),
        (CourierStore s) =>
            s.delivered(d.uuid, cashCollected: true, code: '1111'),
      );
      await settle(tester);
      QueuedAction? second;
      var answered = false;
      act(
        tester.element(find.byType(ConfirmPage)),
        (CourierStore s) =>
            s.delivered(d.uuid, cashCollected: true, code: '4821'),
      ).then((QueuedAction? a) {
        second = a;
        answered = true;
      }).ignore();
      await settle(tester);
      expect(answered, isTrue);
      expect(second, isNull);
      expect(find.text(say(w, 'orders.alreadySent')), findsOneWidget);
      expect(find.text(say(w, 'orders.notSaved')), findsNothing);
      slow.complete();
      await settle(tester);
      expect(await first, isNotNull);
      expect(d.state, 'at_customer');
      expect(d.codeAttemptsLeft, 4);
      await closeApp(tester, w);
    });

    testWidgets('offline without a code: allowed, the store will check', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = await _atTheDoor(tester, w, confirmation: 'code');
      w.server.offline = true;
      await reread(tester, w);
      expect(byKey('confirm-offline-code'), findsOneWidget);
      await tapKey(tester, 'confirm-yes');
      await reconnect(tester, w);
      expect(d.state, 'delivered');
      expect(d.flags['disputed'], isTrue);
      await closeApp(tester, w);
    });
  });

  testWidgets('a way of confirming this version does not know: the store', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await _atTheDoor(tester, w, confirmation: 'fingerprint');
    expect(byKey('confirm-yes'), findsNothing);
    expect(byKey('confirm-call-store'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('cancelled while the question is open: do not hand it over', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = await _atTheDoor(tester, w);
    w.server.cancel(d.uuid);
    await reread(tester, w);
    expect(byKey('confirm-yes'), findsNothing);
    expect(byKey('confirm-changed'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('the customer came back after a failure', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
    await work(tester, w);
    w.store.failed(d.uuid, reason: 'wrong_address').ignore();
    await settle(tester);
    expect(w.store.delivery(d.uuid)!.state, DeliveryState.failed);
    await tapKey(tester, 'orders-tile-${d.uuid}');
    await tapKey(tester, 'detail-less');
    await tapKey(tester, 'confirm-yes');
    expect(d.state, 'delivered');
    await closeApp(tester, w);
  });
}
