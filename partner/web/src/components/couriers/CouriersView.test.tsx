import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { CourierIssue, Delivery, DispatchSettings, LiveCourier } from '@rizqim/staff';
import { describe, expect, it, vi } from 'vitest';
import { courierFixture } from '@/test/courierFixtures';
import { API, json, mockFetch, renderPage } from '@/test/helpers';
import { AuthProvider } from '../AuthProvider';
import { CouriersView } from './CouriersView';

const D = '/api/v1/dispatch';
const ALL = ['orders.view', 'orders.assign_courier', 'orders.cancel', 'staff.manage'];
const ok = (data: unknown) => json({ success: true, message: 'OK', data });
const answer = (name: string) => () => {
  const fixture = courierFixture(name);
  return json(fixture.response, fixture.status);
};
const OFF = () => json({ success: false, message: "Kuryer ilovasi o'chirilgan", data: { reason: 'courier_app_off' } }, 403);

const [AWAY, RELEASED] = courierFixture('dispatch.deliveries').response.data.deliveries as Delivery[] as [Delivery, Delivery];
const CASH_FAILED: Delivery = { ...AWAY, state: 'failed', fail: { reason: 'absent', note: 'Eshikni ochmadi', failed_at: AWAY.times.assigned_at!, can_return_at: AWAY.times.assigned_at! } };
const KESHBEK_FAILED: Delivery = { ...CASH_FAILED, payment: { ...AWAY.payment, method: 'keshbek', paid: true, cash_to_collect: '0.00' } };
const CASH_PAID_FAILED: Delivery = { ...CASH_FAILED, payment: { ...AWAY.payment, paid: true, cash_to_collect: '0.00' } };
const PAID_FAILED: Delivery = { ...CASH_FAILED, payment: { ...AWAY.payment, method: 'payme', paid: true, cash_to_collect: '0.00' } };

function serve({ permissions = ALL, deliveries = [AWAY, RELEASED], held = [] as Delivery[], extra = {} as Record<string, (request: Request) => Response | Promise<Response>> } = {}) {
  const state = { deliveries, held };
  return {
    state,
    ...mockFetch({
      'GET /api/v1/me/permissions': () => ok({ role: 'manager', store_id: 1, branch_id: 2, branch_scoped: true, permissions, device_uuid: null }),
      [`GET ${D}/couriers/live`]: answer('dispatch.couriers_live'),
      [`GET ${D}/deliveries`]: (request) => {
        const query = new URL(request.url).searchParams;
        if (query.get('held')) return ok({ deliveries: state.held, next_cursor: null });
        return ok({ deliveries: state.deliveries.filter((one) => !query.get('state') || one.state === query.get('state')), next_cursor: null });
      },
      [`GET ${D}/issues`]: answer('dispatch.issues'),
      [`GET ${D}/settings`]: answer('dispatch.settings'),
      ...extra,
    }),
  };
}
const cardOf = (code: string) => screen.findByTestId(`delivery-${code}`);
const writes = (calls: Request[]) => calls.filter((call) => call.method !== 'GET' && call.url.includes('/dispatch/'));

// Leaflet needs a real browser (e2e/couriers.spec.ts)
vi.mock('./CouriersMap', () => ({ CouriersMap: ({ couriers }: { couriers: { name: string }[] }) => <div data-testid="couriers-map">{couriers.map((one) => one.name).join(', ')}</div> }));
vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }), usePathname: () => '/couriers' }));

describe('who may see "Kuryerlar"', () => {
  it('says so when the store does not use the courier app', async () => {
    const { calls } = serve({ extra: { [`GET ${D}/settings`]: OFF } });
    renderPage(<CouriersView />);
    expect(await screen.findByText('Kuryer ilovasi yoqilmagan')).toBeInTheDocument();
    expect(calls.filter((call) => call.url.includes('/dispatch/'))).toHaveLength(1);
  });

  it('gives each person the parts and the buttons of their permissions only', async () => {
    serve({ permissions: ['orders.assign_courier'], deliveries: [CASH_FAILED] });
    const { unmount } = renderPage(<CouriersView />);
    const card = await cardOf(AWAY.order_code);
    expect(within(card).getByRole('button', { name: 'Qayta olib borish' })).toBeInTheDocument();
    expect(within(card).queryByRole('button', { name: 'Buyurtmani bekor qilish' })).not.toBeInTheDocument();
    expect(screen.queryByRole('tab')).not.toBeInTheDocument();
    unmount();

    serve({ permissions: ['orders.cancel'] });
    renderPage(<CouriersView />);
    expect(await screen.findAllByText('Kuryerning xabari juda kech keldi')).toHaveLength(2);
    expect(screen.queryByText('Smenadagi kuryerlar')).not.toBeInTheDocument();
  });

  it('tells a person without any of them that the page is not theirs', async () => {
    const { calls } = serve({ permissions: ['orders.view'] });
    renderPage(<CouriersView />);
    expect(await screen.findByText("Bu amal uchun ruxsatingiz yo'q.")).toBeInTheDocument();
    expect(calls.some((call) => call.url.includes('/dispatch/'))).toBe(false);
  });

  it('offers another try when the server cannot be read', async () => {
    let up = false;
    serve({ extra: { [`GET ${D}/settings`]: () => (up ? answer('dispatch.settings')() : json({ message: 'x' }, 503)) } });
    renderPage(<CouriersView />);
    const retry = await screen.findByRole('button', { name: 'Qayta urinish' });
    up = true;
    await userEvent.click(retry);
    expect(await cardOf(AWAY.order_code)).toBeInTheDocument();
  });
});

describe('couriers on shift', () => {
  it('shows who is on shift with how many orders, and names the orders that keep a shift open', async () => {
    const { calls } = serve({ extra: { [`POST ${D}/couriers/41/shift/end`]: answer('dispatch.shift_end.409.active_deliveries') } });
    renderPage(<CouriersView />);
    const list = await screen.findByRole('list', { name: 'Smenadagi kuryerlar' });
    expect(within(list).getAllByRole('listitem')).toHaveLength(1);
    expect(within(list).getByText("Qo'lida 2 ta buyurtma")).toBeInTheDocument();
    expect(screen.getByText('Smenada emas: Jasur Tursunov')).toBeInTheDocument();

    await userEvent.click(within(list).getByRole('button', { name: 'Sardor Aliyev: smenani tugatish' }));
    const dialog = await screen.findByRole('alertdialog', { name: 'Sardor Aliyev: smena tugatilsinmi?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Smenani tugatish' }));
    expect(await within(dialog).findByRole('alert')).toHaveTextContent('Avval uni boshqa kuryerga bering');
    expect(within(dialog).getByText('Buyurtmalar: K7M2QX')).toBeInTheDocument();
    expect(writes(calls)[0]!.headers.get('Idempotency-Key')).toBeTruthy();
  });

  it('says who can be reached, when they were last heard, and whose location is a fake', async () => {
    serve({ extra: { [`GET ${D}/couriers/live`]: answer('dispatch.couriers_live.tracking') } });
    renderPage(<CouriersView />);
    const list = await screen.findByRole('list', { name: 'Smenadagi kuryerlar' });
    const card = (name: string) => within(list).getAllByRole('listitem').find((item) => item.textContent?.includes(name))!;
    expect(card('Sardor')).toHaveTextContent('AloqadaOxirgi aloqa: hozirgina');
    expect(card('Dilshod')).toHaveTextContent("Aloqa yo'qOxirgi aloqa: 10 daqiqa oldin");
    expect(card('Aziz')).toHaveTextContent('Soxta joylashuv yoqilgan');
    expect(card('Sardor')).not.toHaveTextContent('Soxta');
    // On the map only those whose place is known now
    expect(screen.getByRole('region', { name: 'Kuryerlar xaritada' })).toHaveTextContent('Sardor Aliyev');
    expect(screen.getByTestId('couriers-map').textContent).toBe('Sardor Aliyev');
  });

  it('says nothing of contact in a store that does not follow its couriers', async () => {
    serve();
    renderPage(<CouriersView />);
    expect(await screen.findByRole('list', { name: 'Smenadagi kuryerlar' })).not.toHaveTextContent(/[Aa]loqa|Soxta/);
    expect(screen.queryByTestId('couriers-map')).not.toBeInTheDocument();
  });

  it('says of a shift past its most hours that it is not a plain one', async () => {
    const [one] = courierFixture('dispatch.couriers_live').response.data as unknown as LiveCourier[];
    serve({ extra: { [`GET ${D}/couriers/live`]: () => ok([{ ...one, over_hours: 16 }]) } });
    renderPage(<CouriersView />);
    expect(await screen.findByText("Smenasi 16 soatdan oshgan: unga yangi taklif bormaydi, smena qo'lidagi buyurtmalar tugagach yopiladi")).toBeInTheDocument();
  });

  it('warns about a courier who signed out with orders in hand', async () => {
    const [one] = courierFixture('dispatch.couriers_live').response.data as unknown as LiveCourier[];
    serve({ extra: { [`GET ${D}/couriers/live`]: () => ok([{ ...one, needs_reassign: true }]) } });
    renderPage(<CouriersView />);
    expect(await screen.findByText('Ilovadan chiqib ketgan: buyurtmalarini boshqa kuryerga bering')).toBeInTheDocument();
  });
});

describe('deliveries', () => {
  it('lists the food nobody gave back before everything else', async () => {
    const canceled: Delivery = { ...AWAY, uuid: 'held-1', order_code: 'HELD01', state: 'canceled', flags: { ...AWAY.flags, return_pending: true } };
    serve({ held: [canceled] });
    renderPage(<CouriersView />);
    await cardOf('HELD01');
    const codes = screen.getAllByTestId(/^delivery-/).map((card) => card.getAttribute('data-testid'));
    expect(codes[0]).toBe('delivery-HELD01');
    expect(codes).toHaveLength(3);
    const held = screen.getByRole('list', { name: 'Ovqat kuryerda qolgan' });
    expect(within(held).getByRole('button', { name: 'Ovqat qaytdi' })).toBeInTheDocument();
  });

  it('asks the server for one state', async () => {
    const { calls } = serve();
    renderPage(<CouriersView />);
    await cardOf(AWAY.order_code);
    await userEvent.selectOptions(screen.getByLabelText('Holati'), 'released');
    await waitFor(() => expect(screen.queryByTestId(`delivery-${AWAY.order_code}`)).not.toBeInTheDocument());
    expect(await cardOf(RELEASED.order_code)).toBeInTheDocument();
    expect(calls.some((call) => new URL(call.url).searchParams.get('state') === 'released')).toBe(true);
  });

  it('gives an order to another courier with the version it showed and one key', async () => {
    const { calls } = serve({ extra: { [`POST ${D}/deliveries/${AWAY.uuid}/reassign`]: answer('dispatch.reassign') } });
    renderPage(<CouriersView />);
    await userEvent.click(within(await cardOf(AWAY.order_code)).getByRole('button', { name: 'Boshqa kuryerga berish' }));
    const dialog = await screen.findByRole('alertdialog', { name: 'K7M2QX: qaysi kuryerga beramiz?' });
    expect(dialog).toHaveTextContent('Ovqat hozir kuryerda (Sardor Aliyev)');
    // The courier who has it is not among the choices
    expect(await within(dialog).findAllByRole('radio')).toHaveLength(1);
    await userEvent.click(within(dialog).getByRole('button', { name: 'Boshqa kuryerga berish' }));
    expect(within(dialog).getByRole('alert')).toHaveTextContent('Kuryerni tanlang.');
    expect(writes(calls)).toHaveLength(0);

    await userEvent.click(within(dialog).getByRole('radio', { name: /Jasur Tursunov/ }));
    await userEvent.click(within(dialog).getByRole('button', { name: 'Boshqa kuryerga berish' }));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    const [sent] = writes(calls);
    expect(await sent!.json()).toEqual({ courier_id: 42, version: AWAY.version });
    expect(sent!.headers.get('Idempotency-Key')).toBeTruthy();
    expect(screen.getByRole('status')).toHaveTextContent('K7M2QX: bajarildi.');
  });

  it("does not offer the delivery's own courier to close it without the code", async () => {
    const mine: Delivery = { ...AWAY, uuid: 'mine', order_code: 'MENIKI', confirmation: 'code', courier: { id: 8, name: 'Dilshod Menejer' } };
    serve({ deliveries: [{ ...AWAY, confirmation: 'code' }, mine], extra: { 'POST /api/session/refresh': () => json({ access_token: 'access', expires_at: new Date(Date.now() + 900_000).toISOString(), user: { id: 8, name: 'Dilshod Menejer', role: 'manager' } }) } });
    renderPage(
      <AuthProvider apiBaseUrl={API}>
        <CouriersView />
      </AuthProvider>,
    );
    expect(within(await cardOf(AWAY.order_code)).getByRole('button', { name: 'Kodsiz tasdiqlash' })).toBeInTheDocument();
    const card = await cardOf('MENIKI');
    await waitFor(() => expect(within(card).queryByRole('button', { name: 'Kodsiz tasdiqlash' })).not.toBeInTheDocument());
    expect(within(card).getByRole('button', { name: 'Boshqa kuryerga berish' })).toBeInTheDocument();
  });

  it.each([
    { food: 'back', food_lost_at: null, card: "Ovqat restoranda", said: "o'shaning o'zi yana jo'natiladi", unsaid: 'qayta tayyorlanadi' },
    { food: 'lost', food_lost_at: CASH_FAILED.fail!.failed_at, card: "Ovqat yo'qolgan", said: 'qayta tayyorlanadi', unsaid: "o'shaning o'zi" },
  ])('sends the order again with the same courier once the food is off their hands: $food', async ({ food_lost_at, card, said, unsaid }) => {
    const lost: Delivery = { ...CASH_FAILED, times: { ...CASH_FAILED.times, returned_at: CASH_FAILED.fail!.failed_at }, food_lost_at };
    const { calls } = serve({ deliveries: [lost], extra: { [`POST ${D}/deliveries/${lost.uuid}/reassign`]: () => ok({ uuid: lost.uuid, state: 'picked_up', version: lost.version + 1 }) } });
    renderPage(<CouriersView />);
    expect(within(await cardOf(lost.order_code)).getByText(card)).toBeInTheDocument();
    await userEvent.click(within(await cardOf(lost.order_code)).getByRole('button', { name: "Yana jo'natish" }));
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog).toHaveTextContent(said);
    expect(dialog).not.toHaveTextContent(unsaid);
    await userEvent.click(await within(dialog).findByRole('radio', { name: new RegExp(lost.courier!.name!) }));
    await userEvent.click(within(dialog).getByRole('button', { name: "Yana jo'natish" }));
    await waitFor(() => expect(writes(calls)).toHaveLength(1));
    expect(await writes(calls)[0]!.json()).toEqual({ courier_id: lost.courier!.id, version: lost.version });
  });

  it('asks about the food of a delivered order that another courier still has', async () => {
    const left: Delivery = { ...AWAY, state: 'delivered', handover: { role: 'from', name: 'Jasur', phone: null } };
    serve({ deliveries: [RELEASED], held: [left] });
    renderPage(<CouriersView />);
    const card = await cardOf(left.order_code);
    expect(within(card).getByText('Ovqatni hozir ushlab turgan: Jasur')).toBeInTheDocument();
    expect(within(card).getByRole('button', { name: 'Ovqat qaytdi' })).toBeInTheDocument();
  });

  it('says that more food is out than the page can show', async () => {
    let page = 0;
    serve({
      extra: {
        [`GET ${D}/deliveries`]: (request) =>
          new URL(request.url).searchParams.get('held')
            ? ok({ deliveries: [{ ...AWAY, uuid: `held-${++page}`, order_code: `HELD${page}`, state: 'canceled', flags: { ...AWAY.flags, return_pending: true } }], next_cursor: 'more' })
            : ok({ deliveries: [], next_cursor: null }),
      },
    });
    renderPage(<CouriersView />);
    await cardOf('HELD1');
    expect(screen.getByText(/hammasi bu yerga sig'madi/)).toBeInTheDocument();
  });

  it('wants a reason before it closes an order without the code', async () => {
    const { calls } = serve({ extra: { [`POST ${D}/deliveries/${AWAY.uuid}/override-confirm`]: answer('dispatch.override_confirm') } });
    renderPage(<CouriersView />);
    await userEvent.click(within(await cardOf(AWAY.order_code)).getByRole('button', { name: 'Kodsiz tasdiqlash' }));
    const dialog = await screen.findByRole('alertdialog');
    await userEvent.type(within(dialog).getByLabelText('Sababi'), 'ha');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Kodsiz tasdiqlash' }));
    expect(within(dialog).getByText('Sababini yozing (kamida 3 ta harf).')).toBeInTheDocument();
    expect(writes(calls)).toHaveLength(0);
    await userEvent.type(within(dialog).getByLabelText('Sababi'), ', oldi');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Kodsiz tasdiqlash' }));
    await waitFor(() => expect(writes(calls)).toHaveLength(1));
    expect(await writes(calls)[0]!.json()).toEqual({ reason: 'ha, oldi', version: AWAY.version });
  });

  it.each([
    ['cash that was never taken', CASH_FAILED, "85 000 so'm naqd olinmagan"],
    ['a paid order', PAID_FAILED, "Mijoz 85 000 so'm to'lagan, bu pul unga qaytariladi"],
    ['cash paid at the store', CASH_PAID_FAILED, "bu pulni unga o'zingiz qaytarib berasiz"],
    ['keshbek', KESHBEK_FAILED, 'keshbek hisobiga qaytadi'],
  ])("says what happens to the customer's money before a failed delivery is cancelled: %s", async (_, delivery, money) => {
    const { calls } = serve({ deliveries: [delivery], extra: { [`POST ${D}/deliveries/${AWAY.uuid}/resolve-failure`]: answer('dispatch.resolve_failure.cancel') } });
    renderPage(<CouriersView />);
    const card = await cardOf(AWAY.order_code);
    expect(card).toHaveTextContent("Mijoz yo'q yoki javob bermayapti");
    await userEvent.click(within(card).getByRole('button', { name: 'Buyurtmani bekor qilish' }));
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog.textContent?.replace(/\u00a0/g, ' ')).toContain(money);
    expect(dialog).toHaveTextContent("Ovqat kuryerda: u restoranga qaytarishi kerak");
    expect(writes(calls)).toHaveLength(0);
    await userEvent.click(within(dialog).getByRole('button', { name: 'Buyurtmani bekor qilish' }));
    await waitFor(() => expect(writes(calls)).toHaveLength(1));
    expect(await writes(calls)[0]!.json()).toMatchObject({ decision: 'cancel', version: delivery.version });
  });

  it('does nothing on an old screen, reads again and says what changed', async () => {
    const page = serve({
      extra: {
        [`POST ${D}/deliveries/${AWAY.uuid}/pickup`]: () => answer('dispatch.delivery.409.version_conflict')(),
      },
    });
    page.state.deliveries = [{ ...AWAY, state: 'accepted' }];
    renderPage(<CouriersView />);
    await userEvent.click(within(await cardOf(AWAY.order_code)).getByRole('button', { name: 'Kuryer olib ketdi' }));
    page.state.deliveries = [{ ...AWAY, version: AWAY.version + 1, courier: { id: 42, name: 'Jasur Tursunov' } }];
    await userEvent.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Kuryer olib ketdi' }));
    const told = await screen.findByText("Buyurtma o'zgargan. Hech narsa qilinmadi, ma'lumot yangilandi.");
    expect(told.parentElement).toHaveTextContent("Holati: «Kuryer qabul qildi» edi, endi «Kuryer yo'lda».");
    expect(told.parentElement).toHaveTextContent('Kuryer: Sardor Aliyev edi, endi Jasur Tursunov.');
    expect(await cardOf(AWAY.order_code)).toHaveTextContent('Jasur Tursunov');
  });

  it('sends the same key again after an answer that never came', async () => {
    let up = false;
    const { calls } = serve({
      extra: {
        [`POST ${D}/deliveries/${AWAY.uuid}/pickup`]: () => {
          if (!up) throw new TypeError('Failed to fetch');
          return answer('dispatch.pickup')();
        },
      },
      deliveries: [{ ...AWAY, state: 'accepted' }],
    });
    renderPage(<CouriersView />);
    await userEvent.click(within(await cardOf(AWAY.order_code)).getByRole('button', { name: 'Kuryer olib ketdi' }));
    const dialog = await screen.findByRole('alertdialog');
    const press = within(dialog).getByRole('button', { name: 'Kuryer olib ketdi' });
    await userEvent.click(press);
    expect(await within(dialog).findByRole('alert')).toHaveTextContent('ish ikki marta bajarilmaydi');
    up = true;
    await userEvent.click(press);
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    const keys = writes(calls).map((call) => call.headers.get('Idempotency-Key'));
    expect(keys).toHaveLength(2);
    expect(keys[0]).toBeTruthy();
    expect(keys[1]).toBe(keys[0]);
  });
});

describe('issues', () => {
  it('takes one of the decisions the server offers', async () => {
    const [open] = courierFixture('dispatch.issues').response.data.issues as CourierIssue[];
    const { calls } = serve({ extra: { [`GET ${D}/issues`]: () => ok({ issues: [{ ...open, reason: 'order_canceled', decisions: ['cash_kept', 'cash_returned', 'dismiss'] }], next_cursor: null }), [`POST ${D}/issues/${open!.uuid}/resolve`]: answer('dispatch.issue_resolve') } });
    renderPage(<CouriersView />);
    await userEvent.click(await screen.findByRole('tab', { name: 'Muammolar' }));
    expect(await screen.findByText('Bekor qilingan buyurtma topshirilgan')).toBeInTheDocument();
    const actions = screen.getByRole('group', { name: 'K7M2QX: qaror' });
    expect(within(actions).getAllByRole('button').map((one) => one.textContent)).toEqual(["Pul kuryerda: hisobiga yozish", 'Pul mijozga qaytarildi', "Hech narsa o'zgartirmaslik"]);
    await userEvent.click(within(actions).getByRole('button', { name: 'Pul mijozga qaytarildi' }));
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog).toHaveTextContent('Avval pulni mijozga bering');
    await userEvent.type(within(dialog).getByLabelText('Izoh (ixtiyoriy)'), 'Berildi');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Pul mijozga qaytarildi' }));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    expect(await writes(calls)[0]!.json()).toEqual({ decision: 'cash_returned', note: 'Berildi' });
    expect(writes(calls)[0]!.headers.get('Idempotency-Key')).toBeTruthy();
  });
});

describe('settings', () => {
  it('sends only what was changed, in the units of the server', async () => {
    const saved = courierFixture('dispatch.settings').response.data as unknown as DispatchSettings;
    const { calls } = serve({ extra: { [`PUT ${D}/settings`]: async (request) => ok({ ...saved, ...((await request.json()) as object) }) } });
    renderPage(<CouriersView />);
    await userEvent.click(await screen.findByRole('tab', { name: 'Sozlamalar' }));
    const save = await screen.findByRole('button', { name: 'Saqlash' });
    expect(save).toBeDisabled();
    const wait = screen.getByLabelText('Kuryer eshik oldida kutadigan vaqt');
    expect(wait).toHaveValue('10');
    await userEvent.clear(wait);
    await userEvent.type(wait, '45');
    await userEvent.click(save);
    expect(wait).toHaveAttribute('aria-invalid', 'true');
    expect(writes(calls)).toHaveLength(0);
    await userEvent.clear(wait);
    await userEvent.type(wait, '15');
    await userEvent.click(screen.getByRole('checkbox', { name: /Mijozdan kod so'raladi/ }));
    await userEvent.click(save);
    expect(await screen.findByText('Sozlamalar saqlandi.')).toBeInTheDocument();
    expect(await writes(calls)[0]!.json()).toEqual({ confirmation: 'code', fail_wait_s: 900 });
    expect(writes(calls)[0]!.headers.get('Idempotency-Key')).toBeTruthy();
    expect(screen.getByRole('checkbox', { name: /Mijozdan kod so'raladi/ })).toBeChecked();
  });

  it.each([
    ['uz', 'Sozlamalar', 'Kuryerning joylashuvi', /^Joylashuvsiz smena boshlanmaydi/, /^Buyurtmasiz paytda ham ko'rinsin/],
    ['ru', 'Настройки', 'Геолокация курьера', /^Без геолокации смена не начинается/, /^Видеть курьера и без заказа/],
    ['en', 'Settings', "The courier's location", /^No shift without the location/, /^See the courier without an order too/],
  ] as const)('offers the two switches of the location only where the couriers are tracked (%s)', async (language, tab, title, required, idle) => {
    serve();
    const { unmount } = renderPage(<CouriersView />, language);
    await userEvent.click(await screen.findByRole('tab', { name: tab }));
    await screen.findAllByRole('checkbox');
    expect(screen.queryByText(title)).not.toBeInTheDocument();
    expect(screen.queryByRole('checkbox', { name: required })).not.toBeInTheDocument();
    unmount();

    let saved = courierFixture('dispatch.settings.tracking').response.data as unknown as DispatchSettings;
    const { calls } = serve({ extra: { [`GET ${D}/settings`]: () => ok(saved), [`PUT ${D}/settings`]: async (request) => ok((saved = { ...saved, ...((await request.json()) as object) })) } });
    renderPage(<CouriersView />, language);
    await userEvent.click(await screen.findByRole('tab', { name: tab }));
    expect(await screen.findByRole('heading', { name: title })).toBeInTheDocument();
    // Nobody is shut out unless the owner decides so
    expect(screen.getByRole('checkbox', { name: required })).not.toBeChecked();
    expect(screen.getByRole('checkbox', { name: idle })).not.toBeChecked();
    await userEvent.click(screen.getByRole('checkbox', { name: required }));
    await userEvent.click(screen.getByRole('button', { name: language === 'uz' ? 'Saqlash' : language === 'ru' ? 'Сохранить' : 'Save' }));
    await waitFor(() => expect(writes(calls)).toHaveLength(1));
    expect(await writes(calls)[0]!.json()).toEqual({ tracking_required: true });
    await userEvent.click(screen.getByRole('checkbox', { name: idle }));
    await userEvent.click(screen.getByRole('button', { name: language === 'uz' ? 'Saqlash' : language === 'ru' ? 'Сохранить' : 'Save' }));
    await waitFor(() => expect(writes(calls)).toHaveLength(2));
    expect(await writes(calls)[1]!.json()).toEqual({ track_idle: true });
    expect(screen.getByRole('checkbox', { name: required })).toBeChecked();
  });

  it('takes the limit and the pay in whole so\'m only, and leaves an old one with tiyin alone', async () => {
    const saved = { ...(courierFixture('dispatch.settings').response.data as unknown as DispatchSettings), pay_mode: 'per_delivery', pay_amount: '7000.50', cash_limit: '200000.50' } as DispatchSettings;
    const { calls } = serve({ permissions: ['staff.manage', 'courier_cash.manage'], extra: { [`GET ${D}/settings`]: () => ok(saved), [`PUT ${D}/settings`]: async (request) => ok({ ...saved, ...((await request.json()) as object) }) } });
    renderPage(<CouriersView />);
    await userEvent.click(await screen.findByRole('tab', { name: 'Sozlamalar' }));
    const limit = await screen.findByDisplayValue('200 000,50');
    const pay = screen.getByDisplayValue('7 000,50');
    const save = screen.getByRole('button', { name: 'Saqlash' });
    await userEvent.clear(limit);
    await userEvent.type(limit, '300 000,50');
    await userEvent.clear(pay);
    await userEvent.type(pay, '8000.50');
    await userEvent.click(save);
    expect(screen.getAllByText("Summani tiyinsiz, butun so'mda yozing (masalan 15000).")).toHaveLength(2);
    expect(writes(calls)).toHaveLength(0);
    await userEvent.clear(limit);
    await userEvent.type(limit, '200 000,50');
    await userEvent.clear(pay);
    await userEvent.type(pay, '8000');
    await userEvent.click(save);
    expect(await screen.findByText('Sozlamalar saqlandi.')).toBeInTheDocument();
    expect(await writes(calls)[0]!.json()).toEqual({ pay_amount: 8000 });
  });

  it.each([
    ['uz', "kuryerlar Mini App'ni yopib, qayta ochishi kerak"],
    ['ru', 'курьерам нужно закрыть Mini App и открыть его снова'],
    ['en', 'couriers have to close the Mini App and open it again'],
  ] as const)('says next to the code that an open Mini App does not know about it (%s)', async (language, words) => {
    serve({ permissions: ['staff.manage'] });
    renderPage(<CouriersView />, language);
    expect((await screen.findAllByRole('checkbox')).some((box) => box.closest('label')?.textContent?.includes(words))).toBe(true);
  });

  it('says that the change is saved when only the answer was lost', async () => {
    let saved = courierFixture('dispatch.settings').response.data as unknown as DispatchSettings;
    serve({
      extra: {
        [`GET ${D}/settings`]: () => ok(saved),
        [`PUT ${D}/settings`]: async (request) => {
          saved = { ...saved, ...((await request.json()) as object) };
          throw new TypeError('Failed to fetch');
        },
      },
    });
    renderPage(<CouriersView />);
    await userEvent.click(await screen.findByRole('tab', { name: 'Sozlamalar' }));
    await userEvent.click(await screen.findByRole('checkbox', { name: /Mijozdan kod so'raladi/ }));
    await userEvent.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Sozlamalar saqlandi.')).toBeInTheDocument();
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Saqlash' })).toBeDisabled();
  });

  it('keeps what somebody else changed while a form is open', async () => {
    let saved = courierFixture('dispatch.settings').response.data as unknown as DispatchSettings;
    const { calls } = serve({
      extra: {
        [`GET ${D}/settings`]: () => ok(saved),
        [`PUT ${D}/settings`]: async (request) => {
          if (writes(calls).length === 1) {
            saved = { ...saved, max_active: 7 };
            throw new TypeError('Failed to fetch');
          }
          return ok((saved = { ...saved, ...((await request.json()) as object) }));
        },
      },
    });
    renderPage(<CouriersView />);
    await userEvent.click(await screen.findByRole('tab', { name: 'Sozlamalar' }));
    await userEvent.click(await screen.findByRole('checkbox', { name: /Mijozdan kod so'raladi/ }));
    await userEvent.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(screen.getByDisplayValue('7')).toBeInTheDocument());
    expect(screen.getByRole('alert')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(writes(calls)).toHaveLength(2));
    expect(await writes(calls)[1]!.json()).toEqual({ confirmation: 'code' });
  });
});
