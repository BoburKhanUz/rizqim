import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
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
/** The answer to a press comes after this. */
let answered: Promise<void>;

beforeEach(() => {
  now = Date.now();
  vi.spyOn(Date, 'now').mockImplementation(() => now);
  vi.spyOn(performance, 'now').mockImplementation(() => now);
  answered = Promise.resolve();
  client = new QueryClient();
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser({ role: 'courier' }), makeStore(), false);
  ({ calls } = stubStaffApi(async (call) => {
    const [, uuid, step] = /^\/orders\/([^/]+)\/(status|complete)$/.exec(call.path) ?? [];
    if (call.method === 'POST' && uuid) {
      await answered;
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
  vi.restoreAllMocks();
});

const delivery = (id: number, status: Order['status']) => makeOrder({ id, uuid: `o-${id}`, short_code: `K${id}`, status, order_type: 'delivery', type: 'delivery' });
/** Whatever a press sends has been sent. */
const quiet = () => act(async () => { await new Promise((resolve) => setTimeout(resolve, 20)); });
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
  await quiet();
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
  await quiet();
  expect(sent()).toEqual([`/orders/o-${first}/complete`]);

  now += 600;
  fireEvent.click(button());
  await waitFor(() => expect(sent()).toEqual([`/orders/o-${first}/complete`, `/orders/o-${3 - first}/complete`]));
});

it("the button in the card of a further delivery waits the same way", async () => {
  orders = [delivery(1, 'on_the_way'), delivery(2, 'courier_assigned')];
  show();
  const pickUp = await screen.findByRole('button', { name: "Yo'lga chiqdim #K2" });
  now += 1000;
  fireEvent.click(pickUp);
  const next = await screen.findByRole('button', { name: 'Yetkazib berdim #K2' });
  await waitFor(() => expect(next).toBeEnabled());
  now += 300;
  fireEvent.click(next);
  await quiet();
  expect(sent()).toEqual(['/orders/o-2/status']);

  now += 800;
  fireEvent.click(next);
  await waitFor(() => expect(sent()).toEqual(['/orders/o-2/status', '/orders/o-2/complete']));
});

describe('several deliveries on their way', () => {
  const card = (id: number) => screen.findByRole('button', { name: `Yetkazib berdim #K${id}` });
  beforeEach(() => {
    orders = [1, 2, 3, 4].map((id) => ({ ...delivery(id, 'on_the_way'), created_at: `2026-10-0${id}T09:00:00Z` }));
  });

  it.each([250, 600])('two taps %i ms apart on a lower card do not hand over the one that slides under the finger', async (gap) => {
    show();
    const first = await card(2);
    now += 1000;
    fireEvent.click(first);
    await waitFor(() => expect(first).not.toBeInTheDocument());
    now += gap;
    fireEvent.click(await card(3));
    await quiet();
    expect(sent()).toEqual(['/orders/o-2/complete']);

    // Meant, it works; the ignored tap did not start the time again
    now += 700 - gap;
    fireEvent.click(await card(3));
    await waitFor(() => expect(sent()).toEqual(['/orders/o-2/complete', '/orders/o-3/complete']));
  });

  it('nor does one that comes right after a slow answer', async () => {
    let answer = () => {};
    answered = new Promise((resolve) => (answer = resolve));
    show();
    const first = await card(2);
    now += 1000;
    fireEvent.click(first);
    await waitFor(() => expect(sent()).toHaveLength(1));
    now += 3000;
    answer();
    await waitFor(() => expect(first).not.toBeInTheDocument());
    now += 100;
    fireEvent.click(await card(3));
    await quiet();
    expect(sent()).toEqual(['/orders/o-2/complete']);
  });
});
