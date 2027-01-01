import 'paper_block.dart';
import 'print_line.dart';

/// Matn uzunligi belgilarda (Unicode kod nuqtalari: "oʻ" ham, "o'" ham ikki belgi).
int textWidth(String text) => text.runes.length;

String _take(String text, int count) =>
    String.fromCharCodes(text.runes.take(count));

String _skip(String text, int count) =>
    String.fromCharCodes(text.runes.skip(count));

/// [text] ni [width] belgili qatorlarga bo'ladi: so'z chegarasida, juda uzun so'z — qattiq bo'linadi. Bo'sh matn —
/// bitta bo'sh qator. Qatordagi ortiqcha bo'shliqlar olib tashlanadi.
List<String> wrapText(String text, int width) {
  if (width <= 0) throw ArgumentError.value(width, 'width', 'must be > 0');
  final List<String> out = <String>[];
  for (final String paragraph in text.split('\n')) {
    final List<String> words = paragraph
        .split(RegExp(r'\s+'))
        .where((String w) => w.isNotEmpty)
        .toList();
    if (words.isEmpty) {
      out.add('');
      continue;
    }
    var line = '';
    for (var word in words) {
      while (textWidth(word) > width) {
        // uzun so'z: joriy qatorni yopib, so'zni bo'lib chiqaramiz
        if (line.isNotEmpty) {
          out.add(line);
          line = '';
        }
        out.add(_take(word, width));
        word = _skip(word, width);
      }
      if (word.isEmpty) continue;
      if (line.isEmpty) {
        line = word;
      } else if (textWidth(line) + 1 + textWidth(word) <= width) {
        line = '$line $word';
      } else {
        out.add(line);
        line = word;
      }
    }
    if (line.isNotEmpty) out.add(line);
  }
  return out;
}

/// [text] o'ngga [width] gacha bo'shliq bilan to'ldiriladi (kesilmaydi).
String padRight(String text, int width) {
  final int pad = width - textWidth(text);
  return pad > 0 ? text + ' ' * pad : text;
}

/// [text] chapdan [width] gacha bo'shliq bilan to'ldiriladi.
String padLeft(String text, int width) {
  final int pad = width - textWidth(text);
  return pad > 0 ? ' ' * pad + text : text;
}

/// Hujjatni yig'adi: har chaqiruv ham matn qatorlarini ([lines]: so'zlarni bo'lish, "nom ....... summa" ustunlari,
/// chiziqlar), ham rasm bo'lagini ([blocks]) qo'shadi — ikki xil harfda bir xil ma'lumot chiqadi. Har [PrintText] qog'oz
/// kengligiga ([PaperWidth.chars] / shrift kengligi) sig'adi.
class PrintWriter {
  PrintWriter(this.paper);

  final PaperWidth paper;
  final List<PrintLine> lines = <PrintLine>[];
  final List<PaperBlock> blocks = <PaperBlock>[];

  /// [size] shriftda qatorga sig'adigan belgilar.
  int widthFor([PrintTextSize size = PrintTextSize.normal]) =>
      paper.chars ~/ size.width;

  /// Matn (kerak bo'lsa bir necha qatorga bo'linadi). [font] — rasmda boshqa o'lcham kerak bo'lsa.
  void text(
    String text, {
    PrintAlign align = PrintAlign.left,
    bool bold = false,
    PrintTextSize size = PrintTextSize.normal,
    bool inverted = false,
    int indent = 0,
    PaperFont? font,
  }) {
    blocks.add(
      PaperText(
        text.trim(),
        font: font ?? (inverted ? _bannerFont(size) : paperFontOf(size)),
        align: align,
        bold: bold,
        inverted: inverted,
        indent: indent,
      ),
    );
    _text(
      text,
      align: align,
      bold: bold,
      size: size,
      inverted: inverted,
      indent: indent,
    );
  }

  static PaperFont _bannerFont(PrintTextSize size) =>
      size.isNormal ? PaperFont.strong : paperFontOf(size);

  void _text(
    String text, {
    PrintAlign align = PrintAlign.left,
    bool bold = false,
    PrintTextSize size = PrintTextSize.normal,
    bool inverted = false,
    int indent = 0,
  }) {
    final int width = widthFor(size) - indent;
    // Sig'adigan bitta qator o'zgarmaydi (" NUSXA " kabi inversiya belgilarining chetidagi bo'shliqlar qoladi)
    final List<String> parts = !text.contains('\n') && textWidth(text) <= width
        ? <String>[text]
        : wrapText(text, width);
    for (final String line in parts) {
      lines.add(
        PrintText(
          indent > 0 ? '${' ' * indent}$line' : line,
          align: align,
          bold: bold,
          size: size,
          inverted: inverted,
        ),
      );
    }
  }

  void center(
    String text, {
    bool bold = false,
    PrintTextSize size = PrintTextSize.normal,
    bool inverted = false,
    PaperFont? font,
  }) => this.text(
    text,
    align: PrintAlign.center,
    bold: bold,
    size: size,
    inverted: inverted,
    font: font,
  );

  /// Bir-biriga yaqin qisqa ma'lumotlar o'rtada, mayda: "Namuna MChJ · STIR 300000000". Printer harflarida vergul bilan,
  /// bir qatorga sig'masa har biri alohida.
  void facts(List<String> parts) {
    if (parts.isEmpty) return;
    blocks.add(
      PaperText(
        parts.join(' · '),
        font: PaperFont.note,
        align: PrintAlign.center,
      ),
    );
    final String joined = parts.join(', ');
    for (final String line
        in textWidth(joined) <= widthFor() ? <String>[joined] : parts) {
      _text(line, align: PrintAlign.center);
    }
  }

  /// Chapda [left], o'ngda [right] ("Jami: ........ 450 000"). Chap matn uzun bo'lsa bo'linadi va [right] oxirgi
  /// qatorga qo'yiladi; joy yetmasa — alohida qatorda o'ngga tekislanadi. [indent] — chap matnning chekinishi.
  ///
  /// Rasmda nomdan keyingi ikki nuqta tushib qoladi; u yerda faqat bir tomoni qalin bo'lishi mumkin ([leftBold],
  /// [rightBold]), printer harflarida esa qator butunicha ([bold]).
  void pair(
    String left,
    String right, {
    bool bold = false,
    PrintTextSize size = PrintTextSize.normal,
    int indent = 0,
    PaperFont? font,
    PaperFont? rightFont,
    bool? leftBold,
    bool? rightBold,
  }) {
    final String label = left.trim();
    if (label.isEmpty && right.trim().isEmpty) return;
    blocks.add(
      PaperPair(
        label.endsWith(':') ? label.substring(0, label.length - 1) : label,
        right.trim(),
        font: font ?? paperFontOf(size),
        rightFont: rightFont,
        leftBold: leftBold ?? bold,
        rightBold: rightBold ?? bold,
        indent: indent,
      ),
    );
    _pair(left, right, bold: bold, size: size, indent: indent);
  }

  void _pair(
    String left,
    String right, {
    bool bold = false,
    PrintTextSize size = PrintTextSize.normal,
    int indent = 0,
  }) {
    final int width = widthFor(size);
    final int rightWidth = textWidth(right);
    final String prefix = ' ' * indent;
    final List<String> wrapped = left.isEmpty
        ? <String>['']
        : wrapText(left, width - indent);
    for (var i = 0; i < wrapped.length - 1; i++) {
      lines.add(PrintText('$prefix${wrapped[i]}', bold: bold, size: size));
    }
    final String last = '$prefix${wrapped.last}';
    if (rightWidth == 0) {
      lines.add(PrintText(last, bold: bold, size: size));
    } else if (textWidth(last) + 1 + rightWidth <= width) {
      lines.add(
        PrintText(
          padRight(last, width - rightWidth) + right,
          bold: bold,
          size: size,
        ),
      );
    } else {
      if (last.trim().isNotEmpty) {
        lines.add(PrintText(last, bold: bold, size: size));
      }
      for (final String part in wrapText(right, width)) {
        lines.add(PrintText(padLeft(part, width), bold: bold, size: size));
      }
    }
  }

  /// Yakuniy summa (katta): "JAMI:            417 000", rasmda yoniga "so'm" ham yoziladi.
  void total(String label, String amount) {
    blocks.add(PaperTotal(label, amount));
    _pair('$label:', amount, bold: true, size: PrintTextSize.tall);
  }

  /// Taomlar jadvali. Printer harflarida har taom: nom, tarkibi, "2 x 25 000 ....... 50 000", chegirmasi, kodlari.
  void table(List<PaperRow> rows) {
    if (rows.isEmpty) return;
    blocks.add(PaperTable(rows));
    for (final PaperRow row in rows) {
      _text(row.name);
      for (final String note in row.notes) {
        _text(paperPart(note), indent: 2);
      }
      _pair('${row.quantity} x ${row.price}', row.amount, indent: 2);
      if (row.discount != null) _pair('Chegirma', row.discount!, indent: 2);
      for (final String line in row.fine) {
        _text(line, indent: 2);
      }
    }
  }

  /// Oshxona chekidagi taomlar: uzoqdan o'qiladigan katta harfda, modifikator va izohlar ostida.
  void dishes(List<PaperDish> dishes) {
    if (dishes.isEmpty) return;
    blocks.add(PaperDishes(dishes));
    for (final PaperDish dish in dishes) {
      _text(
        '${dish.off || dish.moved ? '- ' : ''}'
        '${dish.brand == null ? '' : '[${dish.brand}] '}'
        '${dish.quantity}${dish.counted ? ' x' : ''} ${dish.name}',
        bold: true,
        size: PrintTextSize.tall,
      );
      for (final String note in dish.notes) {
        _text(paperPart(note), indent: 4);
      }
      if (dish.warning != null) {
        _text('! ${dish.warning}', indent: 4, bold: true);
      }
    }
  }

  void divider([String char = '-']) {
    blocks.add(PaperRule(solid: char == '='));
    lines.add(PrintDivider(char));
  }

  void feed([int count = 1]) {
    blocks.add(PaperSpace(count));
    lines.add(PrintFeed(count));
  }

  /// QR kod; [beside] — rasmda yonida, printer harflarida undan oldin chiqadigan qatorlar.
  void qr(
    String data, {
    int moduleSize = 6,
    List<String> beside = const <String>[],
  }) {
    blocks.add(PaperQr(data, moduleSize: moduleSize, beside: beside));
    for (final String line in beside) {
      _text(line);
    }
    lines.add(PrintQr(data, moduleSize: moduleSize));
  }

  void cut() {
    blocks.add(const PaperCut());
    lines.add(const PrintCut());
  }

  PrintLayout build({String title = ''}) => PrintLayout(
    paper,
    List<PrintLine>.unmodifiable(lines),
    title: title,
    blocks: List<PaperBlock>.unmodifiable(blocks),
  );
}

/// P6-31: kombo tarkibi printer harflarida: tire (—, –) oddiy "-" bilan — jadvalda yo'q bitta belgi uchun butun chek
/// rasm rejimiga o'tmasin.
String paperPart(String text) => text.replaceAll('—', '-').replaceAll('–', '-');
