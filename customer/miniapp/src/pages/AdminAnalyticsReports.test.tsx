import { QueryClient, QueryClientProvider, focusManager } from '@tanstack/react-query';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { formatMoney } from '../lib/format';
import { useLanguageStore } from '../store/languageStore';
import { makeAnalytics } from '../test/factories';
import { reply, stubStaffApi, success, type FakeCall } from '../test/staffFetch';
import type { OwnerAnalytics } from '../types';
import AdminAnalytics from './AdminAnalytics';
import AdminReports from './AdminReports';

// The owner's analytics and reports screens read the server's aggregates: one request per screen open and per timeframe,
// never a page-by-page walk through the orders

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

let fakeCalls: FakeCall[];
let answer: (call: FakeCall) => unknown;
const CUSTOMERS = '/owner/reports/customers';
// The margin card asks who is signed in (OwnerProfitCard.test.tsx); these tests are about the reports' requests
const calls = () => fakeCalls.filter((call) => call.path !== CUSTOMERS && call.path !== '/me/permissions').map((call) => ({ url: call.path, params: call.query }));
const customerCalls = () => fakeCalls.filter((call) => call.path === CUSTOMERS).map((call) => call.query);
// The customers block of the reports page: the server's answer (a `top` is always ignored by the screen)
let customersAnswer: unknown;
const customersData = (over: Record<string, unknown> = {}, summary: Record<string, unknown> = {}) =>
  success({
    collecting: true,
    computed_at: '2026-10-18T02:00:00+05:00',
    summary: { active: 8, new: 5, returning: 3, repeat_rate: '37.5', delivered_orders: 12, frequency: '1.50', revenue: '130000.00', new_revenue: '80000.00', returning_revenue: '50000.00', partially_refunded: '0.00', ...summary },
    top: [{ key: 'c0123456789a', name: 'Aziz R.', phone: '+998 ** *** 12 34', orders: 4, revenue: '1.00', last_order_on: '2026-10-01' }],
    ...over,
  });

let client: QueryClient;

const settle = (ms = 0) => act(() => vi.advanceTimersByTimeAsync(ms));
const uzs = (value: number) => formatMoney(value, 'uz').replace(/\s+/g, ' ');

function serve(analytics: OwnerAnalytics | ((params?: Record<string, string>) => OwnerAnalytics)) {
  answer = (call) => (call.path === CUSTOMERS ? customersAnswer : success(typeof analytics === 'function' ? analytics(call.query) : analytics));
}

async function renderScreen(Screen: () => React.JSX.Element) {
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <Screen />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await settle();
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'setInterval', 'clearInterval', 'Date'] });
  vi.setSystemTime(new Date(2026, 9, 18, 12, 0, 0));
  useLanguageStore.setState({ language: 'uz' });
  client = new QueryClient();
  ({ calls: fakeCalls } = stubStaffApi((call) => answer(call)));
  answer = () => reply(500);
  customersAnswer = customersData();
  vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
  client.clear();
  focusManager.setFocused(undefined);
  vi.useRealTimers();
});

describe('AdminAnalytics', () => {
  it('opens with one request and shows the server figures', async () => {
    serve(makeAnalytics());

    await renderScreen(AdminAnalytics);

    expect(calls()).toEqual([{ url: '/owner/analytics', params: { period: 'today' } }]);
    expect(screen.getByText(uzs(130000))).toBeInTheDocument();
    expect(screen.getByText('3 ta muvaffaqiyatli buyurtmadan')).toBeInTheDocument();
    // 150 s of kitchen time is 3 whole minutes, 1500 s of delivery 25
    expect(screen.getByText('3m')).toBeInTheDocument();
    expect(screen.getByText('25m')).toBeInTheDocument();
    // Cash and online (everything that is not cash)
    expect(screen.getByText(uzs(90000))).toBeInTheDocument();
    expect(screen.getByText(uzs(40000))).toBeInTheDocument();
    // The rankings
    const products = screen.getByRole('region', { name: "Eng ko'p sotilganlar" });
    expect(within(products).getByText('Cheeseburger')).toBeInTheDocument();
    expect(within(products).getByText('5 ta')).toBeInTheDocument();
    const couriers = screen.getByRole('region', { name: 'Kuryerlar reytingi' });
    expect(within(couriers).getByText('Sardor')).toBeInTheDocument();
    expect(within(couriers).getByText('2 ta buyurtma')).toBeInTheDocument();
  });

  it('leads to the reports page (the CSV export lives there)', async () => {
    serve(makeAnalytics());
    render(
      <QueryClientProvider client={client}>
        <MemoryRouter initialEntries={['/admin/analytics']}>
          <Routes>
            <Route path="/admin/analytics" element={<AdminAnalytics />} />
            <Route path="/admin/reports" element={<p>Hisobotlar sahifasi</p>} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>,
    );
    await settle();
    fireEvent.click(screen.getByRole('button', { name: 'Hisobotlar va eksport' }));
    await settle();
    expect(screen.getByText('Hisobotlar sahifasi')).toBeInTheDocument();
  });

  it('never talks about a partial period or truncated orders: the server counts them all', async () => {
    serve(makeAnalytics());

    await renderScreen(AdminAnalytics);

    expect(screen.queryByRole('status')).not.toBeInTheDocument();
    expect(calls().every((call) => call.url === '/owner/analytics')).toBe(true);
  });

  it('asks for the new period with one request when the timeframe changes', async () => {
    serve((params) => makeAnalytics({ summary: { ...makeAnalytics().summary, revenue: params?.period === 'year' ? 9_000_000 : 130000 } }));
    await renderScreen(AdminAnalytics);

    fireEvent.click(screen.getByRole('button', { name: 'Yil' }));
    await settle();

    expect(calls().map((call) => call.params?.period)).toEqual(['today', 'year']);
    expect(screen.getByText(uzs(9_000_000))).toBeInTheDocument();
  });

  it('shows the top three of the rankings', async () => {
    serve(
      makeAnalytics({
        top_products: ['A', 'B', 'C', 'D', 'E'].map((name, i) => ({ name: `Taom ${name}`, quantity: 10 - i, revenue: 1000 })),
      }),
    );

    await renderScreen(AdminAnalytics);

    expect(screen.getByText('Taom C')).toBeInTheDocument();
    expect(screen.queryByText('Taom D')).not.toBeInTheDocument();
  });

  it('shows dashes while nothing was timed, and zeros for a quiet day', async () => {
    serve(
      makeAnalytics({
        summary: { orders_count: 0, delivered_count: 0, canceled_count: 0, refunded_count: 0, active_count: 0, revenue: 0, average_check: 0 },
        by_payment_method: [],
        top_products: [],
        couriers: [],
        times: { average_prep_seconds: null, average_delivery_seconds: null },
      }),
    );

    await renderScreen(AdminAnalytics);

    expect(screen.getAllByText('--')).toHaveLength(2);
    expect(screen.getByText('Sotuvlar mavjud emas')).toBeInTheDocument();
    expect(screen.getByText(uzs(0), { selector: 'p' })).toBeInTheDocument();
  });

  it('shows an error with a retry when there is nothing to show, and recovers', async () => {
    answer = () => reply(500);
    await renderScreen(AdminAnalytics);
    await settle(5_000);
    expect(screen.getByRole('alert')).toBeInTheDocument();

    serve(makeAnalytics());
    fireEvent.click(screen.getByRole('button', { name: 'Qayta urinish' }));
    await settle();

    expect(screen.getByText(uzs(130000))).toBeInTheDocument();
  });

  it('refreshes once a minute', async () => {
    serve(makeAnalytics());
    await renderScreen(AdminAnalytics);

    await settle(5 * 60_000);

    expect(fakeCalls.filter((call) => call.path !== '/me/permissions')).toHaveLength(6);
  });
});

describe('AdminReports', () => {
  it('opens with one request and shows the counts and the success rate', async () => {
    serve(makeAnalytics());

    await renderScreen(AdminReports);

    expect(calls()).toEqual([{ url: '/owner/analytics', params: { period: 'today' } }]);
    expect(screen.getByText(uzs(130000))).toBeInTheDocument();
    expect(screen.getByText('3 ta')).toBeInTheDocument(); // delivered
    expect(screen.getByText('2 ta')).toBeInTheDocument(); // canceled
    expect(screen.getByText('50%')).toBeInTheDocument(); // 3 of 6
  });

  it('reads a custom period from the chosen days, and does not ask for one that is too long or reversed', async () => {
    serve(makeAnalytics());
    await renderScreen(AdminReports);
    fireEvent.click(screen.getByRole('button', { name: 'Davr' }));
    await settle();

    // The default custom period is today
    expect(calls().at(-1)).toEqual({ url: '/owner/analytics', params: { period: 'custom', from: '2026-10-18', to: '2026-10-18' } });
    const before = fakeCalls.length;

    fireEvent.change(screen.getByLabelText('Boshlanish sanasi'), { target: { value: '2026-01-01' } });
    await settle();
    expect(fakeCalls).toHaveLength(before); // 291 days
    expect(screen.getByRole('alert')).toHaveTextContent("Davr ko'pi bilan 93 kun bo'lishi mumkin.");

    fireEvent.change(screen.getByLabelText('Boshlanish sanasi'), { target: { value: '2026-10-10' } });
    await settle();
    expect(calls().at(-1)).toEqual({ url: '/owner/analytics', params: { period: 'custom', from: '2026-10-10', to: '2026-10-18' } });
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  it('uses the local day for the default dates', async () => {
    vi.setSystemTime(new Date(2026, 9, 18, 1, 0, 0)); // 01:00 local: the UTC date can be the day before
    serve(makeAnalytics());
    await renderScreen(AdminReports);

    fireEvent.click(screen.getByRole('button', { name: 'Davr' }));
    await settle();

    expect(screen.getByLabelText('Boshlanish sanasi')).toHaveValue('2026-10-18');
    expect(screen.getByLabelText('Tugash sanasi')).toHaveValue('2026-10-18');
  });
});

describe('AdminReports: Mijozlar block', () => {
  it('asks for the period the page shows and renders new, returning and the repeat rate, never the list', async () => {
    serve(makeAnalytics());
    await renderScreen(AdminReports);
    await settle(50); // the customers request follows the page's own figures

    expect(customerCalls()).toEqual([{ from: '2026-10-18', to: '2026-10-18' }]);
    const block = screen.getByRole('region', { name: 'Mijozlar' });
    expect(within(block).getByTestId('customers-new')).toHaveTextContent('5');
    expect(within(block).getByTestId('customers-returning')).toHaveTextContent('3');
    expect(within(block).getByTestId('customers-repeat')).toHaveTextContent('37,5%');
    expect(screen.queryByText('Aziz R.')).not.toBeInTheDocument();
    expect(screen.queryByText(/\*\*\*/)).toBeNull();
    // `top` (names, phones) never reaches the query cache
    const cached = client.getQueryCache().findAll({ queryKey: ['owner', 'customers'] }).filter((q) => q.state.data !== undefined);
    expect(cached).toHaveLength(1);
    expect(cached[0].state.data).not.toHaveProperty('top');
    expect(JSON.stringify(cached[0].state.data)).not.toMatch(/Aziz|998/);
  });

  it('follows a custom period and does not ask while the range is invalid or reversed', async () => {
    serve((p) => makeAnalytics({ period: { ...makeAnalytics().period, from: p?.from ?? '2026-10-18', to: p?.to ?? '2026-10-18' } }));
    await renderScreen(AdminReports);
    await settle(50);
    fireEvent.click(screen.getByRole('button', { name: 'Davr' }));
    await settle(50);
    fireEvent.change(screen.getByLabelText('Boshlanish sanasi'), { target: { value: '2026-10-10' } });
    await settle(50);
    expect(customerCalls().at(-1)).toEqual({ from: '2026-10-10', to: '2026-10-18' });

    const before = customerCalls().length;
    fireEvent.change(screen.getByLabelText('Boshlanish sanasi'), { target: { value: '2026-01-01' } }); // too long
    await settle(50);
    fireEvent.change(screen.getByLabelText('Tugash sanasi'), { target: { value: '' } });
    await settle(50);
    expect(customerCalls()).toHaveLength(before);
  });

  it('shows a calm line, not dashes, when there were no customers in the period', async () => {
    customersAnswer = customersData({}, { new: 0, returning: 0, repeat_rate: null, active: 0 });
    serve(makeAnalytics());
    await renderScreen(AdminReports);
    await settle(50);
    const block = screen.getByRole('region', { name: 'Mijozlar' });
    expect(within(block).getByText("Bu davrda mijoz yo'q")).toBeInTheDocument();
    expect(within(block).queryByText(/ma'lumot yo'q/)).not.toBeInTheDocument();
  });

  it('shows a skeleton while the figures load', async () => {
    customersAnswer = new Promise(() => {});
    serve(makeAnalytics());
    await renderScreen(AdminReports);
    await settle(50);
    const block = screen.getByRole('region', { name: 'Mijozlar' });
    expect(within(block).getByTestId('customers-new').querySelector('[aria-hidden="true"]')).not.toBeNull();
  });

  it('renders in Russian with the same figures', async () => {
    useLanguageStore.setState({ language: 'ru' });
    serve(makeAnalytics());
    await renderScreen(AdminReports);
    await settle(50);
    const block = screen.getByRole('region', { name: 'Клиенты' });
    expect(within(block).getByTestId('customers-repeat')).toHaveTextContent('37,5%');
    expect(within(block).getByText('Новые')).toBeInTheDocument();
  });

  it('a failed request shows the retry inside the block; revenue and the export stay', async () => {
    customersAnswer = reply(500);
    serve(makeAnalytics());
    await renderScreen(AdminReports);
    await settle(10000);
    const block = screen.getByRole('region', { name: 'Mijozlar' });
    expect(within(block).getByRole('button')).toBeInTheDocument();
    expect(screen.getByText(uzs(130000))).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Excelni Telegramga yuborish' })).toBeInTheDocument();
  });

  it('hides the block with the note for a PIN session (staff_session_not_allowed)', async () => {
    customersAnswer = reply(403, { success: false, message: 'Forbidden', data: { reason: 'staff_session_not_allowed' } });
    serve(makeAnalytics());
    await renderScreen(AdminReports);
    await settle(5000);
    const block = screen.getByRole('region', { name: 'Mijozlar' });
    expect(within(block).getByText(/butun restoran bo'yicha/)).toBeInTheDocument();
    expect(within(block).queryByTestId('customers-new')).not.toBeInTheDocument();
  });

  it('shows a dash with a hint for a figure that is not counted, never a zero', async () => {
    customersAnswer = customersData({ computed_at: null }, { new: null, returning: null, repeat_rate: null });
    serve(makeAnalytics());
    await renderScreen(AdminReports);
    await settle(50); // the customers request follows the page's own figures

    const block = screen.getByRole('region', { name: 'Mijozlar' });
    for (const id of ['customers-new', 'customers-returning', 'customers-repeat']) {
      expect(within(block).getByTestId(id)).toHaveTextContent('—');
      expect(within(block).getByTestId(id)).not.toHaveTextContent('0');
    }
    expect(within(block).getAllByRole('img', { name: 'Hali hisoblanmagan' })).toHaveLength(3);
    expect(within(block).getByText("«—» — ma'lumot yo'q yoki hali hisoblanmagan")).toBeInTheDocument();
  });

  it('says calmly that statistics are not being collected, with no figures', async () => {
    customersAnswer = customersData({ collecting: false });
    serve(makeAnalytics());
    await renderScreen(AdminReports);
    await settle(50); // the customers request follows the page's own figures

    const block = screen.getByRole('region', { name: 'Mijozlar' });
    expect(within(block).getByText("Statistika hali yig'ilmayapti")).toBeInTheDocument();
    expect(within(block).queryByTestId('customers-new')).not.toBeInTheDocument();
    expect(within(block).queryByRole('alert')).not.toBeInTheDocument();
  });

  it('hides the figures with a short note for a branch-bound or PIN session (403)', async () => {
    customersAnswer = reply(403, { success: false, message: 'Forbidden', data: { reason: 'store_wide_report' } });
    serve(makeAnalytics());
    await renderScreen(AdminReports);
    await settle(50); // the customers request follows the page's own figures
    await settle(5000);

    const block = screen.getByRole('region', { name: 'Mijozlar' });
    expect(within(block).getByText(/butun restoran bo'yicha/)).toBeInTheDocument();
    expect(within(block).queryByTestId('customers-new')).not.toBeInTheDocument();
    expect(customerCalls()).toHaveLength(1); // a 403 is not retried
    // The rest of the page is unaffected
    expect(screen.getByText(uzs(130000))).toBeInTheDocument();
  });
});
