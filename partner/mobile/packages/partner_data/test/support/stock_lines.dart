import 'package:partner_data/partner_data.dart';

const UnitOption kg = UnitOption(StockUnit.kg, '1');

/// A line of a paper, clear unless said otherwise; its ingredient has the number after the dash of [key].
StockLine stockLine(
  String key,
  String name, {
  String? printed,
  String? printedPack,
  bool isNew = false,
  String? quantity = '10',
  StockUnit unit = StockUnit.kg,
  List<UnitOption> units = const <UnitOption>[kg],
  String? amount = '100000.00',
  String? lastPrice,
  List<StockMark> marks = const <StockMark>[],
  List<StockOption> options = const <StockOption>[],
  StockAsk? ask,
  LinePack? pack,
  StockOut? leaveOut,
}) => StockLine(
  key: key,
  printed: printed ?? name,
  printedPack: printedPack,
  ingredientId: isNew ? null : int.parse(key.split('-')[1]),
  name: name,
  quantity: quantity,
  unit: unit,
  units: units,
  amount: amount,
  lastPrice: lastPrice,
  marks: marks,
  options: options,
  ask: ask,
  pack: pack,
  leaveOut: leaveOut,
);

StockLine meat({
  String? lastPrice = '95000',
  List<StockMark> marks = const <StockMark>[],
}) => stockLine(
  '1-1',
  "Go'sht (mol, suyaksiz)",
  printed: 'Говядина б/к',
  quantity: '15',
  amount: '1530000.00',
  lastPrice: lastPrice,
  marks: marks,
);

final StockLine onion = stockLine(
  '1-4',
  'Piyoz',
  printed: 'Лук репчатый',
  quantity: '28',
  amount: '112000.00',
  lastPrice: '3900',
  marks: const <StockMark>[StockMark.corrected],
  options: const <StockOption>[
    StockOption(quantity: '28', amount: '112000.00'),
    StockOption(quantity: '30', amount: '120000.00'),
  ],
);

final StockLine flour = stockLine(
  '1-7',
  'Un (oliy nav)',
  printed: 'Мука в/с',
  printedPack: '1 мешок',
  quantity: '50',
  amount: '300000.00',
  marks: const <StockMark>[StockMark.packFromPrice],
  options: const <StockOption>[
    StockOption(quantity: '50', amount: '300000.00'),
    StockOption(quantity: '25', amount: '300000.00'),
  ],
  pack: const LinePack(count: '1', unit: StockPack.sack, each: '50'),
);

final StockLine paste = stockLine(
  '1-6',
  'Tomat pastasi',
  isNew: true,
  printed: 'Томатная паста',
  printedPack: '6 × 0,8 кг',
  quantity: '4.8',
  amount: '144000.00',
  pack: const LinePack(count: '6', unit: StockPack.piece, each: '0.8'),
);

StockLine greens({
  bool isNew = false,
  String bunch = '',
  StockUnit unit = StockUnit.bunch,
  List<UnitOption>? units,
}) => stockLine(
  '1-4',
  "Ko'kat",
  isNew: isNew,
  quantity: null,
  amount: '15000.00',
  ask: StockAsk.quantity,
  unit: unit,
  units:
      units ??
      <UnitOption>[
        UnitOption(StockUnit.bunch, bunch.isEmpty ? null : bunch),
        kg,
      ],
);

StockImport importOf(
  List<StockLine> lines, {
  StockPaper paper = const StockPaper(),
  SameReceipt? sameAs,
}) => StockImport(
  id: 12,
  status: StockImportStatus.ready,
  branchId: 12,
  seesMoney: true,
  photos: const <StockPhoto>[
    StockPhoto(n: 1, status: StockPhotoStatus.done, lines: 1),
  ],
  paper: paper,
  sameAs: sameAs,
  lines: lines,
);
