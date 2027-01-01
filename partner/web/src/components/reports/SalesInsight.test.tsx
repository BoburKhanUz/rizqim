import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { OWNER_PERMISSIONS, permissionsAnswer } from '../menu/menuFixtures';
import { dailySettings, dayReport, hourlyReport, ok, salesReport, todayAnalytics, topProducts } from './fixtures';
import { formatDeltaPercent, formatMoneyDelta, heatLevel } from './insightFormat';
import { exportParams } from './salesInsightApi';
import { ReportsView } from './ReportsView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));
const saveBlob = vi.hoisted(() => vi.fn());
const scope = vi.hoisted(() => ({ branches: [{ id: 1, name: 'Chorsu' }] as Array<{ id: number; name: string }> }));
vi.mock('../shell/BranchScope', () => ({
  useBranchScope: () => ({ branchId: null, branches: scope.branches, branchName: () => null }),
}));
vi.mock('./download', () => ({ saveBlob }));

beforeEach(() => setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } }));
afterEach(() => {
  setSession(null);
  saveBlob.mockReset();
  scope.branches = [{ id: 1, name: 'Chorsu' }];
});

const period = { from: '2026-10-15', to: '2026-10-21', days: 7, timezone: 'Asia/Tashkent', basis: 'created_at' };
const weekdays = ['Dushanba', 'Seshanba', 'Chorshanba', 'Payshanba', 'Juma', 'Shanba', 'Yakshanba'].map((label, index) => ({
  weekday: index + 1,
  label,
  days: 1,
  orders: index + 1,
  delivered: index,
  revenue: `${(index + 1) * 100000}.00`,
}));
const heatmap = {
  timezone: 'Asia/Tashkent',
  basis: 'created_at',
  max: 9,
  total: 21,
  rows: weekdays.map((day) => ({ weekday: day.weekday, hours: Array.from({ length: 24 }, (_, hour) => (day.weekday === 5 && hour === 19 ? 9 : 0)) })),
};
const insightSales = { ...salesReport, weekdays, heatmap };
const compared = {
  ...insightSales,
  compare: 'previous_period',
  previous: { period: { from: '2026-10-08', to: '2026-10-14' }, summary: { orders_count: 0, delivered_count: 0, canceled_count: 1, revenue: '0.00', average_check: '0.00' } },
  delta: {
    orders_count: { absolute: 42, percent: null },
    delivered_count: { absolute: 30, percent: null },
    canceled_count: { absolute: 2, percent: 200 },
    refunded_count: { absolute: 1, percent: null },
    active_count: { absolute: 8, percent: null },
    revenue: { absolute: '1250000.00', percent: null },
    average_check: { absolute: '41666.67', percent: null },
  },
};
const branchRow = (id: number, name: string) => ({
  branch_id: id,
  name,
  orders_count: 10,
  delivered_count: 8,
  canceled_count: 2,
  cancel_rate: '20.0',
  revenue: '500000.00',
  average_check: '62500.00',
  average_prep_seconds: 300,
  average_delivery_seconds: 1500,
  delta: null,
});
const branchesOf = (rows: ReturnType<typeof branchRow>[]) => ({ period, branch_id: null, compare: null, previous_period: null, branches: rows, totals: { ...branchRow(0, 'x'), branch_id: null, name: null } });
const cancellations = {
  period,
  branch_id: null,
  summary: { orders_count: 42, canceled_count: 3, cancel_rate: '7.1', lost_revenue: '210000.00' },
  by_reason: [
    { reason: 'out_of_stock', label: 'Tugagan', count: 2, lost_revenue: '150000.00' },
    { reason: 'customer_request', label: "Mijoz so'rovi", count: 1, lost_revenue: '60000.00' },
    { reason: 'unspecified', label: "Ko'rsatilmagan", count: 0, lost_revenue: '0.00' },
  ],
  by_actor: [{ actor: 'store', label: "Restoran", count: 3, lost_revenue: '210000.00' }],
  unpaid_expired: { count: 0, lost_revenue: '0.00' },
  refunds: { basis: 'decided_at', refunded_orders_basis: 'created_at', refunded_orders: 1, partial_count: 2, partial_amount: '30000.00' },
};
const quality = (closed: number | null, extra: Record<string, unknown> = {}) => ({
  period,
  branch_id: null,
  channels: ['telegram'],
  orders: 30,
  accepted: 28,
  acceptance_rate: '93.3',
  canceled: 2,
  cancel_rate: '6.7',
  avg_accept_seconds: 90,
  avg_prep_seconds: 1200,
  ratings: { basis: 'created_at', count: 4, average: '4.5', distribution: [0, 0, 0, 2, 2], series: [] },
  closed_minutes: closed,
  ...extra,
});

function routes(over: Record<string, (request: Request) => Response | Promise<Response>> = {}) {
  return {
    'GET /api/v1/owner/analytics': () => json(ok(todayAnalytics)),
    'GET /api/v1/me/permissions': () => permissionsAnswer([...OWNER_PERMISSIONS, 'reports.view']),
    'GET /api/v1/owner/reports/sales': () => json(ok(insightSales)),
    'GET /api/v1/owner/reports/top-products': () => json(ok(topProducts)),
    'GET /api/v1/owner/reports/day': () => json(ok(dayReport)),
    'GET /api/v1/owner/reports/hourly': () => json(ok(hourlyReport)),
    'GET /api/v1/owner/reports/daily-settings': () => json(ok(dailySettings)),
    'GET /api/v1/owner/reports/branches': () => json(ok(branchesOf([branchRow(1, 'Chorsu')]))),
    'GET /api/v1/owner/reports/cancellations': () => json(ok(cancellations)),
    'GET /api/v1/owner/reports/quality': () => json(ok(quality(null))),
    ...over,
  };
}

const params = (request: Request) => Object.fromEntries(new URL(request.url).searchParams);
const callsTo = (calls: Request[], path: string) => calls.filter((call) => new URL(call.url).pathname === `/api/v1/${path}`);
const openInsight = () => userEvent.click(screen.getByRole('tab', { name: 'Tahlil' }));

describe('Tahlil: weekdays and heatmap', () => {
  it('asks for the weekdays and the heatmap and shows the values of the grid', async () => {
    const { calls } = mockFetch(routes());
    renderPage(<ReportsView />);
    await openInsight();

    const grid = await screen.findByRole('table', { name: "Hafta kuni va soat bo'yicha band vaqt" });
    expect(params(callsTo(calls, 'owner/reports/sales').at(-1)!)).toMatchObject({ include: 'weekdays,heatmap', group_by: 'day' });
    expect(params(callsTo(calls, 'owner/reports/sales').at(-1)!)).not.toHaveProperty('compare');
    const cell = within(grid).getByRole('cell', { name: 'Juma, 19:00: 9 ta buyurtma' });
    expect(cell).toHaveTextContent('9');
    expect(cell).toHaveAttribute('title', 'Juma, 19:00: 9 ta buyurtma');
    expect(cell).toHaveAttribute('data-level', '1.00');
    expect(within(grid).getByRole('cell', { name: 'Dushanba, 00:00: 0 ta buyurtma' })).toHaveAttribute('data-level', '0.00');
    // A plain table: no cell is a tab stop, and nothing announces itself live
    expect(grid.querySelectorAll('[tabindex]')).toHaveLength(0);
    expect(within(grid).queryByRole('grid')).not.toBeInTheDocument();
    expect(document.querySelector('[aria-live]')).toBeNull();
    expect(within(grid).getAllByRole('row')).toHaveLength(8);
    expect(screen.getAllByTestId('weekday-bar')).toHaveLength(7);
    expect(screen.getAllByText(/Asos: buyurtma joylashtirilgan sana va soat/).length).toBeGreaterThan(0);
  });
});

describe('Tahlil: compare', () => {
  it('asks for the compare and shows "—" when the earlier period was 0', async () => {
    const { calls } = mockFetch(routes({ 'GET /api/v1/owner/reports/sales': (request) => json(ok(new URL(request.url).searchParams.get('compare') ? compared : insightSales)) }));
    renderPage(<ReportsView />);
    await openInsight();
    await screen.findByRole('table', { name: "Hafta kuni va soat bo'yicha band vaqt" });
    await userEvent.click(screen.getByRole('button', { name: 'Oldingi davr' }));

    const block = await screen.findByTestId('compare-block');
    expect(params(callsTo(calls, 'owner/reports/sales').at(-1)!)).toMatchObject({ compare: 'previous_period' });
    expect(within(block).getByTestId('delta-revenue')).toHaveTextContent("+1 250 000 so'm · —");
    expect(within(block).getByTestId('delta-orders_count')).toHaveTextContent('+42 · —');
    expect(within(block).getByTestId('delta-canceled_count')).toHaveTextContent('+2 · +200%');
    expect(block).not.toHaveTextContent('∞');
  });

  it('names the previous period in the heading', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/reports/sales': (request) => json(ok(new URL(request.url).searchParams.get('compare') ? compared : insightSales)) }));
    renderPage(<ReportsView />);
    await openInsight();
    await userEvent.click(await screen.findByRole('button', { name: 'Oldingi davr' }));
    const block = await screen.findByTestId('compare-block');
    expect(within(block).getByRole('heading')).toHaveTextContent('2026-10-08 – 2026-10-14');
  });

  it('formats percents and money deltas from the server strings', () => {
    expect(formatDeltaPercent(null)).toBe('—');
    expect(formatDeltaPercent(12)).toBe('+12%');
    expect(formatDeltaPercent(-3)).toBe('−3%');
    expect(formatDeltaPercent(0)).toBe('0%');
    const plain = (text: string) => text.replace(/\s/g, ' ');
    expect(plain(formatMoneyDelta('-20000.00', 'uz'))).toBe("−20 000 so'm");
    expect(plain(formatMoneyDelta('0.00', 'uz'))).toBe("0 so'm");
    expect(plain(formatMoneyDelta('-0.004', 'uz'))).toBe("0 so'm");
    expect(plain(formatMoneyDelta('-0.00', 'ru'))).toBe('0 сум');
    expect(plain(formatMoneyDelta('150000.50', 'uz'))).toBe("+150 000,50 so'm");
    expect(plain(formatMoneyDelta('-0.40', 'uz'))).toBe("−0,40 so'm");
    expect(plain(formatMoneyDelta('+1250000.00', 'en'))).toBe('+1,250,000 UZS');
    expect(heatLevel(0, 9)).toBe(0);
    expect(heatLevel(1, 100)).toBe(0.15);
  });
});

describe('Tahlil: branches', () => {
  it('hides the branches for a single branch', async () => {
    mockFetch(routes());
    renderPage(<ReportsView />);
    await openInsight();
    await screen.findByTestId('quality-block');
    expect(screen.queryByTestId('branches-block')).not.toBeInTheDocument();
  });

  it('shows the branches when the endpoint returns more than one row, with the two prep times named apart', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/reports/branches': () => json(ok(branchesOf([branchRow(1, 'Chorsu'), branchRow(2, 'Yunusobod')]))) }));
    renderPage(<ReportsView />);
    await openInsight();
    const block = await screen.findByTestId('branches-block');
    expect(within(block).getByText('Yunusobod')).toBeInTheDocument();
    expect(within(block).getByText('Tayyorlashni boshlash')).toBeInTheDocument();
    expect(within(block).getAllByText('5 daq').length).toBeGreaterThan(0);
    expect(within(screen.getByTestId('quality-block')).getByText('Tayyor bo\'lguncha')).toBeInTheDocument();
  });

  it('shows the branches when the store has more than one branch', async () => {
    scope.branches = [
      { id: 1, name: 'Chorsu' },
      { id: 2, name: 'Yunusobod' },
    ];
    mockFetch(routes());
    renderPage(<ReportsView />);
    await openInsight();
    expect(await screen.findByTestId('branches-block')).toBeInTheDocument();
  });
});

describe('Tahlil: cancellations and quality', () => {
  it('lists the reasons that happened, without a zero row', async () => {
    mockFetch(routes());
    renderPage(<ReportsView />);
    await openInsight();
    const block = await screen.findByTestId('cancellations-block');
    expect(within(block).getByText('Tugagan')).toBeInTheDocument();
    expect(within(block).queryByText("Ko'rsatilmagan")).not.toBeInTheDocument();
    expect(block).toHaveTextContent("210 000 so'm");
  });

  it('labels the partial refunds and the refunded orders each with its own basis from the response', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/reports/cancellations': () => json(ok({ ...cancellations, refunds: { ...cancellations.refunds, basis: 'decided_at', refunded_orders_basis: 'created_at' } })) }));
    renderPage(<ReportsView />);
    await openInsight();
    const block = await screen.findByTestId('cancellations-block');
    const partial = within(block).getByText(/Qisman qaytarishlar: 2 ta/);
    const orders = within(block).getByText(/To'liq qaytarilgan buyurtmalar: 1 ta/);
    expect(partial).toHaveTextContent('qaror qilingan sana');
    expect(partial).not.toHaveTextContent('joylashtirilgan');
    expect(orders).toHaveTextContent('buyurtma joylashtirilgan sana');
    expect(orders).not.toHaveTextContent('qaror qilingan');
  });

  it('falls back to created_at for the refunded orders when the response has no basis for them yet', async () => {
    const refunds = { basis: 'decided_at', refunded_orders: 1, partial_count: 2, partial_amount: '30000.00' };
    mockFetch(routes({ 'GET /api/v1/owner/reports/cancellations': () => json(ok({ ...cancellations, refunds })) }));
    renderPage(<ReportsView />);
    await openInsight();
    const block = await screen.findByTestId('cancellations-block');
    expect(within(block).getByText(/To'liq qaytarilgan buyurtmalar: 1 ta/)).toHaveTextContent('buyurtma joylashtirilgan sana');
  });

  it('shows the error with a retry when the branches report fails', async () => {
    scope.branches = [
      { id: 1, name: 'Chorsu' },
      { id: 2, name: 'Yunusobod' },
    ];
    let calls = 0;
    mockFetch(routes({ 'GET /api/v1/owner/reports/branches': () => (calls++ === 0 ? new Response('{}', { status: 500 }) : json(ok(branchesOf([branchRow(1, 'Chorsu'), branchRow(2, 'Yunusobod')])))) }));
    renderPage(<ReportsView />);
    await openInsight();
    const retry = await screen.findByRole('button', { name: 'Qayta urinish' });
    expect(screen.queryByTestId('branches-block')).not.toBeInTheDocument();
    await userEvent.click(retry);
    expect(await screen.findByTestId('branches-block')).toBeInTheDocument();
  });

  it('says "no data" for closed_minutes when null and shows it when the server has it', async () => {
    const { calls } = mockFetch(routes());
    const first = renderPage(<ReportsView />);
    await openInsight();
    const block = await screen.findByTestId('quality-block');
    expect(block).toHaveTextContent('93.3%');
    expect(within(block).getByText('Restoran yopiq turgan vaqt').parentElement).toHaveTextContent("Ma'lumot yo'q");
    expect(within(block).queryByTestId('closed-from-note')).not.toBeInTheDocument();
    expect(callsTo(calls, 'owner/reports/quality').length).toBeGreaterThan(0);
    first.unmount();

    mockFetch(routes({ 'GET /api/v1/owner/reports/quality': () => json(ok(quality(95))) }));
    renderPage(<ReportsView />);
    await openInsight();
    const again = await screen.findByTestId('quality-block');
    await waitFor(() => expect(within(again).getByText('Restoran yopiq turgan vaqt')).toBeInTheDocument());
    expect(again).toHaveTextContent('95 daq');
  });

  it('splits the closed minutes into the owner and the platform and notes the day counting began', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/reports/quality': () => json(ok(quality(95, { closed_minutes_by: { owner: 60, platform: 35 }, closed_minutes_from: '2026-10-03' }))) }));
    renderPage(<ReportsView />);
    await openInsight();
    const block = await screen.findByTestId('quality-block');
    await waitFor(() => expect(within(block).getByText(/shundan restoran egasi tomonidan/).parentElement).toHaveTextContent('60 daq'));
    expect(within(block).getByText(/shundan platforma tomonidan/).parentElement).toHaveTextContent('35 daq');
    expect(within(block).getByTestId('closed-from-note')).toHaveTextContent(/Hisob shu kundan boshlab: 3-okt/);
  });
});

describe('Tahlil: export', () => {
  it('builds the export URL with the format and saves the file', async () => {
    const { calls } = mockFetch(
      routes({ 'GET /api/v1/owner/reports/export': () => new Response('xlsx', { status: 200, headers: { 'Content-Type': 'application/octet-stream', 'Content-Disposition': 'attachment; filename="weekdays.xlsx"' } }) }),
    );
    renderPage(<ReportsView />);
    await openInsight();
    await screen.findByRole('table', { name: "Hafta kuni va soat bo'yicha band vaqt" });
    const weekdaysBlock = screen.getByRole('region', { name: 'Hafta kunlari bo\'yicha' });
    await userEvent.click(within(weekdaysBlock).getByRole('button', { name: 'XLSX' }));

    await waitFor(() => expect(saveBlob).toHaveBeenCalledTimes(1));
    expect(params(callsTo(calls, 'owner/reports/export')[0]!)).toEqual({ report: 'weekdays', format: 'xlsx', from: '2026-10-15', to: '2026-10-21' });
    expect(saveBlob.mock.calls[0]![1]).toBe('weekdays.xlsx');
  });

  it('puts format and compare on the right endpoint', () => {
    expect(exportParams({ report: 'branches', format: 'csv', compare: 'previous_year', from: 'a', to: 'b', branch_id: 3 })).toEqual({
      path: '/v1/owner/reports/export',
      params: { from: 'a', to: 'b', format: 'csv', branch_id: 3, report: 'branches', compare: 'previous_year' },
    });
    expect(exportParams({ report: 'hourly', format: 'xlsx', compare: 'previous_period', from: 'a', to: 'b' })).toEqual({ path: '/v1/owner/reports/hourly/export', params: { from: 'a', to: 'b', format: 'xlsx' } });
    expect(exportParams({ report: 'quality', format: 'xlsx', compare: 'previous_period', from: 'a', to: 'b' }).params).not.toHaveProperty('compare');
  });
});
