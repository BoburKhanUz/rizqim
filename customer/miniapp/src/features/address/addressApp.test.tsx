import { act, fireEvent, render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { platform } from '../../platform';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { useAddressStore } from '../../store/useAddressStore';
import { useLanguageStore } from '../../store/languageStore';
import { makeUser } from '../../test/factories';

// C1-W6: choosing an address and the "no store here" screen in the installed app; what Telegram shows stays as it was

vi.mock('../../components/map/LazyMapPicker', () => ({ default: () => <div data-testid="map" /> }));
vi.mock('./geolocation', async (importOriginal) => ({ ...(await importOriginal<typeof import('./geolocation')>()), getCurrentPosition: vi.fn() }));
vi.mock('../../services/api', () => ({ default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() } }));
const { useBackLayer } = vi.hoisted(() => ({ useBackLayer: vi.fn() }));
vi.mock('../../platform/hooks', async (importOriginal) => ({ ...(await importOriginal<typeof import('../../platform/hooks')>()), useBackLayer }));

import AddressLocationField from './AddressLocationField';
import { GeolocationError, getCurrentPosition } from './geolocation';
import OutOfAreaState from './OutOfAreaState';

const flush = () => act(async () => { for (let i = 0; i < 5; i += 1) await new Promise((resolve) => setTimeout(resolve, 0)); });
const inTheApp = () => vi.spyOn(platform, 'kind', 'get').mockReturnValue('app');
const field = (onClose?: () => void) => render(<AddressLocationField value={{ address: '', lat: null, lng: null }} onChange={() => {}} onClose={onClose} />);

beforeEach(() => {
  useBackLayer.mockReset();
  useLanguageStore.setState({ language: 'uz' });
});

describe('the location permission', () => {
  it('asks for nothing by itself, and says why before it does', () => {
    inTheApp();
    field();
    expect(getCurrentPosition).not.toHaveBeenCalled();
    expect(screen.getByRole('button', { name: 'Joylashuvimni aniqlash' })).toHaveAccessibleDescription(/Manzilni tezroq topish uchun/);
  });

  it.each([
    ['uz', 'Joylashuvimni aniqlash', /ruxsat berilmagan.*Sozlamalar → Ilovalar → Rizqim.*xaritada belgilang/],
    ['ru', 'Определить моё место', /Нет доступа.*Настройки → Приложения → Rizqim.*отметьте.*на карте/],
    ['en', 'Find my location', /not allowed.*Settings → Apps → Rizqim.*on the map/],
  ] as const)('a refusal is explained in %s, without Telegram, and the map and the search stay', async (language, button, reason) => {
    inTheApp();
    useLanguageStore.setState({ language });
    vi.mocked(getCurrentPosition).mockRejectedValue(new GeolocationError('denied'));
    field();
    fireEvent.click(screen.getByRole('button', { name: button }));
    await flush();
    // Right under the button that was tapped (it stands in the map's bottom corner), before every other line
    const said = screen.getByText(reason);
    expect(said.closest('[role="status"]')).toBe(screen.getAllByRole('status')[0]);
    expect(said.compareDocumentPosition(screen.getByRole('button', { name: button })) & Node.DOCUMENT_POSITION_PRECEDING).toBeTruthy();
    expect(said).not.toHaveTextContent('Telegram');
    expect(screen.getByTestId('map')).toBeInTheDocument();
    expect(screen.getByRole('textbox')).toBeEnabled();
  });

  it('in Telegram: no new line, the same words, whatever the language', async () => {
    useLanguageStore.setState({ language: 'ru' });
    vi.mocked(getCurrentPosition).mockRejectedValue(new GeolocationError('denied'));
    field();
    expect(screen.queryByText(/tezroq topish|быстрее/)).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Joylashuvimni aniqlash' }));
    await flush();
    expect(screen.getByText('Joylashuvga ruxsat berilmagan. Telegram yoki qurilma sozlamalaridan ruxsat bering yoki xaritada belgilang.')).toBeInTheDocument();
  });
});

describe('the system back', () => {
  it('closes the open picker', () => {
    const close = vi.fn();
    field(close);
    const [open, onBack] = useBackLayer.mock.lastCall as [boolean, () => void];
    expect(open).toBe(true);
    onBack();
    expect(close).toHaveBeenCalledTimes(1);
  });

  it('is the page’s own where the form cannot be closed', () => {
    field();
    expect(useBackLayer.mock.lastCall?.[0]).toBe(false);
  });
});

describe('no store here: "tell me" for a customer Telegram cannot reach', () => {
  const show = async (telegramId: string | null, requested = false) => {
    useAuthStore.getState().setAuth('token', makeUser({ telegram_id: telegramId }), null, false);
    useAddressStore.setState({ addresses: [{ id: 5, title: 'Uy', address: 'Kuyganyor', lat: 40.8, lng: 72.3, is_default: true }], selectedAddressId: 5 });
    vi.mocked(api.get).mockImplementation((url) => Promise.resolve({ data: { success: true, data: url === '/area-demand' ? { available: true, requested } : [] } }));
    render(
      <QueryClientProvider client={new QueryClient()}>
        <MemoryRouter><OutOfAreaState /></MemoryRouter>
      </QueryClientProvider>,
    );
    await flush();
  };
  const button = () => screen.queryByRole('button', { name: "Restoran ochilsa xabar bering" });

  it.each([null, 'temp_1'])('the app does not promise it (telegram_id: %s)', async (id) => {
    inTheApp();
    await show(id);
    expect(button()).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: "Manzilni o'zgartirish" })).toBeInTheDocument();
  });

  it('the app offers it with a linked Telegram, and says the message comes there', async () => {
    inTheApp();
    await show('555000111');
    expect(button()).toBeInTheDocument();
    expect(screen.getByText(/Telegram orqali bir marta xabar beramiz/)).toBeInTheDocument();
  });

  it('a request made before can still be taken back', async () => {
    inTheApp();
    await show(null, true);
    expect(screen.getByText("So'rov yuborildi")).toBeInTheDocument();
  });

  it('Telegram itself is not asked', async () => {
    await show(null);
    expect(button()).toBeInTheDocument();
  });
});
