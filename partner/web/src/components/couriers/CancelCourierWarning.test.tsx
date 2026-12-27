import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { StaffApiProvider, type Delivery } from '@rizqim/staff';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiConfigContext } from '@/lib/apiConfig';
import { getStaffApi, setSession } from '@/lib/session/client';
import { courierFixture } from '@/test/courierFixtures';
import { API, json, mockFetch } from '@/test/helpers';
import { AuthProvider } from '../AuthProvider';
import { I18nProvider } from '../I18nProvider';
import { OrdersBoard } from '../orders/OrdersBoard';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }), usePathname: () => '/orders' }));
beforeEach(() => window.localStorage.clear());
afterEach(() => setSession(null));

const D = '/api/v1/dispatch';
const ok = (data: unknown, extra: Record<string, unknown> = {}) => json({ success: true, message: 'ok', data, ...extra });
const [AWAY] = courierFixture('dispatch.deliveries').response.data.deliveries as Delivery[] as [Delivery];
const ORDER = {
  uuid: AWAY.order_uuid, short_code: AWAY.order_code, status: 'on_the_way', status_label: '', type: 'delivery', channel: 'telegram', store_id: 1, branch_id: 2, branch_name: 'Chilonzor',
  payment_method: 'cash', payment_status: 'pending', subtotal: '75000.00', discount: '0.00', delivery_price: '10000.00', service_charge_amount: '0.00', place_fee_amount: '0.00', total_price: '85000.00',
  notes: null, guests_count: null, hall_ref: null, table_ref: null, cancel_reason: null, cancel_note: null, customer: null, delivery: null, courier: { id: 41, name: 'Sardor Aliyev', phone: null },
  items_total: 0, items_ready: 0, items: [], created_at: new Date().toISOString(), updated_at: new Date().toISOString(), accepted_at: null, preparing_at: null, ready_at: null, closed_at: null, waiting_seconds: 0,
};

function open(on: boolean, permissions = ['orders.view', 'orders.cancel', 'orders.assign_courier'], status = 'on_the_way', over: object = {}, deliveries: (() => Response | Promise<Response>) | null = null) {
  const order = { ...ORDER, status, ...over };
  const { calls } = mockFetch({
    'POST /api/session/refresh': () => json({ access_token: 'access', expires_at: new Date(Date.now() + 900_000).toISOString(), user: { id: 1, name: 'Aziz', role: 'owner' } }),
    'GET /api/v1/me/permissions': () => ok({ role: 'owner', store_id: 1, branch_id: null, branch_scoped: false, permissions, device_uuid: null }),
    'GET /api/v1/staff/orders': (request) => ok(new URL(request.url).searchParams.get('scope') === 'history' ? [] : [order], { meta: { next_cursor: null, per_page: 100 } }),
    [`GET /api/v1/staff/orders/${order.uuid}`]: () => ok({ ...order, status_history: [], refund_by: null, refund_returned: null }),
    [`POST /api/v1/staff/orders/${order.uuid}/status`]: () => ok({ ...order, status: 'canceled' }),
    [`GET ${D}/issues`]: () => (on ? ok({ issues: [], next_cursor: null }) : json({ success: false, message: 'x', data: { reason: 'courier_app_off' } }, 403)),
    [`GET ${D}/deliveries`]: (request) => deliveries?.() ?? ok({ deliveries: new URL(request.url).searchParams.get('held') ? [] : [AWAY], next_cursor: null }),
  });
  render(
    <I18nProvider language="uz">
      <ApiConfigContext.Provider value={{ apiBaseUrl: API }}>
        <StaffApiProvider api={getStaffApi(API)}>
          <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
            <AuthProvider apiBaseUrl={API}>
              <OrdersBoard />
            </AuthProvider>
          </QueryClientProvider>
        </StaffApiProvider>
      </ApiConfigContext.Provider>
    </I18nProvider>,
  );
  return calls;
}
const drawer = async () => {
  await userEvent.click(within(await screen.findByRole('article', { name: `#${ORDER.short_code}` })).getAllByRole('button')[0]!);
  return screen.findByRole('dialog', { name: new RegExp(ORDER.short_code) });
};

describe('cancelling an order a courier has', () => {
  it('warns who holds the food and what happens to the money, and still lets the person cancel', async () => {
    const calls = open(true);
    await userEvent.click(await within(await drawer()).findByRole('button', { name: 'Bekor qilish' }));
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog).toHaveTextContent('Ovqat hozir kuryerda (Sardor Aliyev)');
    expect(await within(dialog).findByText('Mijozning puli')).toBeInTheDocument();
    expect(dialog).toHaveTextContent("qaytariladigan pul yo'q");
    await userEvent.click(within(dialog).getAllByRole('radio')[0]!);
    await userEvent.click(within(dialog).getAllByRole('button').at(-1)!);
    await waitFor(() => expect(calls.some((call) => call.method === 'POST' && call.url.endsWith('/status'))).toBe(true));
  });

  it.each([
    ['without the right to read deliveries', ['orders.view', 'orders.cancel'], null],
    ['while the delivery is being read', undefined, () => new Promise<Response>(() => {})],
    ['when the delivery cannot be read', undefined, () => json({ message: 'x' }, 503)],
  ] as const)('says what happens to the money %s', async (_, permissions, deliveries) => {
    open(true, permissions && [...permissions], 'on_the_way', { payment_method: 'keshbek', payment_status: 'paid' }, deliveries);
    await userEvent.click(await within(await drawer()).findByRole('button', { name: 'Bekor qilish' }));
    const dialog = await screen.findByRole('alertdialog');
    expect(within(dialog).getByText('Mijozning puli')).toBeInTheDocument();
    expect(dialog).toHaveTextContent('keshbek hisobiga qaytadi');
    expect(dialog).toHaveTextContent('Ovqat hozir kuryerda (Sardor Aliyev)');
  });

  it('says the courier will be told while the food is still at the store', async () => {
    open(true, ['orders.view', 'orders.cancel'], 'courier_assigned');
    await userEvent.click(await within(await drawer()).findByRole('button', { name: 'Bekor qilish' }));
    expect(await screen.findByRole('alertdialog')).toHaveTextContent('Bekor qilsangiz, unga xabar boradi.');
  });

  it('changes nothing in a store without the courier app', async () => {
    const calls = open(false);
    const panel = await drawer();
    await waitFor(() => expect(calls.some((call) => call.url.includes('/dispatch/issues'))).toBe(true));
    expect(within(panel).queryByRole('button', { name: 'Bekor qilish' })).not.toBeInTheDocument();
    expect(calls.some((call) => call.url.includes('/dispatch/deliveries'))).toBe(false);
  });
});
