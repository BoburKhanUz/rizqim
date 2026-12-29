import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/features/billing/cashier_ui.dart';
import 'package:rizqim_cashier/src/printing/offline_summary.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Second review N3: what the till prints is dated in the store's zone (bootstrap; Asia/Tashkent without one), not in
/// the tablet's: a tablet left on UTC with the wall time typed by hand printed everything 5 hours early.
///
/// The tests run with the machine on UTC: exactly that tablet.
void main() {
  final DateTime at = DateTime.utc(2026, 10, 22, 13, 30);

  tearDown(() => receiptZone = null);

  test('the store wall time: Tashkent by default, the zone of the bootstrap when known', () {
    expect(formatReceiptDateTime(storeWallTime(at)), '22.10.2026 18:30');
    expect(
      formatReceiptDateTime(storeWallTime(at, zone: 'Asia/Tashkent')),
      '22.10.2026 18:30',
    );
    expect(formatReceiptTime(storeWallTime(at, zone: 'Asia/Bishkek')), '19:30');
    expect(formatReceiptTime(storeWallTime(at, zone: 'UTC')), '13:30');
    // A zone this till has no rule for: Tashkent
    expect(formatReceiptTime(storeWallTime(at, zone: 'Mars/Olympus')), '18:30');
    // Whatever zone the value came in, the instant is the same
    expect(formatReceiptTime(storeWallTime(at.toLocal())), '18:30');
    // Past midnight: the date moves too
    expect(
      formatReceiptDateTime(storeWallTime(DateTime.utc(2026, 10, 22, 20, 15))),
      '23.10.2026 01:15',
    );

    receiptZone = () => 'Asia/Bishkek';
    expect(formatReceiptTime(at.toStoreTime()), '19:30');
    receiptZone = () => null;
    expect(formatReceiptTime(at.toStoreTime()), '18:30');
  });

  test('the offline summary is printed in the store zone', () {
    final String text = <String>[
      for (final PrintLine p in layoutOfflineSummary(
        buildOfflineSummary(
          pending: const <SyncOperation>[],
          outageStart: DateTime.utc(2026, 10, 22, 9, 5),
          printedAt: at,
        ),
        const ReceiptHeader(storeName: "Bog'bon"),
        PaperWidth.mm58,
      ).lines)
        if (p is PrintText) p.text,
    ].join('\n');
    expect(text, contains('22.10.2026 14:05'));
    expect(text, contains('22.10.2026 18:30'));
  });

  test('no printed document takes its time in the tablet zone', () {
    // (X/Z report, receipts and pre-check, talon, test prints, labels, kitchen tickets, banquet and booking slips,
    // the offline summary)
    const List<String> printing = <String>[
      'lib/src/features/shift/shift_report_mapping.dart',
      'lib/src/features/shift/x_report_view.dart',
      'lib/src/features/shift/z_close_page.dart',
      'lib/src/features/billing/receipts.dart',
      'lib/src/features/accounts/talon_dialog.dart',
      'lib/src/features/settings/settings_page.dart',
      'lib/src/features/settings/printer_discovery_page.dart',
      'lib/src/features/banquets/banquet_printing.dart',
      'lib/src/features/bookings/booking_confirmation.dart',
      'lib/src/features/order/kitchen_tickets.dart',
      'lib/src/printing/label_printing.dart',
      'lib/src/printing/offline_summary.dart',
    ];
    final List<String> offenders = <String>[
      for (final String path in printing)
        if (File(path).readAsStringSync().contains('.toLocal()')) path,
    ];
    expect(offenders, isEmpty);
  });

  // N2 6: what the screen shows is the store's time too, so it never differs from the paper beside it
  test('a time on the screen is the store wall time; a picked one is turned back into the instant', () {
    expect(hm(at), '18:30');
    expect(dm(at), '22.10');
    expect(dm(DateTime.utc(2026, 10, 22, 20, 15), year: true), '23.10.2026');
    receiptZone = () => 'Asia/Bishkek';
    expect(hm(at), '19:30');
    // Picked on the screen: the instant at which the store's clock shows it, whatever zone the picked value carries
    expect(
      DateTime(2026, 10, 22, 19).fromStoreTime(),
      DateTime.utc(2026, 10, 22, 13),
    );
    receiptZone = null;
    expect(
      DateTime(2026, 10, 22, 19).fromStoreTime(),
      DateTime.utc(2026, 10, 22, 14),
    );
    // Before 05:00 the instant is on the day before in UTC, and back
    final DateTime night = DateTime.utc(2026, 10, 23, 1, 30).fromStoreTime();
    expect(night, DateTime.utc(2026, 10, 22, 20, 30));
    expect(night.toStoreTime(), DateTime.utc(2026, 10, 23, 1, 30));
    expect(night.toStoreDay(), DateTime.utc(2026, 10, 23));
    // A calendar day is written as it is
    final DateTime day = night.toStoreDay();
    expect(isoDay(day), '2026-10-23');
    expect(dayDm(day), '23.10');
    expect(longDay(day), 'Juma, 23-oktabr');
  });

  testWidgets('the shift page and the X tell the store time', (
    WidgetTester tester,
  ) async {
    final P22 p = P22()..state.openShift();
    final DateTime opened = DateTime.parse('${p.state.shift!['opened_at']}');
    await pumpHome(tester, p.h);
    await openSection(tester, 'Smena');
    expect(
      find.textContaining(
        'ochildi ${formatReceiptDate(storeWallTime(opened)).substring(0, 5)} '
        '${formatReceiptTime(storeWallTime(opened))}',
      ),
      findsOneWidget,
    );
  });

  test('no screen takes a time in the tablet zone', () {
    expect(deviceTimeOffenders(), isEmpty);
  });
}
