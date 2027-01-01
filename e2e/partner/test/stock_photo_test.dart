@Timeout(Duration(minutes: 3))
library;

import 'dart:typed_data';

import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart' show flatJpeg;
import 'package:test/test.dart';

import 'support/stage.dart';

/// "Ombor": the photo of a paper is read by the real worker of the photos, checked, and goes into the stock once.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test(
    'from the photo into the stock once; an order rings meanwhile',
    () async {
      final Shop shop = await stack.shop(branches: 2);
      await stack.photosOn(shop);
      final <int>[first, second] = shop.branches;
      final Person karim = await stack.person(shop, 'Karim', role: 'owner');
      final AppPhone a = await stack.phone(karim);
      final AppPhone b = await stack.phone(karim);
      final AppPhone c = await stack.phone(await stack.person(shop, 'Vali'));
      await until(
        'the tab of all three',
        () => <AppPhone>[a, b, c].every((AppPhone p) => p.data.stockPhotos.on),
      );

      StockDesk watched(AppPhone p) {
        final StockDesk d = p.data.stockPhotos.desk(first);
        addTearDown(d.watch(page: true));
        return d;
      }

      /// The market list: nobody wrote how much of the greens there is.
      void complete(StockDesk d) {
        expect(d.current!.lines, hasLength(5));
        final StockLine greens = d.tally.rows
            .singleWhere((StockRow r) => r.open.isNotEmpty)
            .line;
        d.edit(greens, const LineEdit(quantity: Typed('3')));
        expect(d.tally.open, 0);
      }

      final StockDesk here = watched(a);
      await here.look();
      await here.start(PaperAttempt(<Uint8List>[flatJpeg(800, 600)]));
      // By the desk's own timer: nobody presses anything
      await until('the list', () => here.step == StockStep.check);
      complete(here);
      expect(here.current!.lines.first.lastPrice, isNotNull);

      // The alarm does not wait for the paper, and takes nothing of it
      final String order = await stack.order(shop, branch: first);
      expect((await a.alarm(order)).needsDecision, isTrue);
      await a.data.orders.accept(order).result;
      await a.quiet(order);
      expect(here.tally.open, 0);

      // The same list on the other phone of the person; nobody else's, and of no other branch
      final StockDesk there = watched(b);
      await there.look();
      expect(there.current!.id, here.current!.id);
      complete(there);
      final StockDesk elsewhere = b.data.stockPhotos.desk(second);
      await elsewhere.look();
      expect(elsewhere.step, StockStep.none);
      final StockDesk colleague = watched(c);
      await colleague.look();
      expect(colleague.step, StockStep.none);

      await Future.wait<void>(<Future<void>>[here.apply(), there.apply()]);
      // One of them wrote it, the other is told that it is there
      final StockDesk quicker = here.done == null ? there : here;
      final StockDesk later = quicker == here ? there : here;
      expect(quicker.done, isNotNull);
      expect((later.done, later.step), (null, StockStep.closed));
      expect(later.current!.result!.receiptUuid, quicker.done!.receiptUuid);
      final ReceiptPage made = await a.data.stockPhotos.receipts(first);
      expect(made.receipts.single.lines, hasLength(5));
      expect(made.receipts.single.total, isNotNull);
      expect((await a.data.stockPhotos.receipts(second)).receipts, isEmpty);

      // Who may not see what things cost sees the receipt without it
      final StockReceipt seen = (await c.data.stockPhotos.receipts(first))
          .receipts
          .single;
      expect((seen.lines.length, seen.total), (5, null));
    },
  );
}
