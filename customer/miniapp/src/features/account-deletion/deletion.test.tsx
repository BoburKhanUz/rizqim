import { act, fireEvent, render, screen } from '@testing-library/react';
import type { AxiosAdapter } from 'axios';
import { AxiosError } from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { platform } from '../../platform';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { makeUser } from '../../test/factories';
import { DeletionDialog } from './DeletionDialog';
import { WaitingScreen } from './WaitingScreen';
import { useDeletion } from './state';

const fixtures = import.meta.glob<{ data: Record<string, unknown> }>('../../../../../packages/api-spec/fixtures/customer/*.json', { eager: true, import: 'default' });
const fixture = (name: string) => {
  const body = Object.entries(fixtures).find(([path]) => path.endsWith(`/${name}.json`))?.[1];
  if (!body) throw new Error(`no fixture ${name}`);
  return body;
};

// The real client over a fake server: what the interceptors hear is part of what is tested
const sent: { url: string; body: unknown }[] = [];
let answers: Record<string, { status: number; body: unknown }>;
const adapter: AxiosAdapter = async (config) => {
  sent.push({ url: `${config.method} ${config.url}`, body: config.data ? JSON.parse(config.data as string) : undefined });
  const { status, body } = answers[`${config.method} ${config.url}`] ?? { status: 0, body: null };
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
  fireEvent.click(screen.getByRole('button', { name }));
  await turn();
};
const typeCode = async (code = '123456') => {
  fireEvent.change(screen.getByRole('textbox'), { target: { value: code } });
  await turn();
};
const text = () => document.body.textContent ?? '';
const onClose = vi.fn();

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
    render(<DeletionDialog onClose={onClose} />);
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

  it('is sent with the code and the cashback given up; Telegram then shows the waiting screen', async () => {
    render(<DeletionDialog onClose={onClose} />);
    fireEvent.click(screen.getByRole('checkbox'));
    await click('Davom etish');
    expect(text()).toContain('+998 90 123 45 67');
    await typeCode();
    expect(sent.at(-1)).toEqual({ url: ASK, body: { code: '123456', forfeit_keshbek: true } });
    expect(useDeletion.getState().waiting?.executeAfter).toBe(fixture('deletion.post.pending').data.execute_after);
  });

  it('without cashback there is nothing to agree to, and a debt is named', async () => {
    useAuthStore.getState().updateUser({ balance: -5000 });
    render(<DeletionDialog onClose={onClose} />);
    expect(text()).toMatch(/Qarzingiz: 5\s000/);
    expect(screen.queryByRole('checkbox')).not.toBeInTheDocument();
    await click('Davom etish');
    await typeCode();
    expect(sent.at(-1)?.body).toEqual({ code: '123456' });
  });

  it('the installed app says goodbye, then signs out', async () => {
    vi.spyOn(platform.features, 'signOut', 'get').mockReturnValue(true);
    useAuthStore.getState().updateUser({ balance: 0 });
    render(<DeletionDialog onClose={onClose} />);
    await click('Davom etish');
    await typeCode();
    expect(screen.getByRole('dialog')).toHaveTextContent("So'rovingiz qabul qilindi");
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
      const { unmount } = render(<DeletionDialog onClose={onClose} />);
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
    render(<DeletionDialog onClose={onClose} />);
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
    render(<DeletionDialog onClose={onClose} />);
    await click('Davom etish');
    serve(ASK, 422, fixture('deletion.422.keshbek_confirmation_required'));
    await typeCode();
    expect(text()).toMatch(/Keshbekingiz o'zgardi: 15\s000/);
    expect(screen.getByRole('button', { name: 'Davom etish' })).toBeDisabled();
  });

  it('an account without a proved phone confirms with a fresh sign-in', async () => {
    useAuthStore.getState().updateUser({ balance: 0 });
    serve(CODE, 422, fixture('deletion.422.phone_not_verified'));
    serve(ASK, 403, fixture('deletion.403.reauth_required'));
    const close = vi.spyOn(platform, 'close').mockImplementation(() => {});
    render(<DeletionDialog onClose={onClose} />);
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

  it.each(['uz', 'ru', 'en'] as const)('each hold has its own text (%s)', (language) => {
    useLanguageStore.setState({ language });
    const said = ['refund_due', 'open_order', 'open_complaint', 'new_date_pending', 'something_new'].map((heldReason) => {
      const { unmount } = render(<WaitingScreen deletion={{ executeAfter: null, heldReason }} />);
      const shown = text();
      unmount();
      return shown;
    });
    expect(new Set(said).size).toBe(5);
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
