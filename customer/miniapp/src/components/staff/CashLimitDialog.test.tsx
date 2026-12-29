import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useAuthStore } from '../../store/authStore';
import { useCourierCashStore } from '../../store/courierCashStore';
import { useLanguageStore } from '../../store/languageStore';
import { makeStore, makeUser } from '../../test/factories';
import { answerDispatch, makeFakeDispatch } from '../../test/fakeDispatch';
import { reply, stubStaffApi, success } from '../../test/staffFetch';
import { CashLimitDialog } from './CashLimitDialog';

// A refused pickup: the courier pays in here, and the dialog says whether that was enough

vi.mock('../../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

const PERMISSIONS = ['orders.view', 'orders.assign_courier', 'courier_cash.manage'];
let dispatch: ReturnType<typeof makeFakeDispatch>;
let drop = false;

beforeEach(() => {
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser({ id: 2, role: 'manager' }), makeStore(), false);
  useCourierCashStore.setState({ kept: true });
  dispatch = makeFakeDispatch();
  Object.assign(dispatch, { on: true, cash: true });
  dispatch.addCourier(41, 'Sardor Aliyev');
  dispatch.book(41, 'collected', '85000.00');
  drop = false;
  stubStaffApi((call) => {
    if (call.path === '/me/permissions') return success({ role: 'manager', store_id: 1, branch_id: 1, permissions: PERMISSIONS });
    const answer = answerDispatch(dispatch, call, PERMISSIONS) ?? reply(404);
    if (drop && call.method === 'POST') throw new TypeError('Failed to fetch');
    return answer;
  });
  vi.spyOn(console, 'error').mockImplementation(() => {});
});
afterEach(() => {
  localStorage.clear();
  useCourierCashStore.setState({ kept: false });
  useAuthStore.getState().logout();
});

const press = async (name: string | RegExp) => fireEvent.click(await screen.findByRole('button', { name }));
const counted = () => screen.findByRole('textbox', { name: /Sanab olingan pul/ });
const show = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <CashLimitDialog order={{ uuid: 'o-1', courier: { id: 41, name: 'Sardor Aliyev', phone: null } as never }} limit={{ due: '85000.00', courierId: 41, assignFirst: false } as never} onClose={vi.fn()} onDone={vi.fn()} />
    </QueryClientProvider>,
  );
async function pay(amount: string) {
  fireEvent.change(await counted(), { target: { value: amount } });
  await press('Davom etish');
  await press('Ha');
}

describe('taking the money of a refused pickup', () => {
  it('says how much is still missing after a part of it, until all of it is there', async () => {
    show();
    await press(/^Pul olish: 85/);
    await pay('10 000');
    expect(await screen.findByRole('status')).toHaveTextContent(/yana 75\s000\sso'm kerak/);
    expect(screen.getByRole('status')).not.toHaveTextContent("bersangiz bo'ladi");
    await press(/^Pul olish: 75/);
    expect(await counted()).toHaveValue('75000');
    await pay('75 000');
    expect(await screen.findByRole('status')).toHaveTextContent("Pul yozildi. Endi ovqatni bersangiz bo'ladi");
    expect(dispatch.account(41).balance).toBe(0);
  });

  it('does not say the food may go after an earlier payment was settled: it is not known to be for this order', async () => {
    const { unmount } = show();
    await press(/^Pul olish: 85/);
    drop = true;
    await pay('10 000');
    expect(await screen.findByText(/ikki marta yozilmaydi/)).toBeInTheDocument();
    unmount();
    drop = false;
    show();
    await press(/^Pul olish: 85/);
    await press('Yana yuborish');
    expect(await screen.findByRole('status')).toHaveTextContent(/^Pul yozildi\. Buyurtmani yana berib ko'ring/);
    await waitFor(() => expect(dispatch.account(41).balance).toBe(75_000_00));
  });
});
