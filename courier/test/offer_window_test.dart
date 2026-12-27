import 'package:courier_data/testing.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/alerts/offer_page.dart';
import 'package:rizqim_courier/src/features/order_detail/order_detail_page.dart';
import 'package:rizqim_courier/src/platform/courier_platform.dart';
import 'package:rizqim_courier/src/platform/push.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

IncomingPush _offerPush(PhoneWorld w, String uuid) => IncomingPush(
  data: <String, String>{
    for (final MapEntry<Object?, Object?> e
        in (w.server.fixtures.fixture('push.offer')['data']!
                as Map<Object?, Object?>)
            .entries)
      '${e.key}': '${e.value}',
    'delivery_uuid': uuid,
  },
);

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  testWidgets('opens by itself, rings and counts down; no customer in it', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await work(tester, w);
    expect(find.byType(OfferPage), findsNothing);
    w.server.addDelivery(state: 'offered');
    await reread(tester, w);
    expect(find.byType(OfferPage), findsOneWidget);
    expect(device(w).ringing, isTrue);
    expect(device(w).lastRingMax, const Duration(seconds: 180));
    expect(find.textContaining('3:00'), findsOneWidget);
    expect(find.textContaining('Chilonzor filiali'), findsOneWidget);
    expect(find.textContaining("Bunyodkor ko'chasi"), findsOneWidget);
    expect(find.textContaining('85\u00a0000'), findsOneWidget);
    expect(find.textContaining('Dilnoza'), findsNothing);
    expect(find.textContaining('+998'), findsNothing);
    await closeApp(tester, w);
    expect(device(w).ringing, isFalse);
  });

  testWidgets('accepted: the ring stops and the order is open', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    await work(tester, w);
    await tester.pump(const Duration(seconds: 1));
    await tapKey(tester, 'offer-accept');
    expect(d.state, 'accepted');
    expect(device(w).ringing, isFalse);
    expect(find.byType(OfferPage), findsNothing);
    expect(find.byType(OrderDetailPage), findsOneWidget);
    expect(find.textContaining('Dilnoza'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('a finger already on its way down accepts nothing', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await work(tester, w);
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    w.store.refresh().ignore();
    for (var i = 0; i < 40 && byKey('offer-accept').evaluate().isEmpty; i++) {
      await tester.pump(const Duration(milliseconds: 10));
    }
    await tester.tapAt(tester.getCenter(byKey('offer-accept')));
    await settle(tester);
    expect(d.state, 'offered');
    await closeApp(tester, w);
  });

  testWidgets('without a connection: said, still open, accepted later', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    await work(tester, w);
    await tester.pump(const Duration(seconds: 1));
    w.server.offline = true;
    await tapKey(tester, 'offer-accept');
    expect(byKey('offer-error'), findsOneWidget);
    expect(w.store.pendingActions, isEmpty);
    w.server.offline = false;
    await tapKey(tester, 'offer-accept');
    expect(d.state, 'accepted');
    await closeApp(tester, w);
  });

  testWidgets('declined with a reason; "other" needs words', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    await work(tester, w);
    await tester.pump(const Duration(seconds: 1));
    await tapKey(tester, 'offer-decline');
    expect(device(w).ringing, isFalse);
    expect(enabled(tester, 'decline-send'), isFalse);
    await tapKey(tester, 'decline-reason-other');
    expect(enabled(tester, 'decline-send'), isFalse);
    await tester.enterText(byKey('decline-note'), 'Shina teshildi');
    await settle(tester);
    await tapKey(tester, 'decline-send');
    final Map<Object?, Object?> body =
        w.server.requests
                .lastWhere((o) => o.uri.path.endsWith('/decline'))
                .data!
            as Map<Object?, Object?>;
    expect(body, <String, Object?>{
      'reason': 'other',
      'note': 'Shina teshildi',
    });
    expect(d.courierId, isNull);
    expect(find.byType(OfferPage), findsNothing);
    expect(w.store.deliveries, isEmpty);
    await closeApp(tester, w);
  });

  testWidgets('declining offline keeps the reason and says it did not go', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    await work(tester, w);
    await tester.pump(const Duration(seconds: 1));
    await tapKey(tester, 'offer-decline');
    await tapKey(tester, 'decline-reason-too_far');
    w.server.offline = true;
    await tapKey(tester, 'decline-send');
    expect(byKey('decline-error'), findsOneWidget);
    w.server.offline = false;
    await tapKey(tester, 'decline-send');
    expect(d.courierId, isNull);
    await closeApp(tester, w);
  });

  testWidgets('a store that forbids declining has no such button', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    w.server.couriers[sardor]!.settings['decline_enabled'] = false;
    w.server.addDelivery(state: 'offered');
    await work(tester, w);
    expect(byKey('offer-accept'), findsOneWidget);
    expect(byKey('offer-decline'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('time over: no more ring, no button to accept, an explanation', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    w.server.addDelivery(state: 'offered');
    await work(tester, w);
    await later(tester, w, const Duration(seconds: 181));
    expect(device(w).ringing, isFalse);
    expect(byKey('offer-accept'), findsNothing);
    expect(byKey('offer-over'), findsOneWidget);
    await tapKey(tester, 'offer-close');
    expect(find.byType(OfferPage), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('accepted too late: the refusal is explained', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    await work(tester, w);
    await tester.pump(const Duration(seconds: 1));
    w.server.release(d.uuid);
    await tapKey(tester, 'offer-accept');
    expect(byKey('offer-accept'), findsNothing);
    expect(byKey('offer-over'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('closed: it does not come back, a new one does', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    w.server.addDelivery(state: 'offered');
    await work(tester, w);
    await tapKey(tester, 'offer-close');
    expect(device(w).ringing, isFalse);
    await reread(tester, w);
    expect(find.byType(OfferPage), findsNothing);
    w.server.addDelivery(state: 'offered');
    await reread(tester, w);
    expect(find.byType(OfferPage), findsOneWidget);
    expect(device(w).ringing, isTrue);
    await closeApp(tester, w);
  });

  testWidgets('the app leaves the screen: the notification rings, not we', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    w.server.addDelivery(state: 'offered');
    await work(tester, w);
    expect(device(w).ringing, isTrue);
    await lifecycle(tester, toBackground);
    expect(device(w).ringing, isFalse);
    await lifecycle(tester, toFront);
    expect(device(w).ringing, isTrue);
    // the courier has noticed it
    await tester.tapAt(const Offset(200, 200));
    await settle(tester);
    expect(device(w).ringing, isFalse);
    await closeApp(tester, w);
  });

  testWidgets('the window takes the place of the notification', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await work(tester, w);
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    w.push.receive(_offerPush(w, d.uuid));
    await settle(tester);
    expect(find.byType(OfferPage), findsOneWidget);
    expect(w.notifications.active, isEmpty);
    // the server repeats the push while the window is open
    w.push.receive(_offerPush(w, d.uuid));
    await settle(tester);
    expect(w.notifications.active, isEmpty);
    await closeApp(tester, w);
  });

  testWidgets('no window without the offer: the notification stays', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    await work(tester, w);
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    w.server.offline = true;
    w.push.receive(_offerPush(w, d.uuid));
    await settle(tester);
    expect(find.byType(OfferPage), findsNothing);
    expect(
      w.notifications.active.values.single.channelId,
      CourierPlatform.offersChannelId,
    );
    await closeApp(tester, w);
  });

  testWidgets('a tapped notification opens the offer once, not twice', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone();
    final FakeDelivery d = w.server.addDelivery(state: 'offered');
    w.push.initialMessage = _offerPush(w, d.uuid);
    await work(tester, w);
    expect(find.byType(OrderDetailPage), findsOneWidget);
    expect(find.byType(OfferPage), findsNothing);
    expect(byKey('offer-accept'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('nothing opens on the phone the shift has left', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = phone(shift: false)
      ..openShift(sardor, 'another-phone');
    w.server.addDelivery(state: 'offered');
    await work(tester, w);
    expect(find.byType(OfferPage), findsNothing);
    await closeApp(tester, w);
  });
}
