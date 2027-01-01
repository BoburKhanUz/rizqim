import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_partner/src/features/stock/stock_words.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/registry.dart';

import '../packages/partner_data/test/support/stock_lines.dart';

final AppL10n uz = AppL10n(AppLanguage.uz, mergedTexts());
final AppL10n ru = AppL10n(AppLanguage.ru, mergedTexts());
final AppL10n en = AppL10n(AppLanguage.en, mergedTexts());

/// The groups of a number stand apart by a space that does not break.
String plain(String? text) => (text ?? '').replaceAll('\u00a0', ' ');

StockEdits edited(
  StockLine line,
  LineEdit change, [
  StockEdits edits = StockEdits.none,
]) => edits.withEdit(line, change);

StockRow rowOf(StockLine line, [StockEdits edits = StockEdits.none]) =>
    StockRow(line, edits);

StockTally tallyOf(
  List<StockLine> lines, [
  StockEdits edits = StockEdits.none,
]) => StockTally(lines, edits);

List<String> reasons(StockLine line, [StockEdits edits = StockEdits.none]) =>
    reasonsOf(uz, rowOf(line, edits)).map(plain).toList();

/// The cases of the panel's `stockphoto/check.test.ts` that are about words.
void main() {
  test('decimals are shown in the way of the language', () {
    expect(plain(decimalText(uz, '1234567.5')), '1 234 567,5');
    expect(plain(decimalText(en, '4.8')), '4.8');
  });

  group('a line', () {
    test('that is clear says how the paper has it, and a moved price', () {
      expect(secondLine(uz, rowOf(meat())), 'Говядина б/к');
      expect(reasons(meat()), <String>['Kilosi 102 000, avval 95 000']);
      expect(reasons(meat(lastPrice: '100000')), isEmpty);
    });

    test('of a handwritten list says what one of it costs', () {
      final StockLine own = stockLine(
        '1-1',
        "Go'sht (mol, suyaksiz)",
        printed: "Go'sht",
        quantity: '8',
        amount: '760000',
      );
      expect(plain(secondLine(uz, rowOf(own))), "95 000 so'mdan");
    });

    test('corrected by hand offers both numbers', () {
      final StockRow row = rowOf(onion);
      expect(reasons(onion), <String>["Qo'lda 28 ga tuzatilgan"]);
      expect(
        <String>[
          for (final StockOption o in onion.options)
            plain(optionText(uz, row, o)),
        ],
        <String>['28 kg', '30 kg'],
      );
    });

    test('whose sack was worked out says so', () {
      expect(reasons(flour), <String>['Narxiga qarab 1 qop = 50 kg']);
      expect(
        reasons(
          flour,
          edited(
            flour,
            const LineEdit(quantity: Typed('25'), amount: Typed('300000.00')),
          ),
        ),
        <String>['1 qop = 25 kg'],
      );
    });

    test('of a sum that does not fit shows both sums', () {
      final StockLine carrot = stockLine(
        '1-2',
        'Sabzi',
        amount: '110000.00',
        marks: const <StockMark>[StockMark.sum],
        options: const <StockOption>[
          StockOption(quantity: '10', amount: '110000.00'),
          StockOption(quantity: '10', amount: '100000.00'),
        ],
      );
      expect(reasons(carrot), <String>[
        "Soni va narxidan 100 000 chiqadi, qog'ozda 110 000",
      ]);
      expect(
        plain(optionText(uz, rowOf(carrot), carrot.options[1])),
        "100 000 so'm",
      );
    });

    test('of something new says so', () {
      expect(reasons(paste), <String>["Yangi masalliq bo'lib qo'shiladi"]);
    });

    test('asks for what only the person can say', () {
      final StockLine sacks = stockLine(
        '1-2',
        'Guruch',
        ask: StockAsk.pack,
        quantity: null,
        pack: const LinePack(count: '2', unit: StockPack.sack),
      );
      expect(reasons(sacks), <String>['1 qop necha kilo?']);
      final StockLine oil = stockLine(
        '1-3',
        "O'simlik yog'i",
        ask: StockAsk.pack,
        quantity: '18',
        units: const <UnitOption>[
          UnitOption(StockUnit.kg, null),
          UnitOption(StockUnit.l, '1'),
        ],
        pack: const LinePack(count: '18', unit: StockPack.kg),
      );
      expect(reasons(oil), <String>['1 kilo necha litr?']);
      expect(
        eachQuestion(uz, rowOf(greens()).asksEach!),
        "1 bog'lam necha gramm?",
      );
    });

    test('whose sack differs from the last time says both sizes', () {
      final StockLine two = stockLine(
        '1-7',
        'Un',
        quantity: '50',
        marks: const <StockMark>[StockMark.packDiffers],
        options: const <StockOption>[
          StockOption(quantity: '50', amount: '600000.00'),
          StockOption(quantity: '100', amount: '600000.00'),
        ],
        pack: const LinePack(count: '2', unit: StockPack.sack, each: '25'),
      );
      expect(reasons(two), <String>[
        'Avval 1 qop 25 kg edi, narxiga qarab 50 kg',
      ]);
    });

    test('weighed by what one piece weighs says what goes into the stock', () {
      final StockLine cabbage = stockLine(
        'p-5',
        'Karam',
        quantity: '625',
        marks: const <StockMark>[StockMark.packFromPrice],
        pack: const LinePack(count: '25', unit: StockPack.sack, each: '25'),
        units: const <UnitOption>[kg, UnitOption(StockUnit.piece, '2.5')],
      );
      expect(
        reasons(
          cabbage,
          edited(
            cabbage,
            const LineEdit(unit: StockUnit.piece, quantity: Typed('25')),
          ),
        ),
        contains('Omborga 62,5 kg kiradi'),
      );
    });

    test('that did not come in says why, a gift that it is one', () {
      const LineEdit taken = LineEdit(skip: false);
      final StockLine back = stockLine(
        '1-2',
        'Piyoz',
        quantity: null,
        amount: null,
        leaveOut: StockOut.returned,
      );
      expect(
        reasons(back, edited(back, taken)),
        contains("Qog'ozda qaytarilgan deb yozilgan"),
      );
      final StockLine gift = stockLine(
        '1-3',
        'Sabzi',
        quantity: '2',
        amount: '0.00',
        leaveOut: StockOut.free,
      );
      expect(reasons(gift, edited(gift, taken)), <String>[
        'Tekin kelgan deb kiritiladi',
      ]);
      for (final StockOut out in StockOut.values) {
        expect(outText(uz, out), isNot(startsWith('stock.')));
      }
    });

    test('is never yellow without a word', () {
      for (final StockMark mark in StockMark.values) {
        expect(
          reasons(stockLine('1-1', 'Un', marks: <StockMark>[mark])),
          isNotEmpty,
          reason: mark.name,
        );
      }
      expect(
        reasons(
          stockLine('1-1', 'Un', marks: const <StockMark>[StockMark.unsure]),
        ),
        <String>[uz.t('stock.markUnsure')],
      );
    });
  });

  test('the button and the line under the heading count what is open', () {
    final StockTally one = tallyOf(<StockLine>[
      meat(),
      greens(unit: StockUnit.kg, units: const <UnitOption>[kg]),
    ]);
    expect(mainWords(uz, one), 'Yana 1 ta joy qoldi');
    expect(subtitle(uz, one), "Bitta joyini to'ldiring.");
    expect(
      subtitle(uz, tallyOf(<StockLine>[greens()])),
      "2 ta joyini to'ldiring.",
    );
    expect(
      subtitle(uz, tallyOf(<StockLine>[meat()])),
      "Hamma qator aniq o'qildi.",
    );
    final StockTally look = tallyOf(<StockLine>[onion]);
    expect(subtitle(uz, look), "Sariq qatorlarni bir ko'rib qo'ying.");
    expect(mainWords(uz, look), 'Omborga kirim qilish');
    expect(
      mainWords(
        uz,
        tallyOf(<StockLine>[onion], edited(onion, const LineEdit(skip: true))),
      ),
      'Yakunlash',
    );
  });

  test('the total beside that of the paper', () {
    String said(
      List<StockLine> lines,
      String? paper, [
      StockEdits edits = StockEdits.none,
    ]) => plain(paperLine(uz, tallyOf(lines, edits), paper));
    expect(
      said(<StockLine>[meat(), onion], '1650000'),
      "Qog'ozda 1 650 000 so'm. Piyoz 2 kg kam kelgan.",
    );
    expect(
      said(<StockLine>[meat()], '1530000.00'),
      "Qog'ozdagi jami bilan bir xil.",
    );
    expect(said(<StockLine>[meat()], null), '');
    expect(
      said(<StockLine>[meat()], '1500000'),
      "Qog'ozda 1 500 000 so'm. Farqi 30 000 so'm.",
    );
    final List<StockLine> two = <StockLine>[meat(), flour];
    expect(
      said(two, '1830000', edited(flour, const LineEdit(skip: true))),
      "Qog'ozda 1 830 000 so'm. Un (oliy nav) kiritilmaydi.",
    );
    expect(
      said(
        two,
        '1830000',
        edited(flour, const LineEdit(amount: Typed('290000'))),
      ),
      "Qog'ozda 1 830 000 so'm. Un (oliy nav) summasi o'zgartirilgan.",
    );
  });

  test('a price far from the usual one, with the numbers and without', () {
    StockEdits jumped(StockLine line, PriceJump jump) =>
        StockEdits.none.withJumps(
          tallyOf(<StockLine>[line]).rows,
          <String, PriceJump>{line.key: jump},
        );
    expect(
      reasons(
        meat(),
        jumped(meat(), const PriceJump(before: '9500', now: '102000')),
      ),
      <String>["Kilosi 102 000, avval 9 500. To'g'rimi?"],
    );
    final StockLine hidden = meat(lastPrice: null);
    expect(reasons(hidden, jumped(hidden, const PriceJump())), <String>[
      "Narxi odatdagidan juda farq qiladi. To'g'rimi?",
    ]);
    // Of the price it has now nothing is said that was true of another one
    final StockLine marked = meat(marks: const <StockMark>[StockMark.price]);
    expect(
      reasons(marked, edited(marked, const LineEdit(quantity: Typed('1.5')))),
      isNot(contains(contains("To'g'rimi?"))),
    );
  });

  test('days by the clock of the store, in the words of the language', () {
    final DateTime now = DateTime.utc(2026, 12, 30, 5);
    String when(AppL10n tr, DateTime at) =>
        plain(whenText(tr, at, now: now, timezone: 'Asia/Tashkent'));
    // 00:30 in the store is still yesterday in UTC
    expect(when(uz, DateTime.utc(2026, 12, 29, 19, 30)), 'Bugun, 00:30');
    final DateTime before = DateTime.utc(2026, 12, 29, 4, 12);
    expect(when(uz, before), '29-dek, 09:12');
    expect(when(ru, before), '29 дек., 09:12');
    expect(when(en, before), 'Dec 29, 09:12');
    expect(when(uz, DateTime.utc(2025, 12, 29)), '29-dek 2025, 05:00');
    expect(
      plain(
        sameAsText(
          uz,
          SameReceipt(uuid: 'x', receivedAt: before, createdBy: 'Nodira'),
          now: now,
          timezone: 'Asia/Tashkent',
        ),
      ),
      "Shunga o'xshash kirim bor: 29-dek, 09:12, Nodira.",
    );
  });

  test('the paper of a receipt, as far as it is known', () {
    final DateTime now = DateTime.utc(2026, 12, 30, 5);
    expect(
      plain(
        paperOf(
          uz,
          const StockPaper(
            number: '418',
            date: '2026-12-30',
            supplier: 'Namuna Savdo',
          ),
          now: now,
        ),
      ),
      '№ 418, 30-dek, Namuna Savdo',
    );
    expect(paperOf(uz, const StockPaper(), now: now), '');
  });

  test('a limit of the server: its words, and where it is written by hand', () {
    const PartnerException limit = PartnerException(
      failure: ApiFailure.refused,
      statusCode: 429,
      message: "Ertaga yana mumkin, hozir kirimni qo'lda yozing.",
      reasonCode: 'stock_photo_limit',
    );
    expect(
      photoErrorText(uz, limit),
      "Ertaga yana mumkin, hozir kirimni qo'lda yozing. "
      "Qo'lda kirim Hamkor panelida yoziladi.",
    );
  });
}
