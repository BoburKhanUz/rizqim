import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../components/ui/MainButtonHost';
import { resetMainButtonForTests } from '../hooks/useMainButton';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { makeOrder, makeStore, makeUser } from '../test/factories';
import { ordersResponse } from '../test/ordersApi';
import { reply, stubStaffApi, success, type FakeCall } from '../test/staffFetch';
import type { Order } from '../types';
import CourierDashboard from './CourierDashboard';

// One button for every step of every delivery. "Delivered" is not taken back: only a tap that was meant for it says it

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

let orders: Order[];
let calls: FakeCall[];
let client: QueryClient;
let now = 0;

beforeEach(() => {
  now = Date.now();
  vi.spyOn(Date, 'now').mockImplementation(() => now);
  client = new QueryClient();
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser({ role: 'courier' }), makeStore(), false);
  ({ calls } = stubStaffApi((call) => {
    const [, uuid, step] = /^\/orders\/([^/]+)\/(status|complete)$/.exec(call.path) ?? [];
    if (call.method === 'POST' && uuid) {
      orders = orders.map((order) => (order.uuid === uuid ? { ...order, status: step === 'status' ? 'on_the_way' : 'delivered' } : order));
      return success({});
    }
    if (call.path.startsWith('/courier/')) return reply(403, { success: false, message: 'x', data: { reason: 'courier_app_off' } });
    return ordersResponse(orders, { params: call.query }).data;
  }));
});

afterEach(() => {
  client.clear();
  resetMainButtonForTests();
  useAuthStore.getState().logout();
  vi.mocked(Date.now).mockRestore();
});

const delivery = (id: number, status: Order['status']) => makeOrder({ id, uuid: `o-${id}`, short_code: `K${id}`, status, order_type: 'delivery', type: 'delivery' });
const sent = () => calls.filter((call) => call.method === 'POST').map((call) => call.path);
// The main button; the one of a card also names its order
const button = () => screen.getByRole('button', { name: 'Yetkazib berdim' });
const show = () =>
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <CourierDashboard />
        <MainButtonHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );

it('the second tap on "Yo\'lga chiqdim" does not hand the order over; one a moment later does', async () => {
  orders = [delivery(1, 'courier_assigned')];
  show();
  fireEvent.click(await screen.findByRole('button', { name: /Yo'lga chiqdim/ }));
  const next = await screen.findByRole('button', { name: /Yetkazib berdim/ });
  await waitFor(() => expect(next).toBeEnabled());
  now += 300;
  fireEvent.click(next);
  expect(sent()).toEqual(['/orders/o-1/status']);

  now += 400;
  fireEvent.click(button());
  await waitFor(() => expect(sent()).toEqual(['/orders/o-1/status', '/orders/o-1/complete']));
});

it('a tap meant for one delivery does not hand over the next one, which has the same words', async () => {
  orders = [delivery(1, 'on_the_way'), delivery(2, 'on_the_way')];
  show();
  const press = await screen.findByRole('button', { name: 'Yetkazib berdim' });
  const first = screen.getAllByRole('article')[0].textContent!.includes('K1') ? 1 : 2;
  now += 1000;
  fireEvent.click(press);
  now += 1000; // a slow answer
  await waitFor(() => expect(screen.queryByText(`#K${first}`)).not.toBeInTheDocument());
  await waitFor(() => expect(button()).toBeEnabled());
  now += 100;
  fireEvent.click(button());
  expect(sent()).toEqual([`/orders/o-${first}/complete`]);

  now += 600;
  fireEvent.click(button());
  await waitFor(() => expect(sent()).toEqual([`/orders/o-${first}/complete`, `/orders/o-${3 - first}/complete`]));
});

it("the button in the card of a further delivery waits the same way", async () => {
  orders = [delivery(1, 'on_the_way'), delivery(2, 'courier_assigned')];
  show();
  fireEvent.click(await screen.findByRole('button', { name: "Yo'lga chiqdim #K2" }));
  const next = await screen.findByRole('button', { name: 'Yetkazib berdim #K2' });
  await waitFor(() => expect(next).toBeEnabled());
  now += 300;
  fireEvent.click(next);
  expect(sent()).toEqual(['/orders/o-2/status']);

  now += 800;
  fireEvent.click(next);
  await waitFor(() => expect(sent()).toEqual(['/orders/o-2/status', '/orders/o-2/complete']));
});
