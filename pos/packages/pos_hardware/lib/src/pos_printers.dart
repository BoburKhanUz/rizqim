import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:pos_core/pos_core.dart';

import 'escpos/layout_renderer.dart';
import 'printer/printer.dart';
import 'queue/print_queue.dart';
import 'tspl/tspl_renderer.dart';

/// Ilova uchun bitta kirish nuqtasi: hujjatni chizadi ([LayoutRenderer]) va navbatga qo'yadi ([PrintQueue]).
///
/// ```dart
/// final printers = PosPrinters();
/// final job = await printers.print(kitchen, layoutStationTicket(ticket, kitchen.paper));
/// printers.queue.stateChanges.listen(...);           // printer belgisi: "Qog'oz tugadi"
/// ```
class PosPrinters {
  PosPrinters({
    PrintQueue? queue,
    this.renderer = const LayoutRenderer(),
    this.labelRenderer = const TsplRenderer(),
    this.drawLimit = const Duration(seconds: 3),
  }) : queue = queue ?? PrintQueue();

  final PrintQueue queue;
  final LayoutRenderer renderer;

  /// Label printer (TSPL) uchun: stakan stikeri va paket yorlig'i.
  final TsplRenderer labelRenderer;

  /// Rasmni chizish uchun eng ko'p vaqt: undan keyin hujjat printerning o'z harflarida chiqadi.
  final Duration drawLimit;

  /// Chizish ulgurmagan bo'lsa shuncha vaqt hujjatlar darhol oddiy harflarda chiqadi: bir necha sex markasi
  /// navbatma-navbat [drawLimit] kutmasin.
  static const Duration _rest = Duration(minutes: 1);
  Stopwatch? _late;

  /// Printer id → undagi oldingi hujjat tayyorlanyapti: chizish uzoqroq cho'zilsa ham keyingi hujjat ("O'CHIRILDI")
  /// undan oldin chiqib ketmaydi.
  final Map<String, Future<void>> _preparing = <String, Future<void>>{};

  /// Hujjatni chop etish navbatiga qo'yadi. [openDrawer] — naqd to'lovda chek bilan birga kassa qutisi ochiladi.
  ///
  /// Rasm rejimida quti chizishni kutmay, oldin ochiladi. Rasm chizilmasa (xato yoki [drawLimit] dan uzoq) hujjat bir
  /// marta oddiy harflarda chiqadi.
  Future<PrintJob> print(
    PrinterConfig printer,
    PrintLayout layout, {
    bool openDrawer = false,
  }) async {
    final bool kickFirst = openDrawer && renderer.usesImage(layout, printer);
    if (kickFirst) this.openDrawer(printer);
    final Future<void>? before = _preparing[printer.id];
    final Completer<void> ready = Completer<void>();
    _preparing[printer.id] = ready.future;
    try {
      if (before != null) await before;
      final Uint8List? drawn = await _draw(printer, layout);
      return queue.submit(
        printer,
        drawn ??
            renderer.renderText(
              layout,
              printer,
              openDrawer: openDrawer && !kickFirst,
            ),
        title: layout.title,
        picture: drawn != null,
      );
    } finally {
      if (identical(_preparing[printer.id], ready.future)) {
        unawaited(_preparing.remove(printer.id));
      }
      ready.complete();
    }
  }

  /// `null` — oddiy harflarda chiqadi.
  Future<Uint8List?> _draw(PrinterConfig printer, PrintLayout layout) async {
    final Stopwatch? late = _late;
    if (renderer.usesImage(layout, printer) &&
        (late == null || late.elapsed > _rest)) {
      _late = null;
      var given = false;
      try {
        return await renderer
            .renderImage(layout, printer, cancelled: () => given)
            .timeout(drawLimit);
      } on Object catch (e, stack) {
        given = true;
        if (e is TimeoutException) _late = Stopwatch()..start();
        FlutterError.reportError(
          FlutterErrorDetails(
            exception: e,
            stack: stack,
            library: 'pos_hardware',
            context: ErrorDescription(
              'drawing "${layout.title}" for a printer',
            ),
          ),
        );
      }
    }
    return null;
  }

  /// Stiker yoki yorliqni label printerga chop etish navbatiga qo'yadi (TSPL, mavjud transportlar orqali). [copies] —
  /// bir xil yorliqdan nechta (qatorda 3 ta stakan bo'lsa, har biri o'z "2/3" yozuvi bilan alohida yorliq).
  Future<PrintJob> printLabel(
    PrinterConfig printer,
    LabelLayout layout, {
    int copies = 1,
    LabelPrintOptions options = const LabelPrintOptions(),
  }) async {
    final Uint8List bytes = await labelRenderer.render(
      layout,
      copies: copies,
      options: options,
    );
    return queue.submit(printer, bytes, title: layout.title);
  }

  /// Sinov sahifasi (printer sozlamasida "Sinov chop etish"; [storeName] — sahifa boshida do'kon nomi).
  Future<PrintJob> testPrint(
    PrinterConfig printer, {
    DateTime? now,
    String? storeName,
  }) => print(
    printer,
    buildTestPage(printer, now: now ?? DateTime.now(), storeName: storeName),
  );

  /// Kassa qutisini ochish (kirim/chiqim, naqd to'lov).
  PrintJob openDrawer(PrinterConfig printer) =>
      queue.openDrawer(printer, renderer.drawerKick(printer));

  Future<PrinterStatus> status(PrinterConfig printer) =>
      queue.checkStatus(printer);

  Future<void> dispose() => queue.dispose();
}

/// Sinov sahifasi: printer nomi va manzili, qog'oz, jadval, o'zbek (lotin va kirill) harflari, ustunlar o'lchagichi,
/// shrift kattaliklari va QR. Lotin "oʻ gʻ ʼ" to'g'ri chiqsa — rasm rejimi ishlayapti; "o' g' '" chiqsa — matn rejimi.
/// Kirill qatori "?" yoki boshqa belgilar bilan chiqsa — printerdagi jadval (kod sahifasi) noto'g'ri tanlangan.
PrintLayout buildTestPage(
  PrinterConfig printer, {
  required DateTime now,
  String? storeName,
}) {
  final PrintWriter w = PrintWriter(printer.paper);
  final int chars = printer.paper.chars;
  // A picture uses neither the printer's letters nor its columns
  final bool letters = printer.textMode != PrintTextMode.image;
  final String store = (storeName ?? '').trim();
  if (store.isNotEmpty) w.center(store, bold: true);
  w.center('SINOV CHOP ETISH', bold: true, size: PrintTextSize.large);
  w.divider('=');
  w.text('Printer: ${printer.name}');
  w.text(printer.target.description);
  w.text(
    "Qog'oz: ${printer.paper == PaperWidth.mm58 ? 58 : 80} mm, $chars belgi",
  );
  if (letters) {
    w.text(
      'Jadval: ${printer.codePage.name} (ESC t ${printer.codePage.table})',
    );
  }
  w.text('Rejim: ${printer.textMode.name}');
  w.text('Vaqt: ${formatReceiptDateTime(now)}');
  w.divider();
  w.text('Lotin: Oʻzbekiston, gʻalla, maʼlumot');
  w.text("ASCII: O'zbekiston, g'alla, ma'lumot");
  w.text('Kirill: Ўзбекистон, қишлоқ, ғалла, ҳаёт');
  if (letters) w.text('Kod sahifasi: АБВГДЕЁЖЗ абвгдеёжз Ўў Ққ Ғғ Ҳҳ №');
  w.text('Rus: Съешь же ещё этих мягких булок');
  w.divider();
  if (letters) {
    w.text(<int>[for (var i = 1; i <= chars; i++) i % 10].join());
  }
  w.pair('Osh (devzira) 2.5 kg', '400 000');
  w.text('Chapda');
  w.text('Markazda', align: PrintAlign.center);
  w.text("O'ngda", align: PrintAlign.right);
  w.text('Qalin matn', bold: true);
  w.text('Baland', size: PrintTextSize.tall);
  w.text('Katta', size: PrintTextSize.large);
  w.center(' NUSXA ', inverted: true, bold: true);
  w.feed();
  w.qr('https://rizqim.uz', moduleSize: 5);
  w.center('Printer ishlayapti');
  w.cut();
  return w.build(title: 'Sinov: ${printer.name}');
}
