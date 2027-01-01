import 'print_line.dart';

/// Chek va oshxona chekining ko'rinishi (kassa sozlamasida tanlanadi).
enum PaperLook {
  simple('simple', 'Sodda'),
  full('full', "To'liq");

  const PaperLook(this.value, this.label);

  /// Saqlanadigan qiymat.
  final String value;
  final String label;

  static PaperLook? fromValue(String? value) {
    for (final PaperLook look in values) {
      if (look.value == value) return look;
    }
    return null;
  }
}

/// Rasmda chiziladigan shrift: nuqtadagi o'lcham 80 mm ([size]) va 58 mm ([small]) qog'ozda.
enum PaperFont {
  fine(18, 17),
  note(20, 18),
  body(23, 21),
  unit(24, 20, heavy: true),
  strong(26, 23, heavy: true),
  title(28, 25, heavy: true, spacing: 1),
  code(34, 27, heavy: true, height: 1.15),
  dish(36, 31, heavy: true, height: 1.1),
  name(42, 33, heavy: true, height: 1.15, spacing: 0.5),
  total(44, 35, heavy: true, height: 1.1),
  number(130, 110, heavy: true, height: 1.1);

  const PaperFont(
    this.size,
    this.small, {
    this.heavy = false,
    this.height = 1.3,
    this.spacing = 0,
  });

  final double size;
  final double small;

  /// Doim qalin.
  final bool heavy;

  /// Qator balandligi (shrift o'lchamiga nisbatan).
  final double height;
  final double spacing;

  double sizeOn(PaperWidth paper) => paper == PaperWidth.mm58 ? small : size;
}

/// Hujjatning rasm uchun bo'lagi: [PrintLine] dagi bilan bir xil ma'lumot, lekin belgilar katagiga bo'linmagan. Joyini
/// (ustunlar, qatorga bo'lish) chizuvchi haqiqiy harf kengligi bo'yicha hisoblaydi.
sealed class PaperBlock {
  const PaperBlock();
}

final class PaperText extends PaperBlock {
  const PaperText(
    this.text, {
    this.font = PaperFont.body,
    this.align = PrintAlign.left,
    this.bold = false,
    this.inverted = false,
    this.indent = 0,
  });

  final String text;
  final PaperFont font;
  final PrintAlign align;
  final bool bold;

  /// Oq matn qora fonda: markazda bo'lsa butun kenglikdagi lenta, chapda bo'lsa matn kengligida.
  final bool inverted;

  /// Chapdan chekinish, harf kengligida (matn rejimidagi bo'shliqlar soni).
  final int indent;
}

/// Chapda nom, o'ngda qiymat.
final class PaperPair extends PaperBlock {
  const PaperPair(
    this.left,
    this.right, {
    this.font = PaperFont.body,
    this.rightFont,
    this.leftBold = false,
    this.rightBold = false,
    this.indent = 0,
  });

  final String left;
  final String right;
  final PaperFont font;

  /// `null` — [font].
  final PaperFont? rightFont;
  final bool leftBold;
  final bool rightBold;
  final int indent;
}

/// Yakuniy summa: "JAMI        417 000 so'm".
final class PaperTotal extends PaperBlock {
  const PaperTotal(this.label, this.amount, {this.unit = "so'm"});

  final String label;
  final String amount;
  final String unit;
}

/// Chiziq: [solid] — yaxlit, aks holda uzuq.
final class PaperRule extends PaperBlock {
  const PaperRule({this.solid = false});

  final bool solid;
}

final class PaperSpace extends PaperBlock {
  const PaperSpace([this.lines = 1]);

  final int lines;
}

/// Hisob yoki chekdagi bitta taom.
final class PaperRow {
  const PaperRow({
    required this.name,
    required this.quantity,
    required this.price,
    required this.amount,
    this.notes = const <String>[],
    this.discount,
    this.fine = const <String>[],
  });

  final String name;
  final String quantity;
  final String price;
  final String amount;

  /// Nom ostida: kombo tarkibi, modifikatorlar.
  final List<String> notes;

  /// Qatorning o'z chegirmasi ("-5 000").
  final String? discount;

  /// Mayda yozuv: MXIK, QQS, qadoq kodi.
  final List<String> fine;
}

/// Taomlar jadvali: "Nomi, Soni, Narxi, Jami". Ustunlar sig'masa (58 mm, juda katta summa) — nom, ostida "soni × narxi"
/// va summa.
final class PaperTable extends PaperBlock {
  const PaperTable(this.rows);

  final List<PaperRow> rows;
}

/// Oshxona chekidagi taom.
final class PaperDish {
  const PaperDish({
    required this.quantity,
    required this.name,
    this.counted = true,
    this.off = false,
    this.moved = false,
    this.brand,
    this.notes = const <String>[],
    this.warning,
  });

  /// "2", "1.5 kg".
  final String quantity;

  /// Donalab ("2 ×"); o'lchanadigan taomda `false`.
  final bool counted;

  /// Pishirilmaydi (o'chirildi): miqdor oldida minus.
  final bool off;

  /// Carried to another table. The picture shows no minus: the kitchen still makes the same number.
  final bool moved;
  final String? brand;
  final String name;
  final List<String> notes;

  /// Qora fonda oq yozuv: taom izohi.
  final String? warning;
}

final class PaperDishes extends PaperBlock {
  const PaperDishes(this.dishes);

  final List<PaperDish> dishes;
}

/// QR kod. [beside] — yonida (58 mm da ostida) turadigan qatorlar; bo'sh bo'lsa QR o'rtada.
final class PaperQr extends PaperBlock {
  const PaperQr(
    this.data, {
    this.moduleSize = 6,
    this.beside = const <String>[],
  });

  final String data;

  /// Printerning o'zi chizsa katak o'lchami.
  final int moduleSize;
  final List<String> beside;
}

final class PaperCut extends PaperBlock {
  const PaperCut();
}

/// Faqat matn qatorlaridan yig'ilgan hujjat ([PrintLayout.blocks] berilmagan) uchun.
List<PaperBlock> blocksOfLines(List<PrintLine> lines) => <PaperBlock>[
  for (final PrintLine line in lines)
    switch (line) {
      PrintText() => PaperText(
        line.text.trim(),
        font: paperFontOf(line.size),
        align: line.align,
        bold: line.bold,
        inverted: line.inverted,
      ),
      PrintDivider() => PaperRule(solid: line.char == '='),
      PrintFeed() => PaperSpace(line.lines),
      PrintQr() => PaperQr(line.data, moduleSize: line.moduleSize),
      PrintCut() => const PaperCut(),
    },
];

PaperFont paperFontOf(PrintTextSize size) => switch (size.height) {
  1 => PaperFont.body,
  2 => size.width == 1 ? PaperFont.title : PaperFont.name,
  _ => PaperFont.number,
};
