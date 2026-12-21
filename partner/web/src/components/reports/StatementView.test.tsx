import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { ok, todayAnalytics } from './fixtures';
import { formatDecimal, isZeroDecimal, resolveStatementPeriod, statementPeriodProblem } from './statementApi';
import { StatementPrint } from './StatementPrint';
import { StatementView } from './StatementView';

let search = 'from=2026-09-01&to=2026-09-30';
vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }), useSearchParams: () => new URLSearchParams(search) }));
const saveBlob = vi.hoisted(() => vi.fn());
vi.mock('./download', () => ({ saveBlob }));

beforeEach(() => setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } }));
afterEach(() => {
  setSession(null);
  saveBlob.mockReset();
  search = 'from=2026-09-01&to=2026-09-30';
});

const line = (key: string, label: string, amount: string, count: number) => ({ key, label, amount, count });
const statement = {
  store: { id: 1, name: 'Osh markazi', legal_name: 'Osh Markazi MChJ', tax_number: '301234567' },
  period: { from: '2026-09-01', to: '2026-09-30', timezone: 'Asia/Tashkent', is_open: false, generated_at: '2026-10-21T08:00:00+05:00' },
  accounts: {
    wallet: {
      opening: '1250000.50',
      closing: '2000000.75',
      movement: '750000.25',
      rows_count: 12,
      lines: [
        line('wallet_collected', "RIZQIM yig'gan pul", '1000000.00', 8),
        line('wallet_commission', 'Komissiya', '-249999.75', 4),
        line('wallet_payouts', "Restoranga o'tkazilgan pul", '0.00', 0),
      ],
    },
    debt: {
      opening: '100000.00',
      closing: '100000.00',
      movement: '0.00',
      rows_count: 0,
      lines: [line('debt_commission', 'Komissiya (qarz)', '0.00', 0), line('debt_subscriptions', 'Obuna', '0.00', 0)],
    },
  },
  summary: [{ key: 'commission', label: 'Komissiya', amount: '-249999.75', net_effect: '-249999.75' }],
  net: { opening: '1150000.50', closing: '1900000.75', change: '750000.25' },
  info: {
    delivered_count: 40,
    revenue: '3500000.00',
    platform_collected: '1000000.00',
    store_collected: '2500000.00',
    by_method: [{ method: 'cash', collected_by: 'store', count: 25, amount: '2500000.00' }],
    discounts: '12000.00',
    delivery_fees: '30000.00',
    partially_refunded: '0.00',
  },
  checks: { balanced: true },
};

const routes = (over: Record<string, (request: Request) => Response | Promise<Response>> = {}) => ({
  'GET /api/v1/owner/analytics': () => json(ok(todayAnalytics)),
  'GET /api/v1/owner/finance/statement': () => json(ok(statement)),
  ...over,
});

const callsTo = (calls: Request[], path: string) => calls.filter((call) => new URL(call.url).pathname === `/api/v1${path}`);
const params = (request: Request) => Object.fromEntries(new URL(request.url).searchParams);

describe('statement helpers', () => {
  it('groups digits from the string without touching them', () => {
    expect(formatDecimal('1250000.50', 'uz')).toBe("1 250 000,50 so'm");
    expect(formatDecimal('-249999.75', 'en')).toBe('-249,999.75 UZS');
    expect(formatDecimal('0.05', 'ru', false)).toBe('0,05');
    expect(formatDecimal('90071992547409930.01', 'uz', false)).toBe('90 071 992 547 409 930,01');
    expect(formatDecimal('n/a', 'uz')).toBe('n/a');
  });

  it('knows a zero string', () => {
    expect(isZeroDecimal('0.00')).toBe(true);
    expect(isZeroDecimal('-0.00')).toBe(true);
    expect(isZeroDecimal('0.01')).toBe(false);
  });

  it('resolves whole months from the store day and checks the limits', () => {
    expect(resolveStatementPeriod('lastMonth', '2026-10-21', {})).toEqual({ from: '2026-09-01', to: '2026-09-30' });
    expect(resolveStatementPeriod('lastMonth', '2026-01-05', {})).toEqual({ from: '2025-12-01', to: '2025-12-31' });
    expect(resolveStatementPeriod('last3', '2026-10-21', {})).toEqual({ from: '2026-07-01', to: '2026-09-30' });
    expect(resolveStatementPeriod('thisMonth', '2026-10-21', {})).toEqual({ from: '2026-10-01', to: '2026-10-21' });
    expect(statementPeriodProblem({ from: '2025-01-01', to: '2026-10-01' }, '2026-10-21')).toBe('too_long');
    expect(statementPeriodProblem({ from: '2026-10-22', to: '2026-10-23' }, '2026-10-21')).toBe('future');
    expect(statementPeriodProblem({ from: '2026-10-02', to: '2026-10-01' }, '2026-10-21')).toBe('reversed');
  });
});

describe('StatementView', () => {
  it('asks for the last full month and shows the server strings unchanged', async () => {
    const { calls } = mockFetch(routes());
    renderPage(<StatementView />);

    expect(await screen.findByText('Osh markazi')).toBeInTheDocument();
    expect(screen.getByText('Osh Markazi MChJ')).toBeInTheDocument();
    expect(screen.getByText('301234567')).toBeInTheDocument();
    expect(screen.getByText('Asia/Tashkent')).toBeInTheDocument();
    expect(params(callsTo(calls, '/owner/finance/statement')[0]!)).toEqual({ from: '2026-09-01', to: '2026-09-30' });

    const wallet = within(screen.getByRole('table', { name: /^Hamyon/ }));
    expect(wallet.getByText("1 250 000,50 so'm")).toBeInTheDocument();
    expect(wallet.getByText("2 000 000,75 so'm")).toBeInTheDocument();
    expect(wallet.getByText("-249 999,75 so'm")).toBeInTheDocument();
    const net = screen.getByText('Sof holat (hamyon − qarz)').closest('section')!;
    expect(within(net).getByText("1 900 000,75 so'm")).toBeInTheDocument();
    expect(screen.getByText("ma'lumot uchun; rasmiy solishtirma dalolatnoma emas")).toBeInTheDocument();
    expect(screen.queryByText('yopilmagan')).not.toBeInTheDocument();
  });

  it('hides zero lines until asked', async () => {
    mockFetch(routes());
    renderPage(<StatementView />);
    await screen.findByText('Osh markazi');

    expect(screen.queryByText("Restoranga o'tkazilgan pul")).not.toBeInTheDocument();
    expect(screen.queryByText('Obuna')).not.toBeInTheDocument();
    await userEvent.click(screen.getByLabelText("nollarni ko'rsatish"));
    expect(screen.getByText("Restoranga o'tkazilgan pul")).toBeInTheDocument();
    expect(screen.getByText('Obuna')).toBeInTheDocument();
  });

  it('marks an open period', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/finance/statement': () => json(ok({ ...statement, period: { ...statement.period, is_open: true } })) }));
    renderPage(<StatementView />);
    expect(await screen.findByText('yopilmagan')).toBeInTheDocument();
  });

  it('the info block says it is not money lines', async () => {
    mockFetch(routes());
    renderPage(<StatementView />);
    const info = (await screen.findByRole('region', { name: "Ma'lumot uchun" })) as HTMLElement;
    expect(within(info).getByText(/pul qatorlari emas/)).toBeInTheDocument();
    expect(within(info).getByText("3 500 000,00 so'm")).toBeInTheDocument();
    expect(within(info).getByText('40')).toBeInTheDocument();
  });

  it('409 statement_unbalanced shows a calm message and no figures', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/finance/statement': () => json({ success: false, message: 'x', data: { reason: 'statement_unbalanced' } }, 409) }));
    renderPage(<StatementView />);
    expect(await screen.findByText("Bu davr uchun akt tayyorlanmadi: hisob yozuvlarida nomuvofiqlik bor. RIZQIM jamoasi xabardor qilindi.")).toBeInTheDocument();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
    expect(screen.queryByText(/so'm/)).not.toBeInTheDocument();
  });

  it('403 store_wide_report says the statement is for the whole restaurant', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/finance/statement': () => json({ success: false, message: 'x', data: { reason: 'store_wide_report' } }, 403) }));
    renderPage(<StatementView />);
    expect(await screen.findByText(/Davr akti faqat butun ovqatxona uchun/)).toBeInTheDocument();
  });

  it('a custom period longer than 366 days is not sent', async () => {
    const { calls } = mockFetch(routes());
    renderPage(<StatementView />);
    await screen.findByText('Osh markazi');
    await userEvent.click(screen.getByRole('button', { name: 'Boshqa davr' }));
    const from = screen.getByLabelText('Boshlanishi');
    const to = screen.getByLabelText('Tugashi');
    await userEvent.clear(from);
    await userEvent.type(from, '2025-01-01');
    await userEvent.clear(to);
    await userEvent.type(to, '2026-09-30');
    expect(await screen.findByText(/ko'pi bilan 366 kun/)).toBeInTheDocument();
    expect(callsTo(calls, '/owner/finance/statement').every((call) => params(call).from !== '2025-01-01')).toBe(true);
  });

  it('a 422 from the server shows its field message', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/finance/statement': () => json({ success: false, message: 'Xato', errors: { to: ['Davr juda uzun.'] } }, 422) }));
    renderPage(<StatementView />);
    expect(await screen.findByText('Davr juda uzun.')).toBeInTheDocument();
  });

  it('downloads CSV and XLSX with the format in the URL', async () => {
    const { calls } = mockFetch(
      routes({
        'GET /api/v1/owner/finance/statement/export': (request) =>
          new Response('file', { status: 200, headers: { 'Content-Disposition': `attachment; filename="akt.${new URL(request.url).searchParams.get('format')}"` } }),
      }),
    );
    renderPage(<StatementView />);
    await screen.findByText('Osh markazi');

    await userEvent.click(screen.getByRole('button', { name: 'CSV' }));
    await waitFor(() => expect(saveBlob).toHaveBeenCalledTimes(1));
    expect(saveBlob.mock.calls[0]![1]).toBe('akt.csv');
    await userEvent.click(screen.getByRole('button', { name: 'XLSX' }));
    await waitFor(() => expect(saveBlob).toHaveBeenCalledTimes(2));

    const exports = callsTo(calls, '/owner/finance/statement/export');
    expect(exports.map(params)).toEqual([
      { from: '2026-09-01', to: '2026-09-30', format: 'csv' },
      { from: '2026-09-01', to: '2026-09-30', format: 'xlsx' },
    ]);
  });

  it('too_many_rows on export is explained', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/finance/statement/export': () => json({ success: false, message: 'x', data: { reason: 'too_many_rows', limit: 100000 } }, 422) }));
    renderPage(<StatementView />);
    await screen.findByText('Osh markazi');
    await userEvent.click(screen.getByRole('button', { name: 'XLSX' }));
    expect(await screen.findByText(/ko'pi bilan 100\s?000 ta yozuv/)).toBeInTheDocument();
    expect(saveBlob).not.toHaveBeenCalled();
  });
});

describe('StatementPrint', () => {
  it('renders the same statement with a print button and the footer', async () => {
    const print = vi.fn();
    vi.stubGlobal('print', print);
    const { calls } = mockFetch(routes());
    renderPage(<StatementPrint />);

    expect(await screen.findByText('Osh markazi')).toBeInTheDocument();
    expect(screen.getByText("2 000 000,75 so'm")).toBeInTheDocument();
    expect(screen.getByText("ma'lumot uchun; rasmiy solishtirma dalolatnoma emas")).toBeInTheDocument();
    expect(params(callsTo(calls, '/owner/finance/statement')[0]!)).toEqual({ from: '2026-09-01', to: '2026-09-30' });
    await userEvent.click(screen.getByRole('button', { name: 'Chop etish' }));
    expect(print).toHaveBeenCalledTimes(1);
    vi.unstubAllGlobals();
  });

  it('asks for a period when the link has none', async () => {
    search = '';
    const { calls } = mockFetch(routes());
    renderPage(<StatementPrint />);
    expect(await screen.findByText('Davrni tanlang.')).toBeInTheDocument();
    expect(callsTo(calls, '/owner/finance/statement')).toHaveLength(0);
  });
});
