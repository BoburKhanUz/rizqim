import 'dart:math' as math;

import '../models/json.dart';
import '../models/stock_import.dart';
import 'decimals.dart';

// What the person makes of the lines that were read: their corrections, what is still open, the total and what is sent
// in the end. The panel's `stockphoto/check.ts` in Dart; no screen in here.

/// What stands in a field somebody typed in; [text] `null`: emptied.
class Typed {
  const Typed(this.text);
  final String? text;
}

/// The corrections of one line; `null`: not touched.
class LineEdit {
  const LineEdit({
    this.skip,
    this.target,
    this.unit,
    this.quantity,
    this.amount,
    this.each,
    this.answered = false,
  });

  factory LineEdit.fromJson(Json j) {
    Typed? typed(String key) =>
        j.containsKey(key) ? Typed(stringOf(j[key])) : null;
    return LineEdit(
      skip: j['skip'] is bool ? j['skip']! as bool : null,
      target: StockTarget.tryParse(j['target']),
      unit: StockUnit.tryParse(j['unit']),
      quantity: typed('quantity'),
      amount: typed('amount'),
      each: typed('each'),
      answered: boolOf(j['answered']),
    );
  }

  final bool? skip;
  final StockTarget? target;
  final StockUnit? unit;
  final Typed? quantity;
  final Typed? amount;

  /// The answer to "1 qop necha kilo?", "1 bog'lam necha gramm?", as it was typed.
  final Typed? each;

  /// Saved in the sheet: the person has looked at it, whatever was doubtful is answered.
  final bool answered;

  LineEdit withChange(LineEdit change) => LineEdit(
    skip: change.skip ?? skip,
    target: change.target ?? target,
    unit: change.unit ?? unit,
    quantity: change.quantity ?? quantity,
    amount: change.amount ?? amount,
    each: change.each ?? each,
    answered: change.answered || answered,
  );

  LineEdit withoutQuantity() => LineEdit(
    skip: skip,
    target: target,
    unit: unit,
    amount: amount,
    each: each,
    answered: answered,
  );

  LineEdit withoutTarget() => LineEdit(
    skip: skip,
    unit: unit,
    quantity: quantity,
    amount: amount,
    each: each,
    answered: answered,
  );

  bool get isEmpty => toJson().isEmpty;

  Json toJson() => <String, Object?>{
    'skip': ?skip,
    'target': ?target?.toJson(),
    'unit': ?unit?.name,
    if (quantity != null) 'quantity': quantity!.text,
    if (amount != null) 'amount': amount!.text,
    if (each != null) 'each': each!.text,
    if (answered) 'answered': true,
  };
}

/// The two prices of a line that a 409 `price_jump` names; only to somebody who sees money.
class PriceJump {
  const PriceJump({this.before, this.now});

  factory PriceJump.fromJson(Json j) => PriceJump(
    before: stringOf(j['current_price']),
    now: stringOf(j['new_price']),
  );

  final String? before;
  final String? now;
}

class StockEdits {
  const StockEdits({
    this._lines = const <String, ({String of, LineEdit edit})>{},
    this._jumps = const <String, ({String as, PriceJump jump})>{},
  });

  factory StockEdits.fromJson(Object? raw) {
    final Json? j = jsonOf(raw);
    return StockEdits(
      lines: <String, ({String of, LineEdit edit})>{
        for (final MapEntry<String, Object?> e
            in (jsonOf(j?['lines']) ?? const <String, Object?>{}).entries)
          if (jsonOf(e.value) case final Json one)
            e.key: (of: '${one['of']}', edit: LineEdit.fromJson(one)),
      },
      jumps: <String, ({String as, PriceJump jump})>{
        for (final MapEntry<String, Object?> e
            in (jsonOf(j?['jumps']) ?? const <String, Object?>{}).entries)
          if (jsonOf(e.value) case final Json one)
            e.key: (as: '${one['as']}', jump: PriceJump.fromJson(one)),
      },
    );
  }

  static const StockEdits none = StockEdits();

  /// With the line as it was read: a photo that was read again gives its keys to other lines, and a correction is not
  /// theirs.
  final Map<String, ({String of, LineEdit edit})> _lines;

  /// The lines the server found to have a price far from the known one, as they were then.
  final Map<String, ({String as, PriceJump jump})> _jumps;

  bool get isEmpty => _lines.isEmpty && _jumps.isEmpty;

  static String _asRead(StockLine line) =>
      '${line.printed}|${line.printedPack ?? ''}';

  LineEdit? of(StockLine line) {
    final ({String of, LineEdit edit})? found = _lines[line.key];
    return found?.of == _asRead(line) ? found!.edit : null;
  }

  StockEdits withEdit(StockLine line, LineEdit change) => StockEdits(
    lines: <String, ({String of, LineEdit edit})>{
      ..._lines,
      line.key: (
        of: _asRead(line),
        edit: (of(line) ?? const LineEdit()).withChange(change),
      ),
    },
    jumps: _jumps,
  );

  StockEdits withJumps(List<StockRow> rows, Map<String, PriceJump> jumps) =>
      StockEdits(
        lines: _lines,
        jumps: <String, ({String as, PriceJump jump})>{
          ..._jumps,
          for (final StockRow row in rows)
            if (jumps[row.line.key] case final PriceJump jump)
              row.line.key: (as: row.state, jump: jump),
        },
      );

  /// The chosen ingredients as the store room has them now: one may be kept in another unit, and a new one may be there.
  StockEdits withTargets(List<StockTarget> all) => StockEdits(
    lines: <String, ({String of, LineEdit edit})>{
      for (final MapEntry<String, ({String of, LineEdit edit})> e
          in _lines.entries)
        e.key: (
          of: e.value.of,
          edit: e.value.edit.withChange(
            LineEdit(
              target: all
                  .where((StockTarget t) => _isSame(t, e.value.edit.target))
                  .firstOrNull,
            ),
          ),
        ),
    },
    jumps: _jumps,
  );

  static bool _isSame(StockTarget there, StockTarget? chosen) =>
      chosen != null &&
      (chosen.isNew
          ? plainName(there.name) == plainName(chosen.name)
          : there.id == chosen.id);

  PriceJump? jumpOf(StockRow row) {
    final ({String as, PriceJump jump})? found = _jumps[row.line.key];
    return found?.as == row.state ? found!.jump : null;
  }

  Json toJson() => <String, Object?>{
    'lines': <String, Object?>{
      for (final MapEntry<String, ({String of, LineEdit edit})> e
          in _lines.entries)
        e.key: <String, Object?>{...e.value.edit.toJson(), 'of': e.value.of},
    },
    'jumps': <String, Object?>{
      for (final MapEntry<String, ({String as, PriceJump jump})> e
          in _jumps.entries)
        e.key: <String, Object?>{
          'current_price': ?e.value.jump.before,
          'new_price': ?e.value.jump.now,
          'as': e.value.as,
        },
    },
  };
}

// --- What a line is counted in -----------------------------------------------------------------------------------

/// The ingredient the server found, or the new one, and the unit it is kept in.
StockTarget readTarget(StockLine line) {
  if (line.ingredientId == null) return StockTarget(name: line.name);
  StockUnit own = line.unit;
  for (final UnitOption u in line.units) {
    if (Decimals.same(u.each, '1')) {
      own = u.unit;
      break;
    }
  }
  return StockTarget(id: line.ingredientId, name: line.name, base: own.base);
}

/// The units a quantity of this ingredient may be in: those of the line, and the ingredient's own.
List<UnitOption> unitsOf(StockLine line, StockTarget target) {
  final bool asRead = target.id == readTarget(line).id;
  UnitOption of(StockUnit unit) {
    final String? given = _optionOf(line, unit)?.each;
    if (target.isNew || unit.base == target.base) {
      return UnitOption(unit, asRead && (given ?? '') != '' ? given : '1');
    }
    return UnitOption(unit, asRead ? given : null);
  }

  final List<StockUnit> listed = line.units.isEmpty
      ? <StockUnit>[line.unit]
      : <StockUnit>[for (final UnitOption u in line.units) u.unit];
  final List<StockUnit> own = target.isNew
      ? const <StockUnit>[StockUnit.kg, StockUnit.l, StockUnit.piece]
      : <StockUnit>[target.base!];
  return <UnitOption>[
    for (final StockUnit unit in listed) of(unit),
    // Whichever of pieces and bunches the line has is enough
    for (final StockUnit unit in own)
      if (!listed.any((StockUnit other) => other.base == unit)) of(unit),
  ];
}

UnitOption? _optionOf(StockLine line, StockUnit unit) {
  for (final UnitOption u in line.units) {
    if (u.unit == unit) return u;
  }
  return null;
}

// --- A line as it stands -----------------------------------------------------------------------------------------

/// What one of something holds, asked of the person: "1 qop necha kilo?". [unit] `null`: grams.
class EachAsk {
  const EachAsk(this.one, this.unit);

  final StockPack one;
  final StockUnit? unit;
}

enum OpenPlace { quantity, each }

class StockRow {
  StockRow._({
    required this.line,
    required this.target,
    required this.unit,
    required this.units,
    required this.quantity,
    required this.amount,
    required this.asksQuantity,
    required this.asksEach,
    required this.quantityTyped,
    required this.eachTyped,
    required this.each,
    required this.whole,
    required this.answered,
    required this.confirmed,
  });

  factory StockRow(StockLine line, StockEdits edits) {
    final LineEdit? edit = edits.of(line);
    final StockTarget target = edit?.target ?? readTarget(line);
    final List<UnitOption> units = unitsOf(line, target);
    final StockUnit wanted = edit?.unit ?? line.unit;
    final UnitOption unit = units.firstWhere(
      (UnitOption u) => u.unit == wanted,
      orElse: () => units.first,
    );
    final String? typed = edit?.each?.text;
    // An emptied field and a nought are no answer
    final bool said = Decimals.isMore(edit?.quantity?.text);
    final bool own = target.isNew || unit.unit.base == target.base;
    final bool asRead = unit.unit.base == line.unit.base;
    // What the paper itself says of it: how many sacks there are is how many pieces only where the pieces are counted
    final String? read =
        line.pack?.unit.name == unit.unit.name &&
            (line.quantity == null || !asRead)
        ? line.pack!.count
        : line.quantity;
    // What the server has under `pack` are sacks and boxes only of a line that is counted in the ingredient's own unit,
    // and what one of them holds is in that unit
    final LinePack? pack =
        own &&
            asRead &&
            Decimals.same(_optionOf(line, line.unit)?.each ?? '1', '1')
        ? line.pack
        : null;
    final bool packed =
        pack != null &&
        line.ask == StockAsk.pack &&
        Decimals.isMore(pack.count);
    final bool asksQuantity =
        !packed && (line.ask == StockAsk.quantity || !Decimals.isMore(read));

    String? quantity = said
        ? edit!.quantity!.text
        : asksQuantity && edit?.quantity != null
        ? null
        : read;
    EachAsk? asksEach;
    String? each;
    bool whole = false;
    if (!own) {
      // Greens kept in kilos that came by the bunch: what one weighs is known, or asked. A sack has no part in it
      each = unit.each;
      if (each == null) {
        asksEach = _weightOf(
          units.any((UnitOption u) => u.unit == StockUnit.bunch)
              ? StockPack.bunch
              : StockPack.piece,
          unit.unit,
          target,
        );
        each = _eachFrom(typed, asksEach);
      }
    } else if (packed && !said) {
      asksEach = pack.unit == StockPack.bunch
          ? const EachAsk(StockPack.bunch, null)
          : EachAsk(pack.unit, unit.unit.base);
      each = _eachFrom(typed, asksEach);
      quantity = each == null ? null : Decimals.times(pack.count, each);
    } else if (pack != null) {
      // What was worked out may have been corrected: then one of them holds what is left for it
      final bool guessed =
          line.ask == StockAsk.pack ||
          line.marks.contains(StockMark.packFromPrice) ||
          line.marks.contains(StockMark.packDiffers);
      if (guessed) {
        each = Decimals.over(quantity, pack.count);
      } else if (pack.each != null &&
          Decimals.same(Decimals.times(pack.count, pack.each), quantity)) {
        each = pack.each;
      }
      whole =
          guessed &&
          said &&
          !Decimals.same(pack.count, '1') &&
          !line.options.any(
            (StockOption o) => Decimals.same(o.quantity, quantity),
          );
    }
    final StockRow row = StockRow._(
      line: line,
      target: target,
      unit: unit,
      units: units,
      quantity: quantity,
      amount: edit?.amount != null ? edit!.amount!.text : line.amount,
      asksQuantity: asksQuantity,
      asksEach: asksEach,
      quantityTyped: edit?.quantity != null ? edit!.quantity!.text : read,
      eachTyped: typed,
      each: each,
      whole: whole,
      answered: edit?.answered ?? false,
      confirmed:
          line.marks.contains(StockMark.packFromPrice) &&
          pack != null &&
          said &&
          !whole,
    );
    if (asksQuantity && !Decimals.isMore(quantity)) {
      row.open.add(OpenPlace.quantity);
    }
    // Also when what it makes is nothing at all
    if (asksEach != null &&
        (each == null || (packed && !Decimals.isMore(quantity)))) {
      row.open.add(OpenPlace.each);
    }
    if (row.open.isEmpty) {
      row.stock = _inOwn(target, unit.unit, quantity, each);
    }
    if (!row.answered) {
      row.marks = <StockMark>[
        for (final StockMark mark in line.marks)
          if (mark != StockMark.price ||
              edit == null ||
              row.state == StockRow(line, StockEdits.none).state)
            mark,
      ];
    }
    return row..jump = edits.jumpOf(row);
  }

  final StockLine line;
  final StockTarget target;
  final UnitOption unit;
  final List<UnitOption> units;
  final String? quantity;

  /// The same in the unit the ingredient is kept in: what goes into the stock; `null` while something is open.
  String? stock;
  final String? amount;

  /// The questions that stand in the row, and what is typed there.
  final bool asksQuantity;
  final EachAsk? asksEach;
  final String? quantityTyped;
  final String? eachTyped;

  /// How much one sack or box holds; of a unit that is not the ingredient's own, what one of it weighs. Where it is
  /// known or said.
  final String? each;

  /// The person said a whole of several sacks: of what one of them holds that says nothing.
  final bool whole;
  final List<OpenPlace> open = <OpenPlace>[];
  List<StockMark> marks = const <StockMark>[];

  /// Saved in the sheet.
  final bool answered;
  PriceJump? jump;

  /// How much a sack holds was worked out from the price, and the person chose it or typed a number themselves.
  final bool confirmed;

  /// The paper has it as no goods received (went back, never came, cost nothing); the person takes it in all the same.
  StockOut? get out => answered ? null : line.leaveOut;

  /// It came for nothing: no sum is written, and that is meant so.
  bool get free => line.leaveOut == StockOut.free && !Decimals.isMore(amount);

  bool get asks => asksQuantity || asksEach != null;

  /// Somebody should look at it, whether it asks something or not.
  bool get isDoubtful => marks.isNotEmpty || out != null || jump != null;
  bool get isYellow => isDoubtful || asks;

  /// What a price belongs to: with any of it changed it is another price.
  String get state => <Object?>[
    target.id ?? target.name,
    unit.unit.name,
    Decimals.parse(quantity) ?? '',
    Decimals.parse(amount) ?? '',
    Decimals.parse(each) ?? '',
  ].join('|');

  /// Which of the two likely ones stands in the row; -1: neither.
  int get chosenOption => unit.unit != line.unit
      ? -1
      : line.options.indexWhere(
          (StockOption o) =>
              Decimals.same(o.quantity, quantity) &&
              Decimals.same(o.amount, amount),
        );

  /// Of one as the row counts it: "95 000 so'mdan".
  String? get price =>
      Decimals.isMore(amount) ? Decimals.over(amount, quantity) : null;

  static const double _moved = 0.05;

  /// What one costs now and before, where it moved. A refusal says it of the ingredient's own unit.
  ({String now, String before})? get movedPrice {
    if (jump != null) {
      final String? now = jump!.now;
      final String? before = jump!.before;
      return now == null || before == null ? null : (now: now, before: before);
    }
    final String? before = line.lastPrice;
    if (!Decimals.isMore(before) ||
        readTarget(line).id != target.id ||
        unit.unit != line.unit) {
      return null;
    }
    final String? now = price;
    if (now == null) return null;
    final double off = double.parse(now) / double.parse(before!) - 1;
    return off.abs() >= _moved ? (now: now, before: before) : null;
  }

  /// "Go'sht" beside "Go'sht (mol, suyaksiz)" says nothing new; "Говядина б/к" does.
  bool get saysMore =>
      line.printedPack != null ||
      !plainName(target.name).startsWith(plainName(line.printed));

  // The chosen unit is not the ingredient's own: what one piece or bunch weighs is asked, in grams, whichever of the two
  // is kept. Between kilograms and litres: how many of the ingredient's own unit one is.
  static EachAsk _weightOf(StockPack one, StockUnit unit, StockTarget target) =>
      !target.isNew &&
          target.base != StockUnit.piece &&
          (unit == StockUnit.kg || unit == StockUnit.l)
      ? EachAsk(StockPack.ofUnit(unit), target.base)
      : EachAsk(
          one,
          unit == StockUnit.l || target.base == StockUnit.l
              ? StockUnit.l
              : null,
        );

  // The answer in kilograms, or in the unit it was asked in
  static String? _eachFrom(String? typed, EachAsk ask) =>
      !Decimals.isMore(typed)
      ? null
      : ask.unit == null
      ? Decimals.over(typed, '1000')
      : Decimals.show(Decimals.parse(typed)!);

  // How much that is in the ingredient's own unit, as the server counts it
  static String? _inOwn(
    StockTarget target,
    StockUnit unit,
    String? quantity,
    String? each,
  ) => target.isNew || unit.base == target.base
      ? quantity
      : target.base == StockUnit.piece
      ? Decimals.over(quantity, each)
      : Decimals.times(quantity, each);
}

// --- All of them ------------------------------------------------------------------------------------------------

enum DiffWhy { less, more, skipped, amount }

class StockDifference {
  const StockDifference(this.row, this.why, [this.quantity]);

  final StockRow row;
  final DiffWhy why;
  final String? quantity;
}

class StockTally {
  /// What is asked stands first, as long as the list is open: nothing moves under the finger that answers it. Goods the
  /// paper has as not received are asked about only once they are taken in, and come in at their own place.
  factory StockTally(List<StockLine> lines, StockEdits edits) {
    bool first(StockLine l) => l.ask != null && l.leaveOut == null;
    final List<StockRow> rows = <StockRow>[];
    final List<StockRow> skipped = <StockRow>[];
    for (final StockLine line in <StockLine>[
      ...lines.where(first),
      ...lines.where((StockLine l) => !first(l)),
    ]) {
      (edits.of(line)?.skip ?? line.leaveOut != null ? skipped : rows).add(
        StockRow(line, edits),
      );
    }
    return StockTally._(rows, skipped);
  }

  StockTally._(this.rows, this.skipped)
    : open = rows.fold(0, (int n, StockRow r) => n + r.open.length),
      total = Decimals.show(
        rows.fold(
          BigInt.zero,
          (BigInt sum, StockRow r) =>
              sum + (Decimals.parse(r.amount) ?? BigInt.zero),
        ),
      );

  final List<StockRow> rows;
  final List<StockRow> skipped;

  /// How many places wait to be filled.
  final int open;
  final String total;

  /// Why the total is not the paper's: the lines that differ from what is printed. `by`: how much, without a sign;
  /// `because` is empty when those lines do not explain all of it.
  ({String by, List<StockDifference> because})? difference(String? paper) {
    final BigInt? printed = Decimals.parse(paper);
    if (printed == null) return null;
    final BigInt by = Decimals.parse(total)! - printed;
    final List<StockDifference> because = <StockDifference>[];
    BigInt explained = BigInt.zero;
    for (final StockRow row in <StockRow>[...rows, ...skipped]) {
      final StockLine line = row.line;
      // The number that was printed before a hand corrected it stands second
      final StockOption? before =
          line.marks.contains(StockMark.corrected) && line.options.length > 1
          ? line.options[1]
          : null;
      final BigInt was =
          Decimals.parse(before != null ? before.amount : line.amount) ??
          BigInt.zero;
      final bool left = skipped.contains(row);
      final BigInt off =
          (left ? BigInt.zero : Decimals.parse(row.amount) ?? BigInt.zero) -
          was;
      if (off == BigInt.zero) continue;
      explained += off;
      final BigInt? from = Decimals.parse(before?.quantity ?? line.quantity);
      final BigInt? now = Decimals.parse(row.quantity);
      if (left) {
        because.add(StockDifference(row, DiffWhy.skipped));
      } else if (from != null &&
          now != null &&
          from != now &&
          row.unit.unit == line.unit) {
        because.add(
          StockDifference(
            row,
            now < from ? DiffWhy.less : DiffWhy.more,
            Decimals.show((now - from).abs()),
          ),
        );
      } else {
        because.add(StockDifference(row, DiffWhy.amount));
      }
    }
    return (
      by: Decimals.show(by.abs()),
      because: explained == by ? because : const <StockDifference>[],
    );
  }
}

// --- What is sent, and what comes back about it -------------------------------------------------------------------

Json _sent(StockRow row) {
  final StockUnit unit = row.unit.unit;
  return <String, Object?>{
    'key': row.line.key,
    if (row.target.isNew)
      'new': <String, Object?>{
        'name': row.target.name.trim(),
        'base_unit': unit.base.name,
        'unit': unit.name,
      }
    else
      'ingredient_id': row.target.id,
    'quantity': Decimals.show(Decimals.parse(row.quantity) ?? BigInt.zero),
    'unit': unit.name,
    'amount': Decimals.isMore(row.amount) ? Decimals.tidy(row.amount) : null,
    if (row.each != null && !row.whole) ...<String, Object?>{
      'pack_each': row.each,
      if (row.confirmed) 'pack_confirmed': true,
    },
    // What the person saw would go into the stock: the server refuses the line when it comes to something else
    'stock_quantity': row.stock,
    if (row.free) 'free': true,
  };
}

/// [told]: the receipt of this very paper that a refusal named; else the one the list says.
Json applyBody(StockImport current, StockTally tally, {String? told}) {
  final String? same = told ?? current.sameAs?.uuid;
  return <String, Object?>{
    'paper': <String, Object?>{
      'number': current.paper.number,
      'date': current.paper.date,
      'supplier': current.paper.supplier,
    },
    'lines': <Json>[for (final StockRow row in tally.rows) _sent(row)],
    'seen_jumps': <String>[
      for (final StockRow row in tally.rows)
        if (row.jump != null ||
            row.line.marks.contains(StockMark.price) &&
                row.state == StockRow(row.line, StockEdits.none).state)
          row.line.key,
    ],
    'seen_same_as': ?same,
  };
}

/// Whether a written receipt is what this [applyBody] asked for: as much of every ingredient for as much money, and
/// nothing besides.
bool isKept(Json body, List<ReceiptLine> kept) {
  final List<Json> sent = jsonListOf(body['lines']);
  if (sent.length != kept.length) return false;
  final Map<String, int> byName = <String, int>{
    for (final ReceiptLine l in kept) plainName(l.name ?? ''): l.ingredientId,
  };
  int? idOf(Json l) =>
      intOf(l['ingredient_id']) ??
      byName[plainName(stringOf(jsonOf(l['new'])?['name']) ?? '')];
  // The server finds a new one in the store under another spelling too: it is the one nobody else asked for
  final Set<int> others = byName.values.toSet()..removeAll(sent.map(idOf));
  final Map<int, (BigInt, BigInt)> left = <int, (BigInt, BigInt)>{};
  void add(int id, String? quantity, String? amount, int sign) {
    final (BigInt q, BigInt a) = left[id] ?? (BigInt.zero, BigInt.zero);
    final BigInt by = BigInt.from(sign);
    left[id] = (
      q + by * (Decimals.parse(quantity) ?? BigInt.zero),
      a + by * (Decimals.parse(amount) ?? BigInt.zero),
    );
  }

  final bool money = kept.any((ReceiptLine l) => l.hasAmount);
  for (final ReceiptLine l in kept) {
    add(l.ingredientId, l.quantity, l.amount, 1);
  }
  for (final Json l in sent) {
    add(
      idOf(l) ?? (others.length == 1 ? others.single : 0),
      stringOf(l['stock_quantity']),
      money ? stringOf(l['amount']) : null,
      -1,
    );
  }
  // The ledger rounds the seventh decimal its own way
  final BigInt off = BigInt.from(2 * sent.length);
  return left.values.every(
    ((BigInt, BigInt) v) => v.$1.abs() <= off && v.$2 == BigInt.zero,
  );
}

/// The messages of the server by the line they belong to ("lines.3.quantity") and its field.
({Map<String, Map<String, String>> byKey, List<String> rest}) placeErrors(
  Map<String, String> fields,
  Json body,
) {
  final List<Json> lines = jsonListOf(body['lines']);
  final Map<String, Map<String, String>> byKey =
      <String, Map<String, String>>{};
  final Set<String> rest = <String>{};
  fields.forEach((String path, String message) {
    final RegExpMatch? m = RegExp(r'^lines\.(\d+)\.?(.*)$').firstMatch(path);
    final int? at = m == null ? null : int.parse(m.group(1)!);
    if (at == null || at >= lines.length) {
      rest.add(message);
    } else {
      (byKey['${lines[at]['key']}'] ??= <String, String>{})[m!.group(2)!] =
          message;
    }
  });
  return (byKey: byKey, rest: rest.toList());
}

// --- Names ------------------------------------------------------------------------------------------------------

String plainName(String text) =>
    text.toLowerCase().replaceAll(RegExp("['’‘ʻ`]"), '').trim();

/// The ingredients that have what is typed in their name: that very name first, then those that begin with it.
List<StockTarget> matchingIngredients(List<StockTarget> all, String text) {
  final String wanted = plainName(text);
  int rank(String name) => name == wanted
      ? 0
      : name.startsWith(wanted)
      ? 1
      : name.contains(wanted)
      ? 2
      : 3;
  return <StockTarget>[
    for (int at = 0; at < 3; at++)
      for (final StockTarget one in all)
        if (rank(plainName(one.name)) == at) one,
  ];
}

// --- Where a line is on its photo -------------------------------------------------------------------------------

double _clamp(double value, double low, double high) =>
    math.min(math.max(value, low), math.max(low, high));

/// The strip of the photo that shows the whole line. The box is only about right, so there is room around it.
PhotoBox stripOf(PhotoBox box) {
  final double h = math.min(1, math.max(box.h, 0.008) * 2.2);
  const double edge = 0.015;
  final double from = _clamp(box.x - edge, 0, 1);
  final double to = _clamp(box.x + box.w + edge, from + 0.05, 1);
  return PhotoBox(
    from,
    _clamp(box.y + box.h / 2 - h / 2, 0, 1 - h),
    math.min(to, 1) - from,
    h,
  );
}

/// The frame around the line on the whole photo.
PhotoBox frameOf(PhotoBox box) {
  final double x = _clamp(box.x - 0.012, 0, 1);
  final double y = _clamp(box.y - 0.008, 0, 1);
  return PhotoBox(
    x,
    y,
    math.min(box.w + 0.024, 1 - x),
    math.min(box.h + 0.016, 1 - y),
  );
}
