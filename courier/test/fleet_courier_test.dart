import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/alerts/offer_page.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/fake_location_tracker.dart';
import 'package:rizqim_courier/src/platform/permission_flow.dart';
import 'package:rizqim_courier/src/shell/session_controller.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

/// The app of RIZQIM's own courier (docs/PHASE8_COURIERS_PLAN.md, stage 2): a person without a store.
PhoneWorld _phone({
  bool shift = true,
  bool approved = true,
  bool timers = false,
  bool onboarded = true,
  AppLanguage language = AppLanguage.uz,
}) =>
    PhoneWorld(timers: timers, onboarded: onboarded, language: language)
      ..addRizqim(shift: shift, approved: approved);

FakeDelivery _order(
  PhoneWorld w, {
  String store = 'Rizqim Burger',
  String state = 'offered',
}) => w.server.addDelivery(
  courierId: rizqim,
  state: state,
  storeName: store,
  earning: '12800.00',
  confirmation: 'none',
);

Future<void> _signInWithCode(WidgetTester tester) async {
  await tester.enterText(byKey('login-phone'), '901234567');
  await tapKey(tester, 'login-send');
  await tester.enterText(byKey('login-code'), '123456');
  await settle(tester);
  if (byKey('login-verify').evaluate().isNotEmpty) {
    await tapKey(tester, 'login-verify');
  }
}

Future<void> _pass(WidgetTester tester, PhoneWorld w, int seconds) async {
  for (var i = 0; i < seconds; i++) {
    w.server.advance(const Duration(seconds: 1));
    await tester.pump(const Duration(seconds: 1));
  }
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  group('signing in', () {
    testWidgets('a store account and a RIZQIM account on one number', (
      WidgetTester tester,
    ) async {
      final PhoneWorld w = _phone(shift: false);
      w.login.accounts = <int>[sardor, rizqim];
      await pumpApp(tester, w);
      await _signInWithCode(tester);
      expect(w.login.sent.last['fleet'], isTrue);
      expect(find.text('Oqtepa Lavash'), findsOneWidget);
      expect(find.text('RIZQIM kuryeri'), findsOneWidget);
      // There is no store to ask about
      expect(find.text(say(w, 'login.account.title')), findsNothing);
      expect(find.text(say(w, 'login.account.title.fleet')), findsOneWidget);
      await tapKey(tester, 'login-account-$rizqim');
      expect(w.store.isFleet, isTrue);
      expect(byKey('nav-/orders'), findsOneWidget);
      await closeApp(tester, w);
    });
  });

  testWidgets('not approved: one page with the server\'s words; approved, '
      '"check again" opens the work', (WidgetTester tester) async {
    final PhoneWorld w = _phone(
      shift: false,
      approved: false,
      onboarded: false,
    );
    await work(tester, w, courier: rizqim);
    expect(
      find.text("Arizangiz ko'rib chiqilmoqda. Tasdiqlangach xabar beramiz."),
      findsOneWidget,
    );
    expect(byKey('nav-/orders'), findsNothing);
    expect(byKey('onboarding-done'), findsNothing);
    await tapKey(tester, 'approval-retry');
    expect(byKey('approval-retry'), findsOneWidget);
    w.server.couriers[rizqim]!.approved = true;
    await tapKey(tester, 'approval-retry');
    expect(byKey('approval-retry'), findsNothing);
    // Now the permissions are explained
    expect(byKey('onboarding-done'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('the location is neither explained nor asked for, no cash '
      'section, earnings in its place', (WidgetTester tester) async {
    final PhoneWorld w = _phone(shift: false, onboarded: false);
    await work(tester, w, courier: rizqim);
    expect(byKey('onboarding-notifications'), findsOneWidget);
    expect(find.textContaining('ikkita narsa'), findsOneWidget);
    expect(byKey('onboarding-battery'), findsOneWidget);
    expect(byKey('onboarding-location'), findsNothing);
    await tapKey(tester, 'onboarding-done');
    expect(byKey('nav-/cash'), findsNothing);
    expect(byKey('nav-/earnings'), findsOneWidget);
    await tapKey(tester, 'nav-/shift');
    await tapKey(tester, 'shift-start');
    expect(w.store.onShift, isTrue);
    expect(byKey('shift-location-on'), findsNothing);
    expect((w.services.tracker as FakeLocationTracker).starts, isEmpty);
    expect(w.platform.permissions.kinds, <PermissionKind>[
      PermissionKind.notifications,
      PermissionKind.battery,
    ]);
    await tapKey(tester, 'shell-settings');
    expect(find.text('RIZQIM kuryeri'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('no channel and no push: the list is asked for every 15 s, the '
      'offer opens, rings and counts down', (WidgetTester tester) async {
    final PhoneWorld w = _phone(timers: true);
    await work(tester, w, courier: rizqim);
    final FakeDelivery d = _order(w);
    expect(find.byType(OfferPage), findsNothing);
    await _pass(tester, w, 16);
    await settle(tester);
    expect(find.byType(OfferPage), findsOneWidget);
    expect(device(w).ringing, isTrue);
    final String first = tester.widget<Text>(byKey('offer-countdown')).data!;
    expect(first, matches(RegExp(r'^0:(2|3|4)\d$')));
    await _pass(tester, w, 5);
    expect(tester.widget<Text>(byKey('offer-countdown')).data, isNot(first));
    await _pass(tester, w, 40);
    await settle(tester);
    expect(byKey('offer-accept'), findsNothing);
    expect(device(w).ringing, isFalse);
    expect(d.state, 'offered');
    await closeApp(tester, w);
  });

  testWidgets('whose food it is and what it brings: on the offer, the pick-up '
      'step, the card and in the history', (WidgetTester tester) async {
    final PhoneWorld w = _phone();
    await work(tester, w, courier: rizqim);
    final FakeDelivery d = _order(w, store: 'Somsa uyi');
    await reread(tester, w);
    expect(
      tester.widget<Text>(byKey('offer-store')).style!.fontSize,
      greaterThanOrEqualTo(28),
    );
    expect(find.text('Somsa uyi'), findsOneWidget);
    expect(find.textContaining('Chilonzor filiali'), findsOneWidget);
    expect(find.textContaining('12\u00a0800'), findsOneWidget);
    await tester.pump(const Duration(seconds: 1));
    await tapKey(tester, 'offer-accept');
    // Where to go: the name, the address, the phone
    expect(byKey('detail-store'), findsOneWidget);
    expect(find.text('Somsa uyi'), findsOneWidget);
    expect(find.text('Chilonzor 9-kvartal, 12-uy'), findsOneWidget);
    expect(byKey('detail-call-store'), findsOneWidget);
    await tester.binding.handlePopRoute();
    await settle(tester);
    expect(
      find.descendant(
        of: byKey('orders-tile-${d.uuid}'),
        matching: find.text('Somsa uyi'),
      ),
      findsOneWidget,
    );
    expect(
      find.descendant(
        of: byKey('orders-tile-${d.uuid}'),
        matching: find.textContaining('12\u00a0800'),
      ),
      findsOneWidget,
    );
    await tapKey(tester, 'orders-tile-${d.uuid}');
    await tapKey(tester, 'detail-main');
    await tapKey(tester, 'detail-main');
    await tapKey(tester, 'detail-main');
    // No cash step at the door
    expect(find.textContaining(say(w, 'orders.money.collect')), findsNothing);
    await tapKey(tester, 'confirm-yes');
    expect(d.state, 'delivered');
    expect(byKey('detail-earned'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('the earnings section: the server\'s sums, read again when it '
      'is opened, no word of cash', (WidgetTester tester) async {
    final PhoneWorld w = _phone();
    final FakeDelivery d = _order(w, state: 'at_customer');
    await work(tester, w, courier: rizqim);
    expect(w.count('/earnings'), 0);
    await tapKey(tester, 'nav-/earnings');
    expect(byKey('earnings-empty'), findsOneWidget);
    await tapKey(tester, 'nav-/orders');
    w.store.delivered(d.uuid, cashCollected: false).ignore();
    await settle(tester);
    await tapKey(tester, 'nav-/earnings');
    expect(
      tester.widget<Text>(byKey('earnings-total')).data,
      contains('12\u00a0800'),
    );
    expect(find.textContaining("To'langan: 0"), findsOneWidget);
    expect(find.textContaining("To'lanmagan: 12\u00a0800"), findsOneWidget);
    // A server that does not say: no lines
    w.server.couriers[rizqim]!.paid = null;
    await tapKey(tester, 'nav-/orders');
    await tapKey(tester, 'nav-/earnings');
    expect(byKey('earnings-total'), findsOneWidget);
    expect(byKey('earnings-paid'), findsNothing);
    expect(byKey('earnings-unpaid'), findsNothing);
    expect(find.textContaining('naqd'), findsNothing);
    expect(byKey('earnings-no-pay'), findsNothing);
    expect(find.byType(AppBar), findsOneWidget);
    await closeApp(tester, w);
  });

  for (final (AppLanguage language, String words) in <(AppLanguage, String)>[
    (AppLanguage.uz, 'Bu buyurtma endi sizda emas. Ovqatni olmang.'),
    (AppLanguage.ru, 'Этот заказ больше не ваш. Не забирайте еду.'),
  ]) {
    testWidgets('"Oldim" of an order that fell to its store: do not take the '
        'food (${language.code})', (WidgetTester tester) async {
      final PhoneWorld w = _phone(language: language);
      final FakeDelivery d = _order(w, state: 'accepted');
      await work(tester, w, courier: rizqim);
      await tapKey(tester, 'orders-tile-${d.uuid}');
      w.server.release(d.uuid);
      await tapKey(tester, 'detail-main');
      expect(find.text(words), findsOneWidget);
      expect(byKey('detail-gone'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await settle(tester);
      expect(byKey('orders-tile-${d.uuid}'), findsNothing);
      expect(find.text(words), findsOneWidget);
      await tapKey(tester, 'issue-ok-${w.store.issues.single.opId}');
      expect(find.text(words), findsNothing);
      await closeApp(tester, w);
    });
  }

  for (final (AppLanguage language, String late, String unpaid)
      in <(AppLanguage, String, String)>[
        (
          AppLanguage.uz,
          "Bu buyurtma endi sizda emas. Ovqat qo'lingizda bo'lsa, restoranga qo'ng'iroq qiling.",
          "Buyurtma to'lovi bekor bo'lgan. Olib ketmang.",
        ),
        (
          AppLanguage.ru,
          'Этот заказ больше не ваш. Если еда у вас, позвоните в заведение.',
          'Оплата заказа отменена. Не забирайте еду.',
        ),
      ]) {
    testWidgets('"Oldim" refused with the food in hand, and for the payment: '
        'each says its own (${language.code})', (WidgetTester tester) async {
      final PhoneWorld w = _phone(language: language);
      final FakeDelivery d = _order(w, state: 'accepted');
      await work(tester, w, courier: rizqim);
      w.server
        ..offline = true
        ..release(d.uuid);
      await tapKey(tester, 'orders-tile-${d.uuid}');
      await later(tester, w, const Duration(minutes: 1));
      await tapKey(tester, 'detail-main');
      await later(tester, w, const Duration(minutes: 1));
      await reconnect(tester, w);
      w.store.syncNow().ignore();
      await settle(tester);
      await tester.binding.handlePopRoute();
      await settle(tester);
      expect(find.text(late), findsOneWidget);
      await tapKey(tester, 'issue-ok-${w.store.issues.single.opId}');

      final FakeDelivery second = _order(w, state: 'accepted')..unpaid = true;
      await reread(tester, w);
      await tapKey(tester, 'orders-tile-${second.uuid}');
      await tapKey(tester, 'detail-main');
      expect(find.text(unpaid), findsOneWidget);
      await closeApp(tester, w);
    });
  }

  testWidgets('blocked by RIZQIM with an "Oldim" that is refused: the refusal '
      'first, then the page', (WidgetTester tester) async {
    for (final bool ended in <bool>[false, true]) {
      final PhoneWorld w = _phone();
      final FakeDelivery d = _order(w, state: 'accepted');
      await work(tester, w, courier: rizqim);
      w.server.offline = true;
      w.server.block(rizqim);
      await tapKey(tester, 'orders-tile-${d.uuid}');
      await later(tester, w, const Duration(minutes: 1));
      await tapKey(tester, 'detail-main');
      await reconnect(tester, w);
      w.store.syncNow().ignore();
      await settle(tester);
      await tester.binding.handlePopRoute();
      await settle(tester);
      if (ended) {
        await later(tester, w, const Duration(hours: 1));
        await reread(tester, w);
        expect(w.session.phase, SessionPhase.signedOut);
      }
      expect(find.textContaining("Ovqat qo'lingizda bo'lsa"), findsOneWidget);
      expect(find.text('Hisobingiz bloklangan'), findsNothing);
      expect(byKey('nav-/orders'), findsNothing);
      await tapKey(tester, 'issue-ok-${w.session.unreadRefusals.single.opId}');
      expect(find.text('Hisobingiz bloklangan'), findsOneWidget);
      await closeApp(tester, w);
    }
  });

  testWidgets('blocked by RIZQIM, an action waits: no sign-out in the '
      'settings, and why', (WidgetTester tester) async {
    final PhoneWorld w = _phone();
    final FakeDelivery d = _order(w, state: 'at_customer');
    await work(tester, w, courier: rizqim);
    w.server.offline = true;
    await tapKey(tester, 'orders-tile-${d.uuid}');
    await tapKey(tester, 'detail-main');
    await tapKey(tester, 'confirm-yes');
    await tester.binding.handlePopRoute();
    await settle(tester);
    w.server.block(rizqim);
    w.server
      ..offline = false
      ..lockDelivery(d.uuid, times: 20);
    await reread(tester, w);
    await tapKey(tester, 'shell-settings');
    await tapKey(tester, 'settings-sign-out');
    expect(byKey('sign-out-refused'), findsOneWidget);
    expect(
      find.text(
        "Hisobingiz bloklangan, qayta kira olmaysiz. Hali yuborilmagan yozuvlar: 1 ta. Internetga ulaning va ular yuborilguncha kuting.",
      ),
      findsOneWidget,
    );
    await tapKey(tester, 'sign-out-refused-ok');
    expect(w.session.phase, SessionPhase.active);
    await closeApp(tester, w);
  });

  testWidgets('a kept token without the phone\'s copy: a blocked courier with '
      'food is not shown the page before the list is read', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = _phone();
    final FakeDelivery d = _order(w, state: 'at_customer');
    w.server.override = (o) {
      if (!o.uri.path.endsWith('/deliveries')) return null;
      return const FakeResponse(500, <String, Object?>{});
    };
    await w.giveToken(rizqim);
    w.server.block(rizqim);
    await pumpApp(tester, w);
    expect(w.store.me!.courier.isBlocked, isTrue);
    expect(w.store.deliveries, isEmpty);
    expect(w.session.accountBlocked, isFalse);
    expect(find.text('Hisobingiz bloklangan'), findsNothing);
    expect(byKey('onboarding-done'), findsNothing);
    w.server.override = null;
    await reread(tester, w);
    expect(byKey('orders-tile-${d.uuid}'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('"Oldim" pressed without a connection before the order fell: it '
      'is on the list again', (WidgetTester tester) async {
    final PhoneWorld w = _phone();
    final FakeDelivery d = _order(w, state: 'accepted');
    await work(tester, w, courier: rizqim);
    w.server.offline = true;
    await tapKey(tester, 'orders-tile-${d.uuid}');
    await tapKey(tester, 'detail-main');
    await later(tester, w, const Duration(minutes: 3));
    w.server.release(d.uuid);
    await later(tester, w, const Duration(minutes: 3));
    await reconnect(tester, w);
    w.store.syncNow().ignore();
    await settle(tester);
    expect(d.state, 'picked_up');
    await tester.binding.handlePopRoute();
    await settle(tester);
    expect(byKey('orders-tile-${d.uuid}'), findsOneWidget);
    expect(w.store.issues, isEmpty);
    await closeApp(tester, w);
  });

  testWidgets('blocked with food in hand: it is brought first, then one page '
      'says so', (WidgetTester tester) async {
    final PhoneWorld w = _phone();
    final FakeDelivery d = _order(w, state: 'at_customer');
    await work(tester, w, courier: rizqim);
    w.server.block(rizqim);
    await reread(tester, w);
    expect(find.text('Hisobingiz bloklangan'), findsNothing);
    await tapKey(tester, 'orders-tile-${d.uuid}');
    await tapKey(tester, 'detail-main');
    await tapKey(tester, 'confirm-yes');
    expect(d.state, 'delivered');
    await reread(tester, w);
    expect(find.text('Hisobingiz bloklangan'), findsOneWidget);
    expect(find.text('RIZQIM yordamiga murojaat qiling.'), findsOneWidget);
    expect(byKey('login-phone'), findsNothing);
    expect(byKey('nav-/orders'), findsNothing);
    await tapKey(tester, 'account-blocked-leave');
    expect(byKey('login-phone'), findsOneWidget);
    expect(byKey('login-ended'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('blocked, nothing in hand and the session still open: the same '
      'page', (WidgetTester tester) async {
    final PhoneWorld w = _phone(shift: false, onboarded: false);
    w.server.override = (o) {
      if (!o.uri.path.endsWith('/me')) return null;
      final Json data = w.server.fixtures.data('fleet.me');
      (data['courier']! as Json)
        ..['id'] = rizqim
        ..['state'] = 'blocked';
      data['shift'] = null;
      return FakeResponse(200, <String, Object?>{
        'success': true,
        'message': 'OK',
        'data': data,
      });
    };
    await work(tester, w, courier: rizqim);
    expect(find.text('Hisobingiz bloklangan'), findsOneWidget);
    expect(byKey('nav-/orders'), findsNothing);
    expect(byKey('onboarding-done'), findsNothing);
    await tapKey(tester, 'account-blocked-leave');
    expect(byKey('login-phone'), findsOneWidget);
    await closeApp(tester, w);
  });

  for (final AppLanguage language in <AppLanguage>[
    AppLanguage.uz,
    AppLanguage.ru,
  ]) {
    testWidgets('the shift at the store is open: said in plain words '
        '(${language.code})', (WidgetTester tester) async {
      final PhoneWorld w = _phone(shift: false, language: language)
        ..openShift();
      w.server.couriers[rizqim]!.otherAccount = sardor;
      await work(tester, w, courier: rizqim);
      await tapKey(tester, 'nav-/shift');
      await tapKey(tester, 'shift-start');
      expect(find.text(say(w, 'reason.store_shift_open')), findsOneWidget);
      expect(w.store.onShift, isFalse);
      await closeApp(tester, w);
    });
  }

  testWidgets('and to a store\'s own courier: the RIZQIM shift is open', (
    WidgetTester tester,
  ) async {
    final PhoneWorld w = _phone();
    w.server.couriers[sardor]!.otherAccount = rizqim;
    await work(tester, w);
    await tapKey(tester, 'nav-/shift');
    await tapKey(tester, 'shift-start');
    expect(find.text(say(w, 'reason.fleet_shift_open')), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('a store\'s own courier sees what they saw: no store name, the '
      'cash section, the location explained', (WidgetTester tester) async {
    final PhoneWorld w = PhoneWorld()..openShift();
    w.server.keepCash(sardor);
    w.server.addDelivery();
    await work(tester, w);
    expect(byKey('nav-/earnings'), findsNothing);
    expect(byKey('nav-/cash'), findsOneWidget);
    expect(find.text('Rizqim Burger'), findsNothing);
    expect(w.platform.permissions.kinds, PermissionKind.values);
    expect(w.store.session, CourierSession.active);
    await closeApp(tester, w);
  });
}
