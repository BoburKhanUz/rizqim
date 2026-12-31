import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import { useAddressStore } from '../store/useAddressStore';
import { useLanguageStore } from '../store/languageStore';
import { useMainButtonFallback } from '../hooks/useMainButton';
import { DialogHost } from '../components/ui/DialogHost';
import { makeStore, makeUser } from '../test/factories';
import { aMomentLater } from '../test/later';
import CustomerProfile from './CustomerProfile';

// A saved address is never tagged with a district its map pin is not in, and its card says each place once

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: {} }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));
vi.mock('../components/map/LazyMapPicker', () => ({ default: () => null }));
vi.mock('../features/address/geolocation', async (original) => ({
  ...(await original<typeof import('../features/address/geolocation')>()),
  getCurrentPosition: vi.fn(async () => ({ lat: 40.8, lng: 72.3 })),
}));

const get = vi.mocked(api.get);
const flush = async () => {
  for (let i = 0; i < 3; i += 1) await act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });
};

// Only Asaka is switched on in Andijon viloyati
const LOCATIONS = {
  regions: [{ id: 2, name: 'Andijon viloyati', is_active: true }],
  districts: [
    { id: 20, region_id: 2, name: 'Andijon tumani', is_active: false },
    { id: 21, region_id: 2, name: 'Asaka tumani', is_active: true },
  ],
};

const ANDIJON_TEXT = 'D136, Kuyganyor, Andijon tumani, Andijon viloyati';

let place: Record<string, unknown>;

beforeEach(() => {
  useLanguageStore.setState({ language: 'uz' });
  useAddressStore.setState({ addresses: [], selectedAddressId: null });
  useAuthStore.getState().setAuth('token', makeUser(), makeStore(), false);
  get.mockReset();
  get.mockImplementation((url) => {
    if (url === '/locations') return Promise.resolve({ data: { success: true, data: LOCATIONS } });
    if (url === '/geocode/reverse') return Promise.resolve({ data: { success: true, data: place } });
    if (url === '/user') return Promise.resolve({ data: { success: false } });
    return Promise.resolve({ data: { success: true, data: [] } });
  });
});

async function open() {
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter initialEntries={['/profile/addresses']}>
        <CustomerProfile />
        <DialogHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await flush();
}

it('an address is read aloud whole: two of the same name can be told apart', async () => {
  const address = { title: 'Uy', lat: 41.28, lng: 69.2 };
  useAddressStore.setState({ addresses: [{ ...address, id: 1, address: 'Chilonzor 9', is_default: true }, { ...address, id: 2, address: 'Yunusobod 4', is_default: false }], selectedAddressId: 1 });
  await open();
  // The words on it are its name (WCAG 2.5.3); which one is chosen is said by its state
  expect(screen.getByRole('button', { name: 'Uy Chilonzor 9' })).toBePressed();
  expect(screen.getByRole('button', { name: 'Uy Yunusobod 4' })).not.toBePressed();
});

async function addByLocation() {
  act(() => useMainButtonFallback.getState().onClick());
  fireEvent.change(screen.getByRole('textbox', { name: 'Manzil nomi (masalan: Uyim, Ofis)' }), { target: { value: 'Uyi' } });
  fireEvent.click(screen.getByRole('button', { name: 'Joylashuvimni aniqlash' }));
  await flush();
  fireEvent.click(screen.getByRole('button', { name: 'Manzilni saqlash' }));
  await flush();
}

const saved = () => useAddressStore.getState().addresses[0];
const cardText = () => screen.getByRole('button', { name: /^Uyi / }).textContent ?? '';

describe('CustomerProfile: the district of a pinned address', () => {
  it('leaves the district empty when the pin is in a district that is not active', async () => {
    place = { address: ANDIJON_TEXT, lat: 40.8, lng: 72.3, district: 'Andijon tumani', region: 'Andijon viloyati' };
    await open();
    await addByLocation();

    expect(saved().district_id).toBeUndefined();
    expect(saved().district_name).toBeUndefined();
    expect(saved().region_id).toBe(2);
    expect(cardText()).not.toContain('Asaka');
    expect(cardText().match(/Andijon viloyati/g)).toHaveLength(1);
  });

  it('tags the district the geocoder names, whatever its spelling', async () => {
    place = { address: 'Navoiy, 5, Асака тумани', lat: 40.8, lng: 72.3, district: 'Асака тумани', region: 'Андижон вилояти' };
    await open();
    await addByLocation();

    expect(saved().district_id).toBe(21);
    expect(saved().region_id).toBe(2);
  });

  it('shows an already saved wrong tag no more, and clears it on the next edit', async () => {
    useAddressStore.setState({
      addresses: [{
        id: 5, title: 'Uyi', address: ANDIJON_TEXT, lat: 40.8, lng: 72.3, is_default: true,
        region_id: 2, district_id: 21, region_name: 'Andijon viloyati', district_name: 'Asaka tumani',
      }],
      selectedAddressId: 5,
    });
    await open();

    expect(cardText()).not.toContain('Asaka');
    expect(cardText().match(/Andijon viloyati/g)).toHaveLength(1);

    fireEvent.click(screen.getByRole('link', { name: 'Manzilni tahrirlash: Uyi' }));
    fireEvent.click(screen.getByRole('button', { name: "O'zgarishlarni saqlash" }));
    await flush();

    expect(saved().district_id).toBeUndefined();
    expect(saved().district_name).toBeUndefined();
    expect(saved().region_id).toBe(2);
  });
});

it('an address is deleted from its own page, after a question', async () => {
  const address = { title: 'Uy', lat: 41.28, lng: 69.2 };
  useAddressStore.setState({ addresses: [{ ...address, id: 1, address: 'Chilonzor 9', is_default: true }, { ...address, id: 2, title: 'Ish', address: 'Yunusobod 4', is_default: false }], selectedAddressId: 1 });
  await open();
  fireEvent.click(screen.getByRole('link', { name: 'Manzilni tahrirlash: Uy' }));
  fireEvent.click(screen.getByRole('button', { name: "Manzilni o'chirish" }));
  expect(useAddressStore.getState().addresses).toHaveLength(2);
  await screen.findByRole('alertdialog');
  aMomentLater();
  fireEvent.click(screen.getByRole('button', { name: "O'chirish" }));
  await flush();
  expect(useAddressStore.getState().addresses.map(({ id }) => id)).toEqual([2]);
  expect(screen.getByRole('button', { name: 'Ish Yunusobod 4' })).toBePressed();
});

it('a new address can be begun without a connection: the addresses are kept on the phone', async () => {
  await open();
  expect(useMainButtonFallback.getState()).toMatchObject({ text: "Yangi manzil qo'shish", enabled: true, needsNetwork: false });
});
