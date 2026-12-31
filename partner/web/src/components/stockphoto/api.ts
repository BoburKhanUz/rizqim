import type { operations } from '@rizqim/api-client';
import { isStaffApiError } from '@rizqim/staff';

// What the server says of a stock receipt that is entered from a photo, and what it is sent back.

type Answer<Name extends 'stockImport.show' | 'stockImport.apply'> = operations[Name]['responses'][200]['content']['application/json']['data'];

export type StockImport = Answer<'stockImport.show'>;
// `quantity`: in `unit`. `options`: the likeliest first. `last_price`: for one `unit`, only to somebody who sees money
export type StockLine = StockImport['lines'][number];
// What the quantity of a line is counted in
export type RowUnit = StockLine['unit'];
export type Base = Exclude<RowUnit, 'bunch'>;
export type PackUnit = NonNullable<StockLine['pack']>['unit'];
export type Mark = StockLine['marks'][number];
// `each`: "1" for the unit the ingredient is kept in; else how many kilograms (litres) are in ONE piece or bunch, whichever of the
// two the ingredient is kept in; null: only a person can say
export type UnitChoice = StockLine['units'][number];
// `already`: it was applied before this request: by the same one, whose answer got lost, or by somebody else
export type ApplyResult = Omit<Answer<'stockImport.apply'>, 'already'> & { already?: boolean };

// The API description does not say what an apply is sent; this is its own check (StockImportController::apply)
export interface ApplyLine {
  key: string;
  ingredient_id?: number;
  new?: { name: string; base_unit: Base; unit: RowUnit };
  quantity: string;
  unit: RowUnit;
  amount?: string | null;
  // Base units in one sack or box, or kilograms (litres) in one piece or bunch where `unit` is not the ingredient's own
  pack_each?: string;
}

export interface ApplyBody {
  paper: Omit<StockImport['paper'], 'total'>;
  lines: ApplyLine[];
  // The lines whose price the person has seen to be far from the usual one
  seen_jumps: string[];
}

// The two prices of a line that a 409 `price_jump` names; only to somebody who sees money
export interface PriceJump {
  key: string;
  current_price?: string | null;
  new_price?: string | null;
}

// The lines of such an answer; they are named by their key, or by their place in what was sent
export function priceJumps(error: unknown, body: ApplyBody): PriceJump[] | null {
  if (!isStaffApiError(error) || error.reason !== 'price_jump') return null;
  const lines = (error.body as { data?: { lines?: Array<Partial<PriceJump> & { index?: number }> } | null }).data?.lines ?? [];
  return lines.flatMap(({ index = -1, key = body.lines[index]?.key, ...prices }) => (key === undefined ? [] : [{ ...prices, key }]));
}
