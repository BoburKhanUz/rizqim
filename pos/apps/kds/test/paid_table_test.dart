import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_lan/pos_lan.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_kds/src/lan/kds_lan.dart';
import 'package:rizqim_kds/src/widgets/ticket_card.dart';

import 'support/fake_kds.dart';
import 'support/helpers.dart';

/// Wave X: zal buyurtmasi (stol) erta to'landi — buyurtma yopiladi (`delivered`), lekin hali pishayotgan qatorlari
/// oshxona ekranida qoladi: taymer yuradi, "Tayyor" bosiladi, oxirgi qator tayyor bo'lgach chipta ketadi. Ilova qayta
/// ochilganda ham (ro'yxat serverdan) va internet uzilganda ham (markaz kassadan).
void main() {
  testWidgets(
    'a table paid early stays a normal ticket with a running timer until its lines are bumped',
    (WidgetTester tester) async {
      final KdsHarness h = KdsHarness();
      final String uuid = h.state.addPaidTableOrder(
        table: '7',
        age: const Duration(minutes: 4),
      );
      await pumpBoard(tester, h);

      expect(find.byType(TicketCard), findsOneWidget);
      expect(find.textContaining('Stol 7'), findsOneWidget);
      expect(find.textContaining("To'langan"), findsOneWidget);
      expect(find.textContaining('Yetkazildi'), findsNothing);
      expect(find.text('4:00'), findsOneWidget);
      await advance(tester, h, const Duration(minutes: 2));
      expect(find.text('6:00'), findsOneWidget);

      // No queue number, no whole-order "ready": the lines are bumped one by one (or all at once)
      expect(find.byKey(const ValueKey<String>('expo-ready')), findsNothing);
      await tester.tap(buttonLabeled('Hammasi tayyor'));
      await tester.pumpAndSettle();
      await advance(tester, h, const Duration(seconds: 16));

      expect(find.byType(TicketCard), findsNothing);
      expect(h.state.log.where((String l) => l.endsWith('/status')), isEmpty);
      final Map<String, Object?> order = h.state.orders.singleWhere(
        (Map<String, Object?> o) => o['uuid'] == uuid,
      );
      expect(order['status'], 'delivered');
      expect(
        (order['items']! as List<Object?>).cast<Map<String, Object?>>().map(
          (Map<String, Object?> i) => i['kitchen_status'],
        ),
        everyElement('ready'),
      );
    },
  );

  testWidgets('the ticket is there again after the app is restarted', (
    WidgetTester tester,
  ) async {
    final KdsHarness h = KdsHarness();
    h.state.addPaidTableOrder(table: '3');
    await pumpBoard(tester, h);
    expect(find.byType(TicketCard), findsOneWidget);

    // A new app on the same server state
    await tester.pumpWidget(const SizedBox());
    await pumpKds(tester, h);
    if (find.text('Aziz Karimov').evaluate().isNotEmpty) {
      await tester.tap(find.text('Aziz Karimov'));
      await tester.pumpAndSettle();
      await typePin(tester, h.state.pin);
    }
    expect(find.byType(TicketCard), findsOneWidget);
    expect(find.textContaining('Stol 3'), findsOneWidget);
  });

  test(
    'the model: a paid table order is cooking while a sent line is not done',
    () {
      KitchenTicket ticket(List<String> statuses, {String? pickup}) =>
          KitchenTicket.fromJson(<String, Object?>{
            'uuid': 'aaaaaaaa-0000-4000-8000-000000000001',
            'status': 'delivered',
            'type': 'dine_in',
            'channel': 'pos_hall',
            'table_ref': '7',
            'pickup_status': pickup,
            'waiting_seconds': 60,
            'items': <Object?>[
              for (final (int i, String s) in statuses.indexed)
                <String, Object?>{
                  'id': i + 1,
                  'product_name': 'Osh',
                  'quantity': 1,
                  'quantity_label': '1',
                  'fire_mode': 'now',
                  'sent_at': '2026-10-22T13:00:00Z',
                  'kitchen_status': s,
                },
            ],
          }, receivedAt: DateTime.utc(2026, 10, 22, 13, 5));

      expect(ticket(<String>['sent', 'ready']).isPaidTableCooking, isTrue);
      expect(ticket(<String>['sent', 'ready']).isCooking, isTrue);
      expect(ticket(<String>['ready', 'served']).isCooking, isFalse);
      expect(ticket(<String>['void']).isCooking, isFalse);
      // A counter number keeps its own rule
      expect(
        ticket(<String>['sent'], pickup: 'ready').isPaidTableCooking,
        isFalse,
      );
    },
  );

  test(
    'on the LAN a paid order keeps its ticket while a sent line is cooking',
    () {
      Map<String, Object?> order(String status, String kitchen) =>
          <String, Object?>{
            'uuid': 'aaaaaaaa-0000-4000-8000-000000000002',
            'status': status,
            'type': 'dine_in',
            'channel': 'pos_hall',
            'table_ref': '7',
            'opened_at': '2026-10-22T13:00:00Z',
            'items': <Object?>[
              <String, Object?>{
                'id': 1,
                'product_name': 'Osh',
                'quantity': '1',
                'fire_mode': 'now',
                'sent_at': '2026-10-22T13:01:00Z',
                'kitchen_status': kitchen,
              },
            ],
          };
      final DateTime now = DateTime.utc(2026, 10, 22, 13, 5);
      KitchenTicket? take(String status, String kitchen) =>
          LanKitchenBoard.ticketFromOrder(
            order(status, kitchen),
            uuid: 'aaaaaaaa-0000-4000-8000-000000000002',
            hubNow: now,
            receivedAt: now,
          );

      final KitchenTicket? paid = take('delivered', 'sent');
      expect(paid, isNotNull);
      expect(paid!.lines.single.isDone, isFalse);
      // The clock keeps running on the paid ticket
      expect(
        paid.waitingAt(now.add(const Duration(minutes: 1))),
        const Duration(minutes: 6),
      );
      expect(take('closed', 'sent'), isNotNull);
      expect(take('canceled', 'sent'), isNull);
      expect(take('refunded', 'sent'), isNull);
      expect(take('rejected', 'sent'), isNull);
    },
  );
  test('review minor 4: on the LAN a paid ticket nobody bumps leaves after the window, as on the server', () {
    DateTime now = DateTime.utc(2026, 10, 22, 13, 5);
    final LanKitchenBoard board = LanKitchenBoard(
      link: LanLink(
        app: LanApp.kds,
        probeCloud: () async => false,
        clock: () => now,
      ),
      clock: () => now,
    );
    Map<String, Object?> order(String uuid, String status, {String? closed}) =>
        <String, Object?>{
          'uuid': uuid,
          'status': status,
          'type': 'dine_in',
          'channel': 'pos_hall',
          'table_ref': '7',
          'opened_at': '2026-10-22T13:00:00Z',
          'closed_at': ?closed,
          'items': <Object?>[
            <String, Object?>{
              'id': 1,
              'product_name': 'Osh',
              'quantity': '1',
              'fire_mode': 'now',
              'sent_at': '2026-10-22T13:01:00Z',
              'kitchen_status': 'sent',
            },
          ],
        };
    const String paid = 'aaaaaaaa-0000-4000-8000-000000000002';
    const String open = 'aaaaaaaa-0000-4000-8000-000000000003';
    const String unknown = 'aaaaaaaa-0000-4000-8000-000000000004';
    board
      ..take(order(paid, 'delivered', closed: '2026-10-22T13:04:00Z'))
      ..take(order(open, 'preparing'))
      // (a hub that does not say when it was closed: from when the display saw it paid)
      ..take(order(unknown, 'delivered'));
    List<String> listed() =>
        <String>[for (final KitchenTicket t in board.list().tickets) t.uuid]
          ..sort();
    expect(listed(), <String>[paid, open, unknown]);

    now = DateTime.utc(2026, 10, 22, 17, 3);
    expect(listed(), <String>[paid, open, unknown], reason: '239 minutes');
    now = DateTime.utc(2026, 10, 22, 17, 4, 30);
    expect(listed(), <String>[open, unknown], reason: 'paid 240 minutes ago');
    expect(board.ticket(paid), isNull);
    now = DateTime.utc(2026, 10, 22, 17, 6);
    expect(listed(), <String>[open], reason: 'an open order never leaves');

    // Paid again on the hub's next event (the same order): it does not come back
    board.take(order(paid, 'delivered', closed: '2026-10-22T13:04:00Z'));
    expect(listed(), <String>[open]);
  });
}
