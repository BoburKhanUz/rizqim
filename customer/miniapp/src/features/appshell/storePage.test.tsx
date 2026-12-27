import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { expect, it, vi } from 'vitest';
import StoreDetail from '../../pages/StoreDetail';
import api from '../../services/api';
import { makeStore } from '../../test/factories';

vi.mock('../../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

// Prices and what is sold out change: the menu is read every time the page is opened, however fast it is opened again
it('a store opened again at once reads its menu again', async () => {
  const get = vi.mocked(api.get);
  get.mockImplementation((url) =>
    Promise.resolve({
      data: { success: true, data: url.startsWith('/catalog/availability') ? { store_id: 7, branches: [] } : { store: { ...makeStore({ id: 7, name: 'Evos' }), branches: [], ratings: [] }, categories: [], products: [] } },
    }),
  );
  const menus = () => get.mock.calls.filter(([url]) => url.startsWith('/catalog?')).length;
  const client = new QueryClient();
  const page = (visit: string) => (
    <QueryClientProvider client={client}>
      <MemoryRouter key={visit} initialEntries={['/store/s-1']}>
        <Routes>
          <Route path="/store/:id" element={<StoreDetail />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>
  );
  const { rerender } = render(page('first'));
  expect(await screen.findByRole('heading', { name: 'Evos', level: 1 })).toBeInTheDocument();
  expect(menus()).toBe(1);
  // The same tick: nothing had the time to be thrown away
  await act(async () => rerender(page('second')));
  expect(await screen.findByRole('heading', { name: 'Evos', level: 1 })).toBeInTheDocument();
  expect(menus()).toBe(2);
  // Asked for anew (the app came back from the background): once more, and the menu stays on the screen meanwhile
  await act(async () => client.invalidateQueries({ queryKey: ['market'] }));
  expect(menus()).toBe(3);
  get.mockRejectedValue(new Error('no answer'));
  await act(async () => client.invalidateQueries({ queryKey: ['market'] }));
  expect(menus()).toBe(4);
  expect(screen.getByRole('heading', { name: 'Evos', level: 1 })).toBeInTheDocument();
});
