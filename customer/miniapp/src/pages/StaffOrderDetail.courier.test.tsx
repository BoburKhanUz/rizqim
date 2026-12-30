import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { configure, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../components/ui/MainButtonHost';
import { resetMainButtonForTests } from '../hooks/useMainButton';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { makeStore, makeUser } from '../test/factories';
import { answerDispatch, makeFakeDispatch } from '../test/fakeDispatch';
import { makeStaffOrder } from '../test/staffOrdersApi';
import { reply, stubStaffApi, success, type FakeCall } from '../test/staffFetch';
import StaffOrderDetail from './StaffOrderDetail';

// Phase 7 (K1): the staff order screen of an order that is with a courier: the manager who carries it themselves, and the
// cancel after the hand-over

// The first screen of the file is slow on a busy machine: a wait ends as soon as what it waits for is there, so more time only
// keeps it from giving up too early
configure({ asyncUtilTimeout: 10_000 });
vi.setConfig({ testTimeout: 30_000 });

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

const ME = { id: 2, name: 'Bobur Menejer' };
const SARDOR = { id: 41, name: 'Sardor Aliyev' };
const ALL = ['orders.view', 'orders.assign_courier', 'orders.cancel'];

let calls: FakeCall[];
let dispatch: ReturnType<typeof makeFakeDispatch>;
let permissions: string[];
let order: ReturnType<typeof makeStaffOrder>;
let complete: (code: string | undefined) => unknown;
let client: QueryClient;

const refuse = (status: number, reason: string, data: Record<string, unknown> = {}) => reply(status, { success: false, message: 'x', data: { reason, ...data } });

beforeEach(() => {
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser({ ...ME, role: 'manager', branch_id: 1 }), makeStore(), false);
  permissions = ALL;
  dispatch = makeFakeDispatch();
  dispatch.on = true;
  complete = () => success({ ...order, status: 'delivered' });
  ({ calls } = stubStaffApi((call) => {
    if (call.path === '/me/permissions') return success({ role: 'manager', store_id: 1, branch_id: 1, permissions });
    if (call.path === `/staff/orders/${order.uuid}/status`) {
      const { status } = call.body as { status: string };
      // CourierDeliveryTracker::refuseUnconfirmed
      if (status === 'delivered' && dispatch.on && dispatch.deliveries.some((one) => one.confirmation === 'code' && one.courier?.id === ME.id)) return refuse(409, 'confirmation_required');
      order = { ...order, status };
      return success(order);
    }
    if (call.path === `/staff/orders/${order.uuid}`) return success({ ...order, status_history: [] });
    if (call.path === `/orders/${order.uuid}/complete`) return complete((call.body as { code?: string } | undefined)?.code);
    return answerDispatch(dispatch, call, permissions) ?? reply(404);
  }));
  vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
  client.clear();
  resetMainButtonForTests();
  useAuthStore.getState().logout();
});

function withCourier(courier: typeof ME, over: Parameters<typeof makeStaffOrder>[0] = {}, confirmation: 'code' | 'none' = 'code') {
  const delivery = dispatch.addDelivery({ state: 'picked_up', courier, confirmation });
  order = makeStaffOrder({ uuid: delivery.order_uuid, short_code: 'K100', status: 'on_the_way', type: 'delivery', payment_method: 'cash', payment_status: 'pending', total_price: '92000.00', courier: { ...courier, phone: null }, ...over });
  return delivery;
}
const open = () =>
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[`/manager/orders/${order.uuid}`]}>
        <Routes>
          <Route path="/manager/orders/:uuid" element={<StaffOrderDetail />} />
        </Routes>
        <MainButtonHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );
const asked = (start: string) => calls.filter((call) => call.path.startsWith(start));
const settled = () => waitFor(() => expect(client.isFetching()).toBe(0));

describe('a manager who is the courier of the order', () => {
  it("closes it with the customer's code, and is not offered to do without", async () => {
    complete = (code) => (code === '4821' ? success((order = { ...order, status: 'delivered' })) : refuse(422, 'code_invalid', { attempts_left: 4 }));
    withCourier(ME);
    open();
    expect(await screen.findByRole('button', { name: 'Boshqa kuryerga berish' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Kodsiz tasdiqlash' })).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Yetkazib berildi' }));
    const dialog = await screen.findByRole('dialog', { name: '#K100: mijoz kodi' });
    for (const code of ['1111', '4821']) {
      fireEvent.change(within(dialog).getByLabelText('Kod'), { target: { value: code } });
      fireEvent.click(within(dialog).getByRole('button', { name: 'Topshirdim' }));
      if (code === '1111') expect(await within(dialog).findByText("Kod noto'g'ri. Yana 4 marta urinish mumkin.")).toBeInTheDocument();
    }
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(asked(`/orders/${order.uuid}/complete`).map((call) => call.body)).toEqual([{ code: '1111' }, { code: '4821' }]);
    // The order is read again: it is over
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Yetkazib berildi' })).not.toBeInTheDocument());
  });

  it('hears at once that the tries are used up', async () => {
    withCourier(ME).code_attempts_left = 0;
    open();
    await screen.findByTestId('order-delivery');
    fireEvent.click(screen.getByRole('button', { name: 'Yetkazib berildi' }));
    expect(await screen.findByRole('alertdialog')).toHaveTextContent("Restoranga qo'ng'iroq qiling");
  });

  it('presses once where no code is asked, as everybody does for the order of another courier', async () => {
    withCourier(ME, {}, 'none');
    const mine = open();
    fireEvent.click(await screen.findByRole('button', { name: 'Yetkazib berildi' }));
    await waitFor(() => expect(order.status).toBe('delivered'));
    mine.unmount();
    client.clear();
    dispatch.deliveries = [];

    withCourier(SARDOR);
    open();
    expect(await screen.findByRole('button', { name: 'Kodsiz tasdiqlash' })).toBeInTheDocument();
  });
});

describe('cancelling an order a courier has', () => {
  const cancelButton = () => screen.findByRole('button', { name: 'Bekor qilish' });

  it('says who holds the food and what happens to the money, then cancels with a reason', async () => {
    withCourier(SARDOR);
    open();
    fireEvent.click(await cancelButton());
    const dialog = await screen.findByRole('dialog', { name: 'Buyurtmani bekor qilish #K100' });
    expect(dialog).toHaveTextContent('Ovqat hozir kuryerda (Sardor Aliyev)');
    expect(dialog).toHaveTextContent("Mijozning puliMijoz hali to'lamagan: 92 000 so'm naqd olinmagan");
    fireEvent.click(within(dialog).getAllByRole('radio')[0]!);
    fireEvent.click(within(dialog).getByRole('button', { name: 'Bekor qilish' }));
    await waitFor(() => expect(order.status).toBe('canceled'));
    expect(asked(`/staff/orders/${order.uuid}/status`)[0]!.body).toMatchObject({ status: 'canceled', reason: expect.any(String) });
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  });

  it('is there for somebody who may cancel but gives no orders to couriers, without asking what is not theirs', async () => {
    permissions = ['orders.view', 'orders.cancel'];
    withCourier(SARDOR, { payment_method: 'keshbek', payment_status: 'paid' });
    open();
    fireEvent.click(await cancelButton());
    expect(await screen.findByRole('dialog')).toHaveTextContent('keshbek hisobiga qaytadi');
    expect(asked('/dispatch/deliveries')).toEqual([]);
    expect(screen.queryByTestId('order-delivery')).not.toBeInTheDocument();
  });

  it('is left to the decision about the delivery once that has failed', async () => {
    withCourier(SARDOR).state = 'failed';
    open();
    expect(await screen.findByRole('button', { name: 'Buyurtmani bekor qilish' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Bekor qilish' })).not.toBeInTheDocument();
  });

  it('is not there without the courier app, and nothing more is asked than whether there is one', async () => {
    withCourier(SARDOR);
    dispatch.on = false;
    open();
    await screen.findByRole('heading', { name: 'Buyurtma #K100' });
    await waitFor(() => expect(asked('/dispatch/')).toHaveLength(1));
    await settled();
    expect(screen.queryByRole('button', { name: 'Bekor qilish' })).not.toBeInTheDocument();
    expect(calls.map((call) => call.path)).toEqual([`/staff/orders/${order.uuid}`, '/dispatch/couriers/live']);
  });

  it('is not there without the permission, and a refused person is not asked for again by the next screen', async () => {
    permissions = ['orders.view'];
    withCourier(SARDOR);
    for (let screenful = 0; screenful < 3; screenful++) {
      const { unmount } = open();
      await screen.findByRole('heading', { name: 'Buyurtma #K100' });
      await waitFor(() => expect(asked('/me/permissions')).toHaveLength(1));
      await settled();
      expect(screen.queryByRole('button', { name: 'Bekor qilish' })).not.toBeInTheDocument();
      unmount();
    }
    expect(asked('/dispatch/')).toHaveLength(1);
  });
});
