import { act, fireEvent, render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import Orders from '../../pages/Orders';
import { platform } from '../../platform';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { makeOrder, makeOrderItem, makeUser } from '../../test/factories';
import { serveOrdersApi } from '../../test/ordersApi';
import type { Order } from '../../types';
import { orderOfPush, usePushedOrder, usePushedOrderStore } from './pushedOrder';

// C1-W6: a tapped notification about an order opens that very order on /orders

vi.mock('../../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));
const { isSending } = vi.hoisted(() => ({ isSending: vi.fn(() => false) }));
vi.mock('../../lib/checkoutAttempt', () => ({ isSending }));

const get = vi.mocked(api.get);
const uuidOf = (id: number) => `${String(id).padStart(8, '0')}-0000-4000-8000-000000000000`;
const order = (id: number, over: Partial<Order> = {}) =>
  makeOrder({ id, uuid: uuidOf(id), short_code: `K${id}`, status: 'preparing', items: [makeOrderItem({ product_name: `Taom ${id}` })], ...over });

let tap: (data: Record<string, string>) => void;
let client: QueryClient;
const scrolled: string[] = [];
const settle = () => act(async () => { for (let i = 0; i < 5; i += 1) await new Promise((resolve) => setTimeout(resolve, 0)); });
const tapOn = async (uuid: string) => {
  act(() => tap({ type: 'order_updates', order_uuid: uuid, status: 'preparing' }));
  await settle();
};

function Shell() {
  usePushedOrder();
  return null;
}

async function open(orders: Order[], at = '/') {
  get.mockImplementation(serveOrdersApi(orders));
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[at]}>
        <Shell />
        <Routes>
          <Route path="/orders" element={<Orders />} />
          <Route path="*" element={<p>Boshqa sahifa</p>} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await settle();
}

beforeEach(() => {
  client = new QueryClient();
  scrolled.length = 0;
  isSending.mockReturnValue(false);
  usePushedOrderStore.setState({ wish: null });
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser(), null, false);
  Element.prototype.scrollIntoView = function (this: Element) {
    scrolled.push(this.querySelector('span')?.textContent ?? '');
  };
  vi.spyOn(platform, 'push').mockReturnValue({
    permission: () => Promise.resolve('granted'),
    request: () => Promise.resolve('granted'),
    token: () => Promise.resolve(null),
    onOpen: (listener) => ((tap = listener), () => {}),
  });
});
afterEach(() => client.clear());

it('knows an order only by the exact form of the notification', () => {
  expect(orderOfPush({ type: 'order_updates', order_uuid: uuidOf(1) })).toBe(uuidOf(1));
  for (const data of [{}, { type: 'order_updates' }, { type: 'order_updates', order_uuid: '../profile' }, { type: 'order_updates', order_uuid: `${uuidOf(1)}/x` }, { type: 'promotions', order_uuid: uuidOf(1) }]) {
    expect(orderOfPush(data as Record<string, string>)).toBeNull();
  }
});

it('opens the order of the notification, and only that one, from any page', async () => {
  await open([order(1), order(2), order(3)]);
  expect(screen.getByText('Boshqa sahifa')).toBeInTheDocument();

  await tapOn(uuidOf(2));

  expect(screen.getByText('Taom 2')).toBeInTheDocument();
  expect(screen.queryByText('Taom 1')).not.toBeInTheDocument();
  expect(screen.queryByText('Taom 3')).not.toBeInTheDocument();
  expect(scrolled).toEqual(['#K2']);
});

it('opens a finished one in the history, and reads the open page again', async () => {
  const orders = [order(1), order(2)];
  await open(orders, '/orders');
  const asked = get.mock.calls.length;
  orders[1] = order(2, { status: 'delivered' });

  await tapOn(uuidOf(2));

  expect(get.mock.calls.length).toBeGreaterThan(asked);
  expect(screen.getByRole('region', { name: 'Buyurtmalar tarixi' })).toHaveTextContent('Taom 2');
  // Where it was at first, then where it moved to
  expect(scrolled).toEqual(['#K2', '#K2']);
});

it('opens it once: closed by hand it stays closed, the same notification of another tap opens it again', async () => {
  await open([order(1)], '/orders');
  await tapOn(uuidOf(1));
  fireEvent.click(screen.getByRole('button', { name: /Yopish|Yig/ }));
  await act(() => client.refetchQueries());
  expect(screen.queryByText('Taom 1')).not.toBeInTheDocument();
  await tapOn(uuidOf(1));
  expect(screen.getByText('Taom 1')).toBeInTheDocument();
});

it('an order that is not among theirs opens nothing, now or later', async () => {
  const orders = [order(1)];
  await open(orders);
  await tapOn(uuidOf(9));
  expect(screen.getByText('#K1')).toBeInTheDocument();
  expect(scrolled).toEqual([]);
  expect(usePushedOrderStore.getState().wish).toBeNull();
});

it('never takes the person away from an order that is being sent', async () => {
  isSending.mockReturnValue(true);
  await open([order(1)]);
  await tapOn(uuidOf(1));
  expect(screen.getByText('Boshqa sahifa')).toBeInTheDocument();
  expect(usePushedOrderStore.getState().wish).toBeNull();
});
