import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_waiter/src/shell/update_notice.dart';

import 'support/harness.dart';
import 'support/restaurant.dart';

/// N2, second round: every time on the waiter's phone is the store's (as at the till), whatever zone the phone is set to.
void main() {
  test("no screen takes a time in the phone's zone", () {
    expect(deviceTimeOffenders(), isEmpty);
  });

  test('the day an update notice is closed for is the store day', () {
    WaiterHarness();
    // 01:30 on the 23rd in Tashkent
    expect(updateDayKey(DateTime.utc(2026, 10, 22, 20, 30)), '2026-10-23');
  });

  testWidgets('a booking on the host desk is on the store clock', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness();
    RestaurantFake(h)
      ..addHostess()
      ..addBooking(
        name: 'Anvar',
        startsAt: DateTime.utc(2026, 10, 22, 15), // 20:00 in Tashkent
        guests: 6,
        tableId: 11,
      );
    await settle(tester, h.client.auth.pairTerminal('ABCD-EFGH'));
    await pumpWaiter(tester, h);
    await tester.tap(find.text(hostessName));
    await tester.pumpAndSettle();
    await typePin(tester, hostessPin);
    await tester.tap(find.text('Bronlar'));
    await tester.pumpAndSettle();
    expect(find.text('Anvar'), findsOneWidget);
    expect(find.text('20:00'), findsOneWidget);
  });

  // NR2 3: the hour typed by hand on a phone left on UTC: five hours ahead of the server. NR3 5: its clock is put right
  // during the shift: the difference is the last answer's, not the one measured at the PIN
  for (final bool corrected in <bool>[false, true]) {
    testWidgets(
      'a booking "now" from a phone whose clock ${corrected ? 'was wrong at the PIN' : 'is wrong'} starts now',
      (WidgetTester tester) async {
        final WaiterHarness h = WaiterHarness();
        final RestaurantFake fake = RestaurantFake(h);
        Duration ahead = const Duration(hours: 5);
        h.state
          ..now = (() => h.now.subtract(ahead))
          ..tables.add(<String, Object?>{
            'id': 21,
            'hall_id': 1,
            'name': 'Stol 5',
            'kind': 'table',
            'seats': 4,
            'layout': <String, Object?>{
              'x': null,
              'y': null,
              'w': null,
              'h': null,
            },
            'sort_order': 9,
            'min_spend': null,
            'min_spend_mode': 'per_table',
          });
        await pumpHome(tester, h, name: 'Malika Rahimova');
        if (corrected) {
          h.now = h.now.subtract(ahead);
          ahead = Duration.zero;
        }
        await tester.tap(find.text('Hostes'));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Bronlar'));
        await tester.pumpAndSettle();
        await tapButton(tester, "Bron qo'shish");
        await tester.enterText(
          find.widgetWithText(TextField, 'Mehmon ismi'),
          'Sardor',
        );
        await tester.tap(find.byType(DropdownButtonFormField<int>));
        await tester.pumpAndSettle();
        await tester.tap(find.textContaining('Stol 5').last);
        await tester.pumpAndSettle();
        await tester.ensureVisible(find.text('Hozir'));
        await tester.tap(find.text('Hozir'));
        await tester.pump();
        await tester.ensureVisible(find.text("Yo'lda kelayotgan mehmon"));
        await tester.tap(find.text("Yo'lda kelayotgan mehmon"));
        await tester.pump();
        await tapButton(tester, 'Bron qilish');
        expect(
          DateTime.parse('${fake.bookingBodies.single['starts_at']}').toUtc(),
          DateTime.utc(2026, 10, 22, 8, 1),
        );
      },
    );
  }

  // NR4 3: the kept 200 has the time it was first given
  testWidgets('a floor that did not change (304) does not set the clock back', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness();
    await pumpHome(tester, h);
    await settle(tester, h.services.data.floor.load());
    final int before = h.client.etags.notModified;
    h.adapter.respond = (RequestOptions o) {
      final Object? tag = o.headers['If-None-Match'];
      return o.uri.path.endsWith('/pos/floor') && tag != null
          ? FakeResponse(304, null, headers: <String, String>{'ETag': '$tag'})
          : null;
    };
    h.now = h.now.add(const Duration(seconds: 110));
    await settle(tester, h.services.data.floor.load());
    expect(h.client.etags.notModified, greaterThan(before));
    expect(h.services.serverNow().difference(h.now), Duration.zero);
  });

  testWidgets('"opened at" of an order is on the store clock', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness(); // 13:00 UTC, opened 1:35 before
    seedWaiterOrder(h, tableId: 1, lines: const <(int, String)>[(1, '2')]);
    await pumpHome(tester, h);
    await tester.tap(find.text('1-xona'));
    await tester.pumpAndSettle();
    expect(find.text('16:25 dan, 1:35'), findsOneWidget);
  });
}
