import type { StaffApi } from './client';
import { StaffApiError, unwrap } from './errors';
import type { OkData } from './types';

// Shifts, the X report (a shift now) and the Z report (a shift as it was closed), P3-18 (docs/API.md "Smena, kassa, X va Z").
// The routes are the POS ones (/pos/shifts) and need `pos.close_shift` or `reports.view`: the web panel and the Mini App read
// them with a normal owner or manager sign-in. A shift is opened and closed at the till, never here. Every figure is computed
// by the server (App\Domain\Pos\Shifts\ShiftReport): nothing is added up on the screen.

export type Shift = OkData<'posShift.index'>[number];
export type ShiftStatus = 'open' | 'closed';

export interface ShiftsQuery {
  branch_id?: number;
  status?: ShiftStatus;
  // Business days (YYYY-MM-DD); a business day starts at the branch's `business_day_starts_at`, not at midnight
  from?: string;
  to?: string;
  // 1-200, 50 by default
  limit?: number;
}

// GET /pos/shifts: newest first
export async function fetchShifts(api: StaffApi, query: ShiftsQuery = {}): Promise<Shift[]> {
  const body = unwrap(await api.client.GET('/v1/pos/shifts', { params: { query } }));
  return body.data ?? [];
}

// The X report and the Z report as the server builds them (App\Domain\Pos\Shifts\ShiftReport, typed in the OpenAPI
// spec since P3-26). Amounts are decimal strings ("12000.00").
export type ShiftReport = OkData<'posShift.xReport'>['report'];
export type TenderRow = ShiftReport['by_tender'][number];

// Wave X round 2: the report's optional lines (docs/API.md "Smena, kassa, X va Z"; an older Z report has none of them):
// - `discounts.complimentary`: bills a 100% discount took whole (settled with no payment);
// - `refunds.late`: refunds of an earlier shift's payments, given on this shift (part of its `refunds`);
// - `refunds.pending_qr`: QR refunds asked on this shift the provider has not answered yet (not refunds yet);
// - `late_payments`: money the till took offline that reached the server after its shift had closed. It is shown on the
//   next shift as its own line and is NOT part of `sales`, `by_tender` or `cash.expected`.
export interface ShiftCountAmount {
  count: number;
  amount: string;
}

export interface ShiftLatePayments extends ShiftCountAmount {
  // The cash part of it (counted at the earlier close, or inside this shift's opening cash)
  cash: string;
  // Wave L: the cash tips given with it (absent: none, or an older server), outside this shift's drawer the same way
  tips?: string;
}

export interface ShiftExtras {
  complimentary: ShiftCountAmount | null;
  lateRefunds: (ShiftCountAmount & { items: LateRefundItem[] }) | null;
  pendingQrRefunds: ShiftCountAmount | null;
  latePayments: ShiftLatePayments | null;
  // Review L: money of online cash pickups taken at this till; it IS part of `sales`, `by_tender` and `cash`
  onlineOrders: ShiftLatePayments | null;
  // Sales whose money this shift took and whose fiscal receipt is not registered yet, and refunds given the same way (the
  // server's ways out of a refused receipt). A sale's amount is what this shift took of it: "0.00" when another one did
  unreceiptedSales: ShiftCountAmount | null;
  unreceiptedRefunds: ShiftCountAmount | null;
  // Settled without a receipt of ours: made on another till and marked by hand (the amount as above), or given back whole before
  // any receipt was registered
  manualReceipts: ShiftCountAmount | null;
  refundedWithoutReceipt: ShiftCountAmount | null;
}

// A {count, amount} line with something in it; null for a missing, empty or malformed one
function countAmount(raw: unknown): ShiftCountAmount | null {
  if (typeof raw !== 'object' || raw === null) return null;
  const { count, amount } = raw as { count?: unknown; amount?: unknown };
  return typeof count === 'number' && count > 0 && typeof amount === 'string' ? { count, amount } : null;
}

// Review L (LH 4): a refund for a bill sold in an earlier, closed shift, with that bill's number and its business day
export interface LateRefundItem {
  number: string | null;
  sale_date: string | null;
  amount: string;
  method: string;
}

/** The `items` of a late refunds line (X, Z, day and profit reports); empty for a report made before they existed. */
export function readLateRefundItems(line: unknown): LateRefundItem[] {
  const items = (line as { items?: unknown } | null | undefined)?.items;
  if (!Array.isArray(items)) return [];
  return items.flatMap((item: Partial<LateRefundItem> | null) =>
    item && typeof item.amount === 'string'
      ? [{ number: item.number ?? null, sale_date: item.sale_date ?? null, amount: item.amount, method: item.method ?? '' }]
      : [],
  );
}

/** The optional lines of an X or Z report that have something in them (null: absent or zero, so not shown). */
export function readShiftExtras(report: ShiftReport): ShiftExtras {
  const loose = report as unknown as { discounts?: { complimentary?: unknown }; refunds?: { late?: unknown; pending_qr?: unknown }; late_payments?: unknown; online_orders?: unknown };
  const late = countAmount(loose.late_payments);
  const lateRefunds = countAmount(loose.refunds?.late);
  const { cash, tips } = (loose.late_payments ?? {}) as { cash?: unknown; tips?: unknown };
  const online = countAmount(loose.online_orders);
  const onlineCash = (loose.online_orders as { cash?: unknown } | null | undefined)?.cash;
  return {
    complimentary: countAmount(loose.discounts?.complimentary),
    lateRefunds: lateRefunds ? { ...lateRefunds, items: readLateRefundItems(loose.refunds?.late) } : null,
    pendingQrRefunds: countAmount(loose.refunds?.pending_qr),
    latePayments: late ? { ...late, cash: typeof cash === 'string' ? cash : '0.00', ...(typeof tips === 'string' && Number(tips) > 0 ? { tips } : {}) } : null,
    onlineOrders: online ? { ...online, cash: typeof onlineCash === 'string' ? onlineCash : '0.00' } : null,
    unreceiptedSales: countAmount(report.unreceipted?.sales),
    unreceiptedRefunds: countAmount(report.unreceipted?.refunds),
    manualReceipts: countAmount(report.manual_receipts),
    refundedWithoutReceipt: countAmount(report.refunded_without_receipt),
  };
}

export type OpeningReason = 'owner' | 'change' | 'other';

export interface OpeningCheck {
  /** What was counted at the last close of the same drawer. */
  previousClose: string;
  /** The opening cash less it, never zero here. */
  difference: string;
  /** null: the cashier gave none (or an older till did not ask). */
  reason: OpeningReason | null;
  note: string | null;
}

const OPENING_REASONS: readonly string[] = ['owner', 'change', 'other'] satisfies OpeningReason[];

/**
 * Wave L: `opening_check` of a shift (or of a row of the day report) when it opened with another sum than was counted at
 * the last close of its drawer; null: the same sum, the drawer's first shift, or an older server.
 */
export function readOpeningCheck(shift: unknown): OpeningCheck | null {
  const check = (shift as { opening_check?: { previous_close?: unknown; difference?: unknown; reason?: unknown; note?: unknown } | null }).opening_check;
  if (!check || typeof check.previous_close !== 'string' || typeof check.difference !== 'string' || !(Number(check.difference) !== 0)) return null;
  return {
    previousClose: check.previous_close,
    difference: check.difference,
    reason: typeof check.reason === 'string' ? ((OPENING_REASONS.includes(check.reason) ? check.reason : 'other') as OpeningReason) : null,
    note: typeof check.note === 'string' && check.note !== '' ? check.note : null,
  };
}

export interface DrawerMoves {
  /** Cash out that is no expense: handed to the owner, collected, given back to a courier. */
  toOwner: number;
  collected: number;
  toCouriers: number;
  /** Cash in brought by the couriers. */
  fromCouriers: number;
  /** What is left of the report's cash in and cash out without them. */
  cashIn: number;
  cashOut: number;
}

/**
 * Wave L: whose the money put into and taken out of the drawer was, read from the report's movements (so every kept Z
 * has it): money handed to the owner or collected is no expense, and is shown apart from them.
 */
export function readDrawerMoves(report: ShiftReport): DrawerMoves {
  const moved = (type: string, category: string) => report.movements.filter((row) => row.type === type && row.category === category).reduce((sum, row) => sum + Number(row.amount), 0);
  const toOwner = moved('cash_out', 'owner');
  const collected = moved('cash_out', 'collection');
  const toCouriers = moved('cash_out', 'courier');
  const fromCouriers = moved('cash_in', 'courier');
  return { toOwner, collected, toCouriers, fromCouriers, cashIn: Number(report.cash.cash_in) - fromCouriers, cashOut: Number(report.cash.cash_out) - toOwner - collected - toCouriers };
}

// GET /pos/shifts/{uuid}: the shift, and once it is closed its Z report (`summary`, frozen at closing; null while open)
export type ShiftDetail = OkData<'posShift.show'>;

export async function fetchShift(api: StaffApi, uuid: string): Promise<ShiftDetail> {
  return unwrap(await api.client.GET('/v1/pos/shifts/{uuid}', { params: { path: { uuid } } })).data;
}

export type XReport = OkData<'posShift.xReport'>;

// GET /pos/shifts/{uuid}/x-report: the shift's report now (a closed shift: as at its close)
export async function fetchXReport(api: StaffApi, uuid: string): Promise<XReport> {
  return unwrap(await api.client.GET('/v1/pos/shifts/{uuid}/x-report', { params: { path: { uuid } } })).data;
}

// GET /pos/shifts/current (P3-26): a normal sign-in (owner, manager) gets the open shifts of `branch_id` (default: their
// own branch; an owner without one: every branch they see), each with its X report; a terminal gets its own.
export type CurrentShifts = OkData<'posShift.current'>;

export async function fetchCurrentShifts(api: StaffApi, branchId?: number): Promise<CurrentShifts> {
  const query = branchId === undefined ? {} : { branch_id: branchId };
  return unwrap(await api.client.GET('/v1/pos/shifts/current', { params: { query } })).data;
}

// The shift summary a phone shows: the branch's open shifts (one per till) with their X report, and the last closed shift with
// its Z. P3-26: the open shifts and their X reports come in one call (GET /pos/shifts/current with the branch).
export interface BranchShiftSummary {
  open: XReport[];
  lastClosed: ShiftDetail | null;
}

// At most this many open shifts are shown (a branch has a handful of tills)
export const MAX_OPEN_SHIFTS = 5;

// /pos/shifts/current is a till route (pos.open_shift, pos.close_shift or pos.take_payment): a manager with only reports.view
// is refused it, so their summary takes the open shifts from the list and reads each one's X report (both need reports.view).
export async function fetchBranchShiftSummary(api: StaffApi, branchId?: number): Promise<BranchShiftSummary> {
  const scope = branchId === undefined ? {} : { branch_id: branchId };
  const [current, closedShifts] = await Promise.all([
    fetchCurrentShifts(api, branchId).catch((error: unknown) => {
      if (error instanceof StaffApiError && error.status === 403) return null;
      throw error;
    }),
    fetchShifts(api, { ...scope, status: 'closed', limit: 1 }),
  ]);
  const closed = closedShifts[0];
  const [open, lastClosed] = await Promise.all([current ? current.shifts.slice(0, MAX_OPEN_SHIFTS) : openFromList(api, scope), closed ? fetchShift(api, closed.uuid) : null]);
  return { open, lastClosed };
}

async function openFromList(api: StaffApi, scope: { branch_id?: number }): Promise<XReport[]> {
  const open = await fetchShifts(api, { ...scope, status: 'open', limit: MAX_OPEN_SHIFTS });
  return Promise.all(open.slice(0, MAX_OPEN_SHIFTS).map((shift) => fetchXReport(api, shift.uuid)));
}
