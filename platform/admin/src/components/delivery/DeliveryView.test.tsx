import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ZoneMapProps } from '@rizqim/ui/map';
import type { CourierCard, DeliveryToday, FleetZone, PayoutListCard } from '@/lib/api/delivery';
import { DEFAULT_MAP_CONFIG } from '@/lib/map';
import { json, ME_ANSWER, meBody, mockFetch, ok, refusal, renderPage } from '@/test/helpers';
import { DeliveryView, type DeliveryInitial } from './DeliveryView';

// Leaflet's own part is tested with the partner panel (ZoneMapCanvas.test.tsx): here the map is a button that puts a point
vi.mock('./ZoneMap', () => ({
  ZoneMap: (props: ZoneMapProps) => (
    <button type="button" data-testid="map" data-zones={props.zones.map((zone) => zone.shapes[0]?.outer.length).join()} onClick={() => props.dispatch({ type: 'addPoint', point: [41.3 + (props.editor!.shapes[0]!.outer.length % 2) / 100, 69.2 + props.editor!.shapes[0]!.outer.length / 100] })}>
      map
    </button>
  ),
}));

// The address by Next's router: ahead of window.location while a click on a <Link> renders the next page
let clicked: string | null = null;
vi.mock('next/navigation', () => ({ useSearchParams: () => new URLSearchParams(clicked ?? window.location.search) }));
afterEach(() => {
  clicked = null;
});

const ALL = ['delivery.view', 'finance.view', 'couriers.manage', 'payouts.approve', 'export'].map((name) => `admin.${name}`);

const courier = (over: Partial<CourierCard> = {}): CourierCard => ({
  id: 41, name: 'Bekzod Aliyev', phone: '+998901234567', state: 'new', state_label: 'Yangi', zone: null, on_shift: false, finishing: false, account_blocked: false, unpaid: '14450.00', created_at: '2026-10-26T09:00:00+05:00',
  block_reason: null, earnings: { from: '2026-10-26', to: '2026-10-27', total: '28900.00', paid: '14450.00', unpaid: '14450.00', deliveries: 2 }, ...over,
});

const zone = (over: Partial<FleetZone> = {}): FleetZone => ({
  id: 3, name: 'Chilonzor', is_open: false, center_lat: 41.28, center_lng: 69.2, radius_m: 2500, geometry: null, couriers: 1,
  tariffs: [{ version: 1, base_fee: '13500.00', included_km: '2.0', per_km_fee: '2500.00', max_fee: '31500.00', busy_factor: '1.00', busy_hours: [], courier_share: '85.00', created_at: '2026-10-26T09:00:00+05:00' }], ...over,
});

const list = (over: Partial<PayoutListCard> = {}): PayoutListCard => ({
  id: 7, period_from: '2026-10-19', period_to: '2026-10-25', state: 'pending', state_label: 'Tasdiq kutilmoqda', couriers: 1, paid_couriers: 0, amount: '14450.50', paid_amount: '0.00',
  created_by: { id: 1, name: 'Aziza Karimova' }, created_at: '2026-10-26T09:30:00+05:00', approved_by: null, approved_at: null, rejected_by: null, reject_reason: null, can_approve: false,
  payouts: [{ courier: { id: 41, name: 'Bekzod Aliyev' }, amount: '14450.50', deliveries: 1, failed_trips: 0, paid_at: null, paid_by: null, paid_way: null, paid_ref: null }], ...over,
});
const week = { period_from: '2026-10-19', period_to: '2026-10-25', couriers: 1, amount: '14450.50', made: false };

const today: DeliveryToday = {
  couriers: [{ id: 41, name: 'Bekzod Aliyev', zone: 'Chilonzor', since: '2026-10-26T09:00:00+05:00', state: 'carrying', state_label: "Ovqat qo'lida" }],
  deliveries: [{ order: { uuid: '9f1c0000-0000-0000-0000-000000000000', short_code: 'A12' }, restaurant: 'Lazzat', courier: { id: 41, name: 'Bekzod Aliyev' }, state: 'carrying', state_label: "Yo'lda", since: null }],
  counts: { orders: 9, courier: 6, restaurant: 2, searching: 1 },
  reasons: [{ reason: 'no_courier', label: "Bo'sh kuryer topilmadi", count: 2 }],
};

function setup(routes: Parameters<typeof mockFetch>[0] = {}, { permissions = ALL, delivery = 'all' as 'all' | 'payouts' | undefined, initial = { tab: null, list: null } as DeliveryInitial } = {}) {
  const mocks = mockFetch({
    'GET /auth/me': () => json(meBody({ permissions, delivery })),
    'GET /delivery/today': () => ok(today),
    'GET /delivery/couriers': () => ok({ data: [courier()], next_cursor: null, counts: { new: 1, approved: 0, blocked: 0 } }),
    'GET /delivery/couriers/41': () => ok(courier()),
    'GET /delivery/zones': () => ok({ zones: [zone()] }),
    'GET /delivery/payouts': () => ok({ next: week, data: [], next_cursor: null }),
    'GET /delivery/payouts/7': () => ok(list()),
    ...routes,
  });
  renderPage(<DeliveryView initial={initial} tiles={DEFAULT_MAP_CONFIG} />);
  return { ...mocks, user: userEvent.setup() };
}
const tabs = () => screen.getAllByRole('tab').map((tab) => tab.textContent);

describe('DeliveryView: what is open', () => {
  it('opens by the very answer the server gives', async () => {
    mockFetch({ 'GET /auth/me': () => json(ME_ANSWER), 'GET /delivery/today': () => ok(today) });
    renderPage(<DeliveryView initial={{ tab: null, list: null }} tiles={DEFAULT_MAP_CONFIG} />);
    expect(await screen.findByText('Bekzod Aliyev')).toBeInTheDocument();
    // Without the finances: no payouts, which are what others are paid
    expect(tabs()).toEqual(['Bugun', 'Kuryerlar', 'Hudud va tarif']);
  });

  it('starts on Bugun and says who carried the orders of today', async () => {
    setup();
    expect(await screen.findByText('Bekzod Aliyev')).toBeInTheDocument();
    expect(tabs()).toEqual(['Bugun', 'Kuryerlar', "To'lovlar", 'Hudud va tarif']);
    const count = (label: string) => screen.getByText(label, { selector: 'dt' }).nextSibling;
    expect(count('Bugungi yetkazishlar')).toHaveTextContent('9');
    expect(count('RIZQIM kuryeri bilan')).toHaveTextContent('6');
    expect(count("Restoran o'zi yetkazdi")).toHaveTextContent('2');
    expect(screen.getByText("Bo'sh kuryer topilmadi").nextSibling).toHaveTextContent('2');
  });

  it('leaves only the payouts while the couriers are switched off, and nothing to who may not see them', async () => {
    setup({}, { delivery: 'payouts', initial: { tab: 'couriers', list: null } });
    expect(await screen.findByRole('button', { name: "Ro'yxat tuzish" })).toBeInTheDocument();
    expect(tabs()).toEqual(["To'lovlar"]);
  });

  it('refuses a member without the section', async () => {
    const { calls } = setup({}, { permissions: ['admin.orders.view'] });
    expect(await screen.findByRole('heading', { name: 'Yetkazish' })).toBeInTheDocument();
    expect(screen.queryAllByRole('tab')).toHaveLength(0);
    expect(calls.map((call) => call.path)).toEqual(['/auth/me']);
  });
});

describe('DeliveryView: couriers', () => {
  const COURIERS = { initial: { tab: 'couriers', list: null } as DeliveryInitial };

  it('adds a courier by name and phone, opens the card and lets them in', async () => {
    const { user, callsTo } = setup({ 'POST /delivery/couriers': () => ok(courier()), 'POST /delivery/couriers/41/approve': () => ok(courier({ state: 'approved', state_label: 'Ishlayapti' })) }, COURIERS);
    await user.click(await screen.findByRole('button', { name: "Kuryer qo'shish" }));
    const form = screen.getByRole('dialog', { name: "Kuryer qo'shish" });
    await user.type(within(form).getByLabelText('Ism familiya'), 'Bekzod Aliyev');
    await user.type(within(form).getByLabelText('Telefon'), '901234567');
    await user.click(within(form).getByRole('button', { name: "Kuryer qo'shish" }));
    const card = await screen.findByRole('dialog', { name: 'Bekzod Aliyev' });
    expect(callsTo('POST', '/delivery/couriers')[0]!.body).toEqual({ name: 'Bekzod Aliyev', phone: '+998901234567' });
    await user.click(await within(card).findByRole('button', { name: 'Ishga ruxsat berish' }));
    expect(await screen.findByText('Kuryer endi ishlay oladi')).toBeInTheDocument();
  });

  it('shows what was earned, paid and not paid, and asks the server for another period', async () => {
    const { user, callsTo } = setup({}, COURIERS);
    await user.click(await screen.findByRole('button', { name: /Bekzod Aliyev/ }));
    const card = await screen.findByRole('dialog', { name: 'Bekzod Aliyev' });
    const value = (label: string) => within(card).getByText(label, { selector: 'dt' }).nextSibling;
    expect(value('Topgani')).toHaveTextContent(/28 900.so'm/);
    expect(value("To'langan")).toHaveTextContent(/14 450.so'm/);
    expect(value("Jami to'lanmagan pul")).toHaveTextContent(/14 450.so'm/);
    const from = within(card).getByLabelText('Sanadan');
    await user.clear(from);
    await user.type(from, '2026-10-01');
    await waitFor(() => expect(callsTo('GET', '/delivery/couriers/41').at(-1)!.query.get('from')).toBe('2026-10-01'));
  });

  it('asks for a name once the typing stops, from two letters on', async () => {
    const { user, callsTo } = setup({}, COURIERS);
    await screen.findByRole('button', { name: /Bekzod Aliyev/ });
    const asked = () => callsTo('GET', '/delivery/couriers').map((call) => call.query.get('q') ?? '');
    const search = screen.getByRole('searchbox', { name: 'Ism yoki telefon' });
    await user.type(search, 'b');
    await new Promise((resolve) => setTimeout(resolve, 400));
    expect(asked()).toEqual(['']);
    await user.type(search, 'ekz');
    await waitFor(() => expect(asked()).toEqual(['', 'bekz']));
  });

  it('keeps the card when the server refuses a period, and says why beside the dates', async () => {
    const tooLong = "Daromad bir so'rovda ko'pi bilan 90 kun uchun o'qiladi.";
    const { user, callsTo } = setup(
      { 'GET /delivery/couriers/41': (request) => (new URL(request.url).searchParams.get('from')! < '2026-01-01' ? refusal(422, tooLong, {}, { errors: { from: [tooLong] } }) : ok(courier())) },
      COURIERS,
    );
    await user.click(await screen.findByRole('button', { name: /Bekzod Aliyev/ }));
    const card = await screen.findByRole('dialog', { name: 'Bekzod Aliyev' });
    const from = await within(card).findByLabelText('Sanadan');
    fireEvent.change(from, { target: { value: '2025-01-01' } });
    await waitFor(() => expect(within(card).getByLabelText('Sanadan')).toHaveAccessibleDescription(tooLong));
    expect(within(card).getByLabelText('Sanadan')).toHaveValue('2025-01-01');
    expect(within(card).getByText('Topgani', { selector: 'dt' }).nextSibling).toHaveTextContent(/28 900.so'm/);
    fireEvent.change(within(card).getByLabelText('Sanadan'), { target: { value: '2026-10-01' } });
    await waitFor(() => expect(callsTo('GET', '/delivery/couriers/41').at(-1)!.query.get('from')).toBe('2026-10-01'));
    expect(within(card).queryByText(tooLong)).not.toBeInTheDocument();
  });

  it('corrects the name, and sends the phone only when it is another one', async () => {
    const { user, callsTo } = setup({ 'PUT /delivery/couriers/41': () => ok(courier({ name: 'Bekzod Valiyev' })) }, COURIERS);
    await user.click(await screen.findByRole('button', { name: /Bekzod Aliyev/ }));
    const edit = async () => {
      await user.click(await screen.findByRole('button', { name: "Ism va telefonni o'zgartirish" }));
      return screen.findByRole('dialog', { name: "Ism va telefonni o'zgartirish" });
    };
    let form = await edit();
    expect(within(form).getByLabelText('Telefon')).toHaveValue('+998901234567');
    await user.clear(within(form).getByLabelText('Ism familiya'));
    await user.type(within(form).getByLabelText('Ism familiya'), 'Bekzod Valiyev');
    await user.click(within(form).getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Saqlandi')).toBeInTheDocument();
    form = await edit();
    await user.clear(within(form).getByLabelText('Telefon'));
    await user.type(within(form).getByLabelText('Telefon'), '901112233');
    await user.click(within(form).getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(callsTo('PUT', '/delivery/couriers/41').map((call) => call.body)).toEqual([{ name: 'Bekzod Valiyev' }, { name: 'Bekzod Aliyev', phone: '901112233' }]));
  });

  it.each([
    ['a masked phone', '+998 ** *** ** 67'],
    ['the phone of an erased account', null],
  ])('opens the card with %s and does not send it back', async (_, phone) => {
    const masked = courier({ phone });
    const { user, callsTo } = setup({ 'GET /delivery/couriers/41': () => ok(masked), 'PUT /delivery/couriers/41': () => ok(masked) }, COURIERS);
    await user.click(await screen.findByRole('button', { name: /Bekzod Aliyev/ }));
    await user.click(await screen.findByRole('button', { name: "Ism va telefonni o'zgartirish" }));
    const form = await screen.findByRole('dialog', { name: "Ism va telefonni o'zgartirish" });
    expect(within(form).getByLabelText('Telefon')).toHaveValue('');
    await user.type(within(form).getByLabelText('Ism familiya'), 'ev');
    await user.click(within(form).getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(callsTo('PUT', '/delivery/couriers/41')[0]!.body).toEqual({ name: 'Bekzod Aliyevev' }));
  });

  it('says that the account is blocked among the customers, and offers no button that would not help', async () => {
    const { user } = setup({ 'GET /delivery/couriers/41': () => ok(courier({ state: 'blocked', state_label: 'Bloklangan', account_blocked: true })) }, COURIERS);
    await user.click(await screen.findByRole('button', { name: /Bekzod Aliyev/ }));
    const card = await screen.findByRole('dialog', { name: 'Bekzod Aliyev' });
    expect(await within(card).findByText(/Mijozlar bo'limida bloklangan/)).toBeInTheDocument();
    expect(within(card).queryByRole('button', { name: /Bloklash|ruxsat/ })).not.toBeInTheDocument();
  });

  it('leaves the sums out for who does not see the finances', async () => {
    const card = courier({ unpaid: null, earnings: { from: '2026-10-26', to: '2026-10-27', total: null, paid: null, unpaid: null, deliveries: 2 } });
    const { user } = setup({ 'GET /delivery/couriers': () => ok({ data: [card], next_cursor: null, counts: { new: 1, approved: 0, blocked: 0 } }), 'GET /delivery/couriers/41': () => ok(card) }, COURIERS);
    await user.click(await screen.findByRole('button', { name: /Bekzod Aliyev/ }));
    const dialog = await screen.findByRole('dialog', { name: 'Bekzod Aliyev' });
    expect(await within(dialog).findByText('2 ta')).toBeInTheDocument();
    expect(screen.queryByText(/so'm|To'lanmagan|Topgani/)).not.toBeInTheDocument();
  });

  it('blocks with a reason, and says that whoever has food finishes it', async () => {
    const approved = courier({ state: 'approved', state_label: 'Ishlayapti' });
    const { user, callsTo } = setup({ 'GET /delivery/couriers/41': () => ok(approved), 'POST /delivery/couriers/41/block': () => ok({ ...approved, state: 'blocked', state_label: 'Bloklangan', finishing: true }) }, COURIERS);
    await user.click(await screen.findByRole('button', { name: /Bekzod Aliyev/ }));
    await user.click(await screen.findByRole('button', { name: 'Bloklash' }));
    const form = await screen.findByRole('dialog', { name: 'Bloklash: Bekzod Aliyev' });
    expect(form).toHaveAccessibleDescription(/hamma telefonlardan chiqariladi.*Qo'lida ovqat bo'lsa, avval shuni yetkazib beradi/);
    await user.type(within(form).getByLabelText('Sabab'), 'Ikki marta kelmadi');
    await user.click(within(form).getByRole('button', { name: 'Bloklash' }));
    expect(await screen.findByText(/Qo'lidagi ovqatni yetkazib bergach/)).toBeInTheDocument();
    expect(callsTo('POST', '/delivery/couriers/41/block')[0]!.body).toEqual({ reason: 'Ikki marta kelmadi' });
  });

  it('sets the zone, and shows it without a choice to who may only look', async () => {
    const { user, callsTo } = setup({ 'PUT /delivery/couriers/41/zone': () => ok(courier({ zone: { id: 3, name: 'Chilonzor' } })) }, COURIERS);
    await user.click(await screen.findByRole('button', { name: /Bekzod Aliyev/ }));
    const select = await screen.findByLabelText('Ishlaydigan hududi');
    await waitFor(() => expect(select).toBeEnabled());
    await user.selectOptions(select, 'Chilonzor');
    await waitFor(() => expect(callsTo('PUT', '/delivery/couriers/41/zone')[0]!.body).toEqual({ zone_id: 3 }));
  });

  it('has no button for who may only look', async () => {
    const { user } = setup({}, { ...COURIERS, permissions: ['admin.delivery.view'] });
    await user.click(await screen.findByRole('button', { name: /Bekzod Aliyev/ }));
    const card = await screen.findByRole('dialog', { name: 'Bekzod Aliyev' });
    expect(await within(card).findByText('Hudud tanlanmagan')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "Kuryer qo'shish" })).not.toBeInTheDocument();
    expect(within(card).queryByRole('button', { name: /Bloklash|ruxsat/ })).not.toBeInTheDocument();
  });
});

describe('DeliveryView: payouts', () => {
  const PAYOUTS = { initial: { tab: 'payouts', list: null } as DeliveryInitial };
  const LINKED = { initial: { tab: 'payouts', list: 7 } as DeliveryInitial };
  beforeEach(() => window.history.replaceState(null, '', '/delivery?tab=payouts&list=7'));

  it('makes the list of the week, which its maker does not approve', async () => {
    const { user, callsTo } = setup({ 'POST /delivery/payouts': () => ok(list()) }, PAYOUTS);
    expect(await screen.findByText(/1 kuryerga 14 450,50.so'm/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: "Ro'yxat tuzish" }));
    const card = await screen.findByRole('dialog', { name: /19-okt.*25-okt/ });
    expect(await within(card).findByText(/boshqa xodim tasdiqlaydi/)).toBeInTheDocument();
    expect(within(card).queryByRole('button', { name: 'Tasdiqlash' })).not.toBeInTheDocument();
    expect(callsTo('POST', '/delivery/payouts')[0]!.headers.get('Idempotency-Key')).toMatch(/.{8,}/);
  });

  it('opens the list a link names; the second person approves it', async () => {
    const { user } = setup({ 'GET /delivery/payouts/7': () => ok(list({ can_approve: true })), 'POST /delivery/payouts/7/approve': () => ok(list({ state: 'approved', state_label: 'Tasdiqlandi' })) }, LINKED);
    await user.click(await screen.findByRole('button', { name: 'Tasdiqlash' }));
    expect(await screen.findByText(/Ro'yxat tasdiqlandi/)).toBeInTheDocument();
    // Once: back on the tab, it stays closed
    await user.click(screen.getByRole('button', { name: 'Yopish' }));
    await user.click(screen.getByRole('tab', { name: 'Bugun' }));
    await user.click(screen.getByRole('tab', { name: "To'lovlar" }));
    expect(await screen.findByRole('button', { name: "Ro'yxat tuzish" })).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(window.location.search).toBe('?tab=payouts');
  });

  it('opens it on a click on the row of Bugun, when the page renders before the address changes', async () => {
    window.history.replaceState(null, '', '/today');
    clicked = '?tab=payouts&list=7';
    setup({}, LINKED);
    expect(await screen.findByRole('dialog', { name: /19-okt.*25-okt/ })).toBeInTheDocument();
  });

  it('marks a courier as paid once: a repeated press has the same key, other words another', async () => {
    const approved = list({ state: 'approved', state_label: 'Tasdiqlandi' });
    let answer = () => refusal(500, 'Xato');
    const { user, callsTo } = setup({ 'GET /delivery/payouts/7': () => ok(approved), 'POST /delivery/payouts/7/paid': () => answer() }, LINKED);
    await user.click(await screen.findByRole('button', { name: "Bekzod Aliyev: to'landi deb belgilash" }));
    const form = await screen.findByRole('dialog', { name: /Bekzod Aliyev: 14\s450,50\sso'm/ });
    await user.type(within(form).getByLabelText("O'tkazma raqami"), '88123');
    await user.click(within(form).getByRole('button', { name: "To'landi" }));
    await within(form).findByText('Xato');
    await user.click(within(form).getByRole('button', { name: "To'landi" }));
    await waitFor(() => expect(callsTo('POST', '/delivery/payouts/7/paid')).toHaveLength(2));
    await user.type(within(form).getByLabelText("O'tkazma raqami"), '4');
    answer = () => ok(approved);
    await user.click(within(form).getByRole('button', { name: "To'landi" }));
    expect(await screen.findByText("Bekzod Aliyev: to'landi")).toBeInTheDocument();
    const calls = callsTo('POST', '/delivery/payouts/7/paid');
    expect(calls.at(-1)!.body).toEqual({ courier_id: 41, way: 'card', ref: '881234' });
    const keys = calls.map((call) => call.headers.get('Idempotency-Key'));
    expect(keys[0]).toBe(keys[1]);
    expect(keys[2]).not.toBe(keys[0]);
  });
});

describe('DeliveryView: zones and tariffs', () => {
  const ZONES = { initial: { tab: 'zones', list: null } as DeliveryInitial };

  it('renames a circle without making a polygon of it', async () => {
    const { user, callsTo } = setup({ 'PUT /delivery/zones/3': () => ok({ zones: [zone({ name: 'Chilonzor 2' })], overlaps: ['Yunusobod', 'Sergeli'] }) }, ZONES);
    await user.click(await screen.findByRole('button', { name: /Chilonzor/ }));
    const save = screen.getByRole('button', { name: 'Saqlash' });
    expect(save).toBeDisabled();
    await user.type(screen.getByLabelText('Hudud nomi'), ' 2');
    await user.click(save);
    await waitFor(() => expect(callsTo('PUT', '/delivery/zones/3')[0]!.body).toEqual({ name: 'Chilonzor 2', center_lat: 41.28, center_lng: 69.2, radius_m: 2500 }));
    expect(await screen.findByText('Saqlandi. Bu hudud «Yunusobod», «Sergeli» bilan ustma-ust tushadi.')).toBeInTheDocument();
  });

  it('draws a new zone on the map', async () => {
    const { user, callsTo } = setup({ 'POST /delivery/zones': () => ok({ zones: [zone(), zone({ id: 4, name: 'Yunusobod', tariffs: [] })], overlaps: [] }) }, ZONES);
    await user.click(await screen.findByRole('button', { name: "Hudud qo'shish" }));
    await user.type(screen.getByLabelText('Hudud nomi'), 'Yunusobod');
    for (let i = 0; i < 3; i++) await user.click(screen.getByTestId('map'));
    expect(screen.getByRole('button', { name: 'Saqlash' })).toBeDisabled();
    await user.click(screen.getByRole('button', { name: "Chizib bo'ldim" }));
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(callsTo('POST', '/delivery/zones')).toHaveLength(1));
    expect(callsTo('POST', '/delivery/zones')[0]!.body).toMatchObject({ name: 'Yunusobod', geometry: { type: 'Polygon' } });
    // The new zone is chosen: its prices come next, and it has no switch before them
    expect(await screen.findByRole('form', { name: 'Narxlar' })).toBeInTheDocument();
    expect(screen.getByText("Narxi yo'q")).toBeInTheDocument();
  });

  it('counts an example under the prices and saves them with a busy hour', async () => {
    const { user, callsTo } = setup({ 'POST /delivery/zones/3/tariff': () => ok({ zones: [zone()] }) }, ZONES);
    await user.click(await screen.findByRole('button', { name: /Chilonzor/ }));
    expect(screen.getByTestId('tariff-example')).toHaveTextContent(/3,5 km\. Mijoz 17 500.so'm to'laydi, kuryer 14 875.so'm oladi/);
    await user.click(screen.getByRole('button', { name: "Tig'iz soat qo'shish" }));
    await user.click(screen.getByRole('button', { name: 'Narxlarni saqlash' }));
    expect(screen.getByText('Soatlarni yozing')).toBeInTheDocument();
    await user.type(screen.getByLabelText("Tig'iz soat boshi"), '12:00');
    await user.type(screen.getByLabelText("Tig'iz soat oxiri"), '14:00');
    expect(screen.getByTestId('tariff-example')).toHaveTextContent(/Tig'iz soatda: 20 500.so'm, kuryerga 17 425.so'm/);
    await user.click(screen.getByRole('button', { name: 'Narxlarni saqlash' }));
    await waitFor(() =>
      expect(callsTo('POST', '/delivery/zones/3/tariff')[0]!.body).toEqual({ base_fee: 13500, included_km: 2, per_km_fee: 2500, max_fee: 31500, busy_factor: 1.2, busy_hours: [{ from: '12:00', to: '14:00' }], courier_share: 85 }),
    );
  });

  it('opens a zone with its switch', async () => {
    const { user, callsTo } = setup({ 'PUT /delivery/zones/3/open': () => ok({ zones: [zone({ is_open: true })] }) }, ZONES);
    await user.click(await screen.findByRole('switch', { name: 'Chilonzor: ochiq' }));
    await waitFor(() => expect(screen.getByRole('switch', { name: 'Chilonzor: ochiq' })).toBeChecked());
    expect(callsTo('PUT', '/delivery/zones/3/open')[0]!.body).toEqual({ is_open: true });
  });
});
