import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_waiter/src/features/rooms/rooms_page.dart';

import 'support/harness.dart';

/// The branch's printing till is silent while kitchen tickets wait: one quiet line on the waiter's phone, gone by itself.
void main() {
  const String text = 'Oshxona cheki chiqmayapti: kassani tekshiring';

  testWidgets('told within a minute, gone when the tickets are out', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness();
    h.state.kitchenSilent = false;
    await pumpHome(tester, h);
    expect(find.text(text), findsNothing);

    h.state.kitchenSilent = true;
    await tester.pump(const Duration(minutes: 1));
    await tester.pumpAndSettle();
    expect(find.text(text), findsOneWidget);
    expect(find.byType(RoomsPage), findsOneWidget);

    // No answer is no news: the phone's own connection is told elsewhere
    h.state.failPaths['/kitchen-tickets/silent'] = 500;
    await tester.pump(const Duration(minutes: 1));
    await tester.pumpAndSettle();
    expect(find.text(text), findsNothing);
    h.state.failPaths.clear();
    await tester.pump(const Duration(minutes: 1));
    await tester.pumpAndSettle();
    expect(find.text(text), findsOneWidget);

    h.state.kitchenSilent = false;
    await tester.pump(const Duration(minutes: 1));
    await tester.pumpAndSettle();
    expect(find.text(text), findsNothing);
  });

  testWidgets('an older server does not know it: nothing is shown', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness();
    await pumpHome(tester, h);
    expect(find.text(text), findsNothing);
    expect(find.byType(RoomsPage), findsOneWidget);
  });
}
