import { formatDate } from '@rizqim/ui';
import { act, fireEvent, render, screen } from '@testing-library/react';
import type { AxiosAdapter } from 'axios';
import { AxiosError } from 'axios';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { platform } from '../../platform';
import api from '../../services/api';
import { noteLaunchRefused, resetLaunch } from '../../lib/launch';
import { signOut, useSessionStatus } from '../../lib/session';
import { useAddressStore } from '../../store/useAddressStore';
import { useAuthStore } from '../../store/authStore';
import { useCartStore } from '../../store/cartStore';
import { useLanguageStore } from '../../store/languageStore';
import { makeUser } from '../../test/factories';
import { aMomentLater } from '../../test/later';
import { DeletionPage } from './DeletionPage';
import { WaitingScreen } from './WaitingScreen';
import { setWaiting, useDeletion } from './state';

const fixtures = import.meta.glob<{ data: Record<string, unknown> }>('../../../../../packages/api-spec/fixtures/customer/*.json', { eager: true, import: 'default' });
const fixture = (name: string) => {
  const body = Object.entries(fixtures).find(([path]) => path.endsWith(`/${name}.json`))?.[1];
  if (!body) throw new Error(`no fixture ${name}`);
  return body;
};

// The real client over a fake server: what the interceptors hear is part of what is tested
const sent: { url: string; body: unknown }[] = [];
let answers: Record<string, { status: number; body: unknown }>;
const SILENT = -1;
let giveUp: (value?: unknown) => void = () => {};
const adapter: AxiosAdapter = async (config) => {
  sent.push({ url: `${config.method} ${config.url}`, body: config.data ? JSON.parse(config.data as string) : undefined });
  const { status, body } = answers[`${config.method} ${config.url}`] ?? { status: 0, body: null };
  // As axios does: given up after its timeout, and never without one
  if (status === SILENT) {
    await new Promise((resolve) => (giveUp = config.timeout ? resolve : () => {}));
    throw new AxiosError('timeout', AxiosError.ECONNABORTED, config);
  }
  if (status === 0) throw new AxiosError('Network Error', AxiosError.ERR_NETWORK, config);
  const response = { data: body, status, statusText: '', headers: {}, config };
  if (status >= 400) throw new AxiosError('refused', 'ERR_BAD_REQUEST', config, null, response);
  return response;
};
const serve = (path: string, status: number, body: unknown) => (answers[path] = { status, body });
const CODE = 'post /me/deletion/code';
const ASK = 'post /me/deletion';
const CANCEL = 'post /me/deletion/cancel';

const turn = () => act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });
const click = async (name: string | RegExp) => {
  aMomentLater();
  fireEvent.click(screen.getByRole('button', { name }));
  await turn();
};
const typeCode = async (code = '123456') => {
  fireEvent.change(screen.getByRole('textbox'), { target: { value: code } });
  await turn();
};
const text = () => document.body.textContent ?? '';
const onClose = vi.fn();
const open = () => render(<MemoryRouter><DeletionPage onClose={onClose} /></MemoryRouter>);

const before = api.defaults.adapter;
beforeEach(() => {
  api.defaults.adapter = adapter;
  sent.length = 0;
  answers = {};
  onClose.mockReset();
  serve(CODE, 200, fixture('deletion.code'));
  serve(ASK, 200, fixture('deletion.post.pending'));
  serve(CANCEL, 200, fixture('deletion.cancel'));
  useAuthStore.getState().setAuth('token', makeUser({ balance: '15000.00', phone: '+998901234567', phone_verified_at: '2026-12-01T00:00:00Z' }), null, false);
  useDeletion.setState({ available: true, waiting: null });
  useLanguageStore.setState({ language: 'uz' });
});
afterEach(() => {
  api.defaults.adapter = before;
});

describe('asking for a deletion', () => {
  it('says what is lost and what stays before anything is sent', async () => {
    open();
    expect(text()).toMatch(/14 kundan keyin/);
    expect(text()).toMatch(/Keshbekingiz: 15\s000/);
    expect(text()).toMatch(/Saqlangan manzillaringiz/);
    expect(text()).toMatch(/Buyurtmalar, to'lovlar va cheklar/);
    expect(text()).toMatch(/Qarz yoki cheklov/);
    expect(text()).toMatch(/avval pul qaytariladi/);
    expect(sent).toEqual([]);
    // The cashback has to be given up in so many words
    expect(screen.getByRole('button', { name: 'Davom etish' })).toBeDisabled();
    fireEvent.click(screen.getByRole('checkbox'));
    await click('Davom etish');
    expect(sent).toEqual([{ url: CODE, body: undefined }]);
  });

  // AccountEraser::stripOrders and ErasedAccountMarkers on the server; infra/landing/site/hisobni-ochirish.html says the same
  it.each([
    ['uz', /cheklar yozuvi: ismingiz, raqamingiz va manzilingizsiz/, /12 oygacha/, /Qarzingiz: 15\s000.*12 oygacha/],
    ['ru', /чеках: без имени, номера и адреса/, /до 12 месяцев/, /Ваш долг: 15\s000.*до 12 месяцев/],
    ['en', /receipts: without your name, number or address/, /up to 12 months/, /Your debt: 15[\s,]000.*up to 12 months/],
  ] as const)('says what the records keep and how long a debt or a restriction is remembered (%s)', (language, orders, mark, debt) => {
    useLanguageStore.setState({ language });
    const { unmount } = open();
    expect(text()).toMatch(orders);
    expect(text()).toMatch(mark);
    unmount();
    useAuthStore.getState().setAuth('token', makeUser({ balance: '-15000.00' }), null, false);
    open();
    expect(text()).toMatch(debt);
  });

  it('the account can be kept, also from the page itself', async () => {
    open();
    await click('Hisobni saqlash');
    expect(onClose).toHaveBeenCalled();
    expect(sent).toEqual([]);
  });

  it('is sent with the code and the cashback given up; Telegram then shows the waiting screen', async () => {
    open();
    fireEvent.click(screen.getByRole('checkbox'));
    await click('Davom etish');
    expect(text()).toContain('+998 90 123 45 67');
    await typeCode();
    expect(sent.at(-1)).toEqual({ url: ASK, body: { code: '123456', forfeit_keshbek: true } });
    expect(useDeletion.getState().waiting?.executeAfter).toBe(fixture('deletion.post.pending').data.execute_after);
  });

  it('without cashback there is nothing to agree to, and a debt is named', async () => {
    useAuthStore.getState().updateUser({ balance: -5000 });
    open();
    expect(text()).toMatch(/Qarzingiz: 5\s000/);
    expect(screen.queryByRole('checkbox')).not.toBeInTheDocument();
    await click('Davom etish');
    await typeCode();
    expect(sent.at(-1)?.body).toEqual({ code: '123456' });
  });

  it('the installed app says goodbye, then signs out', async () => {
    vi.spyOn(platform.features, 'signOut', 'get').mockReturnValue(true);
    useAuthStore.getState().updateUser({ balance: 0 });
    open();
    await click('Davom etish');
    await typeCode();
    expect(screen.getByRole('heading', { name: "So'rovingiz qabul qilindi" })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Orqaga' })).not.toBeInTheDocument();
    expect(text()).toContain('qayta kiring');
    await click('Tushunarli');
    expect(useAuthStore.getState().token).toBeNull();
  });

  const REFUSALS = [
    [409, 'deletion.409.active_orders'],
    [409, 'deletion.409.staff_account'],
    [503, 'deletion.503.sms_failed'],
    [403, 'deletion.403.account_deletion_off'],
  ] as const;
  it.each(['uz', 'ru', 'en'] as const)('every refusal of the server has a text of its own (%s)', async (language) => {
    useLanguageStore.setState({ language });
    useAuthStore.getState().updateUser({ balance: 0 });
    const said = new Set<string>();
    for (const [status, name] of REFUSALS) {
      serve(CODE, status, fixture(name));
      const { unmount } = open();
      fireEvent.click(screen.getAllByRole('button').find((button) => /Davom|Продолжить|Continue/.test(button.textContent ?? '')) as HTMLElement);
      await turn();
      const alert = screen.getByRole('alert').textContent ?? '';
      expect(alert.length).toBeGreaterThan(15);
      said.add(alert);
      unmount();
    }
    expect(said.size).toBe(REFUSALS.length);
  });

  it('a wrong code can be corrected; an off switch takes the offer away', async () => {
    useAuthStore.getState().updateUser({ balance: 0 });
    open();
    await click('Davom etish');
    serve(ASK, 422, fixture('deletion.422.code_invalid'));
    await typeCode('111111');
    expect(text()).toContain("Kod noto'g'ri");
    serve(ASK, 403, fixture('deletion.403.account_deletion_off'));
    await typeCode('123456');
    expect(useDeletion.getState().available).toBe(false);
  });

  it('cashback that changed meanwhile is shown and agreed to again', async () => {
    useAuthStore.getState().updateUser({ balance: 0 });
    open();
    await click('Davom etish');
    serve(ASK, 422, fixture('deletion.422.keshbek_confirmation_required'));
    await typeCode();
    expect(text()).toMatch(/Keshbekingiz o'zgardi: 15\s000/);
    expect(screen.getByRole('button', { name: 'Davom etish' })).toBeDisabled();
  });

  describe('cashback this screen did not know of costs no second SMS', () => {
    const agreeAgain = async () => {
      useAuthStore.getState().updateUser({ balance: 0 });
      open();
      await click('Davom etish');
      serve(ASK, 422, fixture('deletion.422.keshbek_confirmation_required'));
      await typeCode();
      fireEvent.click(screen.getByRole('checkbox'));
      sent.length = 0;
    };

    it('the code that was typed goes again once it is agreed to', async () => {
      await agreeAgain();
      serve(ASK, 200, fixture('deletion.post.pending'));
      await click('Davom etish');
      expect(sent).toEqual([{ url: ASK, body: { code: '123456', forfeit_keshbek: true } }]);
      expect(useDeletion.getState().waiting).not.toBeNull();
    });

    it('a code that ran out meanwhile: the code screen, which can send a new one', async () => {
      await agreeAgain();
      serve(ASK, 422, fixture('deletion.422.code_invalid'));
      await click('Davom etish');
      expect(text()).toContain("Kod noto'g'ri");
      serve(ASK, 200, fixture('deletion.post.pending'));
      await typeCode('654321');
      expect(sent.at(-1)?.body).toEqual({ code: '654321', forfeit_keshbek: true });
    });

    it('no connection: the same code can be sent once more', async () => {
      await agreeAgain();
      delete answers[ASK];
      await click('Davom etish');
      expect(screen.getByRole('alert')).toHaveTextContent("Internetni tekshirib, qayta urinib ko'ring");
      serve(ASK, 200, fixture('deletion.post.pending'));
      await click('Davom etish');
      expect(sent.filter(({ url }) => url.startsWith('post')).map(({ url }) => url)).toEqual([ASK, ASK]);
    });

    it('an account without a proved phone is not asked for a code, either', async () => {
      useAuthStore.getState().updateUser({ balance: 0 });
      serve(CODE, 422, fixture('deletion.422.phone_not_verified'));
      serve(ASK, 422, fixture('deletion.422.keshbek_confirmation_required'));
      open();
      await click('Davom etish');
      await click("O'chirishni so'rash");
      fireEvent.click(screen.getByRole('checkbox'));
      sent.length = 0;
      serve(ASK, 200, fixture('deletion.post.pending'));
      await click('Davom etish');
      expect(sent).toEqual([{ url: ASK, body: { forfeit_keshbek: true } }]);
    });
  });

  it.each([
    ['uz', /manzillaringiz: ular faqat shu qurilmada/, /Bir martalik promokod.*12 oygacha/],
    ['ru', /адреса: они хранятся только на этом устройстве/, /Одноразовые промокоды.*до 12 месяцев/],
    ['en', /addresses: they are kept on this device only/, /One-time promo codes.*up to 12 months/],
  ] as const)('says where the addresses are, and that used promo codes are remembered (%s)', (language, addresses, promo) => {
    useLanguageStore.setState({ language });
    open();
    expect(text()).toMatch(addresses);
    expect(text()).toMatch(promo);
  });

  it('the red button does not answer a second tap, and does not stand where the first one was', async () => {
    useAuthStore.getState().updateUser({ balance: 0 });
    serve(CODE, 422, fixture('deletion.422.phone_not_verified'));
    open();
    await click('Davom etish');
    const [first, last] = screen.getAllByRole('button').slice(-2);
    expect([first, last].map((button) => button.textContent)).toEqual(["O'chirishni so'rash", 'Hisobni saqlash']);
    fireEvent.click(first);
    aMomentLater(690);
    fireEvent.click(first);
    await turn();
    expect(sent.map(({ url }) => url)).toEqual([CODE]);
    await click("O'chirishni so'rash");
    expect(sent.map(({ url }) => url)).toEqual([CODE, ASK]);
  });

  describe('without an answer', () => {
    const askedOnce = async () => {
      useAuthStore.getState().updateUser({ balance: 0 });
      open();
      await click('Davom etish');
      serve(ASK, SILENT, null);
      await typeCode();
      expect(screen.queryByRole('button', { name: 'Orqaga' })).not.toBeInTheDocument();
      giveUp();
      await turn();
    };
    const state = (deletion: unknown) => serve('get /user', 200, { success: true, data: { user: makeUser(), store: null, sms_verification_required: false, account_deletion: true, deletion } });

    it('to the code: says so, and one may leave or try again', async () => {
      useAuthStore.getState().updateUser({ balance: 0 });
      serve(CODE, SILENT, null);
      open();
      await click('Davom etish');
      expect(screen.queryByRole('button', { name: 'Orqaga' })).not.toBeInTheDocument();
      giveUp();
      await turn();
      expect(screen.getByRole('alert')).toHaveTextContent("Internet yo'q");
      expect(screen.getByRole('button', { name: 'Orqaga' })).toBeInTheDocument();
      expect(screen.getByRole('button', { name: 'Davom etish' })).toBeEnabled();
    });

    it('to the request, which was not made: it does not say so for sure, and the same code asks again', async () => {
      state(null);
      await askedOnce();
      expect(screen.getByRole('alert')).toHaveTextContent("Javob kelmadi, so'rov yetib borgani aniq emas.");
      expect(screen.getByRole('button', { name: 'Orqaga' })).toBeInTheDocument();
      expect(useDeletion.getState().waiting).toBeNull();
      serve(ASK, 200, fixture('deletion.post.pending'));
      await click('Davom etish');
      expect(sent.at(-1)).toEqual({ url: ASK, body: { code: '123456' } });
      expect(useDeletion.getState().waiting?.executeAfter).toBe(fixture('deletion.post.pending').data.execute_after);
    });

    it('to the request, which was made: the server is asked, and the waiting screen comes by itself', async () => {
      state(fixture('deletion.get.pending').data);
      await askedOnce();
      expect(useDeletion.getState().waiting?.executeAfter).toBe(fixture('deletion.get.pending').data.execute_after);
    });

    it('asked again in a new session: that one is not taken for ended', async () => {
      serve('get /user', 0, null);
      await askedOnce();
      // The first request was made after all: its session is over, and the second goes out in a new one
      api.defaults.adapter = (config) => {
        useAuthStore.getState().setAuth('new token', makeUser(), null, false);
        return adapter(config);
      };
      serve(ASK, 200, fixture('deletion.post.pending'));
      await click('Davom etish');
      expect(useDeletion.getState()).toMatchObject({ waiting: { heldReason: null }, endedToken: 'token' });
    });
  });

  it('an account without a proved phone confirms with a fresh sign-in', async () => {
    useAuthStore.getState().updateUser({ balance: 0 });
    serve(CODE, 422, fixture('deletion.422.phone_not_verified'));
    serve(ASK, 403, fixture('deletion.403.reauth_required'));
    const close = vi.spyOn(platform, 'close').mockImplementation(() => {});
    open();
    await click('Davom etish');
    await click("O'chirishni so'rash");
    expect(sent.at(-1)).toEqual({ url: ASK, body: {} });
    expect(screen.getByRole('alert')).toHaveTextContent("Telegram'dan qayta oching");
    await click('Ilovani yopish');
    expect(close).toHaveBeenCalled();
  });
});

describe('waiting for the deletion', () => {
  it('shows the day and takes the request back', async () => {
    render(<WaitingScreen deletion={{ executeAfter: '2027-01-29T10:00:00Z', heldReason: null }} />);
    expect(text()).toContain('29');
    useDeletion.setState({ waiting: { executeAfter: 'x', heldReason: null } });
    await click("O'chirishni bekor qilish");
    expect(sent).toEqual([{ url: CANCEL, body: undefined }]);
    expect(useDeletion.getState().waiting).toBeNull();
  });

  it('cancelled on another device already: the same end', async () => {
    serve(CANCEL, 409, fixture('deletion.409.not_requested'));
    useDeletion.setState({ waiting: { executeAfter: null, heldReason: null } });
    render(<WaitingScreen deletion={{ executeAfter: null, heldReason: null }} />);
    await click("O'chirishni bekor qilish");
    expect(useDeletion.getState().waiting).toBeNull();
  });

  it('no connection: says so and stays', async () => {
    answers = {};
    render(<WaitingScreen deletion={{ executeAfter: null, heldReason: null }} />);
    await click("O'chirishni bekor qilish");
    expect(screen.getByRole('alert')).toHaveTextContent("Internet yo'q");
  });

  // The request ended every session, and a launch older than 10 minutes cannot sign in again
  describe('asked for in a Mini App opened long ago', () => {
    afterEach(resetLaunch);
    const ask = async () => {
      useAuthStore.getState().updateUser({ balance: 0 });
      const { unmount } = open();
      await click('Davom etish');
      await typeCode();
      unmount();
    };

    it('says to open the app again from Telegram, and sends nothing', async () => {
      noteLaunchRefused();
      await ask();
      sent.length = 0;
      const close = vi.spyOn(platform, 'close').mockImplementation(() => {});
      render(<WaitingScreen deletion={{ executeAfter: '2027-01-29T10:00:00Z', heldReason: null }} />);
      expect(text()).toContain("Telegram'dan qayta oching");
      expect(screen.queryByRole('button', { name: "O'chirishni bekor qilish" })).not.toBeInTheDocument();
      await click('Ilovani yopish');
      expect(close).toHaveBeenCalled();
      expect(sent).toEqual([]);
    });

    it('the launch grew too old on this very screen: the same, once it is pressed', async () => {
      await ask();
      render(<WaitingScreen deletion={{ executeAfter: null, heldReason: null }} />);
      noteLaunchRefused();
      sent.length = 0;
      await click("O'chirishni bekor qilish");
      expect(text()).toContain("Telegram'dan qayta oching");
      expect(sent).toEqual([]);
    });

    it('a request in the background that ends in signing out does not put the general error in its place', async () => {
      await ask();
      noteLaunchRefused();
      signOut();
      expect(useSessionStatus.getState().error).toBeNull();
      expect(useDeletion.getState().waiting).not.toBeNull();
    });

    it('opened again: the new session takes it back, however old the launch gets', async () => {
      await ask();
      useAuthStore.getState().setAuth('new token', makeUser(), null, false);
      noteLaunchRefused();
      render(<WaitingScreen deletion={{ executeAfter: null, heldReason: null }} />);
      await click("O'chirishni bekor qilish");
      expect(sent.at(-1)?.url).toBe(CANCEL);
    });
  });

  it.each(['uz', 'ru', 'en'] as const)('each hold has its own text (%s)', (language) => {
    useLanguageStore.setState({ language });
    const said = ['refund_due', 'open_order', 'open_complaint', 'new_date_pending', 'courier_credit', 'courier_debt', 'something_new'].map((heldReason) => {
      const { unmount } = render(<WaitingScreen deletion={{ executeAfter: null, heldReason }} />);
      const shown = text();
      unmount();
      return shown;
    });
    expect(new Set(said).size).toBe(7);
  });

  // K2: a former courier's debt to a store does not hold the account for ever, and the screen says until when
  it.each(['uz', 'ru', 'en'] as const)("a courier's debt is said with the day (%s)", (language) => {
    useLanguageStore.setState({ language });
    const executeAfter = '2027-02-14T09:00:00Z';
    const shown = (heldReason: string, day: string | null) => {
      const { unmount } = render(<WaitingScreen deletion={{ executeAfter: day, heldReason }} />);
      const said = text();
      unmount();
      return said;
    };
    expect(shown('courier_debt', executeAfter)).toContain(formatDate(executeAfter, language));
    expect(shown('courier_debt', null)).not.toContain('{{');
    // A credit is held until it is paid: no day is promised
    expect(shown('courier_credit', executeAfter)).not.toContain(formatDate(executeAfter, language));
  });
});

describe('what the server says about it', () => {
  const account = (data: object) => ({ success: true, data: { user: makeUser(), store: null, sms_verification_required: false, ...data } });

  it('is offered only when the server says it may be', async () => {
    serve('get /user', 200, account({}));
    await api.get('/user');
    expect(useDeletion.getState().available).toBe(false);
    serve('get /user', 200, account({ account_deletion: true }));
    await api.get('/user');
    expect(useDeletion.getState().available).toBe(true);
  });

  it('GET /user and any refused write tell of a waiting account', async () => {
    serve('get /user', 200, account({ deletion: fixture('deletion.get.held').data }));
    await api.get('/user');
    expect(useDeletion.getState().waiting?.heldReason).toBe(fixture('deletion.get.held').data.held_reason);
    useDeletion.setState({ waiting: null });
    serve('post /orders', 409, fixture('write.409.deletion_pending'));
    await api.post('/orders').catch(() => {});
    expect(useDeletion.getState().waiting?.executeAfter).toBe(fixture('write.409.deletion_pending').data.execute_after);
  });

  it('an answer asked for before the cancel does not bring it back', async () => {
    let answer = () => {};
    api.defaults.adapter = (config) =>
      config.url === '/user'
        ? new Promise((resolve) => (answer = () => resolve({ data: account({ deletion: fixture('deletion.get.pending').data }), status: 200, statusText: '', headers: {}, config })))
        : adapter(config);
    const late = api.get('/user');
    await turn();
    useDeletion.setState({ waiting: { executeAfter: null, heldReason: null } });
    render(<WaitingScreen deletion={{ executeAfter: null, heldReason: null }} />);
    await click("O'chirishni bekor qilish");
    answer();
    await late;
    expect(useDeletion.getState().waiting).toBeNull();
  });
});

describe('what is on the device, once the account is deleted', () => {
  const account = (id: number, data: object = {}) => ({ success: true, data: { user: makeUser({ id }), store: null, sms_verification_required: false, ...data } });
  const pending = { deletion: { ...fixture('deletion.get.pending').data, execute_after: new Date(Date.now() + 14 * 86_400_000).toISOString() } };
  const hear = async (body: unknown) => {
    serve('get /user', 200, body);
    await api.get('/user');
  };
  const later = () => vi.spyOn(Date, 'now').mockReturnValue(Date.now() + 15 * 86_400_000);
  const addresses = () => useAddressStore.getState().addresses.length;

  beforeEach(() => {
    localStorage.removeItem(Object.keys({ ...localStorage }).find((name) => name.startsWith('deletion-asked')) ?? '');
    useAddressStore.setState({ addresses: [{ id: 1, title: 'Uy', address: 'Chilonzor 12', lat: 41.27, lng: 69.21, is_default: true }], selectedAddressId: 1 });
    useCartStore.setState({ items: [], specialInstructions: 'domofon 45' });
  });

  it('nothing goes while it waits, nor when it is taken back', async () => {
    await hear(account(1, pending));
    await hear(account(1, pending));
    expect(addresses()).toBe(1);
    setWaiting(null);
    await hear(account(1));
    later();
    await hear(account(2));
    expect(addresses()).toBe(1);
  });

  it('the addresses and the cart go when Telegram opens a new account in its place', async () => {
    await hear(account(1, pending));
    later();
    await hear(account(2));
    expect(addresses()).toBe(0);
    expect(useCartStore.getState().specialInstructions).toBe('');
    // Once: what the new account saves stays
    useAddressStore.setState({ addresses: [{ id: 2, title: 'Ish', address: 'Yunusobod', lat: 41.3, lng: 69.3, is_default: true }] });
    await hear(account(2));
    expect(addresses()).toBe(1);
  });

  it('another account before its day (the number was moved): nothing goes', async () => {
    await hear(account(1, pending));
    await hear(account(2));
    expect(addresses()).toBe(1);
  });
});
