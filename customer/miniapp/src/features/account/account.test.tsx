import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { AxiosError, type AxiosAdapter } from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { platform, type PushPermission } from '../../platform';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { makeUser } from '../../test/factories';
import { aMomentLater } from '../../test/later';
import CustomerProfile from '../../pages/CustomerProfile';
import Notifications from '../../pages/Notifications';
import { DialogHost } from '../../components/ui/DialogHost';
import { ErrorFallback } from '../../components/Feedback';
import { useDeletion } from '../account-deletion/state';
import { proofIsOld } from './proof';
import { phoneChangeWaits } from './waits';

// The profile's account rows over the real client and a fake server; the installed app is stood in for by its features
const fixtures = import.meta.glob<Record<string, unknown>>('../../../../../packages/api-spec/fixtures/customer/*.json', { eager: true, import: 'default' });
const fixture = (name: string) => {
  const body = Object.entries(fixtures).find(([path]) => path.endsWith(`/${name}.json`))?.[1];
  if (!body) throw new Error(`no fixture ${name}`);
  return body;
};

const sent: { url: string; body: unknown }[] = [];
let answers: Record<string, { status: number; body: unknown }>;
const SILENT = -1;
let giveUp: (value?: unknown) => void = () => {};
const adapter: AxiosAdapter = async (config) => {
  const url = `${config.method} ${config.url}`;
  sent.push({ url, body: config.data ? JSON.parse(config.data as string) : undefined });
  const { status, body } = answers[url] ?? { status: 200, body: { success: true, data: [] } };
  // As axios does: given up after its timeout, and never without one
  if (status === SILENT) {
    await new Promise((resolve) => (giveUp = config.timeout ? resolve : () => {}));
    throw new AxiosError('timeout', AxiosError.ECONNABORTED, config);
  }
  const response = { data: body, status, statusText: '', headers: {}, config };
  if (status >= 400) throw new AxiosError('refused', 'ERR_BAD_REQUEST', config, null, response);
  return response;
};
const serve = (path: string, status: number, body: unknown) => (answers[path] = { status, body });
const posts = () => sent.filter(({ url }) => url.startsWith('post'));

const PHONE = '+998901234567';
let user: ReturnType<typeof makeUser>;
let foreground: () => void;
let permission: PushPermission;
const request = vi.fn<() => Promise<PushPermission>>();

const turn = () => act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });
const click = async (name: string | RegExp) => {
  fireEvent.click(screen.getByRole('button', { name }));
  await turn();
};
const go = async (name: string | RegExp) => {
  fireEvent.click(screen.getByRole('link', { name }));
  await turn();
};
const typeIn = async (value: string) => {
  aMomentLater();
  fireEvent.change(screen.getByRole('textbox'), { target: { value } });
  await turn();
};
const dialog = () => screen.getByRole('dialog');
const shown = () => document.body;

const before = api.defaults.adapter;
const poll = phoneChangeWaits.poll;
beforeEach(() => {
  api.defaults.adapter = adapter;
  sent.length = 0;
  user = makeUser({ balance: '0.00', phone: PHONE, phone_verified_at: new Date().toISOString() });
  answers = {};
  serve('get /locations', 200, { success: true, data: { regions: [], districts: [] } });
  account({});
  useLanguageStore.setState({ language: 'uz' });
  useDeletion.setState({ available: false, waiting: null });
  permission = 'prompt';
  request.mockReset().mockImplementation(() => Promise.resolve((permission = 'granted')));
  vi.spyOn(platform, 'lifecycle').mockReturnValue({ onActivated: () => () => {}, onBackground: () => () => {}, onForeground: (listener) => ((foreground = listener), () => {}) });
  vi.spyOn(platform, 'push').mockReturnValue({ permission: () => Promise.resolve(permission), request, token: () => Promise.resolve(null), onOpen: () => () => {} });
});
afterEach(() => {
  api.defaults.adapter = before;
  phoneChangeWaits.poll = poll;
});

function account(data: object) {
  serve('get /user', 200, { success: true, data: { user, store: null, sms_verification_required: true, ...data } });
}
const installedApp = () => {
  vi.spyOn(platform.features, 'signOut', 'get').mockReturnValue(true);
  vi.spyOn(platform.features, 'phonePrompt', 'get').mockReturnValue(false);
};

async function show(path = '/profile/settings', page = <CustomerProfile />) {
  useAuthStore.getState().setAuth('token', user, null, true);
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter initialEntries={[path]}>
        {page}
        <DialogHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await turn();
}

describe('the profile in Telegram', () => {
  it('has the number in its form: shown until it is asked to be changed, then sent through the SMS flow', async () => {
    serve('post /phone/send-code', 200, { success: true, message: '' });
    await show('/profile/info');
    expect(screen.queryByRole('textbox', { name: /Telefon/ })).not.toBeInTheDocument();
    await click("O'zgartirish");
    fireEvent.change(screen.getByRole('textbox', { name: /Telefon/ }), { target: { value: '12' } });
    await click('Saqlash');
    expect(screen.getByRole('alert')).toHaveTextContent('+998');
    fireEvent.change(screen.getByRole('textbox', { name: /Telefon/ }), { target: { value: '+998907654321' } });
    await click('Saqlash');
    expect(dialog()).toHaveTextContent('Yangi telefon raqam');
    expect(posts()).toEqual([]);
  });

  it('does not open the page of the app that changes the number', async () => {
    await show('/profile/phone');
    expect(screen.getByRole('heading', { name: "Profil ma'lumotlari" })).toBeInTheDocument();
  });

  it('changes the language', async () => {
    await show();
    await click(/^Til/);
    fireEvent.click(within(dialog()).getByRole('radio', { name: 'Русский' }));
    expect(useLanguageStore.getState().language).toBe('ru');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Настройки' })).toBeInTheDocument();
  });

  it('has nothing of the app: no sign-out, no change of number, no notifications row', async () => {
    await show();
    for (const name of ['Hisobdan chiqish', "Raqamni o'zgartirish", 'Bildirishnomalar']) expect(screen.queryByText(name)).not.toBeInTheDocument();
    expect(screen.queryByText('Hisob')).not.toBeInTheDocument();
    expect(screen.queryByText(/versiyasi/)).not.toBeInTheDocument();
    // A proved number has nothing to turn on: nothing is asked either
    expect(sent.map(({ url }) => url)).not.toContain('get /app/config');
  });

  it('turns on the sign-in by phone for a number that is not proved', async () => {
    user = makeUser({ balance: '0.00', phone: PHONE, phone_verified_at: null });
    account({});
    serve('get /app/config', 200, fixture('app-config.ok'));
    serve('post /phone/send-code', 200, { success: true, message: '' });
    serve('post /phone/verify-code', 200, { success: true, message: '', user });
    await show();
    await click(/^Telefon orqali kirishni yoqish/);
    await click('Kod olish');
    await typeIn('123456');
    expect(posts()).toEqual([
      { url: 'post /phone/send-code', body: { phone: PHONE } },
      { url: 'post /phone/verify-code', body: { phone: PHONE, code: '123456' } },
    ]);
    expect(dialog()).toHaveTextContent('Tayyor.');
    await click('Tayyor');
    expect(screen.queryByRole('button', { name: /^Telefon orqali kirishni yoqish/ })).not.toBeInTheDocument();
  });

  it('does not offer it while the app is off, nor when the server does not say', async () => {
    user = makeUser({ balance: '0.00', phone: PHONE, phone_verified_at: null });
    account({});
    serve('get /app/config', 503, { success: false, message: '', data: { reason: 'customer_app_off' } });
    await show();
    expect(screen.queryByText('Telefon orqali kirishni yoqish')).not.toBeInTheDocument();
  });

  it('a number of another account: its own text', async () => {
    user = makeUser({ balance: '0.00', phone: PHONE, phone_verified_at: null });
    account({});
    serve('get /app/config', 200, fixture('app-config.ok'));
    serve('post /phone/send-code', 409, { success: false, message: 'x', data: { reason: 'phone_linked_to_another_account' } });
    await show();
    await click(/^Telefon orqali kirishni yoqish/);
    await click('Kod olish');
    expect(screen.getByRole('alert')).toHaveTextContent('Bu raqam boshqa hisobga ulangan');
  });

  it('offers the deletion only when the server allows it', async () => {
    await show();
    expect(screen.queryByRole('link', { name: "Hisobni o'chirish" })).not.toBeInTheDocument();
  });

  it('opens the deletion', async () => {
    account({ account_deletion: true });
    await show();
    await go("Hisobni o'chirish");
    expect(shown()).toHaveTextContent("Nima o'chadi");
    expect(posts()).toEqual([]);
  });
});

describe('the profile in the installed app', () => {
  beforeEach(installedApp);

  it('signs out after a question', async () => {
    await show();
    await click('Hisobdan chiqish');
    expect(useAuthStore.getState().token).toBe('token');
    const yes = within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Chiqish' });
    fireEvent.click(yes); // the second tap of a double one
    await turn();
    expect(useAuthStore.getState().token).toBe('token');
    aMomentLater();
    fireEvent.click(yes);
    await turn();
    expect(useAuthStore.getState().token).toBeNull();
  });

  it('shows its version, for whoever writes to support', async () => {
    vi.spyOn(platform, 'version').mockResolvedValue('1.4.0');
    await show();
    expect(screen.getByText('Ilova versiyasi: 1.4.0')).toBeInTheDocument();
  });

  it('does not let the number be typed over: it changes in its own steps', async () => {
    await show('/profile');
    await go('Profilni tahrirlash');
    expect(screen.queryByRole('textbox', { name: /Telefon/ })).not.toBeInTheDocument();
    await click("O'zgartirish");
    expect(screen.getByRole('heading', { name: "Raqamni o'zgartirish" })).toBeInTheDocument();
    expect(posts()).toEqual([]);
  });

  it('saves the name alone', async () => {
    await show('/profile/info');
    serve('post /user/profile', 200, { success: true, data: {} });
    fireEvent.click(screen.getByRole('button', { name: 'Saqlash' }));
    await turn();
    expect(posts()).toEqual([{ url: 'post /user/profile', body: { name: user.name } }]);
  });

  it('changes the number: the old one is proved, then the new one', async () => {
    serve('post /me/phone-change', 200, fixture('phone-change.200.old_phone'));
    serve('post /me/phone-change/prove', 200, fixture('phone-change-prove.200.proved'));
    serve('post /me/phone-change/finish', 200, fixture('phone-change-finish.200'));
    await show();
    await go("Raqamni o'zgartirish");
    await typeIn('907654321');
    await click('Davom etish');
    expect(shown()).toHaveTextContent('+998 90 123 45 67');
    await typeIn('111111');
    expect(shown()).toHaveTextContent('+998 90 765 43 21');
    await typeIn('222222');
    const token = (fixture('phone-change.200.old_phone').data as { change_token: string }).change_token;
    expect(posts()).toEqual([
      { url: 'post /me/phone-change', body: { new_phone: '+998907654321' } },
      { url: 'post /me/phone-change/prove', body: { change_token: token, code: '111111' } },
      { url: 'post /me/phone-change/finish', body: { change_token: token, code: '222222' } },
    ]);
    expect(shown()).toHaveTextContent("Raqamingiz o'zgardi: +998 90 765 43 21");
    expect(useAuthStore.getState().user?.phone).toBe('+998907654321');
  });

  it('without an answer at any step it says so, and one may leave', async () => {
    const steps = [
      ['post /me/phone-change', 'phone-change.200.old_phone'],
      ['post /me/phone-change/prove', 'phone-change-prove.200.proved'],
      ['post /me/phone-change/finish', 'phone-change-finish.200'],
    ] as const;
    await show();
    await go("Raqamni o'zgartirish");
    for (const [index, [path, name]] of steps.entries()) {
      serve(path, SILENT, null);
      await typeIn(index === 0 ? '907654321' : '111111');
      if (index === 0) await click('Davom etish');
      expect(screen.queryByRole('button', { name: 'Orqaga' })).not.toBeInTheDocument();
      giveUp();
      await turn();
      expect(screen.getByRole('alert')).toHaveTextContent("Internet yo'q");
      expect(screen.getByRole('button', { name: 'Orqaga' })).toBeInTheDocument();
      serve(path, 200, fixture(name));
      await click('Davom etish');
    }
    expect(shown()).toHaveTextContent("Raqamingiz o'zgardi");
  });

  it('or is proved in Telegram: the number to press, and the answer is found on the way back', async () => {
    serve('post /me/phone-change', 200, fixture('phone-change.200.telegram'));
    serve('post /me/phone-change/prove', 200, fixture('phone-change-prove.200.pending'));
    await show();
    await go("Raqamni o'zgartirish");
    await typeIn('907654321');
    await click('Davom etish');
    expect(shown()).toHaveTextContent('47');
    act(() => foreground());
    await turn();
    expect(shown()).toHaveTextContent('47');
    serve('post /me/phone-change/prove', 200, fixture('phone-change-prove.200.proved'));
    act(() => foreground());
    await turn();
    expect(shown()).toHaveTextContent('Endi yangi raqamga kelgan kodni yozing');
  });

  it('asks Telegram for the answer by itself too, and stops at a refusal', async () => {
    phoneChangeWaits.poll = 20;
    serve('post /me/phone-change', 200, fixture('phone-change.200.telegram'));
    serve('post /me/phone-change/prove', 410, fixture('phone-change-prove.410.denied'));
    await show();
    await go("Raqamni o'zgartirish");
    await typeIn('907654321');
    await click('Davom etish');
    expect(await screen.findByText(/Telegram'da rad etildi/)).toBeInTheDocument();
    const asked = posts().length;
    await act(async () => { await new Promise((resolve) => setTimeout(resolve, 60)); });
    expect(posts()).toHaveLength(asked);
    await click('Boshidan boshlash');
    expect(screen.getByRole('textbox')).toHaveValue('');
    expect(screen.getByRole('button', { name: 'Davom etish' })).toBeDisabled();
  });

  it.each(['uz', 'ru', 'en'] as const)('every refusal has a text of its own (%s)', async (language) => {
    useLanguageStore.setState({ language });
    await show();
    await go(/^(Raqamni o'zgartirish|Изменить номер|Change number)/);
    const said = new Set<string>();
    for (const [status, name] of [[422, 'phone-change.422.same_phone'], [409, 'phone-change.409.review_account'], [403, 'phone-change.403.not_app_session']] as const) {
      serve('post /me/phone-change', status, fixture(name));
      await typeIn('907654321');
      fireEvent.submit(screen.getByRole('textbox').closest('form') as HTMLFormElement);
      await turn();
      said.add(screen.getByRole('alert').textContent ?? '');
    }
    expect(said.size).toBe(3);
  });

  it.each([
    ['without Telegram, 149 days', null, 149, false],
    ['without Telegram, 151 days', null, 151, true],
    ['an invitation nobody took, 151 days', 'temp_1', 151, true],
    ['with Telegram, 400 days', '77', 400, false],
  ])('asks for the number to be proved again: %s', (_who, telegram_id, days, asked) => {
    expect(proofIsOld({ phone: PHONE, telegram_id, phone_verified_at: new Date(Date.now() - days * 86_400_000).toISOString() })).toBe(asked);
  });

  it.each([
    ['granted', 'Yoqilgan', false],
    ['prompt', 'Buyurtma holatini telefoningizga yuboraylikmi?', true],
    ['denied', 'Telefon sozlamalarida', false],
    ['unsupported', 'Bu telefonda bildirishnoma ishlamaydi', false],
  ] as const)('notifications %s: says so on their page', async (state, said, canAsk) => {
    permission = state;
    await show('/notifications', <Notifications />);
    expect(document.body.textContent).toContain(said);
    expect(screen.queryByRole('button', { name: 'Yoqish' }) !== null).toBe(canAsk);
    expect(request).not.toHaveBeenCalled();
    if (canAsk) {
      await click('Yoqish');
      expect(document.body.textContent).toContain('Yoqilgan');
    }
  });

  it.each([
    ['granted', 'Yoqilgan', false],
    ['prompt', "O'chirilgan.", true],
    ['denied', 'Telefon sozlamalarida', false],
    ['unsupported', 'Bu telefonda bildirishnoma ishlamaydi', false],
  ] as const)('notifications %s: and in the settings', async (state, said, canAsk) => {
    permission = state;
    await show();
    expect(document.body.textContent).toContain(said);
    if (canAsk) await click('Yoqish');
    expect(screen.queryByRole('button', { name: 'Yoqish' })).not.toBeInTheDocument();
    expect(request).toHaveBeenCalledTimes(canAsk ? 1 : 0);
  });
});

describe('an app that failed to start', () => {
  it('the installed app never sends anyone to Telegram', () => {
    installedApp();
    const reload = vi.spyOn(platform, 'reload').mockImplementation(() => {});
    render(<ErrorFallback error="x" reopen />);
    expect(document.body.textContent).not.toMatch(/Telegram/);
    fireEvent.click(screen.getByRole('button', { name: 'Qayta urinish' }));
    expect(reload).toHaveBeenCalled();
    useAuthStore.getState().setAuth('token', user, null, true);
    fireEvent.click(screen.getByRole('button', { name: 'Qayta kirish' }));
    expect(useAuthStore.getState().token).toBeNull();
  });
});
