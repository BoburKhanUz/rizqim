import '../stock/decimals.dart';
import 'json.dart';

/// What a quantity is counted in. An ingredient is kept in `kg`, `l` or `piece`.
enum StockUnit {
  kg,
  l,
  piece,
  bunch;

  /// Pieces and bunches are one family.
  StockUnit get base => this == bunch ? piece : this;

  static StockUnit? tryParse(Object? raw) => _named(values, raw);
}

enum StockPack {
  sack,
  box,
  pack,
  bottle,
  piece,
  bunch,
  kg,
  l;

  static StockPack? tryParse(Object? raw) => _named(values, raw);
  static StockPack ofUnit(StockUnit unit) => values.byName(unit.name);
}

/// Why a line wants a look. One this build does not know is [unsure]: still a reason to look.
enum StockMark {
  corrected('corrected'),
  packFromPrice('pack_from_price'),
  packDiffers('pack_differs'),
  sum('sum'),
  price('price'),
  firstPrice('first_price'),
  repeated('repeated'),
  unsure('unsure');

  const StockMark(this.code);
  final String code;

  static StockMark parse(Object? raw) =>
      values.firstWhere((StockMark m) => m.code == raw, orElse: () => unsure);
}

enum StockAsk {
  quantity,
  pack;

  static StockAsk? tryParse(Object? raw) => _named(values, raw);
}

/// Why the paper's line is no goods received.
enum StockOut {
  returned('return'),
  nothing('nothing'),
  free('free');

  const StockOut(this.code);
  final String code;

  static StockOut? tryParse(Object? raw) {
    for (final StockOut v in values) {
      if (v.code == raw) return v;
    }
    return null;
  }
}

T? _named<T extends Enum>(List<T> values, Object? raw) {
  for (final T v in values) {
    if (v.name == raw) return v;
  }
  return null;
}

/// A quantity or a sum; numbers are accepted too.
String? _decimal(Object? v) {
  final String? text = v is num ? '$v' : stringOf(v);
  return Decimals.parse(text) == null ? null : text;
}

enum StockPhotoStatus {
  reading,
  done,
  failed;

  static StockPhotoStatus parse(Object? raw) => _named(values, raw) ?? reading;
}

class StockPhoto {
  const StockPhoto({
    required this.n,
    required this.status,
    this.unavailable = false,
    this.width = 0,
    this.height = 0,
    this.lines = 0,
  });

  factory StockPhoto.fromJson(Json j) => StockPhoto(
    n: intOf(j['n']) ?? 0,
    status: StockPhotoStatus.parse(j['status']),
    unavailable: j['reason'] == 'unavailable',
    width: intOf(j['width']) ?? 0,
    height: intOf(j['height']) ?? 0,
    lines: intOf(j['lines']) ?? 0,
  );

  final int n;
  final StockPhotoStatus status;

  /// The reading itself did not work, the photo may be fine; otherwise nothing can be read on a failed one.
  final bool unavailable;
  final int width;
  final int height;

  /// How many lines it gave.
  final int lines;

  bool get isFailed => status == StockPhotoStatus.failed;
}

/// A part of the photo, 0..1 of its width and height.
class PhotoBox {
  const PhotoBox(this.x, this.y, this.w, this.h);

  static PhotoBox? tryParse(Object? raw) {
    final Json? j = jsonOf(raw);
    final double? x = doubleOf(j?['x']);
    final double? y = doubleOf(j?['y']);
    final double? w = doubleOf(j?['w']);
    final double? h = doubleOf(j?['h']);
    return x == null || y == null || w == null || h == null
        ? null
        : PhotoBox(x, y, w, h);
  }

  final double x;
  final double y;
  final double w;
  final double h;
}

class StockPaper {
  const StockPaper({this.number, this.date, this.supplier, this.total});

  factory StockPaper.fromJson(Json? j) => StockPaper(
    number: stringOf(j?['number']),
    date: stringOf(j?['date']),
    supplier: stringOf(j?['supplier']),
    total: _decimal(j?['total']),
  );

  final String? number;

  /// `YYYY-MM-DD`.
  final String? date;
  final String? supplier;
  final String? total;
}

/// A receipt that looks like this very paper.
class SameReceipt {
  const SameReceipt({
    required this.uuid,
    required this.receivedAt,
    this.createdBy,
  });

  static SameReceipt? tryParse(Object? raw) {
    final Json? j = jsonOf(raw);
    final String? uuid = stringOf(j?['uuid']);
    final DateTime? at = timeOf(j?['received_at']);
    return uuid == null || at == null
        ? null
        : SameReceipt(
            uuid: uuid,
            receivedAt: at,
            createdBy: stringOf(j?['created_by']),
          );
  }

  final String uuid;
  final DateTime receivedAt;
  final String? createdBy;

  Json toJson() => <String, Object?>{
    'uuid': uuid,
    'received_at': isoUtc(receivedAt),
    'created_by': createdBy,
  };
}

/// What an applied import made.
class StockResult {
  const StockResult({
    required this.receiptUuid,
    required this.lines,
    this.created = 0,
    this.total,
  });

  static StockResult? tryParse(Object? raw) {
    final Json? j = jsonOf(raw);
    final String? uuid = stringOf(j?['receipt_uuid']);
    return uuid == null
        ? null
        : StockResult(
            receiptUuid: uuid,
            lines: intOf(j?['lines']) ?? 0,
            created: intOf(j?['created']) ?? 0,
            total: _decimal(j?['total']),
          );
  }

  final String receiptUuid;
  final int lines;
  final int created;

  /// Only to somebody who sees money.
  final String? total;
}

/// What a quantity may be counted in. [each]: "1" for the unit the ingredient is kept in, else how many kilograms
/// (litres) are in one piece or bunch; `null`: only a person can say.
class UnitOption {
  const UnitOption(this.unit, this.each);

  final StockUnit unit;
  final String? each;
}

class StockOption {
  const StockOption({this.quantity, this.amount});

  final String? quantity;
  final String? amount;
}

class LinePack {
  const LinePack({required this.count, required this.unit, this.each});

  final String? count;
  final StockPack unit;
  final String? each;
}

/// An ingredient of the store, or a new one by its name ([id] `null`; then [base] is not known here).
class StockTarget {
  const StockTarget({this.id, required this.name, this.base});

  static StockTarget? tryParse(Object? raw) {
    final Json? j = jsonOf(raw);
    final String? name = stringOf(j?['name']);
    if (name == null) return null;
    final int? id = intOf(j?['id']);
    final StockUnit? base = StockUnit.tryParse(j?['base'] ?? j?['base_unit']);
    if (id != null && base == null) return null;
    return StockTarget(id: id, name: name, base: id == null ? null : base);
  }

  final int? id;
  final String name;
  final StockUnit? base;

  bool get isNew => id == null;

  Json toJson() => <String, Object?>{
    'id': id,
    'name': name,
    'base': ?base?.name,
  };
}

/// A line of the paper as the server read it.
class StockLine {
  const StockLine({
    required this.key,
    this.photo = 1,
    this.box,
    required this.printed,
    this.printedPack,
    this.ingredientId,
    required this.name,
    this.quantity,
    this.unit = StockUnit.kg,
    this.units = const <UnitOption>[],
    this.amount,
    this.lastPrice,
    this.marks = const <StockMark>[],
    this.options = const <StockOption>[],
    this.ask,
    this.pack,
    this.leaveOut,
  });

  static StockLine? tryParse(Json j) {
    final String? key = stringOf(j['key']);
    final StockUnit? unit = StockUnit.tryParse(j['unit']);
    if (key == null || unit == null) return null;
    final String printed = stringOf(j['printed']) ?? '';
    final Json? known = jsonOf(j['ingredient']);
    final Json? pack = jsonOf(j['pack']);
    final StockPack? packed = StockPack.tryParse(pack?['unit']);
    return StockLine(
      key: key,
      photo: intOf(j['photo']) ?? 1,
      box: PhotoBox.tryParse(j['box']),
      printed: printed,
      printedPack: stringOf(j['printed_pack']),
      ingredientId: intOf(known?['id']),
      name:
          stringOf(known?['name']) ??
          stringOf(jsonOf(j['new'])?['name']) ??
          printed,
      quantity: _decimal(j['quantity']),
      unit: unit,
      units: <UnitOption>[
        for (final Json u in jsonListOf(j['units']))
          if (StockUnit.tryParse(u['unit']) case final StockUnit one)
            UnitOption(one, _decimal(u['each'])),
      ],
      amount: _decimal(j['amount']),
      lastPrice: _decimal(j['last_price']),
      marks: <StockMark>[
        for (final String m in stringsOf(j['marks'])) StockMark.parse(m),
      ],
      options: <StockOption>[
        for (final Json o in jsonListOf(j['options']))
          StockOption(
            quantity: _decimal(o['quantity']),
            amount: _decimal(o['amount']),
          ),
      ],
      ask: StockAsk.tryParse(j['ask']),
      pack: packed == null
          ? null
          : LinePack(
              count: _decimal(pack?['count']),
              unit: packed,
              each: _decimal(pack?['each']),
            ),
      leaveOut: StockOut.tryParse(j['leave_out']),
    );
  }

  final String key;
  final int photo;
  final PhotoBox? box;

  /// As the paper has it.
  final String printed;
  final String? printedPack;

  /// The ingredient of the store that was found; `null`: [name] is of a new one.
  final int? ingredientId;
  final String name;
  final String? quantity;
  final StockUnit unit;
  final List<UnitOption> units;
  final String? amount;

  /// For one [unit], only to somebody who sees money.
  final String? lastPrice;
  final List<StockMark> marks;

  /// The likeliest first.
  final List<StockOption> options;
  final StockAsk? ask;
  final LinePack? pack;
  final StockOut? leaveOut;
}

enum StockImportStatus {
  reading,
  ready,
  failed,
  applied,
  discarded;

  static StockImportStatus? tryParse(Object? raw) => _named(values, raw);
}

/// The photos of a paper on their way into stock (`/owner/stock/imports`, docs/STOCK_PHOTO.md).
class StockImport {
  const StockImport({
    required this.id,
    required this.status,
    required this.branchId,
    this.createdAt,
    this.seesMoney = false,
    this.photos = const <StockPhoto>[],
    this.paper = const StockPaper(),
    this.sameAs,
    this.lines = const <StockLine>[],
    this.linesMax = 100,
    this.linesCut = 0,
    this.result,
  });

  /// `null` for an answer that is none: a failure, never an empty list.
  static StockImport? tryParse(Object? raw) {
    final Json? j = jsonOf(raw);
    final int? id = intOf(j?['id']);
    final int? branch = intOf(j?['branch_id']);
    final StockImportStatus? status = StockImportStatus.tryParse(j?['status']);
    if (j == null || id == null || branch == null || status == null) {
      return null;
    }
    final List<StockLine?> lines = <StockLine?>[
      for (final Json l in jsonListOf(j['lines'])) StockLine.tryParse(l),
    ];
    // A line this build cannot read would be left out of the stock without a word
    if (lines.contains(null)) return null;
    return StockImport(
      id: id,
      status: status,
      branchId: branch,
      createdAt: timeOf(j['created_at']),
      seesMoney: boolOf(j['sees_money']),
      photos: <StockPhoto>[
        for (final Json p in jsonListOf(j['photos'])) StockPhoto.fromJson(p),
      ],
      paper: StockPaper.fromJson(jsonOf(j['paper'])),
      sameAs: SameReceipt.tryParse(j['same_as']),
      lines: lines.cast<StockLine>(),
      linesMax: intOf(j['lines_max']) ?? 100,
      linesCut: intOf(j['lines_cut']) ?? 0,
      result: StockResult.tryParse(j['result']),
    );
  }

  final int id;
  final StockImportStatus status;
  final int branchId;
  final DateTime? createdAt;
  final bool seesMoney;
  final List<StockPhoto> photos;
  final StockPaper paper;
  final SameReceipt? sameAs;

  /// None once it is applied or thrown away.
  final List<StockLine> lines;
  final int linesMax;

  /// So many more the paper has than one import takes.
  final int linesCut;
  final StockResult? result;

  bool get isClosed =>
      status == StockImportStatus.applied ||
      status == StockImportStatus.discarded;

  /// The lines as they were read, without what the store room knows of them: another text is another list.
  String get asRead => <Object?>[
    for (final StockLine l in lines)
      <Object?>[l.key, l.printed, l.quantity, l.unit.name, l.amount, l.ask],
  ].toString();
}

class ReceiptLine {
  const ReceiptLine({
    required this.ingredientId,
    this.name,
    this.unit,
    required this.quantity,
    this.amount,
    this.hasAmount = false,
  });

  factory ReceiptLine.fromJson(Json j) => ReceiptLine(
    ingredientId: intOf(j['ingredient_id']) ?? 0,
    name: stringOf(j['name']),
    // Also grams and millilitres, of an older stock-in
    unit: stringOf(j['base_unit']),
    quantity: stringOf(j['quantity']) ?? '0',
    amount: _decimal(j['amount']),
    hasAmount: j.containsKey('amount'),
  );

  final int ingredientId;
  final String? name;
  final String? unit;
  final String quantity;
  final String? amount;

  /// The server shows money to this person.
  final bool hasAmount;
}

/// A stock-in that is written (`GET /owner/stock/receipts`). The app only reads them.
class StockReceipt {
  const StockReceipt({
    required this.uuid,
    required this.receivedAt,
    this.createdBy,
    this.total,
    this.isVoided = false,
    this.voidReason,
    this.note,
    this.fromExpense = false,
    this.paper = const StockPaper(),
    this.lines = const <ReceiptLine>[],
  });

  static StockReceipt? tryParse(Object? raw) {
    final Json? j = jsonOf(raw);
    final String? uuid = stringOf(j?['uuid']);
    final DateTime? at = timeOf(j?['received_at']);
    if (j == null || uuid == null || at == null) return null;
    return StockReceipt(
      uuid: uuid,
      receivedAt: at,
      createdBy: stringOf(j['created_by_name']),
      total: _decimal(j['total_amount']),
      isVoided: j['voided_at'] != null,
      voidReason: stringOf(j['void_reason']),
      note: stringOf(j['note']),
      fromExpense: j['cash_movement_uuid'] != null,
      paper: StockPaper(
        number: stringOf(j['document_number']),
        date: stringOf(j['document_date']),
        supplier: stringOf(j['supplier']),
      ),
      lines: <ReceiptLine>[
        for (final Json l in jsonListOf(j['lines'])) ReceiptLine.fromJson(l),
      ],
    );
  }

  final String uuid;
  final DateTime receivedAt;
  final String? createdBy;

  /// Only to somebody who sees money.
  final String? total;
  final bool isVoided;
  final String? voidReason;
  final String? note;

  /// Bought with the money of a shift.
  final bool fromExpense;
  final StockPaper paper;
  final List<ReceiptLine> lines;
}

class ReceiptPage {
  const ReceiptPage(this.receipts, {this.nextCursor});

  final List<StockReceipt> receipts;
  final String? nextCursor;
}
