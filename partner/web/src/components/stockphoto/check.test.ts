import { afterEach, describe, expect, it } from 'vitest';
import { createTranslator } from '@/i18n';
import type { ApplyLine, StockLine } from './api';
import { applyBody, chosenOption, matching, difference, editOf, isKept, isYellow, NO_EDITS, placeErrors, rowOf, tally, withEdit, withJumps, withTargets, type Edits, type LineEdit } from './check';
import { decimalText, over, times, typed } from './decimal';
import { stockDraft } from './draft';
import { mainWords, optionText, paperLine, paperOf, quantityText, reasonsOf, secondLine, subtitle } from './words';

const uz = { t: createTranslator('uz'), language: 'uz' as const };
// The groups of a number stand apart by a space that does not break
const plain = (text: string | null) => (text ?? '').replace(/\u00a0/g, ' ');
const KG = { unit: 'kg', label: 'kg', each: '1' } as const;

const line = (key: string, name: string, part: Partial<StockLine> = {}): StockLine => ({
  key,
  photo: 1,
  box: null,
  printed: name,
  printed_pack: null,
  ingredient: { id: Number(key.split('-')[1]), name },
  new: null,
  quantity: '10',
  unit: 'kg',
  unit_label: 'kg',
  units: [KG],
  amount: '100000.00',
  unit_price: null,
  last_price: null,
  marks: [],
  options: [],
  ask: null,
  pack: null,
  leave_out: null,
  ...part,
});

const meat = line('1-1', "Go'sht (mol, suyaksiz)", { printed: 'Говядина б/к', quantity: '15', amount: '1530000.00', last_price: '95000' });
const onion = line('1-4', 'Piyoz', { printed: 'Лук репчатый', quantity: '28', amount: '112000.00', last_price: '3900', marks: ['corrected'], options: [{ quantity: '28', amount: '112000.00' }, { quantity: '30', amount: '120000.00' }] });
const flour = line('1-7', 'Un (oliy nav)', { printed: 'Мука в/с', printed_pack: '1 мешок', quantity: '50', amount: '300000.00', marks: ['pack_from_price'], options: [{ quantity: '50', amount: '300000.00' }, { quantity: '25', amount: '300000.00' }], pack: { count: '1', unit: 'sack', label: 'qop', each: '50' } });
const paste = line('1-6', '', { printed: 'Томатная паста', printed_pack: '6 × 0,8 кг', ingredient: null, new: { name: 'Tomat pastasi', base_unit: 'kg', unit: 'kg' }, quantity: '4.8', amount: '144000.00', pack: { count: '6', unit: 'piece', label: 'dona', each: '0.8' } });
const greens = line('1-4', "Ko'kat", { quantity: null, amount: '15000.00', ask: 'quantity', units: [{ unit: 'bunch', label: "bog'lam", each: null }, KG], unit: 'bunch', unit_label: "bog'lam" });

const edited = (one: StockLine, part: Partial<LineEdit>, edits: Edits = NO_EDITS) => withEdit(edits, one, part);
const sentOf = (one: StockLine, edits: Edits = NO_EDITS) => applyBody({ paper: { number: null, date: null, supplier: null, total: null }, same_as: null }, tally([one], edits)).lines[0];

describe('decimal numbers', () => {
  it('are counted without losing anything', () => {
    expect(times('6', '0.8')).toBe('4.8');
    expect(times('0.1', '0.2')).toBe('0.02');
    expect(over('1530000.00', '15')).toBe('102000');
    expect(over('100', '0')).toBeNull();
  });

  it('are typed with a comma or a dot', () => {
    expect(['4,8', '4.8', '1 234,5', '007', ',5', '12.', '', 'abc'].map((raw) => typed(raw, 3))).toEqual(['4.8', '4.8', '1234.5', '7', '0.5', '12.', null, null]);
    expect(typed('0,1234', 3)).toBe('0.123');
  });

  it('take a separator before three digits of a sum for a thin group', () => {
    expect(['25.000', '1.530.000', '25,5', '25 000,00', '1.530.000,50'].map((raw) => typed(raw, 2))).toEqual(['25000', '1530000', '25.5', '25000.00', '1530000.50']);
  });

  it('of a sum end with two decimals: what is typed after them does not make it a thousand times larger', () => {
    expect(['120 000,505', '1 530 000.001', '1234,5678', '1.530.000,505'].map((raw) => typed(raw, 2))).toEqual(['120000.50', '1530000.00', '1234.56', '1530000.50']);
  });

  it('hold as many digits as the server takes: a billion so\'m is no hundred million', () => {
    expect([typed('1 530 000 000', 2), typed('999999999999,99', 2), typed('123456789', 3)]).toEqual(['1530000000', '999999999999.99', '123456789']);
  });

  it('are shown in the way of the language', () => {
    expect(plain(decimalText('1234567.5', 'uz'))).toBe('1 234 567,5');
    expect(plain(decimalText('4.8', 'en'))).toBe('4.8');
  });
});

describe('a line', () => {
  it('that is clear says how the paper has it, and a price that moved a little', () => {
    const row = rowOf(meat, NO_EDITS);
    expect([isYellow(row), row.open]).toEqual([false, []]);
    expect(secondLine(row, uz)).toBe('Говядина б/к');
    expect(reasonsOf(row, uz).map(plain)).toEqual(['Kilosi 102 000, avval 95 000']);
    expect(reasonsOf(rowOf({ ...meat, last_price: '100000' }, NO_EDITS), uz)).toEqual([]);
  });

  it('of a handwritten list says what one of it costs, as the paper says the same name', () => {
    expect(plain(secondLine(rowOf({ ...meat, printed: "Go'sht", quantity: '8', amount: '760000' }, NO_EDITS), uz))).toBe("95 000 so'mdan");
  });

  it('corrected by hand is yellow and offers both numbers', () => {
    const row = rowOf(onion, NO_EDITS);
    expect([isYellow(row), chosenOption(row)]).toEqual([true, 0]);
    expect([reasonsOf(row, uz), reasonsOf(row, uz, true)]).toEqual([["Qo'lda 28 ga tuzatilgan"], ["Qo'lda 30 dan 28 ga tuzatilgan"]]);
    expect([0, 1].map((index) => plain(optionText(row, index, uz)))).toEqual(['28 kg', '30 kg']);
    const other = rowOf(onion, edited(onion, { quantity: '30', amount: '120000.00' }));
    expect([chosenOption(other), other.amount]).toEqual([1, '120000.00']);
  });

  it('whose sack was worked out says so, and sends what one of them holds', () => {
    expect(reasonsOf(rowOf(flour, NO_EDITS), uz).map(plain)).toEqual(['Narxiga qarab 1 qop = 50 kg']);
    const other = edited(flour, { quantity: '25', amount: '300000.00' });
    expect(reasonsOf(rowOf(flour, other), uz).map(plain)).toEqual(['1 qop = 25 kg']);
    expect(sentOf(flour, other)).toEqual({ key: '1-7', ingredient_id: 7, quantity: '25', unit: 'kg', amount: '300000', pack_each: '25', pack_confirmed: true, stock_quantity: '25' });
  });

  it('of a sum that does not fit shows both sums', () => {
    const row = rowOf(line('1-2', 'Sabzi', { marks: ['sum'], amount: '110000.00', options: [{ quantity: '10', amount: '110000.00' }, { quantity: '10', amount: '100000.00' }] }), NO_EDITS);
    expect(reasonsOf(row, uz).map(plain)).toEqual(["Soni va narxidan 100 000 chiqadi, qog'ozda 110 000"]);
    expect(plain(optionText(row, 1, uz))).toBe("100 000 so'm");
  });

  it('of something new is not yellow by itself', () => {
    const row = rowOf(paste, NO_EDITS);
    expect([isYellow(row), row.target]).toEqual([false, { id: null, name: 'Tomat pastasi' }]);
    expect(reasonsOf(row, uz)).toEqual(["Yangi masalliq bo'lib qo'shiladi"]);
    expect(sentOf(paste)).toEqual({ key: '1-6', new: { name: 'Tomat pastasi', base_unit: 'kg', unit: 'kg' }, quantity: '4.8', unit: 'kg', amount: '144000', pack_each: '0.8', stock_quantity: '4.8' });
  });

  it('that somebody looked at in the sheet is not doubtful any more', () => {
    expect(isYellow(rowOf(onion, edited(onion, { answered: true })))).toBe(false);
  });

  it('of a photo that was read again does not take over the corrections of another one', () => {
    const edits = edited(onion, { quantity: '30' });
    expect(editOf(meat, { ...edits, lines: { '1-1': edits.lines['1-4'] as LineEdit } })).toBeUndefined();
  });
});

describe('what only the person can say', () => {
  it('greens: by the kilo there is one field, by the bunch what a bunch weighs too', () => {
    const start = rowOf(greens, NO_EDITS);
    expect([start.open, start.asksEach]).toEqual([['quantity', 'each'], { one: 'bunch', in: 'gram' }]);
    expect(rowOf(greens, edited(greens, { unit: 'kg' })).open).toEqual(['quantity']);

    const bunches = edited(greens, { quantity: '3', each: '100' });
    expect(rowOf(greens, bunches).open).toEqual([]);
    expect(sentOf(greens, bunches)).toEqual({ key: '1-4', ingredient_id: 4, quantity: '3', unit: 'bunch', amount: '15000', pack_each: '0.1', stock_quantity: '0.3' });
    expect(sentOf(greens, edited(greens, { unit: 'kg', quantity: '0.5' }))).toEqual({ key: '1-4', ingredient_id: 4, quantity: '0.5', unit: 'kg', amount: '15000', stock_quantity: '0.5' });
  });

  it('greens kept by the bunch that came by the kilo: still what one bunch weighs, in kilograms', () => {
    const kept = { ...greens, units: [{ unit: 'bunch', label: "bog'lam", each: '1' }, { unit: 'kg', label: 'kg', each: null }] } as StockLine;
    expect(rowOf(kept, NO_EDITS).open).toEqual(['quantity']);
    const kilos = edited(kept, { unit: 'kg', quantity: '0.5', each: '100' });
    expect(rowOf(kept, kilos).asksEach).toEqual({ one: 'bunch', in: 'gram' });
    expect(sentOf(kept, kilos)).toMatchObject({ quantity: '0.5', unit: 'kg', pack_each: '0.1' });
  });

  it('a new ingredient takes its unit from the choice', () => {
    const fresh: StockLine = { ...greens, ingredient: null, new: { name: "Ko'kat", base_unit: 'piece', unit: 'bunch' }, units: [{ unit: 'bunch', label: "bog'lam", each: '1' }, KG] };
    expect(sentOf(fresh, edited(fresh, { quantity: '3' }))?.new).toEqual({ name: "Ko'kat", base_unit: 'piece', unit: 'bunch' });
    expect(sentOf(fresh, edited(fresh, { quantity: '3', unit: 'kg' }))?.new).toEqual({ name: "Ko'kat", base_unit: 'kg', unit: 'kg' });
  });

  it('a sack: the count times the answer', () => {
    const sacks = line('1-2', 'Guruch', { ask: 'pack', quantity: null, pack: { count: '2', unit: 'sack', label: 'qop', each: null } });
    expect(rowOf(sacks, NO_EDITS).open).toEqual(['each']);
    expect(reasonsOf(rowOf(sacks, NO_EDITS), uz)).toEqual(['1 qop necha kilo?']);
    expect(sentOf(sacks, edited(sacks, { each: '25' }))).toMatchObject({ quantity: '50', unit: 'kg', pack_each: '25' });
    // The whole said in the sheet is as good, but says nothing of what one of two sacks holds
    expect(sentOf(sacks, edited(sacks, { quantity: '48' }))).toMatchObject({ quantity: '48' });
    expect(sentOf(sacks, edited(sacks, { quantity: '48' }))).not.toHaveProperty('pack_each');
    const one = { ...sacks, pack: { ...sacks.pack!, count: '1' } };
    expect(sentOf(one, edited(one, { quantity: '48' }))).toMatchObject({ quantity: '48', pack_each: '48' });
  });

  it('oil kept in litres that came by the kilo: how many litres one kilo is, and the same number goes back', () => {
    const oil = line('1-3', "O'simlik yog'i", { ask: 'pack', quantity: '18', unit: 'kg', units: [{ unit: 'kg', label: 'kg', each: null }, { unit: 'l', label: 'l', each: '1' }], pack: { count: '18', unit: 'kg', label: 'kg', each: null } });
    expect(reasonsOf(rowOf(oil, NO_EDITS), uz)).toEqual(['1 kilo necha litr?']);
    expect(sentOf(oil, edited(oil, { each: '1.09' }))).toMatchObject({ quantity: '18', unit: 'kg', pack_each: '1.09' });
  });

  it('is counted for the button', () => {
    const one = tally([meat, { ...greens, unit: 'kg', units: [KG] }], NO_EDITS);
    expect([mainWords(one, uz.t), subtitle(one, uz.t)]).toEqual(['Yana 1 ta joy qoldi', "Bitta joyini to'ldiring."]);
    expect([meat, onion].map((only) => subtitle(tally([only], NO_EDITS), uz.t))).toEqual(["Hamma qator aniq o'qildi.", "Sariq qatorlarni bir ko'rib qo'ying."]);
    expect(mainWords(tally([onion], NO_EDITS), uz.t)).toBe('Omborga kirim qilish');
    expect(mainWords(tally([onion], edited(onion, { skip: true })), uz.t)).toBe('Yakunlash');
  });
});

describe('the total beside that of the paper', () => {
  const said = (lines: StockLine[], paper: string | null, edits = NO_EDITS) => plain(paperLine(tally(lines, edits), paper, uz));

  it('is explained by the line that was corrected', () => {
    expect(tally([meat, onion], NO_EDITS).total).toBe('1642000');
    expect(said([meat, onion], '1650000')).toBe("Qog'ozda 1 650 000 so'm. Piyoz 2 kg kam kelgan.");
  });

  it('is the same, unknown, or differs for no reason that is seen', () => {
    expect(said([meat], '1530000.00')).toBe("Qog'ozdagi jami bilan bir xil.");
    expect(said([meat], null)).toBe('');
    expect(said([meat], '1500000')).toBe("Qog'ozda 1 500 000 so'm. Farqi 30 000 so'm.");
  });

  it('names what is left out or changed', () => {
    expect(said([meat, flour], '1830000', edited(flour, { skip: true }))).toBe("Qog'ozda 1 830 000 so'm. Un (oliy nav) kiritilmaydi.");
    expect(said([meat, flour], '1830000', edited(flour, { amount: '290000' }))).toBe("Qog'ozda 1 830 000 so'm. Un (oliy nav) summasi o'zgartirilgan.");
    expect(difference(tally([meat, flour], edited(flour, { quantity: '40' })), '1830000')).toEqual({ by: '0', because: [] });
  });
});

describe('what the server refuses', () => {
  const body = (edits: Edits, lines = [meat, onion]) => applyBody({ paper: { number: '418', date: '2026-12-30', supplier: null, total: null }, same_as: null }, tally(lines, edits));

  it('a price far from the usual one: sent as seen the next time, and not after it was changed', () => {
    const jumped = withJumps(NO_EDITS, tally([meat, onion], NO_EDITS).rows, [{ key: '1-1', current_price: '9500', new_price: '102000' }]);
    expect(isYellow(rowOf(meat, jumped))).toBe(true);
    expect(reasonsOf(rowOf(meat, jumped), uz).map(plain)).toEqual(["Kilosi 102 000, avval 9 500. To'g'rimi?"]);
    expect([body(NO_EDITS).seen_jumps, body(jumped).seen_jumps, body(edited(meat, { amount: '15300000' }, jumped)).seen_jumps]).toEqual([[], ['1-1'], []]);
  });

  it('says so without the numbers to somebody who does not see money', () => {
    const jumped = withJumps(NO_EDITS, tally([meat], NO_EDITS).rows, [{ key: '1-1' }]);
    expect(reasonsOf(rowOf({ ...meat, last_price: null }, jumped), uz)).toEqual(["Narxi odatdagidan juda farq qiladi. To'g'rimi?"]);
  });

  it('a jump that was marked from the start is seen with the list', () => {
    const marked = { ...meat, marks: ['price' as const] };
    expect(body(NO_EDITS, [marked]).seen_jumps).toEqual(['1-1']);
    expect(body(edited(marked, { answered: true }), [marked]).seen_jumps).toEqual(['1-1']);
    const other = edited(marked, { quantity: '1.5' });
    expect(body(other, [marked]).seen_jumps).toEqual([]);
    // And of the price it has now nothing is said that was true of another one
    expect(reasonsOf(rowOf(marked, other), uz)).not.toContainEqual(expect.stringContaining("To'g'rimi?"));
  });

  it('is put at its line', () => {
    expect(placeErrors({ 'lines.1.quantity': 'Miqdor', 'lines.0.new.name': 'Nom', lines: 'Umumiy' }, body(NO_EDITS))).toEqual({ byKey: { '1-4': { quantity: 'Miqdor' }, '1-1': { 'new.name': 'Nom' } }, rest: ['Umumiy'] });
  });

  it('a skipped line is not sent, and the paper goes along', () => {
    expect(body(edited(meat, { skip: true }))).toMatchObject({ paper: { number: '418', date: '2026-12-30', supplier: null }, lines: [{ key: '1-4' }] });
  });
});

describe('beside it', () => {
  afterEach(() => localStorage.clear());

  it('the corrections of each branch are kept apart', () => {
    const edits = edited(onion, { quantity: '30' });
    stockDraft(7, 3).keep(12, edits);
    expect(stockDraft(7, 3).read(12)).toEqual(edits);
    expect(stockDraft(7, 4).read(12)).toEqual(NO_EDITS);
    // Another person at the same computer
    expect(stockDraft(8, 3).id()).toBeNull();
    stockDraft(7, 3).forget();
    expect(stockDraft(7, 3).id()).toBeNull();
  });

  it('the paper of a receipt, as far as it is known', () => {
    expect(plain(paperOf({ document_number: '418', document_date: '2026-12-30', supplier: 'Namuna Savdo' }, uz))).toMatch(/^№ 418, 30-dek( 2026)?, Namuna Savdo$/);
    expect(paperOf({ document_number: null, document_date: null, supplier: null }, uz)).toBe('');
  });
});

describe('a receipt that is written', () => {
  const weighed = edited(greens, { quantity: '3', each: '100' });
  const { rows } = tally([meat, paste, greens], weighed);
  const kept = [
    { ingredient_id: 1, name: "Go'sht (mol, suyaksiz)", quantity: '15.000000', amount: '1530000.00' },
    { ingredient_id: 77, name: 'Tomat pastasi', quantity: '4.800000', amount: '144000.00' },
    { ingredient_id: 4, name: "Ko'kat", quantity: '0.300000', amount: '15000.00' },
  ];
  it('is ours also when the bunches were weighed another time', () => {
    const known: StockLine = { ...greens, quantity: '3', ask: null, units: [{ unit: 'bunch', label: "bog'lam", each: '0.1' }, KG], pack: { count: '3', unit: 'bunch', label: "bog'lam", each: '0.1' } };
    expect(isKept(tally([known], NO_EDITS).rows, [{ ingredient_id: 4, name: "Ko'kat", quantity: '0.300000', amount: '15000.00' }])).toBe(true);
  });

  const but = (index: number, part: object) => kept.map((one, at) => (at === index ? { ...one, ...part } : one));

  it('is ours when it has the same goods for the same money', () => {
    expect(isKept(rows, kept)).toBe(true);
    // Without a permission to see money
    expect(isKept(rows, kept.map(({ ingredient_id, name, quantity }) => ({ ingredient_id, name, quantity })))).toBe(true);
  });

  it('is somebody else\'s with another quantity, sum, ingredient or number of lines', () => {
    expect(isKept(rows, but(0, { quantity: '14.000000' }))).toBe(false);
    expect(isKept(rows, but(2, { amount: '16000.00' }))).toBe(false);
    expect(isKept(rows, but(1, { name: 'Ketchup' }))).toBe(false);
    expect(isKept(rows, kept.slice(1))).toBe(false);
  });
});

describe('whatever the server marks, asks and offers together', () => {
  const MARKS = ['corrected', 'pack_from_price', 'pack_differs', 'sum', 'price', 'first_price', 'repeated', 'unsure'] as const;
  const two = [{ quantity: '50', amount: '300000.00' }, { quantity: '25', amount: '300000.00' }];
  const sack = { count: '1', unit: 'sack', label: 'qop', each: null } as const;

  it('every place that is open has its field in the row, and every yellow row says why', () => {
    for (const ask of [null, 'quantity', 'pack'] as const)
      for (const quantity of ['10', '0', null])
        for (const pack of [null, sack, { ...sack, unit: 'bunch', label: "bog'lam" } as const])
          for (const unit of ['kg', 'bunch'] as const)
            for (const options of [[], two, [{ quantity: null, amount: '1000.00' }, two[0]!]])
              for (const marks of [[], ...MARKS.map((mark) => [mark]), [...MARKS]]) {
                const one = line('photo7/3-a', 'Un', { ask, quantity, pack, unit, units: [{ unit: 'bunch', label: "bog'lam", each: null }, KG], options, marks });
                const row = rowOf(one, NO_EDITS);
                const about = JSON.stringify({ ask, quantity, pack: pack?.unit, unit, options: options.length, marks });
                if (row.open.includes('quantity')) expect(row.asksQuantity, about).toBe(true);
                if (row.open.includes('each')) expect(row.asksEach, about).not.toBeNull();
                if (row.open.length === 0) expect(Number(row.quantity), about).toBeGreaterThan(0);
                if (isYellow(row)) expect(reasonsOf(row, uz), about).not.toHaveLength(0);
              }
  });

  it('two readings of what a sack weighs answer the question with one press', () => {
    const one = line('1-7', 'Un (oliy nav)', { ask: 'pack', quantity: null, amount: '300000.00', pack: sack, options: two, marks: ['unsure'] });
    expect(rowOf(one, NO_EDITS).open).toEqual(['each']);
    const chosen = edited(one, { quantity: '25', amount: '300000.00', unit: 'kg' });
    expect(rowOf(one, chosen)).toMatchObject({ open: [], asksQuantity: false, quantity: '25', each: '25' });
    expect(chosenOption(rowOf(one, chosen))).toBe(1);
    expect(sentOf(one, chosen)).toMatchObject({ quantity: '25', pack_each: '25' });
  });

  it('a mark this panel does not know is still a reason to look', () => {
    const row = rowOf(line('1-1', 'Un', { marks: ['something_new' as 'unsure'] }), NO_EDITS);
    expect(reasonsOf(row, uz)).toEqual([uz.t('sph_mark_unsure')]);
  });
});

describe('what the paper has as no goods received', () => {
  const back = line('a', 'Piyoz', { quantity: null, amount: null, leave_out: 'return' });
  const none = line('b', 'Tuz', { quantity: '0', amount: '0.00', leave_out: 'nothing' });
  const gift = line('c', 'Sabzi', { quantity: '2', amount: '0.00', leave_out: 'free' });

  it('is left out until somebody takes it in', () => {
    expect(tally([meat, back, none, gift], NO_EDITS)).toMatchObject({ rows: [{ line: meat }], skipped: [{ line: back }, { line: none }, { line: gift }], open: 0 });
    for (const one of [back, none]) {
      const { rows } = tally([one], edited(one, { skip: false }));
      expect(rows[0]).toMatchObject({ open: ['quantity'], asksQuantity: true });
      expect(isYellow(rows[0]!)).toBe(true);
    }
    expect(reasonsOf(tally([back], edited(back, { skip: false })).rows[0]!, uz)).toContain("Qog'ozda qaytarilgan deb yozilgan");
  });

  it('stands at its own place when it is taken in, and what is asked of the others still comes first', () => {
    const asks = { ...back, ask: 'quantity' as const };
    expect(tally([meat, asks, greens], edited(asks, { skip: false })).rows.map((row) => row.line.key)).toEqual([greens.key, meat.key, asks.key]);
  });

  it('a gift that is taken in is said to be one, unless a sum is typed', () => {
    const taken = edited(gift, { skip: false });
    expect(reasonsOf(tally([gift], taken).rows[0]!, uz)).toEqual(['Tekin kelgan deb kiritiladi']);
    expect(sentOf(gift, taken)).toMatchObject({ quantity: '2', amount: null, free: true });
    expect(sentOf(gift, edited(gift, { amount: '9000' }, taken))).not.toHaveProperty('free');
    expect(sentOf(meat)).not.toHaveProperty('free');
  });
});

describe('how much a sack holds', () => {
  it('worked out from the price is remembered only when the person says it', () => {
    expect(sentOf(flour)).not.toHaveProperty('pack_confirmed');
    expect(sentOf(flour, edited(flour, { quantity: '50' }))).toMatchObject({ pack_each: '50', pack_confirmed: true });
    // Something else was corrected in the sheet: of the weight nothing was said
    expect(sentOf(flour, edited(flour, { amount: '310000', answered: true }))).not.toHaveProperty('pack_confirmed');
    expect(sentOf(flour, edited(flour, { quantity: '25' }))).toMatchObject({ pack_each: '25', pack_confirmed: true });
  });

  it('of several sacks it is said by one of the offered sizes only', () => {
    const two = line('1-7', 'Un', { quantity: '100', marks: ['pack_from_price'], options: [{ quantity: '100', amount: '600000.00' }, { quantity: '50', amount: '600000.00' }], pack: { count: '2', unit: 'sack', label: 'qop', each: '50' } });
    expect(sentOf(two, edited(two, { quantity: '50' }))).toMatchObject({ pack_each: '25', pack_confirmed: true });
    expect(sentOf(two, edited(two, { quantity: '100' }))).toMatchObject({ pack_each: '50', pack_confirmed: true });
    // One of them came half empty
    const typed = sentOf(two, edited(two, { quantity: '80' }));
    expect(typed).not.toHaveProperty('pack_each');
    expect(typed).not.toHaveProperty('pack_confirmed');
  });

  it('that differs from the last time says both sizes, and either is one press', () => {
    const two = line('1-7', 'Un', { quantity: '50', marks: ['pack_differs'], options: [{ quantity: '50', amount: '600000.00' }, { quantity: '100', amount: '600000.00' }], pack: { count: '2', unit: 'sack', label: 'qop', each: '25' } });
    expect(reasonsOf(rowOf(two, NO_EDITS), uz).map(plain)).toEqual(['Avval 1 qop 25 kg edi, narxiga qarab 50 kg']);
    expect(sentOf(two, edited(two, { quantity: '100' }))).toMatchObject({ quantity: '100', pack_each: '50' });
  });
});

describe('what the row shows is what goes into the stock', () => {
  // LineNumbers::inBase of the server: rounded half up to six decimals
  const units = (text: string) => {
    const [whole = '0', rest = ''] = text.split('.');
    return BigInt(whole + rest.padEnd(6, '0'));
  };
  const received = (sent: ApplyLine, base: string): number => {
    const own = sent.unit === 'bunch' ? 'piece' : sent.unit;
    if (sent.new) expect(sent.new.base_unit).toBe(own);
    const [quantity, each] = [units(sent.quantity), units(sent.pack_each ?? '0')];
    if (sent.new || own === base) return Number(quantity) / 1e6;
    expect(each).toBeGreaterThan(0n);
    return Number(base === 'piece' ? (2n * quantity * 1_000_000n + each) / (2n * each) : (2n * quantity * each + 1_000_000n) / 2_000_000n) / 1e6;
  };
  const shown = (row: ReturnType<typeof rowOf>): number => {
    const number = (text: string) => Number(plain(text).replace(/[^\d,]/g, '').replace(',', '.'));
    const own = reasonsOf(row, uz).find((reason) => reason.startsWith('Omborga '));
    return number(own ?? quantityText(row, uz));
  };

  const ASKS = [null, 'quantity', 'pack'] as const;
  const PACKS: Array<StockLine['pack']> = [null, ...(['sack', 'piece', 'bunch'] as const).flatMap((unit) => ['1', '25'].flatMap((count) => [null, '2', '25'].map((each) => ({ count, unit, label: unit, each }))))];
  const EDITS: Array<Partial<LineEdit>> = [
    {},
    { quantity: '12.5' },
    { quantity: null },
    { quantity: '0' },
    { each: '250' },
    { quantity: null, each: '250' },
    { quantity: '7', each: '250' },
    { quantity: null, skip: false, answered: true },
    { target: { id: 99, name: 'Karam', base: 'piece' } },
    { target: { id: 98, name: 'Karam', base: 'kg' }, each: '400' },
    { target: { id: null, name: 'Yangi' } },
  ];

  // One test for each unit pair: all of them in one take longer than a test may on a busy machine
  const BASES = (['kg', 'l', 'piece', 'new'] as const).flatMap((base) => (['kg', 'piece', 'bunch'] as const).map((unit) => ({ base, unit })));

  it.each(BASES)('kept in $base, on the paper in $unit: for every ask, mark, pack and correction, and no place is open that is not on the screen', ({ base, unit }) => {
    let filled = 0;
    for (const weight of [null, '2.5'])
      for (const ask of ASKS)
        for (const marks of [[], ['pack_from_price'], ['pack_differs'], ['price', 'unsure']] as Array<StockLine['marks']>)
          for (const pack of PACKS)
            for (const quantity of [null, '25', '50'])
              for (const edit of EDITS)
                for (const chosen of [undefined, 'kg', 'piece', 'bunch'] as const) {
                  const own = base === 'new' ? null : base;
                  const each = (one: string) => (own === null || own === (one === 'bunch' ? 'piece' : one) ? '1' : weight);
                  const offered = [...new Set([unit, ...(own && own !== 'piece' ? [own, 'bunch' as const] : ['bunch' as const, 'kg' as const])])];
                  const one = line('p-5', 'Karam', {
                    ask, marks, pack, quantity, unit,
                    ...(own === null && { ingredient: null, new: { name: 'Karam', base_unit: unit === 'bunch' ? 'piece' : unit, unit } }),
                    units: offered.map((choice) => ({ unit: choice, label: choice, each: each(choice) })),
                  });
                  const edits = edited(one, { ...edit, ...(chosen && { unit: chosen }) });
                  const { rows, open } = tally([one], edits);
                  const row = rows[0]!;
                  const about = () => JSON.stringify({ base, unit, weight, ask, marks, pack, quantity, edit, chosen, row: { ...row, line: null } });
                  if (row.open.includes('quantity') && !row.asksQuantity) throw new Error(`no field for the quantity: ${about()}`);
                  if (row.open.includes('each') && !row.asksEach) throw new Error(`no field for the weight: ${about()}`);
                  if (open > 0) continue;
                  filled++;
                  const sent = sentOf(one, edits)!;
                  if (!/^\d{1,9}(\.\d{1,6})?$/.test(String(sent.stock_quantity)) || sent.stock_quantity !== row.stock) throw new Error(`not a number the server takes: ${about()}`);
                  const [saw, got] = [shown(row), received(sent, row.target.id === null ? 'new' : row.target.base)];
                  if (Math.abs(saw - got) > 0.0006 || Math.abs(Number(sent.stock_quantity) - got) > 0.000002) throw new Error(`shown ${saw}, said ${sent.stock_quantity}, received ${got}: ${about()}`);
                }
    expect(filled).toBeGreaterThan(1_000);
  });

  it('cabbages by the piece whose weight is known are weighed by it, whatever a sack of them holds', () => {
    const cabbage = line('p-5', 'Karam', { quantity: '625', pack: { count: '25', unit: 'sack', label: 'qop', each: '25' }, marks: ['pack_from_price'], units: [KG, { unit: 'piece', label: 'dona', each: '2.5' }] });
    const pieces = edited(cabbage, { unit: 'piece', quantity: '25' });
    expect(sentOf(cabbage, pieces)).toMatchObject({ quantity: '25', unit: 'piece', pack_each: '2.5', stock_quantity: '62.5' });
    expect(reasonsOf(rowOf(cabbage, pieces), uz).map(plain)).toContain('Omborga 62,5 kg kiradi');
  });
});

describe('the ingredient that is looked for', () => {
  const store = ['Makaron uni', 'Un (oliy nav)', 'Unabi', 'Un', 'Qovun'].map((name, id) => ({ id, name, base_unit: 'kg' as const }));

  it('is found first by its whole name, then by its beginning', () => {
    expect(matching(store, 'un').map((one) => one.name)).toEqual(['Un', 'Un (oliy nav)', 'Unabi', 'Makaron uni', 'Qovun']);
    expect(matching(store, 'qov').map((one) => one.name)).toEqual(['Qovun']);
  });

  it('is the one a typed name has in the store by now', () => {
    const after = (name: string) => editOf(meat, withTargets(withEdit(NO_EDITS, meat, { target: { id: null, name } }), [{ id: 90, name: "Ko‘k PIYOZ", base_unit: 'kg' }]))?.target;
    expect(after("ko'k piyoz")).toEqual({ id: 90, name: "Ko‘k PIYOZ", base: 'kg' });
    expect(after("ko'k")).toEqual({ id: null, name: "ko'k" });
  });
});
