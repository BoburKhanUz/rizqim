import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_hardware/pos_hardware.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../billing/cashier_ui.dart';
import 'cashier_prefs.dart';

/// "Cheklar ko'rinishi": sotuv va oshxona cheki "Sodda" yoki "To'liq", harflar "Chiroyli" yoki "Oddiy". Ostida shu
/// tanlov bilan chiqadigan qog'ozlarning o'zi (printerga ketadigan chizma, kichraytirilgan).
class PaperLookCard extends StatelessWidget {
  const PaperLookCard({
    super.key,
    required this.header,
    required this.now,
    this.receiptPaper = PaperWidth.mm80,
    this.kitchenPaper = PaperWidth.mm80,
    required this.fiscalMode,
  });

  final ReceiptHeader header;
  final DateTime now;
  final PaperWidth receiptPaper;
  final PaperWidth kitchenPaper;

  /// Restoran fiskal chek beradi: sotuv cheki tanlovdan qat'i nazar to'liq.
  final bool fiscalMode;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final CashierPrefs prefs = CashierPrefs.instance;
    const List<(PaperLook, String)> looks = <(PaperLook, String)>[
      (PaperLook.simple, 'Sodda'),
      (PaperLook.full, "To'liq"),
    ];
    return PosCard(
      title: "Cheklar ko'rinishi",
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          _Choice<PaperLook>(
            key: const ValueKey<String>('receipt-look'),
            label: 'Sotuv cheki',
            options: looks,
            selected: prefs.receiptLook,
            onSelected: (PaperLook v) => unawaited(prefs.setReceiptLook(v)),
          ),
          if (fiscalMode)
            Text(
              "Fiskal chek yoqilgan: sotuv cheki har doim to'liq chiqadi.",
              style: RzType.footnote.copyWith(color: c.fgMuted),
            ),
          _Choice<PaperLook>(
            key: const ValueKey<String>('kitchen-look'),
            label: 'Oshxona cheki',
            options: looks,
            selected: prefs.kitchenLook,
            onSelected: (PaperLook v) => unawaited(prefs.setKitchenLook(v)),
          ),
          _Choice<bool>(
            key: const ValueKey<String>('paper-letters'),
            label: 'Harflar',
            options: const <(bool, String)>[
              (false, 'Chiroyli'),
              (true, 'Oddiy'),
            ],
            selected: prefs.printerLetters,
            onSelected: (bool v) => unawaited(prefs.setPrinterLetters(v)),
          ),
          if (prefs.printerLetters)
            Text(
              "Oddiy: printerning o'z harflari. Eski va sekin printerlar uchun.",
              style: RzType.footnote.copyWith(color: c.fgMuted),
            ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 16,
            runSpacing: 16,
            children: <Widget>[
              PaperPreview(
                key: const ValueKey<String>('preview-receipt'),
                layout: layoutFiscalReceipt(
                  _sale(),
                  receiptPaper,
                  look: prefs.receiptLook,
                ),
                printerLetters: prefs.printerLetters,
              ),
              PaperPreview(
                key: const ValueKey<String>('preview-kitchen'),
                layout: layoutStationTicket(
                  _ticket(),
                  kitchenPaper,
                  look: prefs.kitchenLook,
                ),
                printerLetters: prefs.printerLetters,
              ),
            ],
          ),
        ],
      ),
    );
  }

  FiscalReceipt _sale() {
    ReceiptLine line(String name, int quantity, int price) {
      final PosMoney amount = PosMoney.som(quantity * price);
      return ReceiptLine(
        name: name,
        quantity: ItemQuantity(PosQuantity.whole(quantity)),
        unitPrice: PosMoney.som(price),
        amount: amount,
      );
    }

    final List<ReceiptLine> lines = <ReceiptLine>[
      line('Osh', 2, 45000),
      line('Shakarob', 1, 12000),
      line("Ko'k choy", 1, 5000),
    ];
    return FiscalReceipt(
      type: FiscalReceiptType.sale,
      header: header,
      number: 'POSK7M2QX-1',
      orderCode: '#POSK7M2QX',
      orderNumber: 21,
      issuedAt: now,
      lines: lines,
      payments: <ReceiptPayment>[
        ReceiptPayment(
          PosTender.cash,
          PosMoney.sum(lines.map((ReceiptLine l) => l.amount)),
        ),
      ],
      cashier: 'Dilnoza',
      tableLabel: 'Xona 2',
      fiscalMode: fiscalMode,
    );
  }

  StationTicket _ticket() => StationTicket(
    stationName: 'Oshxona',
    sentAt: now,
    tableLabel: 'Xona 2',
    orderCode: 'POSK7M2QX',
    orderNumber: 21,
    waiter: 'Bekzod',
    round: 1,
    items: const <StationTicketItem>[
      StationTicketItem(
        name: 'Osh',
        quantity: ItemQuantity(PosQuantity.whole(2)),
        note: "Qazi ko'proq",
      ),
      StationTicketItem(
        name: 'Shakarob',
        quantity: ItemQuantity(PosQuantity.one),
      ),
    ],
  );
}

class _Choice<T extends Object> extends StatelessWidget {
  const _Choice({
    super.key,
    required this.label,
    required this.options,
    required this.selected,
    required this.onSelected,
  });

  final String label;
  final List<(T, String)> options;
  final T selected;
  final ValueChanged<T> onSelected;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 4),
    child: Wrap(
      alignment: WrapAlignment.spaceBetween,
      crossAxisAlignment: WrapCrossAlignment.center,
      spacing: 12,
      runSpacing: 4,
      children: <Widget>[
        Text(label, style: RzType.body.copyWith(color: context.rz.fg)),
        SegmentedButton<T>(
          segments: <ButtonSegment<T>>[
            for (final (T value, String text) in options)
              ButtonSegment<T>(value: value, label: Text(text)),
          ],
          selected: <T>{selected},
          showSelectedIcon: false,
          style: SegmentedButton.styleFrom(minimumSize: const Size(0, 48)),
          onSelectionChanged: (Set<T> s) => onSelected(s.first),
        ),
      ],
    ),
  );
}

/// Kichraytirilgan qog'oz: "Chiroyli" — printerga ketadigan chizma, [printerLetters] — printer harflaridagi matn.
class PaperPreview extends StatefulWidget {
  const PaperPreview({
    super.key,
    required this.layout,
    required this.printerLetters,
  });

  final PrintLayout layout;
  final bool printerLetters;

  /// 80 mm qog'ozning ekrandagi eni; 58 mm — shunga mos torroq.
  static const double _width = 264;
  static const double _margin = 12;

  @override
  State<PaperPreview> createState() => _PaperPreviewState();
}

class _PaperPreviewState extends State<PaperPreview> {
  PaperPicture? _picture;

  @override
  void initState() {
    super.initState();
    _compose();
  }

  @override
  void didUpdateWidget(PaperPreview old) {
    super.didUpdateWidget(old);
    if (old.printerLetters != widget.printerLetters ||
        renderPlainText(old.layout) != renderPlainText(widget.layout)) {
      _picture?.dispose();
      _compose();
    }
  }

  void _compose() => _picture = widget.printerLetters
      ? null
      : const PaperRasterizer().compose(
          widget.layout.blocks,
          widget.layout.paper,
        );

  @override
  void dispose() {
    _picture?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final PaperPicture? picture = _picture;
    final double width =
        PaperPreview._width * widget.layout.paper.dots / PaperWidth.mm80.dots;
    return Semantics(
      label: "Chek namunasi: ${widget.layout.title}",
      image: true,
      excludeSemantics: true,
      child: Container(
        padding: const EdgeInsets.all(PaperPreview._margin),
        decoration: BoxDecoration(
          color: Colors.white,
          border: Border.all(color: context.rz.line),
        ),
        child: SizedBox(
          width: width,
          child: picture == null
              ? FittedBox(child: _PrinterLetters(layout: widget.layout))
              : CustomPaint(
                  size: Size(width, width * picture.height / picture.width),
                  painter: _PaperPainter(picture),
                ),
        ),
      ),
    );
  }
}

class _PrinterLetters extends StatelessWidget {
  const _PrinterLetters({required this.layout});

  final PrintLayout layout;

  @override
  Widget build(BuildContext context) => Column(
    mainAxisSize: MainAxisSize.min,
    children: <Widget>[
      for (final PrintLine line in layout.lines)
        switch (line) {
          PrintText() => _row(
            switch (line.align) {
              PrintAlign.left => line.text.padRight(_chars(line.size)),
              PrintAlign.right => line.text.padLeft(_chars(line.size)),
              PrintAlign.center =>
                line.text
                    .padLeft((_chars(line.size) + line.text.length) ~/ 2)
                    .padRight(_chars(line.size)),
            },
            size: line.size,
            bold: line.bold,
          ),
          PrintDivider() => _row(line.char * layout.paper.chars),
          PrintFeed() => SizedBox(height: 14.0 * line.lines),
          PrintQr() || PrintCut() => const SizedBox.shrink(),
        },
    ],
  );

  int _chars(PrintTextSize size) => layout.paper.chars ~/ size.width;

  static Widget _row(
    String text, {
    PrintTextSize size = PrintTextSize.normal,
    bool bold = false,
  }) => Text(
    text,
    softWrap: false,
    textScaler: TextScaler.noScaling,
    style: TextStyle(
      fontFamily: 'monospace',
      fontFamilyFallback: const <String>['Courier New', 'Consolas'],
      fontSize: 12.0 * size.width,
      height: 1.2,
      fontWeight: bold ? FontWeight.w700 : FontWeight.w400,
      color: Colors.black,
    ),
  );
}

class _PaperPainter extends CustomPainter {
  _PaperPainter(this.picture);

  final PaperPicture picture;

  @override
  void paint(Canvas canvas, Size size) {
    canvas.scale(size.width / picture.width);
    picture.paint(canvas);
  }

  @override
  bool shouldRepaint(_PaperPainter old) => old.picture != picture;
}
