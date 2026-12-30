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
let refuse: number | null;
let client: QueryClient;

beforeEach(() => {
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser({ id: 2, role: 'manager' }), makeStore(), false);
  useCourierCashStore.setState({ kept: true });
  permissions = ['orders.view', 'orders.assign_courier', 'orders.cancel', 'courier_cash.manage'];
  drop = false;
  refuse = null;
  dispatch = makeFakeDispatch();
  Object.assign(dispatch, { on: true, cash: true });
  dispatch.addCourier(41, NAME);
  dispatch.book(41, 'collected', '200000.00');
  ({ calls } = stubStaffApi((call) => {
    if (call.path === '/me/permissions') return success({ role: 'manager', store_id: 1, branch_id: 1, permissions });
    if (refuse && call.method === 'POST') return reply(refuse);
    const answer = answerDispatch(dispatch, call, permissions) ?? reply(404);
    if (drop && call.method === 'POST') throw new TypeError('Failed to fetch');
    return answer;
  }));
  vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
  client.clear();
  localStorage.clear();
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

describe('what the couriers earned', () => {
  it('lists a courier without pay and says why', async () => {
    const row = { courier: { id: 41, name: NAME, active: true }, deliveries: 2, total: '0.00', in_cash_account: '0.00', paid: '0.00', unpaid: '0.00', unpaid_all: '0.00', without_pay: 2, app_off: 6 };
    ({ calls } = stubStaffApi((call) => {
      if (call.path === '/me/permissions') return success({ role: 'manager', store_id: 1, branch_id: 1, permissions });
      if (call.path === '/dispatch/earnings') return success({ from: '2027-01-01', to: '2027-01-14', pay_mode: 'none', couriers: [row] });
      return answerDispatch(dispatch, call, permissions) ?? reply(404);
    }));
    show();
    expect(await screen.findByTestId('earned-41')).toHaveTextContent(/2 ta yetkazishga haq yozilmagan.*Yana 6 ta buyurtma kuryer ilovasi o'chiq paytda/);
    expect(screen.getByText(/Hozir yetkazish uchun haq belgilanmagan/)).toBeInTheDocument();
  });

  const earned = (unpaid: string, paid: string) => success({ from: '2027-01-01', to: '2027-01-14', couriers: [{ courier: { id: 41, name: NAME, active: true }, deliveries: 3, total: '21000.00', in_cash_account: '0.00', paid, unpaid, unpaid_all: unpaid }] });
  const serve = (post: () => unknown) => {
    let marked = false;
    ({ calls } = stubStaffApi((call) => {
      if (call.path === '/me/permissions') return success({ role: 'manager', store_id: 1, branch_id: 1, permissions });
      if (call.path === '/dispatch/earnings') return marked ? earned('0.00', '21000.00') : earned('21000.00', '0.00');
      if (call.path === '/dispatch/earnings/41/paid') {
        const answer = post();
        marked = true;
        return answer;
      }
      return answerDispatch(dispatch, call, permissions) ?? reply(404);
    }));
  };
  const card = () => screen.findByTestId('earned-41');

  it('is shown beside their cash, and marked as paid with the sum that was seen', async () => {
    serve(() => success({ paid: '21000.00' }));
    show();
    expect(await card()).toHaveTextContent(/3 ta yetkazish.*To'lanmagan: 21\s000 so'm/);
    press(`${NAME}: to'landi deb belgilash`);
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog).toHaveTextContent(/kassadan pul yozilmaydi/);
    press("Ha, to'landi", dialog);
    await waitFor(async () => expect(await card()).toHaveTextContent(/To'langan: 21\s000 so'm/));
    expect(within(await card()).queryByRole('button')).not.toBeInTheDocument();
    expect(writes().map((call) => call.body)).toEqual([{ from: '2027-01-01', to: '2027-01-14', amount: '21000.00' }]);
  });

  it('undoes a mistaken mark with a reason', async () => {
    const payments = [{ paid_at: '2027-01-14T06:30:00.000000Z', paid_by: 'Dilnoza', amount: '21000.00', deliveries: 3, from: '2027-01-12', to: '2027-01-14' }];
    ({ calls } = stubStaffApi((call) => {
      if (call.path === '/me/permissions') return success({ role: 'manager', store_id: 1, branch_id: 1, permissions });
      if (call.path === '/dispatch/earnings')
        return success({ from: '2027-01-01', to: '2027-01-14', couriers: [{ courier: { id: 41, name: NAME, active: true }, deliveries: 3, total: '21000.00', in_cash_account: '0.00', paid: '21000.00', unpaid: '0.00', unpaid_all: '0.00', payments }] });
      if (call.path === '/dispatch/earnings/41/unpaid') return success({ unpaid: '21000.00' });
      return answerDispatch(dispatch, call, permissions) ?? reply(404);
    }));
    show();
    expect(await card()).toHaveTextContent(/To'landi belgisi: 21\s000 so'm.*Dilnoza/);
    press(/belgini bekor qilish/, await card());
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog).toHaveTextContent(/kassa o'zgarmaydi/);
    press('Ha, bekor qilish', dialog);
    expect(dialog).toHaveTextContent('Sababni yozing');
    expect(writes()).toHaveLength(0);
    type('Sabab', 'Adashib');
    press('Ha, bekor qilish', dialog);
    await screen.findByText(/belgi bekor qilindi/);
    expect(writes().map((call) => call.body)).toEqual([{ paid_at: '2027-01-14T06:30:00.000000Z', amount: '21000.00', reason: 'Adashib' }]);
  });

  it('says that somebody has marked them already', async () => {
    serve(() => reply(409, { success: false, message: 'x', data: { reason: 'already_paid' } }));
    show();
    await card();
    press(`${NAME}: to'landi deb belgilash`);
    press("Ha, to'landi", await screen.findByRole('alertdialog'));
    expect(await screen.findByRole('alert')).toHaveTextContent('allaqachon');
  });
});

const finishedOrder = (over: object = {}) => ({ uuid: 'o-1', short_code: 'C1', status: 'delivered', type: 'delivery', payment_method: 'cash', courier: { id: 41, name: NAME, phone: null }, total_price: '85000.00', ...over }) as never;

describe('the page', () => {
  it('opens on a new device: the store has the courier app, so the cash is kept', async () => {
    useCourierCashStore.setState({ kept: false });
    show();
    expect(await screen.findByRole('article', { name: NAME })).toBeInTheDocument();
    await waitFor(() => expect(useCourierCashStore.getState().kept).toBe(true));
  });

  it('asks one question per launch in a store without the courier app, whatever is opened', async () => {
    useCourierCashStore.setState({ kept: false });
    dispatch.on = false;
    for (let screenful = 0; screenful < 3; screenful++) {
      const { unmount } = show();
      expect(await screen.findByText('Kuryerlar puli bu yerda yuritilmaydi')).toBeInTheDocument();
      unmount();
    }
    show(<OrderCourierCash order={finishedOrder()} />);
    expect(calls.map((call) => call.path)).toEqual(['/dispatch/couriers/live']);
    expect(useCourierCashStore.getState().kept).toBe(false);
  });

  it('does not take a failure for "not kept": it is asked again', async () => {
    useCourierCashStore.setState({ kept: false });
    let down = true;
    ({ calls } = stubStaffApi((call) => {
      if (down) return reply(503);
      if (call.path === '/me/permissions') return success({ role: 'manager', store_id: 1, branch_id: 1, permissions });
      return answerDispatch(dispatch, call, permissions) ?? reply(404);
    }));
    show();
    const retry = await screen.findByRole('button', { name: /Qayta/ }, { timeout: 5000 });
    expect(screen.queryByText('Kuryerlar puli bu yerda yuritilmaydi')).not.toBeInTheDocument();
    down = false;
    fireEvent.click(retry);
    expect(await screen.findByRole('article', { name: NAME })).toBeInTheDocument();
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
    type("Mijoz qanday to'lagan", "Restoran kartasiga");
    press('Davom etish');
    press('Ha');
    expect(await screen.findByText(/^Yozildi\./)).toBeInTheDocument();
    expect(dispatch.account(41).balance).toBe(200_000_00);
    await waitFor(() => expect(within(card).queryByRole('button', { name: /o'tkazma ekan/ })).not.toBeInTheDocument());
    expect(new Set(calls.map((call) => call.path))).toEqual(new Set(['/me/permissions', '/dispatch/cash', '/dispatch/earnings', '/dispatch/cash/41/entries', '/dispatch/cash/41/non-cash']));
  });

  it('says who can be reached, and whose location is a fake', async () => {
    dispatch.addCourier(43, 'Dilshod Karimov', { online: false, last_seen_s: 640 });
    dispatch.addCourier(44, 'Aziz Rahimov', { last_seen_s: 8, mock_location: true });
    for (const id of [43, 44]) dispatch.book(id, 'collected', '10000.00');
    show();
    const card = await screen.findByRole('article', { name: 'Dilshod Karimov' });
    expect(await within(card).findByText("Aloqa yo'q")).toBeInTheDocument();
    expect(card).toHaveTextContent('Oxirgi aloqa: 10 daqiqa oldin');
    expect(screen.getByRole('article', { name: 'Aziz Rahimov' })).toHaveTextContent('Soxta joylashuv yoqilgan');
    // Nothing is known of the third one: their card is as before
    expect(screen.getByRole('article', { name: NAME })).not.toHaveTextContent(/[Aa]loqa/);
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

  it('takes whole so\'m only; the rest of an old price is written off by the exact sum', async () => {
    dispatch.book(41, 'collected', '0.50');
    show();
    const card = await screen.findByRole('article', { name: NAME });
    expect(card).toHaveTextContent(/200\s000,50 so'm/);
    press(`${NAME}: Pul olish`, card);
    type(/Sanab olingan pul/, '200 000,50');
    press('Davom etish');
    expect(screen.getByRole('alert')).toHaveTextContent("Summani tiyinsiz, butun so'mda yozing (masalan 15000).");
    press(/^Hozir topshirishi kerak: 200\s000\sso'm$/);
    expect(screen.getByRole('textbox', { name: /Sanab olingan pul/ })).toHaveValue('200000');
    press('Davom etish');
    press('Ha');
    await waitFor(() => expect(dispatch.account(41).balance).toBe(50));
    await waitFor(() => expect(screen.queryByRole('button', { name: `${NAME}: Pul olish` })).not.toBeInTheDocument());
    press(`${NAME}: Qarzdan kechish`);
    type('Sababi', 'Eski narx');
    type(/Summa/, '0,25');
    press('Davom etish');
    expect(screen.getByRole('alert')).toHaveTextContent(/to'liq yopadigan summa bo'ladi: 0,50\sso'm/);
    press(/^Hammasi: 0,50/);
    press('Davom etish');
    press('Ha');
    await waitFor(() => expect(dispatch.account(41).balance).toBe(0));
    expect(writes().map((call) => call.body)).toEqual([{ counted_amount: '200000.00' }, { amount: '0.50', reason: 'Eski narx' }]);
  });

  it('counts a debt once beside the orders it is in', async () => {
    // Owes 200 000 already; the order that waits asks for its own sum on top
    const order = dispatch.addDelivery({ state: 'accepted', held: false, courier: { id: 41, name: NAME } });
    const own = Number(order.payment.cash_to_collect);
    const total = String(200_000 + own).replace(/\B(?=(\d{3})+$)/g, ' ');
    show();
    const card = await screen.findByRole('article', { name: NAME });
    await waitFor(() => expect(card.textContent!.replace(/\s/g, ' ')).toContain(`Kuryer to'lashi kerak: ${String(own).replace(/\B(?=(\d{3})+$)/g, ' ')} so'm`));
    expect(card.textContent!.replace(/\s/g, ' ')).toContain(`Hozir topshirishi kerak: ${total} so'm`);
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

  it('shows it after the app was closed and long after, and says why it did not go through', async () => {
    const first = show();
    press(`${NAME}: Pul olish`, await screen.findByRole('article', { name: NAME }));
    type(/Sanab olingan pul/, '50 000');
    press('Davom etish');
    drop = true;
    press('Ha');
    expect(await screen.findByText(/ikki marta yozilmaydi/)).toBeInTheDocument();
    first.unmount();
    drop = false;
    client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    vi.spyOn(Date, 'now').mockReturnValue(Date.now() + 6 * 60_000);
    show();
    press(`${NAME}: Pul olish`, await screen.findByRole('article', { name: NAME }));
    expect(screen.getByRole('alertdialog')).toHaveTextContent(/50\s000 so'm oldingizmi/);
    // A refusal that says nothing about the first request: still nobody knows
    refuse = 403;
    press('Yana yuborish');
    await waitFor(() => expect(screen.getAllByRole('alert')).toHaveLength(2));
    expect(screen.getByText(/ikki marta yozilmaydi/)).toBeInTheDocument();
    refuse = null;
    press('Yana yuborish');
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    expect(dispatch.account(41).balance).toBe(150_000_00);
    expect(new Set(writes().map((call) => call.idempotencyKey)).size).toBe(1);
    vi.mocked(Date.now).mockRestore();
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

  it('takes the cash of an order off the account when the customer paid by a transfer', async () => {
    dispatch.addDelivery({ order_uuid: 'o-1', state: 'delivered', held: false, courier: { id: 41, name: NAME } });
    dispatch.book(41, 'collected', '85000.00', { order: dispatch.deliveries[0]! });
    show(<OrderCourierCash order={finishedOrder()} />);
    fireEvent.click(await screen.findByRole('button', { name: "Naqd emas, o'tkazma ekan" }));
    press('Davom etish');
    expect(screen.getByRole('alert')).toHaveTextContent('Sababini yozing');
    type('Mijoz qanday to\'lagan', "Restoran kartasiga");
    press('Davom etish');
    press('Ha');
    expect(await screen.findByText(/^Yozildi\./)).toBeInTheDocument();
    expect(writes().map((call) => call.body)).toEqual([{ order_uuid: 'o-1', note: "Restoran kartasiga" }]);
    expect(dispatch.account(41).balance).toBe(200_000_00);
  });

  it('charges the courier for a cancelled order that was paid online, with the order', async () => {
    show(<OrderCourierCash order={finishedOrder({ status: 'canceled', payment_method: 'payme' })} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Qarz yozish' }));
    type(/Summa/, '40000');
    type('Sababi', "Ovqat yo'qolgan");
    press('Davom etish');
    press('Ha');
    expect(await screen.findByText(/^Yozildi\./)).toBeInTheDocument();
    expect(writes().map((call) => call.body)).toEqual([{ amount: '40000.00', reason: "Ovqat yo'qolgan", order_uuid: 'o-1' }]);
  });

  it('settles an unanswered charge about another order first, and still offers its own', async () => {
    const canceled = (uuid: string) => <OrderCourierCash order={finishedOrder({ uuid, status: 'canceled', payment_method: 'payme' })} />;
    const first = show(canceled('o-1'));
    fireEvent.click(await screen.findByRole('button', { name: 'Qarz yozish' }));
    type(/Summa/, '40000');
    type('Sababi', "Ovqat yo'qolgan");
    press('Davom etish');
    drop = true;
    press('Ha');
    expect(await screen.findByText(/ikki marta yozilmaydi/)).toBeInTheDocument();
    first.unmount();
    drop = false;
    show(canceled('o-2'));
    fireEvent.click(await screen.findByRole('button', { name: 'Qarz yozish' }));
    press('Yana yuborish');
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    expect(screen.queryByText(/^Yozildi\./)).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Qarz yozish' })).toBeInTheDocument();
    expect(writes().map((call) => call.body)).toEqual(Array(2).fill({ amount: '40000.00', reason: "Ovqat yo'qolgan", order_uuid: 'o-1' }));
    expect(dispatch.account(41).balance).toBe(240_000_00);
  });

  it('says and asks nothing for any other order, or where no cash is kept', () => {
    const { container } = show(<OrderCourierCash order={finishedOrder({ status: 'on_the_way' })} />);
    useCourierCashStore.setState({ kept: false });
    show(<OrderCourierCash order={finishedOrder()} />);
    expect(container).toBeEmptyDOMElement();
    expect(calls).toEqual([]);
  });
});
