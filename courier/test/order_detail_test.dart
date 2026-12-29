import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/orders/delivery_words.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/push.dart';
import 'package:rizqim_courier/src/registry.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

void _set(FakeDelivery d, String part, Map<String, Object?> values) =>
    (d.json[part]! as Map<Object?, Object?>).cast<String, Object?>().addAll(
      values,
    );

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  group('the way of an order', () {
    testWidgets('online: picked up, there, delivered', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery();
      await openFromList(tester, w, d);
      await tapKey(tester, 'detail-main');
      expect(d.state, 'picked_up');
      await tapKey(tester, 'detail-main');
      expect(d.state, 'at_customer');
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'confirm-yes');
      expect(d.state, 'delivered');
      expect(byKey('detail-done'), findsOneWidget);
      expect(byKey('detail-pending'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('offline: every step shows at once and goes out in order', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery();
      await openFromList(tester, w, d);
      w.server.offline = true;
      await tapKey(tester, 'detail-main');
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.pickedUp);
      expect(byKey('detail-pending'), findsOneWidget);
      await tapKey(tester, 'detail-main');
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.atCustomer);
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'confirm-yes');
      expect(byKey('detail-done'), findsOneWidget);
      expect(byKey('detail-pending'), findsOneWidget);
      expect(d.state, 'accepted');

      await reconnect(tester, w);
      expect(done(w), <String>[
        'picked_up applied',
        'arrived applied',
        'delivered applied',
      ]);
      expect(d.state, 'delivered');
      expect(byKey('detail-pending'), findsNothing);
      expect(byKey('detail-done'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('the food is not ready: said, and pressed again later', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      w.server.pickupRequiresReady = true;
      final FakeDelivery d = w.server.addDelivery(ready: false);
      await openFromList(tester, w, d);
      await tapKey(tester, 'detail-main');
      expect(find.text(say(w, 'reason.not_ready')), findsOneWidget);
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.accepted);
      w.server.markReady(d.uuid);
      await tapKey(tester, 'detail-main');
      expect(d.state, 'picked_up');
      // the old refusal is answered by what the courier did
      expect(find.text(say(w, 'reason.not_ready')), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('an accepted order can still be declined', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery();
      await openFromList(tester, w, d);
      await tapKey(tester, 'detail-less');
      await tapKey(tester, 'decline-reason-vehicle_problem');
      await tapKey(tester, 'decline-send');
      expect(d.courierId, isNull);
      expect(byKey('orders-tile-${d.uuid}'), findsNothing);
      await closeApp(tester, w);
    });
  });

  group('the money', () {
    testWidgets('cash: how much to take', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
      await openFromList(tester, w, d);
      expect(byKey('money-collect'), findsOneWidget);
      expect(byKey('money-paid'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('paid: take nothing', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(
        state: 'picked_up',
        cash: false,
      );
      await openFromList(tester, w, d);
      expect(byKey('money-paid'), findsOneWidget);
      expect(find.text(say(w, 'orders.money.paid')), findsOneWidget);
      expect(byKey('money-collect'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('an online payment that did not go through is not "paid"', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(
        state: 'picked_up',
        cash: false,
      );
      _set(d, 'payment', <String, Object?>{'paid': false});
      _set(d, 'flags', <String, Object?>{'unpaid_online': true});
      await openFromList(tester, w, d);
      expect(byKey('money-unpaid'), findsOneWidget);
      expect(byKey('money-paid'), findsNothing);
      await closeApp(tester, w);
    });
  });

  testWidgets('the customer can be called and navigated to', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
    await openFromList(tester, w, d);
    expect(find.textContaining('Dilnoza'), findsOneWidget);
    await tapKey(tester, 'detail-call');
    expect(w.links.opened.last.scheme, 'tel');
    expect(byKey('detail-nav'), findsOneWidget);
    await closeApp(tester, w);
  });

  group('cancelled on the way', () {
    testWidgets('the food goes back, online', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
      await openFromList(tester, w, d);
      w.server.cancel(d.uuid);
      await reread(tester, w);
      expect(find.textContaining('Dilnoza'), findsNothing);
      expect(byKey('money-collect'), findsNothing);
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'sure-no');
      expect(w.store.pendingFor(d.uuid), isEmpty);
      expect(done(w), isEmpty);
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'return-sure');
      expect(done(w), <String>['returned applied']);
      expect(byKey('detail-done'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('and offline', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
      w.server.cancel(d.uuid);
      await openFromList(tester, w, d);
      w.server.offline = true;
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'return-sure');
      expect(byKey('detail-done'), findsOneWidget);
      expect(byKey('detail-pending'), findsOneWidget);
      await reconnect(tester, w);
      expect(done(w), <String>['returned applied']);
      await closeApp(tester, w);
    });
  });

  group('the store said what became of the food', () {
    /// Failed at the door, and the store has written down that the food is back, or [lost].
    Future<(PhoneWorld, FakeDelivery)> settled(
      WidgetTester tester, {
      required bool lost,
      bool cash = true,
      bool olderServer = false,
      AppLanguage language = AppLanguage.uz,
    }) async {
      final PhoneWorld w = phone(language: language);
      w.server.keepCash(sardor, limit: '500000.00');
      final FakeDelivery d = w.server.addDelivery(
        state: 'at_customer',
        cash: cash,
        cashToCollect: '85000.00',
      );
      d.json['state'] = 'failed';
      w.server.foodBack(d.uuid, lost: lost);
      if (olderServer) {
        d.json
          ..remove('food_lost_at')
          ..remove('food_lost_charged');
      }
      await openFromList(tester, w, d);
      return (w, d);
    }

    String charged(PhoneWorld w) =>
        say(w, 'orders.lost.charged', <String, Object?>{
          'sum': moneyText(AppL10n(w.language, mergedTexts()), '85000.00'),
        });

    for (final AppLanguage language in AppLanguage.values) {
      testWidgets(
        'lost, a cash order: it is on their account (${language.code})',
        (WidgetTester tester) async {
          final (PhoneWorld w, _) = await settled(
            tester,
            lost: true,
            language: language,
          );
          expect(byKey('detail-lost'), findsOneWidget);
          expect(find.text(say(w, 'orders.lost')), findsOneWidget);
          expect(find.textContaining(charged(w)), findsOneWidget);
          expect(find.text(say(w, 'orderDetail.returned')), findsNothing);
          expect(
            find.textContaining(say(w, 'orderDetail.returned.text')),
            findsNothing,
          );
          await closeApp(tester, w);
        },
      );
    }

    testWidgets('lost, paid online: nothing is on their account', (
      WidgetTester tester,
    ) async {
      final (PhoneWorld w, _) = await settled(tester, lost: true, cash: false);
      expect(find.text(say(w, 'orders.lost')), findsOneWidget);
      expect(find.text(say(w, 'orderDetail.lost.text')), findsOneWidget);
      expect(find.textContaining('hisobingizga'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('it is back, or an older server that says no more than that', (
      WidgetTester tester,
    ) async {
      for (final bool lost in <bool>[false, true]) {
        final (PhoneWorld w, _) = await settled(
          tester,
          lost: lost,
          olderServer: lost,
        );
        expect(byKey('detail-returned'), findsOneWidget);
        expect(find.text(say(w, 'orderDetail.returned')), findsOneWidget);
        expect(find.text(say(w, 'orders.lost')), findsNothing);
        await closeApp(tester, w);
      }
    });

    testWidgets(
      'lost before the courier said it is back: the server knows better',
      (WidgetTester tester) async {
        final PhoneWorld w = phone();
        w.server.keepCash(sardor, limit: '500000.00');
        final FakeDelivery d = w.server.addDelivery(
          state: 'picked_up',
          cashToCollect: '85000.00',
        );
        await openFromList(tester, w, d);
        w.server.cancel(d.uuid);
        await reread(tester, w);
        w.server.foodBack(d.uuid, lost: true);
        await tapKey(tester, 'detail-main');
        await tapKey(tester, 'return-sure');
        expect(done(w), <String>['returned duplicate']);
        expect(byKey('detail-done'), findsOneWidget);
        expect(find.text(say(w, 'orders.lost')), findsOneWidget);
        expect(find.text(charged(w)), findsOneWidget);
        expect(find.text(say(w, 'orderDetail.done.returned')), findsNothing);
        await closeApp(tester, w);
      },
    );

    testWidgets('a cancelled order, in the history', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      w.server.keepCash(sardor, limit: '500000.00');
      final FakeDelivery d = w.server.addDelivery(
        state: 'picked_up',
        cashToCollect: '85000.00',
      );
      await openFromList(tester, w, d);
      w.server
        ..cancel(d.uuid)
        ..foodBack(d.uuid, lost: true);
      await reread(tester, w);
      // Over for the courier: the page says so, the history says how it ended
      await tapKey(tester, 'detail-main');
      await tapKey(tester, 'orders-history');
      final Finder row = byKey('history-${d.uuid}');
      for (final String text in <String>[say(w, 'orders.lost'), charged(w)]) {
        expect(
          find.descendant(of: row, matching: find.text(text)),
          findsOneWidget,
        );
      }
      await closeApp(tester, w);
    });
  });

  group('handed over on the way', () {
    testWidgets('the food was lost: the next one is taken at the store', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(state: 'at_customer');
      d.json['state'] = 'failed';
      w.server.foodBack(d.uuid, lost: true);
      w.server.reassign(d.uuid, sardor);
      await openFromList(tester, w, d);
      expect(find.text(say(w, 'orderDetail.toBranch')), findsOneWidget);
      expect(find.text(say(w, 'orderDetail.pickedUp')), findsOneWidget);
      expect(find.text(say(w, 'orderDetail.decline')), findsNothing);
      await tapKey(tester, 'detail-main');
      expect(d.flags['handover_pending'], isFalse);
      expect(d.state, 'picked_up');
      await tapKey(tester, 'detail-main');
      expect(d.state, 'at_customer');
      await closeApp(tester, w);
    });

    testWidgets('the new courier takes the food from the other one', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(
        courierId: botir,
        state: 'picked_up',
      );
      w.server.reassign(d.uuid, sardor);
      await openFromList(tester, w, d);
      expect(find.textContaining('Sardor Aliyev'), findsWidgets);
      await tapKey(tester, 'detail-main');
      expect(done(w), <String>['picked_up applied']);
      expect(find.textContaining('Sardor Aliyev'), findsNothing);
      await tapKey(tester, 'detail-main');
      expect(d.state, 'at_customer');
      await closeApp(tester, w);
    });

    testWidgets('offline too', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(
        courierId: botir,
        state: 'picked_up',
      );
      w.server.reassign(d.uuid, sardor);
      await openFromList(tester, w, d);
      w.server.offline = true;
      await tapKey(tester, 'detail-main');
      expect(byKey('detail-pending'), findsOneWidget);
      expect(find.textContaining('Sardor Aliyev'), findsNothing);
      await reconnect(tester, w);
      expect(done(w), <String>['picked_up applied']);
      await closeApp(tester, w);
    });

    testWidgets('the former one gives it away and has nothing else to press', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery(state: 'picked_up');
      await openFromList(tester, w, d);
      w.server.reassign(d.uuid, botir);
      await reread(tester, w);
      expect(find.textContaining('Jasur Tursunov'), findsWidgets);
      expect(byKey('detail-less'), findsNothing);
      await tapKey(tester, 'detail-main');
      expect(w.links.opened.single.scheme, 'tel');
      expect(done(w), isEmpty);
      await closeApp(tester, w);
    });
  });

  group('a delivery that is not there', () {
    Future<void> open(WidgetTester tester, PhoneWorld w, String uuid) async {
      w.push.open(
        IncomingPush(
          data: <String, String>{
            'type': 'courier_tasks',
            'event': 'assigned',
            'delivery_uuid': uuid,
          },
        ),
      );
      await settle(tester);
    }

    const String strange = '0198c0de-1111-7000-8000-0000000000ff';

    testWidgets('is said, and leads back to the list', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      await work(tester, w);
      await open(tester, w, strange);
      expect(byKey('detail-gone'), findsOneWidget);
      await tapKey(tester, 'detail-main');
      expect(byKey('detail-gone'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('without a connection nothing is claimed', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = phone();
      await work(tester, w);
      final FakeDelivery d = w.server.addDelivery();
      w.server.offline = true;
      await open(tester, w, d.uuid);
      expect(byKey('detail-gone'), findsNothing);
      w.server.offline = false;
      await tapKey(tester, 'detail-retry');
      expect(byKey('detail-main'), findsOneWidget);
      expect(byKey('detail-retry'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('taken away while it is open', (WidgetTester tester) async {
      final PhoneWorld w = phone();
      final FakeDelivery d = w.server.addDelivery();
      await openFromList(tester, w, d);
      w.server.release(d.uuid);
      await reread(tester, w);
      expect(byKey('detail-gone'), findsOneWidget);
      expect(byKey('detail-done'), findsNothing);
      await closeApp(tester, w);
    });
  });
}
