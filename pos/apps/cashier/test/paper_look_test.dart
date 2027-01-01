import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_hardware/pos_hardware.dart';
import 'package:pos_hardware/testing.dart';
import 'package:rizqim_cashier/src/features/billing/receipts.dart';
import 'package:rizqim_cashier/src/features/order/kitchen_tickets.dart';
import 'package:rizqim_cashier/src/features/settings/cashier_prefs.dart';
import 'package:rizqim_cashier/src/features/settings/paper_look_card.dart';
import 'package:rizqim_cashier/src/printing/printing_service.dart';
import 'package:rizqim_cashier/src/shell/pos_scope.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// The till's papers: which look is printed when, and that no word about the fiscal receipt is on the paper of a
/// restaurant that gives none.
void main() {
  setUpAll(() async {
    for (final String weight in <String>['SemiBold', 'ExtraBold']) {
      final FontLoader loader = FontLoader('Montserrat')
        ..addFont(
          File('assets/fonts/Montserrat-$weight.ttf')
              .readAsBytes()
              .then((Uint8List b) => ByteData.sublistView(b)),
        );
      await loader.load();
    }
  });

  setUp(() {
    SharedPreferences.setMockInitialValues(<String, Object>{});
    CashierPrefs.instance.reset();
  });

  /// A quick sale of one table, paid by QR; the paper of the sale.
  Future<String> sell(WidgetTester tester, P22 p, {int? number}) async {
    p.state.openShift();
    final String uuid = p.state.seedOrder(tableId: 1, guests: 2);
    if (number != null) {
      p.state.orders[uuid]!['queue'] = <String, Object?>{'number': number};
    }
    await pumpHome(tester, p.h);
    await openBilling(tester, uuid);
    await tapButton(tester, 'Schyot tuzish');
    await tapText(tester, "To'lash: ", contains: true);
    await tester.tap(find.widgetWithText(ChoiceChip, 'QR'));
    await tester.pumpAndSettle();
    await tapKey(tester, 'payment-submit');
    return p.receipts.last;
  }

  final RegExp fiscalWords = RegExp(
    'fiskal|MXIK|QQS|sinov|kutilmoqda',
    caseSensitive: false,
  );

  group('sale receipt', () {
    testWidgets('fiscal off: "Sodda", not a word about the fiscal receipt', (
      WidgetTester tester,
    ) async {
      final P22 p = P22();
      final String paper = await sell(tester, p);
      expect(paper, isNot(contains('SOTUV CHEKI')));
      expect(paper, contains('Chek #'));
      expect(paper, contains('JAMI:'));
      expect(paper, isNot(contains(fiscalWords)));
      expect(p.h.printerFor('server-1').documents.last.qrCodes, isEmpty);
    });

    testWidgets('the number of the day, with the code small under it', (
      WidgetTester tester,
    ) async {
      final P22 p = P22();
      final String paper = await sell(tester, p, number: 21);
      expect(paper, matches(RegExp(r'Chek #21\s')));
      expect(paper, contains('Buyurtma: POS'));
    });

    testWidgets(
      "fiscal off, \"To'liq\": title, address and MXIK, no fiscal data",
      (WidgetTester tester) async {
        final P22 p = P22();
        await CashierPrefs.instance.setReceiptLook(PaperLook.full);
        final String paper = await sell(tester, p);
        expect(paper, contains('SOTUV CHEKI'));
        expect(paper, contains('MXIK:'));
        expect(
          paper,
          isNot(
            contains(RegExp('fiskal|sinov|kutilmoqda', caseSensitive: false)),
          ),
        );
      },
    );

    testWidgets("fiscal on: always \"To'liq\", with the sign and the QR", (
      WidgetTester tester,
    ) async {
      final P22 p = P22();
      p.backend.nonFiscal = false;
      final String paper = await sell(tester, p);
      expect(CashierPrefs.instance.receiptLook, PaperLook.simple);
      expect(paper, contains('SOTUV CHEKI'));
      expect(paper, contains('Fiskal belgi:'));
      expect(paper, contains('MXIK:'));
      expect(p.h.printerFor('server-1').documents.last.qrCodes, hasLength(1));
    });

    testWidgets('how the till knows: the receipt, else the last one it saw', (
      WidgetTester tester,
    ) async {
      final P22 p = P22();
      await pumpHome(tester, p.h);
      final ReceiptPrinter printer = ReceiptPrinter(
        PosScope.of(tester.element(find.byType(NavigationRail))),
      );
      Future<bool> mode(
        PosFiscalReceiptDetail? d, {
        String? status,
        bool copy = false,
      }) => settle(tester, printer.fiscalModeOf(d, status: status, copy: copy));
      PosFiscalReceiptDetail receipt(
        String status, {
        bool nonFiscal = false,
        String? provider,
      }) => PosFiscalReceiptDetail(
        uuid: 'r',
        type: 'sale',
        status: status,
        nonFiscal: nonFiscal,
        provider: provider,
      );

      // Nothing known yet: a receipt that may come is not hidden
      expect(await mode(null), isTrue);
      // Off: what has no receipt of its own follows
      expect(await mode(receipt('issued', nonFiscal: true)), isFalse);
      expect(await mode(null), isFalse);
      expect(await mode(null, status: 'not_required'), isFalse);
      // Refused before it was written: only a real provider's rules refuse
      expect(await mode(null, status: 'failed'), isTrue);
      // Made on another device: real, but it says nothing of this till's mode; an old receipt's copy neither
      expect(await mode(receipt('issued', provider: 'manual')), isTrue);
      expect(await mode(receipt('issued'), copy: true), isTrue);
      expect(await mode(null), isFalse);
      // Turned on: pending and refused are fiscal too
      expect(await mode(receipt('pending')), isTrue);
      expect(await mode(null), isTrue);
      expect(await mode(receipt('failed')), isTrue);

      // Kept over a restart
      CashierPrefs.instance.reset();
      expect(await mode(null), isTrue);
      expect(CashierPrefs.instance.fiscalModeOf('1'), isTrue);
    });
  });

  group('the server says what the receipt is (bootstrap `receipt`)', () {
    P22 till({required bool fiscal, String? legalName, String? tin}) {
      final P22 p = P22();
      p.state.bootstrapExtras['receipt'] = <String, Object?>{
        'fiscal': fiscal,
        'legal_name': legalName,
        'tin': tin,
      };
      return p;
    }

    testWidgets(
      'before what the till remembers; an issued receipt\'s own mark first',
      (WidgetTester tester) async {
        final P22 p = till(fiscal: false);
        await CashierPrefs.instance.setFiscalMode('1', true);
        await pumpHome(tester, p.h);
        final ReceiptPrinter printer = ReceiptPrinter(
          PosScope.of(tester.element(find.byType(NavigationRail))),
        );
        Future<bool> mode(String? status, {bool nonFiscal = false}) => settle(
          tester,
          printer.fiscalModeOf(
            status == null
                ? null
                : PosFiscalReceiptDetail(
                    uuid: 'r',
                    type: 'sale',
                    status: status,
                    nonFiscal: nonFiscal,
                  ),
          ),
        );
        expect(await mode(null), isFalse);
        expect(await mode('pending'), isFalse);
        expect(await mode('issued'), isTrue);
        // ... and that one receipt does not change the server's word
        expect(await mode(null), isFalse);

        p.state.bootstrapExtras['receipt'] = <String, Object?>{'fiscal': true};
        await settle(tester, p.h.services.session.loadBootstrap());
        expect(await mode(null), isTrue);
        expect(await mode('pending'), isTrue);
        expect(await mode('issued', nonFiscal: true), isFalse);
      },
    );

    testWidgets("\"To'liq\" names the seller, with what is known of them", (
      WidgetTester tester,
    ) async {
      final P22 p = till(
        fiscal: false,
        legalName: 'Rohat MCHJ',
        tin: '301234567',
      );
      await CashierPrefs.instance.setReceiptLook(PaperLook.full);
      final String paper = await sell(tester, p);
      expect(paper, contains('Rohat MCHJ, STIR 301234567'));
    });

    testWidgets('no STIR: no empty place for it', (WidgetTester tester) async {
      final P22 p = till(fiscal: false, legalName: 'Rohat MCHJ');
      await CashierPrefs.instance.setReceiptLook(PaperLook.full);
      final String paper = await sell(tester, p);
      expect(paper, matches(RegExp(r'^ *Rohat MCHJ *$', multiLine: true)));
      expect(paper, isNot(contains('STIR')));
    });

    testWidgets('"Sodda" names no seller', (WidgetTester tester) async {
      final P22 p = till(fiscal: false, legalName: 'Rohat MCHJ');
      expect(await sell(tester, p), isNot(contains('MCHJ')));
    });
  });

  group('kitchen ticket', () {
    late Map<String, MemoryPrinterTransport> out;
    late KitchenTickets tickets;

    KitchenTickets make({int paper = 80}) {
      out = <String, MemoryPrinterTransport>{};
      final CashierPrinting printing =
          CashierPrinting(
            printers: PosPrinters(
              queue: PrintQueue(
                retryPolicy: RetryPolicy.none,
                transportFor: (PrinterConfig c) =>
                    out[c.id] ??= MemoryPrinterTransport(),
              ),
            ),
          )..configure(<PosPrinterInfo>[
            PosPrinterInfo(
              id: 1,
              name: 'Oshxona',
              purpose: 'kitchen',
              connection: 'lan',
              address: '10.0.0.1',
              paperWidth: paper,
            ),
          ]);
      addTearDown(printing.dispose);
      return tickets = KitchenTickets(
        printing: printing,
        bootstrap: () => null,
        now: () => DateTime(2027, 1, 1, 14, 56),
      );
    }

    Map<String, Object?> line(
      int id,
      String name,
      int? station, {
      int round = 1,
    }) => <String, Object?>{
      'id': id,
      'round_no': round,
      'product_name': name,
      'quantity': '1.000',
      'unit': 'piece',
      'unit_price': '5000.00',
      'total_price': '5000.00',
      'station_id': station,
      'kitchen_status': 'sent',
      'sent_at': '2027-01-01T09:56:00Z',
    };

    PosOrder order(
      List<Map<String, Object?>> items, {
      Map<String, Object?> more = const <String, Object?>{},
    }) => PosOrder.fromJson(
      PosJson.of(<String, Object?>{
        'uuid': 'o-1',
        'short_code': 'POSK7M2QX',
        'status': 'accepted',
        'channel': 'pos_takeaway',
        'type': 'pickup',
        'version': 1,
        'total_price': '20000.00',
        'items': items,
        ...more,
      }),
    );

    List<String> papers() => <String>[
      for (final EscPosDocument d in out['server-1']!.documents) d.text,
    ];

    test("\"To'liq\" by default: the station and \"1-yuborish\"", () async {
      make();
      await tickets.printSent(
        null,
        order(<Map<String, Object?>>[line(1, 'Osh', 1)]),
      );
      expect(papers().single, allOf(contains('Sex 1'), contains('1-yuborish')));
    });

    test('the number of the day stands on the paper, else the code', () async {
      make();
      final List<Map<String, Object?>> osh = <Map<String, Object?>>[
        line(1, 'Osh', 1),
      ];
      await tickets.printSent(
        null,
        order(
          osh,
          more: <String, Object?>{
            'queue': <String, Object?>{'number': 21},
          },
        ),
      );
      // Taken with no internet: the number its talon was printed with
      await tickets.printSent(
        null,
        order(
          osh,
          more: <String, Object?>{
            'offline': <String, Object?>{
              'local_number': 'K1-0007',
              'queue_number': 22,
            },
          },
        ),
      );
      await tickets.printSent(null, order(osh));
      expect(papers()[0], allOf(contains('#21'), isNot(contains('POSK7M2QX'))));
      expect(papers()[1], contains('#22'));
      expect(papers()[2], contains('Buyurtma: POSK7M2QX'));
    });

    test('"Sodda": neither; a later sending is always told', () async {
      make();
      await CashierPrefs.instance.setKitchenLook(PaperLook.simple);
      final PosOrder first = order(<Map<String, Object?>>[line(1, 'Osh', 1)]);
      await tickets.printSent(null, first);
      await tickets.printSent(
        first,
        order(<Map<String, Object?>>[
          line(1, 'Osh', 1),
          line(2, 'Non', 1, round: 2),
        ]),
      );
      expect(
        papers().first,
        allOf(isNot(contains('Sex 1')), isNot(contains('yuborish'))),
      );
      expect(
        papers().last,
        allOf(isNot(contains('Sex 1')), contains('2-yuborish')),
      );
    });

    test('"Sodda", more than one station: each paper names its own', () async {
      make();
      await CashierPrefs.instance.setKitchenLook(PaperLook.simple);
      final PosOrder both = order(<Map<String, Object?>>[
        line(1, 'Osh', 1),
        line(2, 'Choy', 2),
      ]);
      await tickets.printSent(null, both);
      expect(papers()[0], allOf(contains('Sex 1'), contains('Osh')));
      expect(papers()[1], allOf(contains('Sex 2'), contains('Choy')));
      // The dish taken off later too
      await tickets.printVoid(both, both.items.last);
      expect(papers()[2], allOf(contains("O'CHIRILDI"), contains('Sex 2')));
    });

    test('"Sodda", an online order: its lines name no station', () async {
      make();
      await CashierPrefs.instance.setKitchenLook(PaperLook.simple);
      KitchenTicketRequest request(Set<int> ids) => KitchenTicketRequest(
        requestId: 'q',
        kind: KitchenTicketKind.sent,
        order: order(<Map<String, Object?>>[
          line(1, 'Osh', null),
          line(2, 'Choy', null),
        ]),
        itemIds: ids,
        requestedAt: DateTime(2027),
        stationId: 1,
      );
      await tickets.printRequest(request(<int>{1, 2}));
      await tickets.printRequest(request(<int>{1}));
      expect(papers().first, isNot(contains('Sex 1')));
      expect(papers().last, contains('Sex 1'));
    });

    testWidgets('the till\'s own choices reach the kitchen printer too', (
      WidgetTester tester,
    ) async {
      make();
      final PosOrder o = order(<Map<String, Object?>>[line(1, 'Osh', 1)]);
      await tester.runAsync(() async {
        await CashierPrefs.instance.setPrinterLetters(false);
        await CashierPrefs.instance.setPaper('server-1', 58);
        await tickets.printSent(null, o);
        await CashierPrefs.instance.setPrinterLetters(true);
        await tickets.printSent(null, o);
      });
      expect(papers().first, contains('[RASM 384x'));
      expect(papers().last, contains('1 x Osh'));
    });
  });

  test(
    '"Chiroyli": every ESC/POS paper is drawn, a label printer is left alone',
    () {
      const PrinterConfig receipt = PrinterConfig(
        id: 'a',
        name: 'Kassa',
        target: LanPrinterTarget('10.0.0.1'),
      );
      final CashierPrefs prefs = CashierPrefs.instance;
      expect(prefs.apply(receipt).textMode, PrintTextMode.auto);
      CashierPrefs.printerLettersByDefault = false;
      addTearDown(() => CashierPrefs.printerLettersByDefault = true);
      expect(prefs.apply(receipt).textMode, PrintTextMode.image);
      const PrinterConfig label = PrinterConfig(
        id: 'b',
        name: 'Yorliq',
        target: LanPrinterTarget('10.0.0.2'),
        language: PrinterLanguage.tspl,
      );
      expect(prefs.apply(label).textMode, PrintTextMode.auto);
    },
  );

  testWidgets('settings: three choices, kept on the till, and a real preview', (
    WidgetTester tester,
  ) async {
    final P22 p = P22();
    await pumpHome(tester, p.h);
    await openSection(tester, 'Sozlamalar');
    await tester.scrollUntilVisible(
      find.byType(PaperLookCard),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    PaperPreview preview(String name) =>
        tester.widget(find.byKey(ValueKey<String>('preview-$name')));
    String textOf(String name) => preview(name).layout.texts.join('\n');
    Future<void> choose(String row, String label) async {
      final Finder f = find.descendant(
        of: find.byKey(ValueKey<String>(row)),
        matching: find.text(label),
      );
      await tester.ensureVisible(f);
      await tester.tap(f);
      await tester.pumpAndSettle();
    }

    // Not known yet whether the restaurant gives fiscal receipts: shown as it would be printed
    expect(textOf('receipt'), contains('SOTUV CHEKI'));
    expect(find.textContaining("har doim to'liq"), findsOneWidget);
    await CashierPrefs.instance.setFiscalMode('1', false);
    await tester.pumpAndSettle();
    expect(textOf('receipt'), isNot(contains('SOTUV CHEKI')));
    expect(textOf('kitchen'), contains('1-yuborish'));
    await choose('receipt-look', "To'liq");
    await choose('kitchen-look', 'Sodda');
    await choose('paper-letters', 'Chiroyli');
    expect(textOf('receipt'), contains('SOTUV CHEKI'));
    expect(textOf('kitchen'), isNot(contains('yuborish')));
    expect(preview('receipt').printerLetters, isFalse);
    // "Matnni rasm sifatida" has nothing to choose then
    expect(find.text('Matnni rasm sifatida'), findsNothing);

    CashierPrefs.instance.reset();
    await CashierPrefs.instance.load();
    expect(CashierPrefs.instance.receiptLook, PaperLook.full);
    expect(CashierPrefs.instance.kitchenLook, PaperLook.simple);
    expect(CashierPrefs.instance.printerLetters, isFalse);

    // A restaurant that gives fiscal receipts is told why "Sodda" changes nothing
    expect(find.textContaining("har doim to'liq"), findsNothing);
    await CashierPrefs.instance.setFiscalMode('1', true);
    await CashierPrefs.instance.setReceiptLook(PaperLook.simple);
    await tester.pumpAndSettle();
    expect(find.textContaining("har doim to'liq"), findsOneWidget);
    expect(textOf('receipt'), contains('SOTUV CHEKI'));
  });
}
