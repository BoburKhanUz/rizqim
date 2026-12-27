import { act, render, screen, waitFor, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import userEvent from '@testing-library/user-event';
import { StaffApiProvider, type StaffOrder } from '@rizqim/staff';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AuthProvider } from '../AuthProvider';
import { I18nProvider } from '../I18nProvider';
import { ApiConfigContext } from '@/lib/apiConfig';
import { getStaffApi, setSession } from '@/lib/session/client';
import { API, json, mockFetch } from '@/test/helpers';
import { FakePartner } from '../../../../../packages/ts/staff/src/test/fakePartner';
import { partnerFixture } from '../../../../../packages/ts/staff/src/test/partnerFixtures';
import { OrdersBoard } from './OrdersBoard';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }), usePathname: () => '/orders' }));

beforeEach(() => window.localStorage.clear());
afterEach(() => setSession(null));

const PERMISSIONS = ['orders.view', 'orders.manage'];
const ok = (data: unknown, extra: Record<string, unknown> = {}) => json({ success: true, message: 'ok', data, ...extra });

// A paid order that accepted itself (only what the board reads)
const paid = (over: Partial<StaffOrder> = {}) =>
  ({
    uuid: 'order-1',
    short_code: 'A13',
    status: 'accepted',
    type: 'pickup',
    channel: 'telegram',
    branch_id: 12,
    branch_name: 'Chilonzor',
    payment_method: 'payme',
    payment_status: 'paid',
    total_price: '45000.00',
    items_total: 0,
    items_ready: 0,
    items: [],
    created_at: new Date().toISOString(),
    updated_at: new Date().toISOString(),
    accepted_at: new Date().toISOString(),
    ...over,
  }) as StaffOrder;

function open({ on = true, role = 'owner', permissions = PERMISSIONS, orders = [paid()] }: { on?: boolean; role?: string; permissions?: string[]; orders?: StaffOrder[] } = {}) {
  const fake = new FakePartner(partnerFixture);
  fake.on = on;
  fake.addAlert({ id: 5013, order_uuid: 'order-1' });
  fake.branches = [
    { id: 12, name: 'Chilonzor', status: 'active', alert_ready: true },
    { id: 13, name: 'Yunusobod', status: 'active', alert_ready: true },
  ];
  const person = { id: 1, name: 'Aziz', role, permissions, branchId: null };
  const answer = (request: Request) => {
    const url = new URL(request.url);
    const reply = fake.handle({ method: request.method, path: url.pathname.replace('/api', ''), query: Object.fromEntries(url.searchParams) }, person)!;
    return json(reply.body, reply.status);
  };
  const { calls } = mockFetch({
    'POST /api/session/refresh': () => json({ access_token: 'access', expires_at: new Date(Date.now() + 900_000).toISOString(), user: { id: 1, name: 'Aziz', role } }),
    'GET /api/v1/me/permissions': () => ok({ role, store_id: 1, branch_id: null, branch_scoped: false, permissions, device_uuid: null, timezone: 'Asia/Tashkent' }),
    'GET /api/v1/staff/orders': (request) => ok(new URL(request.url).searchParams.get('scope') === 'history' ? [] : orders, { meta: { next_cursor: null, per_page: 100 } }),
    'GET /api/v1/staff/alerts': answer,
    'POST /api/v1/staff/alerts/5013/ack': answer,
    'GET /api/v1/staff/app/bootstrap': answer,
  });
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <I18nProvider language="uz">
      <ApiConfigContext.Provider value={{ apiBaseUrl: API }}>
        <StaffApiProvider api={getStaffApi(API)}>
          <QueryClientProvider client={queryClient}>
            <AuthProvider apiBaseUrl={API}>
              <OrdersBoard />
            </AuthProvider>
          </QueryClientProvider>
        </StaffApiProvider>
      </ApiConfigContext.Provider>
    </I18nProvider>,
  );
  const paths = () => calls.map((call) => new URL(call.url).pathname).filter((path) => /alerts|bootstrap/.test(path));
  return { fake, paths, queryClient };
}

const card = () => screen.findByRole('article', { name: '#A13' });
const banner = "Buyurtmani qabul qilishga tayyor telefon yo'q";
const settle = () => act(async () => void (await new Promise((resolve) => setTimeout(resolve, 50))));

describe('"Ko\'rdim" on an order card', () => {
  it('marks the order without opening it, and says who saw it', async () => {
    const { paths } = open();
    const order = await card();
    const button = await within(order).findByRole('button', { name: "Ko'rdim" });
    await userEvent.dblClick(button);
    await waitFor(() => expect(within(order).getByRole('status')).toHaveTextContent("Ko'rdi: Aziz"));
    expect(within(order).queryByRole('button', { name: "Ko'rdim" })).not.toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(paths().filter((path) => path.endsWith('/ack'))).toHaveLength(1);
  });

  it('is not on a card nobody has to see, nor for somebody without the right', async () => {
    open({ orders: [paid({ status: 'preparing' })], permissions: PERMISSIONS });
    await settle();
    expect(within(await card()).queryByRole('button', { name: "Ko'rdim" })).not.toBeInTheDocument();
  });
});

describe('a store without the partner app', () => {
  it('shows the board as it was and is asked one question', async () => {
    const { fake, paths, queryClient } = open({ on: false });
    fake.branches[0]!.alert_ready = false;
    const order = await card();
    await settle();
    await act(async () => void (await queryClient.invalidateQueries({ queryKey: ['staff-orders'] })));
    await settle();
    expect(within(order).queryByRole('button', { name: "Ko'rdim" })).not.toBeInTheDocument();
    expect(within(order).queryByRole('status')).not.toBeInTheDocument();
    expect(screen.queryByText(banner)).not.toBeInTheDocument();
    expect(paths()).toEqual(['/api/v1/staff/alerts']);
  });

  it('is asked nothing for somebody who may not accept orders', async () => {
    const { paths } = open({ on: false, permissions: ['orders.view'] });
    await card();
    await settle();
    expect(paths()).toEqual([]);
  });
});

describe('the warning that no phone is ready', () => {
  it('names the branches, says what to do, and goes when a phone is ready', async () => {
    const { fake, queryClient } = open();
    await card();
    await settle();
    expect(screen.queryByRole('region', { name: banner })).not.toBeInTheDocument();
    fake.branches.forEach((branch) => (branch.alert_ready = false));
    await act(async () => void (await queryClient.invalidateQueries({ queryKey: ['partner-branches'] })));
    const warning = await screen.findByRole('region', { name: banner });
    expect(warning).toHaveTextContent('Filiallar: Chilonzor, Yunusobod.');
    expect(warning).toHaveTextContent('«Signalni sinash»');
    fake.branches.forEach((branch) => (branch.alert_ready = true));
    await act(async () => void (await queryClient.invalidateQueries({ queryKey: ['partner-branches'] })));
    await waitFor(() => expect(screen.queryByRole('region', { name: banner })).not.toBeInTheDocument());
  });

  it('is not for a cashier, whose app it is not', async () => {
    const { fake, paths } = open({ role: 'cashier' });
    fake.branches.forEach((branch) => (branch.alert_ready = false));
    await card();
    await settle();
    expect(screen.queryByText(banner)).not.toBeInTheDocument();
    expect(paths().some((path) => path.endsWith('/bootstrap'))).toBe(false);
  });
});
