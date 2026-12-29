import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'brand_ingredients_test.dart' show IngredientServer;
import 'support/fake_kds.dart';
import 'support/fake_kitchen_state.dart';
import 'support/helpers.dart';

/// The time now on the kitchen screen is the `Date` of the server's answer, never reckoned from a ticket: the server stops
/// the wait of a table paid early, and counts that of an order opened offline from its opening, not from `accepted_at`.
void main() {
  /// [waiting]: `waiting_seconds` of the one ticket, whose order was accepted [age] ago.
  Future<(KdsHarness, IngredientServer)> board(
    WidgetTester tester, {
    required DateTime now,
    required void Function(KdsHarness h) order,
    int? waiting,
  }) async {
    final KdsHarness h = KdsHarness(realtime: false)..now = now;
    h.state.permissions = <String>['orders.view', 'stoplist.manage'];
    order(h);
    final IngredientServer server = IngredientServer();
    h.backend.respond = (RequestOptions o) {
      if (waiting == null || !o.uri.path.endsWith('/staff/kitchen/tickets')) {
        return server.call(o);
      }
      final FakeResponse r = h.state.handle(
        o.method,
        o.uri.path,
        o.uri.queryParameters,
        o.data,
        (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
      );
      final Object? data = (r.body as Map?)?['data'];
      if (data is List) {
        for (final Object? t in data) {
          (t! as Map)['waiting_seconds'] = waiting;
        }
      }
      return r;
    };
    await pumpBoard(tester, h);
    return (h, server);
  }

  Future<DateTime> stop(
    WidgetTester tester,
    IngredientServer server,
    String label,
  ) async {
    await tester.tap(
      find.byKey(const ValueKey<String>('ingredient-stop-open')),
    );
    await tester.pumpAndSettle();
    await tester.tap(
      find.descendant(
        of: find.byKey(const ValueKey<String>('ingredient-1')),
        matching: find.text('Tugadi'),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text(label));
    await tester.pump();
    await tester.tap(find.byKey(const ValueKey<String>('ingredient-confirm')));
    await tester.pumpAndSettle();
    return DateTime.parse('${(server.lastBody! as Map)['until']}').toUtc();
  }

  // Opened 40 minutes ago, paid at once: the server's wait stops at the payment (0), the dish still cooks
  void paid(KdsHarness h) =>
      h.state.addPaidTableOrder(table: '5', age: const Duration(minutes: 40));

  testWidgets('a table paid early: the clock is right', (tester) async {
    await board(
      tester,
      now: DateTime.utc(2026, 10, 22, 15),
      order: paid,
      waiting: 0,
    );
    expect(find.text('20:00'), findsOneWidget);
    expect(find.text('19:20'), findsNothing);
  });

  testWidgets('a table paid early: "1 soat" is an hour from now', (
    tester,
  ) async {
    final (_, IngredientServer server) = await board(
      tester,
      now: DateTime.utc(2026, 10, 22, 15),
      order: paid,
      waiting: 0,
    );
    expect(
      await stop(tester, server, '1 soat'),
      DateTime.utc(2026, 10, 22, 16),
    );
  });

  testWidgets('a table paid early, 00:20: "Bugun oxirigacha" is not over yet', (
    tester,
  ) async {
    final (_, IngredientServer server) = await board(
      tester,
      now: DateTime.utc(2026, 10, 22, 19, 20),
      order: paid,
      waiting: 0,
    );
    expect(
      await stop(tester, server, 'Bugun oxirigacha'),
      DateTime.utc(2026, 10, 23, 19),
    );
  });

  // Opened offline two hours ago, synced just now: accepted_at is the sync, the wait counts from the opening
  void synced(KdsHarness h) =>
      h.state.addOrder(type: 'dine_in', channel: 'pos_hall', table: '7');

  testWidgets('a table opened offline: the clock is right', (tester) async {
    await board(
      tester,
      now: DateTime.utc(2026, 10, 22, 15),
      order: synced,
      waiting: 7200,
    );
    expect(find.text('20:00'), findsOneWidget);
    expect(find.text('22:00'), findsNothing);
  });

  testWidgets(
    'a table opened offline, 22:30: "Bugun oxirigacha" ends this midnight',
    (tester) async {
      final (_, IngredientServer server) = await board(
        tester,
        now: DateTime.utc(2026, 10, 22, 17, 30),
        order: synced,
        waiting: 7200,
      );
      expect(
        await stop(tester, server, 'Bugun oxirigacha'),
        DateTime.utc(2026, 10, 22, 19),
      );
    },
  );

  testWidgets("without the header the clock is the tablet's own", (
    tester,
  ) async {
    await board(
      tester,
      now: DateTime.utc(2026, 10, 22, 15),
      order: (KdsHarness h) {
        paid(h);
        h.state.sendDate = false;
      },
      waiting: 0,
    );
    expect(find.text('20:00'), findsOneWidget);
  });

  testWidgets('an open table', (tester) async {
    final (_, IngredientServer server) = await board(
      tester,
      now: DateTime.utc(2026, 10, 22, 15),
      order: (KdsHarness h) => h.state.addOrder(
        type: 'dine_in',
        channel: 'pos_hall',
        table: '7',
        age: const Duration(minutes: 40),
      ),
      waiting: 2400,
    );
    expect(find.text('20:00'), findsOneWidget);
    expect(
      await stop(tester, server, '1 soat'),
      DateTime.utc(2026, 10, 22, 16),
    );
  });
}
