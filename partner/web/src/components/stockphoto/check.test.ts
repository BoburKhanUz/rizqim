import { afterEach, describe, expect, it } from 'vitest';
import { createTranslator } from '@/i18n';
import type { StockLine } from './api';
import { applyBody, chosenOption, difference, editOf, isKept, isYellow, NO_EDITS, placeErrors, rowOf, tally, withEdit, withJumps, type Edits, type LineEdit } from './check';
import { decimalText, over, times, typed } from './decimal';
import { stockDraft } from './draft';
import { mainWords, optionText, paperLine, paperOf, reasonsOf, secondLine, subtitle } from './words';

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
    expect(['25.000', '1.530.000', '25,5', '25 000,00'].map((raw) => typed(raw, 2))).toEqual(['25000', '1530000', '25.5', '25000.00']);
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
    expect(sentOf(flour, other)).toEqual({ key: '1-7', ingredient_id: 7, quantity: '25', unit: 'kg', amount: '300000', pack_each: '25', pack_confirmed: true });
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
    expect(sentOf(paste)).toEqual({ key: '1-6', new: { name: 'Tomat pastasi', base_unit: 'kg', unit: 'kg' }, quantity: '4.8', unit: 'kg', amount: '144000', pack_each: '0.8' });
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
    expect(sentOf(greens, bunches)).toEqual({ key: '1-4', ingredient_id: 4, quantity: '3', unit: 'bunch', amount: '15000', pack_each: '0.1' });
    expect(sentOf(greens, edited(greens, { unit: 'kg', quantity: '0.5' }))).toEqual({ key: '1-4', ingredient_id: 4, quantity: '0.5', unit: 'kg', amount: '15000' });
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
    // The whole said in the sheet is as good
    expect(sentOf(sacks, edited(sacks, { quantity: '48' }))).toMatchObject({ quantity: '48', pack_each: '24' });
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
    expect(body(edited(marked, { quantity: '1.5' }), [marked]).seen_jumps).toEqual([]);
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
    stockDraft(3).keep(12, edits);
    expect(stockDraft(3).read(12)).toEqual(edits);
    expect(stockDraft(4).read(12)).toEqual(NO_EDITS);
    stockDraft(3).forget();
    expect(stockDraft(3).id()).toBeNull();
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

  it('that differs from the last time says both sizes, and either is one press', () => {
    const two = line('1-7', 'Un', { quantity: '50', marks: ['pack_differs'], options: [{ quantity: '50', amount: '600000.00' }, { quantity: '100', amount: '600000.00' }], pack: { count: '2', unit: 'sack', label: 'qop', each: '25' } });
    expect(reasonsOf(rowOf(two, NO_EDITS), uz).map(plain)).toEqual(['Avval 1 qop 25 kg edi, narxiga qarab 50 kg']);
    expect(sentOf(two, edited(two, { quantity: '100' }))).toMatchObject({ quantity: '100', pack_each: '50' });
  });
});
