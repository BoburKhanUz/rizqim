import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { json, meBody, mockFetch, ok, refusal, renderPage } from '@/test/helpers';
import type { StoreStatement } from '@/lib/api/finance';
import { storeCard } from './fixtures';
import { StoreCardView } from './StoreCardView';
import { INVARIANT_LABEL, periodProblem, statementMoney } from './statementModel';
import { DICTIONARIES } from '@/i18n';

const SP = ' '; // the DOM matchers collapse the non-breaking space the amounts use

const statement = (overrides: Partial<StoreStatement> = {}): StoreStatement => ({
  store: { id: 12, name: 'Lazzat Oshxona', legal_name: 'Lazzat MChJ', tax_number: '301234567', status: 'active' },
  period: { from: '2026-11-01', to: '2026-11-30', timezone: 'Asia/Tashkent', is_open: true, generated_at: '2026-12-01T09:00:00+05:00' },
  accounts: {
    wallet: {
      opening: '1250000.50',
      closing: '1380000.75',
      movement: '130000.25',
      rows_count: 4,
      lines: [
        { key: 'wallet_collected', label: 'RIZQIM orqali kelgan pul (hamyonga)', amount: '200000.00', count: 3 },
        { key: 'wallet_commission', label: 'Komissiya (hamyondan)', amount: '-69999.75', count: 1 },
      ],
    },
    debt: {
      opening: '10.10',
      closing: '20.20',
      movement: '10.10',
      rows_count: 2,
      lines: [{ key: 'debt_commission', label: 'Komissiya (qarzga)', amount: '10.10', count: 2 }],
    },
  },
  summary: [{ key: 'commission', label: 'Komissiya', amount: '69999.75', net_effect: '-80109.85' }],
  net: { opening: '1249990.40', closing: '1379980.55', change: '129990.15' },
  info: {
    delivered_count: 7,
    revenue: '987654.32',
    platform_collected: '600000.00',
    store_collected: '387654.32',
    by_method: [{ method: 'click', collected_by: 'platform', count: 4, amount: '600000.00' }],
    discounts: '1000.00',
    delivery_fees: '2000.00',
    partially_refunded: '0.00',
  },
  checks: { balanced: true },
  platform: { referral_bonus: { amount: '15000.00', count: 3 } },
  ...overrides,
});

const VIEW = ['stores.view', 'finance.view'].map((name) => `admin.${name}`);
const EXPORT = [...VIEW, 'admin.export'];

async function open(routes: Parameters<typeof mockFetch>[0] = {}, permissions = EXPORT) {
  const mocks = mockFetch({
    'GET /auth/me': () => json(meBody({ permissions })),
    'GET /stores/12': () => ok(storeCard()),
    'GET /finance/stores/12/statement': () => ok(statement()),
    ...routes,
  });
  renderPage(<StoreCardView id={12} />);
  const user = userEvent.setup();
  await screen.findByRole('heading', { name: 'Lazzat Oshxona', level: 1 });
  await user.click(await screen.findByRole('tab', { name: 'Davr akti' }));
  return { mocks, user };
}

afterEach(() => vi.unstubAllGlobals());

describe('Davr akti tab', () => {
  it('shows the blocks with the amounts exactly as the backend wrote them', async () => {
    const { mocks } = await open();
    expect(await screen.findByTestId('statement-wallet-opening')).toHaveTextContent(`1${SP}250${SP}000,50${SP}so'm`);
    expect(screen.getByTestId('statement-wallet-closing')).toHaveTextContent(`1${SP}380${SP}000,75${SP}so'm`);
    expect(screen.getByTestId('statement-wallet-movement')).toHaveTextContent(`130${SP}000,25${SP}so'm`);
    expect(screen.getByTestId('statement-wallet-wallet_commission')).toHaveTextContent(`-69${SP}999,75${SP}so'm`);
    expect(screen.getByTestId('statement-debt-opening')).toHaveTextContent(`10,10${SP}so'm`);
    expect(screen.getByTestId('summary-commission')).toHaveTextContent(`69${SP}999,75${SP}so'm`);
    expect(screen.getByTestId('summary-effect-commission')).toHaveTextContent(`-80${SP}109,85${SP}so'm`);
    expect(screen.getByTestId('statement-net')).toHaveTextContent(`1${SP}379${SP}980,55${SP}so'm`);
    // Header, the open-period mark and the info block
    expect(screen.getAllByRole('heading', { name: 'Lazzat Oshxona' }).length).toBeGreaterThan(1);
    expect(screen.getByText('Lazzat MChJ')).toBeInTheDocument();
    expect(screen.getAllByText('Faol').length).toBeGreaterThan(1);
    expect(screen.getByText('Yopilmagan')).toBeInTheDocument();
    expect(within(screen.getByTestId('statement-info')).getByText(`987${SP}654,32${SP}so'm`)).toBeInTheDocument();
    expect(screen.getByText('click')).toBeInTheDocument();
    expect(mocks.calls.find((call) => call.path === '/finance/stores/12/statement')?.query.get('from')).toMatch(/^\d{4}-\d{2}-01$/);
  });

  it('shows the platform referral bonus (amount and count)', async () => {
    await open();
    const block = await screen.findByTestId('statement-referral');
    expect(block).toHaveTextContent(`15${SP}000,00${SP}so'm`);
    expect(block).toHaveTextContent('3 ta bonus');
  });

  it('on 409 statement_unbalanced shows the diagnostics table with Uzbek labels and no amounts', async () => {
    await open({
      'GET /finance/stores/12/statement': () =>
        refusal(409, 'Akt vaqtincha tayyor emas', {
          reason: 'statement_unbalanced',
          diagnostics: [
            { invariant: 'chain', account: 'wallet', row_id: 4412, detail: '1 row(s) do not start at the balance the previous row ended at' },
            { invariant: 'pre_ledger_balance', account: 'debt', row_id: null, detail: 'the first row <b>x</b>' },
            { invariant: 'something_new', account: null, row_id: 9, detail: '' },
          ],
        }),
    });
    const table = await screen.findByRole('table', { name: 'Buzilgan tekshiruvlar' });
    expect(within(table).getByText(DICTIONARIES.uz[INVARIANT_LABEL.chain!])).toBeInTheDocument();
    expect(within(table).getByText(DICTIONARIES.uz[INVARIANT_LABEL.pre_ledger_balance!])).toBeInTheDocument();
    expect(within(table).getByText('4412')).toBeInTheDocument();
    expect(within(table).getByText('Hamyon')).toBeInTheDocument();
    expect(within(table).getByText('Qarz')).toBeInTheDocument();
    // An unknown kind falls back to its raw code; markup in a detail is plain text
    expect(within(table).getAllByText('something_new').length).toBeGreaterThan(0);
    expect(within(table).getByText('the first row <b>x</b>')).toBeInTheDocument();
    expect(screen.queryByTestId('statement-wallet')).toBeNull();
    expect(screen.getByText('Akt vaqtincha tayyor emas')).toBeInTheDocument();
  });

  it('has an Uzbek label for every invariant the backend can name', () => {
    for (const code of ['balance', 'partition', 'chain', 'amount', 'netting_mirror', 'live_balance', 'pre_ledger_balance', 'chronology', 'net', 'balance_without_rows', 'null_created_at', 'created_at_backwards']) {
      expect(INVARIANT_LABEL[code], code).toBeDefined();
    }
  });

  it('hides the file buttons without the export capability, and downloads with it', async () => {
    const first = await open({}, VIEW);
    await screen.findByTestId('statement-wallet');
    expect(screen.queryByRole('button', { name: 'CSV yuklab olish' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Excel yuklab olish' })).toBeNull();
    expect(first.mocks.calls.some((call) => call.path.endsWith('/export'))).toBe(false);
  });

  it('asks for the CSV file of the period with the export capability', async () => {
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() }));
    const { mocks, user } = await open({
      'GET /finance/stores/12/statement/export': () => new Response('a;b', { status: 200, headers: { 'Content-Type': 'text/csv', 'Content-Disposition': 'attachment; filename=rizqim_akt_12.csv' } }),
    });
    await screen.findByTestId('statement-wallet');
    await user.click(screen.getByRole('button', { name: 'CSV yuklab olish' }));
    await waitFor(() => expect(screen.getByRole('status')).toHaveTextContent('rizqim_akt_12.csv'));
    const call = mocks.calls.find((item) => item.path === '/finance/stores/12/statement/export');
    expect(call?.query.get('format')).toBe('csv');
    expect(screen.getByRole('button', { name: 'Excel yuklab olish' })).toBeInTheDocument();
  });

  it('hides the tab from a member without finance.view', async () => {
    mockFetch({ 'GET /auth/me': () => json(meBody({ permissions: ['admin.stores.view'] })), 'GET /stores/12': () => ok(storeCard()) });
    renderPage(<StoreCardView id={12} />);
    await screen.findByRole('heading', { name: 'Lazzat Oshxona', level: 1 });
    expect(screen.queryByRole('tab', { name: 'Davr akti' })).toBeNull();
  });
});

const NB = '\u00A0';

describe('statement model', () => {
  it('formats without a number round-trip', () => {
    expect(statementMoney('12345678901234567890.05')).toBe(`12${NB}345${NB}678${NB}901${NB}234${NB}567${NB}890,05${NB}so'm`);
    expect(statementMoney('0.00')).toBe(`0,00${NB}so'm`);
    expect(statementMoney('-5.10')).toBe(`-5,10${NB}so'm`);
  });

  it('checks the period like the backend', () => {
    expect(periodProblem('2026-11-01', '2026-11-30', '2026-12-01')).toBeNull();
    expect(periodProblem('2026-11-30', '2026-11-01', '2026-12-01')).toBe('order');
    expect(periodProblem('2026-12-02', '2026-12-03', '2026-12-01')).toBe('future');
    expect(periodProblem('2025-11-30', '2026-12-01', '2026-12-01')).toBe('long');
    expect(periodProblem('2025-11-30', '2026-11-30', '2026-12-01')).toBeNull();
    expect(periodProblem('', '2026-11-30')).toBe('invalid');
  });
});
