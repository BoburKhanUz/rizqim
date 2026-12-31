import type { ApplyBody, ApplyLine, Base, Mark, PackUnit, PriceJump, RowUnit, StockImport, StockLine, UnitChoice } from './api';
import { isMore, over, parse, same, show, times } from './decimal';

// What the person makes of the lines that were read: their corrections, what is still open, the total and what is sent in the end.
// No screen in here.

export const MAX_LINES = 100;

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
  return [...new Set([...(units.length > 0 ? units : [line.unit]), ...own])].map(of);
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
  amount: string | null;
  // The questions that stand in the row, and what is typed there
  asksQuantity: boolean;
  asksEach: EachAsk | null;
  eachTyped: string | null;
  // How much of the ingredient's own unit one sack, box or bunch is, where that is known or said
  each: string | null;
  open: Array<'quantity' | 'each'>;
  marks: Mark[];
  jump: PriceJump | null;
}

const small = (one: PackUnit) => one === 'bunch' || one === 'piece';

// Greens and other small things are weighed in grams
export function eachAsk(one: PackUnit, target: Target): EachAsk {
  const base = target.id === null ? 'kg' : target.base;
  if (base === 'kg' && small(one)) return { one, in: 'gram' };
  // Kept by the piece or the bunch, came by the kilo: what one of them weighs is what a person knows
  if (base === 'piece' && one === 'kg') return { one: 'piece', in: 'gram' };
  return { one, in: base };
}

// The answer in the ingredient's own unit
function eachFrom(typed: string | null, ask: EachAsk, target: Target): string | null {
  if (!isMore(typed)) return null;
  if (ask.in !== 'gram') return show(parse(typed) as bigint);
  return target.id !== null && target.base === 'piece' ? over('1000', typed) : over(typed, '1000');
}

export function rowOf(line: StockLine, edits: Edits): Row {
  const edit = editOf(line, edits);
  const target = edit?.target ?? readTarget(line);
  const units = unitsOf(line, target);
  const unit = (units.find((choice) => choice.unit === (edit?.unit ?? line.unit)) ?? units[0]) as UnitChoice;
  const typed = edit?.each ?? null;
  const { pack } = line;
  const said = edit?.quantity !== undefined;
  let quantity = said ? (edit?.quantity ?? null) : line.quantity;
  let asksEach: EachAsk | null = null;
  let each: string | null = null;
  if (unit.each === null) {
    // The chosen unit is not one of the ingredient: greens kept in kilos that came by the bunch
    asksEach = eachAsk(unit.unit, target);
    if (asksEach.one === 'piece' && line.units.some((choice) => choice.unit === 'bunch')) asksEach = { ...asksEach, one: 'bunch' };
    each = eachFrom(typed, asksEach, target);
    if (!said && quantity === null && pack && pack.unit === unit.unit) quantity = pack.count;
  } else if (line.ask === 'pack' && pack && !said) {
    asksEach = eachAsk(pack.unit, target);
    each = eachFrom(typed, asksEach, target);
    quantity = each === null ? null : times(pack.count, each);
  } else if (pack) {
    // What was worked out may have been corrected: then one of them holds what is left for it
    const guessed = line.ask === 'pack' || line.marks.includes('pack_from_price');
    if (guessed) each = over(quantity, pack.count);
    else if (pack.each !== null && same(times(pack.count, pack.each), quantity)) each = pack.each;
  } else if (!same(unit.each, '1')) {
    each = unit.each;
  }
  const row: Row = {
    line,
    target,
    unit,
    units,
    quantity,
    amount: edit?.amount !== undefined ? edit.amount : line.amount,
    asksQuantity: line.ask === 'quantity' || (line.ask === null && line.quantity === null),
    asksEach,
    eachTyped: typed,
    each,
    open: [],
    marks: edit?.answered ? [] : line.marks,
    jump: null,
  };
  if (asksEach && each === null) row.open.push('each');
  if (!isMore(quantity) && !(line.ask === 'pack' && asksEach)) row.open.unshift('quantity');
  const jump = edits.jumps[line.key];
  if (jump && jump.as === stateOf(row)) row.jump = jump;
  return row;
}

// What a price belongs to: with any of it changed it is another price
export const stateOf = ({ target, unit, quantity, amount, each }: Row): string =>
  [target.id ?? target.name, unit.unit, parse(quantity) ?? '', parse(amount) ?? '', parse(each) ?? ''].join('|');

export const isYellow = (row: Row): boolean => row.marks.length > 0 || row.jump !== null || row.asksQuantity || row.asksEach !== null;

// Which of the two likely ones stands in the row; -1: neither
export const chosenOption = ({ line, quantity, amount }: Row): number => line.options.findIndex((option) => same(option.quantity, quantity) && same(option.amount, amount));

// --- Prices ------------------------------------------------------------------------------------------------------------

// Of one as the row counts it: "95 000 so'mdan"
export const priceOf = ({ amount, quantity }: Row): string | null => (isMore(amount) ? over(amount, quantity) : null);

const MOVED = 0.05;

// The price of the ingredient's own unit now and before, where it moved
export function movedPrice(row: Row): { now: string; before: string } | null {
  const { jump, line, amount, quantity, unit, each } = row;
  if (jump) return jump.new_price && jump.current_price ? { now: jump.new_price, before: jump.current_price } : null;
  const own = readTarget(line);
  if (!isMore(line.last_price) || own.id !== row.target.id) return null;
  const now = isMore(amount) ? over(amount, unit.each === null ? times(quantity, each) : times(quantity, unit.each)) : null;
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

export function tally(lines: readonly StockLine[], edits: Edits): Tally {
  const result: Tally = { rows: [], skipped: [], open: 0, yellow: false, total: '0' };
  let total = 0n;
  for (const line of lines) {
    const row = rowOf(line, edits);
    if (editOf(line, edits)?.skip) {
      result.skipped.push(row);
      continue;
    }
    result.rows.push(row);
    result.open += row.open.length;
    result.yellow ||= row.marks.length > 0 || row.jump !== null;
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
  const { target, unit, quantity, amount, each, line } = row;
  return {
    key: line.key,
    ...(target.id === null ? { new: { name: target.name.trim(), base_unit: baseOf(unit.unit), unit: unit.unit } } : { ingredient_id: target.id }),
    quantity: show(parse(quantity) ?? 0n),
    unit: unit.unit,
    amount: amount === null ? null : show(parse(amount) ?? 0n),
    ...(each !== null && { pack_each: each }),
  };
};

export function applyBody(current: Pick<StockImport, 'paper'>, { rows }: Tally): ApplyBody {
  const { number, date, supplier } = current.paper;
  return {
    paper: { number, date, supplier },
    lines: rows.map(lineOf),
    seen_jumps: rows.filter((row) => row.jump !== null || (row.line.marks.includes('price') && stateOf(row) === stateOf(rowOf(row.line, NO_EDITS)))).map((row) => row.line.key),
  };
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
