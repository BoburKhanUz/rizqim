import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { useDialogQueue } from '../lib/dialogs';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { makeOrder, makeOrderItem, makeUser } from '../test/factories';
import { failedRequest } from '../test/httpErrors';
import { serveOrdersApi } from '../test/ordersApi';
import { aMomentLater } from '../test/later';
import type { Order } from '../types';
import Orders from './Orders';

// The page of one order (/orders/<uuid>) and its rating (/orders/<uuid>/rate)

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

const get = vi.mocked(api.get);
const post = vi.mocked(api.post);
const uuidOf = (id: number) => `${String(id).padStart(8, '0')}-0000-4000-8000-000000000000`;
const orderAt = (id: number, over: Partial<Order> = {}) => makeOrder({ id, uuid: uuidOf(id), short_code: `N${id}`, store_id: 7, store_name: 'Bahor', ...over });

let client: QueryClient;
beforeEach(() => {
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  post.mockReset();
  useDialogQueue.setState({ queue: [] });
  useAuthStore.getState().setAuth('token', makeUser(), null, false);
});
afterEach(() => {
  client.clear();
  useLanguageStore.setState({ language: 'uz' });
});

function open(orders: Order[], at: string) {
  get.mockImplementation(serveOrdersApi(orders));
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[at]}>
        <Orders />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

it('shows what is in the order, what it cost, where it went and what can be done', async () => {
  open([orderAt(1, {
    subtotal: '60000.00', discount: '5000.00', delivery_price: '12000.00', total_price: '67000.00', address: "Namuna ko'chasi, 5-uy", notes: 'Achchiq qilmang',
    items: [makeOrderItem({ product_name: "To'y oshi", variant_name: 'Porsiya', quantity: 1, total_price: '60000.00' })],
  })], `/orders/${uuidOf(1)}`);

  expect(await screen.findByRole('heading', { name: 'Buyurtma #N1' })).toBeInTheDocument();
  expect(screen.getByTestId('order-status')).toHaveTextContent('Yetkazildi');
  expect(within(screen.getByRole('list', { name: 'Taomlar' })).getByRole('listitem')).toHaveTextContent(/^To'y oshiPorsiya, 1 ta60\s000 so'm$/);
  const sum = (label: string) => screen.getByText(label).nextElementSibling;
  expect(sum('Taomlar summasi')).toHaveTextContent("60 000 so'm");
  expect(sum('Chegirma')).toHaveTextContent("−5 000 so'm");
  expect(sum('Yetkazish')).toHaveTextContent("12 000 so'm");
  expect(sum('Jami')).toHaveTextContent("67 000 so'm");
  expect(screen.getByText('Yetkazish manzili').parentElement).toHaveTextContent("Namuna ko'chasi, 5-uy");
  expect(screen.getByText('"Achchiq qilmang"')).toBeInTheDocument();
  expect(screen.getByRole('link', { name: 'Shikoyat qilish' })).toHaveAttribute('href', '/complaints?orderId=1');
  expect(screen.getByRole('link', { name: 'Baholash' })).toHaveAttribute('href', `/orders/${uuidOf(1)}/rate`);
});

it('says a pickup was free of delivery, and leads from a cancelled order to the other restaurants', async () => {
  open([orderAt(1, { status: 'canceled', type: 'pickup', order_type: 'pickup', delivery_price: '0.00' })], `/orders/${uuidOf(1)}`);

  expect(await screen.findByTestId('order-status')).toHaveTextContent('Bekor qilindi');
  expect(screen.getByText('Olib ketish').nextElementSibling).toHaveTextContent('Bepul');
  expect(screen.getByRole('link', { name: 'Boshqa restoran tanlash' })).toHaveAttribute('href', '/stores');
  expect(screen.getByRole('link', { name: 'Shikoyat qilish' })).toBeInTheDocument();
  expect(screen.queryByRole('link', { name: 'Baholash' })).not.toBeInTheDocument();
});

it('says of an unpaid order that it was accepted, its number and when to come', async () => {
  const pickup_at = new Date(Date.now() + 5 * 3_600_000).toISOString();
  const unpaid = { status: 'accepted', type: 'pickup', payment_method: 'click', payment_status: 'pending', queue_number: 12, pickup_at } as const;
  open([orderAt(1, unpaid)], `/orders/${uuidOf(1)}`);
  expect(await screen.findByTestId('order-awaiting-payment')).toBeInTheDocument();
  expect(screen.getByTestId('order-status')).toHaveTextContent('Qabul qilindi');
  expect(screen.getByTestId('order-queue-number')).toHaveTextContent('12');
  expect(screen.getByTestId('order-pickup-at')).toBeInTheDocument();
});

it('does not say that a pickup for a later hour is started soon', async () => {
  open([orderAt(1, { status: 'accepted', type: 'pickup', payment_method: 'cash', pickup_at: new Date(Date.now() + 5 * 3_600_000).toISOString() })], `/orders/${uuidOf(1)}`);
  expect(await screen.findByRole('heading', { name: 'Restoran buyurtmani oldi' })).toBeInTheDocument();
  expect(screen.queryByText(/Tez orada tayyorlashni/)).not.toBeInTheDocument();
});

it('finds an order of a later page of the history, opened by its address alone', async () => {
  open(Array.from({ length: 45 }, (_, i) => orderAt(i + 1)), `/orders/${uuidOf(42)}`);
  expect(await screen.findByRole('heading', { name: 'Buyurtma #N42' })).toBeInTheDocument();
});

it('says so when there is no such order', async () => {
  open([orderAt(1)], `/orders/${uuidOf(9)}`);
  expect(await screen.findByRole('heading', { name: 'Buyurtma topilmadi' })).toBeInTheDocument();
  fireEvent.click(screen.getByRole('link', { name: 'Buyurtmalarim' }));
  expect(await screen.findByRole('region', { name: 'Buyurtmalar tarixi' })).toHaveTextContent('#N1');
});

it('sends the rating of the order with the words, and goes back to the order', async () => {
  post.mockResolvedValue({ data: { success: true } });
  open([orderAt(1)], `/orders/${uuidOf(1)}/rate`);

  expect(await screen.findByRole('heading', { name: 'Taom yoqdimi?' })).toBeInTheDocument();
  expect(screen.getByRole('radio', { name: '5 yulduz' })).toBeChecked();
  fireEvent.click(screen.getByRole('radio', { name: '4 yulduz' }));
  fireEvent.change(screen.getByLabelText(/Fikringiz/), { target: { value: 'Issiq keldi' } });
  aMomentLater();
  fireEvent.click(screen.getByRole('button', { name: 'Yuborish' }));

  await waitFor(() => expect(post).toHaveBeenCalledExactlyOnceWith('/stores/7/rate', { rating: 4, comment: 'Issiq keldi', order_id: 1 }));
  expect(await screen.findByRole('heading', { name: 'Buyurtma #N1' })).toBeInTheDocument();
  expect(useDialogQueue.getState().queue.at(-1)?.message).toBe('Baho yuborildi! Rahmat.');
});

it('keeps the stars and the words when the rating could not be sent', async () => {
  vi.spyOn(console, 'error').mockImplementation(() => {});
  post.mockRejectedValue(failedRequest(422, { message: 'Buyurtma allaqachon baholangan.' }, '/stores/7/rate'));
  open([orderAt(1)], `/orders/${uuidOf(1)}/rate`);
  fireEvent.change(await screen.findByLabelText(/Fikringiz/), { target: { value: 'Issiq keldi' } });
  aMomentLater();
  fireEvent.click(screen.getByRole('button', { name: 'Yuborish' }));

  await waitFor(() => expect(useDialogQueue.getState().queue.at(-1)?.message).toBe('Buyurtma allaqachon baholangan.'));
  expect(screen.getByLabelText(/Fikringiz/)).toHaveValue('Issiq keldi');
  expect(screen.getByRole('button', { name: 'Yuborish' })).toBeEnabled();
});

it('rates only an order that has been delivered', async () => {
  open([orderAt(1, { status: 'preparing' })], `/orders/${uuidOf(1)}/rate`);
  expect(await screen.findByRole('heading', { name: 'Buyurtma #N1' })).toBeInTheDocument();
  expect(screen.queryByRole('radio')).not.toBeInTheDocument();
});
