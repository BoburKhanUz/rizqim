import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../components/ui/MainButtonHost';
import { resetMainButtonForTests } from '../hooks/useMainButton';
import { useDialogQueue } from '../lib/dialogs';
import { userStorageKey } from '../lib/userStorage';
import { useAuthStore } from '../store/authStore';
import { useCourierCashStore } from '../store/courierCashStore';
import { useLanguageStore } from '../store/languageStore';
import { makeOrder, makeStore, makeUser } from '../test/factories';
import { courierFixture, makeFakeDispatch } from '../test/fakeDispatch';
import { ordersResponse } from '../test/ordersApi';
import { reply, stubStaffApi, type FakeCall } from '../test/staffFetch';
import CourierDashboard from './CourierDashboard';

// Phase 7 (K2): the courier's screen where the server keeps the couriers' cash, and where it does not

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

const ME = { id: 41, name: 'Sardor Aliyev' };
const waiting = makeOrder({ id: 1, uuid: 'o-1', short_code: 'K1', status: 'courier_assigned', order_type: 'delivery', type: 'delivery' });
const handedOver = makeOrder({ id: 2, uuid: 'o-2', short_code: 'K2', status: 'delivered', order_type: 'delivery', type: 'delivery', delivery_price: '12000.00', updated_at: new Date().toISOString() } as never);
let calls: FakeCall[];
let dispatch: ReturnType<typeof makeFakeDispatch>;
let earningsStatus: number;
let client: QueryClient;

beforeEach(() => {
  client = new QueryClient({ defaultOptions: { queries: { staleTime: 5 * 60_000 } } }); // as in the app
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser({ ...ME, role: 'courier' }), makeStore(), false);
  earningsStatus = 200;
  dispatch = makeFakeDispatch();
  Object.assign(dispatch, { on: true, cash: true, earnings: { total: '45000.00', deliveries: 3, cash_collected: '0.00' } });
  dispatch.addCourier(ME.id, ME.name);
  dispatch.addDelivery({ order_uuid: 'o-1', state: 'accepted', held: false, courier: ME });
  ({ calls } = stubStaffApi((call) => {
    if (call.method === 'POST') {
      const refused = dispatch.movedByOrder('o-1', 'on_the_way');
      return refused ? reply(refused.status, refused.body) : { success: true, message: '', data: waiting };
    }
    if (call.path === '/courier/earnings' && earningsStatus !== 200) return reply(earningsStatus, { success: false, message: 'x', data: { reason: 'not_implemented' } });
    const own = dispatch.handleCourier({ method: call.method, path: `/v1${call.path}`, query: call.query, body: null, idempotencyKey: null }, ME.id);
    return own ? reply(own.status, own.body) : ordersResponse([waiting, handedOver], { params: call.query }).data;
  }));
  vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
  client.clear();
  resetMainButtonForTests();
  useDialogQueue.setState({ queue: [] } as never);
  useCourierCashStore.setState({ kept: false });
  useAuthStore.getState().logout();
});

const show = () =>
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <CourierDashboard />
        <MainButtonHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );
const cashCalls = () => calls.filter((call) => call.path.startsWith('/courier/'));

describe('the courier’s cash', () => {
  it('is there on a new device from the first look on, and is remembered', async () => {
    show();
    expect(await screen.findByTestId('own-cash')).toBeInTheDocument();
    expect(await screen.findByText(/^Avval .* to'lang$/)).toBeInTheDocument();
    expect(calls.filter((call) => call.method === 'POST')).toEqual([]);
    await waitFor(() => expect(useCourierCashStore.getState().kept).toBe(true));
  });

  it.each([
    ['without the courier app', () => (dispatch.on = false)],
    ['whose server keeps no cash', () => (dispatch.cash = false)],
  ])('asks once per launch in a store %s, and counts the pay as before', async (_, without) => {
    without();
    show().unmount();
    show();
    expect(await screen.findByText(/^12\s000 so'm$/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Yo'lga chiqdim/ }));
    await waitFor(() => expect(calls.some((call) => call.method === 'POST')).toBe(true));
    await waitFor(() => expect(client.isFetching()).toBe(0));
    expect(cashCalls().map((call) => call.path)).toEqual(['/courier/cash']);
    expect(useCourierCashStore.getState().kept).toBe(false);
    expect(screen.queryByTestId('own-cash')).not.toBeInTheDocument();
  });

  it('says what to pay in after a refused pickup, shows the account, and remembers', async () => {
    show();
    fireEvent.click(await screen.findByRole('button', { name: /Yo'lga chiqdim/ }));
    await waitFor(() => expect(useDialogQueue.getState().queue[0]?.message).toMatch(/^Avval restoranga .* to'lang, keyin buyurtmani olib ketasiz\.$/));
    expect(await screen.findByText(/^Avval .* to'lang$/)).toBeInTheDocument();
    expect(await screen.findByTestId('own-cash')).toBeInTheDocument();
    expect(await screen.findByText(/^45\s000 so'm$/)).toBeInTheDocument();
    expect(useCourierCashStore.getState().kept).toBe(true);
    expect(Object.keys(localStorage).some((key) => key.startsWith(userStorageKey('courier-cash-storage', '')))).toBe(true);
  });

  it('says the way when the order is not the courier’s yet', async () => {
    const limit = courierFixture('order.status.409.cash_limit');
    vi.spyOn(dispatch, 'movedByOrder').mockReturnValue({ status: limit.status, body: { ...limit.response, data: { ...limit.response.data, delivery_uuid: null } } });
    show();
    fireEvent.click(await screen.findByRole('button', { name: /Yo'lga chiqdim/ }));
    await waitFor(() => expect(useDialogQueue.getState().queue[0]?.message).toContain('hali sizga biriktirilmagan'));
  });

  it('counts the pay itself where the server keeps cash and not earnings', async () => {
    useCourierCashStore.setState({ kept: true });
    earningsStatus = 501;
    show();
    expect(await screen.findByText(/^12\s000 so'm$/)).toBeInTheDocument();
    expect(await screen.findByTestId('own-cash')).toBeInTheDocument();
  });

  it('goes back to the old screen when the app is switched off for the store', async () => {
    useCourierCashStore.setState({ kept: true });
    dispatch.on = false;
    show();
    await waitFor(() => expect(useCourierCashStore.getState().kept).toBe(false));
    expect(await screen.findByText(/^12\s000 so'm$/)).toBeInTheDocument();
    expect(screen.queryByTestId('own-cash')).not.toBeInTheDocument();
    expect(screen.queryByText(/to'lang$/)).not.toBeInTheDocument();
  });
});
