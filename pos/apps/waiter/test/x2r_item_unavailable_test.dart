import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'restaurant_test.dart' show openRestaurantOrder;
import 'support/harness.dart';

/// Wave X round 2 (audit au1 F3): a pre-ordered dish that cannot be cooked at arrival shows its
/// `unavailable_reason` on the line; a send refused 422 `item_unavailable` points at the line and offers to remove
/// or replace it.
void main() {
  const String reason = "Stop-listda: bugun tugagan.";

  Future<(WaiterHarness, String, int)> arrived(WidgetTester tester) async {
    final WaiterHarness h = WaiterHarness();
    late int id;
    final String uuid = await openRestaurantOrder(
      tester,
      h,
      before: (String uuid, List<Map<String, Object?>> items) {
        for (final Map<String, Object?> i in items) {
          i
            ..['kitchen_status'] = 'pending'
            ..['fire_mode'] = 'hold'
            ..['sent_at'] = null;
        }
        items.first['unavailable_reason'] = reason;
        id = items.first['id']! as int;
      },
    );
    return (h, uuid, id);
  }

  List<Map<String, Object?>> items(WaiterHarness h, String uuid) =>
      (h.state.orders[uuid]!['items']! as List<Object?>)
          .cast<Map<String, Object?>>();

  Finder strip(int id) => find.byKey(ValueKey<String>('item-unavailable-$id'));

  testWidgets(
    'the line tells why; its "Yuborish" is refused, the dialog names the dish and "Olib tashlash" removes it',
    (WidgetTester tester) async {
      final (WaiterHarness h, String uuid, int id) = await arrived(tester);
      expect(strip(id), findsOneWidget);
      expect(
        find.textContaining("Yo'q edi, hisobga kirmaydi: $reason"),
        findsOneWidget,
      );
      // Not money: no price on the line
      expect(find.text('—'), findsOneWidget);

      await tester.tap(find.widgetWithText(RzButton, 'Yuborish').first);
      await tester.pumpAndSettle();
      expect(
        find.byKey(const ValueKey<String>('item-unavailable-dialog')),
        findsOneWidget,
      );
      expect(find.textContaining(': mavjud emas'), findsOneWidget);
      expect(
        items(h, uuid).every((Map<String, Object?> i) => i['sent_at'] == null),
        isTrue,
      );

      await tester.tap(
        find.byKey(const ValueKey<String>('unavailable-remove')),
      );
      await tester.pumpAndSettle();
      expect(
        items(h, uuid).firstWhere(
          (Map<String, Object?> i) => i['id'] == id,
        )['kitchen_status'],
        'void',
      );
      expect(strip(id), findsNothing);
      await tester.pump(const Duration(seconds: 6));
    },
  );

  testWidgets('"Yopish" leaves the line and its reason', (
    WidgetTester tester,
  ) async {
    final (WaiterHarness h, String uuid, int id) = await arrived(tester);
    await tester.tap(find.widgetWithText(RzButton, 'Yuborish').first);
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(RzButton, 'Yopish'));
    await tester.pumpAndSettle();
    expect(strip(id), findsOneWidget);
    expect(
      items(
        h,
        uuid,
      ).firstWhere((Map<String, Object?> i) => i['id'] == id)['kitchen_status'],
      'pending',
    );
  });

  testWidgets('"Almashtirish" removes the line and opens the menu', (
    WidgetTester tester,
  ) async {
    final (WaiterHarness h, String uuid, int id) = await arrived(tester);
    await tester.tap(find.widgetWithText(RzButton, 'Yuborish').first);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey<String>('unavailable-replace')));
    await tester.pumpAndSettle();
    expect(
      items(
        h,
        uuid,
      ).firstWhere((Map<String, Object?> i) => i['id'] == id)['kitchen_status'],
      'void',
    );
    expect(
      find.byKey(const ValueKey<String>('item-unavailable-dialog')),
      findsNothing,
    );
    expect(find.byType(TextField), findsWidgets, reason: 'the menu search');
    await tester.pump(const Duration(seconds: 6));
  });
}
