import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';
import api from '../services/api';
import { makeStore } from '../test/factories';
import { useLanguageStore } from '../store/languageStore';
import Stores from './Stores';
import StoreRanking from './StoreRanking';

// Wave Q1 (e-commerce law): the page that says how stores are ordered, and the way to it from the store list.

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn() } }));

const get = vi.mocked(api.get);
const flush = async () => {
  for (let i = 0; i < 3; i += 1) await act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });
};

describe('StoreRanking', () => {
  it('states the rule in plain Uzbek', () => {
    useLanguageStore.setState({ language: 'uz' });
    render(<MemoryRouter><StoreRanking /></MemoryRouter>);
    expect(screen.getByRole('heading', { name: "Restoranlar qanday tartiblanadi", level: 1 })).toBeInTheDocument();
    expect(screen.getByText(/Eng yaqin filial birinchi turadi/)).toBeInTheDocument();
    expect(screen.getByText(/RIZQIM'ga oldin qo'shilgan restoran/)).toBeInTheDocument();
    expect(screen.getByText(/Hech bir restoran pul to'lab/)).toBeInTheDocument();
    expect(screen.getByText(/buyurtma qabul qilinmaydi/)).toBeInTheDocument();
    expect(screen.getByText(/tasodifiy tartibda/)).toBeInTheDocument();
  });

  it('has Russian and English texts', () => {
    useLanguageStore.setState({ language: 'ru' });
    const { unmount } = render(<MemoryRouter><StoreRanking /></MemoryRouter>);
    expect(screen.getByText('Платного размещения нет')).toBeInTheDocument();
    unmount();
    useLanguageStore.setState({ language: 'en' });
    render(<MemoryRouter><StoreRanking /></MemoryRouter>);
    expect(screen.getByText('No paid placement')).toBeInTheDocument();
    useLanguageStore.setState({ language: 'uz' });
  });

  it('is reached from the store list', async () => {
    useLanguageStore.setState({ language: 'uz' });
    get.mockResolvedValue({ data: { success: true, data: [{ ...makeStore({ id: 1, uuid: 's-1', name: 'Evos' }), branches: [] }], meta: { page: 1, per_page: 20, total: 1, last_page: 1 } } });
    render(
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <MemoryRouter initialEntries={['/stores']}>
          <Routes>
            <Route path="/stores" element={<Stores />} />
            <Route path="/stores/ranking" element={<StoreRanking />} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>,
    );
    await flush();
    const link = screen.getByRole('link', { name: "Restoranlar qanday tartiblanadi" });
    expect(link).toHaveAttribute('href', '/stores/ranking');
    fireEvent.click(link);
    expect(await screen.findByTestId('store-ranking')).toBeInTheDocument();
  });
});
