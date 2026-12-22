import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_cashier/src/counter/counter_page.dart';
import 'package:rizqim_cashier/src/features/billing/billing_page.dart';
import 'package:rizqim_cashier/src/features/billing/payment_page.dart';
import 'package:rizqim_cashier/src/features/floor/floor_page.dart';
import 'package:rizqim_cashier/src/features/order/order_page.dart';
import 'package:rizqim_cashier/src/features/queue/queue_page.dart';
import 'package:rizqim_cashier/src/shell/staff_sign_in_screen.dart';

import 'support/counter.dart';
import 'support/harness.dart';
import 'support/order_helpers.dart';
import 'support/p22.dart';

/// U-3: klaviatura tugmalari (design "Keyboard shortcuts in the cashier").
void main() {
  Future<void> press(WidgetTester tester, LogicalKeyboardKey key) async {
    await tester.sendKeyEvent(key);
    await tester.pumpAndSettle();
  }

  Future<void> chord(WidgetTester tester, LogicalKeyboardKey key) async {
    await tester.sendKeyDownEvent(LogicalKeyboardKey.controlLeft);
    await tester.sendKeyEvent(key);
    await tester.sendKeyUpEvent(LogicalKeyboardKey.controlLeft);
    await tester.pumpAndSettle();
  }

  /// A keyboard scanner: the characters and its suffix with no pause between them.
  Future<void> scan(
    WidgetTester tester,
    String code, {
    LogicalKeyboardKey suffix = LogicalKeyboardKey.enter,
  }) async {
    for (final String ch in code.split('')) {
      await tester.sendKeyEvent(
        LogicalKeyboardKey(ch.codeUnitAt(0)),
        character: ch,
      );
    }
    await tester.sendKeyEvent(suffix);
    await tester.pumpAndSettle();
  }

  Future<P22> osh() async {
    final SyncStore store = await SyncStore.open(MemorySyncStorage());
    final P22 p = P22(offlineStore: store);
    p.state.format = formatBlock();
    seedCounterMenu(p.state);
    p.state.openShift();
    FakeQueueBackend(p);
    return p;
  }

  int payments(P22 p) => p.backend.bills.values
      .expand((List<Map<String, Object?>> b) => b)
      .fold(
        0,
        (int s, Map<String, Object?> b) =>
            s + (b['payments']! as List<Object?>).length,
      );

  Finder search() => find.widgetWithText(TextField, 'Taom qidirish');

  bool focused(WidgetTester tester, Finder field) => tester
      .widget<EditableText>(
        find.descendant(of: field, matching: find.byType(EditableText)),
      )
      .focusNode
      .hasFocus;

  testWidgets(
    'counter: F2 search, F8 only opens the payment, Ctrl+Enter pays once, F4 next customer; Enter and a scan never pay',
    (WidgetTester tester) async {
      final P22 p = await osh();
      await pumpHome(tester, p.h);
      expect(find.byType(CounterPage), findsOneWidget);

      // Nothing to pay, nothing to start again
      await press(tester, LogicalKeyboardKey.f8);
      await press(tester, LogicalKeyboardKey.f4);
      expect(find.byType(PaymentPage), findsNothing);

      await press(tester, LogicalKeyboardKey.f2);
      expect(focused(tester, search()), isTrue);

      await tester.tap(menuTile(oshId));
      await tester.pumpAndSettle();
      // F6, F7, F9 and F5 belong to other pages; plain Enter opens nothing
      for (final LogicalKeyboardKey k in <LogicalKeyboardKey>[
        LogicalKeyboardKey.f5,
        LogicalKeyboardKey.f6,
        LogicalKeyboardKey.f7,
        LogicalKeyboardKey.f9,
        LogicalKeyboardKey.enter,
      ]) {
        await press(tester, k);
      }
      await chord(tester, LogicalKeyboardKey.enter);
      expect(find.byType(PaymentPage), findsNothing);
      expect(p.state.orders, isEmpty);

      await press(tester, LogicalKeyboardKey.f8);
      expect(find.byType(PaymentPage), findsOneWidget);
      expect(payments(p), 0);

      await press(tester, LogicalKeyboardKey.enter);
      await press(tester, LogicalKeyboardKey.numpadEnter);
      await scan(tester, '4780000000017');
      // a short burst is not swallowed by the listener: still no payment
      await scan(tester, '12');
      expect(payments(p), 0);
      // a burst with a function-key suffix fires nothing
      await scan(tester, '4780000000017', suffix: LogicalKeyboardKey.f7);
      expect(
        tester
            .widget<ChoiceChip>(find.widgetWithText(ChoiceChip, 'Naqd'))
            .selected,
        isTrue,
      );
      // F-keys pick only
      await tester.runAsync(
        () => Future<void>.delayed(const Duration(milliseconds: 120)),
      );
      await press(tester, LogicalKeyboardKey.f7);
      expect(
        tester
            .widget<ChoiceChip>(find.widgetWithText(ChoiceChip, 'Karta'))
            .selected,
        isTrue,
      );
      await press(tester, LogicalKeyboardKey.f6);
      expect(payments(p), 0);

      // Twice before a frame: one payment
      await tester.sendKeyDownEvent(LogicalKeyboardKey.controlLeft);
      await tester.sendKeyEvent(LogicalKeyboardKey.enter);
      await tester.sendKeyEvent(LogicalKeyboardKey.enter);
      await tester.sendKeyUpEvent(LogicalKeyboardKey.controlLeft);
      await tester.pumpAndSettle();
      expect(payments(p), 1);
      expect(find.byType(PaymentPage), findsNothing);

      await press(tester, LogicalKeyboardKey.f4);
      expect(find.text("Savat bo'sh"), findsOneWidget);
    },
  );

  testWidgets(
    'counter cart: arrows and Ctrl keys change the selected line; Ctrl+Delete in a field removes none; Ctrl+N asks',
    (WidgetTester tester) async {
      final P22 p = await osh();
      await pumpHome(tester, p.h);
      await tester.tap(menuTile(oshId));
      await tester.pumpAndSettle();
      await tester.tap(menuTile(somsaId));
      await tester.pumpAndSettle();

      // The cart does not hold the focus: its keys do nothing
      await chord(tester, LogicalKeyboardKey.delete);
      expect(find.text(som(43000)), findsWidgets);

      await tester.tap(find.text('Osh porsiya').last);
      await tester.pumpAndSettle();
      await chord(tester, LogicalKeyboardKey.numpadAdd);
      expect(find.text(som(78000)), findsWidgets);
      await chord(tester, LogicalKeyboardKey.minus);
      expect(find.text(som(43000)), findsWidgets);
      await press(tester, LogicalKeyboardKey.arrowDown);
      await chord(tester, LogicalKeyboardKey.equal);
      expect(find.text(som(51000)), findsWidgets);
      await press(tester, LogicalKeyboardKey.arrowUp);
      await chord(tester, LogicalKeyboardKey.delete);
      expect(find.text(som(16000)), findsWidgets);

      // In a text field Ctrl+Delete edits the text
      await press(tester, LogicalKeyboardKey.f2);
      await tester.enterText(search(), 'som');
      await tester.pumpAndSettle();
      await chord(tester, LogicalKeyboardKey.delete);
      expect(find.text(som(16000)), findsWidgets);
      await chord(tester, LogicalKeyboardKey.keyN);
      expect(find.text('Savat tozalansinmi?'), findsOneWidget);
      // No page key under the dialog; Esc closes it
      await press(tester, LogicalKeyboardKey.f8);
      expect(find.byType(PaymentPage), findsNothing);
      await press(tester, LogicalKeyboardKey.escape);
      expect(find.text('Savat tozalansinmi?'), findsNothing);
      expect(find.text(som(16000)), findsWidgets);
      await chord(tester, LogicalKeyboardKey.keyN);
      await tester.tap(find.text('Tozalash').last);
      await tester.pumpAndSettle();
      expect(find.text("Savat bo'sh"), findsOneWidget);

      await press(tester, LogicalKeyboardKey.f2);
      await press(tester, LogicalKeyboardKey.f8);
      expect(find.byType(PaymentPage), findsNothing);
    },
  );

  testWidgets(
    'shell: Ctrl+digit and F3 switch sections, a hidden section fires nothing, F1 lists the keys, Ctrl+L locks',
    (WidgetTester tester) async {
      final P22 p = await osh();
      await pumpHome(tester, p.h);
      await tester.tap(menuTile(oshId));
      await tester.pumpAndSettle();
      await press(tester, LogicalKeyboardKey.f2);

      await chord(tester, LogicalKeyboardKey.digit3);
      expect(find.byType(QueuePage), findsOneWidget);
      // The counter is hidden now: its keys are dead
      await press(tester, LogicalKeyboardKey.f8);
      expect(find.byType(PaymentPage), findsNothing);
      expect(p.state.orders, isEmpty);

      // F3: the hall; Ctrl+1: the first section again
      await press(tester, LogicalKeyboardKey.f3);
      expect(find.byType(FloorPage), findsOneWidget);
      expect(find.byType(CounterPage), findsNothing);
      await chord(tester, LogicalKeyboardKey.digit1);
      expect(find.byType(CounterPage), findsOneWidget);

      await press(tester, LogicalKeyboardKey.f1);
      expect(find.byType(ShortcutHelpDialog), findsOneWidget);
      await press(tester, LogicalKeyboardKey.f8);
      expect(find.byType(PaymentPage), findsNothing);
      await press(tester, LogicalKeyboardKey.escape);
      expect(find.byType(ShortcutHelpDialog), findsNothing);
      await chord(tester, LogicalKeyboardKey.slash);
      expect(find.byType(ShortcutHelpDialog), findsOneWidget);
      await press(tester, LogicalKeyboardKey.escape);

      // The shown page took the focus back
      await press(tester, LogicalKeyboardKey.f8);
      expect(find.byType(PaymentPage), findsOneWidget);
      await chord(tester, LogicalKeyboardKey.keyL);
      expect(find.byType(StaffSignInScreen), findsOneWidget);
      expect(find.byType(PaymentPage), findsNothing);
    },
  );

  testWidgets(
    'hall: F3, order F2 / F5 / F8, billing F9 / F8, payment Esc asks when a part is added, Esc goes back',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      final String uuid = p.state.seedOrder(tableId: 1, guests: 3);
      await pumpHome(tester, p.h);
      expect(find.byType(FloorPage), findsOneWidget);
      // Keys of other pages do nothing on the hall
      for (final LogicalKeyboardKey k in <LogicalKeyboardKey>[
        LogicalKeyboardKey.f2,
        LogicalKeyboardKey.f4,
        LogicalKeyboardKey.f8,
        LogicalKeyboardKey.f9,
      ]) {
        await press(tester, k);
      }
      expect(find.byType(FloorPage), findsOneWidget);
      expect(find.byType(OrderPage), findsNothing);

      await openPlace(tester, '1-xona');
      await press(tester, LogicalKeyboardKey.f2);
      expect(focused(tester, search()), isTrue);

      // Nothing held: F5 does nothing
      await press(tester, LogicalKeyboardKey.f5);
      await tester.tap(menuTile(2));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Ushlab turish').last);
      await tester.pumpAndSettle();
      await tester.tap(sendButton);
      await tester.pumpAndSettle();
      expect(find.text('Ushlab turilgan: 1 ta taom'), findsOneWidget);
      await press(tester, LogicalKeyboardKey.f5);
      expect(find.textContaining('Ushlab turilgan'), findsNothing);

      // F8 works with the search field focused
      await press(tester, LogicalKeyboardKey.f2);
      expect(focused(tester, search()), isTrue);
      await press(tester, LogicalKeyboardKey.f8);
      expect(find.byType(BillingPage), findsOneWidget);
      // No bill yet: F8 and F9 do nothing
      await press(tester, LogicalKeyboardKey.f8);
      await press(tester, LogicalKeyboardKey.f9);
      expect(find.byType(PaymentPage), findsNothing);
      expect(p.receipts, isEmpty);
      await tapButton(tester, 'Schyot tuzish');

      final int before = p.receipts.length;
      await press(tester, LogicalKeyboardKey.f9);
      expect(p.receipts.length, before + 1);
      await press(tester, LogicalKeyboardKey.f8);
      expect(find.byType(PaymentPage), findsOneWidget);

      await tester.enterText(
        find.byKey(const ValueKey<String>('tender-amount')),
        '10000',
      );
      await tester.pumpAndSettle();
      await tapKey(tester, 'payment-add');
      await press(tester, LogicalKeyboardKey.escape);
      expect(find.text("To'lov boshlangan"), findsOneWidget);
      await press(tester, LogicalKeyboardKey.escape);
      expect(find.byType(PaymentPage), findsOneWidget);
      await press(tester, LogicalKeyboardKey.escape);
      await tester.tap(find.text('Chiqish').last);
      await tester.pumpAndSettle();
      expect(find.byType(PaymentPage), findsNothing);
      expect(p.backend.bills[uuid]!.single['payments'], isEmpty);

      await press(tester, LogicalKeyboardKey.escape);
      expect(find.byType(BillingPage), findsNothing);
      await press(tester, LogicalKeyboardKey.escape);
      expect(find.byType(OrderPage), findsNothing);
      expect(find.byType(FloorPage), findsOneWidget);
    },
  );
}
