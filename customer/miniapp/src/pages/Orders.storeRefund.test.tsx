import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { makeOrder, makeStore, makeUser } from '../test/factories';
import { serveOrdersApi } from '../test/ordersApi';
import type { Order } from '../types';
import Orders from './Orders';

// Owner decision 4: a refund of money paid into the restaurant's own account is the restaurant's to make. Until the
// payment provider shows the money back the customer is never told "refunded": the badge says the refund is under way
// and a line says who makes it.

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

const get = vi.mocked(api.get);
const code = (id: number) => String(id).padStart(8, '0');
const orderAt = (id: number, overrides: Partial<Order> = {}) =>
  makeOrder({ id, uuid: `${code(id)}-0000-4000-8000-000000000000`, short_code: code(id), status: 'refunded', payment_status: 'paid', ...overrides });

let client: QueryClient;

async function showOrders(orders: Order[]) {
  get.mockImplementation(serveOrdersApi(orders));
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <Orders />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await screen.findByText(`#${code(orders[0].id)}`);
}

beforeEach(() => {
  client = new QueryClient();
  useAuthStore.getState().setAuth('token', makeUser(), makeStore(), false);
});

afterEach(() => {
  client.clear();
  useLanguageStore.setState({ language: 'uz' });
});

describe('Orders: a refund the restaurant makes from its own account', () => {
  it('says the restaurant refunds it and never "Qaytarildi" while the money is not back', async () => {
    await showOrders([orderAt(1, { refund: { refund_by: 'store_own_account', returned: false } })]);

    expect(screen.getByTestId('order-refund-by-store')).toHaveTextContent("Pulni ovqatxona o'z hisobidan qaytaradi");
    expect(screen.getByText('Qaytarilmoqda')).toBeInTheDocument();
    expect(screen.queryByText('Qaytarildi')).not.toBeInTheDocument();
  });

  it('shows the plain status once the money is seen back, and for any other refund', async () => {
    await showOrders([
      orderAt(2, { refund: { refund_by: 'store_own_account', returned: true } }),
      orderAt(3, { refund: null }),
    ]);

    expect(screen.queryByTestId('order-refund-by-store')).not.toBeInTheDocument();
    expect(screen.getAllByText('Qaytarildi')).toHaveLength(2);
  });

  it('says the restaurant gives the cash of a cash order back', async () => {
    await showOrders([orderAt(5, { payment_method: 'cash', refund: { refund_by: 'store_cash', returned: false } })]);

    expect(screen.getByTestId('order-refund-by-store')).toHaveTextContent('Pulni ovqatxona naqd qaytaradi');
    expect(screen.getByText('Qaytarilmoqda')).toBeInTheDocument();
  });

  it('says it in Russian and English too', async () => {
    useLanguageStore.setState({ language: 'ru' });
    await showOrders([orderAt(4, { status: 'canceled', refund: { refund_by: 'store_own_account', returned: false } })]);

    expect(screen.getByTestId('order-refund-by-store')).toHaveTextContent('Деньги вернёт ресторан со своего счёта');
    useLanguageStore.setState({ language: 'en' });
    expect(await screen.findByText('The restaurant refunds the money from its own account')).toBeInTheDocument();
  });
});

describe('Orders: the money of a paid order that was closed or given back in part', () => {
  it('says it comes back, and that it is back once the server says so', async () => {
    await showOrders([
      orderAt(5, { status: 'canceled', payment_method: 'click', payment_status: 'paid', refund: null }),
      orderAt(6, { status: 'rejected', payment_method: 'payme', payment_status: 'refunded', refund: null }),
    ]);

    expect(screen.getAllByTestId('order-money').map((line) => line.textContent)).toEqual(["To'lovingiz qaytariladi", "To'lovingiz qaytarildi"]);
  });

  it('says nothing of money for cash, for an unpaid order, and leaves the restaurant’s own refund to its own line', async () => {
    await showOrders([
      orderAt(7, { status: 'canceled', payment_method: 'cash', payment_status: 'pending' }),
      orderAt(8, { status: 'canceled', payment_method: 'click', payment_status: 'pending' }),
      orderAt(9, { status: 'canceled', payment_method: 'click', payment_status: 'paid', refund: { refund_by: 'store_own_account', returned: false } }),
      orderAt(10, { status: 'delivered', payment_method: 'click', payment_status: 'paid', refund_amount: null }),
    ]);

    expect(screen.queryByTestId('order-money')).not.toBeInTheDocument();
    expect(screen.getByTestId('order-refund-by-store')).toBeInTheDocument();
  });

  it('says that the cash of a cancelled order is back once the till gave it, in the three languages', async () => {
    await showOrders([orderAt(12, { status: 'canceled', payment_method: 'cash', payment_status: 'refunded', refund: { refund_by: 'store_cash', returned: true } })]);

    expect(screen.queryByTestId('order-refund-by-store')).not.toBeInTheDocument();
    expect(screen.getByTestId('order-money')).toHaveTextContent("To'lovingiz qaytarildi");
    useLanguageStore.setState({ language: 'ru' });
    expect(await screen.findByText('Деньги вам вернули')).toBeInTheDocument();
    useLanguageStore.setState({ language: 'en' });
    expect(await screen.findByText('Your money was returned')).toBeInTheDocument();
  });

  it('shows the part that was approved to go back, in the three languages', async () => {
    await showOrders([orderAt(11, { status: 'delivered', payment_method: 'click', payment_status: 'paid', refund_amount: '20000.00' })]);

    expect(screen.getByTestId('order-money')).toHaveTextContent(/^Pul qaytarish tasdiqlandi: 20.000/);
    useLanguageStore.setState({ language: 'ru' });
    expect(await screen.findByText(/Возврат одобрен/)).toBeInTheDocument();
    useLanguageStore.setState({ language: 'en' });
    expect(await screen.findByText(/Refund approved/)).toBeInTheDocument();
  });

  // L review, D7: once the money was given back (by the restaurant or by RIZQIM) the page stops saying it is to come
  it('says a part is back once it was given back, and what is still to come of a later one', async () => {
    await showOrders([
      orderAt(12, { status: 'delivered', payment_method: 'click', payment_status: 'paid', refund_amount: '20000.00', refund_due: '0.00', refund_returned: '20000.00', refund: { refund_by: 'store_own_account', returned: true } }),
      orderAt(13, { status: 'delivered', payment_method: 'click', payment_status: 'paid', refund_amount: '25000.00', refund_due: '5000.00', refund_returned: '20000.00' }),
    ]);

    const [back, both] = screen.getAllByTestId('order-money').map((line) => line.textContent);
    expect(back).toMatch(/^Pul qaytarildi: 20.000/);
    expect(back).not.toContain('tasdiqlandi');
    expect(both).toMatch(/^Pul qaytarish tasdiqlandi: 5.000.*Pul qaytarildi: 20.000/);
    useLanguageStore.setState({ language: 'ru' });
    expect(await screen.findAllByText(/Деньги вернули/)).toHaveLength(2);
    useLanguageStore.setState({ language: 'en' });
    expect(await screen.findAllByText(/Money returned/)).toHaveLength(2);
  });

  it('follows RIZQIM’s own refund of a closed or refunded order, which no provider confirms', async () => {
    await showOrders([
      orderAt(14, { status: 'refunded', payment_method: 'click', payment_status: 'paid', refund: null, refund_due: '50000.00', refund_returned: '0.00' }),
      orderAt(15, { status: 'canceled', payment_method: 'click', payment_status: 'paid', refund: null, refund_due: '0.00', refund_returned: '50000.00' }),
      orderAt(16, { status: 'canceled', payment_method: 'cash', payment_status: 'paid', refund: { refund_by: 'store_cash', returned: true }, refund_due: '0.00', refund_returned: '50000.00' }),
    ]);

    expect(screen.getByText('Qaytarilmoqda')).toBeInTheDocument();
    expect(screen.queryByText('Qaytarildi')).not.toBeInTheDocument();
    expect(screen.getAllByTestId('order-money').map((line) => line.textContent)).toEqual(["To'lovingiz qaytariladi", "To'lovingiz qaytarildi", "To'lovingiz qaytarildi"]);
  });
});
