import { render, screen, waitFor, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import userEvent from '@testing-library/user-event';
import { StaffApiProvider } from '@rizqim/staff';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AuthProvider } from '../AuthProvider';
import { I18nProvider } from '../I18nProvider';
import { makeBranch } from '../management/testSupport';
import { BranchScopeProvider } from '../shell/BranchScope';
import { ApiConfigContext } from '@/lib/apiConfig';
import { getStaffApi, setSession } from '@/lib/session/client';
import { API, json, mockFetch } from '@/test/helpers';
import { FakePartner } from '../../../../../packages/ts/staff/src/test/fakePartner';
import { partnerFixture } from '../../../../../packages/ts/staff/src/test/partnerFixtures';
import { OrdersBoard } from './OrdersBoard';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }), usePathname: () => '/orders' }));

beforeEach(() => window.localStorage.clear());
afterEach(() => setSession(null));

const MANAGER = ['orders.view', 'orders.manage', 'branches.manage'];
const TITLE = 'Yangi onlayn buyurtmalar kelmayapti: filial pauzada';
const ok = (data: unknown, extra: Record<string, unknown> = {}) => json({ success: true, message: 'ok', data, ...extra });

function open({ on = true, paused = [1], permissions = MANAGER }: { on?: boolean; paused?: number[]; permissions?: string[] } = {}) {
  const fake = new FakePartner(partnerFixture);
  fake.on = on;
  fake.setTime('2027-01-15T08:00:00.000Z');
  fake.branches = [];
  fake.premises = [makeBranch({ name: 'Chilonzor' }), makeBranch({ id: 2, name: 'Yunusobod' })];
  for (const branch of fake.premises.filter((one) => paused.includes(one.id))) Object.assign(branch, { status: 'temporarily_closed', is_open_now: false, pause: { until: '2027-01-15T08:25:00.000Z' } });
  const world: { after: (key: string) => Response | Promise<Response> | undefined } = { after: () => undefined };
  const person = { id: 1, name: 'Aziz', role: 'owner', permissions, branchId: null };
  const answer = (request: Request) => {
    const path = new URL(request.url).pathname;
    const reply = fake.handle({ method: request.method, path: path.replace('/api', ''), query: {} }, person);
    const response = reply ? json(reply.body, reply.status) : ok(fake.premises.map((branch) => fake.shownBranch(branch)));
    return world.after(`${request.method} ${path}`) ?? response;
  };
  const { calls } = mockFetch({
    'POST /api/session/refresh': () => json({ access_token: 'access', expires_at: new Date(Date.now() + 900_000).toISOString(), user: { id: 1, name: 'Aziz', role: 'owner' } }),
    'GET /api/v1/me/permissions': () => ok({ role: 'owner', store_id: 1, branch_id: null, branch_scoped: false, permissions, device_uuid: null, timezone: 'Asia/Tashkent' }),
    'GET /api/v1/staff/orders': () => ok([], { meta: { next_cursor: null, per_page: 100 } }),
    'GET /api/v1/owner/branches': answer,
    'GET /api/v1/staff/alerts': answer,
    'GET /api/v1/staff/app/bootstrap': answer,
    'DELETE /api/v1/owner/branches/1/pause': answer,
    'DELETE /api/v1/owner/branches/2/pause': answer,
  });
  render(
    <I18nProvider language="uz">
      <ApiConfigContext.Provider value={{ apiBaseUrl: API }}>
        <StaffApiProvider api={getStaffApi(API)}>
          <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
            <AuthProvider apiBaseUrl={API}>
              <BranchScopeProvider>
                <OrdersBoard />
              </BranchScopeProvider>
            </AuthProvider>
          </QueryClientProvider>
        </StaffApiProvider>
      </ApiConfigContext.Provider>
    </I18nProvider>,
  );
  return Object.assign(world, { fake, asked: () => calls.map((call) => `${call.method} ${new URL(call.url).pathname}`) });
}

// ignoreSecondPress: for a moment a mouse press on the same spot does nothing, and here every spot is the same one
const secondPressOver = () => new Promise((resolve) => setTimeout(resolve, 650));
const press = async (button: HTMLElement) => {
  button.focus();
  await userEvent.keyboard('{Enter}');
};
const strip = (name = TITLE) => screen.findByRole('region', { name });

describe('a paused branch on the orders board', () => {
  it('is named with its end, and one press opens it', async () => {
    const { fake } = open();
    const paused = within(await strip());
    expect(paused.getByRole('listitem')).toHaveTextContent('Chilonzor13:25 gacha pauza');
    expect(await paused.findByText('25 daqiqa qoldi')).toBeInTheDocument();
    await press(paused.getByRole('button', { name: 'Chilonzor: hozir ochish' }));
    expect(await screen.findByText('Chilonzor ochildi, buyurtma qabul qiladi.')).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: TITLE })).not.toBeInTheDocument();
    expect(fake.premises[0]!.status).toBe('active');
  });

  it('is one of several, each with its own button', async () => {
    const { fake } = open({ paused: [1, 2] });
    const paused = within(await strip('Yangi onlayn buyurtmalar kelmayapti: filiallar pauzada'));
    const button = paused.getByRole('button', { name: 'Chilonzor: hozir ochish' });
    await userEvent.click(button);
    const left = within(await strip());
    expect(left.getAllByRole('listitem')).toHaveLength(1);
    // The other branch has moved under the finger: the second half of a double press opens nothing
    await userEvent.click(left.getByRole('button', { name: 'Yunusobod: hozir ochish' }));
    expect(fake.premises.map((branch) => branch.status)).toEqual(['active', 'temporarily_closed']);
    await secondPressOver();
  });

  it('is shown without the button to somebody who may not open it', async () => {
    open({ permissions: ['orders.view', 'orders.manage'] });
    const paused = within(await strip());
    expect(paused.getByRole('listitem')).toHaveTextContent('13:25 gacha pauza');
    expect(paused.queryByRole('button')).not.toBeInTheDocument();
  });

  it('stays when the answer was lost and it could not be read again, with words that say so', async () => {
    const server = open();
    const paused = within(await strip());
    server.after = () => Promise.reject(new TypeError('network'));
    await press(paused.getByRole('button', { name: 'Chilonzor: hozir ochish' }));
    expect(await screen.findByRole('alert')).toHaveTextContent("Chilonzor hozir pauzadami yoki yo'qmi, noma'lum");
    expect(await paused.findByText(/o'zgargan bo'lishi mumkin/)).toBeInTheDocument();
  });

  it('closed by a colleague meanwhile is said to be closed, not opened', async () => {
    const { fake } = open();
    const paused = within(await strip());
    fake.changeBranch(fake.premises[0]!, { status: 'inactive' });
    await press(paused.getByRole('button', { name: 'Chilonzor: hozir ochish' }));
    expect(await screen.findByRole('alert')).toHaveTextContent("filial qo'lda yopilgan");
    await waitFor(() => expect(screen.queryByRole('region', { name: TITLE })).not.toBeInTheDocument());
  });

  it('is not there when none is paused, nor in a store without the partner app, which is asked nothing', async () => {
    open({ paused: [] });
    expect(await screen.findByTestId('board')).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: /pauzada/ })).not.toBeInTheDocument();
  });

  it('is not there in a store without the partner app, which is asked nothing for it', async () => {
    const { asked, fake } = open({ on: false, permissions: ['orders.view', 'branches.manage'] });
    fake.premises[0]!.status = 'temporarily_closed';
    expect(await screen.findByTestId('board')).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: /pauzada/ })).not.toBeInTheDocument();
    expect(asked().filter((key) => /branches|alerts|bootstrap/.test(key))).toEqual(['GET /api/v1/owner/branches']);
  });
});
