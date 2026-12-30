import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { actionLabel } from '@rizqim/staff';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../components/ui/MainButtonHost';
import { resetMainButtonForTests } from '../hooks/useMainButton';
import { useDialogQueue } from '../lib/dialogs';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { makeOrder, makeStore, makeUser } from '../test/factories';
import { ordersResponse } from '../test/ordersApi';
import { reply, stubStaffApi, success, type FakeCall } from '../test/staffFetch';
import CourierDashboard from './CourierDashboard';

// Phase 7 (K1): the courier's screen in a store that hands over by code (POST /orders/{uuid}/complete answers 422)

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

const order = makeOrder({ id: 1, uuid: 'o-1', short_code: 'K1', status: 'on_the_way', order_type: 'delivery', type: 'delivery' });
let calls: FakeCall[];
let answer: (code: string | undefined) => unknown;
let client: QueryClient;
const refuse = (reason: string, data: Record<string, unknown> = {}) => reply(422, { success: false, message: 'x', data: { reason, ...data } });

beforeEach(() => {
  client = new QueryClient();
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser({ role: 'courier' }), makeStore(), false);
  ({ calls } = stubStaffApi((call) => {
    if (call.method === 'POST') return answer((call.body as { code?: string } | undefined)?.code);
    return ordersResponse([order], { params: call.query }).data;
  }));
  vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
  client.clear();
  resetMainButtonForTests();
  useDialogQueue.setState({ queue: [] } as never);
  useAuthStore.getState().logout();
});

const bodies = () => calls.filter((call) => call.method === 'POST').map((call) => call.body);
async function deliver(button: RegExp = /Yetkazib berdim/) {
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <CourierDashboard />
        <MainButtonHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  fireEvent.click(await screen.findByRole('button', { name: button }));
}
const enter = (dialog: HTMLElement, code: string) => {
  fireEvent.change(within(dialog).getByLabelText('Kod'), { target: { value: code } });
  fireEvent.click(within(dialog).getByRole('button', { name: 'Topshirdim' }));
};

describe('CourierDashboard: the code of the customer', () => {
  it('asks for it only when the server does', async () => {
    answer = () => success({});
    await deliver();
    await waitFor(() => expect(bodies()).toHaveLength(1));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('hands the order over with the right code, after a wrong one says how many tries are left', async () => {
    answer = (code) => (code === undefined ? refuse('confirmation_required') : code === '4821' ? success({}) : refuse('code_invalid', { attempts_left: 4 }));
    await deliver();
    const dialog = await screen.findByRole('dialog');
    enter(dialog, '12');
    expect(within(dialog).getByRole('alert')).toHaveTextContent('4 ta raqamni kiriting.');
    expect(bodies()).toHaveLength(1);
    enter(dialog, '1111');
    expect(await within(dialog).findByText("Kod noto'g'ri. Yana 4 marta urinish mumkin.")).toBeInTheDocument();
    expect(within(dialog).getByLabelText('Kod')).toHaveValue('');
    enter(dialog, '4821');
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(bodies().slice(1)).toEqual([{ code: '1111' }, { code: '4821' }]);
  });

  it('sends the courier to the store once the code is locked', async () => {
    answer = (code) => refuse(code === undefined ? 'confirmation_required' : 'code_locked');
    await deliver();
    enter(await screen.findByRole('dialog'), '1111');
    expect(await screen.findByRole('alertdialog')).toHaveTextContent(/5 marta noto'g'ri.*topshirilganini restoran tasdiqlaydi/);
    expect(screen.queryByLabelText('Kod')).not.toBeInTheDocument();
  });

  it('says what to do when the customer has no app to read a code from', async () => {
    answer = () => refuse('confirmation_required');
    await deliver();
    expect(await screen.findByRole('dialog')).toHaveTextContent(/telefon yoki kassa orqali.*Restoranga qo'ng'iroq qiling/);
  });

  it.each([
    ['uz', "Bu buyurtmani shu yerdan yopib bo'lmadi"],
    ['ru', 'Отсюда этот заказ закрыть не получилось'],
    ['en', 'This order could not be closed from here'],
  ] as const)('closes the field when the refusal is not about the code (%s)', async (language, words) => {
    useLanguageStore.setState({ language });
    answer = (code) => (code === undefined ? refuse('confirmation_required') : reply(409, { success: false, message: 'x', data: { reason: 'final_state' } }));
    await deliver(new RegExp(actionLabel('confirm_delivery', language, 'courier')));
    const dialog = await screen.findByRole('dialog');
    fireEvent.change(within(dialog).getByRole('textbox'), { target: { value: '4821' } });
    fireEvent.click(within(dialog).getAllByRole('button').at(-1)!);
    expect(await screen.findByRole('alertdialog')).toHaveTextContent(words);
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
  });

  it('keeps the field when no answer came', async () => {
    answer = (code) => (code === undefined ? refuse('confirmation_required') : reply(503));
    await deliver();
    enter(await screen.findByRole('dialog'), '4821');
    expect(await screen.findByText(/Internetni tekshirib, yana bosing/)).toBeInTheDocument();
    expect(screen.getByLabelText('Kod')).toBeInTheDocument();
  });
});
