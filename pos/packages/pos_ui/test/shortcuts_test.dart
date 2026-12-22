import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_ui/pos_ui.dart';

/// Ctrl + [key].
Future<void> chord(WidgetTester tester, LogicalKeyboardKey key) async {
  await tester.sendKeyDownEvent(LogicalKeyboardKey.controlLeft);
  await tester.sendKeyEvent(key);
  await tester.sendKeyUpEvent(LogicalKeyboardKey.controlLeft);
}

void main() {
  test('the table has no bare letter, digit, +, - or Enter, and no F10', () {
    final Set<LogicalKeyboardKey> bare = <LogicalKeyboardKey>{
      LogicalKeyboardKey.f1,
      LogicalKeyboardKey.f2,
      LogicalKeyboardKey.f3,
      LogicalKeyboardKey.f4,
      LogicalKeyboardKey.f5,
      LogicalKeyboardKey.f6,
      LogicalKeyboardKey.f7,
      LogicalKeyboardKey.f8,
      LogicalKeyboardKey.f9,
      LogicalKeyboardKey.escape,
      LogicalKeyboardKey.arrowUp,
      LogicalKeyboardKey.arrowDown,
    };
    final Set<LogicalKeyboardKey> textKeys = <LogicalKeyboardKey>{
      LogicalKeyboardKey.keyA,
      LogicalKeyboardKey.keyC,
      LogicalKeyboardKey.keyV,
      LogicalKeyboardKey.keyX,
      LogicalKeyboardKey.keyZ,
    };
    for (final PosShortcut s in posShortcuts) {
      for (final ShortcutActivator a in s.bindings.keys) {
        final SingleActivator k = a as SingleActivator;
        if (!k.control) expect(bare, contains(k.trigger), reason: s.keys);
        expect(textKeys, isNot(contains(k.trigger)), reason: s.keys);
        expect(k.trigger, isNot(LogicalKeyboardKey.f10));
      }
    }
  });

  testWidgets('the help lists exactly the table', (WidgetTester tester) async {
    tester.view
      ..physicalSize = const Size(1280, 900)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      const MaterialApp(home: Scaffold(body: ShortcutHelpDialog())),
    );
    final Finder rows = find.byWidgetPredicate((Widget w) {
      final Key? k = w.key;
      return k is ValueKey<String> && k.value.startsWith('shortcut-');
    });
    expect(rows, findsNWidgets(posShortcuts.length));
    for (final PosShortcut s in posShortcuts) {
      final Finder row = find.byKey(ValueKey<String>('shortcut-${s.keys}'));
      expect(
        find.descendant(of: row, matching: find.text(s.label)),
        findsOneWidget,
      );
      expect(
        find.descendant(of: row, matching: find.text(s.scope)),
        findsOneWidget,
      );
    }
  });

  test('a burst is in flight only until the gap has passed', () {
    Duration now = Duration.zero;
    final KeyboardScanDetector d = KeyboardScanDetector(clock: () => now);
    expect(d.inFlight, isFalse);
    d.addCharacter('4');
    now += const Duration(milliseconds: 20);
    expect(d.inFlight, isTrue);
    now += const Duration(milliseconds: 100);
    // typed by a person: still buffered, no longer in flight
    expect(d.pending, 1);
    expect(d.inFlight, isFalse);
  });

  testWidgets(
    'no key fires during a burst or under a dialog; a disabled one does nothing; Esc closes the dialog',
    (WidgetTester tester) async {
      Duration now = Duration.zero;
      var fired = 0;
      var enabled = true;
      late BuildContext page;
      await tester.pumpWidget(
        MaterialApp(
          home: KeyboardScanListener(
            onScan: (_) {},
            detector: KeyboardScanDetector(clock: () => now),
            child: PosShortcutPage(
              actions: <Type, Action<Intent>>{
                PosOpenPaymentIntent: PosShortcutAction<PosOpenPaymentIntent>(
                  (_) => fired++,
                  enabled: () => enabled,
                ),
                PosLockIntent: PosShortcutAction<PosLockIntent>((_) => fired++),
              },
              child: Builder(
                builder: (BuildContext context) {
                  page = context;
                  return const Scaffold();
                },
              ),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      await tester.sendKeyEvent(LogicalKeyboardKey.f8);
      expect(fired, 1);

      // A scanner is typing: the key that follows within the gap is ignored
      await tester.sendKeyEvent(LogicalKeyboardKey.digit4, character: '4');
      await tester.sendKeyEvent(LogicalKeyboardKey.f8);
      expect(fired, 1);
      now += const Duration(seconds: 1);
      await tester.sendKeyEvent(LogicalKeyboardKey.f8);
      expect(fired, 2);

      // A Ctrl chord is not a character of a code, even when the platform reports one
      await tester.sendKeyDownEvent(LogicalKeyboardKey.controlLeft);
      await tester.sendKeyEvent(LogicalKeyboardKey.keyL, character: 'l');
      await tester.sendKeyUpEvent(LogicalKeyboardKey.controlLeft);
      expect(fired, 3);

      enabled = false;
      await tester.sendKeyEvent(LogicalKeyboardKey.f8);
      expect(fired, 3);
      enabled = true;

      showDialog<void>(
        context: page,
        builder: (_) => const AlertDialog(title: Text('Oyna')),
      ).ignore();
      await tester.pumpAndSettle();
      await tester.sendKeyEvent(LogicalKeyboardKey.f8);
      await chord(tester, LogicalKeyboardKey.keyL);
      expect(fired, 3);
      await tester.sendKeyEvent(LogicalKeyboardKey.escape);
      await tester.pumpAndSettle();
      expect(find.text('Oyna'), findsNothing);
      await tester.sendKeyEvent(LogicalKeyboardKey.f8);
      expect(fired, 4);
    },
  );
}
