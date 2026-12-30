import { afterEach, describe, expect, it, vi } from 'vitest';
import { json, mockFetch, ok, testApi } from '../test/helpers';
import { fetchBranchShiftSummary, fetchCurrentShifts, fetchShift, fetchShifts, fetchXReport, readDrawerMoves, readOpeningCheck, readShiftExtras, type ShiftReport } from './shifts';

afterEach(() => vi.unstubAllGlobals());

const shift = (over: Record<string, unknown> = {}) => ({ uuid: 's1', status: 'open', branch_id: 2, business_date: '2026-10-22', opening_cash: '500000.00', z_number: null, ...over });

describe('shifts', () => {
  it('lists the shifts of a branch with the filters', async () => {
    const { calls } = mockFetch({ 'GET /api/v1/pos/shifts': () => ok([shift()]) });
    expect(await fetchShifts(testApi(), { branch_id: 2, status: 'closed', from: '2026-10-01', to: '2026-10-22', limit: 20 })).toHaveLength(1);
    expect(Object.fromEntries(new URL(calls[0]!.url).searchParams)).toEqual({ branch_id: '2', status: 'closed', from: '2026-10-01', to: '2026-10-22', limit: '20' });
  });

  it('reads a shift with its Z summary, null while it is open', async () => {
    mockFetch({
      'GET /api/v1/pos/shifts/s1': () => ok(shift({ summary: null })),
      'GET /api/v1/pos/shifts/s2': () => ok(shift({ uuid: 's2', status: 'closed', z_number: 7, summary: { sales: { net: '1000000.00' } } })),
    });
    const api = testApi();
    expect((await fetchShift(api, 's1')).summary).toBeNull();
    const closed = await fetchShift(api, 's2');
    expect(closed.z_number).toBe(7);
    expect(closed.summary?.sales.net).toBe('1000000.00');
  });

  it('reads the X report', async () => {
    mockFetch({ 'GET /api/v1/pos/shifts/s1/x-report': () => ok({ shift: shift(), report: { cash: { expected: '750000.00' } } }) });
    expect((await fetchXReport(testApi(), 's1')).report.cash.expected).toBe('750000.00');
  });

  it('reads the open shifts of a branch with their X reports in one call', async () => {
    const current = { shift: shift(), report: { cash: { expected: '750000.00' } }, shifts: [{ shift: shift(), report: { cash: { expected: '750000.00' } } }] };
    const { calls } = mockFetch({ 'GET /api/v1/pos/shifts/current': () => ok(current) });
    const api = testApi();
    expect((await fetchCurrentShifts(api, 2)).shifts).toHaveLength(1);
    expect(new URL(calls[0]!.url).searchParams.get('branch_id')).toBe('2');
    await fetchCurrentShifts(api);
    expect(new URL(calls[1]!.url).searchParams.has('branch_id')).toBe(false);
  });

  it('builds the summary of a branch: its open shifts with their X and the last Z', async () => {
    const { calls } = mockFetch({
      'GET /api/v1/pos/shifts/current': () => ok({ shift: shift(), report: { cash: { expected: '750000.00' } }, shifts: [{ shift: shift(), report: { cash: { expected: '750000.00' } } }] }),
      'GET /api/v1/pos/shifts': () => ok([shift({ uuid: 's0', status: 'closed', z_number: 6 })]),
      'GET /api/v1/pos/shifts/s0': () => ok(shift({ uuid: 's0', status: 'closed', z_number: 6, summary: { cash: { expected: '900000.00' } } })),
    });
    const summary = await fetchBranchShiftSummary(testApi(), 2);
    expect(summary.open).toHaveLength(1);
    expect(summary.open[0]!.report.cash.expected).toBe('750000.00');
    expect(summary.lastClosed?.z_number).toBe(6);
    const listed = calls.filter((call) => ['/api/v1/pos/shifts', '/api/v1/pos/shifts/current'].includes(new URL(call.url).pathname));
    expect(listed.map((call) => new URL(call.url).searchParams.get('branch_id'))).toEqual(['2', '2']);
    expect(new URL(listed.find((call) => new URL(call.url).pathname === '/api/v1/pos/shifts')!.url).searchParams.get('status')).toBe('closed');
  });

  it('builds the summary from the list when the till route is refused (a manager with only reports.view)', async () => {
    const { calls } = mockFetch({
      'GET /api/v1/pos/shifts/current': () => json({ success: false, message: "Sizda bu amal uchun ruxsat yo'q." }, 403),
      'GET /api/v1/pos/shifts': (request) =>
        new URL(request.url).searchParams.get('status') === 'open' ? ok([shift(), shift({ uuid: 's3' })]) : ok([shift({ uuid: 's0', status: 'closed', z_number: 6 })]),
      'GET /api/v1/pos/shifts/s1/x-report': () => ok({ shift: shift(), report: { cash: { expected: '750000.00' } } }),
      'GET /api/v1/pos/shifts/s3/x-report': () => ok({ shift: shift({ uuid: 's3' }), report: { cash: { expected: '120000.00' } } }),
      'GET /api/v1/pos/shifts/s0': () => ok(shift({ uuid: 's0', status: 'closed', z_number: 6, summary: { cash: { expected: '900000.00' } } })),
    });
    const summary = await fetchBranchShiftSummary(testApi(), 2);
    expect(summary.open.map((x) => x.report.cash.expected)).toEqual(['750000.00', '120000.00']);
    expect(summary.lastClosed?.z_number).toBe(6);
    const openList = calls.find((call) => new URL(call.url).pathname === '/api/v1/pos/shifts' && new URL(call.url).searchParams.get('status') === 'open')!;
    expect(Object.fromEntries(new URL(openList.url).searchParams)).toEqual({ branch_id: '2', status: 'open', limit: '5' });
  });

  it('still fails on another refusal of the till route', async () => {
    mockFetch({
      'GET /api/v1/pos/shifts/current': () => json({ success: false, message: 'Xato' }, 500),
      'GET /api/v1/pos/shifts': () => ok([]),
    });
    const error = (await fetchBranchShiftSummary(testApi(), 2).catch((e: unknown) => e)) as { status: number };
    expect(error.status).toBe(500);
  });

  it('has nothing when no shift was ever opened', async () => {
    mockFetch({ 'GET /api/v1/pos/shifts': () => ok([]), 'GET /api/v1/pos/shifts/current': () => ok({ shift: null, report: null, shifts: [] }) });
    expect(await fetchBranchShiftSummary(testApi())).toEqual({ open: [], lastClosed: null });
  });

  it('keeps the 403 of a role without reports', async () => {
    mockFetch({ 'GET /api/v1/pos/shifts': () => json({ success: false, message: 'Ruxsat etilmagan' }, 403) });
    const error = (await fetchShifts(testApi()).catch((e: unknown) => e)) as { status: number };
    expect(error.status).toBe(403);
  });
});

describe('readShiftExtras', () => {
  const base = { discounts: { count: 2, amount: '50000.00' }, refunds: { count: 1, amount: '20000.00', by_method: [] } } as unknown as ShiftReport;

  it('reads nothing from an older report without the optional keys', () => {
    expect(readShiftExtras(base)).toEqual({ complimentary: null, lateRefunds: null, pendingQrRefunds: null, latePayments: null, onlineOrders: null, unreceiptedSales: null, unreceiptedRefunds: null, manualReceipts: null, refundedWithoutReceipt: null });
  });

  it('reads the lines that have something in them, and leaves the empty ones out', () => {
    const report = {
      discounts: { count: 2, amount: '50000.00', complimentary: { count: 1, amount: '30000.00' } },
      refunds: { count: 1, amount: '20000.00', by_method: [], late: { count: 1, amount: '20000.00' }, pending_qr: { count: 0, amount: '0.00' } },
      late_payments: { count: 2, amount: '90000.00', cash: '40000.00', tips: '4000.00' },
      online_orders: { count: 1, amount: '48000.00', cash: '20000.00' },
      unreceipted: { sales: { count: 2, amount: '145000.00' }, refunds: { count: 0, amount: '0.00' } },
      manual_receipts: { count: 1, amount: '0.00' },
      refunded_without_receipt: { count: 2, amount: '5000.00' },
    } as unknown as ShiftReport;
    expect(readShiftExtras(report)).toEqual({
      complimentary: { count: 1, amount: '30000.00' },
      lateRefunds: { count: 1, amount: '20000.00', items: [] },
      pendingQrRefunds: null,
      latePayments: { count: 2, amount: '90000.00', cash: '40000.00', tips: '4000.00' },
      onlineOrders: { count: 1, amount: '48000.00', cash: '20000.00' },
      unreceiptedSales: { count: 2, amount: '145000.00' },
      unreceiptedRefunds: null,
      manualReceipts: { count: 1, amount: '0.00' },
      refundedWithoutReceipt: { count: 2, amount: '5000.00' },
    });
  });

  it('drops a malformed line instead of showing a broken figure', () => {
    const report = { discounts: { count: 0, amount: '0.00', complimentary: 'x' }, refunds: { count: 0, amount: '0.00', by_method: [], late: { count: '3' } }, late_payments: { count: 1, amount: '5000.00' } } as unknown as ShiftReport;
    expect(readShiftExtras(report)).toEqual({ complimentary: null, lateRefunds: null, pendingQrRefunds: null, latePayments: { count: 1, amount: '5000.00', cash: '0.00' }, onlineOrders: null, unreceiptedSales: null, unreceiptedRefunds: null, manualReceipts: null, refundedWithoutReceipt: null });
  });
});

describe('readDrawerMoves', () => {
  it("takes the owner's money, the collection and the couriers' cash apart from the expenses", () => {
    const move = (type: string, category: string, amount: string) => ({ type, category, amount });
    const report = {
      cash: { cash_in: '100000.00', cash_out: '470000.00' },
      movements: [move('cash_in', 'courier', '40000.00'), move('cash_out', 'owner', '300000.00'), move('cash_out', 'collection', '100000.00'), move('cash_out', 'courier', '20000.00'), move('cash_out', 'utilities', '50000.00')],
    } as unknown as ShiftReport;
    expect(readDrawerMoves(report)).toEqual({ toOwner: 300000, collected: 100000, toCouriers: 20000, fromCouriers: 40000, cashIn: 60000, cashOut: 50000 });
  });
});

describe('readOpeningCheck', () => {
  it('reads a difference with its reason, and nothing where there is none', () => {
    expect(readOpeningCheck({ opening_check: { previous_close: '200000.00', difference: '-50000.00', reason: 'owner', note: null } })).toEqual({ previousClose: '200000.00', difference: '-50000.00', reason: 'owner', note: null });
    expect(readOpeningCheck({ opening_check: { previous_close: '200000.00', difference: '1000.00', reason: 'moved', note: 'x' } })?.reason).toBe('other');
    expect(readOpeningCheck({ opening_check: { previous_close: '200000.00', difference: '0.00', reason: null, note: null } })).toBeNull();
    expect(readOpeningCheck({ opening_check: null })).toBeNull();
    expect(readOpeningCheck({})).toBeNull();
  });
});
