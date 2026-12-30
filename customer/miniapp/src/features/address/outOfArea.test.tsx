import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../../services/api';
import { useAddressStore } from '../../store/useAddressStore';
import { useLanguageStore } from '../../store/languageStore';
import CategoryDetail from '../../pages/CategoryDetail';
import Stores from '../../pages/Stores';

// A pin no delivery zone covers: every list says so, instead of "nothing here"

vi.mock('../../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

const get = vi.mocked(api.get);
const flush = async () => {
  for (let i = 0; i < 4; i += 1) await act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });
};

beforeEach(() => {
  useLanguageStore.setState({ language: 'uz' });
  useAddressStore.setState({
    addresses: [{ id: 5, title: 'Uy', address: 'Kuyganyor', lat: 40.8, lng: 72.3, is_default: true }],
    selectedAddressId: 5,
  });
  get.mockReset();
  get.mockImplementation((url) => {
    if (url === '/stores') return Promise.resolve({ data: { success: true, data: [], meta: { page: 1, per_page: 20, total: 0, last_page: 1 } } });
    return Promise.resolve({ data: { success: true, data: { categories: [], products: [], promos: [], highlight_product: null } } });
  });
});

async function open(path: string) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path="/stores" element={<Stores />} />
          <Route path="/category/:id" element={<CategoryDetail />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await flush();
}

describe('out of the delivery area', () => {
  it.each(['/stores', '/category/1'])('%s says no store delivers to this address', async (path) => {
    await open(path);
    expect(screen.getByText("Bu manzilga hozircha yetkazib beradigan restoran yo'q")).toBeInTheDocument();
  });

  it.each([
    ['ru', 'По этому адресу пока никто не доставляет'],
    ['en', 'No restaurant delivers to this address yet'],
  ] as const)('says it in %s', async (language, text) => {
    useLanguageStore.setState({ language });
    await open('/stores');
    expect(screen.getByText(text)).toBeInTheDocument();
  });
});
