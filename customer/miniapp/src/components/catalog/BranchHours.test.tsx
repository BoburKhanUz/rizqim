import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';
import StoreDetail from '../../pages/StoreDetail';
import api from '../../services/api';
import { useLanguageStore } from '../../store/languageStore';
import { makeStore } from '../../test/factories';
import type { StoreListItem } from '../../types';
import { StoreCard } from './StoreCard';

// Phase 8 (H2-F): a store closed by the hours of its branches says when one of them opens (`opens_at` of the server)

vi.mock('../../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

afterEach(() => useLanguageStore.setState({ language: 'uz' }));

const card = (over: Partial<StoreListItem>) => {
  cleanup();
  const store = { ...makeStore({ id: 1, name: 'Evos' }), branches: [], ...over } as StoreListItem;
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter>
        <StoreCard store={store} isFavorite={false} onToggleFavorite={() => {}} variant="wide" />
      </MemoryRouter>
    </QueryClientProvider>,
  );
};

describe('the store card', () => {
  it.each([
    ['uz', 'Yopiq · 09:00 da ochiladi'],
    ['ru', 'Закрыто · Откроется в 09:00'],
    ['en', 'Closed · Opens at 09:00'],
  ] as const)('says when it opens (%s)', (language, text) => {
    useLanguageStore.setState({ language });
    card({ is_open: false, opens_at: '09:00' });
    expect(screen.getByText(text)).toBeInTheDocument();
  });

  it('says only "closed" when nobody can say when, and nothing while it is open', () => {
    card({ is_open: false, opens_at: null });
    expect(screen.getByText('Yopiq')).toBeInTheDocument();
    card({ is_open: true, opens_at: null });
    expect(screen.queryByText(/Yopiq/)).toBeNull();
  });
});

describe('the store page', () => {
  it('says it under the notice', async () => {
    vi.mocked(api.get).mockImplementation((url) =>
      Promise.resolve({
        data: {
          success: true,
          data: url.startsWith('/catalog/availability')
            ? { store_id: 1, branches: [] }
            : { store: { ...makeStore({ id: 1, name: 'Evos' }), is_open: false, opens_at: '10:30', accepting_orders: false, branches: [], ratings: [] }, categories: [], products: [] },
        },
      }),
    );
    render(
      <QueryClientProvider client={new QueryClient()}>
        <MemoryRouter initialEntries={['/store/22222222-2222-4222-8222-222222222222']}>
          <Routes>
            <Route path="/store/:id" element={<StoreDetail />} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>,
    );
    for (let i = 0; i < 2; i++) await act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });

    expect(screen.getByText('10:30 da ochiladi')).toBeInTheDocument();
  });
});
