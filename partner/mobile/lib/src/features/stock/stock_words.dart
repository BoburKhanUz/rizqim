import 'package:partner_data/partner_data.dart';
import 'package:rizqim_core/rizqim_core.dart';

import '../../l10n/l10n.dart';
import '../../shell/error_text.dart';
import '../../shell/store_time.dart';
import 'photos/paper_photos.dart';

// The sentences of "Ombor", made from what a line is: the panel's `stockphoto/words.ts` in Dart.

RzLocale _locale(AppL10n tr) => RzLocale.parse(tr.language.code);

/// "1 234,5": thinly grouped, the comma of the language (a dot in English).
String decimalText(AppL10n tr, String value) {
  final int at = value.indexOf('.');
  final String whole = (at < 0 ? value : value.substring(0, at))
      .replaceAllMapped(RegExp(r'\B(?=(\d{3})+(?!\d))'), (Match _) => nbsp);
  if (at < 0) return whole;
  final String comma = tr.language == AppLanguage.en ? '.' : ',';
  return '$whole$comma${value.substring(at + 1)}';
}

/// "3 426 000 so'm".
String sumText(AppL10n tr, String? sum) => Money.parse(sum).format(_locale(tr));

String _number(AppL10n tr, String? value) => formatNumber(value, _locale(tr));

String amountOf(AppL10n tr, String value, StockUnit unit) =>
    '${decimalText(tr, value)}$nbsp${unitText(tr, unit)}';

String unitText(AppL10n tr, StockUnit unit) =>
    tr.t('stock.u${_capital(unit.name)}');

String quantityText(AppL10n tr, StockRow row) => Decimals.isMore(row.quantity)
    ? amountOf(tr, row.quantity!, row.unit.unit)
    : '';

String _capital(String code) => code[0].toUpperCase() + code.substring(1);

String _one(AppL10n tr, StockPack pack) =>
    tr.t('stock.one${_capital(pack.name)}');

String eachQuestion(AppL10n tr, EachAsk ask) => tr.t(
  'stock.ask${_capital(ask.unit?.name ?? 'gram')}',
  <String, Object?>{'pack': _one(tr, ask.one)},
);

/// Under the name: how the paper has it where that says something new, otherwise what one of it costs.
String secondLine(AppL10n tr, StockRow row) {
  if (row.saysMore) {
    return <String>[
      for (final String? s in <String?>[row.line.printed, row.line.printedPack])
        if (s != null && s.isNotEmpty) s,
    ].join(', ');
  }
  final String? price = row.price;
  return price == null || row.asks
      ? ''
      : tr.t('stock.atPrice', <String, Object?>{'price': sumText(tr, price)});
}

String? _moved(AppL10n tr, StockRow row) {
  final ({String now, String before})? prices = row.movedPrice;
  if (prices == null) return null;
  final StockUnit unit = row.jump != null
      ? row.target.base ?? row.unit.unit
      : row.unit.unit;
  return tr.t('stock.moved${_capital(unit.name)}', <String, Object?>{
    'now': _number(tr, prices.now),
    'before': _number(tr, prices.before),
  });
}

/// Why a line of the paper is left out until somebody says otherwise.
String outText(AppL10n tr, StockOut out) =>
    tr.t('stock.out${_capital(out.code)}');

/// Why a row is yellow, or what else is worth a look at it.
List<String> reasonsOf(AppL10n tr, StockRow row) {
  final StockLine line = row.line;
  final StockUnit base = row.unit.unit.base;
  final String? price = _moved(tr, row);
  final List<String> list = <String>[];
  bool marked(StockMark mark) => row.marks.contains(mark);

  if (row.asksQuantity) list.add(tr.t('stock.askQuantity'));
  if (row.asksEach != null && !row.asksQuantity) {
    list.add(eachQuestion(tr, row.asksEach!));
  }
  if (marked(StockMark.corrected)) {
    list.add(
      tr.t('stock.markCorrected', <String, Object?>{
        'now': decimalText(
          tr,
          line.options.firstOrNull?.quantity ?? row.quantity ?? '',
        ),
      }),
    );
  }
  if (marked(StockMark.packFromPrice) &&
      line.pack != null &&
      row.each != null &&
      !row.whole &&
      base == line.unit.base) {
    final String pack = _one(tr, line.pack!.unit);
    final String each = amountOf(tr, row.each!, base);
    list.add(
      // Another choice than the likely one is not what the price says
      line.options.isNotEmpty && row.chosenOption != 0
          ? '$pack = $each'
          : tr.t('stock.markPack', <String, Object?>{
              'pack': pack,
              'each': each,
            }),
    );
  }
  if (marked(StockMark.packDiffers) && line.pack?.each != null) {
    final String? other = Decimals.over(
      line.options.elementAtOrNull(1)?.quantity,
      line.pack!.count,
    );
    list.add(
      tr.t(
        other == null ? 'stock.markPackUsual' : 'stock.markPackDiffers',
        <String, Object?>{
          'pack': _one(tr, line.pack!.unit),
          'each': amountOf(tr, line.pack!.each!, base),
          if (other != null) 'other': amountOf(tr, other, base),
        },
      ),
    );
  }
  if (marked(StockMark.sum)) {
    final String? paper = line.options.firstOrNull?.amount;
    final String? counted = line.options.elementAtOrNull(1)?.amount;
    list.add(
      paper != null && counted != null && !Decimals.same(paper, counted)
          ? tr.t('stock.markSum', <String, Object?>{
              'counted': _number(tr, counted),
              'paper': _number(tr, paper),
            })
          : tr.t('stock.markSumPlain'),
    );
  }
  final bool jumped = marked(StockMark.price) || row.jump != null;
  // Of a weight that the price speaks against the price itself says nothing more
  final bool told = marked(StockMark.packDiffers) && row.jump == null;
  if (jumped) {
    list.add(
      price == null
          ? tr.t('stock.markPricePlain')
          : tr.t('stock.markPrice', <String, Object?>{'moved': price}),
    );
  }
  if (marked(StockMark.firstPrice)) list.add(tr.t('stock.markFirstPrice'));
  if (marked(StockMark.repeated)) list.add(tr.t('stock.markRepeated'));
  if (marked(StockMark.unsure)) list.add(tr.t('stock.markUnsure'));
  if (row.free) {
    list.add(tr.t('stock.free'));
  } else if (row.out != null) {
    list.add(outText(tr, row.out!));
  }
  // A row is not yellow without a word
  if (list.isEmpty && row.isYellow) list.add(tr.t('stock.markUnsure'));
  if (row.stock != null && !row.target.isNew && base != row.target.base) {
    list.add(
      tr.t('stock.inStock', <String, Object?>{
        'quantity': amountOf(tr, Decimals.short(row.stock!), row.target.base!),
      }),
    );
  }
  if (row.target.isNew) {
    list.add(tr.t('stock.newNote'));
  } else if (price != null && !jumped && !told && !row.asksQuantity) {
    list.add(price);
  }
  return list;
}

/// What stands on the button of one of the two likely ones: the number they differ in.
String optionText(AppL10n tr, StockRow row, StockOption option) {
  final bool alike = row.line.options.every(
    (StockOption o) => Decimals.same(o.quantity, option.quantity),
  );
  return option.quantity == null || (alike && option.amount != null)
      ? sumText(tr, option.amount)
      : amountOf(tr, option.quantity!, row.line.unit);
}

String subtitle(AppL10n tr, StockTally tally) => switch (tally.open) {
  1 => tr.t('stock.fillOne'),
  > 1 => tr.t('stock.fill', <String, Object?>{'n': tally.open}),
  _ when tally.rows.any((StockRow r) => r.isYellow) => tr.t('stock.look'),
  _ => tr.t('stock.clear'),
};

String mainWords(AppL10n tr, StockTally tally) => tally.rows.isEmpty
    ? tr.t('stock.nothing')
    : tally.open > 0
    ? tr.t('stock.left', <String, Object?>{'n': tally.open})
    : tr.t('stock.enter');

/// "Qog'ozda 3 434 000 so'm. Piyoz 2 kg kam kelgan."
String? paperLine(AppL10n tr, StockTally tally, String? paper) {
  final ({String by, List<StockDifference> because})? found = tally.difference(
    paper,
  );
  if (found == null || tally.rows.isEmpty) return null;
  if (Decimals.same(found.by, '0')) return tr.t('stock.paperSame');
  final String why = found.because.isEmpty || found.because.length > 2
      ? tr.t('stock.diffPlain', <String, Object?>{'sum': sumText(tr, found.by)})
      : <String>[
          for (final StockDifference d in found.because)
            tr.t('stock.diff${_capital(d.why.name)}', <String, Object?>{
              'name': d.row.target.name,
              if (d.quantity != null)
                'quantity': amountOf(tr, d.quantity!, d.row.unit.unit),
            }),
        ].join(', ');
  final String printed = tr.t('stock.paperTotal', <String, Object?>{
    'sum': sumText(tr, paper),
  });
  return '$printed $why.';
}

// --- Days -------------------------------------------------------------------------------------------------------

String _day(AppL10n tr, DateTime day, DateTime today) => formatDate(
  // As the phone's own day: the formatter asks no other clock
  DateTime(day.year, day.month, day.day),
  locale: _locale(tr),
  now: today,
);

/// "Bugun, 09:30", else "29-dek, 09:12", by the store's clock.
String whenText(
  AppL10n tr,
  DateTime moment, {
  required DateTime now,
  required String timezone,
}) {
  final DateTime at = storeTime(moment, timezone);
  final DateTime today = storeTime(now, timezone);
  String two(int n) => n.toString().padLeft(2, '0');
  final String time = '${two(at.hour)}:${two(at.minute)}';
  return (at.year, at.month, at.day) == (today.year, today.month, today.day)
      ? tr.t('stock.today', <String, Object?>{'time': time})
      : '${_day(tr, at, today)}, $time';
}

String sameAsText(
  AppL10n tr,
  SameReceipt same, {
  required DateTime now,
  required String timezone,
}) => tr.t('stock.sameAs', <String, Object?>{
  'when': <String>[
    whenText(tr, same.receivedAt, now: now, timezone: timezone),
    if ((same.createdBy ?? '').isNotEmpty) same.createdBy!,
  ].join(', '),
});

/// "№ 418, 30-dek, «Namuna Savdo»": the paper a receipt is from, as far as it is known.
String paperOf(AppL10n tr, StockPaper paper, {required DateTime now}) {
  final DateTime? date = DateTime.tryParse((paper.date ?? '').split('T').first);
  return <String>[
    if (paper.number != null)
      tr.t('stock.paperNumber', <String, Object?>{'number': paper.number}),
    if (date != null) _day(tr, date, now),
    ?paper.supplier,
  ].join(', ');
}

// --- What went wrong ----------------------------------------------------------------------------------------------

/// What a failed request about the photos says. A limit (of the day, of one import) is said in the server's own words,
/// which send to writing by hand: the app has none.
String photoErrorText(AppL10n tr, PartnerException e) {
  if (e.reasonCode == 'stock_photo_limit' && e.message.isNotEmpty) {
    return '${e.message} ${tr.t('stock.byHand')}';
  }
  final Set<String> about = <String>{
    for (final MapEntry<String, List<String>> f in e.errors.entries)
      for (final String text in f.value.take(1))
        switch (RegExp(r'^photos\.(\d+)$').firstMatch(f.key)?.group(1)) {
          null => text,
          final String at =>
            '${tr.t('stock.photo.photoN', <String, Object?>{'n': int.parse(at) + 1})}: $text',
        },
  };
  return about.isEmpty ? errorText(tr, e) : about.join(' ');
}

/// Why the camera or the gallery gave no photo.
String pickTroubleText(AppL10n tr, PickTrouble trouble) => switch (trouble) {
  PickTrouble.unreadable => tr.t('stock.photo.fileBad', <String, Object?>{
    'name': tr.t('stock.photoName'),
  }),
  PickTrouble.tooMany => tr.t('stock.photo.tooMany', <String, Object?>{
    'n': StockDesk.photosMax,
  }),
  PickTrouble.stuck => tr.t('stock.pickStuck'),
};

/// Why a paper is no import yet, as far as there is a reason.
List<String> paperProblems(AppL10n tr, Paper paper) => <String>[
  for (final PickTrouble trouble in paper.troubles)
    pickTroubleText(tr, trouble),
  if (paper.error case final PartnerException e?) photoErrorText(tr, e),
  if (paper.other != null) tr.t('stock.photo.otherTitle'),
];

/// Where a paper is that is no import yet.
String paperState(AppL10n tr, Paper paper) => tr.t(
  paper.sending
      ? 'stock.sending'
      : paper.isUnsure
      ? 'stock.unsure'
      : 'stock.notSent',
);

/// The same with the reasons.
String paperText(AppL10n tr, Paper paper) =>
    <String>[paperState(tr, paper), ...paperProblems(tr, paper)].join(' ');

/// Why the last press took nothing into the stock.
List<String> troubleTexts(
  AppL10n tr,
  StockTrouble trouble, {
  required StockImport current,
  required DateTime now,
  required String timezone,
}) => switch (trouble.kind) {
  StockTroubleKind.lost => <String>[tr.t('stock.answerLost')],
  StockTroubleKind.broken => <String>[tr.t('stock.answerBroken')],
  StockTroubleKind.jump => <String>[tr.t('stock.jump')],
  StockTroubleKind.samePaper => <String>[
    '${sameAsText(tr, trouble.same!, now: now, timezone: timezone)} '
        '${tr.t('stock.sameAgain')}',
  ],
  StockTroubleKind.changed => <String>[tr.t('stock.photo.listChanged')],
  StockTroubleKind.otherQuantity => <String>[
    tr.t('stock.otherQuantity', <String, Object?>{'name': trouble.name}),
  ],
  StockTroubleKind.tooMany => <String>[
    tr.t('stock.tooManyLines', <String, Object?>{'n': current.linesMax}),
  ],
  StockTroubleKind.refused => <String>[
    // The message is the sentence of the first field: said once
    if (trouble.error case final PartnerException e) errorText(tr, e),
    for (final String one in trouble.rest)
      if (!(trouble.error?.message ?? '').startsWith(one)) one,
  ],
};
