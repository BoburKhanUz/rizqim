import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { landingPath } from '@/lib/permissions';
import { RealtimeConfigContext } from '@/lib/apiConfig';
import { FakeEcho } from '@/test/fakeEcho';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { FloorScreen } from './FloorScreen';
import { OrderScreen } from './OrderScreen';
import { WaiterShell } from './WaiterShell';

const push = vi.fn();
vi.mock('next/navigation', () => ({ useRouter: () => ({ push, replace: vi.fn(), refresh: vi.fn() }) }));
vi.mock('../AuthProvider', () => ({
  useAuth: () => ({
    state: { status: 'ready', userName: 'Ali', access: { role: 'waiter', branchId: 1, permissions: ['orders.view', 'orders.manage', 'menu.view'] } },
    retry: vi.fn(),
    logout: vi.fn(),
  }),
}));

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
  push.mockReset();
});

const ok = (data: unknown) => json({ success: true, message: 'ok', data });

const bootstrap = {
  menu_version: 'v1',
  branch: { id: 1, name: 'Chilonzor' },
  user: { id: 5, name: 'Ali', role: 'waiter', permissions: ['orders.view', 'orders.manage'] },
  quick_items: [],
};

const variant = (uuid: string, price: string, over: Record<string, unknown> = {}) => ({
  uuid,
  name: null,
  price,
  unit: 'piece',
  quantity_step: null,
  min_quantity: null,
  is_available: true,
  unavailable_reason: null,
  ...over,
});
const dish = (id: number, name: string, v: ReturnType<typeof variant>, over: Record<string, unknown> = {}) => ({
  id,
  name,
  category_id: 1,
  is_available: true,
  unavailable_reason: null,
  weight_mode: null,
  batch_tracked: false,
  variants: [v],
  modifier_groups: [],
  ...over,
});

const sauces = {
  id: 1,
  name: 'Sous',
  min_select: 1,
  max_select: 1,
  is_required: true,
  modifiers: [{ uuid: 'mod-hot', name: 'Achchiq', price_delta: '0.00', max_quantity: 1, is_available: true, is_default: false }],
};

const catalog = {
  menu_version: 'v1',
  categories: [{ id: 1, name: 'Taomlar', parent_id: null }],
  products: [
    dish(1, 'Choy', variant('v-tea', '5000.00')),
    dish(2, 'Shashlik', variant('v-meat', '18000.00'), { modifier_groups: [sauces] }),
    dish(3, 'Osh', variant('v-osh', '30000.00', { is_available: false, unavailable_reason: 'sold_out' }), { is_available: false, unavailable_reason: 'sold_out' }),
    dish(4, 'Qozon kabob', variant('v-kg', '90000.00', { unit: 'kg', quantity_step: '0.100', min_quantity: '0.500' })),
  ],
  availability: { batches: [] },
};

const line = (id: number, name: string, status: string, over: Record<string, unknown> = {}) => ({
  id,
  product_name: name,
  variant_name: null,
  quantity_label: '1 ta',
  total_price: '5000.00',
  modifiers: [],
  note: null,
  fire_mode: 'now',
  kitchen_status: status,
  sent_at: status === 'pending' ? null : '2026-01-01T10:00:00Z',
  void_reason: null,
  ...over,
});

const order = (over: Record<string, unknown> = {}) => ({
  uuid: 'o1',
  short_code: 'A1',
  status: 'new',
  version: 3,
  hall: { id: 1, name: 'Zal' },
  table: { id: 10, name: 'Stol 5', kind: 'table' },
  table_label: null,
  guests_count: 2,
  waiter: { id: 5, name: 'Ali' },
  bill_requested_at: null,
  total_price: '5000.00',
  charges: {
    items_subtotal: '5000.00',
    discount: '0.00',
    service_charge_amount: '0.00',
    place_fee_amount: '0.00',
    room_fee_amount: '0.00',
    min_spend_topup_amount: '0.00',
    packaging_amount: '0.00',
    total: '5000.00',
    service_charge_notice: null,
  },
  items: [line(1, 'Choy', 'sent')],
  ...over,
});

const floor = {
  branch_id: 1,
  untabled_orders: [],
  halls: [
    {
      id: 1,
      name: 'Zal',
      tables: [{ id: 10, name: 'Stol 5', kind: 'table', seats: 4, status: 'free', service_state: null, min_spend: null, reservation: null, orders: [] }],
    },
  ],
};

const base = (current: () => unknown) => ({
  'GET /api/v1/pos/bootstrap': () => ok(bootstrap),
  'GET /api/v1/pos/catalog': () => ok(catalog),
  'GET /api/v1/pos/floor': () => ok(floor),
  'GET /api/v1/pos/orders/o1': () => ok(current()),
});

const renderOrder = () =>
  renderPage(
    <WaiterShell>
      <OrderScreen uuid="o1" />
    </WaiterShell>,
  );

const posts = (calls: Request[]) => calls.filter((call) => call.method === 'POST' && new URL(call.url).pathname.startsWith('/api/v1/'));

// Nothing that takes money, closes, moves or cancels may be on any waiter screen
const forbidden = /to'la|chek|yopish$|chegirma ber|promo|ko'chirish|birlashtirish|bekor qilish buyurtma|qaytar/i;
const assertNoMoneyButtons = () => {
  for (const button of screen.queryAllByRole('button')) expect(button.textContent ?? '').not.toMatch(forbidden);
};

describe('landing', () => {
  it('sends a waiter of a branch to /waiter and nobody else', () => {
    const permissions = ['orders.view'];
    expect(landingPath({ role: 'waiter', branchId: 1, permissions })).toBe('/waiter');
    expect(landingPath({ role: 'waiter', branchId: null, permissions })).not.toBe('/waiter');
    expect(landingPath({ role: 'owner', branchId: null, permissions })).toBe('/dashboard');
  });
});

describe('floor', () => {
  it('opens an order at a free table with the chosen guests', async () => {
    const user = userEvent.setup();
    const { calls } = mockFetch({ ...base(order), 'POST /api/v1/pos/orders': () => json({ success: true, data: order() }, 201) });
    renderPage(
      <WaiterShell>
        <FloorScreen />
      </WaiterShell>,
    );
    await user.click(await screen.findByRole('tab', { name: "Bo'sh (1)" }));
    await user.click(screen.getByRole('button', { name: 'Ochish: Stol 5' }));
    const dialog = screen.getByRole('dialog');
    await user.click(within(dialog).getByRole('button', { name: "Ko'paytirish: Mehmonlar soni" }));
    await user.click(within(dialog).getByRole('button', { name: 'Ochish' }));
    await waitFor(() => expect(push).toHaveBeenCalledWith('/waiter/order/o1'));
    const post = posts(calls)[0] as Request;
    expect(await post.json()).toMatchObject({ channel: 'pos_hall', table_id: 10, guests_count: 3 });
    expect(post.headers.get('Idempotency-Key')).toBeTruthy();
    assertNoMoneyButtons();
  });
});

// The kitchen's paper carries the day's number, not the code
describe('an order without a table', () => {
  const untabled = { uuid: 'o1', short_code: 'A1', status: 'new', open_minutes: 1, guests_count: 2, waiter: { id: 5, name: 'Ali' }, total_price: '5000.00', ready_count: 0, unsent_count: 0 };

  it('is named by its number on the floor and in its header; by the code without one', async () => {
    mockFetch({ ...base(() => order()), 'GET /api/v1/pos/floor': () => ok({ ...floor, untabled_orders: [{ ...untabled, queue_number: 21 }, { ...untabled, uuid: 'o2', short_code: 'A2', queue_number: null }] }) });
    renderPage(
      <WaiterShell>
        <FloorScreen />
      </WaiterShell>,
    );
    await userEvent.click(await screen.findByRole('tab', { name: /Hammasi/ }));
    expect(screen.getByRole('link', { name: /^Raqam 21 · A1/ })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /^A2/ })).toBeInTheDocument();
  });

  it('has the number in the title of its page', async () => {
    mockFetch(base(() => order({ table: null, queue: { number: 21 } })));
    renderOrder();
    expect(await screen.findByRole('heading', { name: 'Raqam 21 · A1' })).toBeInTheDocument();
  });
});

describe('order', () => {
  it('sends a held line by name and the rest without ids', async () => {
    const user = userEvent.setup();
    const data = order({ items: [line(1, 'Choy', 'pending'), line(2, 'Osh', 'pending', { fire_mode: 'hold' })] });
    const { calls } = mockFetch({ ...base(() => data), 'POST /api/v1/pos/orders/o1/send': () => ok(data) });
    renderOrder();
    await user.click(await screen.findByRole('button', { name: 'Yuborish: Osh' }));
    await waitFor(() => expect(posts(calls)).toHaveLength(1));
    expect(await (posts(calls)[0] as Request).json()).toEqual({ version: 3, item_ids: [2] });
    await user.click(screen.getByRole('button', { name: 'Yuborish (1)' }));
    await waitFor(() => expect(posts(calls)).toHaveLength(2));
    expect(await (posts(calls)[1] as Request).json()).toEqual({ version: 3 });
    assertNoMoneyButtons();
  });

  it('sells on from an open pot whose guess is sold, without "0 left"', async () => {
    const pot = (left: string) => ({ id: 1, product_id: 4, product_variant_id: null, quantity_produced: '10.000', quantity_left: left });
    let left = '2.500';
    mockFetch({ ...base(() => order()), 'GET /api/v1/pos/catalog': () => ok({ ...catalog, availability: { batches: [pot(left)] } }) });
    const { unmount } = renderOrder();
    await userEvent.click(await screen.findByRole('button', { name: "Taom qo'shish" }));
    expect(await screen.findByRole('button', { name: /Qozon kabob/ })).toHaveTextContent(/2[.,]5/);
    unmount();
    left = '0.000';
    renderOrder();
    await userEvent.click(await screen.findByRole('button', { name: "Taom qo'shish" }));
    const dish = await screen.findByRole('button', { name: /Qozon kabob/ });
    expect(dish).toBeEnabled();
    expect(dish).not.toHaveTextContent(/qoldi|Tugadi/i);
  });

  it("shows another waiter's order read only", async () => {
    mockFetch(base(() => order({ waiter: { id: 9, name: 'Botir' }, items: [line(1, 'Choy', 'ready')] })));
    renderOrder();
    expect(await screen.findByText(/Botir ofitsiantniki/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Berildi|Taom qo'shish|Schyot so'rash/ })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: '2 kishi' })).toBeDisabled();
  });

  it('keeps the cart locked after a lost answer and repeats the very same request', async () => {
    const user = userEvent.setup();
    let lost = true;
    const { calls } = mockFetch({
      ...base(order),
      'POST /api/v1/pos/orders/o1/rounds': () => {
        if (lost) throw new TypeError('network');
        return ok(order({ version: 4 }));
      },
    });
    renderOrder();
    await user.click(await screen.findByRole('button', { name: "Taom qo'shish" }));
    expect(await screen.findByRole('button', { name: /Osh/ })).toBeDisabled();
    await user.click(screen.getByRole('button', { name: /Choy/ }));
    await user.click(screen.getByRole('button', { name: /Choy/ }));

    // A required modifier group blocks "Qo'shish" until it is chosen
    await user.click(screen.getByRole('button', { name: /Shashlik/ }));
    const dialog = screen.getByRole('dialog');
    expect(within(dialog).getByText('Majburiy: bittasini tanlang')).toBeInTheDocument();
    expect(within(dialog).getByRole('button', { name: "Qo'shish" })).toBeDisabled();
    await user.click(within(dialog).getByRole('checkbox', { name: 'Achchiq' }));
    await user.click(within(dialog).getByRole('button', { name: "Qo'shish" }));

    // A weighed dish: the step and the minimum of its variant
    await user.click(screen.getByRole('button', { name: /Qozon kabob/ }));
    const weight = screen.getByRole('textbox', { name: 'Miqdor (kg)' });
    await user.clear(weight);
    await user.type(weight, '0.4');
    expect(screen.getByRole('button', { name: "Qo'shish" })).toBeDisabled();
    await user.clear(weight);
    await user.type(weight, '0,7');
    await user.click(screen.getByRole('button', { name: "Qo'shish" }));

    await user.click(screen.getByRole('button', { name: 'Savat, 3 qator' }));
    await user.click(screen.getByRole('button', { name: 'Yuborish' }));
    const retry = await within(screen.getByRole('dialog')).findByRole('button', { name: 'Qayta urinish' });
    expect(screen.getByRole('button', { name: 'Yuborish' })).toBeDisabled();
    expect(screen.getByRole('button', { name: "Ko'paytirish: Choy" })).toBeDisabled();

    lost = false;
    await user.click(retry);
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    const [first, second] = posts(calls) as [Request, Request];
    expect(second.headers.get('Idempotency-Key')).toBe(first.headers.get('Idempotency-Key'));
    const body = await first.json();
    expect(await second.json()).toEqual(body);
    expect(body).toEqual({
      version: 3,
      fire_mode: 'now',
      send: true,
      items: [
        { variant_id: 'v-tea', quantity: 2 },
        { variant_id: 'v-meat', quantity: 1, modifiers: ['mod-hot'] },
        { variant_id: 'v-kg', quantity: 0.7 },
      ],
    });
  });

  it('repeats only the lost line of "Hammasini berdim" and then serves the rest', async () => {
    const user = userEvent.setup();
    let version = 3;
    let fail = true;
    const items = [line(1, 'Choy', 'ready'), line(2, 'Non', 'ready')];
    const serve = (id: number) => () => {
      if (id === 2 && fail) {
        fail = false;
        throw new TypeError('network');
      }
      items[id - 1] = line(id, items[id - 1]!.product_name, 'served');
      version += 1;
      return ok(order({ version, items: [...items] }));
    };
    const { calls } = mockFetch({
      ...base(() => order({ version, items: [...items] })),
      'POST /api/v1/pos/orders/o1/items/1/served': serve(1),
      'POST /api/v1/pos/orders/o1/items/2/served': serve(2),
    });
    renderOrder();
    await user.click(await screen.findByRole('button', { name: 'Hammasini berdim (2)' }));
    await user.click(await screen.findByRole('button', { name: 'Qayta urinish' }));
    await waitFor(() => expect(screen.queryByRole('alert')).not.toBeInTheDocument());
    const sent = posts(calls);
    expect(sent.map((call) => new URL(call.url).pathname.split('/').at(-2))).toEqual(['1', '2', '2']);
    expect(sent[2]!.headers.get('Idempotency-Key')).toBe(sent[1]!.headers.get('Idempotency-Key'));
  });

  it('asks before leaving with an unanswered change, and the order is not left locked', async () => {
    const user = userEvent.setup();
    mockFetch({
      ...base(order),
      'POST /api/v1/pos/orders/o1/request-bill': () => {
        throw new TypeError('network');
      },
    });
    const first = renderOrder();
    await user.click(await screen.findByRole('button', { name: "Schyot so'rash" }));
    await user.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: "So'rash" }));
    await screen.findByRole('button', { name: 'Qayta urinish' });
    expect(screen.getByRole('button', { name: "Taom qo'shish" })).toBeDisabled();
    await user.click(screen.getByRole('button', { name: 'Orqaga' }));
    await user.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Chiqish' }));
    expect(push).toHaveBeenCalledWith('/waiter');
    first.unmount();
    renderOrder();
    expect(await screen.findByRole('button', { name: "Taom qo'shish" })).toBeEnabled();
  });

  it('says it is offline and lets nothing be changed', async () => {
    mockFetch(base(order));
    renderOrder();
    await screen.findByRole('button', { name: "Taom qo'shish" });
    vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
    act(() => void window.dispatchEvent(new Event('offline')));
    expect(screen.getByText("Aloqa yo'q: faqat ko'rish mumkin.")).toBeInTheDocument();
    expect(screen.getByRole('button', { name: "Taom qo'shish" })).toBeDisabled();
    expect(screen.getByRole('button', { name: "Schyot so'rash" })).toBeDisabled();
    // React Query remembers the last event: back online for the next test
    vi.restoreAllMocks();
    act(() => void window.dispatchEvent(new Event('online')));
  });

  it('re-reads the order when the branch channel says it changed', async () => {
    let version = 3;
    const { calls } = mockFetch(base(() => order({ version, items: version === 3 ? [line(1, 'Choy', 'sent')] : [line(1, 'Choy', 'ready')] })));
    const echo = new FakeEcho();
    const connect = () => Promise.resolve(echo);
    renderPage(
      <RealtimeConfigContext.Provider value={{ key: 'k', host: 'h', port: 1, forceTLS: false, authEndpoint: 'http://api.test/api/broadcasting/auth' }}>
        <WaiterShell connect={connect}>
          <OrderScreen uuid="o1" />
        </WaiterShell>
      </RealtimeConfigContext.Provider>,
    );
    await screen.findByText('Oshxonada');
    await waitFor(() => expect(echo.channels.map((channel) => channel.name)).toEqual(['pos-branch.1']));
    version = 4;
    const before = calls.length;
    act(() => echo.channel('pos-branch.1').emit('kitchen.item_status_changed', { item_id: 1 }));
    expect(await screen.findByText('Tayyor', {}, { timeout: 4000 })).toBeInTheDocument();
    expect(calls.length).toBeGreaterThan(before);
  });
});
