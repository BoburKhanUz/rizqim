import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_ui/rizqim_ui.dart';
import 'package:rizqim_waiter/src/app.dart';
import 'package:rizqim_waiter/src/common/fit_button.dart';

import 'order_test.dart' show openAddSheet, openOwnOrder;
import 'support/harness.dart';

/// Positions and sizes that were repaired in the design wave (30.12.2026).
void main() {
  Future<void> pump(WidgetTester tester, Widget child, double width) async {
    tester.view
      ..physicalSize = Size(width, 800)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp(
        theme: RzTheme.light(),
        home: Scaffold(body: Center(child: child)),
      ),
    );
  }

  bool cut(WidgetTester tester, String label) => tester
      .renderObject<RenderParagraph>(
        find.descendant(of: find.text(label), matching: find.byType(RichText)),
      )
      .didExceedMaxLines;

  group('dock buttons', () {
    const String send = 'Yuborish (2)';
    const String bill = "Schyot so'rash";
    RzButton button(String label) => RzButton(
      label: label,
      icon: Icons.send_rounded,
      size: RzButtonSize.lg,
      fullWidth: true,
      onPressed: () {},
    );
    final Widget pair = FitButtonRow(
      buttons: <RzButton>[button(send), button(bill)],
    );
    // The test font is 17 px a letter: the longer label is 238 px, 286 with the button's padding

    testWidgets('side by side with icons where there is room', (
      WidgetTester tester,
    ) async {
      await pump(tester, pair, 700);
      expect(
        tester.getTopLeft(find.text(send)).dy,
        tester.getTopLeft(find.text(bill)).dy,
      );
      expect(find.byIcon(Icons.send_rounded).hitTestable(), findsNWidgets(2));
    });

    testWidgets('the icon goes before the label is cut', (
      WidgetTester tester,
    ) async {
      await pump(tester, pair, 590);
      expect(
        tester.getTopLeft(find.text(send)).dy,
        tester.getTopLeft(find.text(bill)).dy,
      );
      expect(find.byIcon(Icons.send_rounded).hitTestable(), findsOneWidget);
      expect(cut(tester, send), isFalse);
      expect(cut(tester, bill), isFalse);
    });

    testWidgets('one under another when there is no room even so', (
      WidgetTester tester,
    ) async {
      await pump(tester, pair, 390);
      expect(
        tester.getTopLeft(find.text(bill)).dy,
        greaterThan(tester.getBottomLeft(find.text(send)).dy),
      );
      expect(cut(tester, send), isFalse);
      expect(cut(tester, bill), isFalse);
    });
  });

  testWidgets(
    'add sheet: tea and bread scroll away, another category starts from its first dish',
    (WidgetTester tester) async {
      final WaiterHarness h = WaiterHarness();
      for (var i = 0; i < 20; i++) {
        for (final (int category, String name) in <(int, String)>[
          (1, 'Ichimlik'),
          (2, 'Taom'),
        ]) {
          h.state.products.add(
            h.state.sampleProduct(
              100 + category * 100 + i,
              category,
              '$name $i',
              '9000.00',
            ),
          );
        }
      }
      await openOwnOrder(tester, h);
      await openAddSheet(tester);
      final Offset quick = tester.getCenter(find.text('+ Choy'));
      expect(
        quick.dy,
        greaterThan(tester.getCenter(find.byType(ChoiceChip).first).dy),
      );

      await tester.dragFrom(const Offset(200, 700), const Offset(0, -400));
      await tester.pumpAndSettle();
      expect(find.text('+ Choy').hitTestable(), findsNothing);

      await tester.tap(find.widgetWithText(ChoiceChip, 'Taomlar'));
      await tester.pumpAndSettle();
      expect(find.text('Osh').hitTestable(), findsOneWidget);
    },
  );

  testWidgets('a count reads "2 ta" on the order', (WidgetTester tester) async {
    await openOwnOrder(tester, WaiterHarness());
    expect(find.text('2 ta'), findsOneWidget);
    expect(find.text('1.5 kg (guruch)'), findsOneWidget);
  });

  testWidgets('the chosen chip has its own colour in both themes', (
    WidgetTester tester,
  ) async {
    for (final ThemeData base in <ThemeData>[RzTheme.light(), RzTheme.dark()]) {
      final WidgetStateProperty<Color?> fill = waiterTheme(base)
          .chipTheme
          .color!;
      expect(
        fill.resolve(<WidgetState>{WidgetState.selected}),
        isNot(fill.resolve(<WidgetState>{})),
      );
    }
  });

  testWidgets('rooms: the title follows the tab', (WidgetTester tester) async {
    await pumpHome(tester, WaiterHarness());
    expect(find.text('Mening xonalarim'), findsOneWidget);
    await tester.tap(find.bySemanticsLabel(RegExp('^Hammasi, ')));
    await tester.pumpAndSettle();
    expect(find.text('Mening xonalarim'), findsNothing);
    expect(find.text('Xona va stollar'), findsOneWidget);
  });
}
