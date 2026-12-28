import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { StaffOrder } from '@rizqim/staff';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { makeStore, makeUser } from '../test/factories';
import { answerPartner, makeFakePartner } from '../test/fakePartner';
import { makeStaffOrder, staffOrdersResponse } from '../test/staffOrdersApi';
import { stubStaffApi, success, type FakeCall } from '../test/staffFetch';
import ManagerDashboard from './ManagerDashboard';
import StaffOrderDetail from './StaffOrderDetail';

// Phase 8 (H1-W): "Ko'rdim" on the manager's order card and on the order screen

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

let calls: FakeCall[];
let order: StaffOrder;
let partner: ReturnType<typeof makeFakePartner>;
let permissions: string[];

const settle = (ms = 50) => act(() => vi.advanceTimersByTimeAsync(ms));
const open = async (path: string) => {
  const view = render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path="/" element={<ManagerDashboard />} />
          <Route path="/manager/orders/:uuid" element={<StaffOrderDetail />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await settle();
  return view;
};
const button = () => screen.queryByRole('button', { name: "Ko'rdim" });
const alertCalls = () => calls.filter((call) => call.path.startsWith('/staff/alerts')).map((call) => `${call.method} ${call.path}`);

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'setInterval', 'clearInterval', 'Date'] });
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser({ role: 'manager', name: 'Bobur Menejer' }), makeStore(), false);
  order = makeStaffOrder({ status: 'accepted', type: 'pickup', payment_method: 'payme', payment_status: 'paid' });
  partner = makeFakePartner();
  partner.on = true;
  partner.addAlert({ id: 5013, order_uuid: order.uuid });
  partner.statusOf = () => order.status;
  permissions = ['orders.view', 'orders.manage'];
  ({ calls } = stubStaffApi((call) => {
    const answer = answerPartner(partner, call, permissions);
    if (answer) return answer;
    if (call.path === '/staff/orders') return staffOrdersResponse([order], call.query);
    if (call.path === `/staff/orders/${order.uuid}`) return success({ ...order, status_history: [], refund_by: null, refund_returned: null });
    return success([]);
  }));
});

afterEach(() => {
  useAuthStore.getState().logout();
  vi.useRealTimers();
});

describe.each([
  ['the order card', () => '/'],
  ['the order screen', () => `/manager/orders/${order.uuid}`],
])('"Ko\'rdim" on %s', (_screen, path) => {
  it('pressed twice is one request, and says who saw it', async () => {
    await open(path());
    const press = button()!;
    fireEvent.click(press);
    fireEvent.click(press);
    await settle();
    expect(screen.getByText("Ko'rdi: Bobur Menejer")).toBeInTheDocument();
    expect(button()).toBeNull();
    expect(alertCalls().filter((call) => call.startsWith('POST'))).toEqual(['POST /staff/alerts/5013/ack']);
  });

  it('says who was first', async () => {
    await open(path());
    partner.answerBy(partner.alerts[0]!, { id: 9, name: 'Dilnoza Karimova' });
    fireEvent.click(button()!);
    await settle();
    expect(screen.getByText("Ko'rdi: Dilnoza Karimova")).toBeInTheDocument();
  });

  it('is gone once the order moved on', async () => {
    await open(path());
    expect(button()).not.toBeNull();
    order = { ...order, status: 'preparing' };
    await settle(60_000);
    expect(button()).toBeNull();
  });

  it('is not shown in a store without the partner app, which is asked one question', async () => {
    partner.on = false;
    await open(path());
    await settle(60_000);
    expect(button()).toBeNull();
    expect(alertCalls()).toEqual(['GET /staff/alerts']);
  });

  it('is not shown to somebody without the right', async () => {
    permissions = ['orders.view'];
    await open(path());
    await settle(60_000);
    expect(button()).toBeNull();
    expect(alertCalls()).toEqual(['GET /staff/alerts']);
  });

  it('asks nothing about an order nobody has to see', async () => {
    order = { ...order, payment_method: 'cash', payment_status: 'pending' };
    await open(path());
    await settle(60_000);
    expect(alertCalls()).toEqual([]);
  });
});

it('the order screen knows what was pressed on the card', async () => {
  await open('/');
  fireEvent.click(button()!);
  await settle();
  fireEvent.click(within(screen.getByRole('article')).getByRole('button', { name: /batafsil/ }));
  await settle();
  expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Buyurtma #A1B2');
  expect(screen.getByText("Ko'rdi: Bobur Menejer")).toBeInTheDocument();
});
