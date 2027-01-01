import 'dart:async';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_hardware/pos_hardware.dart';
import 'package:pos_hardware/testing.dart';

const PrinterConfig kitchen = PrinterConfig(
  id: 'k1',
  name: 'Oshxona',
  target: LanPrinterTarget('192.168.1.50'),
);

PrintLayout sample(PaperWidth paper, {String name = 'Osh (devzira)'}) {
  final PrintWriter w = PrintWriter(paper)
    ..center('SOTUV CHEKI', bold: true, size: PrintTextSize.large)
    ..divider()
    ..pair(name, '400 000')
    ..text('Jami', bold: true, size: PrintTextSize.tall)
    ..center(' NUSXA ', inverted: true)
    ..feed()
    ..qr('https://ofd.soliq.uz/check?t=1')
    ..cut();
  return w.build(title: 'Chek');
}

class _BrokenRasterizer extends PaperRasterizer {
  @override
  Stream<MonoBitmap> rasterize(
    List<PaperBlock> blocks,
    PaperWidth paper, {
    String? fontFamily,
    bool Function()? cancelled,
  }) => Stream<MonoBitmap>.error(StateError('no canvas'));
}

class _StuckRasterizer extends PaperRasterizer {
  int asked = 0;

  @override
  Stream<MonoBitmap> rasterize(
    List<PaperBlock> blocks,
    PaperWidth paper, {
    String? fontFamily,
    bool Function()? cancelled,
  }) {
    asked++;
    return StreamController<MonoBitmap>().stream;
  }
}

void main() {
  const LayoutRenderer renderer = LayoutRenderer();

  group('text mode', () {
    test('lines, styles, QR and cut become ESC/POS commands', () {
      final Uint8List bytes = renderer.renderText(
        sample(PaperWidth.mm80),
        kitchen,
      );
      final EscPosDocument doc = EscPosDocument.parse(bytes);
      expect(doc.ops.first, isA<OpInit>());
      expect(doc.lines, <String>[
        'SOTUV CHEKI',
        '-' * 48,
        '${'Osh (devzira)'.padRight(41)}400 000',
        'Jami',
        ' NUSXA ',
        '[QR https://ofd.soliq.uz/check?t=1]',
        '',
      ]);
      expect(doc.ops.whereType<OpInvert>().map((OpInvert o) => o.on), <bool>[
        false,
        false,
        false,
        true,
        false,
      ]);
      expect(doc.cuts, 1);
      expect(doc.drawerKicks, 0);
      // styles are reset after every styled line
      final List<OpSize> sizes = doc.ops.whereType<OpSize>().toList();
      expect(sizes.first.width, 2);
      expect(sizes[1].width, 1);
    });

    test('opens the cash drawer first when asked; no cutter → only feed', () {
      final EscPosDocument doc = EscPosDocument.parse(
        renderer.renderText(
          sample(PaperWidth.mm58),
          kitchen.copyWith(hasCutter: false, drawerPin: 1),
          openDrawer: true,
        ),
      );
      expect(doc.ops[2], isA<OpDrawerKick>());
      expect((doc.ops[2] as OpDrawerKick).pin, 1);
      expect(doc.cuts, 0);
      expect(doc.ops.whereType<OpFeed>().last.lines, 5);
    });

    test('text mode transliterates Uzbek letters the code page lacks', () {
      final EscPosDocument doc = EscPosDocument.parse(
        renderer.renderText(
          sample(PaperWidth.mm80, name: 'Oʻrik sharbati'),
          kitchen,
        ),
      );
      expect(doc.lines[2], startsWith("O'rik sharbati"));
    });
  });

  group('mode choice', () {
    test(
      'auto: text when every character is in the code page, image otherwise',
      () {
        expect(renderer.usesImage(sample(PaperWidth.mm80), kitchen), isFalse);
        expect(
          renderer.usesImage(sample(PaperWidth.mm80, name: 'Oʻrik'), kitchen),
          isTrue,
        );
        expect(
          renderer.usesImage(
            sample(PaperWidth.mm80, name: 'Oʻrik'),
            kitchen.copyWith(textMode: PrintTextMode.text),
          ),
          isFalse,
        );
        expect(
          renderer.usesImage(
            sample(PaperWidth.mm80),
            kitchen.copyWith(textMode: PrintTextMode.image),
          ),
          isTrue,
        );
      },
    );
  });

  group('image mode (the paper is drawn)', () {
    Future<MonoBitmap> draw(
      WidgetTester tester,
      List<PaperBlock> blocks,
      PaperWidth paper,
    ) async => (await tester.runAsync(
      () async => MonoBitmap.stack(
        await const PaperRasterizer().rasterize(blocks, paper).toList(),
      ),
    ))!;

    /// First and last black dot of the rows `[from, to)`.
    (int, int) inkSpan(MonoBitmap b, {int from = 0, int? to}) {
      var first = b.width, last = -1;
      for (var y = from; y < (to ?? b.height); y++) {
        for (var x = 0; x < b.width; x++) {
          if (!b.pixel(x, y)) continue;
          if (x < first) first = x;
          if (x > last) last = x;
        }
      }
      return (first, last);
    }

    testWidgets(
      'the whole paper is one picture, QR too; the cut is a command',
      (WidgetTester tester) async {
        for (final PaperWidth paper in PaperWidth.values) {
          final Uint8List bytes = (await tester.runAsync(
            () => renderer.renderImage(
              sample(paper, name: 'Oʻrik, gʻalla, maʼlumot'),
              kitchen,
              openDrawer: true,
            ),
          ))!;
          final EscPosDocument doc = EscPosDocument.parse(bytes);
          expect(doc.ops.whereType<OpText>(), isEmpty);
          expect(doc.ops.whereType<OpUnknown>(), isEmpty);
          expect(doc.picture!.width, paper.dots);
          expect(doc.qrCodes, isEmpty);
          expect(doc.cuts, 1);
          expect(doc.drawerKicks, 1);
          expect(doc.text, contains('[RASM ${paper.dots}x'));
          // No band is larger than a small printer's buffer
          for (final MonoBitmap band in doc.images) {
            expect(band.height, lessThanOrEqualTo(128));
          }
        }
      },
    );

    testWidgets('bands change nothing of the picture', (
      WidgetTester tester,
    ) async {
      final List<PaperBlock> blocks = sample(PaperWidth.mm80).blocks;
      final MonoBitmap whole = await draw(tester, blocks, PaperWidth.mm80);
      final MonoBitmap small = (await tester.runAsync(
        () async => MonoBitmap.stack(
          await const PaperRasterizer(bandHeight: 40)
              .rasterize(blocks, PaperWidth.mm80)
              .toList(),
        ),
      ))!;
      expect(small.data, whole.data);
      final MonoBitmap printed = EscPosDocument.parse(
        (await tester.runAsync(
          () => renderer.renderImage(sample(PaperWidth.mm80), kitchen),
        ))!,
      ).picture!;
      expect(printed.data, whole.data);
    });

    testWidgets('nothing is cut: long names, huge sums, a word with no end', (
      WidgetTester tester,
    ) async {
      final String long =
          "To'y oshi devzira guruch qo'y go'shti qazi bedana " * 2;
      const PaperRow row = PaperRow(
        name: 'Osh',
        quantity: '5 kg (guruch)',
        price: '12 345 678 000',
        amount: '61 728 390 000.50',
      );
      for (final PaperWidth paper in PaperWidth.values) {
        for (final PaperBlock block in <PaperBlock>[
          PaperText(long * 2),
          PaperText('x' * 200, font: PaperFont.name, align: PrintAlign.center),
          PaperPair(long, long),
          PaperPair(long, '12 345 678 000', indent: 2),
          const PaperTotal("TO'LASH KERAK", '12 345 678 000.50'),
          PaperTable(<PaperRow>[
            row,
            PaperRow(
              name: long,
              quantity: '2',
              price: '5 000',
              amount: '10 000',
              notes: <String>[long],
              fine: <String>[long, long],
            ),
          ]),
          PaperDishes(<PaperDish>[
            PaperDish(quantity: '5 kg (guruch)', counted: false, name: long),
            PaperDish(quantity: '12', name: 'x' * 90, warning: long),
          ]),
          PaperQr('https://rizqim.uz/${'a' * 200}', beside: <String>[long]),
        ]) {
          final PaperPicture p = const PaperRasterizer().compose(<PaperBlock>[
            block,
          ], paper);
          addTearDown(p.dispose);
          expect(p.overflow, isFalse, reason: '$paper $block');
        }
      }
    });

    testWidgets('four columns on 80 mm, name over the sum on 58 mm', (
      WidgetTester tester,
    ) async {
      const List<PaperBlock> table = <PaperBlock>[
        PaperTable(<PaperRow>[
          PaperRow(name: 'N', quantity: '2', price: '4', amount: '8'),
        ]),
      ];
      final MonoBitmap wide = await draw(tester, table, PaperWidth.mm80);
      final MonoBitmap narrow = await draw(tester, table, PaperWidth.mm58);
      // Header and one row / name and one row under it
      expect(wide.height, inInclusiveRange(70, 90));
      expect(narrow.height, inInclusiveRange(55, 75));
      expect(inkSpan(wide).$2, greaterThan(576 - 24));
      expect(inkSpan(narrow).$2, greaterThan(384 - 24));
    });

    testWidgets('a banner is black from edge to edge; rules are drawn', (
      WidgetTester tester,
    ) async {
      final MonoBitmap banner = await draw(tester, const <PaperBlock>[
        PaperText(
          'NUSXA',
          font: PaperFont.name,
          align: PrintAlign.center,
          inverted: true,
        ),
      ], PaperWidth.mm58);
      expect(inkSpan(banner), (0, 383));
      final MonoBitmap rule = await draw(tester, const <PaperBlock>[
        PaperRule(solid: true),
      ], PaperWidth.mm58);
      expect(rule.blackPixels, 384 * 3);
    });

    testWidgets('a link too long to draw: the printer makes the QR', (
      WidgetTester tester,
    ) async {
      final String link = 'https://rizqim.uz/${'a' * 400}';
      final PrintWriter w = PrintWriter(PaperWidth.mm80)
        ..text('Oldin')
        ..qr(link, beside: const <String>['Yonida'])
        ..text('Keyin')
        ..cut();
      final EscPosDocument doc = EscPosDocument.parse(
        (await tester.runAsync(
          () => renderer.renderImage(w.build(), kitchen),
        ))!,
      );
      expect(doc.qrCodes.single.data, link);
      expect(doc.lines.map((String l) => l.split(' ').first), <String>[
        '[RASM',
        '[QR',
        '',
        '[RASM',
      ]);
    });
  });

  group('the picture fails', () {
    late MemoryPrinterTransport out;
    PosPrinters printers(PaperRasterizer r, {Duration? limit}) {
      out = MemoryPrinterTransport();
      final PosPrinters p = PosPrinters(
        renderer: LayoutRenderer(rasterizer: r),
        drawLimit: limit ?? const Duration(seconds: 3),
        queue: PrintQueue(
          retryPolicy: RetryPolicy.none,
          transportFor: (_) => out,
        ),
      );
      addTearDown(p.dispose);
      return p;
    }

    final PrinterConfig pretty = kitchen.copyWith(
      textMode: PrintTextMode.image,
    );

    testWidgets('an error: the same paper once in plain letters', (
      WidgetTester tester,
    ) async {
      final PosPrinters p = printers(_BrokenRasterizer());
      final PrintJob job = await p.print(
        pretty,
        sample(PaperWidth.mm80),
        openDrawer: true,
      );
      await job.done;
      expect(tester.takeException(), isStateError);
      expect(out.drawerOpens, 1);
      expect(out.documents, hasLength(2), reason: 'the drawer and the paper');
      expect(out.documents.last.text, contains('SOTUV CHEKI'));
      expect(out.documents.last.drawerKicks, 0);
    });

    testWidgets('the cash drawer does not wait for the drawing', (
      WidgetTester tester,
    ) async {
      final PosPrinters p = printers(_StuckRasterizer());
      final Future<PrintJob> job = p.print(
        pretty,
        sample(PaperWidth.mm80),
        openDrawer: true,
      );
      await tester.pump();
      expect(out.drawerOpens, 1);
      await tester.pump(const Duration(seconds: 4));
      await (await job).done;
      expect(tester.takeException(), isA<TimeoutException>());
      expect(out.drawerOpens, 1);
      expect(out.documents.map((EscPosDocument d) => d.drawerKicks), <int>[
        1,
        0,
      ]);
    });

    testWidgets('too slow: plain letters, and the next papers do not wait', (
      WidgetTester tester,
    ) async {
      final _StuckRasterizer stuck = _StuckRasterizer();
      final PosPrinters p = printers(stuck);
      final Future<PrintJob> first = p.print(pretty, sample(PaperWidth.mm80));
      await tester.pump(const Duration(seconds: 4));
      await (await first).done;
      expect(tester.takeException(), isA<TimeoutException>());
      await (await p.print(pretty, sample(PaperWidth.mm80))).done;
      expect(stuck.asked, 1);
      expect(out.documents, hasLength(2));
      expect(out.documents.last.text, contains('SOTUV CHEKI'));
    });

    testWidgets('papers of one printer keep their order', (
      WidgetTester tester,
    ) async {
      final PosPrinters p = printers(_StuckRasterizer());
      final Future<PrintJob> drawn = p.print(pretty, sample(PaperWidth.mm80));
      final PrintWriter w = PrintWriter(PaperWidth.mm80)..text('Keyingisi');
      final Future<PrintJob> plain = p.print(kitchen, w.build());
      await tester.pump(const Duration(seconds: 4));
      await (await drawn).done;
      await (await plain).done;
      expect(tester.takeException(), isA<TimeoutException>());
      expect(out.documents.first.text, contains('SOTUV CHEKI'));
      expect(out.documents.last.text, contains('Keyingisi'));
    });
  });

  test('test page names the printer, code page and has Uzbek samples', () {
    final PrintLayout page = buildTestPage(
      kitchen,
      now: DateTime(2026, 10, 22, 9, 30),
    );
    final String text = page.texts.join('\n');
    expect(text, contains('Printer: Oshxona'));
    expect(text, contains('LAN 192.168.1.50:9100'));
    expect(text, contains('Jadval: cp866 (ESC t 17)'));
    expect(text, contains('Oʻzbekiston'));
    expect(page.lines.whereType<PrintQr>(), hasLength(1));
    // the Uzbek samples make the auto mode print the test page as an image
    expect(renderer.usesImage(page, kitchen), isTrue);
    // Drawn letters: nothing of the printer's own table and columns
    final String drawn = buildTestPage(
      kitchen.copyWith(textMode: PrintTextMode.image),
      now: DateTime(2026, 10, 22, 9, 30),
    ).texts.join('\n');
    expect(drawn, contains('Oʻzbekiston'));
    expect(drawn, isNot(contains('Jadval')));
    expect(drawn, isNot(contains('1234567890')));
  });

  test('printer config JSON round trip', () {
    final PrinterConfig c = PrinterConfig.fromJson(
      const PrinterConfig(
        id: 'p2',
        name: 'Kassa',
        target: WindowsPrinterTarget('XP-80C'),
        paper: PaperWidth.mm58,
        codePage: EscPosCodePage.cp1251,
        textMode: PrintTextMode.text,
        hasCutter: false,
        drawerPin: 1,
      ).toJson(),
    );
    expect(c.target, const WindowsPrinterTarget('XP-80C'));
    expect(c.paper, PaperWidth.mm58);
    expect(c.codePage.name, 'cp1251');
    expect(c.codePage.table, 46);
    expect(c.textMode, PrintTextMode.text);
    expect(c.hasCutter, isFalse);
    expect(c.drawerPin, 1);
    expect(
      PrinterTarget.fromJson(
        const LanPrinterTarget('10.0.0.5', port: 9101).toJson(),
      ),
      const LanPrinterTarget('10.0.0.5', port: 9101),
    );
    expect(
      PrinterTarget.fromJson(const <String, Object?>{'type': 'sunmi'}),
      isA<SunmiPrinterTarget>(),
    );
    expect(
      () => PrinterTarget.fromJson(const <String, Object?>{'type': 'x'}),
      throwsFormatException,
    );
  });
}
