import 'package:pos_core/pos_core.dart';
import 'package:test/test.dart';

import 'support/fixtures.dart';
import 'support/golden_text.dart';

/// Every text line of a layout fits the paper (in its own font width).
void expectFits(PrintLayout layout) {
  for (final PrintLine line in layout.lines) {
    if (line is PrintText) {
      expect(
        textWidth(line.text),
        lessThanOrEqualTo(layout.paper.chars ~/ line.size.width),
        reason: '"${line.text}" is wider than ${layout.paper}',
      );
    }
  }
}

String texts(PrintLayout layout) => layout.texts.join('\n');

void main() {
  for (final PaperWidth paper in PaperWidth.values) {
    final String mm = paper == PaperWidth.mm58 ? '58' : '80';

    group('$mm mm', () {
      void golden(String name, PrintLayout layout) {
        expectFits(layout);
        expectGoldenText(renderPlainText(layout), '${name}_$mm');
      }

      test('sale receipt with fiscal sign and QR', () {
        final PrintLayout l = layoutFiscalReceipt(
          saleReceipt(fiscal: issued),
          paper,
        );
        golden('sale_receipt', l);
        expect(l.lines.whereType<PrintQr>().single.data, issued.qrUrl);
        expect(texts(l), contains('Fiskal belgi: 581923004417'));
        expect(texts(l), contains('Shu jumladan QQS 12%:'));
        expect(texts(l), contains('MXIK: 10202001001000000'));
        expect(l.lines.last, isA<PrintCut>());
      });

      test('sale receipt while the fiscal receipt is pending', () {
        final PrintLayout l = layoutFiscalReceipt(
          saleReceipt(copy: true),
          paper,
        );
        golden('sale_receipt_pending', l);
        expect(l.lines.whereType<PrintQr>(), isEmpty);
        expect(texts(l), contains("Fiskal ma'lumot kutilmoqda"));
        expect(texts(l), contains('NUSXA'));
      });

      test(
        "advance (bo'nak) and credit receipts have no QR or fiscal sign",
        () {
          final PrintLayout a = layoutFiscalReceipt(advanceReceipt, paper);
          final PrintLayout c = layoutFiscalReceipt(creditReceipt, paper);
          golden('advance_receipt', a);
          golden('credit_receipt', c);
          for (final PrintLayout l in <PrintLayout>[a, c]) {
            expect(l.lines.whereType<PrintQr>(), isEmpty);
            expect(texts(l), isNot(contains('Fiskal belgi:')));
          }
          expect(texts(a), contains("BO'NAK CHEKI"));
          expect(texts(c), contains('Qolgan qarz:'));
        },
      );

      test('pre-check: separate charge lines, per person, no fiscal words', () {
        final PrintLayout l = layoutPreCheck(preCheck(), paper);
        golden('pre_check', l);
        final String t = texts(l);
        expect(t, contains('Hisob #E101'));
        expect(t, contains('Tashrifingiz uchun rahmat!'));
        expect(t.toLowerCase(), isNot(contains('fiskal')));
        expect(t, isNot(contains('SCHYOT')));
        expect(t, contains('Xona puli:'));
        expect(t, contains('Xizmat haqi 10%:'));
        expect(t, contains("Minimal summaga qo'shimcha:"));
        expect(t, contains('Kishi boshiga (12):'));
        expect(t, isNot(contains('NUSXA')));
        expect(preCheck().total, const PosMoney.som(2950000));
        expect(preCheck().toPay, const PosMoney.som(1950000));
        expect(preCheck().perPerson, const PosMoney.som(162500));
      });

      group('the order\'s number of the day', () {
        FiscalReceipt sale({String number = 'POSK7M2QX-1', int? daily}) =>
            FiscalReceipt(
              type: FiscalReceiptType.sale,
              header: header,
              number: number,
              orderCode: '#POSK7M2QX',
              orderNumber: daily,
              issuedAt: DateTime(2026, 10, 22, 21, 30),
              lines: saleReceipt().lines,
              payments: saleReceipt().payments,
              tableLabel: 'VIP zal stol 12',
              fiscalMode: false,
            );

        test('stands on the receipt, the code stays small under it', () {
          for (final PaperLook look in PaperLook.values) {
            final String t = texts(
              layoutFiscalReceipt(sale(daily: 21), paper, look: look),
            );
            expect(t, matches(RegExp(r'Chek:? +#21\n')));
            expect(t, matches(RegExp(r'Buyurtma: +POSK7M2QX\n')));
            final String none = texts(
              layoutFiscalReceipt(sale(), paper, look: look),
            );
            expect(none, contains('#POSK7M2QX'));
            expect(none, isNot(contains('Buyurtma:')));
          }
          expect(
            texts(
              layoutFiscalReceipt(
                sale(daily: 21, number: 'POSK7M2QX-2'),
                paper,
              ),
            ),
            contains('#21-2'),
          );
        });

        test('with the cash register\'s own receipt number: both are told', () {
          final String t = texts(
            layoutFiscalReceipt(sale(daily: 21, number: '000121'), paper),
          );
          expect(t, contains('000121'));
          expect(t, contains('#21, POSK7M2QX'));
        });

        test('stands on the bill', () {
          final PreCheck c = PreCheck(
            header: header,
            printedAt: DateTime(2026, 10, 22, 21, 30),
            items: preCheck().items,
            tableLabel: 'VIP zal stol 12',
            orderCode: '#POSK7M2QX',
            orderNumber: 21,
            billLabel: '1/3',
          );
          final String t = texts(layoutPreCheck(c, paper));
          expect(t, contains('Hisob #21 (1/3)'));
          expect(t, isNot(contains('POSK7M2QX')));
        });

        test('stands on the kitchen paper; the long code is small', () {
          StationTicket ticket({int? daily}) => StationTicket(
            stationName: 'Oshxona',
            sentAt: DateTime(2026, 10, 22, 20, 5),
            tableLabel: 'VIP zal stol 12',
            orderCode: 'POSK7M2QX',
            orderNumber: daily,
            items: kitchenTicket().items,
          );
          final PrintLayout daily = layoutStationTicket(
            ticket(daily: 21),
            paper,
          );
          expect(texts(daily), contains('#21'));
          expect(texts(daily), isNot(contains('POSK7M2QX')));

          final PrintLayout coded = layoutStationTicket(ticket(), paper);
          expect(
            coded.lines
                .whereType<PrintText>()
                .firstWhere((PrintText l) => l.text.contains('POSK7M2QX'))
                .size,
            PrintTextSize.normal,
          );
          expect(
            coded.lines.whereType<PrintText>().first.text.trim(),
            'VIP zal stol 12',
            reason: 'the table is not broken by the code',
          );
        });
      });

      test('pre-check reprint is marked NUSXA', () {
        final PrintLayout l = layoutPreCheck(
          preCheck(copy: true, split: 5),
          paper,
        );
        golden('pre_check_copy', l);
        final PrintText mark = l.lines.whereType<PrintText>().firstWhere(
          (PrintText t) => t.text.contains('NUSXA'),
        );
        expect(mark.inverted, isTrue);
        expect(texts(l), contains('Kishi boshiga (5):'));
      });

      test('fiscal mode off: two looks, not a word about fiscal', () {
        final FiscalReceipt sale = saleReceipt(fiscalMode: false);
        final PrintLayout simple = layoutFiscalReceipt(
          sale,
          paper,
          look: PaperLook.simple,
        );
        final PrintLayout full = layoutFiscalReceipt(sale, paper);
        golden('sale_receipt_simple', simple);
        golden('sale_receipt_full', full);
        for (final PrintLayout l in <PrintLayout>[simple, full]) {
          final String t = texts(l);
          expect(t.toLowerCase(), isNot(contains('fiskal')));
          expect(l.lines.whereType<PrintQr>(), isEmpty);
          expect(t, contains('Tranzaksiya: 612345678901'));
          expect(t, contains('4 480 000'));
        }
        expect(texts(simple), isNot(contains('SOTUV CHEKI')));
        expect(texts(simple), isNot(contains('MXIK')));
        expect(texts(simple), isNot(contains('QQS')));
        expect(texts(full), contains('SOTUV CHEKI'));
        expect(texts(full), contains('STIR 301234567'));
      });

      test('fiscal mode on: always the full look', () {
        final PrintLayout l = layoutFiscalReceipt(
          saleReceipt(fiscal: issued),
          paper,
          look: PaperLook.simple,
        );
        expect(
          renderPlainText(l),
          renderPlainText(
            layoutFiscalReceipt(saleReceipt(fiscal: issued), paper),
          ),
        );
      });

      test('the simple look keeps the title of the other receipts', () {
        for (final FiscalReceiptType type in FiscalReceiptType.values) {
          final String t = texts(
            layoutFiscalReceipt(
              FiscalReceipt(
                type: type,
                header: header,
                number: 'E101-2',
                orderCode: '#E101',
                issuedAt: closed,
                lines: <ReceiptLine>[dish('Osh', pcs(1), 50000)],
                payments: const <ReceiptPayment>[
                  ReceiptPayment(PosTender.cash, PosMoney.som(50000)),
                ],
                fiscalMode: false,
              ),
              paper,
              look: PaperLook.simple,
            ),
          );
          expect(
            t.contains(type.title),
            type != FiscalReceiptType.sale,
            reason: type.title,
          );
          expect(t, contains('Chek #E101-2'));
          expect(t, isNot(contains('Buyurtma:')));
          expect(t.toLowerCase(), isNot(contains('fiskal')));
        }
      });

      test('kitchen ticket, simple look: a later sending and the station', () {
        final StationTicket t = kitchenTicket();
        final PrintLayout second = layoutStationTicket(
          t,
          paper,
          look: PaperLook.simple,
        );
        golden('kitchen_ticket_simple', second);
        expect(texts(second), contains('2-yuborish'));
        expect(texts(second), isNot(contains('Osh sexi')));
        expect(
          texts(
            layoutStationTicket(
              t,
              paper,
              look: PaperLook.simple,
              tellStation: true,
            ),
          ),
          contains('Osh sexi'),
        );
        final StationTicket first = kitchenTicket(round: 1);
        expect(
          texts(layoutStationTicket(first, paper, look: PaperLook.simple)),
          isNot(contains('yuborish')),
        );
        expect(
          texts(layoutStationTicket(first, paper)),
          contains('1-yuborish'),
        );
      });

      test('kitchen ticket per station, held with due time, void ticket', () {
        golden('kitchen_ticket', layoutStationTicket(kitchenTicket(), paper));
        final PrintLayout held = layoutStationTicket(
          kitchenTicket(held: true),
          paper,
        );
        golden('kitchen_ticket_held', held);
        expect(texts(held), contains("Tayyor bo'lsin: 20:30"));
        final PrintLayout v = layoutStationTicket(
          kitchenTicket(isVoid: true),
          paper,
        );
        golden('kitchen_ticket_void', v);
        expect(texts(v), contains("O'CHIRILDI"));
        expect(texts(v), contains('Sabab: Mijoz voz kechdi'));
        expect(texts(v), isNot(contains("so'm")));
      });

      test('kitchen ticket: a table was changed, nothing is cooked again', () {
        final PrintLayout l = layoutStationTicket(
          StationTicket(
            stationName: 'Mangal',
            sentAt: DateTime(2026, 10, 22, 19, 42),
            tableLabel: 'Stol 7',
            movedFrom: 'Stol 3',
            items: <StationTicketItem>[
              StationTicketItem(name: 'Shashlik', quantity: pcs(2)),
            ],
          ),
          paper,
        );
        final String t = texts(l);
        expect(t, contains("STOL O'ZGARDI"));
        expect(t, contains('Qaytadan tayyorlamang!'));
        expect(t, contains('Oldin: Stol 3'));
        expect(t, contains('Endi: Stol 7'));
        expect(t, contains('- 2'));
        // The picture shows the same number without a minus
        final PaperDish dish = l.blocks
            .whereType<PaperDishes>()
            .single
            .dishes
            .single;
        expect((dish.quantity, dish.off, dish.moved), ('2', false, true));
        expect(t, isNot(contains("O'CHIRILDI")));
      });

      test('kitchen ticket: one dish went to another table', () {
        final String t = texts(
          layoutStationTicket(
            StationTicket(
              stationName: 'Mangal',
              sentAt: DateTime(2026, 10, 22, 19, 42),
              tableLabel: 'Stol 7',
              movedFrom: 'Stol 3',
              dishMoved: true,
              items: <StationTicketItem>[
                StationTicketItem(name: 'Shashlik', quantity: pcs(1)),
              ],
            ),
            paper,
          ),
        );
        expect(t, contains("KO'CHIRILDI"));
        expect(t, isNot(contains("STOL O'ZGARDI")));
        expect(t, contains('Qaytadan tayyorlamang!'));
        expect(t, contains('Oldin: Stol 3'));
        expect(t, contains('Endi: Stol 7'));
        expect(t, contains('- 1'));
      });

      test('kitchen ticket: branded lines carry their brand code', () {
        final PrintLayout l = layoutStationTicket(
          StationTicket(
            stationName: 'Oshxona',
            sentAt: DateTime(2026, 10, 22, 19, 42),
            orderLabel: 'Telegram',
            orderCode: '#E102',
            items: <StationTicketItem>[
              StationTicketItem(
                name: 'Burger',
                quantity: pcs(2),
                brandCode: 'bb',
              ),
              StationTicketItem(name: 'Osh', quantity: pcs(1), brandCode: 'OM'),
              StationTicketItem(name: 'Non', quantity: pcs(1)),
            ],
          ),
          paper,
        );
        golden('kitchen_ticket_brands', l);
        expect(texts(l), contains('Brend: BB, OM'));
        expect(texts(l), contains('[BB] 2 x Burger'));
        expect(texts(l), contains('1 x Non'));
      });

      test('X and Z reports', () {
        final PrintLayout x = layoutShiftReport(
          shiftReport(ShiftReportKind.x),
          paper,
        );
        final PrintLayout z = layoutShiftReport(
          shiftReport(ShiftReportKind.z),
          paper,
        );
        golden('x_report', x);
        golden('z_report', z);
        expect(texts(x), contains('Fiskal chek kutilmoqda:'));
        expect(texts(z), contains('Kamomad:'));
        expect(texts(z), contains('-5 000'));
      });

      test('queue number slip', () {
        final PrintLayout l = layoutQueueSlip(queueSlip, paper);
        golden('queue_slip', l);
        expect(
          l.lines
              .whereType<PrintText>()
              .firstWhere((PrintText t) => t.text == '57')
              .size,
          PrintTextSize.huge,
        );
      });
    });
  }

  test('P3-37: the order discount on the sale receipt and the pre-check', () {
    FiscalReceipt sale({PosMoney lineDiscount = PosMoney.zero}) =>
        FiscalReceipt(
          type: FiscalReceiptType.sale,
          header: header,
          number: '000124',
          issuedAt: closed,
          lines: <ReceiptLine>[
            ReceiptLine(
              name: 'Osh',
              quantity: pcs(1),
              unitPrice: const PosMoney.som(171000),
              amount: const PosMoney.som(171000),
              discount: lineDiscount,
            ),
          ],
          payments: const <ReceiptPayment>[
            ReceiptPayment(PosTender.cash, PosMoney.som(171000)),
          ],
          discount: const PosMoney.som(19000),
          discountPercent: '10.00',
        );
    for (final PaperWidth paper in PaperWidth.values) {
      // The server's lines are after the discount: it is told once at the end, the total stays the lines' sum
      final PrintLayout told = layoutFiscalReceipt(sale(), paper);
      expectFits(told);
      expect(texts(told), contains('Berilgan chegirma 10%:'));
      expect(texts(told), contains('19 000'));
      expect(sale().total, const PosMoney.som(171000));
      // Lines that show their own discount: no second line
      final PrintLayout perLine = layoutFiscalReceipt(
        sale(lineDiscount: const PosMoney.som(19000)),
        paper,
      );
      expect(texts(perLine), isNot(contains('Berilgan chegirma')));
      expect(texts(perLine), contains('Chegirma'));

      final PreCheck check = PreCheck(
        header: header,
        printedAt: closed,
        items: <PreCheckItem>[
          PreCheckItem(
            name: 'Osh',
            quantity: pcs(1),
            unitPrice: const PosMoney.som(190000),
            amount: const PosMoney.som(190000),
          ),
        ],
        charges: const <BillCharge>[
          BillCharge(
            BillChargeKind.discount,
            PosMoney.som(-19000),
            percent: '10.00',
          ),
        ],
      );
      final PrintLayout pre = layoutPreCheck(check, paper);
      expectFits(pre);
      expect(texts(pre), contains('Chegirma 10%:'));
      expect(texts(pre), contains('-19 000'));
      expect(check.total, const PosMoney.som(171000));
    }
  });

  test('receipt totals: VAT by rate and money received', () {
    final FiscalReceipt r = saleReceipt(fiscal: issued);
    expect(r.total, const PosMoney.som(4480000));
    expect(r.vatTotals.single.rate, '12');
    expect(r.received, const PosMoney.som(3480000));
  });

  test('both kinds of letters carry the same facts', () {
    String squeeze(String s) =>
        s.toLowerCase().replaceAll(RegExp(r'[\s:,·×x!-]'), '');
    final List<PrintLayout> all = <PrintLayout>[
      for (final PaperWidth paper in PaperWidth.values) ...<PrintLayout>[
        layoutPreCheck(preCheck(copy: true), paper),
        layoutFiscalReceipt(saleReceipt(fiscal: issued), paper),
        layoutFiscalReceipt(advanceReceipt, paper),
        layoutStationTicket(kitchenTicket(held: true), paper),
        layoutStationTicket(kitchenTicket(isVoid: true), paper),
        layoutShiftReport(shiftReport(ShiftReportKind.z), paper),
        layoutQueueSlip(queueSlip, paper),
      ],
    ];
    for (final PrintLayout l in all) {
      final String letters = squeeze(l.texts.join());
      for (final String fact in _facts(l.blocks)) {
        expect(letters, contains(squeeze(fact)), reason: '${l.title}: $fact');
      }
    }
  });

  test('writer pairs a long name with its amount on the last line', () {
    final PrintWriter w = PrintWriter(PaperWidth.mm58)
      ..pair("Osh (devzira, sergo'sht, birga-bir) maxsus", '1 240 000');
    final List<String> lines = w.lines
        .whereType<PrintText>()
        .map((PrintText t) => t.text)
        .toList();
    expect(lines.last, endsWith('1 240 000'));
    expect(lines.every((String l) => textWidth(l) <= 32), isTrue);
  });
}

/// Every string a picture of the document shows.
Iterable<String> _facts(List<PaperBlock> blocks) sync* {
  for (final PaperBlock b in blocks) {
    switch (b) {
      case PaperText():
        yield b.text;
      case PaperPair():
        yield b.left;
        yield b.right;
      case PaperTotal():
        yield b.label;
        yield b.amount;
      case PaperTable():
        for (final PaperRow r in b.rows) {
          yield r.name;
          yield r.quantity;
          yield r.price;
          yield r.amount;
          yield* r.notes;
          yield* r.fine;
        }
      case PaperDishes():
        for (final PaperDish d in b.dishes) {
          yield d.quantity;
          yield d.name;
          yield* d.notes;
          if (d.warning != null) yield d.warning!;
        }
      case PaperQr():
        yield* b.beside;
      case PaperRule():
      case PaperSpace():
      case PaperCut():
    }
  }
}
