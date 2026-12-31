import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { openExternalLink } from '../lib/openMap';
import { useMainButtonFallback } from '../hooks/useMainButton';
import { platform } from '../platform';
import { makeStore, makeUser } from '../test/factories';
import CustomerProfile from './CustomerProfile';

// The profile refreshes the signed-in user from GET /user: the cashback balance must stay a number in the store

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: {} }));
vi.mock('../lib/openMap', () => ({ openExternalLink: vi.fn() }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

const get = vi.mocked(api.get);

const renderAt = (path: string) =>
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter initialEntries={[path]}>
        <CustomerProfile />
      </MemoryRouter>
    </QueryClientProvider>,
  );
const flush = () => act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });

beforeEach(() => {
  useAuthStore.getState().setAuth('token', makeUser({ balance: '0.00' }), makeStore(), false);
  get.mockImplementation((url) => {
    if (url === '/user') {
      return Promise.resolve({
        data: { success: true, data: { user: makeUser({ balance: '125000.00', name: 'Yangi Ism' }), store: null, sms_verification_required: false } },
      });
    }
    return Promise.resolve({ data: { success: true, data: url === '/locations' ? { regions: [], districts: [] } : [] } });
  });
});

describe('CustomerProfile: refreshing the user', () => {
  it('keeps the balance a number, not the decimal string the API sent', async () => {
    renderAt('/profile');
    await flush();

    const { user } = useAuthStore.getState();
    expect(user?.name).toBe('Yangi Ism');
    expect(user?.balance).toBe(125000);
    expect(typeof user?.balance).toBe('number');
  });
});

// Review finding 1: a referral bonus taken back after the referrer spent it leaves the balance below zero
describe('CustomerProfile: a negative keshbek balance', () => {
  it('shows it as a debt the next bonus pays off, never as spendable money', async () => {
    get.mockImplementation((url) => {
      if (url === '/user') {
        return Promise.resolve({
          data: { success: true, data: { user: makeUser({ balance: '-5000.00' }), store: null, sms_verification_required: false } },
        });
      }
      return Promise.resolve({ data: { success: true, data: url === '/locations' ? { regions: [], districts: [] } : [] } });
    });
    renderAt('/profile');
    await flush();

    expect(useAuthStore.getState().user?.balance).toBe(-5000);
    const amount = screen.getByTestId('profile-cashback');
    expect(amount.textContent).toMatch(/^−\s?5\s?000/);
    expect(amount.className).toContain('text-danger');
    expect(screen.getByText(/keyingi bonusdan yopiladi/)).toBeTruthy();
  });
});

describe('CustomerProfile: the list', () => {
  const pages = (delivered: number, more = false) =>
    get.mockImplementation((url) => {
      if (url === '/user') return Promise.resolve({ data: { success: false } });
      if (url === '/orders') {
        const items = Array.from({ length: delivered }, (_, id) => ({ id, uuid: `u${id}`, status: 'delivered' }));
        return Promise.resolve({ data: { success: true, data: items, meta: { next_cursor: more ? 'next' : null } } });
      }
      return Promise.resolve({ data: { success: true, data: url === '/notifications' ? { items: [{ id: 1, is_read: false }, { id: 2, is_read: true }], unread_count: 1 } : [] } });
    });

  it('leads to every page of the person, and says what is new', async () => {
    pages(1);
    renderAt('/profile');
    await flush();
    const to = Object.fromEntries(screen.getAllByRole('link').map((link) => [link.getAttribute('href'), link.textContent]));
    expect(Object.keys(to)).toEqual(['/profile/info', '/orders', '/profile/addresses', '/profile/invite', '/notifications', '/complaints', '/profile/settings']);
    expect(to['/notifications']).toContain('1 ta yangi');
    expect(screen.queryByText('Doimiy mijoz')).not.toBeInTheDocument();
  });

  it('says nothing of orders before the first one is delivered', async () => {
    pages(0);
    renderAt('/profile');
    await flush();
    expect(screen.queryByText(/buyurtma yetkazildi/)).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Buyurtmalarim' })).not.toBeInTheDocument();
  });

  it.each([[2, false, '2 ta buyurtma yetkazildi', false], [3, false, '3 ta buyurtma yetkazildi', true], [50, true, '50+ ta buyurtma yetkazildi', true]])(
    'counts the delivered orders: %i of them, more %s', async (delivered, more, said, regular) => {
      pages(delivered, more);
      renderAt('/profile');
      await flush();
      expect(screen.getByText(said)).toBeInTheDocument();
      expect(screen.queryByText('Doimiy mijoz') !== null).toBe(regular);
    });
});

// Owner decision 3 (and review 6): the bonus is given after the friend's first order of at least 50 000 so'm, paid
// online through RIZQIM, is delivered: the page names the minimum and the online payment, and promises no more
describe('CustomerProfile: the invitation', () => {
  it.each([
    ['uz', /RIZQIM'da onlayn to'laydi, taomlar kamida 50\s000/, /Yetkazish puli 50\s000/, /so'mdo'stingiz uchun sizga keshbek/],
    ['ru', /онлайн в RIZQIM, блюда от 50\s000/, /Доставка в 50\s000.* не входит/, /кешбэк вам за приглашённого друга/],
    ['en', /first RIZQIM order online, dishes from.*50[\s,]000/, /Delivery does not count towards.*50[\s,]000/, /cashback for you, for inviting a friend/],
  ] as const)('says its conditions (%s)', async (language, order, delivery, whose) => {
    useLanguageStore.setState({ language });
    renderAt('/profile/invite');
    await flush();
    const said = document.body.textContent ?? '';
    expect(said).toMatch(order);
    expect(said).toMatch(delivery);
    // The one who invites gets it, not the friend (backend: ReferralService)
    expect(said).toMatch(whose);
    expect(said).toMatch(/5[\s,]000/);
    expect(said).toMatch(/10/);
    expect(said).not.toMatch(/muvaffaqiyatli|успешного|successful|har bir|кажд|every|each/);
    useLanguageStore.setState({ language: 'uz' });
  });

  it('shares the link of this very person', async () => {
    const share = vi.spyOn(platform, 'share').mockImplementation(() => {});
    renderAt('/profile/invite');
    await flush();
    const { id } = useAuthStore.getState().user ?? {};
    expect(screen.getByText(`rizqim_${id}`)).toBeInTheDocument();
    act(() => useMainButtonFallback.getState().onClick());
    expect(share).toHaveBeenCalledWith(expect.stringMatching(new RegExp(`^https://t\\.me/.+\\?start=rizqim_${id}$`)), expect.any(String));
  });
});

// The legal documents stay one tap away in the settings (the first-launch notice is shown only once)
describe('CustomerProfile: documents', () => {
  it.each([
    ['uz', "Ma'lumot", 'Foydalanish shartlari', 'Maxfiylik siyosati'],
    ['ru', 'Информация', 'Условия использования', 'Политика конфиденциальности'],
    ['en', 'Information', 'Terms of Use', 'Privacy Policy'],
  ] as const)('links the Terms of Use and the Privacy Policy, opened through Telegram (%s)', async (language, title, terms, privacy) => {
    useLanguageStore.setState({ language });
    renderAt('/profile/settings');
    await flush();

    const documents = screen.getByRole('region', { name: title });
    expect(within(documents).getByRole('link', { name: terms })).toHaveAttribute('href', 'https://rizqim.uz/shartlar');
    const link = within(documents).getByRole('link', { name: privacy });
    expect(link).toHaveAttribute('href', 'https://rizqim.uz/maxfiylik');
    fireEvent.click(link);
    expect(openExternalLink).toHaveBeenCalledWith('https://rizqim.uz/maxfiylik');
    useLanguageStore.setState({ language: 'uz' });
  });
});
