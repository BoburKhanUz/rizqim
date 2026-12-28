import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/features/order_detail/order_sections.dart';
import 'package:rizqim_partner/src/features/orders/order_tile.dart';
import 'package:rizqim_partner/src/features/orders/order_words.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/orders_world.dart';
import 'support/shots.dart';

// The list and an order on the smallest phones, with usual and with twice as large text, in the phone's real font (the
// squares of the test font are twice as wide): nothing overflows and nothing that has to be read is cut.
// PARTNER_SHOTS=<folder> also writes the pictures.

/// The texts under [where] that lose something: more lines than they may have, or a box too low or too narrow.
List<String> cutTexts(WidgetTester tester, Finder where) => <String>[
  for (final RenderObject o in tester.renderObjectList(
    find.descendant(of: where, matching: find.byType(RichText)),
  ))
    if (o is RenderParagraph &&
        (o.didExceedMaxLines ||
            o.getMaxIntrinsicHeight(o.size.width) > o.size.height + 0.5 ||
            o.getMinIntrinsicWidth(double.infinity) > o.size.width + 0.5 &&
                o.maxLines == 1))
      o.text.toPlainText(),
];

void main() {
  setUpAll(loadShotFonts);

  for (final double width in <double>[320, 360]) {
    for (final double scale in <double>[1, 1.3, 2]) {
      for (final AppLanguage language in <AppLanguage>[
        AppLanguage.uz,
        AppLanguage.ru,
      ]) {
        final Size size = Size(width, 640);
        final String kind = '${language.code}_${width.toInt()}x$scale';

        testWidgets('$kind: a tile says everything', (
          WidgetTester tester,
        ) async {
          final OrdersWorld w = OrdersWorld(language: language);
          final FakeStaff courier = w.server.addStaff(
            name: 'Sardor',
            role: 'courier',
            branchId: 12,
          );
          final List<FakeOrder> all = <FakeOrder>[
            w.server.addOrder(
              total: '1285000.00',
              status: OrderStatus.preparing,
            ),
            w.server.addOrder(total: '9000.00', status: OrderStatus.accepted),
            w.server.addOrder(
              total: '12850000.00',
              status: OrderStatus.accepted,
              paymentMethod: 'click',
              paid: false,
            ),
            w.server.addOrder(
              status: OrderStatus.courierAssigned,
              paymentMethod: 'paylov',
            )..courier = courier,
            w.server.addOrder(status: OrderStatus.onTheWay)..courier = courier,
          ];
          // The longest wait there is
          w.server.advance(const Duration(hours: 23, minutes: 59));
          await open(tester, w, size: size, textScale: scale);
          await tapKey(tester, 'orders-tab-active');
          if (shotsFolder != null) await shoot(tester, 'tiles_$kind');
          tester.view.physicalSize = Size(width, 4000);
          await settle(tester);
          expect(tester.takeException(), isNull);
          for (final FakeOrder o in all) {
            final String tile = 'orders-tile-${o.uuid}';
            expect(cutTexts(tester, byKey(tile)), isEmpty);
            expect(textIn(tester, tile), contains(o.shortCode));
            expect(textIn(tester, tile), contains(moneyWord(w.tr, o.total)));
            final PartnerOrder shown = w.data.orders.find(o.uuid)!;
            final Finder payment = find.descendant(
              of: byKey(tile),
              matching: find.textContaining(paymentMethodWord(w.tr, shown)),
            );
            final Finder sum = find.descendant(
              of: byKey(tile),
              matching: find.text(moneyWord(w.tr, o.total)),
            );
            expect(
              tester.getRect(payment).overlaps(tester.getRect(sum)),
              isFalse,
            );
          }
        });

        testWidgets('$kind: an order, and a courier who has to pay in first', (
          WidgetTester tester,
        ) async {
          final OrdersWorld w = OrdersWorld(language: language);
          w.server.stores.values.first.courierApp = true;
          final FakeOrder o = w.server.addOrder(
            total: '1285000.00',
            status: OrderStatus.courierAssigned,
          );
          o.courier = w.server.addStaff(
            name: 'Abdurahmon Xudoyberganov',
            role: 'courier',
            branchId: 12,
          );
          final PartnerFixtures fixtures = PartnerFixtures.courier();
          const String limit = 'order.status.409.cash_limit';
          final Json body = fixtures.response(limit);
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
          await open(tester, w, size: size, textScale: scale);
          await openDetail(tester, o.uuid);
          expect(tester.takeException(), isNull);
          if (shotsFolder != null) await shoot(tester, 'order_$kind');
          // Read down to the end, then pressed: what the server said must be seen, not only be somewhere
          await tester.drag(
            find.byType(SingleChildScrollView).first,
            const Offset(0, -2000),
          );
          await settle(tester);
          if (shotsFolder != null) await shoot(tester, 'order_end_$kind');
          await tester.tap(byKey('detail-step-on_the_way'));
          await settle(tester);
          expect(tester.takeException(), isNull);
          if (shotsFolder != null) await shoot(tester, 'cash_limit_$kind');
          final Rect screen = Offset.zero & size;
          final Rect notice = tester.getRect(byKey('detail-notice'));
          expect(notice.top, inInclusiveRange(0, size.height * 0.7));
          for (final String key in <String>[
            'detail-step-on_the_way',
            'detail-courier',
            'detail-cancel',
          ]) {
            final Rect at = tester.getRect(byKey(key));
            expect(
              screen.contains(at.topLeft) &&
                  screen.contains(at.bottomRight - const Offset(1, 1)),
              isTrue,
              reason: '$key at $at',
            );
          }
          tester.view.physicalSize = Size(width, 5000);
          await settle(tester);
          expect(tester.takeException(), isNull);
          expect(cutTexts(tester, byKey('detail-notice')), isEmpty);
          expect(cutTexts(tester, find.byType(OrderSections)), isEmpty);
          // The sum on one line, also the largest letters of the screen
          final Finder total = find.descendant(
            of: find.byType(OrderSections),
            matching: find.text(moneyWord(w.tr, o.total)),
          );
          for (final RenderParagraph p in tester.renderObjectList(
            find.descendant(of: total, matching: find.byType(RichText)),
          )) {
            expect(
              p
                  .getBoxesForSelection(
                    TextSelection(
                      baseOffset: 0,
                      extentOffset: p.text.toPlainText().length,
                    ),
                  )
                  .map((TextBox b) => b.top.round())
                  .toSet(),
              hasLength(1),
            );
          }
        });
      }
    }
  }

  testWidgets(
    'tiles of different heights: the ones on the screen stay, also when the news came under an open order',
    (WidgetTester tester) async {
      final OrdersWorld w = OrdersWorld();
      final List<FakeOrder> all = <FakeOrder>[
        for (int i = 0; i < 40; i++)
          w.server.addOrder(
            status: OrderStatus.preparing,
            total: i.isEven ? '12850000.00' : '9000.00',
            paymentMethod: 'click',
            paid: false,
          ),
      ];
      await open(tester, w, size: const Size(320, 640));
      await settleLarge(tester);
      await tester.drag(byKey('orders-list-active'), const Offset(0, -1503));
      await settle(tester);
      Map<Key, Rect> tiles() => <Key, Rect>{
        for (final Element e in find.byType(OrderTile).evaluate())
          e.widget.key!: tester.getRect(find.byWidget(e.widget)),
      };
      final Map<Key, Rect> before = tiles();
      expect(
        before.values.map((Rect r) => r.height.round()).toSet(),
        hasLength(2),
      );
      void stays() {
        final Map<Key, Rect> now = tiles();
        int same = 0;
        before.forEach((Key key, Rect at) {
          if (now[key] case final Rect r) {
            expect(r.top, closeTo(at.top, 0.01));
            expect(r.height, closeTo(at.height, 0.01));
            same++;
          }
        });
        expect(same, greaterThan(3));
      }

      w.server
        ..addOrder(status: OrderStatus.accepted, total: '9000.00')
        ..addOrder(status: OrderStatus.accepted, total: '1285000.00')
        ..move(all[39].uuid, OrderStatus.canceled);
      unawaited(w.data.refresh());
      await settleLarge(tester);
      stays();
      // Twice while the list is not on the screen
      await openDetail(tester, all[5].uuid);
      for (int i = 0; i < 2; i++) {
        w.server.addOrder(status: OrderStatus.accepted, total: '1285000.00');
        unawaited(w.data.refresh());
        await settleLarge(tester);
      }
      await back(tester);
      expect(tester.takeException(), isNull);
      stays();
    },
  );
}
