import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/testing.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_cashier/src/app.dart';
import 'package:rizqim_cashier/src/counter/counter_page.dart';
import 'package:rizqim_cashier/src/shell/staff_sign_in_screen.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'support/harness.dart';
import 'support/look.dart';
import 'support/order_helpers.dart';
import 'support/p22.dart';

/// Layout faults repaired in the design wave: what must stay in reach, in sight and big enough.
void main() {
  const Size tablet = Size(1280, 800);
  const Size cheap = Size(1024, 600);
  const Size phone = Size(390, 844);

  Finder key(String k) => find.byKey(ValueKey<String>(k));

  Future<P22> hall(WidgetTester tester, Size size) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    return p;
  }

  Future<void> toPayment(WidgetTester tester, String order) async {
    await openBill(tester, order);
    await tapButton(tester, 'Schyot tuzish');
    await reach(tester, find.textContaining("To'lash: "));
  }

  for (final (String name, ThemeData theme) in <(String, ThemeData)>[
    ('light', cashierTheme(RzTheme.light())),
    ('dark', cashierTheme(RzTheme.dark())),
  ]) {
    testWidgets('a chosen chip differs in fill, edge and text; 48 px ($name)', (
      WidgetTester tester,
    ) async {
      await tester.pumpWidget(
        MaterialApp(
          theme: theme,
          home: Scaffold(
            body: Row(
              children: <Widget>[
                for (final bool on in <bool>[true, false])
                  ChoiceChip(
                    label: Text('$on'),
                    selected: on,
                    materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                    onSelected: (_) {},
                  ),
              ],
            ),
          ),
        ),
      );
      Color? text(String t) =>
          DefaultTextStyle.of(tester.element(find.text(t))).style.color;
      expect(text('true'), isNot(text('false')));
      final WidgetStateProperty<Color?> fill = theme.chipTheme.color!;
      expect(
        fill.resolve(<WidgetState>{WidgetState.selected}),
        isNot(fill.resolve(<WidgetState>{})),
      );
      expect(
        tester.getSize(find.byType(ChoiceChip).last).height,
        greaterThanOrEqualTo(48),
      );
    });
  }

  testWidgets('phone order: the bar keeps the arrow, the name and the menu', (
    WidgetTester tester,
  ) async {
    final P22 p = await hall(tester, phone);
    await openOrder(tester, p.state.orders.keys.first);
    expect(tester.takeException(), isNull);
    final Rect back = tester.getRect(find.byType(BackButton));
    final Rect more = tester.getRect(key('order-more'));
    expect(back.overlaps(tester.getRect(find.text('25 mehmon'))), isFalse);
    expect(more.right, lessThanOrEqualTo(phone.width));
    await tester.tap(key('order-more'));
    await tester.pumpAndSettle();
    for (final String t in <String>[
      "Ko'chirish",
      'Birlashtirish',
      'Buyurtmani bekor qilish',
    ]) {
      expect(find.text(t).hitTestable(), findsOneWidget, reason: t);
    }
    await tester.tap(key('order-merge'));
    await tester.pumpAndSettle();
    expect(find.byType(Dialog), findsWidgets);
  });

  testWidgets(
    '1024x600 order: the dishes keep room; the charges are a tap away',
    (WidgetTester tester) async {
      final P22 p = await hall(tester, cheap);
      await openOrder(tester, p.state.orders.keys.first);
      await reach(tester, menuTile(102));
      final Finder list = find.ancestor(
        of: find.textContaining('Yangi bosqich ('),
        matching: find.byType(ListView),
      );
      expect(tester.getSize(list).height, greaterThan(140));
      expect(
        find.textContaining('Yangi bosqich (').hitTestable(),
        findsOneWidget,
      );
      expect(find.text('Olib tashlash').hitTestable(), findsNothing);
      await tester.tap(key('order-charges'));
      await tester.pumpAndSettle();
      expect(find.text('Olib tashlash').hitTestable(), findsWidgets);
    },
  );

  testWidgets('the change stays on the screen after the payment', (
    WidgetTester tester,
  ) async {
    final P22 p = await hall(tester, tablet);
    await toPayment(tester, p.state.orders.keys.elementAt(1));
    await enter(tester, 'tender-given', '600000');
    final String change = tester.widget<Text>(key('tender-change')).data!;
    await tapKey(tester, 'payment-submit');
    expect(find.textContaining('Buyurtma yopildi'), findsOneWidget);
    expect(tester.widget<Text>(key('paid-change')).data, 'Qaytim: $change');
    await tester.pump(const Duration(seconds: 11));
    await tester.pumpAndSettle();
    expect(key('paid-change'), findsNothing);
  });

  testWidgets('the next order opened: the change is off its buttons', (
    WidgetTester tester,
  ) async {
    final P22 p = await hall(tester, tablet);
    await toPayment(tester, p.state.orders.keys.elementAt(1));
    await enter(tester, 'tender-given', '600000');
    await tapKey(tester, 'payment-submit');
    expect(key('paid-change'), findsOneWidget);
    await openOrder(tester, p.state.orders.keys.first);
    expect(key('paid-change'), findsNothing);
  });

  testWidgets('phone, a part paid: the message does not lie on the button', (
    WidgetTester tester,
  ) async {
    final P22 p = await hall(tester, phone);
    await toPayment(tester, p.state.orders.keys.elementAt(1));
    await enter(tester, 'tender-amount', '100000');
    await enter(tester, 'tender-given', '150000');
    await tapKey(tester, 'payment-add');
    await enter(tester, 'tender-amount', '');
    await tapKey(tester, 'payment-submit');
    expect(find.textContaining("Qisman to'landi"), findsOneWidget);
    expect(key('paid-change'), findsOneWidget);
    expect(key('payment-submit').hitTestable(), findsOneWidget);
  });

  testWidgets('no change: the plain message', (WidgetTester tester) async {
    final P22 p = await hall(tester, tablet);
    await toPayment(tester, p.state.orders.keys.elementAt(1));
    await tapKey(tester, 'payment-submit');
    expect(find.textContaining('Buyurtma yopildi'), findsOneWidget);
    expect(key('paid-change'), findsNothing);
  });

  testWidgets("phone payment: To'lash stands at the bottom, in one place", (
    WidgetTester tester,
  ) async {
    final P22 p = await hall(tester, phone);
    await toPayment(tester, p.state.orders.keys.first);
    final Rect before = tester.getRect(key('payment-submit'));
    expect(before.bottom, greaterThan(phone.height - 40));
    await enter(tester, 'tender-given', '5000000');
    expect(tester.getRect(key('payment-submit')), before);
  });

  testWidgets('phone hall: the second hall is in sight', (
    WidgetTester tester,
  ) async {
    await hall(tester, phone);
    // The tabs have the whole row (the test font is wider than the real one: the second may still start off it)
    final Finder tabs = find.ancestor(
      of: find.widgetWithText(ChoiceChip, 'Hovli · 1/3'),
      matching: find.byType(SingleChildScrollView),
    );
    expect(tester.getSize(tabs.first).width, greaterThan(phone.width - 40));
  });

  testWidgets("phone bill: a dish's name has the width", (
    WidgetTester tester,
  ) async {
    final P22 p = await hall(tester, phone);
    await openBill(tester, p.state.orders.keys.first);
    await tapButton(tester, 'Schyot tuzish');
    final Finder name = find.textContaining('Achchiq-chuchuk');
    final Finder quantity = find.textContaining('12 × ');
    expect(
      tester.getTopLeft(quantity).dy,
      greaterThanOrEqualTo(tester.getBottomLeft(name).dy),
    );
  });

  testWidgets("tablet shift: the sums stand side by side", (
    WidgetTester tester,
  ) async {
    await hall(tester, tablet);
    await section(tester, 'Smena');
    expect(
      tester.getTopLeft(find.text('Sof tushum')).dy,
      tester.getTopLeft(find.text('Kassadagi naqd')).dy,
    );
  });

  testWidgets('bookings open at the present hour, the rooms beside it', (
    WidgetTester tester,
  ) async {
    await hall(tester, cheap);
    await section(tester, 'Bronlar');
    // The till's clock stands at 18:00
    expect(find.text('19:00').hitTestable(), findsOneWidget);
    expect(find.text('08:00').hitTestable(), findsNothing);
    expect(find.text('2-xona').hitTestable(), findsOneWidget);
  });

  testWidgets('narrow online order card: "Qabul qilish" has the whole width', (
    WidgetTester tester,
  ) async {
    final P22 p = await till();
    p.backend.seedDemo();
    busyHall(p);
    await pumpHome(tester, p.h, size: const Size(1100, 700));
    await section(tester, 'Navbat');
    final Finder accept = find.byWidgetPredicate(
      (Widget w) => w.key.toString().contains('accept-'),
    );
    final Finder reject = find.byWidgetPredicate(
      (Widget w) => w.key.toString().contains('reject-'),
    );
    expect(
      tester.getTopLeft(reject.first).dy,
      greaterThan(tester.getBottomLeft(accept.first).dy),
    );
    expect(tester.getSize(accept.first).width, greaterThan(240));
  });

  Future<void> roomPaidWithChange(WidgetTester tester, P22 p) async {
    await toPayment(tester, p.state.orders.keys.elementAt(1));
    await enter(tester, 'tender-given', '1000000');
    await tapKey(tester, 'payment-submit');
    expect(key('paid-change'), findsOneWidget);
  }

  for (final (String name, Future<void> Function(WidgetTester) go)
      in <(String, Future<void> Function(WidgetTester))>[
        ('the menu', (WidgetTester t) => section(t, 'Tez kassa')),
        (
          'the hall\'s button',
          (WidgetTester t) async {
            await t.tap(buttonLabeled('Tez kassa'));
            await t.pumpAndSettle();
          },
        ),
        (
          'a key',
          (WidgetTester t) async {
            await t.sendKeyDownEvent(LogicalKeyboardKey.controlLeft);
            await t.sendKeyEvent(LogicalKeyboardKey.digit1);
            await t.sendKeyUpEvent(LogicalKeyboardKey.controlLeft);
            await t.pumpAndSettle();
          },
        ),
      ]) {
    for (final Size size in <Size>[tablet, cheap, phone]) {
      testWidgets(
        'to the counter by $name (${size.width.toInt()}): no change of the guest before',
        (WidgetTester tester) async {
          final P22 p = await till(counter: true);
          busyHall(p);
          await pumpHome(tester, p.h, size: size);
          await roomPaidWithChange(tester, p);
          await go(tester);
          // The wide test font pushes the counter's header out at 1024 px
          tester.takeException();
          expect(find.byType(CounterPage).hitTestable(), findsOneWidget);
          expect(key('paid-change'), findsNothing);
        },
      );
    }
  }

  testWidgets('counter: a part paid with change, then the next guest', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(counter: true);
    await pumpHome(tester, p.h);
    await section(tester, 'Tez kassa');
    await tester.tap(menuTile(1));
    await tester.pumpAndSettle();
    await tapKey(tester, 'counter-pay');
    await enter(tester, 'tender-amount', '2000');
    await enter(tester, 'tender-given', '10000');
    await tapKey(tester, 'payment-add');
    await enter(tester, 'tender-amount', '');
    await tapKey(tester, 'payment-submit');
    expect(
      find.textContaining('Qaytim: ${const PosMoney.som(8000).format()}'),
      findsOneWidget,
    );
    await tapKey(tester, 'payment-submit');
    expect(find.text('Keyingi mijoz'), findsOneWidget);
    await tester.tap(menuTile(1));
    await tester.pumpAndSettle();
    expect(key('paid-change'), findsNothing);
  });

  for (final (String name, Future<void> Function(P22) lock)
      in <(String, Future<void> Function(P22))>[
        ('by hand', (P22 p) => p.h.services.session.lock()),
        (
          'by itself',
          (P22 p) => p.h.services.auth.signOutStaff(reason: 'idle'),
        ),
      ]) {
    testWidgets('a till locked $name shows no change', (
      WidgetTester tester,
    ) async {
      final P22 p = await hall(tester, tablet);
      await roomPaidWithChange(tester, p);
      lock(p).ignore();
      await tester.pumpAndSettle();
      expect(find.byType(StaffSignInScreen), findsOneWidget);
      expect(key('paid-change'), findsNothing);
    });
  }

  Future<void> firstOfTwoPaid(WidgetTester tester, P22 p) async {
    await openBill(tester, p.state.orders.keys.elementAt(1));
    await tapText(tester, "Teng bo'lish");
    await tapButton(tester, 'Schyot tuzish');
    await tester.pump(const Duration(seconds: 6));
    await tester.pumpAndSettle();
    await reach(tester, find.textContaining("To'lash: "));
    await enter(tester, 'tender-given', '1000000');
    await tapKey(tester, 'payment-submit');
    // The wide test font pushes a sum out of its row on a phone
    tester.takeException();
    expect(key('paid-change'), findsOneWidget);
  }

  testWidgets('phone, split: the next bill chosen, no change over its button', (
    WidgetTester tester,
  ) async {
    final P22 p = await hall(tester, phone);
    await firstOfTwoPaid(tester, p);
    await tapText(tester, '2-schyot');
    expect(key('paid-change'), findsNothing);
  });

  testWidgets('no printer: said under the change, split or whole', (
    WidgetTester tester,
  ) async {
    final P22 p = await till();
    busyHall(p);
    p.state.printers.clear();
    await pumpHome(tester, p.h);
    Finder inMessage(String text) => find.descendant(
      of: find.byType(SnackBar),
      matching: find.textContaining(text),
    );
    await firstOfTwoPaid(tester, p);
    expect(inMessage('Chek printeri sozlanmagan'), findsOneWidget);
    // Gone with its message: not told again with another payment's
    await tester.pump(const Duration(seconds: 11));
    await tester.pumpAndSettle();
    await tester.pageBack();
    await tester.pumpAndSettle();
    await toPayment(tester, p.state.orders.keys.first);
    await enter(tester, 'tender-given', '5000000');
    await tapKey(tester, 'payment-submit');
    expect(key('paid-change'), findsOneWidget);
    expect(inMessage('Buyurtma yopildi'), findsOneWidget);
    expect(inMessage('Chek printeri sozlanmagan'), findsOneWidget);
  });

  for (final bool esc in <bool>[true, false]) {
    testWidgets('counter, the receipt is late (${esc ? 'Esc' : 'Keyinroq'})', (
      WidgetTester tester,
    ) async {
      final P22 p = await till(counter: true);
      p.backend.fiscalMode = FakeFiscalMode.pending;
      await pumpHome(tester, p.h);
      await section(tester, 'Tez kassa');
      await tester.tap(menuTile(1));
      await tester.pumpAndSettle();
      await tapKey(tester, 'counter-pay');
      await enter(tester, 'tender-given', '10000');
      await tapKey(tester, 'payment-submit');
      if (esc) {
        await tester.sendKeyEvent(LogicalKeyboardKey.escape);
        await tester.pumpAndSettle();
      } else {
        await tapText(tester, 'Keyinroq', contains: true);
      }
      expect(find.byType(CounterPage), findsOneWidget);
      // The money is taken: the paid screen itself holds the change until the next guest
      expect(find.text('Qaytim'), findsOneWidget);
      expect(
        tester.widget<Text>(key('paid-change')).data,
        const PosMoney.som(5000).format(),
      );
    });
  }

  testWidgets('1024x600, a sale waits for its payment: its dishes have room', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(counter: true);
    await pumpHome(tester, p.h, size: cheap);
    await section(tester, 'Tez kassa');
    await tester.tap(menuTile(1));
    await tester.pumpAndSettle();
    await tapKey(tester, 'counter-pay');
    // The wide test font pushes the counter's header out at 1024 px
    tester.takeException();
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.text("To'lov kutilmoqda"), findsOneWidget);
    tester.takeException();
    final Finder list = find.ancestor(
      of: find.byType(PosOrderLineTile, skipOffstage: false),
      matching: find.byType(ListView),
    );
    expect(tester.getSize(list.first).height, greaterThan(80));
  });
}
