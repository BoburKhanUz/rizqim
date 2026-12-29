import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_cashier/src/features/bookings/booking_detail_page.dart';
import 'package:rizqim_cashier/src/features/order/order_page.dart';
import 'package:rizqim_cashier/src/shell/routes.dart';

import 'support/banquets.dart';
import 'support/harness.dart';
import 'support/order_helpers.dart';
import 'support/p22.dart';

/// Decided (N2, second round): a day or a time picked at the till for a booking or a banquet is the STORE's.
///
/// The expectations do not depend on the zone of the machine. Run with `TZ=Asia/Tashkent` the file also passed on the
/// code before the change (which used the tablet's clock): on such a tablet nothing changed on screen or on the wire.
/// On UTC, as the tests normally run, the machine is the tablet left in a wrong zone.
void main() {
  // NR2 3: the machine's own clock is not the till's (P22 stands in October 2026)
  testWidgets("a booking's day is chosen from the till's today on", (
    WidgetTester tester,
  ) async {
    final P22 p = P22();
    await pumpHome(tester, p.h);
    await openSection(tester, 'Bronlar');
    await tapKey(tester, 'slot-3-15');
    await tester.tap(find.text('Payshanba, 22-oktabr'));
    await tester.pumpAndSettle();
    final DatePickerDialog dialog = tester.widget(
      find.byType(DatePickerDialog),
    );
    expect(dialog.firstDate, DateTime(2026, 10, 21));
    await tester.tap(find.text('24'));
    await tester.tap(find.text('OK'));
    await tester.pumpAndSettle();
    expect(find.text('Shanba, 24-oktabr'), findsOneWidget);
  });

  testWidgets(
    'a booking: the calendar, the slot, the form, the pre-order and the card tell and send the store time',
    (WidgetTester tester) async {
      final P22 p = P22();
      // 14:00Z is 19:00 in the store
      final String seeded = p.backend.seedBooking(
        tableId: 2,
        start: DateTime.utc(2026, 10, 22, 14),
        name: 'Jamshid aka',
        guests: 12,
      );
      await pumpHome(tester, p.h);
      await openSection(tester, 'Bronlar');
      expect(find.text('Payshanba, 22-oktabr'), findsOneWidget);
      expect(
        find.descendant(
          of: find.byKey(ValueKey<String>('booking-$seeded')),
          matching: find.text('19:00–00:00'),
        ),
        findsOneWidget,
      );
      // The block starts where the 19:00 column does
      expect(
        tester.getTopLeft(find.byKey(ValueKey<String>('booking-$seeded'))).dx,
        moreOrLessEquals(
          tester
                  .getTopLeft(
                    find.byKey(
                      const ValueKey<String>('slot-2-19'),
                      skipOffstage: false,
                    ),
                  )
                  .dx +
              1,
          epsilon: 0.5,
        ),
      );

      await tapKey(tester, 'slot-3-15');
      expect(find.text('15:00 – 20:00'), findsOneWidget);
      await enter(tester, 'booking-name', 'Dilshod');
      // A time from the time chooser: opened at the store's time, kept as the store's time
      await tester.tap(find.text('15:00 – 20:00'));
      await tester.pumpAndSettle();
      await tester.tap(find.byIcon(Icons.keyboard_outlined));
      await tester.pumpAndSettle();
      final Finder fields = find.descendant(
        of: find.byType(TimePickerDialog),
        matching: find.byType(TextField),
      );
      expect(tester.widget<TextField>(fields.first).controller!.text, '3');
      await tester.enterText(fields.first, '4');
      await tester.enterText(fields.last, '30');
      await tester.tap(find.text('OK'));
      await tester.pumpAndSettle();
      expect(find.text('16:30 – 21:30'), findsOneWidget);

      await tapKey(tester, 'preorder-open');
      await tester.tap(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: find.text('Osh'),
        ),
      );
      await tester.pumpAndSettle();
      await tester.tap(
        find
            .descendant(of: find.byType(AlertDialog), matching: find.text('2'))
            .first,
      );
      await tester.pumpAndSettle();
      await tapOn(tester, find.textContaining('Belgilash'));
      await tapOn(tester, find.widgetWithText(ChoiceChip, '+1 soat'));
      expect(find.text('22.10 17:30'), findsOneWidget);
      await tapKey(tester, 'preorder-add');
      expect(find.textContaining('tayyor 17:30'), findsOneWidget);

      await tapKey(tester, 'booking-save');
      final Map<Object?, Object?> body =
          p.h.adapter.to('POST', '/v1/pos/bookings').first.data!
              as Map<Object?, Object?>;
      expect(body['starts_at'], '2026-10-22T11:30:00.000Z');
      expect(body['ends_at'], '2026-10-22T16:30:00.000Z');
      expect(
        (p.h.adapter.to('POST', RegExp(r'/items$')).single.data!
            as Map<Object?, Object?>)['due_at'],
        '2026-10-22T12:30:00.000Z',
      );
      expect(find.byType(BookingDetailPage), findsOneWidget);
      expect(find.text('Payshanba, 22-oktabr · 16:30–21:30'), findsOneWidget);
      expect(find.textContaining('tayyor 17:30'), findsOneWidget);
    },
  );

  testWidgets(
    'a busy room: the taken hours are the store time; an edited booking keeps its hour',
    (WidgetTester tester) async {
      final P22 p = P22();
      final String seeded = p.backend.seedBooking(
        tableId: 2,
        start: DateTime.utc(2026, 10, 22, 14),
        name: 'Jamshid aka',
      );
      await pumpHome(tester, p.h);
      await openSection(tester, 'Bronlar');
      await tapKey(tester, 'slot-2-18');
      await enter(tester, 'booking-name', 'Olim');
      await tapKey(tester, 'booking-save');
      expect(find.textContaining('Band: 19:00–00:00.'), findsOneWidget);
      await tester.pageBack();
      await tester.pumpAndSettle();

      await tapKey(tester, 'booking-$seeded');
      await tester.tap(find.byTooltip('Tahrirlash'));
      await tester.pumpAndSettle();
      expect(find.text('19:00 – 00:00'), findsOneWidget);
      await tester.tap(find.widgetWithText(ActionChip, '20:00'));
      await tester.pumpAndSettle();
      await tapKey(tester, 'booking-save');
      expect(
        (p.h.adapter.to('PATCH', RegExp('/v1/pos/bookings/')).single.data!
            as Map<Object?, Object?>)['starts_at'],
        '2026-10-22T15:00:00.000Z',
      );
    },
  );

  // Review of N, finding 4: the same booking told two times on a tablet in another zone
  testWidgets(
    'one booking has one time: the map, the table opener, the list, the card, the advance receipt, the payment page',
    (WidgetTester tester) async {
      final P22 p = P22()..state.openShift();
      final DateTime start = DateTime.utc(2026, 10, 22, 14);
      final String uuid = p.backend.seedBooking(
        tableId: 2,
        start: start,
        name: 'Jamshid aka',
      );
      p.state.reservations[2] = <String, Object?>{
        'booking_uuid': uuid,
        'starts_at': start.toIso8601String(),
        'guests': 8,
      };
      await pumpHome(tester, p.h);
      // floor/floor_layout.dart
      expect(
        find.bySemanticsLabel(RegExp('^2-xona.*bron 19:00')),
        findsOneWidget,
      );
      // order/order_opener.dart
      await openPlace(tester, '2-xona');
      expect(find.textContaining('Bron kutilmoqda: 19:00'), findsOneWidget);
      await tester.tap(find.widgetWithText(TextButton, 'Bronlar'));
      await tester.pumpAndSettle();
      expect(
        find.descendant(
          of: find.byType(ListTile),
          matching: find.text('19:00'),
        ),
        findsOneWidget,
      );
      await tapKey(tester, 'booking-$uuid');
      expect(find.text('Payshanba, 22-oktabr · 19:00–00:00'), findsOneWidget);
      // billing/receipts.dart
      await tapKey(tester, 'booking-deposit');
      await enter(tester, 'tender-amount', '200000');
      await tapKey(tester, 'deposit-submit');
      expect(p.receipts.single, contains('Bron: 22.10.2026 19:00-00:00'));
      // billing/payment_page.dart
      p.state.reservations.clear();
      await tapKey(tester, 'booking-arrive');
      await tapKey(tester, 'arrival-confirm');
      final String order = '${p.backend.bookings[uuid]!['order_uuid']}';
      p.state.seedRound(order, const <(int, String)>[(3, '2')]);
      CashierRoutes.openBilling<void>(
        tester.element(find.byType(OrderPage)),
        orderUuid: order,
      ).ignore();
      await tester.pumpAndSettle();
      await tapButton(tester, 'Schyot tuzish');
      await tapText(tester, "To'lash: ", contains: true);
      expect(find.textContaining('Jamshid aka · 22.10 19:00'), findsOneWidget);
    },
  );

  testWidgets('the days of the booking calendar are the store days', (
    WidgetTester tester,
  ) async {
    final P22 p = P22();
    // 01:00 on the 23rd in the store, still the 22nd in UTC
    p.h.now = DateTime.utc(2026, 10, 22, 20);
    // The list of a day runs from 05:00 to 05:00 of the store
    p.backend
      ..seedBooking(
        tableId: 1,
        start: DateTime.utc(2026, 10, 23),
        name: 'Ertalabki',
      )
      ..seedBooking(
        tableId: 2,
        start: DateTime.utc(2026, 10, 23, 20),
        name: 'Tungi',
      )
      ..seedBooking(
        tableId: 3,
        start: DateTime.utc(2026, 10, 24, 1),
        name: 'Keyingi kun',
      );
    await pumpHome(tester, p.h);
    await openSection(tester, 'Bronlar');
    expect(find.text('Juma, 23-oktabr'), findsOneWidget);
    expect(
      p.h.adapter
          .to('GET', '/v1/pos/bookings/calendar')
          .first
          .uri
          .queryParameters,
      containsPair('from', '2026-10-23'),
    );
    expect(find.text('Shu kungi bronlar (2)'), findsOneWidget);
    // The third chip: two days on
    expect(find.text('Ya 25.10'), findsOneWidget);
    await tester.tap(find.text('Ertaga'));
    await tester.pumpAndSettle();
    expect(find.text('Shanba, 24-oktabr'), findsOneWidget);
    expect(find.text('Shu kungi bronlar (1)'), findsOneWidget);
  });

  testWidgets(
    'a banquet: the range, today and the day sent are the store days',
    (WidgetTester tester) async {
      final BanquetTill t = BanquetTill();
      t.p.h.now = DateTime.utc(2026, 10, 22, 20);
      await pumpBanquets(tester, t, name: 'Malika Rahimova');
      expect(find.text('23.10 – 05.11.2026'), findsOneWidget);
      expect(
        t.p.h.adapter
            .to('GET', '/v1/pos/banquets/calendar')
            .first
            .uri
            .queryParameters,
        allOf(
          containsPair('from', '2026-10-23'),
          containsPair('to', '2026-11-05'),
        ),
      );
      await tapKey(tester, 'banquets-new');
      expect(find.text('Juma, 23-oktabr'), findsOneWidget);
      // Today is the first day that can be chosen
      await tapKey(tester, 'banquet-form-day');
      final CalendarDatePicker picker = tester.widget(
        find.byType(CalendarDatePicker),
      );
      expect(
        DateUtils.isSameDay(picker.firstDate, DateTime(2026, 10, 23)),
        isTrue,
      );
      expect(
        DateUtils.isSameDay(picker.initialDate, DateTime(2026, 10, 23)),
        isTrue,
      );
    },
  );
}
