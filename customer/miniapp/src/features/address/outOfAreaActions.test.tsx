import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../../services/api';
import { useAddressStore } from '../../store/useAddressStore';
import { useLanguageStore } from '../../store/languageStore';
import Stores from '../../pages/Stores';
import OutOfAreaState from './OutOfAreaState';

// Wave X7: a pin nobody delivers to offers two ways on: the nearest stores to collect an order from, and
// "Restoran ochilsa xabar bering" (a request the customer can take back).

vi.mock('../../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../../services/api', () => ({ default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() } }));

const get = vi.mocked(api.get);
const post = vi.mocked(api.post);
const remove = vi.mocked(api.delete);
const flush = async () => {
  for (let i = 0; i < 5; i += 1) await act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });
};

const demand = (requested: boolean, available = true) => ({ data: { success: true, data: { available, requested, lat: '40.800', lng: '72.300', created_at: requested ? '2026-12-26T10:00:00+05:00' : null } } });
const pickupStores = [
  { id: 7, uuid: 'asaka-uuid', name: 'Asaka osh', is_open: true, accepting_orders: true, min_distance: 12.3, pickup_branch_id: 70, review_count: 0 },
  { id: 9, uuid: 'andijon-uuid', name: 'Andijon kabob', is_open: true, accepting_orders: true, min_distance: 4.26, pickup_branch_id: 90, review_count: 0 },
];

// GET /locations: every region and district, switched on or not
const locations = {
  regions: [{ id: 1, name: 'Andijon viloyati', is_active: true }, { id: 2, name: 'Samarqand viloyati', is_active: false }],
  districts: [
    { id: 10, region_id: 1, name: 'Asaka tumani', is_active: true },
    { id: 11, region_id: 1, name: 'Andijon tumani', is_active: false },
    { id: 12, region_id: 1, name: 'Andijon shahri', is_active: false },
  ],
};

let pickupAnswer: unknown = pickupStores;
let demandAnswer = demand(false);
let locationsAnswer: (() => Promise<unknown>) | null = null;

beforeEach(() => {
  useLanguageStore.setState({ language: 'uz' });
  useAddressStore.setState({
    addresses: [{ id: 5, title: 'Uy', address: "Kuyganyor, Andijon tumani, Andijon viloyati", lat: 40.8, lng: 72.3, is_default: true }],
    selectedAddressId: 5,
  });
  pickupAnswer = pickupStores;
  demandAnswer = demand(false);
  locationsAnswer = null;
  get.mockReset();
  post.mockReset();
  remove.mockReset();
  get.mockImplementation((url, config) => {
    const params = (config as { params?: Record<string, unknown> } | undefined)?.params ?? {};
    if (url === '/stores' && params.fulfilment === 'pickup') return Promise.resolve({ data: { success: true, data: pickupAnswer } });
    if (url === '/stores') return Promise.resolve({ data: { success: true, data: [], meta: { page: 1, per_page: 20, total: 0, last_page: 1 } } });
    if (url === '/area-demand') return Promise.resolve(demandAnswer);
    if (url === '/locations') return locationsAnswer?.() ?? Promise.resolve({ data: { success: true, data: locations } });
    return Promise.resolve({ data: { success: true, data: { categories: [], products: [], promos: [], highlight_product: null } } });
  });
  post.mockResolvedValue(demand(true));
  remove.mockResolvedValue(demand(false));
});

async function open(element = <OutOfAreaState />) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } })}>
      <MemoryRouter initialEntries={['/stores']}>
        <Routes>
          <Route path="/stores" element={element} />
          <Route path="/store/:id" element={<p>Restoran sahifasi</p>} />
          <Route path="/profile" element={<p>Profil sahifasi</p>} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await flush();
}

describe('out of the delivery area: what the customer can do', () => {
  it('keeps the message and the change-address button', async () => {
    await open();
    expect(screen.getByText("Bu manzilga hozircha yetkazib beradigan restoran yo'q")).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: "Manzilni o'zgartirish" }));
    expect(screen.getByText('Profil sahifasi')).toBeInTheDocument();
  });

  it('lists the nearest pickup stores with their distance, nearest first, and opens one', async () => {
    await open();

    expect(get).toHaveBeenCalledWith('/stores', expect.objectContaining({ params: expect.objectContaining({ fulfilment: 'pickup', lat: 40.8, lng: 72.3 }) }));
    const list = screen.getByRole('list', { name: "Yaqin restoranlardan olib ketish" });
    const rows = within(list).getAllByRole('listitem');
    expect(rows.map((row) => row.textContent)).toEqual(['Andijon kabob — 4,3 km, olib ketish mumkin', 'Asaka osh — 12 km, olib ketish mumkin']);

    fireEvent.click(within(rows[1]).getByRole('link'));
    expect(screen.getByText("Restoran sahifasi")).toBeInTheDocument();
  });

  it('shows no pickup section when no store is near or the list fails', async () => {
    pickupAnswer = [];
    await open();
    expect(screen.queryByText("Yaqin restoranlardan olib ketish")).not.toBeInTheDocument();
  });

  it('sends the request with the names of the list the address text states, then says it was sent', async () => {
    await open();

    fireEvent.click(screen.getByRole('button', { name: "Restoran ochilsa xabar bering" }));
    await flush();

    // "Andijon tumani" is switched off: it is a row of GET /locations all the same
    expect(post).toHaveBeenCalledWith('/area-demand', { lat: 40.8, lng: 72.3, region: 'Andijon viloyati', district: 'Andijon tumani' });
    expect(screen.getByText("So'rov yuborildi")).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "Restoran ochilsa xabar bering" })).not.toBeInTheDocument();
  });

  // Review of X7 (privacy): the text of an address typed by hand never leaves the phone as a "district"
  it('never sends typed address text: only the tags, or names of GET /locations', async () => {
    useAddressStore.setState({
      addresses: [{ id: 5, title: 'Uy', address: "Navoiy ko'chasi 12-uy 4-xonadon shahri, Vali aka viloyati", lat: 40.8, lng: 72.3, is_default: true }],
      selectedAddressId: 5,
    });
    await open();
    fireEvent.click(screen.getByRole('button', { name: "Restoran ochilsa xabar bering" }));
    await flush();

    expect(post).toHaveBeenCalledWith('/area-demand', { lat: 40.8, lng: 72.3, region: null, district: null });
  });

  it('sends the tags of a tagged address and asks for no list', async () => {
    useAddressStore.setState({
      addresses: [{ id: 5, title: 'Uy', address: "Navoiy ko'chasi 12-uy", lat: 40.8, lng: 72.3, is_default: true, region_id: 1, district_id: 10, region_name: 'Andijon viloyati', district_name: 'Asaka tumani' }],
      selectedAddressId: 5,
    });
    await open();
    fireEvent.click(screen.getByRole('button', { name: "Restoran ochilsa xabar bering" }));
    await flush();

    expect(post).toHaveBeenCalledWith('/area-demand', { lat: 40.8, lng: 72.3, region: 'Andijon viloyati', district: 'Asaka tumani' });
    expect(get.mock.calls.some(([url]) => url === '/locations')).toBe(false);
  });

  it('sends the request without names when the list cannot be read', async () => {
    locationsAnswer = () => Promise.reject(new Error('network'));
    await open();
    fireEvent.click(screen.getByRole('button', { name: "Restoran ochilsa xabar bering" }));
    await flush();

    expect(post).toHaveBeenCalledWith('/area-demand', { lat: 40.8, lng: 72.3, region: null, district: null });
    expect(screen.getByText("So'rov yuborildi")).toBeInTheDocument();
  });

  // Review of X7: the exact pin is not sent at all; the point is rounded to about 100 m on the phone
  it('rounds the pin to three decimals for the question, the request and the cancel', async () => {
    useAddressStore.setState({
      addresses: [{ id: 5, title: 'Uy', address: 'Kuyganyor, Andijon tumani, Andijon viloyati', lat: 40.80044, lng: 72.30051, is_default: true }],
      selectedAddressId: 5,
    });
    await open();
    expect(get).toHaveBeenCalledWith('/area-demand', { params: { lat: 40.8, lng: 72.301 } });

    fireEvent.click(screen.getByRole('button', { name: "Restoran ochilsa xabar bering" }));
    await flush();
    expect(post).toHaveBeenCalledWith('/area-demand', { lat: 40.8, lng: 72.301, region: 'Andijon viloyati', district: 'Andijon tumani' });

    fireEvent.click(screen.getByRole('button', { name: "So'rovni bekor qilish" }));
    await flush();
    expect(remove).toHaveBeenCalledWith('/area-demand', { params: { lat: 40.8, lng: 72.301 } });
    // The pickup list is measured from the pin itself
    expect(get).toHaveBeenCalledWith('/stores', { params: { fulfilment: 'pickup', lat: 40.80044, lng: 72.30051 } });
  });

  it('shows a request made earlier as sent and lets the customer cancel it', async () => {
    demandAnswer = demand(true);
    await open();

    expect(screen.getByText("So'rov yuborildi")).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: "So'rovni bekor qilish" }));
    await flush();

    expect(remove).toHaveBeenCalledWith('/area-demand', { params: { lat: 40.8, lng: 72.3 } });
    expect(screen.getByRole('button', { name: "Restoran ochilsa xabar bering" })).toBeInTheDocument();
  });

  it('says so when the request could not be sent and keeps the button', async () => {
    post.mockRejectedValue(new Error('network'));
    await open();

    fireEvent.click(screen.getByRole('button', { name: "Restoran ochilsa xabar bering" }));
    await flush();

    expect(screen.getByRole('alert')).toHaveTextContent("So'rov yuborilmadi. Qayta urinib ko'ring.");
    expect(screen.getByRole('button', { name: "Restoran ochilsa xabar bering" })).toBeInTheDocument();
  });

  it('hides the request button when requests are switched off', async () => {
    demandAnswer = demand(false, false);
    await open();
    expect(screen.queryByRole('button', { name: "Restoran ochilsa xabar bering" })).not.toBeInTheDocument();
  });

  it('asks nothing for an address without a pin', async () => {
    useAddressStore.setState({ addresses: [{ id: 6, title: 'Ish', address: 'Asaka', lat: null, lng: null, is_default: true, district_id: 3 }], selectedAddressId: 6 });
    await open();
    expect(get).not.toHaveBeenCalled();
    expect(screen.getByText("Bu manzilga hozircha yetkazib beradigan restoran yo'q")).toBeInTheDocument();
  });

  it.each([
    ['ru', 'Самовывоз из ближайших ресторанов', 'Сообщить, когда откроется'],
    ['en', 'Pick up from nearby restaurants', 'Notify me when a restaurant opens'],
  ] as const)('speaks %s', async (language, pickup, notify) => {
    useLanguageStore.setState({ language });
    await open();
    expect(screen.getByText(pickup)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: notify })).toBeInTheDocument();
  });

  it('the store list page shows them under its message', async () => {
    await open(<Stores />);
    expect(screen.getByText("Bu manzilga hozircha yetkazib beradigan restoran yo'q")).toBeInTheDocument();
    expect(screen.getByRole('list', { name: "Yaqin restoranlardan olib ketish" })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: "Restoran ochilsa xabar bering" })).toBeInTheDocument();
  });
});
