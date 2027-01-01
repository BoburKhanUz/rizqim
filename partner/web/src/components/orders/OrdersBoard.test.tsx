import type { ReactElement } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { StaffApiProvider, type StaffOrder, type StaffOrderDetail } from '@rizqim/staff';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AuthProvider } from '../AuthProvider';
import { I18nProvider } from '../I18nProvider';
import { ApiConfigContext } from '@/lib/apiConfig';
import { getStaffApi, setSession } from '@/lib/session/client';
import { courierFixture } from '@/test/courierFixtures';
import { API, json, mockFetch } from '@/test/helpers';
import { OrdersBoard } from './OrdersBoard';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }), usePathname: () => '/orders' }));

beforeEach(() => window.localStorage.clear());
afterEach(() => setSession(null));

const OWNER = ['orders.view', 'orders.manage', 'orders.cancel', 'orders.assign_courier', 'kitchen.manage'];
const ok = (data: unknown, extra: Record<string, unknown> = {}) => json({ success: true, message: 'ok', data, ...extra });
const page = (orders: unknown[], next: string | null = null) => ok(orders, { meta: { next_cursor: next, per_page: 100 } });

let id = 0;
function makeOrder(over: Partial<StaffOrder> = {}): StaffOrder {
  id += 1;
  return {
    uuid: `00000000-0000-4000-8000-${String(id).padStart(12, '0')}`,
    short_code: `A${100 + id}`,
    status: 'new',
    status_label: 'Yangi',
    type: 'delivery',
    channel: 'telegram',
    store_id: 1,
    branch_id: 2,
    branch_name: 'Chilonzor',
    payment_method: 'cash',
    payment_status: 'pending',
    awaits_payment: false,
    pickup: null,
    packaging_amount: '0.00',
    subtotal: '40000.00',
    discount: '0.00',
    delivery_price: '5000.00',
    service_charge_amount: '0.00',
    place_fee_amount: '0.00',
    total_price: '45000.00',
    notes: null,
    guests_count: null,
    hall_ref: null,
    table_ref: null,
    cancel_reason: null,
    cancel_note: null,
    customer: { name: 'Aziz', phone: '+998901234567' },
    delivery: { address: 'Chilonzor 9', latitude: null, longitude: null, zone_name: 'Markaz' },
    courier: null,
    items_total: 1,
    items_ready: 0,
    items: [
      {
        id: id * 10,
        product_name: 'Osh',
        variant_name: null,
        quantity: 1.5,
        unit: 'kg',
        quantity_label: '1.5 kg',
        modifiers: [{ name: 'Qazi', quantity: 1 }],
        kitchen_status: 'pending',
        ready_at: null,
        total_price: '40000.00',
      },
    ],
    created_at: new Date(Date.now() - 2 * 60_000).toISOString(),
    updated_at: new Date().toISOString(),
    accepted_at: null,
    preparing_at: null,
    ready_at: null,
    closed_at: null,
    waiting_seconds: 120,
    ...over,
  };
}

const detailOf = (order: StaffOrder): StaffOrderDetail => ({
  ...order,
  status_history: [{ from_status: null, status: 'new', created_at: order.created_at }],
  refund_by: null,
  refund_returned: null,
  refund_due: null,
  till_refund_due: null,
  can_mark_cash_refunded: false,
});

function renderBoard(permissions = OWNER, ui: ReactElement = <OrdersBoard />) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <I18nProvider language="uz">
      <ApiConfigContext.Provider value={{ apiBaseUrl: API }}>
        <StaffApiProvider api={getStaffApi(API)}>
          <QueryClientProvider client={queryClient}>
            <AuthProvider apiBaseUrl={API}>{ui}</AuthProvider>
          </QueryClientProvider>
        </StaffApiProvider>
      </ApiConfigContext.Provider>
    </I18nProvider>,
  );
  return { permissions, queryClient };
}

const signIn = (permissions: string[]) => ({
  'POST /api/session/refresh': () => json({ access_token: 'access', expires_at: new Date(Date.now() + 900_000).toISOString(), user: { id: 1, name: 'Aziz', role: 'owner' } }),
  'GET /api/v1/me/permissions': () => json({ success: true, message: 'ok', data: { role: 'owner', store_id: 1, branch_id: null, branch_scoped: false, permissions, device_uuid: null, timezone: 'Asia/Tashkent' } }),
});

// GET /staff/orders answered by scope: `active` and `history` lists
function serveOrders(active: StaffOrder[], finished: StaffOrder[] = []) {
  return (request: Request) => (new URL(request.url).searchParams.get('scope') === 'history' ? page(finished) : page(active));
}

const column = (name: string) => screen.getByRole('region', { name });

// A pickup for later: wanted in four hours, cooked from an hour before
function laterPickup() {
  const at = new Date(Date.now() + 4 * 3_600_000);
  const text = (options: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Tashkent', ...options }).format(at);
  const time = text({ hour: '2-digit', minute: '2-digit' });
  return {
    time,
    pickup: {
      pickup_at: at.toISOString(),
      kitchen_fire_at: new Date(at.getTime() - 3_600_000).toISOString(),
      kitchen_fired_at: null,
      waiting: true,
      local_time: `${text({ day: '2-digit', month: '2-digit' }).replace('/', '.')} ${time}`,
    },
  };
}

describe('the orders board', () => {
  it('says for when a later pickup is, before it is accepted and in the detail, and never late for the wait', async () => {
    const { pickup, time } = laterPickup();
    const hours = (n: number) => new Date(Date.now() - n * 3_600_000).toISOString();
    const fresh = makeOrder({ type: 'pickup', pickup });
    const taken = makeOrder({ type: 'pickup', pickup, status: 'accepted', created_at: hours(2), accepted_at: hours(2), waiting_seconds: 0 });
    mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': serveOrders([fresh, taken]) });
    renderBoard();

    await screen.findByText(`#${fresh.short_code}`);
    for (const order of [fresh, taken]) {
      const card = screen.getByRole('article', { name: `#${order.short_code}` });
      expect(within(card).getByTestId('pickup-for-later')).toHaveTextContent(new RegExp(`${time} ga.*Tayyorlashni .* da boshlang`));
    }
    expect(within(screen.getByRole('article', { name: `#${taken.short_code}` })).queryByText('120 daq')).not.toBeInTheDocument();
    await userEvent.click(within(screen.getByRole('article', { name: `#${fresh.short_code}` })).getByRole('button', { name: new RegExp(`${fresh.short_code}`) }));
    expect(within(await screen.findByRole('dialog')).getByTestId('pickup-for-later')).toHaveTextContent(`${time} ga`);
  });

  it('shows an online order nobody has paid yet greyed, last, uncounted and without "Qabul qilish"', async () => {
    const unpaid = makeOrder({ payment_method: 'click', awaits_payment: true, created_at: new Date(Date.now() - 20 * 60_000).toISOString() });
    const cash = makeOrder();
    mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': serveOrders([unpaid, cash]) });
    renderBoard();

    await screen.findByText(`#${unpaid.short_code}`);
    const cards = within(column('Yangi')).getAllByRole('article') as [HTMLElement, HTMLElement];
    expect(cards.map((card) => card.getAttribute('aria-label'))).toEqual([`#${cash.short_code}`, `#${unpaid.short_code}`]);
    expect(within(column('Yangi')).getByLabelText('1 ta')).toHaveTextContent('1');
    expect(within(cards[1]).getByText("To'lov kutilmoqda")).toBeInTheDocument();
    expect(within(cards[1]).queryByText('20 daq')).not.toBeInTheDocument();
    expect(within(cards[1]).queryByRole('button', { name: 'Qabul qilish' })).not.toBeInTheDocument();
    expect(within(cards[0]).getByRole('button', { name: 'Qabul qilish' })).toBeInTheDocument();
  });

  it('shows an unpaid online order that stands alone in its column, not "empty"', async () => {
    const unpaid = makeOrder({ payment_method: 'click', awaits_payment: true });
    mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': serveOrders([unpaid]) });
    renderBoard();

    expect(await screen.findByRole('article', { name: `#${unpaid.short_code}` })).toBeInTheDocument();
    expect(within(column('Yangi')).queryByText("Bo'sh")).not.toBeInTheDocument();
    expect(within(column('Yangi')).getByLabelText('0 ta')).toBeInTheDocument();
  });

  it('lays the orders out in columns, oldest first, with today’s finished ones last', async () => {
    const late = makeOrder({ created_at: new Date(Date.now() - 12 * 60_000).toISOString() });
    const fresh = makeOrder();
    const cooking = makeOrder({ status: 'preparing', items_total: 3, items_ready: 1 });
    const ready = makeOrder({ status: 'ready', type: 'pickup' });
    const away = makeOrder({ status: 'on_the_way', courier: { id: 9, name: 'Bobur', phone: null } });
    const done = makeOrder({ status: 'delivered', closed_at: new Date().toISOString() });
    const canceled = makeOrder({ status: 'canceled', closed_at: new Date().toISOString() });
    const { calls } = mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': serveOrders([fresh, late, cooking, ready, away], [done, canceled]) });
    renderBoard();

    await screen.findByText(`#${late.short_code}`);
    const codes = (name: string) => within(column(name)).queryAllByRole('article').map((card) => card.getAttribute('aria-label'));
    expect(codes('Yangi')).toEqual([`#${late.short_code}`, `#${fresh.short_code}`]);
    expect(codes('Oshxonada')).toEqual([`#${cooking.short_code}`]);
    expect(codes('Tayyor')).toEqual([`#${ready.short_code}`]);
    expect(codes("Yo'lda")).toEqual([`#${away.short_code}`]);
    expect(codes('Bugun yakunlangan')).toHaveLength(2);

    // Counts, waiting time, items with weights, kitchen progress, courier
    expect(within(column('Yangi')).getByLabelText('2 ta')).toHaveTextContent('2');
    expect(within(column('Yangi')).getByText('12 daq').closest('[data-tone]')).toHaveAttribute('data-tone', 'late');
    expect(within(column('Oshxonada')).getByText('Oshxona: 1/3')).toBeInTheDocument();
    // The column holds accepted orders too: the card says its own state
    expect(within(column('Oshxonada')).getByText('Tayyorlanmoqda')).toBeInTheDocument();
    expect(within(column('Yangi')).getAllByText('1.5 kg')).toHaveLength(2);
    expect(within(column("Yo'lda")).getByText('Kuryer: Bobur')).toBeInTheDocument();

    const query = (scope: string) => calls.map((call) => new URL(call.url)).find((url) => url.pathname === '/api/v1/staff/orders' && url.searchParams.get('scope') === scope)!.searchParams;
    expect(query('active').get('per_page')).toBe('100');
    expect(query('history').get('date')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it('accepts an order from its card with the staff status endpoint', async () => {
    const user = userEvent.setup();
    const order = makeOrder();
    let accepted = false;
    const { calls } = mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': (request) => serveOrders(accepted ? [{ ...order, status: 'accepted' }] : [order])(request),
      [`POST /api/v1/staff/orders/${order.uuid}/status`]: () => {
        accepted = true;
        return ok({ ...order, status: 'accepted' });
      },
    });
    renderBoard();
    await user.click(await within(await screen.findByRole('article', { name: `#${order.short_code}` })).findByRole('button', { name: 'Qabul qilish' }));
    const post = calls.find((call) => call.method === 'POST' && call.url.endsWith('/status'))!;
    expect(await post.json()).toEqual({ status: 'accepted' });
    expect(await screen.findByText(`#${order.short_code}: Qabul qilindi`)).toBeInTheDocument();
    await waitFor(() => expect(within(column('Oshxonada')).getByRole('article', { name: `#${order.short_code}` })).toBeInTheDocument());
  });

  it('rejects with a reason, and shows the server refusal in words', async () => {
    const user = userEvent.setup();
    const order = makeOrder();
    let attempts = 0;
    const { calls } = mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([order]),
      [`GET /api/v1/staff/orders/${order.uuid}`]: () => ok(detailOf(order)),
      [`POST /api/v1/staff/orders/${order.uuid}/status`]: () => {
        attempts += 1;
        return attempts === 1
          ? json({ success: false, message: "Buyurtma allaqachon qabul qilingan, rad etib bo'lmaydi" }, 422)
          : ok({ ...order, status: 'rejected' });
      },
    });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: `#${order.short_code} buyurtmani ochish` }));
    const drawer = await screen.findByRole('dialog', { name: `Buyurtma #${order.short_code}` });
    await user.click(within(drawer).getByRole('button', { name: 'Rad etish' }));

    const dialog = await screen.findByRole('alertdialog', { name: 'Buyurtmani rad etish' });
    // No reason yet: asked for, nothing sent
    await user.click(within(dialog).getByRole('button', { name: 'Rad etish' }));
    expect(within(dialog).getByText('Sababni tanlang.')).toBeInTheDocument();
    // Only the reasons the API takes for a new delivery order (no "no_show")
    expect(within(dialog).queryByLabelText(/kelmadi/i)).not.toBeInTheDocument();
    await user.click(within(dialog).getByLabelText('Taom qolmagan'));
    await user.type(within(dialog).getByLabelText('Izoh (ixtiyoriy)'), 'Osh tugadi');
    await user.click(within(dialog).getByRole('button', { name: 'Rad etish' }));

    expect(await within(dialog).findByRole('alert')).toHaveTextContent("Buyurtma allaqachon qabul qilingan, rad etib bo'lmaydi");
    await user.click(within(dialog).getByRole('button', { name: 'Rad etish' }));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    const posts = calls.filter((call) => call.method === 'POST');
    expect(await posts[1]!.json()).toEqual({ status: 'rejected', reason: 'out_of_stock', note: 'Osh tugadi' });
  });

  it('says a 403 in its own words', async () => {
    const user = userEvent.setup();
    const order = makeOrder({ status: 'accepted' });
    mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([order]),
      [`POST /api/v1/staff/orders/${order.uuid}/status`]: () => json({ success: false, message: 'Ruxsat etilmagan', data: [] }, 403),
    });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: 'Tayyorlashni boshlash' }));
    expect(await screen.findByRole('alert')).toHaveTextContent("Bu amal uchun ruxsatingiz yo'q.");
  });

  // Phase 7 (K2): the courier's limit is asked on the board's own road too
  it('says what a courier has to pay in before the order leaves', async () => {
    const user = userEvent.setup();
    const order = makeOrder({ status: 'courier_assigned' });
    const refusal = courierFixture('order.status.409.cash_limit');
    mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([order]),
      [`POST /api/v1/staff/orders/${order.uuid}/status`]: () => json(refusal.response, refusal.status),
    });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: "Yo'lga chiqdi" }));
    expect(await screen.findByRole('alert')).toHaveTextContent(/Kuryer avval [\d\s]+ so'm to'lashi kerak\. Avval buyurtmani kuryerga biriktiring/);
  });

  it('assigns a courier to a ready delivery order', async () => {
    const user = userEvent.setup();
    const order = makeOrder({ status: 'ready' });
    const { calls } = mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([order]),
      'GET /api/v1/couriers': () => ok([{ id: 9, name: 'Bobur', phone: '+998901112233', telegram_username: null, branch_id: 2, courier_type: 'own' }]),
      [`POST /api/v1/orders/${order.uuid}/assign-courier`]: () => ok({ uuid: order.uuid, status: 'courier_assigned' }),
    });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: 'Kuryerni biriktirish' }));
    const dialog = await screen.findByRole('dialog', { name: 'Kuryerni biriktirish' });
    await user.click(await within(dialog).findByLabelText(/Bobur/));
    await user.click(within(dialog).getByRole('button', { name: 'Biriktirish' }));
    await waitFor(() => expect(screen.queryByRole('dialog', { name: 'Kuryerni biriktirish' })).not.toBeInTheDocument());
    const couriers = calls.find((call) => call.url.includes('/couriers'))!;
    expect(new URL(couriers.url).searchParams.get('branch_id')).toBe('2');
    expect(await calls.find((call) => call.url.endsWith('/assign-courier'))!.json()).toEqual({ courier_id: 9 });
  });

  describe('a ready delivery order without a courier', () => {
    const OFF = () => json({ success: false, message: 'Kuryer ilovasi yoqilmagan.', data: { reason: 'courier_app_off' } }, 403);
    const couriers = (...names: string[]) => () => ok(names.map((name, index) => ({ id: index + 5, name, role: name.endsWith('(Kuryer)') ? 'courier' : 'manager', phone: null, telegram_username: null, branch_id: 2, courier_type: 'own' })));
    const ready = (over: Partial<StaffOrder> = {}) => makeOrder({ status: 'ready', can_send_out: true, ...over });
    const cardOf = (order: StaffOrder) => screen.findByRole('article', { name: `#${order.short_code}` });

    it('is as before where the server does not say who may carry it', async () => {
      const order = makeOrder({ status: 'ready' });
      const { calls } = mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': serveOrders([order]) });
      renderBoard();
      const card = await cardOf(order);
      expect(await within(card).findByRole('button', { name: 'Kuryerni biriktirish' })).toHaveClass('bg-brand');
      expect(within(card).queryByRole('button', { name: "Yo'lga chiqdi" })).not.toBeInTheDocument();
      expect(calls.some((call) => new URL(call.url).pathname === '/api/v1/couriers')).toBe(false);
    });

    it("goes out with whoever presses \"Yo'lga chiqdi\"; assigning stays, quieter, while no courier is at work", async () => {
      const user = userEvent.setup();
      const order = ready();
      let gone = false;
      const { calls } = mockFetch({
        ...signIn(OWNER),
        'GET /api/v1/dispatch/issues': OFF, 'GET /api/v1/dispatch/couriers/live': OFF,
        'GET /api/v1/couriers': couriers('Aziz (Biznes egasi / Owner)'),
        'GET /api/v1/staff/orders': (request) => serveOrders([gone ? { ...order, can_send_out: false, status: 'on_the_way', courier: { id: 1, name: 'Aziz', phone: null } } : order])(request),
        [`POST /api/v1/staff/orders/${order.uuid}/status`]: () => {
          gone = true;
          return ok({ ...order, status: 'on_the_way', courier: { id: 1, name: 'Aziz', phone: null } });
        },
      });
      renderBoard();
      const card = await cardOf(order);
      const go = await within(card).findByRole('button', { name: "Yo'lga chiqdi" });
      expect(go).toHaveClass('bg-brand');
      expect(within(card).getByRole('button', { name: 'Kuryerni biriktirish' })).not.toHaveClass('bg-brand');
      await user.click(go);
      expect(await calls.find((call) => call.method === 'POST' && call.url.endsWith('/status'))!.json()).toEqual({ status: 'on_the_way' });
      expect(await within(column("Yo'lda")).findByRole('button', { name: 'Yetkazib berildi' })).toBeInTheDocument();
      expect(within(column("Yo'lda")).getByText('Kuryer: Aziz')).toBeInTheDocument();
    });

    it('gives the main look to assigning while a courier is at work', async () => {
      const order = ready();
      mockFetch({ ...signIn(OWNER), 'GET /api/v1/dispatch/issues': OFF, 'GET /api/v1/dispatch/couriers/live': OFF, 'GET /api/v1/couriers': couriers('Bobur (Kuryer)'), 'GET /api/v1/staff/orders': serveOrders([order]) });
      renderBoard();
      const card = await cardOf(order);
      await waitFor(() => expect(within(card).getByRole('button', { name: 'Kuryerni biriktirish' })).toHaveClass('bg-brand'));
      // After the order's number, which opens it
      expect(within(card).getAllByRole('button').slice(1).map((one) => one.textContent)).toEqual(["Yo'lga chiqdi", 'Kuryerni biriktirish']);
      expect(within(card).getByRole('button', { name: "Yo'lga chiqdi" })).not.toHaveClass('bg-brand');
    });

    it('is the one step of a cashier, who assigns nobody', async () => {
      const order = ready();
      const { calls } = mockFetch({ ...signIn(['orders.view', 'orders.manage']), 'GET /api/v1/staff/orders': serveOrders([order]) });
      renderBoard();
      const card = await cardOf(order);
      expect(await within(card).findByRole('button', { name: "Yo'lga chiqdi" })).toHaveClass('bg-brand');
      expect(within(card).queryByRole('button', { name: 'Kuryerni biriktirish' })).not.toBeInTheDocument();
      expect(calls.some((call) => /[/]couriers/.test(call.url))).toBe(false);
    });

    it.each([
      ['taken by somebody else', () => ok({ ...ready(), status: 'on_the_way', courier: { id: 9, name: 'Dilshod', phone: null } }, { message: 'Buyurtmani Dilshod olib ketdi.' }), 'Buyurtmani Dilshod olib ketdi.'],
      ['given to a courier meanwhile', () => json({ success: false, message: 'Buyurtmaga kuryer biriktirilgan: Bobur. Ekranni yangilang.', data: { reason: 'stale' } }, 409), 'Buyurtmaga kuryer biriktirilgan: Bobur. Ekranni yangilang.'],
    ])("says in the server's words that it was %s, and reads the board again", async (_case, answer, words) => {
      const user = userEvent.setup();
      const order = ready();
      const { calls } = mockFetch({ ...signIn(['orders.view', 'orders.manage']), 'GET /api/v1/staff/orders': serveOrders([order]), [`POST /api/v1/staff/orders/${order.uuid}/status`]: answer });
      renderBoard();
      const go = await within(await cardOf(order)).findByRole('button', { name: "Yo'lga chiqdi" });
      const reads = () => calls.filter((call) => new URL(call.url).pathname === '/api/v1/staff/orders').length;
      const before = reads();
      await user.click(go);
      expect(await screen.findByText(words)).toBeInTheDocument();
      await waitFor(() => expect(reads()).toBeGreaterThan(before));
    });
  });

  it('offers only what the permissions open (a cook starts and finishes cooking)', async () => {
    const fresh = makeOrder();
    const accepted = makeOrder({ status: 'accepted' });
    mockFetch({ ...signIn(['orders.view', 'kitchen.manage']), 'GET /api/v1/staff/orders': serveOrders([fresh, accepted]) });
    renderBoard();
    await screen.findByRole('button', { name: 'Tayyorlashni boshlash' });
    expect(within(column('Yangi')).queryByRole('button', { name: 'Qabul qilish' })).not.toBeInTheDocument();
  });

  it('shows the detail: items with modifiers and weights, note, customer, money and timeline', async () => {
    const user = userEvent.setup();
    const order = makeOrder({ notes: "Eshik oldida qo'ng'iroq qiling", discount: '5000.00', packaging_amount: '3000.00' });
    mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([order]),
      [`GET /api/v1/staff/orders/${order.uuid}`]: () =>
        ok({ ...detailOf(order), status_history: [{ from_status: null, status: 'new', created_at: order.created_at }, { from_status: 'new', status: 'accepted', created_at: order.created_at }] }),
    });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: `#${order.short_code} buyurtmani ochish` }));
    const drawer = await screen.findByRole('dialog', { name: `Buyurtma #${order.short_code}` });
    expect(within(drawer).getByText('Qazi')).toBeInTheDocument();
    expect(within(drawer).getByText('1.5 kg')).toBeInTheDocument();
    expect(within(drawer).getByText("Eshik oldida qo'ng'iroq qiling")).toBeInTheDocument();
    expect(within(drawer).getByRole('link', { name: "Qo'ng'iroq qilish: +998901234567" })).toHaveAttribute('href', 'tel:+998901234567');
    expect(within(drawer).getByText('Hudud: Markaz')).toBeInTheDocument();
    expect(within(drawer).getByText('Chilonzor 9')).toHaveTextContent(/^Chilonzor 9$/);
    expect(within(drawer).getByText("−5 000 so'm")).toBeInTheDocument();
    expect(within(drawer).getByText('Qadoq').parentElement).toHaveTextContent("3 000 so'm");
    // The status timeline comes with the detail
    expect(await within(drawer).findByText('Qabul qilindi')).toBeInTheDocument();

    // aria-modal: Tab stays inside the drawer (past the last control back to the first, and the other way round)
    const controls = Array.from(drawer.querySelectorAll<HTMLElement>('button:not([disabled]), [href]'));
    const first = controls[0]!;
    const last = controls[controls.length - 1]!;
    expect(first).toHaveFocus();
    await user.tab({ shift: true });
    expect(last).toHaveFocus();
    await user.tab();
    expect(first).toHaveFocus();

    await user.keyboard('{Escape}');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it("says whose turn it is to bring an order of a store that chose RIZQIM's couriers", async () => {
    const fleet = (state: string, name: string | null = null, phone: string | null = null) => ({ state, text: '', name, phone });
    const [searching, found, yours] = [
      makeOrder({ status: 'accepted', fleet: fleet('searching') }),
      makeOrder({ status: 'courier_assigned', courier: { id: 9, name: 'Jasur', phone: '+998935550011' }, fleet: fleet('found', 'Jasur', '+998935550011') }),
      makeOrder({ status: 'ready', fleet: fleet('yours') }),
    ];
    mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': serveOrders([searching, found, yours]), [`GET /api/v1/staff/orders/${yours.uuid}`]: () => ok({ ...yours, status_history: [] }) });
    renderBoard();
    const card = async (order: StaffOrder) => within(await screen.findByRole('article', { name: `#${order.short_code}` }));
    expect((await card(searching)).getByText('RIZQIM kuryeri qidirilmoqda')).toBeInTheDocument();
    expect((await card(found)).getByText('RIZQIM kuryeri: Jasur, +998935550011')).toBeInTheDocument();
    expect((await card(found)).queryByText('Kuryer: Jasur')).not.toBeInTheDocument();
    expect((await card(yours)).getByText("Kuryer topilmadi, o'zingiz yetkazing: Chilonzor 9, +998901234567")).toBeInTheDocument();

    await userEvent.click((await card(yours)).getByRole('button', { name: new RegExp(`${yours.short_code}`) }));
    expect(await within(await screen.findByRole('dialog')).findByText("Kuryer topilmadi, o'zingiz yetkazing")).toBeInTheDocument();
  });

  it('says the distance beside the address of a delivery priced by the kilometre', async () => {
    const user = userEvent.setup();
    const order = makeOrder({ delivery: { address: 'Chilonzor 9', latitude: 41.3, longitude: 69.2, zone_name: null, distance_km: 4.6 } });
    mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': serveOrders([order]), [`GET /api/v1/staff/orders/${order.uuid}`]: () => ok({ ...detailOf(order), status_history: [] }) });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: `#${order.short_code} buyurtmani ochish` }));
    const drawer = await screen.findByRole('dialog', { name: `Buyurtma #${order.short_code}` });
    expect(within(drawer).getByText('Chilonzor 9')).toHaveTextContent(/^Chilonzor 9 · 4,6\skm$/);
  });

  // Review L, finding 2: said on the card and in the detail, the hand-over stays offered
  it('says when the till has not taken the money of a cash pickup', async () => {
    const user = userEvent.setup();
    const unpaid = { ...makeOrder({ status: 'ready', type: 'pickup', payment_method: 'cash', payment_status: 'pending' }), till_unpaid: true };
    const other = makeOrder({ status: 'ready', type: 'pickup', payment_method: 'cash', payment_status: 'pending' });
    mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': serveOrders([unpaid, other]), [`GET /api/v1/staff/orders/${unpaid.uuid}`]: () => ok(detailOf(unpaid)) });
    renderBoard();
    const card = await screen.findByRole('article', { name: `#${unpaid.short_code}` });
    expect(within(card).getByRole('note')).toHaveTextContent('Puli kassada olinmagan');
    expect(within(card).getByRole('button', { name: 'Mijozga topshirish' })).toBeEnabled();
    expect(within(screen.getByRole('article', { name: `#${other.short_code}` })).queryByRole('note')).not.toBeInTheDocument();
    await user.click(within(card).getByRole('button', { name: `#${unpaid.short_code} buyurtmani ochish` }));
    expect(await screen.findByTestId('order-till-unpaid')).toHaveTextContent('«Pulni olish»');
  });

  it('offers no hand-over or cancel for a hall (POS) order', async () => {
    const user = userEvent.setup();
    const hall = makeOrder({ status: 'ready', type: 'dine_in', channel: 'pos_hall', customer: null, delivery: null });
    const online = makeOrder({ status: 'ready', type: 'pickup' });
    mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([hall, online]),
      [`GET /api/v1/staff/orders/${hall.uuid}`]: () => ok(detailOf(hall)),
    });
    renderBoard();
    const hallCard = (await screen.findByRole('button', { name: `#${hall.short_code} buyurtmani ochish` })).closest('li')!;
    const onlineCard = screen.getByRole('button', { name: `#${online.short_code} buyurtmani ochish` }).closest('li')!;
    expect(within(onlineCard).getByRole('button', { name: 'Mijozga topshirish' })).toBeInTheDocument();
    expect(within(hallCard).queryByRole('button', { name: 'Mijozga topshirish' })).not.toBeInTheDocument();

    await user.click(within(hallCard).getByRole('button', { name: `#${hall.short_code} buyurtmani ochish` }));
    const drawer = await screen.findByRole('dialog', { name: `Buyurtma #${hall.short_code}` });
    expect(within(drawer).queryByRole('button', { name: /topshirish|Bekor qilish|Rad etish/ })).not.toBeInTheDocument();
  });

  it('sends the search and the filters to the API', async () => {
    const user = userEvent.setup();
    const { calls } = mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': serveOrders([]) });
    renderBoard();
    await screen.findByRole('region', { name: 'Yangi' });
    await user.type(screen.getByLabelText('Buyurtma raqami'), '#a10');
    await user.selectOptions(screen.getByLabelText('Turi'), 'pickup');
    await user.selectOptions(screen.getByLabelText('Qayerdan kelgan'), 'pos_hall');
    await waitFor(() => {
      const last = calls.map((call) => new URL(call.url).searchParams).filter((params) => params.get('scope') === 'active').at(-1)!;
      expect([last.get('q'), last.get('type'), last.get('channel')]).toEqual(['a10', 'pickup', 'pos_hall']);
    });
    expect(await screen.findByText("Bu filtrlar bo'yicha buyurtma topilmadi")).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Filtrlarni tozalash' }));
    expect(screen.getByLabelText('Buyurtma raqami')).toHaveValue('');
  });

  it('says a collected pickup order was handed over, on its card and in its detail, and a delivery was delivered', async () => {
    const user = userEvent.setup();
    const delivery = makeOrder({ status: 'delivered' });
    const pickup = makeOrder({ status: 'delivered', type: 'pickup', delivery: null });
    mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([], [delivery, pickup]),
      [`GET /api/v1/staff/orders/${pickup.uuid}`]: () => ok({ ...detailOf(pickup), status_history: [{ from_status: 'ready', status: 'delivered', created_at: pickup.created_at }] }),
    });
    renderBoard();
    const cardOf = async (order: StaffOrder) => (await screen.findByRole('button', { name: `#${order.short_code} buyurtmani ochish` })).closest('article')!;

    expect(within(await cardOf(pickup)).getByText('Topshirildi')).toBeInTheDocument();
    expect(within(await cardOf(delivery)).getByText('Yetkazildi')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: `#${pickup.short_code} buyurtmani ochish` }));
    const drawer = await screen.findByRole('dialog', { name: `Buyurtma #${pickup.short_code}` });
    // The badge and the history line
    await waitFor(() => expect(within(drawer).getAllByText('Topshirildi')).toHaveLength(2));
    expect(within(drawer).queryByText('Yetkazildi')).not.toBeInTheDocument();
  });

  it('collapses the finished column and remembers it', async () => {
    const user = userEvent.setup();
    mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': serveOrders([], [makeOrder({ status: 'delivered' })]) });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: "Bugun yakunlangan ustunini yig'ish" }));
    expect(screen.getByRole('button', { name: 'Bugun yakunlangan ustunini ochish' })).toHaveAttribute('aria-expanded', 'false');
    expect(window.localStorage.getItem('rz_board_done_collapsed')).toBe('1');
  });

  it('pages today’s finished orders', async () => {
    const user = userEvent.setup();
    const [a, b] = [makeOrder({ status: 'delivered' }), makeOrder({ status: 'canceled' })];
    mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': (request) => {
        const params = new URL(request.url).searchParams;
        if (params.get('scope') === 'active') return page([]);
        return params.get('cursor') ? page([b]) : page([a], 'next');
      },
    });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: "Yana ko'rsatish" }));
    await waitFor(() => expect(within(column('Bugun yakunlangan')).getAllByRole('article')).toHaveLength(2));
  });

  // Owner decision 4: money paid into the store's own account is the store's to give back
  it("says in the order's detail that the store refunds it from its own account", async () => {
    const user = userEvent.setup();
    const order = makeOrder({ status: 'canceled', payment_method: 'click', payment_status: 'paid' });
    mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([], [order]),
      [`GET /api/v1/staff/orders/${order.uuid}`]: () => ok({ ...detailOf(order), refund_by: 'store_own_account' }),
    });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: `#${order.short_code} buyurtmani ochish` }));
    const drawer = await screen.findByRole('dialog', { name: `Buyurtma #${order.short_code}` });

    expect(await within(drawer).findByText("Pulni restoran o'z hisobidan qaytaradi")).toBeInTheDocument();
    expect(within(drawer).getByText(/to'lov tizimi kabinetingizdan qaytaring/)).toBeInTheDocument();
  });

  // Review finding 5: once the money is seen back the store is told it is done, never to refund it again
  it("says the store already refunded it once the refund is done, without the instruction to refund", async () => {
    const user = userEvent.setup();
    const order = makeOrder({ status: 'refunded', payment_method: 'payme', payment_status: 'refunded' });
    mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([], [order]),
      [`GET /api/v1/staff/orders/${order.uuid}`]: () => ok({ ...detailOf(order), refund_by: 'store_own_account', refund_returned: true }),
    });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: `#${order.short_code} buyurtmani ochish` }));
    const drawer = await screen.findByRole('dialog', { name: `Buyurtma #${order.short_code}` });

    expect(await within(drawer).findByText("Pulni restoran o'z hisobidan qaytardi")).toBeInTheDocument();
    expect(within(drawer).queryByText("Pulni restoran o'z hisobidan qaytaradi")).not.toBeInTheDocument();
    expect(within(drawer).queryByText(/kabinetingizdan qaytaring/)).not.toBeInTheDocument();
  });

  // L wave: the cash is in the store's till
  const openCash = async (over: Record<string, unknown>, more: Parameters<typeof mockFetch>[0] = {}) => {
    const user = userEvent.setup();
    const order = makeOrder({ status: 'refunded', payment_method: 'cash', payment_status: 'paid' });
    let detail: Record<string, unknown> = { ...detailOf(order), refund_by: 'store_cash', refund_returned: false, refund_due: '20000.00', can_mark_cash_refunded: false, ...over };
    const mock = mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([], [order]),
      [`GET /api/v1/staff/orders/${order.uuid}`]: () => ok(detail),
      [`POST /api/v1/staff/orders/${order.uuid}/cash-refunded`]: () => {
        detail = { ...detail, refund_returned: true, refund_due: '0.00', can_mark_cash_refunded: false };
        return ok(detail);
      },
      ...more,
    });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: `#${order.short_code} buyurtmani ochish` }));
    return { user, order, calls: mock.calls, drawer: await screen.findByRole('dialog', { name: `Buyurtma #${order.short_code}` }) };
  };

  it('sends a store with a till to the till for the cash of a refunded order', async () => {
    const { drawer } = await openCash({});
    expect(await within(drawer).findByTestId('order-cash-refund')).toHaveTextContent(/20.000/);
    expect(within(drawer).getByText(/Mijozga qaytariladigan pul/)).toBeInTheDocument();
    expect(within(drawer).queryByRole('button', { name: 'Pul qaytarildi' })).not.toBeInTheDocument();
  });

  // Review LR, E1: an online pickup paid at the till and cancelled since; an older server sends no `till_refund_due`
  it.each([
    ['cash', { till_refund_due: '20000.00' }],
    ['by card', { till_refund_due: '20000.00', refund_by: null, refund_returned: null, refund_due: null }],
  ])('says the till gives back the money it took %s, on the bill', async (_, over) => {
    const { drawer } = await openCash(over);
    const note = await within(drawer).findByTestId('order-till-refund');
    expect(note).toHaveTextContent('Bu buyurtmaning puli kassada olingan: uni restoran kassadan qaytaradi.');
    expect(note).toHaveTextContent(/Qaytarish kerak: 20.000.*«Schyotni ochish»/);
    expect(within(drawer).queryByTestId('order-cash-refund')).not.toBeInTheDocument();
  });

  it('says the till gave the money back', async () => {
    const { drawer } = await openCash({ till_refund_due: '0.00', refund_returned: true, refund_due: '0.00' });
    expect(await within(drawer).findByTestId('order-till-refund-done')).toHaveTextContent('Pul mijozga kassadan qaytarildi');
    expect(within(drawer).queryByTestId('order-till-refund')).not.toBeInTheDocument();
  });

  it('lets a store without a till mark the cash as given back, once it is confirmed', async () => {
    const { user, drawer, order, calls } = await openCash({ can_mark_cash_refunded: true });
    await user.click(await within(drawer).findByRole('button', { name: 'Pul qaytarildi' }));
    const question = await screen.findByRole('alertdialog');
    expect(calls.some((call) => call.url.endsWith('/cash-refunded'))).toBe(false);
    await user.click(within(question).getByRole('button', { name: 'Pul qaytarildi' }));
    expect(await within(drawer).findByText('Pul mijozga naqd qaytarildi')).toBeInTheDocument();
    expect(calls.filter((call) => call.method === 'POST' && call.url.endsWith(`/staff/orders/${order.uuid}/cash-refunded`))).toHaveLength(1);
  });

  it('says nothing of it for any other order', async () => {
    const user = userEvent.setup();
    const order = makeOrder({ status: 'delivered' });
    mockFetch({
      ...signIn(OWNER),
      'GET /api/v1/staff/orders': serveOrders([], [order]),
      [`GET /api/v1/staff/orders/${order.uuid}`]: () => ok(detailOf(order)),
    });
    renderBoard();
    await user.click(await screen.findByRole('button', { name: `#${order.short_code} buyurtmani ochish` }));
    const drawer = await screen.findByRole('dialog', { name: `Buyurtma #${order.short_code}` });
    await within(drawer).findByText('Yangi');

    expect(within(drawer).queryByTestId('order-refund-by-store')).not.toBeInTheDocument();
  });

  it('offers a retry when the board cannot load', async () => {
    mockFetch({ ...signIn(OWNER), 'GET /api/v1/staff/orders': () => json({ message: 'boom' }, 500) });
    renderBoard();
    expect(await screen.findByRole('button', { name: 'Qayta urinish' })).toBeInTheDocument();
    await act(async () => {});
  });
});
