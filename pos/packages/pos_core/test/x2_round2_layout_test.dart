import 'package:pos_core/pos_core.dart';
import 'package:test/test.dart';

import 'layout_test.dart' show expectFits;
import 'support/fixtures.dart';

/// Wave X round 2: a bill closed with no payment prints a slip that says no fiscal receipt is due, and the X/Z prints
/// the lines that stand apart from the sales (late refunds, QR refunds awaiting the provider, complimentary bills,
/// late offline payments) only when there are some.
void main() {
  for (final PaperWidth paper in PaperWidth.values) {
    group('$paper', () {
      test(
        'a sale slip with no fiscal receipt due says so, never "kutilmoqda"',
        () {
          final FiscalReceipt base = saleReceipt();
          final FiscalReceipt free = FiscalReceipt(
            type: base.type,
            header: base.header,
            number: base.number,
            issuedAt: base.issuedAt,
            lines: base.lines,
            payments: const <ReceiptPayment>[],
            noFiscalReceipt: true,
          );
          final PrintLayout l = layoutFiscalReceipt(free, paper);
          expectFits(l);
          final String text = l.texts.join('\n');
          expect(text, contains("To'lovsiz yopildi"));
          expect(text, contains('Fiskal chek berilmaydi'));
          expect(text, isNot(contains('kutilmoqda')));
          // Unchanged for a receipt whose fiscal data is simply not here yet
          expect(
            layoutFiscalReceipt(base, paper).texts.join('\n'),
            contains("Fiskal ma'lumot kutilmoqda"),
          );
        },
      );

      test('X/Z: the lines apart from the sales are printed only when there are some', () {
        final ShiftReport base = shiftReport(ShiftReportKind.z);
        ShiftReport of(List<ReportAmount> extras, List<String> warnings) =>
            ShiftReport(
              kind: base.kind,
              header: base.header,
              shiftNumber: base.shiftNumber,
              printedAt: base.printedAt,
              openedAt: base.openedAt,
              sales: base.sales,
              receiptsCount: base.receiptsCount,
              tenders: base.tenders,
              openingCash: base.openingCash,
              cashSales: base.cashSales,
              extras: extras,
              warnings: warnings,
            );
        final PrintLayout l = layoutShiftReport(
          of(
            const <ReportAmount>[
              ReportAmount(
                'Oldingi smenadan qaytarish',
                PosMoney.som(12000),
                count: 1,
              ),
              ReportAmount(
                'QR qaytarish kutilmoqda',
                PosMoney.som(30000),
                count: 2,
              ),
              ReportAmount(
                "To'lovsiz yopilgan (100%)",
                PosMoney.som(45000),
                count: 1,
              ),
              ReportAmount(
                "Kechikkan to'lovlar",
                PosMoney.som(90000),
                count: 3,
              ),
              ReportAmount('  naqd', PosMoney.som(40000)),
            ],
            const <String>[
              "QR qaytarish hali to'lov tizimi javobini kutmoqda: keyingi smenada ko'rinadi.",
            ],
          ),
          paper,
        );
        expectFits(l);
        final String text = l.texts.join('\n');
        expect(text, contains('ALOHIDA QAYDLAR'));
        expect(text, contains('Oldingi smenadan qaytarish (1):'));
        expect(text, contains('QR qaytarish kutilmoqda (2):'));
        expect(text, contains("To'lovsiz yopilgan (100%) (1):"));
        expect(text, contains("Kechikkan to'lovlar (3):"));
        // The note wraps differently on each paper: compared without the line breaks
        expect(
          text.replaceAll(RegExp(r'\s+'), ' '),
          contains('javobini kutmoqda: keyingi'),
        );
        expect(
          layoutShiftReport(
            of(const <ReportAmount>[], const <String>[]),
            paper,
          ).texts.join('\n'),
          isNot(contains('ALOHIDA QAYDLAR')),
        );
      });
    });
  }
}
