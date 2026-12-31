import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useDialogQueue } from '../lib/dialogs';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { makeOrder, makeStore, makeUser } from '../test/factories';
import { failedRequest } from '../test/httpErrors';
import { serveOrdersApi } from '../test/ordersApi';
import { aMomentLater } from '../test/later';
import type { Order } from '../types';
import Orders from './Orders';

// Audit au4 F2: an online order whose payment page was closed can still be paid from its card ("To'lash"), until it is
// paid or cancelled as unpaid; the server gives the link and decides whether it still can be.

const { openLink } = vi.hoisted(() => ({ openLink: vi.fn() }));
vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {}, openLink } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

const get = vi.mocked(api.get);
const post = vi.mocked(api.post);
const codeOf = (id: number) => String(id).padStart(8, '0');
const uuidOf = (id: number) => `${codeOf(id)}-0000-4000-8000-000000000000`;
const orderAt = (id: number, overrides: Partial<Order> = {}) =>
  makeOrder({ id, uuid: uuidOf(id), short_code: codeOf(id), status: 'new', payment_status: 'pending', payment_method: 'click', total_price: '57000.00', ...overrides });
const cardOf = (id: number) => screen.getByText(`#${codeOf(id)}`).closest<HTMLElement>('[data-testid="order-card"]')!;
const lastAlert = () => useDialogQueue.getState().queue.at(-1)?.message;

let client: QueryClient;

beforeEach(() => {
  client = new QueryClient();
  useDialogQueue.setState({ queue: [] });
  useAuthStore.getState().setAuth('token', makeUser(), makeStore(), false);
  vi.spyOn(console, 'error').mockImplementation(() => {});
  post.mockReset();
  openLink.mockReset();
});

afterEach(() => {
  client.clear();
  useLanguageStore.setState({ language: 'uz' });
});

const renderOrders = async (orders: Order[]) => {
  get.mockImplementation(serveOrdersApi(orders));
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <Orders />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await screen.findByText(`#${codeOf(orders[0].id)}`);
};

describe('Orders: paying an unpaid online order', () => {
  it('offers "To\'lash" only on an online order that still waits for its payment', async () => {
    await renderOrders([
      orderAt(1),
      orderAt(2, { payment_status: 'paid' }),
      orderAt(3, { payment_method: 'cash' }),
      // Cancelled as unpaid by the server (CancelUnpaidOnlineOrdersJob): the button is gone with it
      orderAt(4, { status: 'canceled', cancel_reason: 'payment_timeout' }),
      orderAt(5, { payment_method: 'payme', status: 'accepted' }),
    ]);

    expect(within(cardOf(1)).getByTestId('order-awaiting-payment')).toHaveTextContent("To'lov kutilmoqda");
    expect(within(cardOf(1)).getByRole('button', { name: /^To'lash · 57\s000/ })).toBeEnabled();
    expect(within(cardOf(5)).getByRole('button', { name: /^To'lash/ })).toBeInTheDocument();
    for (const id of [2, 3, 4]) expect(within(cardOf(id)).queryByRole('button', { name: /^To'lash/ })).not.toBeInTheDocument();
  });

  it('says until when to pay, and that the store has yet to confirm an order paid while it was closed', async () => {
    const until = new Date();
    until.setHours(23, 0, 0, 0);
    await renderOrders([orderAt(1, { payment_expires_at: until.toISOString() }), orderAt(2, { payment_status: 'paid' }), orderAt(3, { payment_status: 'paid', status: 'accepted' })]);

    expect(within(cardOf(1)).getByTestId('order-awaiting-payment')).toHaveTextContent(/To'lov kutilmoqda.*Soat 23:00 gacha to'lang, bo'lmasa buyurtma bekor qilinadi/);
    expect(within(cardOf(2)).getByTestId('order-paid-undecided')).toHaveTextContent("Restoran buyurtmani hali tasdiqlamadi");
    expect(within(cardOf(3)).queryByTestId('order-paid-undecided')).not.toBeInTheDocument();
  });

  it.each([
    ['uz', 'Bekor qilish', /o'zingiz bekor qilishingiz mumkin/, /To'lovingiz qaytariladi/],
    ['ru', 'Отменить', /можете отменить его сами/, /Деньги вам вернут/],
    ['en', 'Cancel', /cancel it yourself/, /Your money will be returned/],
  ] as const)('lets the customer cancel an order the store has not decided about, and says the money goes back (%s)', async (language, button, hint, words) => {
    await renderOrders([orderAt(1, { payment_status: 'paid', can_cancel: true }), orderAt(2, { payment_status: 'paid', can_cancel: false })]);
    act(() => useLanguageStore.setState({ language }));
    expect(within(cardOf(1)).getByTestId('order-paid-undecided')).toHaveTextContent(hint);
    expect(within(cardOf(2)).getByTestId('order-paid-undecided')).not.toHaveTextContent(hint);

    fireEvent.click(within(cardOf(1)).getByRole('link', { name: new RegExp(codeOf(1)) }));
    fireEvent.click(screen.getByRole('button', { name: new RegExp(button) }));
    const dialog = screen.getByRole('dialog');
    expect(dialog).toHaveTextContent(words);

    post.mockResolvedValue({ data: { success: true, data: orderAt(1, { status: 'canceled', payment_status: 'paid' }) } });
    aMomentLater();
    fireEvent.click(within(dialog).getAllByRole('button').at(-1)!);
    await waitFor(() => expect(post).toHaveBeenCalledWith(`/orders/${uuidOf(1)}/cancel`, expect.objectContaining({ reason: 'customer_request' })));
  });

  it('asks the server for the link and opens the payment page', async () => {
    post.mockResolvedValue({ data: { success: true, data: { payment_url: 'https://pay.example/57', payment_method: 'click', expires_at: null } } });
    await renderOrders([orderAt(1)]);

    await act(async () => {
      fireEvent.click(within(cardOf(1)).getByRole('button', { name: /^To'lash/ }));
    });

    expect(post).toHaveBeenCalledWith(`/orders/${uuidOf(1)}/payment-link`);
    expect(openLink).toHaveBeenCalledWith('https://pay.example/57');
    expect(lastAlert()).toBeUndefined();
  });

  it('never opens something that is not a web link', async () => {
    post.mockResolvedValue({ data: { success: true, data: { payment_url: 'javascript:alert(1)', payment_method: 'click', expires_at: null } } });
    await renderOrders([orderAt(1)]);

    await act(async () => {
      fireEvent.click(within(cardOf(1)).getByRole('button', { name: /^To'lash/ }));
    });

    expect(openLink).not.toHaveBeenCalled();
    expect(lastAlert()).toMatch(/To'lov sahifasini ochib bo'lmadi/);
  });

  it('says the time to pay is over and loads the orders again, where the order is cancelled', async () => {
    post.mockRejectedValue(failedRequest(422, { success: false, message: 'x', code: 'payment_expired', data: { reason: 'payment_expired' } }, '/orders/x/payment-link'));
    await renderOrders([orderAt(1)]);
    get.mockImplementation(serveOrdersApi([orderAt(1, { status: 'canceled', cancel_reason: 'payment_timeout' })]));

    await act(async () => {
      fireEvent.click(within(cardOf(1)).getByRole('button', { name: /^To'lash/ }));
    });

    expect(lastAlert()).toMatch(/To'lov vaqti tugadi/);
    expect(openLink).not.toHaveBeenCalled();
    await waitFor(() => expect(screen.queryByRole('button', { name: /^To'lash/ })).not.toBeInTheDocument());
  });

  it('is a page of its own too: until when, the sum, the button, and the way to cancel', async () => {
    const until = new Date();
    until.setHours(23, 0, 0, 0);
    post.mockResolvedValue({ data: { success: true, data: { payment_url: 'https://pay.example/57', payment_method: 'click', expires_at: null } } });
    await renderOrders([orderAt(1, { payment_expires_at: until.toISOString(), can_cancel: true })]);
    fireEvent.click(within(cardOf(1)).getByRole('link', { name: new RegExp(codeOf(1)) }));

    expect(screen.getByRole('heading', { name: "To'lov kutilmoqda" })).toBeInTheDocument();
    expect(screen.getByTestId('order-awaiting-payment')).toHaveTextContent("Soat 23:00 gacha to'lang, bo'lmasa buyurtma bekor qilinadi.");
    expect(screen.getByRole('button', { name: 'Bekor qilish' })).toBeEnabled();
    expect(screen.getByRole('link', { name: 'Bosh sahifaga qaytish' })).toHaveAttribute('href', '/');
    await act(async () => {
      fireEvent.click(screen.getByRole('button', { name: "To'lash" }));
    });
    expect(openLink).toHaveBeenCalledWith('https://pay.example/57');
  });

  it('speaks Russian', async () => {
    useLanguageStore.setState({ language: 'ru' });
    await renderOrders([orderAt(1)]);

    expect(within(cardOf(1)).getByRole('button', { name: /^Оплатить · / })).toBeInTheDocument();
    expect(within(cardOf(1)).getByTestId('order-awaiting-payment')).toHaveTextContent('Ожидается оплата');
  });
});
