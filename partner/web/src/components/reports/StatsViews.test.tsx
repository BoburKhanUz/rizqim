import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { CustomersView } from './CustomersView';
import { FunnelView } from './FunnelView';
import { statsExportParams } from './statsApi';
import type { Permissions } from '../AuthProvider';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));
const saveBlob = vi.hoisted(() => vi.fn());
vi.mock('./download', () => ({ saveBlob }));
const access = vi.hoisted(() => ({ value: null as Permissions | null }));
vi.mock('../AuthProvider', () => ({ useAccess: () => access.value }));

beforeEach(() => setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } }));
afterEach(() => {
  setSession(null);
  saveBlob.mockReset();
  access.value = null;
});

const ok = (data: unknown) => ({ success: true, message: 'ok', data });
const refusal = (status: number, reason?: string, message = 'x') => json({ success: false, message, data: reason ? { reason } : [] }, status);
const period = { from: '2026-11-22', to: '2026-12-21', days: 30, timezone: 'Asia/Tashkent', basis: 'created_at' };
const TODAY = '2026-12-21';

const customers = (over: Record<string, unknown> = {}) => ({
  period,
  branch_id: null,
  collecting: true,
  computed_at: '2026-12-21T00:40:00+05:00',
  summary: { active: 40, new: 15, returning: 25, repeat_rate: '62.5', delivered_orders: 90, frequency: '2.25', revenue: '4500000.00', new_revenue: '1000000.00', returning_revenue: '3000000.00', partially_refunded: '0.00' },
  anonymous: { orders: 5, revenue: '500000.00' },
  months: [{ month: '2026-12', new: 15, returning: 25, active: 40, returned_30d: null, complete: false }],
  histogram: [
    { bucket: '1', customers: 20 },
    { bucket: '2', customers: 10 },
    { bucket: '3-4', customers: 7 },
    { bucket: '5-9', customers: 3 },
    { bucket: '10+', customers: 0 },
  ],
  top: [{ key: 'c0123456789a', name: 'Aziz R.', phone: '+998 90 *** ** 67', orders: 12, revenue: '900000.00', last_order_on: '2026-12-20' }],
  ...over,
});
const cohorts = (over: Record<string, unknown> = {}) => ({
  timezone: 'Asia/Tashkent',
  months: 6,
  collecting: true,
  computed_at: '2026-12-21T00:40:00+05:00',
  basis: 'created_at',
  cohorts: [{ cohort: '2026-11', customers: 10, retention: ['100.0', '40.0', null, null, null, null], orders: [10, 5, null, null, null, null], revenue: ['500000.00', '200000.00', null, null, null, null], ltv: ['50000.00', '70000.00', null, null, null, null] }],
  ...over,
});
const funnel = (over: Record<string, unknown> = {}) => ({
  period: { from: '2026-11-23', to: '2026-12-20', weeks: 4, timezone: 'Asia/Tashkent' },
  collecting: true,
  data_since: '2026-11-23',
  min_group: 5,
  suppressed_weeks: 2,
  steps: [
    { step: 'store_view', sessions: 200, of_previous: null, of_first: '100.0' },
    { step: 'add_to_cart', sessions: 100, of_previous: '50.0', of_first: '50.0' },
  ],
  weeks: [
    { week_start: '2026-11-23', shown: true, reason: null, sessions: 200, add_to_cart_sessions: 100, checkout_sessions: 50, order_sessions: 30, confirmed_sessions: 28, delivered_sessions: 25, orders_without_session: 3 },
    { week_start: '2026-11-30', shown: false, reason: 'below_minimum', sessions: null, add_to_cart_sessions: null, checkout_sessions: null, order_sessions: null, confirmed_sessions: null, delivered_sessions: null, orders_without_session: null },
    { week_start: '2026-12-14', shown: false, reason: 'not_finished', sessions: null, add_to_cart_sessions: null, checkout_sessions: null, order_sessions: null, confirmed_sessions: null, delivered_sessions: null, orders_without_session: null },
  ],
  ...over,
});
const menu = (over: Record<string, unknown> = {}) => ({
  period: { from: '2026-11-23', to: '2026-12-20', weeks: 4, timezone: 'Asia/Tashkent' },
  collecting: true,
  data_since: '2026-11-23',
  min_group: 5,
  suppressed_weeks: 2,
  products: [{ product_id: 1, name: 'Lavash', view_sessions: 80, add_to_cart_sessions: 40, ordered_quantity: 33.5, cart_rate: '50.0' }],
  ...over,
});

const customerRoutes = (over: Record<string, () => Response> = {}) => ({
  'GET /api/v1/owner/reports/customers': () => json(ok(customers())),
  'GET /api/v1/owner/reports/cohorts': () => json(ok(cohorts())),
  ...over,
});

describe('Mijozlar', () => {
  it('shows the figures, the cohort shading and the regulars', async () => {
    mockFetch(customerRoutes());
    renderPage(<CustomersView storeToday={TODAY} branchId={null} />);
    expect(await screen.findByText('Faol mijozlar')).toBeInTheDocument();
    expect(screen.getByText('62.5%')).toBeInTheDocument();
    expect(screen.getAllByTestId('month-bars')).toHaveLength(1);
    const cohort = await screen.findByTestId('cohorts');
    expect(within(cohort).getByText('100.0%')).toBeInTheDocument();
    expect(within(cohort).getByText('40.0%')).toBeInTheDocument();
    const shaded = [...cohort.querySelectorAll('td[data-level]')].map((cell) => Number(cell.getAttribute('data-level')));
    expect(shaded[0]).toBe(1);
    expect(shaded[1]).toBeGreaterThan(0.3);
    expect(shaded[2]).toBe(0);
    const top = screen.getByTestId('top-customers');
    expect(within(top).getByText('Aziz R.')).toBeInTheDocument();
    expect(within(top).getByText('+998 90 *** ** 67')).toBeInTheDocument();
  });

  it('shows "—" and a note, never 0, for a figure that is not counted yet', async () => {
    mockFetch(
      customerRoutes({
        'GET /api/v1/owner/reports/customers': () =>
          json(ok(customers({ computed_at: null, summary: { ...customers().summary, new: null, returning: null, repeat_rate: null, new_revenue: null, returning_revenue: null }, months: [{ month: '2026-12', new: null, returning: null, active: 4, returned_30d: null, complete: false }], top: [] }))),
      }),
    );
    renderPage(<CustomersView storeToday={TODAY} branchId={null} />);
    expect(await screen.findByTestId('not-computed')).toBeInTheDocument();
    expect(screen.getAllByTestId('not-counted').length).toBeGreaterThanOrEqual(6);
    expect(screen.getByText('Hali doimiy mijoz yo\'q.')).toBeInTheDocument();
  });

  it('hides the regulars when the list is null (one branch asked)', async () => {
    mockFetch(customerRoutes({ 'GET /api/v1/owner/reports/customers': () => json(ok(customers({ branch_id: 3, top: null }))) }));
    renderPage(<CustomersView storeToday={TODAY} branchId={3} />);
    expect(await screen.findByText('Faol mijozlar')).toBeInTheDocument();
    expect(screen.queryByTestId('top-customers')).not.toBeInTheDocument();
  });

  it('says statistics are not being collected, without an error and without zeros', async () => {
    mockFetch(
      customerRoutes({
        'GET /api/v1/owner/reports/customers': () => json(ok(customers({ collecting: false, computed_at: null, top: [] }))),
        'GET /api/v1/owner/reports/cohorts': () => json(ok(cohorts({ collecting: false, cohorts: [] }))),
      }),
    );
    renderPage(<CustomersView storeToday={TODAY} branchId={null} />);
    expect(await screen.findByText("Statistika hali yig'ilmayapti")).toBeInTheDocument();
    expect(screen.queryByText('Faol mijozlar')).not.toBeInTheDocument();
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  it('explains a branch-bound refusal of the cohorts instead of crashing', async () => {
    mockFetch(customerRoutes({ 'GET /api/v1/owner/reports/cohorts': () => refusal(403, 'store_wide_report') }));
    renderPage(<CustomersView storeToday={TODAY} branchId={null} />);
    expect(await screen.findByText(/butun restoran uchun/)).toBeInTheDocument();
    expect(await screen.findByText('Faol mijozlar')).toBeInTheDocument();
  });

  it('explains a PIN session refusal', async () => {
    mockFetch(customerRoutes({ 'GET /api/v1/owner/reports/customers': () => refusal(403, 'staff_session_not_allowed') }));
    renderPage(<CustomersView storeToday={TODAY} branchId={null} />);
    expect(await screen.findByText(/PIN bilan kirilganda/)).toBeInTheDocument();
  });

  it('downloads a file with the customers export query', async () => {
    const { calls } = mockFetch(customerRoutes({ 'GET /api/v1/owner/reports/export': () => new Response('a,b', { status: 200, headers: { 'Content-Type': 'text/csv' } }) }));
    renderPage(<CustomersView storeToday={TODAY} branchId={null} />);
    await screen.findByText('Faol mijozlar');
    await userEvent.click(screen.getByRole('button', { name: 'Mijozlar hisoboti CSV' }));
    await waitFor(() => expect(saveBlob).toHaveBeenCalled());
    const url = new URL(calls.find((call) => new URL(call.url).pathname.endsWith('/export'))!.url);
    expect(Object.fromEntries(url.searchParams)).toMatchObject({ report: 'customers', format: 'csv', from: '2026-11-22', to: '2026-12-21' });
  });
});

describe('Mijozlar: branch and cohort files', () => {
  it('sends the chosen branch to the customers query and to its export, and says what a branch means', async () => {
    const { calls } = mockFetch(customerRoutes({ 'GET /api/v1/owner/reports/customers': () => json(ok(customers({ branch_id: 3, top: null }))), 'GET /api/v1/owner/reports/export': () => new Response('a', { status: 200, headers: { 'Content-Type': 'text/csv' } }) }));
    renderPage(<CustomersView storeToday={TODAY} branchId={3} />);
    await screen.findByText('Faol mijozlar');
    expect(screen.getByTestId('branch-note')).toHaveTextContent('Doimiy mijozlar ro\'yxati yashirin');
    expect(screen.queryByTestId('branch-bound-note')).not.toBeInTheDocument();
    expect(new URL(calls.find((c) => new URL(c.url).pathname.endsWith('/customers'))!.url).searchParams.get('branch_id')).toBe('3');
    await userEvent.click(screen.getByRole('button', { name: 'Mijozlar hisoboti CSV' }));
    await waitFor(() => expect(saveBlob).toHaveBeenCalled());
    expect(new URL(calls.find((c) => new URL(c.url).pathname.endsWith('/export'))!.url).searchParams.get('branch_id')).toBe('3');
  });

  it('shows dashes and the branch-bound note for a manager bound to a branch', async () => {
    access.value = { role: 'manager', permissions: ['reports.view'], branchScoped: true, storeId: 1, branchId: 3, userId: 7, timezone: 'Asia/Tashkent' };
    const nulls = customers({ branch_id: 3, top: null, summary: { ...customers().summary, new: null, returning: null, repeat_rate: null, new_revenue: null, returning_revenue: null }, months: [{ month: '2026-12', new: null, returning: null, active: 4, returned_30d: null, complete: false }] });
    mockFetch(customerRoutes({ 'GET /api/v1/owner/reports/customers': () => json(ok(nulls)), 'GET /api/v1/owner/reports/cohorts': () => refusal(403, 'store_wide_report') }));
    renderPage(<CustomersView storeToday={TODAY} branchId={3} />);
    expect(await screen.findByTestId('branch-bound-note')).toBeInTheDocument();
    expect(screen.getAllByTestId('not-counted').length).toBeGreaterThanOrEqual(6);
    expect(screen.queryByTestId('top-customers')).not.toBeInTheDocument();
  });

  it('downloads the cohort table with months', async () => {
    const { calls } = mockFetch(customerRoutes({ 'GET /api/v1/owner/reports/export': () => new Response('a', { status: 200, headers: { 'Content-Type': 'text/csv' } }) }));
    renderPage(<CustomersView storeToday={TODAY} branchId={null} />);
    await screen.findByTestId('cohorts');
    await userEvent.click(screen.getByRole('button', { name: 'Mijozlar qaytishi XLSX' }));
    await waitFor(() => expect(saveBlob).toHaveBeenCalled());
    expect(Object.fromEntries(new URL(calls.find((c) => new URL(c.url).pathname.endsWith('/export'))!.url).searchParams)).toEqual({ report: 'cohorts', format: 'xlsx', months: '12' });
  });
});

describe('Voronka', () => {
  const routes = (over: Record<string, () => Response> = {}) => ({
    'GET /api/v1/owner/reports/funnel': () => json(ok(funnel())),
    'GET /api/v1/owner/reports/menu-conversion': () => json(ok(menu())),
    ...over,
  });

  it('shows the steps with both percents, hidden weeks with their reason and the menu table', async () => {
    mockFetch(routes());
    renderPage(<FunnelView storeToday={TODAY} />);
    const steps = await screen.findAllByTestId('funnel-step');
    expect(steps).toHaveLength(2);
    expect(steps[1]).toHaveTextContent('50.0%');
    const weeks = screen.getByTestId('funnel-weeks');
    expect(within(weeks).getAllByTestId('week-shown')).toHaveLength(1);
    const hidden = within(weeks).getAllByTestId('week-hidden');
    expect(hidden).toHaveLength(2);
    expect(hidden[0]).toHaveTextContent("Kam tashrif: ko'rsatilmaydi");
    expect(hidden[1]).toHaveTextContent('Hafta tugamagan');
    // A hidden week carries its reason and no number at all
    const firstHidden = hidden[0]!;
    expect(firstHidden.querySelectorAll('td')).toHaveLength(2);
    expect(within(firstHidden).queryByTestId('not-counted')).not.toBeInTheDocument();
    expect(await screen.findByText(/^33[.,]5$/)).toBeInTheDocument();
    expect(await screen.findByText('Lavash')).toBeInTheDocument();
  });

  it('says it is the whole restaurant when a branch is chosen', async () => {
    mockFetch(routes());
    renderPage(<FunnelView storeToday={TODAY} branchId={2} />);
    expect(await screen.findByTestId('whole-store')).toBeInTheDocument();
  });

  it('is calm when collecting is off', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/reports/funnel': () => json(ok(funnel({ collecting: false, data_since: null, steps: [], weeks: [], suppressed_weeks: 0 }))) }));
    renderPage(<FunnelView storeToday={TODAY} />);
    expect(await screen.findByText("Statistika hali yig'ilmayapti")).toBeInTheDocument();
    expect(screen.queryByTestId('funnel-steps')).not.toBeInTheDocument();
  });

  it('says there is no finished week when every week is hidden', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/reports/funnel': () => json(ok(funnel({ steps: [], weeks: [funnel().weeks[2]], suppressed_weeks: 1 }))) }));
    renderPage(<FunnelView storeToday={TODAY} />);
    expect(await screen.findByText(/Ko'rsatiladigan tugagan hafta yo'q/)).toBeInTheDocument();
    expect(screen.queryAllByTestId('week-shown')).toHaveLength(0);
  });

  it('explains a branch-bound refusal', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/reports/funnel': () => refusal(403, 'store_wide_report') }));
    renderPage(<FunnelView storeToday={TODAY} />);
    expect(await screen.findByText(/butun restoran uchun/)).toBeInTheDocument();
  });
});

describe('statsExportParams', () => {
  it('sends months for cohorts and a branch only for customers', () => {
    expect(statsExportParams({ report: 'cohorts', format: 'xlsx', months: 12, from: 'x', to: 'y' })).toEqual({ report: 'cohorts', format: 'xlsx', months: 12 });
    expect(statsExportParams({ report: 'customers', format: 'csv', from: 'a', to: 'b', branch_id: 3 })).toEqual({ report: 'customers', format: 'csv', from: 'a', to: 'b', branch_id: 3 });
    expect(statsExportParams({ report: 'funnel', format: 'csv', from: 'a', to: 'b', branch_id: 3 })).toEqual({ report: 'funnel', format: 'csv', from: 'a', to: 'b' });
  });
});
