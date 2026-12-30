import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'package:rizqim_waiter/src/common/fit_button.dart';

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
    FitButton button(String label) =>
        FitButton(label: label, icon: Icons.send_rounded, onPressed: () {});
    final Widget pair = FitButtonRow(
      buttons: <FitButton>[button(send), button(bill)],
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
      expect(find.byIcon(Icons.send_rounded), findsNWidgets(2));
    });

    testWidgets('the icon goes before the label is cut', (
      WidgetTester tester,
    ) async {
      await pump(tester, pair, 590);
      expect(
        tester.getTopLeft(find.text(send)).dy,
        tester.getTopLeft(find.text(bill)).dy,
      );
      expect(find.byIcon(Icons.send_rounded), findsOneWidget);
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
}
