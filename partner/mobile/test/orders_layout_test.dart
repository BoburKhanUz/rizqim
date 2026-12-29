import 'package:flutter/material.dart';
import 'package:flutter/semantics.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/orders_world.dart';
import 'support/shots.dart';

// Every order screen on a small phone with large text and on a usual one, light and dark, in the three languages:
// nothing overflows, what has to be pressed is on the screen without scrolling, everything that can be pressed is at
// least 48 px and has a name for a screen reader. PARTNER_SHOTS=<folder> also writes a picture of every scene.

class _Scene {
  const _Scene(this.name, this.main, this.play, {this.staffId = 31});

  final String name;

  /// The key that must be within reach at the end; `null`: only text.
  final String? main;
  final Future<void> Function(WidgetTester t, OrdersWorld w) play;
  final int staffId;
}

Future<FakeOrder> _detail(
  WidgetTester t,
  OrdersWorld w, {
  OrderStatus status = OrderStatus.newOrder,
  OrderType type = OrderType.delivery,
  String paymentMethod = 'cash',
  RefundRoute? refund,
  bool courier = false,
}) async {
  final FakeOrder o = w.server.addOrder(
    status: status,
    type: type,
    paymentMethod: paymentMethod,
    refund: refund,
  );
  if (courier) {
    o.courier = w.server.addStaff(
      name: 'Sardor',
      role: 'courier',
      branchId: 12,
    );
  }
  w.server.advance(const Duration(minutes: 3));
  await reread(t, w);
  await openDetail(t, o.uuid);
  return o;
}

final List<_Scene> _scenes = <_Scene>[
  _Scene('list_empty', 'orders-tab-new', (_, _) async {}),
  _Scene('list_new', 'orders-tab-active', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    w.server.addOrder(total: '1285000.00');
    w.server.advance(const Duration(minutes: 7));
    w.server.addOrder(type: OrderType.pickup);
    w.server.advance(const Duration(minutes: 4));
    w.server.addOrder(paymentMethod: 'paylov', status: OrderStatus.newOrder);
    w.server.advance(const Duration(seconds: 20));
    await reread(t, w);
    await tapKey(t, 'orders-tab-new');
  }),
  _Scene('list_active', 'orders-new-bar', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    for (final OrderStatus s in <OrderStatus>[
      OrderStatus.accepted,
      OrderStatus.preparing,
      OrderStatus.ready,
      OrderStatus.onTheWay,
    ]) {
      w.server.addOrder(status: s);
      w.server.advance(const Duration(minutes: 9));
    }
    w.server.addOrder();
    w.server.advance(const Duration(minutes: 2));
    await reread(t, w);
    await tapKey(t, 'orders-tab-active');
  }),
  _Scene('list_elsewhere', 'orders-elsewhere-bar', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    w.server
      ..addBranch(id: 13)
      ..addOrder(branchId: 13)
      ..addOrder(branchId: null)
      ..addOrder(status: OrderStatus.preparing);
    await reread(t, w);
    await tapKey(t, 'orders-tab-new');
    w.data.session.selectBranch(12);
    await settle(t);
  }, staffId: 30),
  _Scene('list_told', 'orders-tab-new', (WidgetTester t, OrdersWorld w) async {
    final FakeOrder o = await _detail(t, w);
    w.server.offline = true;
    await tapKey(t, 'detail-accept');
    await back(t);
    w.server
      ..acceptBy(o.uuid, 32)
      ..offline = false;
    await t.pump(const Duration(seconds: 6));
    await settle(t);
  }),
  _Scene('list_history', 'orders-tab-history', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    w.server.addOrder(status: OrderStatus.delivered);
    final FakeOrder o = w.server.addOrder(paymentMethod: 'paylov');
    w.server.move(o.uuid, OrderStatus.canceled, reason: 'out_of_stock');
    await reread(t, w);
    await tapKey(t, 'orders-tab-history');
  }),
  _Scene('list_failed', null, (WidgetTester t, OrdersWorld w) async {
    w.server.offline = true;
    await tapKey(t, 'orders-tab-history');
  }),
  _Scene('search_refused', 'orders-search-field', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    w.server.addOrder();
    await reread(t, w);
    await tapKey(t, 'orders-search');
    await t.enterText(byKey('orders-search-field'), 'ORD-0-0');
    await t.pump(const Duration(milliseconds: 500));
    await settle(t);
  }),
  _Scene('detail_new', 'detail-accept', (WidgetTester t, OrdersWorld w) async {
    await _detail(t, w);
  }),
  _Scene('detail_accepting', 'detail-accept', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    await _detail(t, w);
    w.server.offline = true;
    await tapKey(t, 'detail-accept');
    await t.pump(const Duration(seconds: 5));
  }),
  _Scene('detail_unknown', 'detail-accept', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    await _detail(t, w);
    w.server.offline = true;
    await tapKey(t, 'detail-accept');
    await t.pump(const Duration(seconds: 62));
    await settle(t);
  }),
  _Scene('detail_by_other', 'detail-step-preparing', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    final FakeOrder o = await _detail(t, w);
    w.server.acceptBy(o.uuid, 32);
    await tapKey(t, 'detail-accept');
  }),
  _Scene('detail_paid_kitchen', 'detail-step-ready', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    await _detail(t, w, status: OrderStatus.preparing, paymentMethod: 'paylov');
  }),
  _Scene('detail_stale', 'detail-notice', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    final FakeOrder o = await _detail(
      t,
      w,
      status: OrderStatus.accepted,
      type: OrderType.pickup,
    );
    w.server
      ..move(o.uuid, OrderStatus.preparing)
      ..move(o.uuid, OrderStatus.ready);
    await tapKey(t, 'detail-step-preparing');
  }),
  _Scene('detail_on_the_way', 'detail-step-delivered', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    await _detail(t, w, status: OrderStatus.onTheWay, courier: true);
  }),
  _Scene('detail_cash_limit', 'detail-step-on_the_way', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    w.server.stores[7]!.courierApp = true;
    final FakeOrder o = await _detail(
      t,
      w,
      status: OrderStatus.courierAssigned,
      courier: true,
    );
    final PartnerFixtures fixtures = PartnerFixtures.courier();
    const String limit = 'order.status.409.cash_limit';
    final Map<String, Object?> body = fixtures.response(limit);
    w.server.override = (dynamic r) =>
        (r.uri.path as String).endsWith('/status')
        ? FakeResponse(fixtures.status(limit), <String, Object?>{
            ...body,
            'data': <String, Object?>{
              ...fixtures.data(limit),
              'assign_first': false,
              'courier_id': o.courier!.id,
            },
          })
        : null;
    await tapKey(t, 'detail-step-on_the_way');
    expect(byKey('detail-notice'), findsOneWidget);
  }),
  _Scene('detail_delivered_ask', 'sure-yes', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    await _detail(t, w, status: OrderStatus.onTheWay, courier: true);
    await tapKey(t, 'detail-step-delivered');
  }),
  _Scene('detail_canceled', null, (WidgetTester t, OrdersWorld w) async {
    final FakeOrder o = await _detail(
      t,
      w,
      status: OrderStatus.accepted,
      paymentMethod: 'click',
      refund: RefundRoute.storeOwn,
    );
    w.server.move(o.uuid, OrderStatus.canceled, reason: 'out_of_stock');
    await reread(t, w);
  }),
  _Scene('detail_gone', null, (WidgetTester t, OrdersWorld w) async {
    final FakeOrder o = await _detail(t, w);
    w.server.orders.remove(o.uuid);
    await reread(t, w);
  }),
  _Scene('cancel_paid', 'cancel-hold', (WidgetTester t, OrdersWorld w) async {
    await _detail(t, w, status: OrderStatus.accepted, paymentMethod: 'paylov');
    await tapKey(t, 'detail-cancel');
    await tapKey(t, 'cancel-reason-out_of_stock');
  }),
  _Scene('cancel_store_own', 'cancel-hold', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    await _detail(
      t,
      w,
      status: OrderStatus.accepted,
      paymentMethod: 'click',
      refund: RefundRoute.storeOwn,
    );
    await tapKey(t, 'detail-cancel');
  }),
  _Scene('reject_unpaid', 'cancel-send', (WidgetTester t, OrdersWorld w) async {
    await _detail(t, w);
    await tapKey(t, 'detail-reject');
    await tapKey(t, 'cancel-reason-other');
  }),
  _Scene('reject_ask', 'sure-yes', (WidgetTester t, OrdersWorld w) async {
    await _detail(t, w);
    await tapKey(t, 'detail-reject');
    await tapKey(t, 'cancel-reason-store_closed');
    await tapKey(t, 'cancel-send');
  }),
  _Scene('cancel_keyboard', 'cancel-send', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    await _detail(t, w);
    await tapKey(t, 'detail-reject');
    await tapKey(t, 'cancel-reason-other');
    t.view.viewInsets = const FakeViewPadding(bottom: 260);
    addTearDown(t.view.resetViewInsets);
    await t.showKeyboard(byKey('cancel-note'));
    await settle(t);
  }),
  _Scene('cancel_keyboard_paid', 'cancel-keyboard-done', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    await _detail(t, w, status: OrderStatus.accepted, paymentMethod: 'paylov');
    await tapKey(t, 'detail-cancel');
    await tapKey(t, 'cancel-reason-other');
    t.view.viewInsets = const FakeViewPadding(bottom: 260);
    addTearDown(t.view.resetViewInsets);
    await t.showKeyboard(byKey('cancel-note'));
    await settle(t);
  }),
  _Scene('cancel_paid_meanwhile', 'cancel-hold', (
    WidgetTester t,
    OrdersWorld w,
  ) async {
    final FakeOrder o = w.server.addOrder(
      paymentMethod: 'click',
      paid: false,
      refund: RefundRoute.storeOwn,
    );
    await reread(t, w);
    await openDetail(t, o.uuid);
    await tapKey(t, 'detail-reject');
    await tapKey(t, 'cancel-reason-out_of_stock');
    await tapKey(t, 'cancel-send');
    o
      ..paymentStatus = 'paid'
      ..updatedAt = w.server.now.add(const Duration(seconds: 1));
    w.server.markChanged();
    await tapKey(t, 'sure-yes');
  }),
  _Scene('courier', 'courier-send', (WidgetTester t, OrdersWorld w) async {
    await _detail(t, w, status: OrderStatus.courierAssigned, courier: true);
    await tapKey(t, 'detail-courier');
    await tapKey(t, 'courier-row-31');
  }),
];

void main() {
  setUpAll(() async {
    if (shotsFolder != null) await loadShotFonts();
  });

  for (final (String kind, Size size, double scale) in <(String, Size, double)>[
    ('360', const Size(360, 640), 1.3),
    ('412', const Size(412, 860), 1),
    // The smallest phones, and twice as large text on them
    ('320', const Size(320, 640), 1),
    ('320x2', const Size(320, 640), 2),
    ('360x2', const Size(360, 640), 2),
  ]) {
    for (final (AppLanguage language, ThemeMode mode)
        in <(AppLanguage, ThemeMode)>[
          (AppLanguage.uz, ThemeMode.light),
          (AppLanguage.ru, ThemeMode.dark),
          (AppLanguage.en, ThemeMode.light),
        ]) {
      final bool small = !<String>['360', '412'].contains(kind);
      if (small && language == AppLanguage.en) continue;
      for (final _Scene scene in _scenes) {
        // The pages that change an order have few words
        if (small && !scene.name.startsWith(RegExp('list|detail'))) continue;
        testWidgets('$kind ${language.code} ${mode.name} ${scene.name}', (
          WidgetTester tester,
        ) async {
          final SemanticsHandle semantics = tester.ensureSemantics();
          final OrdersWorld w = OrdersWorld(
            language: language,
            staffId: scene.staffId,
          );
          await open(tester, w, size: size, textScale: scale, themeMode: mode);
          await scene.play(tester, w);
          await tester.pump(const Duration(milliseconds: 700));
          expect(tester.takeException(), isNull);
          if (shotsFolder != null) {
            await shoot(tester, '${scene.name}_${language.code}_$kind');
          } else {
            final String? main = scene.main;
            if (main != null) {
              // Within reach without scrolling, over the keyboard
              final Rect at = tester.getRect(byKey(main));
              final Rect screen =
                  Offset.zero &
                  Size(size.width, size.height - tester.view.viewInsets.bottom);
              expect(
                screen.contains(at.topLeft) &&
                    screen.contains(at.bottomRight - const Offset(1, 1)),
                isTrue,
                reason: '$main at $at',
              );
            }
            // On a page long enough: a row half under the edge of a list is not a small button
            tester.view
              ..resetViewInsets()
              ..physicalSize = Size(size.width, 2400);
            await settle(tester);
            expect(tester.takeException(), isNull);
            await expectLater(
              tester,
              meetsGuideline(androidTapTargetGuideline),
            );
            await expectLater(
              tester,
              meetsGuideline(labeledTapTargetGuideline),
            );
            // Not with large text or on the smallest phone: the squares of the test font, squeezed into a tab, leave
            // nothing to measure
            if (scale == 1 && !small) {
              await expectLater(tester, meetsGuideline(textContrastGuideline));
            }
          }
          // The last timers of an accept that still runs
          w.server.offline = false;
          await tester.pump(const Duration(seconds: 10));
          semantics.dispose();
        });
      }
    }
  }
}
