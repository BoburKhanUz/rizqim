import { isStaffApiError } from '@rizqim/staff';
import type { ImportPhoto, PhotoImport, PhotoLine } from '../photo/kind';

// What the server says of a stock receipt that is entered from a photo, and what it is sent back.

export type Base = 'kg' | 'l' | 'piece';
// What the quantity of a line is counted in
export type RowUnit = Base | 'bunch';
export type PackUnit = RowUnit | 'sack' | 'box' | 'pack' | 'bottle';
export type Mark = 'corrected' | 'pack_from_price' | 'sum' | 'price' | 'first_price' | 'unsure';

// `each`: how much of the ingredient's own unit one of it is; null: only the person can say
export interface UnitChoice {
  unit: RowUnit;
  label: string;
  each: string | null;
}

export interface StockLine extends PhotoLine {
  key: string;
  // As it is on the paper
  printed: string;
  printed_pack: string | null;
  // Exactly one of the two
  ingredient: { id: number; name: string } | null;
  new: { name: string; base_unit: Base; unit: RowUnit } | null;
  // In `unit`
  quantity: string | null;
  unit: RowUnit;
  unit_label: string;
  units: UnitChoice[];
  amount: string | null;
  unit_price: string | null;
  // For the ingredient's own unit, only to somebody who sees money
  last_price: string | null;
  marks: Mark[];
  // The likeliest first
  options: Array<{ quantity: string; amount: string | null }>;
  ask: 'quantity' | 'pack' | null;
  pack: { count: string; unit: PackUnit; each: string | null } | null;
}

export interface ApplyResult {
  receipt_uuid: string;
  lines: number;
  created: number;
  total: string | null;
  // It was applied before this request: by the same one, whose answer got lost, or by somebody else
  already?: boolean;
}

export interface StockImport extends PhotoImport {
  branch_id: number;
  created_at: string;
  sees_money: boolean;
  photos: Array<ImportPhoto & { lines: number }>;
  paper: { number: string | null; date: string | null; supplier: string | null; total: string | null };
  total: string | null;
  // A receipt that may be this very paper
  same_as: { uuid: string; received_at: string; created_by: string | null } | null;
  lines: StockLine[];
  result: ApplyResult | null;
}

export interface ApplyLine {
  key: string;
  ingredient_id?: number;
  new?: { name: string; base_unit: Base; unit: RowUnit };
  quantity: string;
  unit: RowUnit;
  amount?: string | null;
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
