import 'dart:typed_data';

import 'package:pos_core/pos_core.dart';
import 'package:pos_core/qr.dart';

import '../printer/printer.dart';
import '../raster/mono_bitmap.dart';
import '../raster/paper_rasterizer.dart';
import 'esc_pos_builder.dart';

/// `pos_core` joylashuvini ([PrintLayout]) printer baytlariga aylantiradi: matn rejimi (printer shrifti, jadval
/// bo'yicha kodlash) yoki rasm rejimi (butun hujjat, QR ham, 1 bitli rasm; kesish — oddiy ESC/POS buyrug'i).
class LayoutRenderer {
  const LayoutRenderer({this.rasterizer = const PaperRasterizer()});

  final PaperRasterizer rasterizer;

  /// [config] rejimiga ko'ra rasm kerakmi: `auto` da — matnda printer jadvalida yo'q belgi bo'lsa.
  bool usesImage(PrintLayout layout, PrinterConfig config) =>
      switch (config.textMode) {
        PrintTextMode.text => false,
        PrintTextMode.image => true,
        PrintTextMode.auto => !layout.texts.every(config.codePage.canEncode),
      };

  /// Matn rejimi (sof Dart, Flutter dvigatelisiz).
  Uint8List renderText(
    PrintLayout layout,
    PrinterConfig config, {
    bool openDrawer = false,
  }) {
    final EscPosBuilder b = EscPosBuilder(codePage: config.codePage)..init();
    if (openDrawer) _drawer(b, config);
    for (final PrintLine line in layout.lines) {
      switch (line) {
        case PrintText():
          b
            ..align(_align(line.align))
            ..bold(line.bold)
            ..size(width: line.size.width, height: line.size.height)
            ..invert(line.inverted)
            ..textLine(line.text);
          if (line.bold) b.bold(false);
          if (!line.size.isNormal) b.size();
          if (line.inverted) b.invert(false);
          if (line.align != PrintAlign.left) b.align(EscPosAlign.left);
        case PrintDivider():
          b.textLine(line.char * layout.paper.chars);
        case PrintFeed():
          b.feed(line.lines);
        case PrintQr():
          _qr(b, line);
        case PrintCut():
          _cut(b, config);
      }
    }
    return b.build();
  }

  /// Rasm rejimi; kassa qutisi alohida, chizishni kutmay ochiladi ([drawerKick]). [cancelled] `true` qaytarsa chizish
  /// to'xtaydi (natija endi kerak emas).
  Future<Uint8List> renderImage(
    PrintLayout layout,
    PrinterConfig config, {
    bool Function()? cancelled,
  }) async {
    final EscPosBuilder b = EscPosBuilder(codePage: config.codePage)..init();
    final List<PaperBlock> blocks = <PaperBlock>[];

    Future<void> flush() async {
      if (blocks.isEmpty) return;
      await for (final MonoBitmap band in rasterizer.rasterize(
        List<PaperBlock>.of(blocks),
        layout.paper,
        fontFamily: config.fontFamily,
        cancelled: cancelled,
      )) {
        b.rasterImage(band);
      }
      blocks.clear();
    }

    for (final PaperBlock block in layout.blocks) {
      switch (block) {
        case PaperCut():
          await flush();
          _cut(b, config);
        case PaperQr(:final String data) when !_drawable(data):
          // Juda uzun havola: kodni printerning o'zi chizadi
          blocks.addAll(<PaperBlock>[
            for (final String line in block.beside)
              PaperText(line, font: PaperFont.note),
          ]);
          await flush();
          _qr(b, PrintQr(data, moduleSize: block.moduleSize));
        default:
          blocks.add(block);
      }
    }
    await flush();
    return b.build();
  }

  static bool _drawable(String data) {
    try {
      QrCode.encode(data);
      return true;
    } on QrTooLongException {
      return false;
    }
  }

  /// Faqat kassa qutisini ochish baytlari.
  Uint8List drawerKick(PrinterConfig config) =>
      (EscPosBuilder(codePage: config.codePage)
            ..init()
            ..openCashDrawer(pin: config.drawerPin))
          .build();

  void _drawer(EscPosBuilder b, PrinterConfig config) =>
      b.openCashDrawer(pin: config.drawerPin);

  void _qr(EscPosBuilder b, PrintQr line) => b
    ..align(EscPosAlign.center)
    ..qrCode(line.data, moduleSize: line.moduleSize)
    ..newLine()
    ..align(EscPosAlign.left);

  void _cut(EscPosBuilder b, PrinterConfig config) {
    if (config.hasCutter) {
      b
        ..feed(1)
        ..cut();
    } else {
      b.feed(5);
    }
  }

  EscPosAlign _align(PrintAlign a) => switch (a) {
    PrintAlign.left => EscPosAlign.left,
    PrintAlign.center => EscPosAlign.center,
    PrintAlign.right => EscPosAlign.right,
  };
}
