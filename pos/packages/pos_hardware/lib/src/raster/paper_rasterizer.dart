import 'dart:math' as math;
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:flutter/painting.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_core/qr.dart';

import 'mono_bitmap.dart';

const Color _black = Color(0xFF000000);
const Color _white = Color(0xFFFFFFFF);

/// Hujjat bo'laklarini ([PaperBlock]) "Chiroyli" harflarda 1 bitli rasmga chizadi. Kenglik qog'oz nuqtalarida (58 mm —
/// 384, 80 mm — 576). Flutter dvigateli kerak (ilovada yoki `flutter test` ichida `tester.runAsync` bilan).
class PaperRasterizer {
  const PaperRasterizer({
    this.fontFamily = defaultFontFamily,
    this.bandHeight = 256,
  });

  /// Ilova `pubspec.yaml` da shu nom bilan e'lon qiladi (600 va 800); topilmasa tizim shrifti chiziladi.
  static const String defaultFontFamily = 'Montserrat';

  final String fontFamily;

  /// Bir martada chiziladigan qatorlar: uzun hujjat ham katta xotira so'ramaydi va ekranni ushlab qolmaydi.
  final int bandHeight;

  /// Bir o'tirishda joylashtirish uchun eng ko'p vaqt: undan keyin ekranga navbat beriladi.
  static const Duration _slice = Duration(milliseconds: 6);

  /// Joylashtiradi (chizmaydi): oldindan ko'rish uchun darhol.
  PaperPicture compose(
    List<PaperBlock> blocks,
    PaperWidth paper, {
    String? fontFamily,
  }) {
    final _Composer c = _Composer(paper, fontFamily ?? this.fontFamily);
    c.run(blocks).forEach((_) {});
    return c.picture();
  }

  /// [blocks] → yuqoridan pastga ketma-ket bo'laklar. [cancelled] `true` qaytarsa chizish to'xtaydi.
  Stream<MonoBitmap> rasterize(
    List<PaperBlock> blocks,
    PaperWidth paper, {
    String? fontFamily,
    bool Function()? cancelled,
  }) async* {
    final _Composer c = _Composer(paper, fontFamily ?? this.fontFamily);
    final Stopwatch slice = Stopwatch()..start();
    PaperPicture? picture;
    try {
      for (final void _ in c.run(blocks)) {
        if (slice.elapsed < _slice) continue;
        await Future<void>.delayed(Duration.zero);
        if (cancelled?.call() ?? false) return;
        slice.reset();
      }
      picture = c.picture();
      for (var top = 0; top < picture.height; top += bandHeight) {
        if (cancelled?.call() ?? false) return;
        yield await _band(
          picture,
          top,
          math.min(bandHeight, picture.height - top),
        );
      }
    } finally {
      c.dispose();
    }
  }

  Future<MonoBitmap> _band(PaperPicture picture, int top, int rows) async {
    final ui.PictureRecorder recorder = ui.PictureRecorder();
    final Canvas canvas = Canvas(recorder)
      ..drawRect(
        Rect.fromLTWH(0, 0, picture.width.toDouble(), rows.toDouble()),
        Paint()..color = _white,
      )
      ..translate(0, -top.toDouble());
    picture.paint(canvas, from: top, to: top + rows);
    final ui.Picture drawn = recorder.endRecording();
    ui.Image? image;
    try {
      image = await drawn.toImage(picture.width, rows);
      final ByteData? rgba = await image.toByteData(
        format: ui.ImageByteFormat.rawRgba,
      );
      if (rgba == null) throw StateError('Could not read the rendered image');
      return MonoBitmap.fromRgba(
        rgba.buffer.asUint8List(rgba.offsetInBytes, rgba.lengthInBytes),
        picture.width,
        rows,
      );
    } finally {
      image?.dispose();
      drawn.dispose();
    }
  }
}

/// Joylashtirilgan hujjat: nima qayerda turadi. Printer uchun bo'laklab, ekranda oldindan ko'rish uchun butunicha
/// chiziladi; keyin [dispose].
final class PaperPicture {
  PaperPicture._(this.width, this.height, this._marks);

  final int width;
  final int height;
  final List<_Mark> _marks;

  /// Biror yozuv qog'ozdan chiqib ketganmi (testlar uchun: hech narsa kesilmasligi kerak).
  @visibleForTesting
  bool get overflow =>
      _marks.any((_Mark m) => m.left < -1 || m.right > width + 1);

  /// [from] va [to] qatorlari orasiga tushadigan hamma narsani chizadi.
  void paint(Canvas canvas, {int from = 0, int? to}) {
    final int end = to ?? height;
    for (final _Mark m in _marks) {
      if (m.top < end && m.bottom > from) m.paint(canvas);
    }
  }

  void dispose() {
    for (final _Mark m in _marks) {
      m.dispose();
    }
  }
}

sealed class _Mark {
  double get top;
  double get bottom;
  double get left;
  double get right;
  void paint(Canvas canvas);
  void dispose() {}
}

final class _TextMark extends _Mark {
  _TextMark(this.painter, this.at);

  final TextPainter painter;
  final Offset at;

  // Letters may stand a little out of their line box
  @override
  double get top => at.dy - 8;
  @override
  double get bottom => at.dy + painter.height + 8;
  @override
  double get left => at.dx;
  @override
  double get right => at.dx + painter.width;
  @override
  void paint(Canvas canvas) => painter.paint(canvas, at);
  @override
  void dispose() => painter.dispose();
}

final class _BoxMark extends _Mark {
  _BoxMark(this.rect);

  final Rect rect;

  @override
  double get top => rect.top;
  @override
  double get bottom => rect.bottom;
  @override
  double get left => rect.left;
  @override
  double get right => rect.right;
  @override
  void paint(Canvas canvas) => canvas.drawRect(rect, Paint()..color = _black);
}

final class _DashMark extends _Mark {
  _DashMark(this.top, this.width);

  @override
  final double top;
  final double width;

  @override
  double get bottom => top + 2;
  @override
  double get left => 0;
  @override
  double get right => width;
  @override
  void paint(Canvas canvas) {
    final Paint paint = Paint()..color = _black;
    for (var x = 0.0; x < width; x += 9) {
      canvas.drawRect(Rect.fromLTWH(x, top, 6, 2), paint);
    }
  }
}

final class _QrMark extends _Mark {
  _QrMark(this.code, this.at, this.module);

  final QrCode code;
  final Offset at;
  final int module;

  @override
  double get top => at.dy;
  @override
  double get bottom => at.dy + code.size * module;
  @override
  double get left => at.dx;
  @override
  double get right => at.dx + code.size * module;
  @override
  void paint(Canvas canvas) {
    final Paint paint = Paint()..color = _black;
    for (var row = 0; row < code.size; row++) {
      for (var col = 0; col < code.size; col++) {
        if (!code.isDark(row, col)) continue;
        canvas.drawRect(
          Rect.fromLTWH(
            at.dx + col * module,
            at.dy + row * module,
            module.toDouble(),
            module.toDouble(),
          ),
          paint,
        );
      }
    }
  }
}

/// Bo'laklarni haqiqiy harf kengligi bo'yicha joylashtiradi. O'lchamlar namunadan (80 mm = 576 nuqta).
class _Composer {
  _Composer(this.paper, this.family) : width = paper.dots.toDouble();

  final PaperWidth paper;
  final String family;
  final double width;
  final List<_Mark> _marks = <_Mark>[];
  double _y = 0;
  bool _afterRule = false;

  bool get _narrow => paper == PaperWidth.mm58;

  /// Chiziqning ikki tomonidagi bo'sh joy.
  double get _ruleGap => _narrow ? 10 : 12;

  PaperPicture picture() =>
      PaperPicture._(paper.dots, math.max(1, _y.ceil()), _marks);

  void dispose() {
    for (final _Mark m in _marks) {
      m.dispose();
    }
  }

  /// Har bo'lak (jadvalda har taom) dan keyin to'xtash joyi beradi.
  Iterable<void> run(List<PaperBlock> blocks) sync* {
    for (final PaperBlock block in blocks) {
      switch (block) {
        case PaperText():
          _text(block);
        case PaperPair():
          _pair(block);
        case PaperTotal():
          _total(block);
        case PaperRule():
          _rule(block.solid);
        case PaperSpace():
          _y += 16.0 * block.lines;
        case PaperTable():
          yield* _table(block.rows);
        case PaperDishes():
          yield* _dishes(block.dishes);
        case PaperQr():
          _qr(block);
        case PaperCut():
          break;
      }
      _afterRule = block is PaperRule;
      yield null;
    }
  }

  /// Son ikki qatorga bo'linmaydi: "12 345 678 000".
  static String _unbroken(String text) => text.replaceAll(_digitGap, '\u00A0');
  static final RegExp _digitGap = RegExp(r'(?<=\d) (?=\d)');

  TextPainter _painter(
    String text,
    PaperFont font, {
    bool bold = false,
    bool inverted = false,
    double? maxWidth,
    TextAlign align = TextAlign.left,
    double scale = 1,
  }) {
    final double limit = maxWidth ?? double.infinity;
    final TextPainter p = TextPainter(
      text: TextSpan(
        text: _unbroken(text),
        style: TextStyle(
          fontFamily: family,
          fontSize: font.sizeOn(paper) * scale,
          height: font.height,
          leadingDistribution: TextLeadingDistribution.even,
          letterSpacing: font.spacing,
          fontWeight: bold || font.heavy ? FontWeight.w800 : FontWeight.w600,
          fontFeatures: const <FontFeature>[FontFeature.tabularFigures()],
          color: inverted ? _white : _black,
        ),
      ),
      textDirection: TextDirection.ltr,
      textAlign: align,
      textWidthBasis: TextWidthBasis.longestLine,
    )..layout(maxWidth: limit);
    // A word wider than the paper in big letters: smaller letters rather than a word broken in two
    final double word = p.minIntrinsicWidth;
    if (word > limit && scale > 0.5 && font.sizeOn(paper) * scale > 24) {
      p.dispose();
      return _painter(
        text,
        font,
        bold: bold,
        inverted: inverted,
        maxWidth: maxWidth,
        align: align,
        scale: math.max(0.5, scale * limit / word * 0.99),
      );
    }
    return p;
  }

  void _put(TextPainter p, double x, double y) =>
      _marks.add(_TextMark(p, Offset(x.roundToDouble(), y.roundToDouble())));

  double _base(TextPainter p) =>
      p.computeDistanceToActualBaseline(TextBaseline.alphabetic);

  double _indent(int chars) => chars * (_narrow ? 9.0 : 10.0);

  /// " · " bilan ulangan ma'lumotlar bir qatorga sig'masa nuqta joyidan bo'linadi.
  String _byDots(String text, PaperFont font, double room) {
    final List<String> parts = text.split(' · ');
    if (parts.length == 1) return text;
    final StringBuffer out = StringBuffer();
    var line = '';
    for (final String part in parts) {
      final String longer = line.isEmpty ? part : '$line · $part';
      final TextPainter p = _painter(longer, font);
      final bool fits = p.width <= room;
      p.dispose();
      if (fits || line.isEmpty) {
        line = longer;
      } else {
        out.writeln(line);
        line = part;
      }
    }
    out.write(line);
    return out.toString();
  }

  void _text(PaperText b) {
    if (b.text.isEmpty) return;
    _beforeName(b.font);
    final bool banner = b.inverted && b.align == PrintAlign.center;
    final double side = b.inverted ? 10 : 0;
    final double x = _indent(b.indent) + side;
    final double room = width - x - side;
    final TextPainter p = _painter(
      _byDots(b.text, b.font, room),
      b.font,
      bold: b.bold,
      inverted: b.inverted,
      maxWidth: room,
      align: switch (b.align) {
        PrintAlign.left => TextAlign.left,
        PrintAlign.center => TextAlign.center,
        PrintAlign.right => TextAlign.right,
      },
    );
    final double left = switch (b.align) {
      PrintAlign.left => x,
      PrintAlign.center => x + (room - p.width) / 2,
      PrintAlign.right => x + room - p.width,
    };
    if (b.inverted) {
      _y = _y.ceilToDouble() + 4;
      final double h = (p.height + 8).ceilToDouble();
      _marks.add(
        _BoxMark(
          banner
              ? Rect.fromLTWH(0, _y, width, h)
              : Rect.fromLTWH(left - side, _y, p.width.ceil() + side * 2, h),
        ),
      );
      _put(p, left, _y + 4);
      _y += h + 8;
    } else {
      _put(p, left, _y);
      _y += p.height;
    }
  }

  /// Katta yozuv oldidagi matnga yopishib qolmasin.
  void _beforeName(PaperFont font) {
    if (font == PaperFont.name && !_afterRule && _y > 0) _y += 6;
  }

  void _pair(PaperPair b) {
    _beforeName(b.font);
    final double x = _indent(b.indent);
    final double room = width - x;
    final PaperFont rightFont = b.rightFont ?? b.font;
    TextPainter right = _painter(b.right, rightFont, bold: b.rightBold);
    TextPainter left = _painter(b.left, b.font, bold: b.leftBold);
    final double tight = room / (left.width + 12 + right.width);
    if (b.left.isNotEmpty && tight < 1 && tight >= 0.92) {
      // Ozgina sig'mayapti: ikkinchi qator o'rniga sal maydaroq harf
      left.dispose();
      right.dispose();
      left = _painter(b.left, b.font, bold: b.leftBold, scale: tight * 0.99);
      right = _painter(
        b.right,
        rightFont,
        bold: b.rightBold,
        scale: tight * 0.99,
      );
    } else if (b.left.isNotEmpty && tight < 1) {
      left.dispose();
      final double beside = room - right.width - 12;
      if (beside >= room * 0.4) {
        left = _painter(b.left, b.font, bold: b.leftBold, maxWidth: beside);
      } else {
        left = _painter(b.left, b.font, bold: b.leftBold, maxWidth: room);
        _put(left, x, _y);
        _y += left.height;
        right = _wrapRight(right, b.right, rightFont, b.rightBold);
        _put(right, width - right.width, _y);
        _y += right.height;
        return;
      }
    }
    if (b.left.isEmpty) {
      left.dispose();
      right = _wrapRight(right, b.right, rightFont, b.rightBold);
      _put(right, width - right.width, _y);
      _y += right.height;
      return;
    }
    // Bir chiziqda: o'ngdagi qiymat chapdagi matnning oxirgi qatori bilan
    final List<LineMetrics> lines = left.computeLineMetrics();
    final double leftBase = lines.last.baseline;
    final double rightBase = _base(right);
    final double base = math.max(leftBase, rightBase);
    _put(left, x, _y + base - leftBase);
    _put(right, width - right.width, _y + base - rightBase);
    _y += math.max(
      base - leftBase + left.height,
      base - rightBase + right.height,
    );
  }

  TextPainter _wrapRight(
    TextPainter p,
    String text,
    PaperFont font,
    bool bold,
  ) {
    if (p.width <= width) return p;
    p.dispose();
    return _painter(
      text,
      font,
      bold: bold,
      maxWidth: width,
      align: TextAlign.right,
    );
  }

  void _total(PaperTotal b) {
    final TextPainter unit = _painter(b.unit, PaperFont.unit);
    double scale = 1;
    TextPainter amount = _painter(b.amount, PaperFont.total);
    final double room = width - unit.width - 10;
    if (amount.width > room) {
      scale = room / amount.width * 0.99;
      amount.dispose();
      amount = _painter(b.amount, PaperFont.total, scale: scale);
    }
    final double right = amount.width + 10 + unit.width;
    TextPainter label = _painter(b.label, PaperFont.total, scale: scale);
    final double beside = width - right - 16;
    if (label.width > beside) {
      final double smaller = scale * beside / label.width * 0.99;
      label.dispose();
      if (smaller < 0.62) {
        label = _painter(b.label, PaperFont.title, maxWidth: width);
        _put(label, 0, _y);
        _y += label.height;
      } else {
        label = _painter(b.label, PaperFont.total, scale: smaller);
        _put(label, 0, _y + _base(amount) - _base(label));
      }
    } else {
      _put(label, 0, _y);
    }
    _put(amount, width - right, _y);
    _put(unit, width - unit.width, _y + _base(amount) - _base(unit));
    _y += amount.height;
  }

  void _rule(bool solid) {
    _y = (_y + _ruleGap).ceilToDouble();
    if (solid) {
      _marks.add(_BoxMark(Rect.fromLTWH(0, _y, width, 3)));
      _y += 3 + _ruleGap;
    } else {
      _marks.add(_DashMark(_y, width));
      _y += 2 + _ruleGap;
    }
  }

  // --- Taomlar jadvali ------------------------------------------------------------------------------------------

  /// Nom ustuni bundan tor bo'lsa uzun summali qator ustunlarsiz chiqadi.
  static const double _minName = 180;

  Iterable<void> _table(List<PaperRow> rows) sync* {
    final List<_Cells> cells = <_Cells>[];
    for (final PaperRow row in rows) {
      cells.add(
        _Cells(
          _painter(row.quantity, PaperFont.body),
          _painter(row.price, PaperFont.body),
          _painter(row.amount, PaperFont.body, bold: true),
        )..stacked = _narrow,
      );
      yield null;
    }
    final List<TextPainter> head = <TextPainter>[
      for (final String s in const <String>['Nomi', 'Soni', 'Narxi', 'Jami'])
        _painter(s, PaperFont.body, bold: true),
    ];
    double widest(double Function(_Cells c) of, double start) => cells
        .where((_Cells c) => !c.stacked)
        .fold(start, (double w, _Cells c) => math.max(w, of(c)));
    double priceRight = 0, quantityRight = 0, nameWidth = 0;
    while (true) {
      final double quantity = widest(
        (_Cells c) => c.quantity.width,
        head[1].width,
      );
      final double price = widest((_Cells c) => c.price.width, head[2].width);
      final double amount = widest((_Cells c) => c.amount.width, head[3].width);
      priceRight = width - math.max(133, amount + 24);
      quantityRight = priceRight - math.max(133, price + 24);
      nameWidth = quantityRight - quantity - 16;
      if (nameWidth >= _minName || cells.every((_Cells c) => c.stacked)) break;
      cells
              .where((_Cells c) => !c.stacked)
              .reduce((_Cells a, _Cells b) => b.width > a.width ? b : a)
              .stacked =
          true;
    }
    if (cells.any((_Cells c) => !c.stacked)) {
      _y += 5;
      _put(head[0], 0, _y);
      _put(head[1], quantityRight - head[1].width, _y);
      _put(head[2], priceRight - head[2].width, _y);
      _put(head[3], width - head[3].width, _y);
      _y += head[0].height + 7;
    } else {
      for (final TextPainter p in head) {
        p.dispose();
      }
    }
    for (var i = 0; i < rows.length; i++) {
      final PaperRow row = rows[i];
      final _Cells c = cells[i];
      _y += 5;
      if (c.stacked) {
        _stackedRow(row, c);
      } else {
        var name = _painter(row.name, PaperFont.body, maxWidth: nameWidth);
        final double line = c.amount.height;
        if (name.height > line * 2.5) {
          // Juda uzun nom tor ustunda besh qator bo'lib ketmasin: butun kenglikda, sonlar keyingi qatorda
          name.dispose();
          name = _painter(row.name, PaperFont.body, maxWidth: width);
          _put(name, 0, _y);
          _y += name.height;
          _columns(c, quantityRight, priceRight);
          _y += line;
        } else {
          _put(name, 0, _y);
          _columns(c, quantityRight, priceRight);
          _y += name.height;
        }
      }
      _underRow(row);
      _y += 5;
      yield null;
    }
  }

  void _columns(_Cells c, double quantityRight, double priceRight) {
    _put(c.quantity, quantityRight - c.quantity.width, _y);
    _put(c.price, priceRight - c.price.width, _y);
    _put(c.amount, width - c.amount.width, _y);
  }

  void _stackedRow(PaperRow row, _Cells c) {
    final TextPainter name = _painter(
      row.name,
      PaperFont.body,
      maxWidth: width,
    );
    _put(name, 0, _y);
    _y += name.height;
    c.quantity.dispose();
    c.price.dispose();
    c.amount.dispose();
    _pair(
      PaperPair('${row.quantity} × ${row.price}', row.amount, rightBold: true),
    );
  }

  void _underRow(PaperRow row) {
    for (final String note in row.notes) {
      _text(PaperText(note, font: PaperFont.note, indent: 1));
    }
    if (row.discount != null) {
      _text(
        PaperText('Chegirma ${row.discount}', font: PaperFont.note, indent: 1),
      );
    }
    if (row.fine.isNotEmpty) {
      _text(PaperText(row.fine.join(' · '), font: PaperFont.fine));
    }
  }

  // --- Oshxona --------------------------------------------------------------------------------------------------

  Iterable<void> _dishes(List<PaperDish> dishes) sync* {
    final List<TextPainter> counts = <TextPainter>[
      for (final PaperDish d in dishes)
        _painter(
          '${d.off ? '−' : ''}${d.quantity}${d.counted ? ' ×' : ''}',
          PaperFont.dish,
          maxWidth: width,
        ),
    ];
    final double most = width * 0.3;
    // Ustun eng keng miqdor bo'yicha; "5 kg (guruch)" kabi juda kengi nom ustidagi qatorda
    final double column = counts
        .map((TextPainter p) => p.width)
        .where((double w) => w <= most)
        .fold(
          _narrow ? 66.0 : 78.0,
          (double a, double w) => math.max(a, w + 16),
        );
    for (var i = 0; i < dishes.length; i++) {
      final PaperDish d = dishes[i];
      _y += 8;
      final bool wide = counts[i].width > most;
      _put(counts[i], 0, _y);
      if (wide) _y += counts[i].height;
      final double x = wide ? 0 : column;
      final double room = width - x;
      final TextPainter name = _painter(
        '${d.brand == null ? '' : '[${d.brand}] '}${d.name}',
        PaperFont.dish,
        maxWidth: room,
      );
      _put(name, x, _y);
      _y += name.height;
      for (final String note in d.notes) {
        final TextPainter p = _painter(note, PaperFont.strong, maxWidth: room);
        _put(p, x, _y + 2);
        _y += p.height + 2;
      }
      final String? warning = d.warning;
      if (warning != null) {
        final TextPainter p = _painter(
          warning,
          PaperFont.strong,
          inverted: true,
          maxWidth: room - 20,
        );
        _y = _y.ceilToDouble() + 6;
        final double h = (p.height + 6).ceilToDouble();
        _marks.add(_BoxMark(Rect.fromLTWH(x, _y, p.width.ceil() + 20, h)));
        _put(p, x + 10, _y + 3);
        _y += h;
      }
      _y += 8;
      yield null;
    }
  }

  // --- QR -------------------------------------------------------------------------------------------------------

  void _qr(PaperQr b) {
    final QrCode code = QrCode.encode(b.data);
    final bool beside = b.beside.isNotEmpty && !_narrow;
    final int module = beside
        ? (240 ~/ code.size).clamp(5, 7)
        : ((_narrow ? 250 : 300) ~/ code.size).clamp(5, 8);
    final double side = (code.size * module).toDouble();
    _y = _y.ceilToDouble();
    if (!beside) {
      _y += 4;
      _marks.add(
        _QrMark(code, Offset(((width - side) / 2).floorToDouble(), _y), module),
      );
      _y += side + 10;
      for (final String line in b.beside) {
        _text(PaperText(line, font: PaperFont.note));
      }
      return;
    }
    final double x = side + 22;
    final List<TextPainter> lines = <TextPainter>[
      for (final String line in b.beside)
        _painter(line, PaperFont.note, maxWidth: width - x),
    ];
    const double gap = 3;
    final double textHeight = lines.fold(
      -gap,
      (double h, TextPainter p) => h + p.height + gap,
    );
    final double height = math.max(side, textHeight);
    _marks.add(
      _QrMark(
        code,
        Offset(0, (_y + (height - side) / 2).floorToDouble()),
        module,
      ),
    );
    var y = _y + (height - textHeight) / 2;
    for (final TextPainter p in lines) {
      _put(p, x, y);
      y += p.height + gap;
    }
    _y += height;
  }
}

class _Cells {
  _Cells(this.quantity, this.price, this.amount);

  final TextPainter quantity;
  final TextPainter price;
  final TextPainter amount;

  /// Ustunlarga sig'maydi: nom, ostida "soni × narxi" va summa.
  bool stacked = false;

  double get width => quantity.width + price.width + amount.width;
}
