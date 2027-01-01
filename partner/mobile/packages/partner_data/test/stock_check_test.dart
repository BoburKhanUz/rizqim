import 'dart:convert';

import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

import 'support/stock_lines.dart';

// The cases of the panel's `stockphoto/check.test.ts`; those about sentences are in the app's stock_words_test.dart.

StockEdits edited(
  StockLine line,
  LineEdit change, [
  StockEdits edits = StockEdits.none,
]) => edits.withEdit(line, change);

LineEdit say({
  String? quantity,
  String? amount,
  String? each,
  StockUnit? unit,
  StockTarget? target,
  bool? skip,
  bool answered = false,
}) => LineEdit(
  quantity: quantity == null ? null : Typed(quantity),
  amount: amount == null ? null : Typed(amount),
  each: each == null ? null : Typed(each),
  unit: unit,
  target: target,
  skip: skip,
  answered: answered,
);

Map<String, Object?> sentOf(
  StockLine line, [
  StockEdits edits = StockEdits.none,
]) =>
    (applyBody(
                  importOf(<StockLine>[line]),
                  StockTally(<StockLine>[line], edits),
                )['lines']!
                as List<Object?>)
            .first!
        as Map<String, Object?>;

void main() {
  group('decimal numbers', () {
    test('are counted without losing anything', () {
      expect(Decimals.times('6', '0.8'), '4.8');
      expect(Decimals.times('0.1', '0.2'), '0.02');
      expect(Decimals.over('1530000.00', '15'), '102000');
      expect(Decimals.over('100', '0'), isNull);
      expect(Decimals.times('999999999999.99', '999999999'), isNotNull);
    });

    List<String?> typed(List<String> raw, int decimals) => <String?>[
      for (final String r in raw) Decimals.typed(r, decimals: decimals),
    ];

    test('are typed with a comma or a dot', () {
      expect(
        typed(<String>[
          '4,8', '4.8', '1 234,5', '007', ',5', '12.', '', 'abc', //
        ], 3),
        <String?>['4.8', '4.8', '1234.5', '7', '0.5', '12.', null, null],
      );
      expect(typed(<String>['0,1234'], 3), <String>['0.123']);
    });

    test('take a separator before three digits of a sum for a thin group', () {
      expect(
        typed(<String>[
          '25.000', '1.530.000', '25,5', '25 000,00', '1.530.000,50', //
        ], 2),
        <String>['25000', '1530000', '25.5', '25000.00', '1530000.50'],
      );
    });

    test('of a sum end with two decimals, and never grow a thousand times', () {
      expect(
        typed(<String>[
          '120 000,505', '1 530 000.001', '1234,5678', '1.530.000,505', //
        ], 2),
        <String>['120000.50', '1530000.00', '1234.56', '1530000.50'],
      );
    });

    test('hold as many digits as the server takes', () {
      expect(typed(<String>['1 530 000 000', '999999999999,99'], 2), <String>[
        '1530000000',
        '999999999999.99',
      ]);
      expect(typed(<String>['123456789', '12345678901'], 3), <String>[
        '123456789',
        '123456789',
      ]);
    });
  });

  group('a line', () {
    test('that is clear is not yellow; a price that moved is known', () {
      final StockRow row = StockRow(meat(), StockEdits.none);
      expect(row.isYellow, isFalse);
      expect(row.open, isEmpty);
      expect(row.movedPrice, (now: '102000', before: '95000'));
      expect(
        StockRow(meat(lastPrice: '100000'), StockEdits.none).movedPrice,
        isNull,
      );
    });

    test('corrected by hand is yellow and offers both numbers', () {
      final StockRow row = StockRow(onion, StockEdits.none);
      expect((row.isYellow, row.chosenOption), (true, 0));
      final StockRow other = StockRow(
        onion,
        edited(onion, say(quantity: '30', amount: '120000.00')),
      );
      expect((other.chosenOption, other.amount), (1, '120000.00'));
    });

    test('whose sack was worked out sends what one of them holds', () {
      expect(
        sentOf(flour, edited(flour, say(quantity: '25', amount: '300000.00'))),
        <String, Object?>{
          'key': '1-7',
          'ingredient_id': 7,
          'quantity': '25',
          'unit': 'kg',
          'amount': '300000',
          'pack_each': '25',
          'pack_confirmed': true,
          'stock_quantity': '25',
        },
      );
    });

    test('of something new is not yellow by itself', () {
      final StockRow row = StockRow(paste, StockEdits.none);
      expect((row.isYellow, row.target.isNew), (false, true));
      expect(sentOf(paste), <String, Object?>{
        'key': '1-6',
        'new': <String, Object?>{
          'name': 'Tomat pastasi',
          'base_unit': 'kg',
          'unit': 'kg',
        },
        'quantity': '4.8',
        'unit': 'kg',
        'amount': '144000',
        'pack_each': '0.8',
        'stock_quantity': '4.8',
      });
    });

    test('that somebody looked at in the sheet is not doubtful any more', () {
      expect(
        StockRow(onion, edited(onion, say(answered: true))).isYellow,
        isFalse,
      );
    });

    test('of a photo that was read again does not take the corrections of '
        'another one', () {
      final StockEdits edits = edited(onion, say(quantity: '30'));
      final StockLine again = stockLine('1-4', 'Sabzi');
      expect(edits.of(onion), isNotNull);
      expect(edits.of(again), isNull);
    });
  });

  group('what only the person can say', () {
    test('greens: by the kilo there is one field, by the bunch what a bunch '
        'weighs too', () {
      final StockLine line = greens();
      final StockRow start = StockRow(line, StockEdits.none);
      expect(start.open, <OpenPlace>[OpenPlace.quantity, OpenPlace.each]);
      expect(start.asksEach!.one, StockPack.bunch);
      expect(start.asksEach!.unit, isNull);
      expect(
        StockRow(line, edited(line, say(unit: StockUnit.kg))).open,
        <OpenPlace>[OpenPlace.quantity],
      );

      final StockEdits bunches = edited(line, say(quantity: '3', each: '100'));
      expect(StockRow(line, bunches).open, isEmpty);
      expect(sentOf(line, bunches), <String, Object?>{
        'key': '1-4',
        'ingredient_id': 4,
        'quantity': '3',
        'unit': 'bunch',
        'amount': '15000',
        'pack_each': '0.1',
        'stock_quantity': '0.3',
      });
      expect(
        sentOf(line, edited(line, say(unit: StockUnit.kg, quantity: '0.5'))),
        <String, Object?>{
          'key': '1-4',
          'ingredient_id': 4,
          'quantity': '0.5',
          'unit': 'kg',
          'amount': '15000',
          'stock_quantity': '0.5',
        },
      );
    });

    test('greens kept by the bunch that came by the kilo: still what one '
        'bunch weighs, in kilograms', () {
      final StockLine kept = greens(
        units: const <UnitOption>[
          UnitOption(StockUnit.bunch, '1'),
          UnitOption(StockUnit.kg, null),
        ],
      );
      expect(StockRow(kept, StockEdits.none).open, <OpenPlace>[
        OpenPlace.quantity,
      ]);
      final StockEdits kilos = edited(
        kept,
        say(unit: StockUnit.kg, quantity: '0.5', each: '100'),
      );
      final EachAsk ask = StockRow(kept, kilos).asksEach!;
      expect((ask.one, ask.unit), (StockPack.bunch, null));
      expect(
        sentOf(kept, kilos),
        allOf(
          containsPair('quantity', '0.5'),
          containsPair('unit', 'kg'),
          containsPair('pack_each', '0.1'),
        ),
      );
    });

    test('a new ingredient takes its unit from the choice', () {
      final StockLine fresh = greens(isNew: true, bunch: '1');
      expect(
        sentOf(fresh, edited(fresh, say(quantity: '3')))['new'],
        <String, Object?>{
          'name': "Ko'kat",
          'base_unit': 'piece',
          'unit': 'bunch',
        },
      );
      expect(
        sentOf(
          fresh,
          edited(fresh, say(quantity: '3', unit: StockUnit.kg)),
        )['new'],
        <String, Object?>{'name': "Ko'kat", 'base_unit': 'kg', 'unit': 'kg'},
      );
    });

    test('a sack: the count times the answer', () {
      StockLine sacks(String count) => stockLine(
        '1-2',
        'Guruch',
        ask: StockAsk.pack,
        quantity: null,
        pack: LinePack(count: count, unit: StockPack.sack),
      );
      final StockLine two = sacks('2');
      expect(StockRow(two, StockEdits.none).open, <OpenPlace>[OpenPlace.each]);
      expect(
        sentOf(two, edited(two, say(each: '25'))),
        allOf(containsPair('quantity', '50'), containsPair('pack_each', '25')),
      );
      // The whole said in the sheet is as good, but says nothing of what one of two sacks holds
      final Map<String, Object?> whole = sentOf(
        two,
        edited(two, say(quantity: '48')),
      );
      expect(whole['quantity'], '48');
      expect(whole.containsKey('pack_each'), isFalse);
      final StockLine one = sacks('1');
      expect(
        sentOf(one, edited(one, say(quantity: '48'))),
        containsPair('pack_each', '48'),
      );
    });

    test('oil kept in litres that came by the kilo: how many litres one kilo '
        'is, and the same number goes back', () {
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
      final EachAsk ask = StockRow(oil, StockEdits.none).asksEach!;
      expect((ask.one, ask.unit), (StockPack.kg, StockUnit.l));
      expect(
        sentOf(oil, edited(oil, say(each: '1.09'))),
        allOf(
          containsPair('quantity', '18'),
          containsPair('unit', 'kg'),
          containsPair('pack_each', '1.09'),
        ),
      );
    });

    test('stands first, and an emptied field is open again', () {
      final StockTally tally = StockTally(<StockLine>[
        meat(),
        greens(),
      ], StockEdits.none);
      expect(tally.rows.first.line.key, '1-4');
      expect(tally.open, 2);
      final StockLine line = greens(unit: StockUnit.kg);
      final StockEdits emptied = edited(
        line,
        const LineEdit(quantity: Typed(null)),
        edited(line, say(quantity: '3')),
      );
      expect(StockRow(line, emptied).open, <OpenPlace>[OpenPlace.quantity]);
    });
  });

  group('the total beside that of the paper', () {
    ({String by, List<(DiffWhy, String?)> because})? diff(
      List<StockLine> lines,
      String? paper, [
      StockEdits edits = StockEdits.none,
    ]) {
      final ({String by, List<StockDifference> because})? d = StockTally(
        lines,
        edits,
      ).difference(paper);
      return d == null
          ? null
          : (
              by: d.by,
              because: <(DiffWhy, String?)>[
                for (final StockDifference one in d.because)
                  (one.why, one.quantity),
              ],
            );
    }

    void check(
      List<StockLine> lines,
      String? paper,
      String by,
      List<(DiffWhy, String?)> because, [
      StockEdits edits = StockEdits.none,
    ]) {
      final ({String by, List<(DiffWhy, String?)> because}) d = diff(
        lines,
        paper,
        edits,
      )!;
      expect(d.by, by);
      expect(d.because, because);
    }

    test('is explained by the line that was corrected', () {
      expect(
        StockTally(<StockLine>[meat(), onion], StockEdits.none).total,
        '1642000',
      );
      check(
        <StockLine>[meat(), onion],
        '1650000',
        '8000',
        <(DiffWhy, String?)>[(DiffWhy.less, '2')],
      );
    });

    test('is the same, unknown, or differs for no reason that is seen', () {
      check(<StockLine>[meat()], '1530000.00', '0', <(DiffWhy, String?)>[]);
      expect(diff(<StockLine>[meat()], null), isNull);
      check(<StockLine>[meat()], '1500000', '30000', <(DiffWhy, String?)>[]);
    });

    test('names what is left out or changed', () {
      final List<StockLine> lines = <StockLine>[meat(), flour];
      check(lines, '1830000', '300000', <(DiffWhy, String?)>[
        (DiffWhy.skipped, null),
      ], edited(flour, say(skip: true)));
      check(lines, '1830000', '10000', <(DiffWhy, String?)>[
        (DiffWhy.amount, null),
      ], edited(flour, say(amount: '290000')));
      check(
        lines,
        '1830000',
        '0',
        <(DiffWhy, String?)>[],
        edited(flour, say(quantity: '40')),
      );
    });
  });

  group('what the server refuses', () {
    Map<String, Object?> body(StockEdits edits, [List<StockLine>? lines]) {
      final List<StockLine> all = lines ?? <StockLine>[meat(), onion];
      return applyBody(
        importOf(
          all,
          paper: const StockPaper(number: '418', date: '2026-12-30'),
        ),
        StockTally(all, edits),
      );
    }

    test('a price far from the usual one: sent as seen the next time, and not '
        'after it was changed', () {
      final StockEdits jumped = StockEdits.none.withJumps(
        StockTally(<StockLine>[meat(), onion], StockEdits.none).rows,
        const <String, PriceJump>{
          '1-1': PriceJump(before: '9500', now: '102000'),
        },
      );
      final StockRow row = StockRow(meat(), jumped);
      expect(row.isYellow, isTrue);
      expect(row.movedPrice, (now: '102000', before: '9500'));
      expect(body(StockEdits.none)['seen_jumps'], isEmpty);
      expect(body(jumped)['seen_jumps'], <String>['1-1']);
      expect(
        body(edited(meat(), say(amount: '15300000'), jumped))['seen_jumps'],
        isEmpty,
      );
    });

    test('a jump that was marked from the start is seen with the list', () {
      final StockLine marked = meat(marks: const <StockMark>[StockMark.price]);
      final List<StockLine> lines = <StockLine>[marked];
      expect(body(StockEdits.none, lines)['seen_jumps'], <String>['1-1']);
      expect(
        body(edited(marked, say(answered: true)), lines)['seen_jumps'],
        <String>['1-1'],
      );
      final StockEdits other = edited(marked, say(quantity: '1.5'));
      expect(body(other, lines)['seen_jumps'], isEmpty);
      expect(StockRow(marked, other).marks, isEmpty);
    });

    test('is put at its line', () {
      final ({Map<String, Map<String, String>> byKey, List<String> rest}) e =
          placeErrors(const <String, String>{
            'lines.1.quantity': 'Miqdor',
            'lines.0.new.name': 'Nom',
            'lines': 'Umumiy',
          }, body(StockEdits.none));
      expect(e.byKey, <String, Map<String, String>>{
        '1-4': <String, String>{'quantity': 'Miqdor'},
        '1-1': <String, String>{'new.name': 'Nom'},
      });
      expect(e.rest, <String>['Umumiy']);
    });

    test('a skipped line is not sent, and the paper goes along', () {
      final Map<String, Object?> sent = body(edited(meat(), say(skip: true)));
      expect(sent['paper'], <String, Object?>{
        'number': '418',
        'date': '2026-12-30',
        'supplier': null,
      });
      expect(sent['lines'], <Object>[containsPair('key', '1-4')]);
    });

    test('the receipt of this paper: the one the refusal named before the one '
        'of the list', () {
      final SameReceipt same = SameReceipt(
        uuid: 'a',
        receivedAt: DateTime.utc(2027),
      );
      final StockTally tally = StockTally(<StockLine>[meat()], StockEdits.none);
      final StockImport list = importOf(<StockLine>[meat()], sameAs: same);
      expect(applyBody(list, tally)['seen_same_as'], 'a');
      expect(applyBody(list, tally, told: 'b')['seen_same_as'], 'b');
      expect(
        applyBody(importOf(<StockLine>[meat()]), tally).keys,
        isNot(contains('seen_same_as')),
      );
    });
  });

  group('a receipt that is written', () {
    final StockLine weighed = greens();
    final List<StockLine> all = <StockLine>[meat(), paste, weighed];
    final Map<String, Object?> body = applyBody(
      importOf(all),
      StockTally(all, edited(weighed, say(quantity: '3', each: '100'))),
    );
    List<ReceiptLine> kept({
      bool money = true,
      String meatQuantity = '15.000000',
      String pasteName = 'Tomat pastasi',
      String pasteQuantity = '4.800000',
      int greensId = 4,
      String greensAmount = '15000.00',
    }) {
      ReceiptLine line(int id, String name, String quantity, String amount) =>
          ReceiptLine(
            ingredientId: id,
            name: name,
            quantity: quantity,
            amount: money ? amount : null,
            hasAmount: money,
          );
      return <ReceiptLine>[
        line(1, "Go'sht (mol, suyaksiz)", meatQuantity, '1530000.00'),
        line(77, pasteName, pasteQuantity, '144000.00'),
        line(greensId, "Ko'kat", '0.300000', greensAmount),
      ];
    }

    test('is ours when it has the same goods for the same money', () {
      expect(isKept(body, kept()), isTrue);
      expect(isKept(body, kept(money: false)), isTrue);
    });

    test('is ours when the store writes the new one otherwise', () {
      expect(isKept(body, kept(pasteName: 'Томат пастаси')), isTrue);
      expect(
        isKept(body, kept(pasteName: 'Томат', pasteQuantity: '4.700000')),
        isFalse,
      );
      expect(isKept(body, kept(pasteName: 'Томат', greensId: 5)), isFalse);
    });

    test("is somebody else's with another quantity, sum, ingredient or number "
        'of lines', () {
      expect(isKept(body, kept(meatQuantity: '14.000000')), isFalse);
      expect(isKept(body, kept(greensAmount: '16000.00')), isFalse);
      expect(isKept(body, kept().sublist(1)), isFalse);
    });
  });

  test('a typed name that is in the store by now takes that ingredient', () {
    const StockTarget there = StockTarget(
      id: 90,
      name: "TO\u2018MAT pastasi",
      base: StockUnit.kg,
    );
    final StockLine line = meat();
    StockTarget? after(String typed) => edited(
      line,
      LineEdit(target: StockTarget(name: typed)),
    ).withTargets(<StockTarget>[there]).of(line)!.target;
    expect(after("To'mat Pastasi")!.id, 90);
    expect(after("To'mat")!.id, isNull);
  });

  group('what the paper has as no goods received', () {
    final StockLine back = stockLine(
      'a-1',
      'Piyoz',
      quantity: null,
      amount: null,
      leaveOut: StockOut.returned,
    );
    final StockLine none = stockLine(
      'b-2',
      'Tuz',
      quantity: '0',
      amount: '0.00',
      leaveOut: StockOut.nothing,
    );
    final StockLine gift = stockLine(
      'c-3',
      'Sabzi',
      quantity: '2',
      amount: '0.00',
      leaveOut: StockOut.free,
    );

    test('is left out until somebody takes it in', () {
      final StockTally all = StockTally(<StockLine>[
        meat(),
        back,
        none,
        gift,
      ], StockEdits.none);
      expect(all.rows.single.line.key, '1-1');
      expect(all.skipped.length, 3);
      expect(all.open, 0);
      for (final StockLine one in <StockLine>[back, none]) {
        final StockRow row = StockTally(<StockLine>[
          one,
        ], edited(one, say(skip: false))).rows.single;
        expect(row.open, <OpenPlace>[OpenPlace.quantity]);
        expect(row.isYellow, isTrue);
        expect(row.out, one.leaveOut);
      }
    });

    test('stands at its own place when it is taken in', () {
      final StockLine asks = stockLine(
        'a-1',
        'Piyoz',
        quantity: null,
        ask: StockAsk.quantity,
        leaveOut: StockOut.returned,
      );
      expect(
        StockTally(<StockLine>[
          meat(),
          asks,
          greens(),
        ], edited(asks, say(skip: false))).rows.map((StockRow r) => r.line.key),
        <String>['1-4', '1-1', 'a-1'],
      );
    });

    test(
      'a gift that is taken in is said to be one, unless a sum is typed',
      () {
        final StockEdits taken = edited(gift, say(skip: false));
        expect(
          sentOf(gift, taken),
          allOf(
            containsPair('quantity', '2'),
            containsPair('amount', null),
            containsPair('free', true),
          ),
        );
        expect(
          sentOf(gift, edited(gift, say(amount: '9000'), taken)).keys,
          isNot(contains('free')),
        );
        expect(sentOf(meat()).keys, isNot(contains('free')));
      },
    );
  });

  group('how much a sack holds', () {
    test('worked out from the price is remembered only when the person says '
        'it', () {
      expect(sentOf(flour).keys, isNot(contains('pack_confirmed')));
      expect(
        sentOf(flour, edited(flour, say(quantity: '50'))),
        allOf(
          containsPair('pack_each', '50'),
          containsPair('pack_confirmed', true),
        ),
      );
      // Something else was corrected in the sheet: of the weight nothing was said
      expect(
        sentOf(
          flour,
          edited(flour, say(amount: '310000', answered: true)),
        ).keys,
        isNot(contains('pack_confirmed')),
      );
    });

    test('of several sacks it is said by one of the offered sizes only', () {
      final StockLine two = stockLine(
        '1-7',
        'Un',
        quantity: '100',
        marks: const <StockMark>[StockMark.packFromPrice],
        options: const <StockOption>[
          StockOption(quantity: '100', amount: '600000.00'),
          StockOption(quantity: '50', amount: '600000.00'),
        ],
        pack: const LinePack(count: '2', unit: StockPack.sack, each: '50'),
      );
      expect(
        sentOf(two, edited(two, say(quantity: '50'))),
        containsPair('pack_each', '25'),
      );
      // One of them came half empty
      final Map<String, Object?> typed = sentOf(
        two,
        edited(two, say(quantity: '80')),
      );
      expect(typed.keys, isNot(contains('pack_each')));
      expect(typed.keys, isNot(contains('pack_confirmed')));
    });

    test('two readings of what a sack weighs answer the question with one '
        'press', () {
      final StockLine one = stockLine(
        '1-7',
        'Un',
        ask: StockAsk.pack,
        quantity: null,
        amount: '300000.00',
        pack: const LinePack(count: '1', unit: StockPack.sack),
        options: const <StockOption>[
          StockOption(quantity: '50', amount: '300000.00'),
          StockOption(quantity: '25', amount: '300000.00'),
        ],
        marks: const <StockMark>[StockMark.unsure],
      );
      expect(StockRow(one, StockEdits.none).open, <OpenPlace>[OpenPlace.each]);
      final StockRow chosen = StockRow(
        one,
        edited(one, say(quantity: '25', amount: '300000.00', unit: .kg)),
      );
      expect(chosen.open, isEmpty);
      expect((chosen.quantity, chosen.each), ('25', '25'));
      expect((chosen.asksQuantity, chosen.chosenOption), (false, 1));
    });
  });

  // LineNumbers::inBase of the server: rounded half up to six decimals
  group('what goes into the stock is what the server counts', () {
    BigInt millionths(String text) => Decimals.parse(text)!;
    BigInt received(Map<String, Object?> sent, StockUnit? base) {
      final StockUnit unit = StockUnit.tryParse(sent['unit'])!;
      final BigInt quantity = millionths(sent['quantity']! as String);
      if (base == null || unit.base == base) return quantity;
      final BigInt each = millionths(sent['pack_each']! as String);
      expect(each > BigInt.zero, isTrue);
      final BigInt one = BigInt.from(1000000);
      return base == StockUnit.piece
          ? (BigInt.two * quantity * one + each) ~/ (BigInt.two * each)
          : (BigInt.two * quantity * each + one) ~/ (BigInt.two * one);
    }

    final List<LinePack?> packs = <LinePack?>[
      null,
      for (final StockPack unit in <StockPack>[
        StockPack.sack,
        StockPack.piece,
        StockPack.bunch,
      ])
        for (final String count in <String>['1', '25'])
          for (final String? each in <String?>[null, '2', '25'])
            LinePack(count: count, unit: unit, each: each),
    ];
    final List<LineEdit> changes = <LineEdit>[
      const LineEdit(),
      say(quantity: '12.5'),
      const LineEdit(quantity: Typed(null)),
      say(quantity: '0'),
      say(each: '250'),
      const LineEdit(quantity: Typed(null), each: Typed('250')),
      say(quantity: '7', each: '250'),
      const LineEdit(quantity: Typed(null), skip: false, answered: true),
      say(
        target: const StockTarget(id: 99, name: 'K', base: StockUnit.piece),
      ),
      say(
        target: const StockTarget(id: 98, name: 'K', base: StockUnit.kg),
        each: '400',
      ),
      say(target: const StockTarget(name: 'Yangi')),
    ];

    for (final StockUnit? base in <StockUnit?>[
      StockUnit.kg,
      StockUnit.l,
      StockUnit.piece,
      null,
    ]) {
      for (final StockUnit unit in <StockUnit>[
        StockUnit.kg,
        StockUnit.piece,
        StockUnit.bunch,
      ]) {
        test('kept in ${base?.name ?? 'new'}, on the paper in ${unit.name}: '
            'for every ask, mark, pack and correction', () {
          int filled = 0;
          final Set<StockUnit> offered = <StockUnit>{
            unit,
            if (base != null && base != StockUnit.piece) base,
            StockUnit.bunch,
            if (base == null || base == StockUnit.piece) StockUnit.kg,
          };
          for (final String? weight in <String?>[null, '2.5']) {
            for (final StockAsk? ask in <StockAsk?>[null, ...StockAsk.values]) {
              for (final List<StockMark> marks in const <List<StockMark>>[
                <StockMark>[],
                <StockMark>[StockMark.packFromPrice],
                <StockMark>[StockMark.packDiffers],
                <StockMark>[StockMark.price, StockMark.unsure],
              ]) {
                for (final LinePack? pack in packs) {
                  for (final String? quantity in <String?>[null, '25', '50']) {
                    final StockLine line = stockLine(
                      'p-5',
                      'Karam',
                      isNew: base == null,
                      ask: ask,
                      marks: marks,
                      pack: pack,
                      quantity: quantity,
                      unit: unit,
                      units: <UnitOption>[
                        for (final StockUnit u in offered)
                          UnitOption(
                            u,
                            base == null || u.base == base ? '1' : weight,
                          ),
                      ],
                    );
                    for (final LineEdit change in changes) {
                      for (final StockUnit? chosen in <StockUnit?>[
                        null,
                        StockUnit.kg,
                        StockUnit.piece,
                        StockUnit.bunch,
                      ]) {
                        final StockEdits edits = edited(
                          line,
                          change.withChange(LineEdit(unit: chosen)),
                        );
                        final StockRow row = StockRow(line, edits);
                        if (row.open.contains(OpenPlace.quantity)) {
                          expect(row.asksQuantity, isTrue);
                        }
                        if (row.open.contains(OpenPlace.each)) {
                          expect(row.asksEach, isNotNull);
                        }
                        if (row.open.isNotEmpty) continue;
                        filled++;
                        final Map<String, Object?> sent = sentOf(line, edits);
                        final String stock = sent['stock_quantity']! as String;
                        expect(
                          stock,
                          matches(RegExp(r'^\d{1,9}(\.\d{1,6})?$')),
                        );
                        final BigInt off =
                            millionths(stock) -
                            received(
                              sent,
                              row.target.isNew ? null : row.target.base,
                            );
                        expect(off.abs() <= BigInt.two, isTrue);
                      }
                    }
                  }
                }
              }
            }
          }
          expect(filled, greaterThan(1000));
        });
      }
    }

    test('cabbages by the piece whose weight is known are weighed by it', () {
      final StockLine cabbage = stockLine(
        'p-5',
        'Karam',
        quantity: '625',
        pack: const LinePack(count: '25', unit: StockPack.sack, each: '25'),
        marks: const <StockMark>[StockMark.packFromPrice],
        units: const <UnitOption>[kg, UnitOption(StockUnit.piece, '2.5')],
      );
      expect(
        sentOf(
          cabbage,
          edited(cabbage, say(unit: StockUnit.piece, quantity: '25')),
        ),
        allOf(
          containsPair('quantity', '25'),
          containsPair('unit', 'piece'),
          containsPair('pack_each', '2.5'),
          containsPair('stock_quantity', '62.5'),
        ),
      );
    });
  });

  test('the corrections come back from the phone as they were kept', () {
    final StockLine line = greens();
    final StockEdits edits =
        edited(
          line,
          const LineEdit(quantity: Typed(null), each: Typed('100')),
          edited(
            onion,
            say(
              skip: true,
              amount: '5',
              unit: StockUnit.kg,
              answered: true,
              target: const StockTarget(
                id: 5,
                name: 'Sabzi',
                base: StockUnit.kg,
              ),
            ),
          ),
        ).withJumps(
          StockTally(<StockLine>[meat()], StockEdits.none).rows,
          const <String, PriceJump>{'1-1': PriceJump(before: '1', now: '2')},
        );
    final StockEdits back = StockEdits.fromJson(
      jsonDecode(jsonEncode(edits.toJson())),
    );
    expect(back.toJson(), edits.toJson());
    expect(back.of(line)!.quantity!.text, isNull);
    expect(StockRow(meat(), back).jump!.now, '2');
    expect(StockEdits.fromJson('spoilt').isEmpty, isTrue);
  });

  test(
    'the ingredient that is looked for: its whole name, then its beginning',
    () {
      final List<StockTarget> store = <StockTarget>[
        for (final (int i, String n) in const <String>[
          'Makaron uni', 'Un (oliy nav)', 'Unabi', 'Un', 'Qovun', //
        ].indexed)
          StockTarget(id: i, name: n, base: StockUnit.kg),
      ];
      Iterable<String> found(String text) =>
          matchingIngredients(store, text).map((StockTarget t) => t.name);
      expect(found('un'), <String>[
        'Un', 'Un (oliy nav)', 'Unabi', 'Makaron uni', 'Qovun', //
      ]);
      expect(found('qov'), <String>['Qovun']);
    },
  );
}
