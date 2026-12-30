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

// Delivery stage 2: who brings the order, said to the customer in one line

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

let client: QueryClient;

beforeEach(() => {
  client = new QueryClient();
  useAuthStore.getState().setAuth('token', makeUser(), makeStore(), false);
});

afterEach(() => {
  client.clear();
  useLanguageStore.setState({ language: 'uz' });
});

const show = async (overrides: Partial<Order>) => {
  vi.mocked(api.get).mockImplementation(serveOrdersApi([makeOrder({ id: 1, uuid: '00000001-0000-4000-8000-000000000000', short_code: '00000001', status: 'preparing', ...overrides })]));
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <Orders />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await screen.findByText('#00000001');
};

describe('Orders: who brings it', () => {
  it.each([
    ['searching', 'uz', 'Kuryer qidirilmoqda'],
    ['found', 'uz', 'Kuryer kelmoqda'],
    ['store', 'uz', "Buyurtmani restoran o'zi yetkazadi"],
    ['store', 'ru', 'Заказ доставит сам ресторан'],
  ] as const)('%s in %s', async (state, language, text) => {
    useLanguageStore.setState({ language });
    await show({ fleet: { state, text: 'x' } });
    expect(screen.getByTestId('order-fleet')).toHaveTextContent(text);
  });

  it('says nothing where the server does not, or of a state it does not know', async () => {
    await show({});
    expect(screen.queryByTestId('order-fleet')).not.toBeInTheDocument();
  });

  it('says nothing of a state it does not know', async () => {
    await show({ fleet: { state: 'yandex', text: 'x' } });
    expect(screen.queryByTestId('order-fleet')).not.toBeInTheDocument();
  });
});
