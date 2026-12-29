import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { platform, type PushPermission } from '../../platform';
import api from '../../services/api';
import { ORDERS_KEY } from '../../hooks/useOrders';
import { placedOrderWaits } from '../../hooks/usePlacedOrder';
import { makeOrder } from '../../test/factories';
import type { Order } from '../../types';
import { OrderPlaced } from './OrderPlaced';

vi.mock('../../lib/customerPages', () => ({ loadOrders: vi.fn(() => Promise.resolve({})) }));
vi.mock('../../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));
const get = vi.mocked(api.get);
const post = vi.mocked(api.post);

const UUID = '9b2f7c1e-3d4a-4b5c-8d6e-7f8091a2b3c4';
let order: Order;
let back: () => void;
let client: QueryClient;
let permission: PushPermission;
const request = vi.fn<() => Promise<PushPermission>>();

const turn = () => act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });
const reads = () => get.mock.calls.filter(([url]) => url === '/orders').length;

beforeEach(() => {
  order = makeOrder({ uuid: UUID, payment_method: 'click', payment_status: 'pending', status: 'new' });
  client = new QueryClient();
  permission = 'unsupported';
  request.mockReset().mockImplementation(() => Promise.resolve((permission = 'granted')));
  get.mockReset().mockImplementation((_url, config) =>
    Promise.resolve({ data: { success: true, data: (config?.params as { scope: string }).scope === 'active' && order.status !== 'canceled' ? [order] : [order].filter((o) => o.status === 'canceled') } }));
  post.mockReset();
  vi.spyOn(platform, 'lifecycle').mockReturnValue({ onActivated: (listener) => ((back = listener), () => {}), onBackground: () => () => {}, onForeground: () => () => {} });
  vi.spyOn(platform, 'push').mockReturnValue({ permission: () => Promise.resolve(permission), request, token: () => Promise.resolve(null), onOpen: () => () => {} });
});

async function show(awaited = true) {
  const view = render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <OrderPlaced orderNumber="A-1" awaitedPayment={awaited ? { orderUuid: UUID, expiresAt: null } : null} />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await turn();
  return view;
}

describe('OrderPlaced: an order that waits for its payment', () => {
  it('coming back reads the order again and says "paid" only when the server does', async () => {
    await show();
    expect(screen.getByRole('heading', { name: "To'lov kutilmoqda" })).toBeInTheDocument();
    const before = reads();
    act(() => back());
    await turn();
    expect(reads()).toBeGreaterThan(before);
    // Back from the payment page, not paid
    expect(screen.getByRole('heading', { name: "To'lov kutilmoqda" })).toBeInTheDocument();

    order = { ...order, payment_status: 'paid' };
    act(() => back());
    await turn();
    expect(await screen.findByRole('heading', { name: "To'lov qabul qilindi" }, { timeout: 5_000 })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "To'lash" })).not.toBeInTheDocument();
    expect(post).not.toHaveBeenCalled();
  });

  it('paid while the store was closed: does not say the store took it', async () => {
    order = { ...order, status: 'new', payment_status: 'paid' };
    await show();
    expect(await screen.findByRole('heading', { name: "To'lov qabul qilindi" })).toBeInTheDocument();
    expect(screen.getByText(/hali tasdiqlamadi/)).toBeInTheDocument();
  });

  it('is read again when the app says so (the payment tab was closed, rizqim://pay)', async () => {
    await show();
    order = { ...order, payment_status: 'paid' };
    await act(() => client.invalidateQueries({ queryKey: ORDERS_KEY }));
    await turn();
    expect(await screen.findByRole('heading', { name: "To'lov qabul qilindi" }, { timeout: 5_000 })).toBeInTheDocument();
  });

  it('is read again by itself: the provider may tell the server after the person is back', async () => {
    const { poll } = placedOrderWaits;
    placedOrderWaits.poll = 30;
    await show();
    order = { ...order, payment_status: 'paid' };
    expect(await screen.findByRole('heading', { name: "To'lov qabul qilindi" }, { timeout: 5_000 })).toBeInTheDocument();
    placedOrderWaits.poll = poll;
  });

  it.each([
    ['paid', "To'lovingiz qaytariladi"],
    ['refunded', "To'lovingiz qaytarildi"],
  ] as const)('cancelled after it was paid (%s): cancelled comes first, with a word about the money', async (payment_status, said) => {
    order = { ...order, status: 'canceled', payment_status };
    await show();
    expect(await screen.findByRole('heading', { name: 'Buyurtma bekor qilingan' })).toBeInTheDocument();
    expect(screen.getByText(new RegExp(said))).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "To'lash" })).not.toBeInTheDocument();
  });

  it('says that an order cancelled meanwhile is cancelled', async () => {
    await show();
    order = { ...order, status: 'canceled' };
    act(() => back());
    await turn();
    expect(await screen.findByRole('heading', { name: 'Buyurtma bekor qilingan' }, { timeout: 5_000 })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "To'lash" })).not.toBeInTheDocument();
  });

  it('keeps waiting when the orders cannot be read', async () => {
    get.mockRejectedValue(new Error('offline'));
    await show();
    expect(screen.getByRole('heading', { name: "To'lov kutilmoqda" })).toBeInTheDocument();
  });

  it('opens the payment page through the platform', async () => {
    const openPayment = vi.spyOn(platform, 'openPayment').mockImplementation(() => {});
    const openExternal = vi.spyOn(platform, 'openExternal').mockImplementation(() => {});
    post.mockResolvedValue({ data: { success: true, data: { payment_url: 'https://pay.example/again' } } });
    await show();
    fireEvent.click(screen.getByRole('button', { name: "To'lash" }));
    await turn();
    expect(openPayment).toHaveBeenCalledWith('https://pay.example/again');
    expect(openExternal).not.toHaveBeenCalled();
  });
});

describe('OrderPlaced: the permission for notifications', () => {
  const card = () => screen.queryByText('Buyurtma holati haqida xabar beramiz.');

  it('is asked after the first order, with the reason; the system is asked only on "Yoqish"', async () => {
    permission = 'prompt';
    await show(false);
    expect(card()).toBeInTheDocument();
    expect(request).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Yoqish' }));
    await turn();
    expect(request).toHaveBeenCalledTimes(1);
    expect(card()).not.toBeInTheDocument();
  });

  it('"Hozir emas" is the end of it: never again, and the way to the order stays', async () => {
    permission = 'prompt';
    const first = await show(false);
    fireEvent.click(screen.getByRole('button', { name: 'Hozir emas' }));
    expect(card()).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Buyurtmani kuzatish' })).toBeInTheDocument();
    first.unmount();
    await show(false);
    expect(card()).not.toBeInTheDocument();
    expect(request).not.toHaveBeenCalled();
  });

  it.each(['granted', 'denied', 'unsupported'] as const)('is not asked when it is %s', async (state) => {
    permission = state;
    await show(false);
    expect(card()).not.toBeInTheDocument();
    // ... and the one time is not used up by it
    cleanupAsk();
  });

  it('a shell that fails to answer changes nothing', async () => {
    vi.spyOn(platform, 'push').mockReturnValue({ permission: () => Promise.reject(new Error('x')), request, token: () => Promise.resolve(null), onOpen: () => () => {} });
    await show(false);
    expect(card()).not.toBeInTheDocument();
  });
});

function cleanupAsk() {
  expect(localStorage.getItem('push-asked')).toBeNull();
}
