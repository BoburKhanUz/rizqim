import type { StockIngredient } from '@rizqim/staff';
import type { ApplyBody, ApplyLine, Base, Mark, PackUnit, PriceJump, RowUnit, SameAs, StockImport, StockLine, UnitChoice } from './api';
import { isMore, over, parse, same, show, times } from './decimal';

// What the person makes of the lines that were read: their corrections, what is still open, the total and what is sent in the end.
// No screen in here.

// An ingredient of the store, or a new one by its name
export type Target = { id: number; name: string; base: Base } | { id: null; name: string };

export interface LineEdit {
  // The line as it was read. A photo that was read again gives its keys to other lines: a correction is not theirs
  of: string;
  skip?: boolean;
  target?: Target;
  unit?: RowUnit;
  quantity?: string | null;
  amount?: string | null;
  // The answer to "1 qop necha kilo?", "1 bog'lam necha gramm?", as it was typed
  each?: string | null;
  // Saved in the sheet: the person has looked at it, whatever was doubtful is answered
  answered?: boolean;
}

export interface Edits {
  lines: Record<string, LineEdit>;
  // The lines the server found to have a price far from the known one, as they were then
  jumps: Record<string, PriceJump & { as: string }>;
}

export const NO_EDITS: Edits = { lines: {}, jumps: {} };

const asRead = (line: StockLine) => `${line.printed}|${line.printed_pack ?? ''}`;

export const editOf = (line: StockLine, edits: Edits): LineEdit | undefined => {
  const edit = edits.lines[line.key];
  return edit?.of === asRead(line) ? edit : undefined;
};

export const withEdit = (edits: Edits, line: StockLine, change: Partial<LineEdit>): Edits => ({
  ...edits,
  lines: { ...edits.lines, [line.key]: { ...editOf(line, edits), ...change, of: asRead(line) } },
});

export const targetOf = ({ id, name, base_unit }: StockIngredient): Target => ({ id, name, base: base_unit });

// The chosen ingredients as the store room has them now: one may be kept in another unit, and a new one may be there
export const withTargets = (edits: Edits, all: readonly StockIngredient[]): Edits => ({
  ...edits,
  lines: Object.fromEntries(
    Object.entries(edits.lines).map(([key, edit]) => {
      const chosen = edit.target;
      const now = chosen && all.find((one) => (chosen.id === null ? plain(one.name) === plain(chosen.name) : one.id === chosen.id));
      return [key, now ? { ...edit, target: targetOf(now) } : edit];
    }),
  ),
});

// --- What a line is counted in -----------------------------------------------------------------------------------------

export const baseOf = (unit: RowUnit): Base => (unit === 'bunch' ? 'piece' : unit);

// The ingredient the server found, or the new one, and the unit it is kept in
export function readTarget(line: StockLine): Target {
  if (!line.ingredient) return { id: null, name: line.new?.name ?? line.printed };
  const own = line.units.find((choice) => same(choice.each, '1'))?.unit ?? line.unit;
  return { ...line.ingredient, base: baseOf(own) };
}

const NEW_UNITS: readonly RowUnit[] = ['kg', 'l', 'piece'];

// The units a quantity of this ingredient may be in: those of the line, and the ingredient's own
export function unitsOf(line: StockLine, target: Target): UnitChoice[] {
  const read = readTarget(line);
  const of = (unit: RowUnit): UnitChoice => {
    const given = line.units.find((choice) => choice.unit === unit);
    const label = given?.label ?? unit;
    if (target.id === null || baseOf(unit) === target.base) return { unit, label, each: target.id === read.id && given?.each ? given.each : '1' };
    return { unit, label, each: target.id === read.id ? (given?.each ?? null) : null };
  };
  const units = line.units.map((choice) => choice.unit);
  const own = target.id === null ? NEW_UNITS : [target.base];
  const listed = units.length > 0 ? units : [line.unit];
  // Pieces and bunches are one family: whichever of the two the line has is enough
  return [...listed, ...own.filter((unit) => !listed.some((other) => baseOf(other) === unit))].map(of);
}

// --- A line as it stands -----------------------------------------------------------------------------------------------

// What one of something holds, asked of the person: "1 qop necha kilo?" is { one: 'sack', in: 'kg' }
export interface EachAsk {
  one: PackUnit;
  in: 'gram' | Base;
}

export interface Row {
  line: StockLine;
  target: Target;
  unit: UnitChoice;
  units: UnitChoice[];
  quantity: string | null;
  // The same in the unit the ingredient is kept in: what goes into the stock; null while something is open
  stock: string | null;
  amount: string | null;
  // The questions that stand in the row, and what is typed there
  asksQuantity: boolean;
  asksEach: EachAsk | null;
  quantityTyped: string | null;
  eachTyped: string | null;
  // How much one sack or box holds; of a unit that is not the ingredient's own, what one of it weighs. Where it is known or said
  each: string | null;
  // The person said a whole of several sacks: of what one of them holds that says nothing
  whole: boolean;
  open: Array<'quantity' | 'each'>;
  marks: Mark[];
  // Saved in the sheet
  answered: boolean;
  jump: PriceJump | null;
  // The paper has it as no goods received (went back, never came, cost nothing); the person takes it in all the same
  out: StockLine['leave_out'];
  // It came for nothing: no sum is written, and that is meant so
  free: boolean;
  // How much a sack holds was worked out from the price, and the person chose it or typed a number themselves
  confirmed: boolean;
}

// The chosen unit is not the ingredient's own: what one piece or bunch weighs is asked, in grams, whichever of the two is kept.
// Between kilograms and litres: how many of the ingredient's own unit one is.
const weightOf = (one: PackUnit, unit: RowUnit, target: Target): EachAsk =>
  target.id !== null && target.base !== 'piece' && (unit === 'kg' || unit === 'l') ? { one: unit, in: target.base } : ({ one, in: unit === 'l' || (target.id !== null && target.base === 'l') ? 'l' : 'gram' });

// The answer in kilograms, or in the unit it was asked in
const eachFrom = (typed: string | null, ask: EachAsk): string | null => (!isMore(typed) ? null : ask.in === 'gram' ? over(typed, '1000') : show(parse(typed) as bigint));

// How much that is in the ingredient's own unit, as the server counts it
const inOwn = (target: Target, unit: RowUnit, quantity: string | null, each: string | null): string | null => {
  if (target.id === null || baseOf(unit) === target.base) return quantity;
  return target.base === 'piece' ? over(quantity, each) : times(quantity, each);
};

export function rowOf(line: StockLine, edits: Edits): Row {
  const edit = editOf(line, edits);
  const target = edit?.target ?? readTarget(line);
  const units = unitsOf(line, target);
  const unit = (units.find((choice) => choice.unit === (edit?.unit ?? line.unit)) ?? units[0]) as UnitChoice;
  const typed = edit?.each ?? null;
  // An emptied field and a nought are no answer
  const said = isMore(edit?.quantity);
  const own = target.id === null || baseOf(unit.unit) === target.base;
  const asRead = baseOf(unit.unit) === baseOf(line.unit);
  // What the paper itself says of it: how many sacks there are is how many pieces only where the pieces are counted
  const read = line.pack?.unit === unit.unit && (line.quantity === null || !asRead) ? line.pack.count : line.quantity;
  // What the server has under `pack` are sacks and boxes only of a line that is counted in the ingredient's own unit, and what one
  // of them holds is in that unit
  const pack = own && asRead && same(line.units.find((choice) => choice.unit === line.unit)?.each ?? '1', '1') ? line.pack : null;
  const packed = pack !== null && line.ask === 'pack' && isMore(pack.count);
  const asksQuantity = !packed && (line.ask === 'quantity' || !isMore(read));

  let quantity = said ? (edit?.quantity ?? null) : asksQuantity && edit?.quantity !== undefined ? null : read;
  let asksEach: EachAsk | null = null;
  let each: string | null = null;
  let whole = false;
  if (!own) {
    // Greens kept in kilos that came by the bunch: what one weighs is known, or asked. A sack has no part in it
    each = unit.each;
    if (each === null) {
      asksEach = weightOf(units.some((choice) => choice.unit === 'bunch') ? 'bunch' : 'piece', unit.unit, target);
      each = eachFrom(typed, asksEach);
    }
  } else if (packed && !said) {
    asksEach = pack.unit === 'bunch' ? { one: 'bunch', in: 'gram' } : { one: pack.unit, in: baseOf(unit.unit) };
    each = eachFrom(typed, asksEach);
    quantity = each === null ? null : times(pack.count, each);
  } else if (pack) {
    // What was worked out may have been corrected: then one of them holds what is left for it
    const guessed = line.ask === 'pack' || line.marks.includes('pack_from_price') || line.marks.includes('pack_differs');
    if (guessed) each = over(quantity, pack.count);
    else if (pack.each !== null && same(times(pack.count, pack.each), quantity)) each = pack.each;
    whole = guessed && said && !same(pack.count, '1') && !line.options.some((option) => same(option.quantity, quantity));
  }
  const amount = edit?.amount !== undefined ? edit.amount : line.amount;
  const answered = edit?.answered === true;
  const row: Row = {
    line,
    target,
    unit,
    units,
    quantity,
    stock: null,
    amount,
    asksQuantity,
    asksEach,
    quantityTyped: edit?.quantity !== undefined ? edit.quantity : read,
    eachTyped: typed,
    each,
    whole,
    open: [],
    marks: [],
    answered,
    jump: null,
    out: answered ? null : line.leave_out,
    free: line.leave_out === 'free' && !isMore(amount),
    confirmed: line.marks.includes('pack_from_price') && pack !== null && said && !whole,
  };
  if (asksQuantity && !isMore(quantity)) row.open.push('quantity');
  // Also when what it makes is nothing at all
  if (asksEach && (each === null || (packed && !isMore(quantity)))) row.open.push('each');
  if (row.open.length === 0) row.stock = inOwn(target, unit.unit, quantity, each);
  if (!answered) row.marks = line.marks.filter((mark) => mark !== 'price' || edit === undefined || stateOf(row) === stateOf(rowOf(line, NO_EDITS)));
  const jump = edits.jumps[line.key];
  if (jump && jump.as === stateOf(row)) row.jump = jump;
  return row;
}

// What a price belongs to: with any of it changed it is another price
export const stateOf = ({ target, unit, quantity, amount, each }: Row): string =>
  [target.id ?? target.name, unit.unit, parse(quantity) ?? '', parse(amount) ?? '', parse(each) ?? ''].join('|');

export const isYellow = (row: Row): boolean => row.marks.length > 0 || row.out !== null || row.jump !== null || row.asksQuantity || row.asksEach !== null;

// Which of the two likely ones stands in the row; -1: neither
export const chosenOption = ({ line, unit, quantity, amount }: Row): number => (unit.unit === line.unit ? line.options.findIndex((option) => same(option.quantity, quantity) && same(option.amount, amount)) : -1);

// --- Prices ------------------------------------------------------------------------------------------------------------

// Of one as the row counts it: "95 000 so'mdan"
export const priceOf = ({ amount, quantity }: Row): string | null => (isMore(amount) ? over(amount, quantity) : null);

const MOVED = 0.05;

// What one costs now and before, where it moved. A refusal says it of the ingredient's own unit
export function movedPrice(row: Row): { now: string; before: string } | null {
  const { jump, line, target, unit } = row;
  if (jump) return jump.new_price && jump.current_price ? { now: jump.new_price, before: jump.current_price } : null;
  if (!isMore(line.last_price) || readTarget(line).id !== target.id || unit.unit !== line.unit) return null;
  const now = priceOf(row);
  if (now === null) return null;
  return Math.abs(Number(now) / Number(line.last_price) - 1) >= MOVED ? { now, before: line.last_price } : null;
}

// --- All of them -------------------------------------------------------------------------------------------------------

export interface Tally {
  rows: Row[];
  skipped: Row[];
  // How many places wait to be filled
  open: number;
  yellow: boolean;
  total: string;
}

// What is asked stands first, as long as the list is open: nothing moves under the finger that answers it. Goods the paper has as
// not received are asked about only once they are taken in, and come in at their own place
export function tally(lines: readonly StockLine[], edits: Edits): Tally {
  const result: Tally = { rows: [], skipped: [], open: 0, yellow: false, total: '0' };
  let total = 0n;
  const first = (line: StockLine) => line.ask !== null && line.leave_out === null;
  for (const line of [...lines.filter(first), ...lines.filter((one) => !first(one))]) {
    const row = rowOf(line, edits);
    if (editOf(line, edits)?.skip ?? line.leave_out !== null) {
      result.skipped.push(row);
      continue;
    }
    result.rows.push(row);
    result.open += row.open.length;
    result.yellow ||= row.marks.length > 0 || row.out !== null || row.jump !== null;
    total += parse(row.amount) ?? 0n;
  }
  return { ...result, total: show(total) };
}

export type Difference = { row: Row; why: 'less' | 'more'; quantity: string } | { row: Row; why: 'skipped' | 'amount' };

// Why the total is not the paper's: the lines that differ from what is printed. `by`: how much, without a sign; `because` is empty
// when those lines do not explain all of it.
export function difference({ rows, skipped, total }: Tally, paper: string | null): { by: string; because: Difference[] } | null {
  const printed = parse(paper);
  if (printed === null) return null;
  const by = (parse(total) as bigint) - printed;
  const because: Difference[] = [];
  let explained = 0n;
  for (const row of [...rows, ...skipped]) {
    const { line } = row;
    // The number that was printed before a hand corrected it stands second
    const before = line.marks.includes('corrected') ? line.options[1] : undefined;
    const was = parse(before ? before.amount : line.amount) ?? 0n;
    const left = skipped.includes(row);
    const off = (left ? 0n : (parse(row.amount) ?? 0n)) - was;
    if (off === 0n) continue;
    explained += off;
    const [from, now] = [parse(before?.quantity ?? line.quantity), parse(row.quantity)];
    if (left) because.push({ row, why: 'skipped' });
    else if (from !== null && now !== null && from !== now && row.unit.unit === line.unit) because.push({ row, why: now < from ? 'less' : 'more', quantity: show(now < from ? from - now : now - from) });
    else because.push({ row, why: 'amount' });
  }
  return { by: show(by < 0n ? -by : by), because: explained === by ? because : [] };
}

// --- What is sent, and what comes back about it --------------------------------------------------------------------------

const lineOf = (row: Row): ApplyLine => {
  const { target, unit, quantity, stock, amount, each, line, free, confirmed } = row;
  return {
    key: line.key,
    ...(target.id === null ? { new: { name: target.name.trim(), base_unit: baseOf(unit.unit), unit: unit.unit } } : { ingredient_id: target.id }),
    quantity: show(parse(quantity) ?? 0n),
    unit: unit.unit,
    amount: isMore(amount) ? show(parse(amount) as bigint) : null,
    ...(each !== null && !row.whole && { pack_each: each, ...(confirmed && { pack_confirmed: true }) }),
    // What the person saw would go into the stock: the server refuses the line when it comes to something else
    stock_quantity: stock,
    ...(free && { free }),
  };
};

// `told`: the receipt of this very paper that a refusal named; else the one the list says
export function applyBody(current: Pick<StockImport, 'paper' | 'same_as'>, { rows }: Tally, told: SameAs | null = null): ApplyBody {
  const { number, date, supplier } = current.paper;
  const same = told ?? current.same_as;
  return {
    paper: { number, date, supplier },
    lines: rows.map(lineOf),
    seen_jumps: rows.filter((row) => row.jump !== null || (row.line.marks.includes('price') && stateOf(row) === stateOf(rowOf(row.line, NO_EDITS)))).map((row) => row.line.key),
    ...(same && { seen_same_as: same.uuid }),
  };
}

// A line of a receipt that is written: in the ingredient's own unit
export interface KeptLine {
  ingredient_id: number;
  name: string | null;
  quantity: string;
  // Only to somebody who sees money
  amount?: string | null;
}

// Whether a written receipt is these very lines: as much of every ingredient for as much money, and nothing besides
export function isKept(rows: readonly Row[], kept: readonly KeptLine[]): boolean {
  const byName = new Map(kept.map((line) => [plain(line.name ?? ''), line.ingredient_id]));
  const left = new Map<number, { quantity: bigint; amount: bigint }>();
  const add = (id: number, quantity: string | null, amount: string | null | undefined, sign: bigint) => {
    const old = left.get(id) ?? { quantity: 0n, amount: 0n };
    left.set(id, { quantity: old.quantity + sign * (parse(quantity) ?? 0n), amount: old.amount + sign * (parse(amount) ?? 0n) });
  };
  const money = kept.some((line) => line.amount !== undefined);
  for (const line of kept) add(line.ingredient_id, line.quantity, line.amount, 1n);
  for (const row of rows) add(row.target.id ?? byName.get(plain(row.target.name)) ?? 0, row.stock, money ? row.amount : null, -1n);
  return rows.length === kept.length && [...left.values()].every(({ quantity, amount }) => quantity === 0n && amount === 0n);
}

// The line a message of the server belongs to ("lines.3.quantity") and its field
export function placeErrors(fields: Record<string, string>, body: ApplyBody): { byKey: Record<string, Record<string, string>>; rest: string[] } {
  const byKey: Record<string, Record<string, string>> = {};
  const rest = new Set<string>();
  for (const [path, message] of Object.entries(fields)) {
    const [, index, field = ''] = /^lines\.(\d+)\.?(.*)$/.exec(path) ?? [];
    const key = index === undefined ? undefined : body.lines[Number(index)]?.key;
    if (key === undefined) rest.add(message);
    else byKey[key] = { ...byKey[key], [field]: message };
  }
  return { byKey, rest: [...rest] };
}

export const withJumps = (edits: Edits, rows: readonly Row[], jumps: readonly PriceJump[]): Edits => ({
  ...edits,
  jumps: { ...edits.jumps, ...Object.fromEntries(jumps.flatMap((jump) => rows.filter((row) => row.line.key === jump.key).map((row) => [jump.key, { ...jump, as: stateOf(row) }]))) },
});

// "Go'sht" beside "Go'sht (mol, suyaksiz)" says nothing new; "Говядина б/к" does
export const plain = (text: string) => text.toLowerCase().replace(/['’‘ʻ`]/g, '').trim();
export const saysMore = ({ line, target }: Row): boolean => line.printed_pack !== null || !plain(target.name).startsWith(plain(line.printed));

// The ingredients that have what is typed in their name: that very name first, then those that begin with it
export function matching<One extends { name: string }>(all: readonly One[], text: string): One[] {
  const wanted = plain(text);
  const rank = (name: string) => (name === wanted ? 0 : name.startsWith(wanted) ? 1 : name.includes(wanted) ? 2 : 3);
  return all.map((one) => ({ one, at: rank(plain(one.name)) })).filter(({ at }) => at < 3).sort((a, b) => a.at - b.at).map(({ one }) => one);
}
