import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useLanguageStore } from '../../store/languageStore';
import { answerDispatch, makeFakeDispatch } from '../../test/fakeDispatch';
import { reply, stubStaffApi, success, type FakeCall } from '../../test/staffFetch';
import { DeliveryDecisions } from './DeliveryDecisions';

// Phase 7 (K1): the delivery's decisions on the staff order screen, on the shared fake of the courier server

vi.mock('../../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

const ALL = ['orders.view', 'orders.assign_courier', 'orders.cancel'];
let calls: FakeCall[];
let dispatch: ReturnType<typeof makeFakeDispatch>;
let permissions: string[];
let broken: string | null;
let client: QueryClient;

beforeEach(() => {
  client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  useLanguageStore.setState({ language: 'uz' });
  permissions = ALL;
  broken = null;
  dispatch = makeFakeDispatch();
  dispatch.on = true;
  dispatch.addCourier(41, 'Sardor Aliyev');
  dispatch.addCourier(42, 'Jasur Tursunov');
  ({ calls } = stubStaffApi((call) => {
    if (broken !== null && call.path.startsWith(broken)) throw new TypeError('Failed to fetch');
    if (call.path === '/me/permissions') return success({ role: 'manager', store_id: 1, branch_id: 1, permissions });
    return answerDispatch(dispatch, call, permissions) ?? reply(404);
  }));
  vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => client.clear());

const show = (uuid: string, status: 'on_the_way' | 'canceled' | 'preparing' = 'on_the_way', type: 'delivery' | 'pickup' = 'delivery') =>
  render(
    <QueryClientProvider client={client}>
      <DeliveryDecisions order={{ uuid, status, type }} />
    </QueryClientProvider>,
  );
const press = (name: string, within_: HTMLElement = document.body) => fireEvent.click(within(within_).getByRole('button', { name }));
const writes = () => calls.filter((call) => call.method === 'POST');

describe('DeliveryDecisions', () => {
  it('shows nothing and asks one question in a store without the courier app', async () => {
    const delivery = dispatch.addDelivery({ state: 'failed' });
    dispatch.on = false;
    const { container } = show(delivery.order_uuid);
    await waitFor(() => expect(calls).toHaveLength(1));
    await waitFor(() => expect(client.isFetching()).toBe(0));
    expect(container).toBeEmptyDOMElement();
    expect(calls).toHaveLength(1);
  });

  it('asks nothing about an order that cannot have a delivery', () => {
    show('o-1', 'preparing');
    show('o-1', 'on_the_way', 'pickup');
    expect(calls).toEqual([]);
  });

  it('shows nothing to somebody who does not give orders to couriers', async () => {
    permissions = ['orders.view'];
    const { container } = show(dispatch.addDelivery({ state: 'failed' }).order_uuid);
    await waitFor(() => expect(calls.map((call) => call.path)).toEqual(['/dispatch/couriers/live', '/me/permissions']));
    await waitFor(() => expect(client.isFetching()).toBe(0));
    expect(container).toBeEmptyDOMElement();
    expect(calls).toHaveLength(2);
  });

  it('asks /dispatch nothing when the permissions are known and open no door', () => {
    client.setQueryData(['me', 'permissions'], { role: 'manager', permissions: ['orders.view'] });
    show(dispatch.addDelivery({ state: 'failed' }).order_uuid);
    expect(calls).toEqual([]);
  });

  it('stops asking about a cancelled order once its food is back', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const delivery = dispatch.addDelivery({ state: 'canceled', held: true });
    show(delivery.order_uuid, 'canceled');
    const asked = () => calls.filter((call) => call.path === '/dispatch/deliveries').length;
    expect(await screen.findByTestId('order-delivery')).toBeInTheDocument();
    const first = asked();
    delivery.held = false;
    await vi.advanceTimersByTimeAsync(16_000);
    await waitFor(() => expect(screen.queryByTestId('order-delivery')).not.toBeInTheDocument());
    const last = asked();
    expect(last).toBeGreaterThan(first);
    await vi.advanceTimersByTimeAsync(60_000);
    expect(asked()).toBe(last);
    vi.useRealTimers();
  });

  it('cancels a failed delivery with the version it saw, the money said first, and then asks for the food', async () => {
    const delivery = dispatch.addDelivery({ state: 'failed', version: 7 });
    show(delivery.order_uuid);
    expect(await screen.findByText('Ovqat hali kuryerda')).toBeInTheDocument();
    press('Buyurtmani bekor qilish');
    const dialog = screen.getByRole('alertdialog');
    expect(dialog).toHaveTextContent("Mijozning puliMijoz hali to'lamagan");
    expect(writes()).toEqual([]);
    press('Buyurtmani bekor qilish', dialog);
    expect(await screen.findByText('Bajarildi. Endi: Bekor qilindi.')).toBeInTheDocument();
    expect(writes()[0]).toMatchObject({ path: `/dispatch/deliveries/${delivery.uuid}/resolve-failure`, body: { decision: 'cancel', version: 7 }, idempotencyKey: expect.stringMatching(/.{8,}/) });
    expect(within(screen.getByRole('group', { name: 'Yetkazish: qaror' })).getAllByRole('button')).toHaveLength(1);
    press('Ovqat qaytdi');
    press('Ovqat qaytdi', screen.getByRole('alertdialog'));
    // The delivery is over, and it still says what was done
    await waitFor(() => expect(screen.queryByTestId('order-delivery')).not.toBeInTheDocument());
    expect(screen.getByRole('status')).toHaveTextContent('Bajarildi. Endi: Bekor qilindi.');
  });

  it('gives the order to another courier, and only after one is chosen', async () => {
    const delivery = dispatch.addDelivery({ state: 'accepted', courier: { id: 41, name: 'Sardor Aliyev' } });
    show(delivery.order_uuid);
    fireEvent.click(await screen.findByRole('button', { name: 'Boshqa kuryerga berish' }));
    const dialog = screen.getByRole('alertdialog');
    const choice = await within(dialog).findByRole('radio', { name: /Jasur Tursunov/ });
    press('Boshqa kuryerga berish', dialog);
    expect(within(dialog).getByRole('alert')).toHaveTextContent('Kuryerni tanlang.');
    expect(writes()).toEqual([]);
    fireEvent.click(choice);
    press('Boshqa kuryerga berish', dialog);
    expect(await screen.findByText('Kuryer: Jasur Tursunov')).toBeInTheDocument();
    expect(writes()[0]!.body).toEqual({ courier_id: 42, version: 3 });
  });

  // Phase 7 (K2)
  it('calls food lost only with a reason, only by somebody in charge of the cash, only where it is kept', async () => {
    const delivery = dispatch.addDelivery({ state: 'failed', version: 7 });
    show(delivery.order_uuid);
    await screen.findByRole('button', { name: 'Ovqat qaytdi' });
    expect(screen.queryByRole('button', { name: "Ovqat yo'qoldi" })).not.toBeInTheDocument();
    cleanup();
    client.clear();
    dispatch.cash = true;
    permissions = [...ALL, 'courier_cash.manage'];
    show(delivery.order_uuid);
    fireEvent.click(await screen.findByRole('button', { name: "Ovqat yo'qoldi" }));
    const dialog = screen.getByRole('alertdialog');
    press("Ovqat yo'qoldi", dialog);
    expect(within(dialog).getByRole('alert')).toHaveTextContent('Sababini yozing');
    expect(writes()).toEqual([]);
    fireEvent.change(within(dialog).getByRole('textbox'), { target: { value: 'Tushib ketgan' } });
    press("Ovqat yo'qoldi", dialog);
    await waitFor(() => expect(writes().map((call) => call.body)).toEqual([{ result: 'lost', note: 'Tushib ketgan', version: 7 }]));
  });

  it('sends the order again with the same courier once the food is off their hands', async () => {
    dispatch.cash = true;
    const delivery = dispatch.addDelivery({ state: 'failed', version: 7, held: false, courier: { id: 41, name: 'Sardor Aliyev' } });
    delivery.times = { ...delivery.times, returned_at: '2027-01-15T10:00:00Z' };
    show(delivery.order_uuid);
    fireEvent.click(await screen.findByRole('button', { name: "Yana jo'natish" }));
    const dialog = screen.getByRole('alertdialog');
    fireEvent.click(await within(dialog).findByRole('radio', { name: /Sardor Aliyev/ }));
    press("Yana jo'natish", dialog);
    await waitFor(() => expect(writes().map((call) => call.body)).toEqual([{ courier_id: 41, version: 7 }]));
  });

  it('says that the food was lost, on the card and before it is sent again', async () => {
    dispatch.cash = true;
    permissions = [...ALL, 'courier_cash.manage'];
    show(dispatch.addDelivery({ state: 'failed', version: 7, courier: { id: 41, name: 'Sardor Aliyev' } }).order_uuid);
    fireEvent.click(await screen.findByRole('button', { name: "Ovqat yo'qoldi" }));
    const lost = screen.getByRole('alertdialog');
    fireEvent.change(within(lost).getByRole('textbox'), { target: { value: 'Tushib ketgan' } });
    press("Ovqat yo'qoldi", lost);
    expect(await screen.findByText("Ovqat yo'qolgan")).toBeInTheDocument();
    expect(screen.queryByText("Ovqat restoranda")).not.toBeInTheDocument();
    fireEvent.click(await screen.findByRole('button', { name: "Yana jo'natish" }));
    expect(screen.getByRole('alertdialog')).toHaveTextContent('Ovqat yo\'qolgan, u qayta tayyorlanadi');
    expect(screen.getByRole('alertdialog')).not.toHaveTextContent("o'shaning o'zi");
  });

  it('hides the decisions a person has no permission for', async () => {
    permissions = ['orders.assign_courier'];
    show(dispatch.addDelivery({ state: 'failed' }).order_uuid);
    expect(await screen.findByRole('button', { name: 'Qayta olib borish' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Buyurtmani bekor qilish' })).not.toBeInTheDocument();
  });

  it('does nothing with a delivery that has changed, and says what is different', async () => {
    const delivery = dispatch.addDelivery({ state: 'accepted' });
    show(delivery.order_uuid);
    fireEvent.click(await screen.findByRole('button', { name: 'Kuryerdan olish' }));
    Object.assign(delivery, { state: 'picked_up', version: 4, held: true });
    press('Kuryerdan olish', screen.getByRole('alertdialog'));
    expect(await screen.findByText("Buyurtma o'zgargan. Hech narsa qilinmadi, ma'lumot yangilandi.")).toBeInTheDocument();
    expect(delivery.state).toBe('picked_up');
  });

  it('says that the delivery did not load, and reads it again', async () => {
    broken = '/dispatch/deliveries';
    show(dispatch.addDelivery({ state: 'accepted' }).order_uuid);
    expect(await screen.findByText("Yetkazish ma'lumoti yuklanmadi")).toBeInTheDocument();
    broken = null;
    press('Qayta urinish');
    expect(await screen.findByRole('button', { name: 'Kuryer olib ketdi' })).toBeInTheDocument();
  });
});
