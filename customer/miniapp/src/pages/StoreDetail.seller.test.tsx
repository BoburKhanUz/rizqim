import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../services/api';
import { useCartStore } from '../store/cartStore';
import { makeStore } from '../test/factories';
import type { StoreSeller } from '../types';
import StoreDetail from './StoreDetail';

// Wave P (receipts): the restaurant page says who sells the food (consumer law art. 28-1) from the store's `seller`.

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

const get = vi.mocked(api.get);
let client: QueryClient;
const flush = () => act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });

async function open(seller: StoreSeller | null | undefined, ratings: unknown[] = []) {
  get.mockImplementation((url) => {
    if (url.startsWith('/catalog/availability')) return Promise.resolve({ data: { success: true, data: { store_id: 1, branches: [] } } });
    if (url.startsWith('/catalog')) {
      const store = { ...makeStore({ id: 1, name: 'Evos' }), branches: [], ratings, ...(seller !== undefined ? { seller } : {}) };
      return Promise.resolve({ data: { success: true, data: { store, categories: [], products: [] } } });
    }
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={['/store/22222222-2222-4222-8222-222222222222']}>
        <Routes>
          <Route path="/store/:id" element={<StoreDetail />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await flush();
  await flush();
}

beforeEach(() => {
  client = new QueryClient();
  useCartStore.setState({ items: [], storeName: '', storeAddress: '' });
});

describe('StoreDetail: the seller', () => {
  it('shows the legal name, STIR, address, phone and the way to complain, behind "Sotuvchi"', async () => {
    await open({ legal_name: '"Evos" MChJ', tin: '305123456', legal_address: 'Toshkent, Yunusobod 5', phone: '+998712001020', complaint_contact: null });

    const box = screen.getByTestId('store-seller');
    const summary = box.querySelector('summary') as HTMLElement;
    expect(summary).toHaveTextContent('Sotuvchi: "Evos" MChJ');
    fireEvent.click(summary);
    const seller = within(box).getByTestId('seller-info');
    expect(within(seller).getByText('305123456')).toBeInTheDocument();
    expect(within(seller).getByText('Toshkent, Yunusobod 5')).toBeInTheDocument();
    expect(within(seller).getByText('+998712001020')).toBeInTheDocument();
    expect(within(seller).getByRole('link', { name: /Shikoyatlar/ })).toHaveAttribute('href', '/complaints');
    expect(within(seller).getByText(/savdo maydonchasi operatori/)).toBeInTheDocument();
  });

  it('shows nothing without seller details (an older backend, or none filled)', async () => {
    await open(undefined);
    expect(screen.queryByText(/Sotuvchi/)).not.toBeInTheDocument();
  });

  it('shows nothing when every field is empty', async () => {
    await open({ legal_name: null, tin: null, legal_address: null, phone: null, complaint_contact: null });
    expect(screen.queryByText(/Sotuvchi/)).not.toBeInTheDocument();
  });
});

const NO_DETAILS = { legal_name: null, tin: null, legal_address: null, phone: null, complaint_contact: null };

describe('StoreDetail: return policy (wave Q1)', () => {
  it('shows "Qaytarish va pulni qaytarish shartlari" with the store\'s own text', async () => {
    await open({ ...NO_DETAILS, return_policy: "Mahsulot 24 soat ichida qaytariladi.", return_policy_is_default: false });
    const box = screen.getByTestId('store-return-policy');
    expect(box.querySelector('summary')).toHaveTextContent('Qaytarish va pulni qaytarish shartlari');
    fireEvent.click(box.querySelector('summary') as HTMLElement);
    expect(within(box).getByText('Mahsulot 24 soat ichida qaytariladi.')).toBeInTheDocument();
    expect(within(box).queryByText(/umumiy shartlari amal qiladi/)).not.toBeInTheDocument();
  });

  it('marks the platform default text', async () => {
    await open({ ...NO_DETAILS, return_policy: 'Platforma shartlari matni', return_policy_is_default: true });
    const box = screen.getByTestId('store-return-policy');
    expect(within(box).getByText('Platforma shartlari matni')).toBeInTheDocument();
    expect(within(box).getByText(/umumiy shartlari amal qiladi/)).toBeInTheDocument();
  });

  it('keeps the seller block next to it', async () => {
    await open({ ...NO_DETAILS, legal_name: '"Evos" MChJ', return_policy: 'Matn', return_policy_is_default: true });
    expect(screen.getByTestId('store-seller')).toBeInTheDocument();
    expect(screen.getByTestId('store-return-policy')).toBeInTheDocument();
  });

  it('shows nothing without a policy (an older backend)', async () => {
    await open({ ...NO_DETAILS, legal_name: '"Evos" MChJ' });
    expect(screen.queryByTestId('store-return-policy')).not.toBeInTheDocument();
  });

  it('shows a deleted author by the name the server sends', async () => {
    const rating = {
      id: 7, user_id: null, store_id: 1, order_id: null, rating: 4, comment: 'Mazali edi',
      created_at: '2026-01-01T10:00:00Z', updated_at: '2026-01-01T10:00:00Z',
      user: { id: null, name: "O'chirilgan foydalanuvchi" },
    };
    await open(undefined, [rating]);
    fireEvent.click(screen.getByRole('link', { name: 'Fikrlar 1' }));
    expect(screen.getByText("O'chirilgan foydalanuvchi")).toBeInTheDocument();
    expect(screen.getByText('Mazali edi')).toBeInTheDocument();
  });
});
