import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { issueDecisionText, type CourierIssue } from '@rizqim/staff';
import { OrderCourierCash } from '../components/staff/OrderCourierCash';
import { useAuthStore } from '../store/authStore';
import { useCourierCashStore } from '../store/courierCashStore';
import { useLanguageStore } from '../store/languageStore';
import { makeStore, makeUser } from '../test/factories';
import { answerDispatch, courierFixture, makeFakeDispatch } from '../test/fakeDispatch';
import { reply, stubStaffApi, success, type FakeCall } from '../test/staffFetch';
import CourierCash from './CourierCash';

// Phase 7 (K2): the page of the couriers' cash and the finished order's part of it, on the shared fake of the courier server

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

const NAME = 'Sardor Aliyev';
let calls: FakeCall[];
let dispatch: ReturnType<typeof makeFakeDispatch>;
let permissions: string[];
let drop: boolean;
let client: QueryClient;

beforeEach(() => {
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser({ id: 2, role: 'manager' }), makeStore(), false);
  useCourierCashStore.setState({ kept: true });
  permissions = ['orders.view', 'orders.assign_courier', 'orders.cancel', 'courier_cash.manage'];
  drop = false;
  dispatch = makeFakeDispatch();
  Object.assign(dispatch, { on: true, cash: true });
  dispatch.addCourier(41, NAME);
  dispatch.book(41, 'collected', '200000.00');
  ({ calls } = stubStaffApi((call) => {
    if (call.path === '/me/permissions') return success({ role: 'manager', store_id: 1, branch_id: 1, permissions });
    const answer = answerDispatch(dispatch, call, permissions) ?? reply(404);
    if (drop && call.method === 'POST') throw new TypeError('Failed to fetch');
    return answer;
  }));
  vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
  client.clear();
  useCourierCashStore.setState({ kept: false });
  useAuthStore.getState().logout();
});

const show = (page = <CourierCash />) =>
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>{page}</MemoryRouter>
    </QueryClientProvider>,
  );
const press = (name: string | RegExp, inside: HTMLElement = document.body) => fireEvent.click(within(inside).getByRole('button', { name }));
const writes = () => calls.filter((call) => call.method === 'POST');
const type = (label: RegExp | string, value: string) => fireEvent.change(screen.getByRole('textbox', { name: label }), { target: { value } });

describe('the page', () => {
  it('asks nothing where nothing has said that the cash is kept', () => {
    useCourierCashStore.setState({ kept: false });
    show();
    expect(screen.getByText('Kuryerlar puli bu yerda yuritilmaydi')).toBeInTheDocument();
    expect(calls).toEqual([]);
  });

  it('learns from the server that the cash is no longer kept, and remembers it', async () => {
    dispatch.cash = false;
    show();
    expect(await screen.findByText('Kuryerlar puli bu yerda yuritilmaydi')).toBeInTheDocument();
    await waitFor(() => expect(useCourierCashStore.getState().kept).toBe(false));
  });

  it('asks nothing about cash for somebody without the permission', async () => {
    permissions = ['orders.assign_courier'];
    show();
    expect(await screen.findByText("Kuryerlar pulini ko'rishga ruxsatingiz yo'q")).toBeInTheDocument();
    expect(calls.map((call) => call.path)).toEqual(['/me/permissions']);
  });

  it('gives somebody with nothing but the cash the money, and asks for nothing else', async () => {
    permissions = ['courier_cash.manage'];
    const order = dispatch.addDelivery({ state: 'delivered', held: false, courier: { id: 41, name: NAME } });
    dispatch.book(41, 'collected', '85000.00', { order });
    show();
    const card = await screen.findByRole('article', { name: NAME });
    fireEvent.click(within(card).getByRole('button', { name: 'Tarix' }));
    // The history names the order, so nobody has to look for it
    fireEvent.click(await within(card).findByRole('button', { name: `${order.order_code}: Naqd emas, o'tkazma ekan` }));
    type("Mijoz qanday to'lagan", "Do'kon kartasiga");
    press('Davom etish');
    press('Ha');
    expect(await screen.findByText(/^Yozildi\./)).toBeInTheDocument();
    expect(dispatch.account(41).balance).toBe(200_000_00);
    await waitFor(() => expect(within(card).queryByRole('button', { name: /o'tkazma ekan/ })).not.toBeInTheDocument());
    expect(new Set(calls.map((call) => call.path))).toEqual(new Set(['/me/permissions', '/dispatch/cash', '/dispatch/cash/41/entries', '/dispatch/cash/41/non-cash']));
  });

  it.each(['uz', 'ru', 'en'] as const)('is written in the language of the person (%s)', async (language) => {
    useLanguageStore.setState({ language });
    show();
    const card = await screen.findByRole('article', { name: NAME });
    expect(card.textContent).not.toMatch(/\{\{|undefined/);
    expect(/[а-яё]/i.test(card.textContent!)).toBe(language === 'ru');
  });

  it('offers no button for the money of the person themselves', async () => {
    useAuthStore.getState().setAuth('token', makeUser({ id: 41, role: 'manager' }), makeStore(), false);
    show();
    const card = await screen.findByRole('article', { name: NAME });
    expect(within(card).getAllByRole('button')).toHaveLength(1);
  });

  it('shows the unanswered movement in a dialog opened anew, and sends exactly that', async () => {
    show();
    press(`${NAME}: Pul olish`, await screen.findByRole('article', { name: NAME }));
    type(/Sanab olingan pul/, '50 000');
    press('Davom etish');
    drop = true;
    press('Ha');
    expect(await screen.findByText(/ikki marta yozilmaydi/)).toBeInTheDocument();
    press('Yopish');
    drop = false;
    press(`${NAME}: Pul olish`, screen.getByRole('article', { name: NAME }));
    // No field to change the amount in: only this one can go
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
    expect(screen.getByRole('alertdialog')).toHaveTextContent(/50\s000 so'm oldingizmi/);
    press('Yana yuborish');
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    expect(dispatch.account(41).balance).toBe(150_000_00);
    expect(new Set(writes().map((call) => call.idempotencyKey)).size).toBe(1);
    expect(writes()).toHaveLength(2);
  });

  it('offers only the decisions the server allows: an order that goes on can only be settled', async () => {
    const issue = (courierFixture('dispatch.issues.cash').response.data.issues as CourierIssue[]).find((one) => one.reason === 'cash_unsettled')!;
    dispatch.issues.push({ ...issue, decisions: ['cash_settled', 'cash_new'] as CourierIssue['decisions'] });
    show();
    expect(await screen.findByRole('button', { name: issueDecisionText('cash_settled', 'uz').label })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: issueDecisionText('cash_kept', 'uz').label })).not.toBeInTheDocument();
    // What only a newer server knows is said, not offered
    expect(screen.queryByRole('button', { name: 'Boshqa qaror' })).not.toBeInTheDocument();
    expect(screen.getByText(/sahifani yangilang/)).toBeInTheDocument();
  });

  it('lets a person decide about cash, and shows a reason only a newer server knows', async () => {
    const issues = courierFixture('dispatch.issues.cash').response.data.issues as CourierIssue[];
    dispatch.issues.push(...issues, { ...issues[1]!, uuid: 'new-one', reason: 'brand_new' as CourierIssue['reason'] });
    show();
    expect(await screen.findByText('Kuryer ishida kelishmovchilik')).toBeInTheDocument();
    fireEvent.click(screen.getAllByRole('button', { name: issueDecisionText('cash_settled', 'uz').label })[0]!);
    press('Ha', screen.getByRole('alertdialog'));
    expect(await screen.findByText('Qaror yozildi.')).toBeInTheDocument();
    expect(writes()[0]).toMatchObject({ path: `/dispatch/issues/${issues[1]!.uuid}/resolve`, body: { decision: 'cash_settled' }, idempotencyKey: expect.any(String) });
  });
});

describe('a finished order', () => {
  const order = (over: object = {}) => ({ uuid: 'o-1', short_code: 'C1', status: 'delivered', type: 'delivery', payment_method: 'cash', courier: { id: 41, name: NAME, phone: null }, total_price: '85000.00', ...over }) as never;

  it('takes the cash of an order off the account when the customer paid by a transfer', async () => {
    dispatch.addDelivery({ order_uuid: 'o-1', state: 'delivered', held: false, courier: { id: 41, name: NAME } });
    dispatch.book(41, 'collected', '85000.00', { order: dispatch.deliveries[0]! });
    show(<OrderCourierCash order={order()} />);
    fireEvent.click(await screen.findByRole('button', { name: "Naqd emas, o'tkazma ekan" }));
    press('Davom etish');
    expect(screen.getByRole('alert')).toHaveTextContent('Sababini yozing');
    type('Mijoz qanday to\'lagan', "Do'kon kartasiga");
    press('Davom etish');
    press('Ha');
    expect(await screen.findByText(/^Yozildi\./)).toBeInTheDocument();
    expect(writes().map((call) => call.body)).toEqual([{ order_uuid: 'o-1', note: "Do'kon kartasiga" }]);
    expect(dispatch.account(41).balance).toBe(200_000_00);
  });

  it('charges the courier for a cancelled order that was paid online, with the order', async () => {
    show(<OrderCourierCash order={order({ status: 'canceled', payment_method: 'payme' })} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Qarz yozish' }));
    type(/Summa/, '40000');
    type('Sababi', "Ovqat yo'qolgan");
    press('Davom etish');
    press('Ha');
    expect(await screen.findByText(/^Yozildi\./)).toBeInTheDocument();
    expect(writes().map((call) => call.body)).toEqual([{ amount: '40000.00', reason: "Ovqat yo'qolgan", order_uuid: 'o-1' }]);
  });

  it('says and asks nothing for any other order, or where no cash is kept', () => {
    const { container } = show(<OrderCourierCash order={order({ status: 'on_the_way' })} />);
    useCourierCashStore.setState({ kept: false });
    show(<OrderCourierCash order={order()} />);
    expect(container).toBeEmptyDOMElement();
    expect(calls).toEqual([]);
  });
});
