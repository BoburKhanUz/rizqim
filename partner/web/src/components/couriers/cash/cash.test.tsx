import { cleanup, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { CashEntry, CourierCashAccount as CashAccount, Delivery, DispatchSettings, LiveCourier } from '@rizqim/staff';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Language } from '@/i18n';
import { courierFixture } from '@/test/courierFixtures';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { setPerson } from '@/lib/session/client';
import { CouriersView } from '../CouriersView';
import { cashMoney, moneyToType } from './money';

const D = '/api/v1/dispatch';
const STAFF = ['orders.view', 'orders.assign_courier', 'orders.cancel', 'staff.manage'];
const CASH = [...STAFF, 'courier_cash.manage'];
const ok = (data: unknown) => json({ success: true, message: 'OK', data });
const answer = (name: string) => () => {
  const fixture = courierFixture(name);
  return json(fixture.response, fixture.status);
};
const [SARDOR, JASUR, BEKZOD] = courierFixture('dispatch.cash').response.data as unknown as [CashAccount, CashAccount, CashAccount];
const ENTRIES = courierFixture('dispatch.cash_entries').response.data.entries as CashEntry[];
const [AWAY] = courierFixture('dispatch.deliveries').response.data.deliveries as [Delivery];
const WAITING: Delivery = { ...AWAY, state: 'accepted', times: { ...AWAY.times, picked_up_at: null } };
const CANCELED: Delivery = { ...AWAY, state: 'canceled', flags: { ...AWAY.flags, return_pending: true } };

// The amounts are read from the contract's fixtures, as the page shows them
const som = (amount: string) => cashMoney(amount, 'uz').replace(/\s/g, ' ');
const DUE = SARDOR.due_orders[0]!;
const said = (name: string, field: 'due' | 'max' | 'balance') => som((courierFixture(name).response.data as unknown as Record<string, string>)[field]!);

type Routes = Parameters<typeof mockFetch>[0];
function serve({ permissions = CASH, deliveries = [] as Delivery[], held = [] as Delivery[], extra = {} as Routes } = {}) {
  const state = { accounts: [SARDOR, JASUR, BEKZOD] };
  const net = mockFetch({
    'GET /api/v1/me/permissions': () => ok({ role: 'manager', store_id: 1, branch_id: 2, branch_scoped: true, permissions, device_uuid: null }),
    [`GET ${D}/couriers/live`]: answer('dispatch.couriers_live'),
    [`GET ${D}/deliveries`]: (request) => ok({ deliveries: new URL(request.url).searchParams.get('held') ? held : deliveries, next_cursor: null }),
    [`GET ${D}/issues`]: answer('dispatch.issues'),
    [`GET ${D}/settings`]: answer('dispatch.settings'),
    ...(permissions.includes('courier_cash.manage') ? { [`GET ${D}/cash`]: () => ok(state.accounts), [`GET ${D}/earnings`]: () => ok({ from: '2027-01-01', to: '2027-01-14', couriers: [] }) } : {}),
    ...extra,
  });
  return { state, ...net };
}
const writes = (calls: Request[]) => calls.filter((call) => call.method !== 'GET' && call.url.includes('/dispatch/'));
const keyOf = (call: Request) => call.headers.get('Idempotency-Key');
const cash = (calls: Request[]) => calls.filter((call) => call.url.includes('/dispatch/cash'));
const cardOf = (one: CashAccount) => screen.findByTestId(`cash-${one.courier.id}`);
const press = (name: string | RegExp, where: HTMLElement = document.body) => userEvent.click(within(where).getByRole('button', { name }));

async function openMoney(language: Language = 'uz') {
  renderPage(<CouriersView />, language);
  await userEvent.click(await screen.findByRole('tab', { name: { uz: 'Pul', ru: 'Деньги', en: 'Money' }[language] }));
}
async function openAction(one: CashAccount, action: string) {
  await openMoney();
  await press(action, await cardOf(one));
  return screen.findByRole('alertdialog');
}

afterEach(() => {
  setPerson(null, null);
  localStorage.clear();
});

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }), usePathname: () => '/couriers' }));

describe('who sees the couriers’ money', () => {
  it('shows nothing of it and asks nothing without courier_cash.manage', async () => {
    const { calls } = serve({ permissions: STAFF, held: [CANCELED] });
    renderPage(<CouriersView />);
    expect((await screen.findAllByRole('tab')).map((tab) => tab.textContent)).toEqual(['Hozir', 'Muammolar', 'Sozlamalar']);
    await press('Ovqat qaytdi', await screen.findByTestId(`delivery-${AWAY.order_code}`));
    expect(within(await screen.findByRole('alertdialog')).queryByRole('radio')).not.toBeInTheDocument();
    await userEvent.keyboard('{Escape}');
    await userEvent.click(screen.getByRole('tab', { name: 'Sozlamalar' }));
    expect(await screen.findByText('Mijozga topshirish')).toBeInTheDocument();
    expect(screen.queryByText('Kuryerlar puli')).not.toBeInTheDocument();
    expect(cash(calls)).toHaveLength(0);
  });

  it('opens to somebody who has only the money, and asks nothing the server refuses them', async () => {
    const { calls } = serve({ permissions: ['courier_cash.manage'], extra: { [`GET ${D}/cash/42/entries`]: answer('dispatch.cash_entries') } });
    renderPage(<CouriersView />);
    const card = await cardOf(JASUR);
    expect(screen.queryByRole('tab')).not.toBeInTheDocument();
    expect(within(card).queryByRole('button', { name: "Limitni o'zgartirish" })).not.toBeInTheDocument();
    await press('Tarix', card);
    expect(await screen.findByRole('dialog')).toHaveTextContent('Yetkazish haqi');
    await userEvent.click(within(screen.getByRole('dialog')).getAllByRole('button', { name: 'Yopish' })[0]!);
    // The orders are not theirs to search: a debt is written down without one
    await press('Qarz yozish', card);
    const dialog = await screen.findByRole('alertdialog');
    expect(within(dialog).getByLabelText('Sababi')).toBeInTheDocument();
    expect(within(dialog).queryByLabelText('Buyurtma raqami (ixtiyoriy)')).not.toBeInTheDocument();
    const paths = new Set(calls.map((call) => new URL(call.url).pathname));
    paths.delete('/api/session/refresh');
    expect([...paths].sort()).toEqual([`${D}/cash`, `${D}/cash/42/entries`, `${D}/earnings`, '/api/v1/me/permissions'].sort());
  });

  it('says that the store left the courier app when the money itself says so', async () => {
    let on = true;
    serve({ extra: { [`GET ${D}/cash`]: () => (on ? ok([SARDOR]) : answer('error.403.courier_app_off')()), [`POST ${D}/cash/41/receive`]: answer('dispatch.cash_receive') } });
    await openMoney();
    await press('Pul olish', await cardOf(SARDOR));
    on = false;
    await press('Pulni oldim', await screen.findByRole('alertdialog'));
    expect(await screen.findByText('Kuryer ilovasi yoqilmagan')).toBeInTheDocument();
  });

  it('asks nothing about money in a store without the courier app', async () => {
    const { calls } = serve({ extra: { [`GET ${D}/settings`]: () => json({ success: false, message: 'x', data: { reason: 'courier_app_off' } }, 403) } });
    renderPage(<CouriersView />);
    expect(await screen.findByText('Kuryer ilovasi yoqilmagan')).toBeInTheDocument();
    expect(cash(calls)).toHaveLength(0);
  });

  it('says calmly that a server does not keep the accounts yet', async () => {
    serve({ extra: { [`GET ${D}/cash`]: answer('error.501.not_implemented') } });
    await openMoney();
    expect(await screen.findByText('Pul hisobi hali ishga tushmagan')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Qayta urinish' })).not.toBeInTheDocument();
  });
});

describe('balances', () => {
  it('says who owes whom, what is paid before the pickup, and keeps a former courier with money open', async () => {
    serve();
    await openMoney();
    const sardor = await cardOf(SARDOR);
    expect(sardor).toHaveTextContent("Qarz yo'q");
    expect(sardor).toHaveTextContent("Olib ketishdan oldin to'laydi");
    expect(sardor).toHaveTextContent(`${DUE.order_code}: ${som(DUE.due)}`);
    expect(sardor).toHaveTextContent("0: kuryer buyurtma pulini avval to'laydi, keyin olib ketadi");
    const jasur = await cardOf(JASUR);
    expect(jasur).toHaveTextContent(`Restoran unga ${som(JASUR.max_payout)} berishi kerak`);
    expect(jasur).toHaveTextContent(`${som(JASUR.limit)} gacha pul to'lamasdan olib ketadi`);
    expect(within(jasur).queryByRole('button', { name: 'Pul olish' })).not.toBeInTheDocument();
    const bekzod = await cardOf(BEKZOD);
    expect(bekzod).toHaveTextContent('Hozir ishlamaydi');
    expect(bekzod).toHaveTextContent(`Restoranga qarzi ${som(BEKZOD.balance)}`);
    expect(within(bekzod).getByRole('button', { name: 'Pul olish' })).toBeInTheDocument();
    expect(within(bekzod).queryByRole('button', { name: "Limitni o'zgartirish" })).not.toBeInTheDocument();
    expect(screen.getByText(`Kuryerlarda ${som(BEKZOD.balance)}`)).toBeInTheDocument();
  });

  it('offers the limit only to somebody who runs the staff', async () => {
    serve({ permissions: ['orders.assign_courier', 'courier_cash.manage'] });
    await openMoney();
    expect(within(await cardOf(SARDOR)).queryByRole('button', { name: "Limitni o'zgartirish" })).not.toBeInTheDocument();
  });

  it.each([
    ['ru', 'Заведение должно ему'],
    ['en', 'The store owes them'],
  ] as const)('speaks %s', async (language, words) => {
    serve();
    await openMoney(language);
    expect(await cardOf(JASUR)).toHaveTextContent(words);
  });
});

describe('taking and paying money', () => {
  it('takes the counted money with one key, says the new balance and reads the list again', async () => {
    const { calls, state } = serve({
      extra: {
        [`POST ${D}/cash/43/receive`]: () => {
          state.accounts = [SARDOR, JASUR, { ...BEKZOD, balance: '10000.00', max_receivable: '10000.00' }];
          return ok({ handover_uuid: 'h', balance: '10000.00', held: '0.00' });
        },
      },
    });
    const dialog = await openAction(BEKZOD, 'Pul olish');
    const amount = within(dialog).getByLabelText('Sanab olingan pul');
    expect(amount).toHaveValue(moneyToType(BEKZOD.max_receivable));
    await userEvent.clear(amount);
    await press('Pulni oldim', dialog);
    expect(within(dialog).getByRole('alert')).toHaveTextContent('Summani yozing');
    await userEvent.type(amount, '50 000');
    expect(dialog).toHaveTextContent("Shundan keyin: Restoranga qarzi 10 000 so'm");
    await press('Pulni oldim', dialog);
    expect(await screen.findByText(/^Bekzod Rahimov: 50.000 so'm olindi\. Restoranga qarzi 10.000 so'm\.$/)).toBeInTheDocument();
    await waitFor(async () => expect(await cardOf(BEKZOD)).toHaveTextContent("Restoranga qarzi 10 000 so'm"));
    const [sent, ...more] = writes(calls);
    expect(more).toHaveLength(0);
    expect(await sent!.json()).toEqual({ counted_amount: '50000.00' });
    expect(keyOf(sent!)).toBeTruthy();
  });

  it('sends one request however fast the button is pressed twice', async () => {
    let let_go = () => {};
    const { calls } = serve({
      extra: { [`POST ${D}/cash/42/payout`]: () => new Promise<Response>((resolve) => (let_go = () => resolve(ok({ handover_uuid: 'h', balance: '0.00' })))) },
    });
    const dialog = await openAction(JASUR, 'Pul berish');
    const button = within(dialog).getByRole('button', { name: 'Pulni berdim' });
    // Two presses before the page has drawn anything in between
    button.click();
    button.click();
    await waitFor(() => expect(writes(calls)).toHaveLength(1));
    let_go();
    expect(await screen.findByText(`Jasur Tursunov: ${som(JASUR.max_payout)} berildi. Qarz yo'q.`)).toBeInTheDocument();
    expect(writes(calls)).toHaveLength(1);
  });

  it('keeps the key after `busy` and after an answer that never came, and lets nothing be changed in between', async () => {
    const answers = [answer('dispatch.cash_receive.409.busy'), () => Promise.reject(new TypeError('Failed to fetch')), answer('dispatch.cash_receive')];
    const { calls } = serve({ extra: { [`POST ${D}/cash/41/receive`]: () => answers.shift()!() } });
    const dialog = await openAction(SARDOR, 'Pul olish');
    await press('Pulni oldim', dialog);
    expect(await within(dialog).findByRole('alert')).toHaveTextContent('hech narsa yozilmadi');
    expect(within(dialog).getByLabelText('Sanab olingan pul')).toBeEnabled();
    await press('Pulni oldim', dialog);
    await waitFor(() => expect(within(dialog).getByRole('alert')).toHaveTextContent('pul ikki marta yozilmaydi'));
    expect(within(dialog).getByLabelText('Sanab olingan pul')).toBeDisabled();
    // Closed and opened again on the same balance: still the same confirmation
    await press('Orqaga', dialog);
    await press('Pul olish', await cardOf(SARDOR));
    await press('Pulni oldim', await screen.findByRole('alertdialog'));
    expect(await screen.findByText(`Sardor Aliyev: ${som(SARDOR.max_receivable)} olindi. Restoran unga ${said('dispatch.cash_receive', 'balance').replace('-', '')} berishi kerak.`)).toBeInTheDocument();
    const sent = writes(calls);
    expect(sent).toHaveLength(3);
    expect(new Set(sent.map(keyOf)).size).toBe(1);
  });

  it('offers only the unanswered movement in a dialog opened anew, on another balance and after a reload', async () => {
    setPerson(7, 1);
    const lost = () => Promise.reject(new TypeError('Failed to fetch'));
    const refused = () => json({ success: false, message: 'x', data: { reason: 'permission_missing' } }, 403);
    const answers = [lost, refused, answer('dispatch.cash_receive')];
    const { calls, state } = serve({ extra: { [`POST ${D}/cash/41/receive`]: () => answers.shift()!() } });
    let dialog = await openAction(SARDOR, 'Pul olish');
    const field = () => within(dialog).getByLabelText('Sanab olingan pul');
    await userEvent.clear(field());
    await userEvent.type(field(), '50 000');
    await press('Pulni oldim', dialog);
    await waitFor(() => expect(within(dialog).getByRole('alert')).toHaveTextContent('pul ikki marta yozilmaydi'));
    // It was booked, and nothing is left to take: the movement can still be settled
    state.accounts = [{ ...SARDOR, balance: '0.00', max_receivable: '0.00', due_orders: [] }, JASUR, BEKZOD];
    await press('Orqaga', dialog);
    await press('Pul olish', await cardOf(SARDOR));
    dialog = await screen.findByRole('alertdialog');
    expect(field()).toBeDisabled();
    expect(field()).toHaveValue('50 000');
    expect(within(dialog).getByRole('alert')).toHaveTextContent('pul ikki marta yozilmaydi');
    // A refusal that says nothing about the first request settles nothing
    await press('Pulni oldim', dialog);
    await waitFor(() => expect(writes(calls)).toHaveLength(2));
    await waitFor(() => expect(within(dialog).getByRole('button', { name: 'Pulni oldim' })).toBeEnabled());
    expect(within(dialog).getByRole('alert')).toHaveTextContent('pul ikki marta yozilmaydi');
    cleanup();
    dialog = await openAction(SARDOR, 'Pul olish');
    expect(field()).toHaveValue('50 000');
    await press('Pulni oldim', dialog);
    expect(await screen.findByText(/^Sardor Aliyev: 50 000 so'm olindi\./)).toBeInTheDocument();
    expect(new Set(writes(calls).map(keyOf)).size).toBe(1);
    expect(await Promise.all(writes(calls).map((call) => call.json()))).toEqual(Array(3).fill({ counted_amount: '50000.00' }));
    expect(localStorage).toHaveLength(0);
  });

  it('offers what has to be paid now, not all that may be taken', async () => {
    const { state } = serve();
    // 200 000 of food on the way and 100 000 accepted, all within the limit
    state.accounts = [{ ...SARDOR, balance: '0.00', held: '200000.00', limit: '500000.00', max_receivable: '300000.00', due_orders: [] }, JASUR, BEKZOD];
    const dialog = await openAction(SARDOR, 'Pul olish');
    expect(within(dialog).getByLabelText('Sanab olingan pul')).toHaveValue('');
    expect(dialog).toHaveTextContent(/300 000 so'm/);
  });

  it('counts a debt once beside the orders it is in, on the card and in the field', async () => {
    const { state } = serve();
    state.accounts = [{ ...SARDOR, balance: '50000.00', held: '0.00', limit: '0.00', max_receivable: '125000.00', due_orders: [{ ...DUE, due: '125000.00' }] }, JASUR, BEKZOD];
    const dialog = await openAction(SARDOR, 'Pul olish');
    expect(within(dialog).getByLabelText('Sanab olingan pul')).toHaveValue('125 000');
    const card = await cardOf(SARDOR);
    expect(card).toHaveTextContent(`${DUE.order_code}: 75 000 so'm`);
    expect(card).toHaveTextContent("Hozir topshirishi kerak: 125 000 so'm");
  });

  it('takes money in whole so\'m only, and says so before anything is sent', async () => {
    const { calls, state } = serve();
    state.accounts = [{ ...SARDOR, balance: '50000.50', max_receivable: '50000.50', due_orders: [] }, JASUR, BEKZOD];
    const dialog = await openAction(SARDOR, 'Pul olish');
    const field = within(dialog).getByLabelText('Sanab olingan pul');
    expect(field).toHaveValue('50 000');
    await userEvent.clear(field);
    await userEvent.type(field, '50 000,50');
    await press('Pulni oldim', dialog);
    expect(within(dialog).getByRole('alert')).toHaveTextContent("Summani tiyinsiz, butun so'mda yozing (masalan 15000).");
    expect(writes(calls)).toHaveLength(0);
  });

  it.each([
    ['shortage', 'Qarzdan kechish', 'Qarzdan kechish', 'Kechiladigan summa', '0.50'],
    ['charge', 'Qarz yozish', 'Qarzga yozish', 'Qarzga yoziladigan summa', '-0.50'],
  ])('closes an old rest with tiyin only by the exact sum (%s)', async (route, action, confirm, label, balance) => {
    const { calls, state } = serve({ extra: { [`POST ${D}/cash/41/${route}`]: () => ok({ balance: '0.00' }) } });
    state.accounts = [{ ...SARDOR, balance, due_orders: [] }, JASUR, BEKZOD];
    const dialog = await openAction(SARDOR, action);
    const field = within(dialog).getByLabelText(label);
    await userEvent.type(field, '0,25');
    await userEvent.type(within(dialog).getByLabelText('Sababi'), 'Eski narx');
    await press(confirm, dialog);
    expect(within(dialog).getByRole('alert')).toHaveTextContent("hisobni to'liq yopadigan summa bo'ladi: 0,50 so'm.");
    expect(writes(calls)).toHaveLength(0);
    await userEvent.clear(field);
    await userEvent.type(field, '0,50');
    await press(confirm, dialog);
    await waitFor(() => expect(writes(calls)).toHaveLength(1));
    expect(await writes(calls)[0]!.json()).toEqual({ amount: '0.50', reason: 'Eski narx' });
  });

  it('takes a new key once the server has refused, or when the balance is another one', async () => {
    const { calls, state } = serve({ extra: { [`POST ${D}/cash/41/receive`]: answer('dispatch.cash_receive.422.exceeds_due') } });
    let dialog = await openAction(SARDOR, 'Pul olish');
    await press('Pulni oldim', dialog);
    expect(await within(dialog).findByRole('alert')).toHaveTextContent(/Hozir eng ko'pi [\d\s]+ so'm olish mumkin/);
    await press('Pulni oldim', dialog);
    await waitFor(() => expect(writes(calls)).toHaveLength(2));
    expect(new Set(writes(calls).map(keyOf)).size).toBe(2);
    await press('Orqaga', dialog);
    state.accounts = [{ ...SARDOR, balance: '1.00' }, JASUR, BEKZOD];
    await press('Pul olish', await cardOf(SARDOR));
    dialog = await screen.findByRole('alertdialog');
    await press('Pulni oldim', dialog);
    await waitFor(() => expect(writes(calls)).toHaveLength(3));
    expect(new Set(writes(calls).map(keyOf)).size).toBe(3);
  });

  it.each([
    ['receive', 'Pul olish', 'Pulni oldim', SARDOR, 'dispatch.cash_receive.422.nothing_to_hand_over', "hech narsa to'lashi kerak emas"],
    ['receive', 'Pul olish', 'Pulni oldim', SARDOR, 'dispatch.cash_receive.422.self_receive', "O'zingizning pulingizni"],
    ['receive', 'Pul olish', 'Pulni oldim', SARDOR, 'dispatch.cash.404.not_found', 'hisobi topilmadi'],
    ['payout', 'Pul berish', 'Pulni berdim', JASUR, 'dispatch.cash_payout.422.exceeds_credit', /eng ko'pi [\d\s]+ so'm berish mumkin/],
  ] as const)('explains a refused %s (%s, %s)', async (route, action, confirm, one, fixture, words) => {
    serve({ extra: { [`POST ${D}/cash/${one.courier.id}/${route}`]: answer(fixture) } });
    const dialog = await openAction(one, action);
    await press(confirm, dialog);
    expect(await within(dialog).findByRole('alert')).toHaveTextContent(words);
  });

  it('writes a debt off only with a sum and a reason', async () => {
    const { calls } = serve({ extra: { [`POST ${D}/cash/43/shortage`]: answer('dispatch.cash_shortage.422.exceeds_balance') } });
    const dialog = await openAction(BEKZOD, 'Qarzdan kechish');
    await press('Qarzdan kechish', dialog);
    expect(within(dialog).getAllByRole('alert').map((one) => one.textContent)).toEqual(['Summani yozing, masalan 85 000.', 'Sababini yozing.']);
    await userEvent.type(within(dialog).getByLabelText('Kechiladigan summa'), '70000');
    await userEvent.type(within(dialog).getByLabelText('Sababi'), 'Ega qarori');
    await press('Qarzdan kechish', dialog);
    expect(await within(dialog).findByRole('alert')).toHaveTextContent(`eng ko'pi ${said('dispatch.cash_shortage.422.exceeds_balance', 'max')} dan kechish mumkin`);
    expect(await writes(calls)[0]!.json()).toEqual({ amount: '70000.00', reason: 'Ega qarori' });
  });
});

describe('a debt put on a courier by hand', () => {
  const charge = `POST ${D}/cash/42/charge`;
  const search = (orders: unknown[]) => ({ 'GET /api/v1/staff/orders': () => json({ success: true, message: 'OK', data: orders, meta: { next_cursor: null } }) });

  it('wants a sum and a reason, and needs no order', async () => {
    const { calls } = serve({ extra: { [charge]: () => ok({ balance: '5000.00' }) } });
    const dialog = await openAction(JASUR, 'Qarz yozish');
    await press('Qarzga yozish', dialog);
    expect(within(dialog).getAllByRole('alert').map((one) => one.textContent)).toEqual(['Summani yozing, masalan 85 000.', 'Sababini yozing.']);
    await userEvent.type(within(dialog).getByLabelText('Qarzga yoziladigan summa'), '20 000');
    await userEvent.type(within(dialog).getByLabelText('Sababi'), "Ovqatni yo'qotgan");
    await press('Qarzga yozish', dialog);
    expect(await screen.findByText("Jasur Tursunov: 20 000 so'm qarziga yozildi. Restoranga qarzi 5 000 so'm.")).toBeInTheDocument();
    expect(await writes(calls)[0]!.json()).toEqual({ amount: '20000.00', reason: "Ovqatni yo'qotgan" });
    expect(keyOf(writes(calls)[0]!)).toBeTruthy();
  });

  it('names the order by its number, and says when that order is charged already or not found', async () => {
    // The search takes the start of a number: only the very order counts
    const orders = [{ uuid: 'other', short_code: 'ORD-AB12X' }, { uuid: 'o-1', short_code: 'ORD-AB12' }];
    const { calls } = serve({ extra: { ...search(orders), [charge]: () => json({ success: false, message: 'x', data: { reason: 'already_charged' } }, 409) } });
    const dialog = await openAction(JASUR, 'Qarz yozish');
    await userEvent.type(within(dialog).getByLabelText('Qarzga yoziladigan summa'), '20000');
    await userEvent.type(within(dialog).getByLabelText('Sababi'), "Ovqatni yo'qotgan");
    const order = within(dialog).getByLabelText('Buyurtma raqami (ixtiyoriy)');
    await userEvent.type(order, 'YOQ1');
    await press('Qarzga yozish', dialog);
    expect(await within(dialog).findByRole('alert')).toHaveTextContent('Bu buyurtma topilmadi');
    expect(writes(calls)).toHaveLength(0);
    await userEvent.clear(order);
    await userEvent.type(order, '#ord-ab12');
    await press('Qarzga yozish', dialog);
    await waitFor(() => expect(within(dialog).getByRole('alert')).toHaveTextContent('allaqachon yozilgan'));
    expect(await writes(calls)[0]!.json()).toMatchObject({ order_uuid: 'o-1' });
  });
});

describe('history', () => {
  it('goes page by page and shows a kind of entry it does not know with its sum and time', async () => {
    const { calls } = serve({
      extra: {
        [`GET ${D}/cash/41/entries`]: (request) =>
          new URL(request.url).searchParams.get('cursor') === 'next'
            ? ok({ entries: [{ ...ENTRIES[0], uuid: 'old', type: 'brand_new', amount: '-1234.00', order_code: null }], next_cursor: null })
            : ok({ entries: ENTRIES, next_cursor: 'next' }),
      },
    });
    await openMoney();
    await press('Tarix', await cardOf(SARDOR));
    const list = await screen.findByRole('list', { name: 'Sardor Aliyev: pul tarixi' });
    const rows = within(list).getAllByRole('listitem');
    expect(rows).toHaveLength(ENTRIES.length);
    expect(rows[0]).toHaveTextContent(`Kuryerga pul berildi+${som(ENTRIES[0]!.amount)}`);
    expect(rows[0]).toHaveTextContent(ENTRIES[0]!.note!);
    expect(rows[1]).toHaveTextContent('Qoldiq: ');
    await press("Yana ko'rsatish");
    await waitFor(() => expect(within(list).getAllByRole('listitem')).toHaveLength(ENTRIES.length + 1));
    expect(within(list).getAllByRole('listitem')[ENTRIES.length]).toHaveTextContent("Boshqa yozuv-1 234 so'm");
    expect(cash(calls).filter((call) => call.url.includes('entries'))).toHaveLength(2);
  });

  const ORDER_UUID = ENTRIES.find((entry) => entry.type === 'collected')!.order_uuid!;
  it('takes a cash order paid by transfer off the debt, once, with a note', async () => {
    const { calls } = serve({
      extra: {
        [`GET ${D}/cash/41/entries`]: answer('dispatch.cash_entries'),
        [`POST ${D}/cash/41/non-cash`]: answer('dispatch.cash_non_cash'),
      },
    });
    await openMoney();
    await press('Tarix', await cardOf(SARDOR));
    await userEvent.click(await screen.findByRole('button', { name: "K7M2QX: naqd emas, o'tkazma ekan" }));
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog).toHaveTextContent(`${som(ENTRIES.find((entry) => entry.type === 'collected')!.amount)} kuryerning qarzidan chiqariladi`);
    await press('Qarzdan chiqarish', dialog);
    expect(within(dialog).getByRole('alert')).toHaveTextContent('Sababini yozing');
    await userEvent.type(within(dialog).getByLabelText('Pul qayerga tushgan'), 'Humo kartaga');
    await press('Qarzdan chiqarish', dialog);
    expect(await screen.findByText(/K7M2QX puli qarzidan chiqarildi/)).toBeInTheDocument();
    expect(await writes(calls)[0]!.json()).toEqual({ order_uuid: ORDER_UUID, note: 'Humo kartaga' });
    // The entry names its order: nothing is searched
    expect(calls.some((call) => call.url.includes('/staff/orders'))).toBe(false);
  });

  it.each(['non_cash', 'adjustment'])('does not offer it for an order already taken off (%s)', async (type) => {
    serve({ extra: { [`GET ${D}/cash/41/entries`]: () => ok({ entries: [{ ...ENTRIES[2], uuid: 'n', type, amount: '-85000.00' }, ...ENTRIES], next_cursor: null }) } });
    await openMoney();
    await press('Tarix', await cardOf(SARDOR));
    expect(await screen.findByText(/^(Naqd emas, o'tkazma ekan|Hisob tuzatildi)/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /o'tkazma ekan/ })).not.toBeInTheDocument();
  });
});

describe('limits', () => {
  it('takes a limit in whole so\'m, and leaves an old one of their own alone', async () => {
    const { calls, state } = serve({ extra: { [`PUT ${D}/cash/41/limit`]: answer('dispatch.cash_limit') } });
    state.accounts = [{ ...SARDOR, limit: '300000.50', limit_own: true }, JASUR, BEKZOD];
    const dialog = await openAction(SARDOR, "Limitni o'zgartirish");
    const field = within(dialog).getByLabelText('Limit', { selector: 'input[type=text]' });
    await userEvent.clear(field);
    await userEvent.type(field, '300 000,75');
    await press('Saqlash', dialog);
    expect(within(dialog).getByRole('alert')).toHaveTextContent('Summani tiyinsiz');
    expect(writes(calls)).toHaveLength(0);
    await userEvent.clear(field);
    await userEvent.type(field, '300 000,50');
    await press('Saqlash', dialog);
    await waitFor(() => expect(writes(calls)).toHaveLength(1));
    expect(await writes(calls)[0]!.json()).toEqual({ cash_limit: '300000.50' });
  });

  it('gives one courier a limit of their own, and the store’s again', async () => {
    const { calls } = serve({ extra: { [`PUT ${D}/cash/41/limit`]: answer('dispatch.cash_limit'), [`PUT ${D}/cash/42/limit`]: answer('dispatch.cash_limit') } });
    let dialog = await openAction(SARDOR, "Limitni o'zgartirish");
    await userEvent.click(within(dialog).getByRole('radio', { name: 'Shu kuryerga alohida limit' }));
    const field = within(dialog).getByLabelText('Limit', { selector: 'input[type=text]' });
    expect(field).toHaveAccessibleDescription(/0 bo'lsa, kuryer buyurtma pulini avval to'laydi/);
    await userEvent.clear(field);
    await userEvent.type(field, '200 000');
    await press('Saqlash', dialog);
    expect(await screen.findByText('Sardor Aliyev: limit saqlandi.')).toBeInTheDocument();
    await press("Limitni o'zgartirish", await cardOf(JASUR));
    dialog = await screen.findByRole('alertdialog');
    await userEvent.click(within(dialog).getByRole('radio', { name: /Restoran limiti/ }));
    await press('Saqlash', dialog);
    await waitFor(() => expect(writes(calls)).toHaveLength(2));
    expect(await Promise.all(writes(calls).map((call) => call.json()))).toEqual([{ cash_limit: '200000.00' }, { cash_limit: null }]);
  });

  it('saves the store’s limit, the pay and the end of a shift, and wants a sum for the pay per delivery', async () => {
    const { calls } = serve({
      extra: {
        [`PUT ${D}/settings`]: async (request) => {
          const change = (await request.json()) as Record<string, unknown>;
          return ok({ ...(courierFixture('dispatch.settings').response.data as unknown as DispatchSettings), ...change, cash_limit: '200000.00', pay_amount: '10000.00' });
        },
      },
    });
    renderPage(<CouriersView />);
    await userEvent.click(await screen.findByRole('tab', { name: 'Sozlamalar' }));
    const limit = await screen.findByLabelText("Pul to'lamasdan olib ketish limiti");
    expect(limit).toHaveAccessibleDescription(/^0 bo'lsa, kuryer naqd buyurtma pulini avval to'laydi/);
    await userEvent.clear(limit);
    await userEvent.type(limit, '200 000');
    await userEvent.click(screen.getByRole('radio', { name: /Avval pulni topshiradi/ }));
    await userEvent.click(screen.getByRole('radio', { name: /Har yetkazishga bir xil summa/ }));
    await press('Saqlash');
    expect(screen.getByRole('alert')).toHaveTextContent('Noldan katta summa yozing');
    expect(writes(calls)).toHaveLength(0);
    await userEvent.clear(screen.getByLabelText('Bir yetkazish uchun'));
    await userEvent.type(screen.getByLabelText('Bir yetkazish uchun'), '10 000');
    await press('Saqlash');
    expect(await screen.findByText('Sozlamalar saqlandi.')).toBeInTheDocument();
    expect(await writes(calls)[0]!.json()).toEqual({ cash_limit: 200000, end_shift_with_cash: 'block', pay_mode: 'per_delivery', pay_amount: 10000 });
    expect(screen.queryByText("Saqlanmagan o'zgarish bor.")).not.toBeInTheDocument();
  });
});

describe('a courier above their limit, and lost food', () => {
  const pickup = `POST ${D}/deliveries/${AWAY.uuid}/pickup`;
  const card = () => screen.findByTestId(`delivery-${AWAY.order_code}`);

  it('says what has to be paid in first, and hands the food over anyway only when told to', async () => {
    const bodies: unknown[] = [];
    const { calls } = serve({
      deliveries: [WAITING],
      extra: {
        [pickup]: async (request) => {
          const body = (await request.json()) as { override_limit?: boolean };
          bodies.push(body);
          return answer(body.override_limit ? 'dispatch.pickup.override_limit' : 'dispatch.pickup.409.cash_limit')();
        },
      },
    });
    renderPage(<CouriersView />);
    await press('Kuryer olib ketdi', await card());
    const dialog = await screen.findByRole('alertdialog');
    expect(within(dialog).queryByRole('checkbox')).not.toBeInTheDocument();
    await press('Kuryer olib ketdi', dialog);
    expect(await within(dialog).findByRole('alert')).toHaveTextContent(`Kuryer avval ${said('dispatch.pickup.409.cash_limit', 'due')} to'lashi kerak.`);
    await userEvent.click(within(dialog).getByRole('checkbox', { name: /Pul olmasdan beraman/ }));
    await press('Pul olmasdan beraman', dialog);
    expect(await screen.findByText(/K7M2QX: bajarildi/)).toBeInTheDocument();
    expect(bodies).toEqual([{ version: WAITING.version }, { version: WAITING.version, override_limit: true }]);
    expect(new Set(writes(calls).map(keyOf)).size).toBe(2);
  });

  it('does not offer that without courier_cash.manage', async () => {
    serve({ permissions: STAFF, deliveries: [WAITING], extra: { [pickup]: answer('dispatch.pickup.409.cash_limit') } });
    renderPage(<CouriersView />);
    await press('Kuryer olib ketdi', await card());
    const dialog = await screen.findByRole('alertdialog');
    await press('Kuryer olib ketdi', dialog);
    expect(await within(dialog).findByText(/ruxsati bor xodim kerak/)).toBeInTheDocument();
    expect(within(dialog).queryByRole('checkbox')).not.toBeInTheDocument();
  });

  it('has no way past the limit for food that goes over on the way: the money or a higher limit', async () => {
    serve({ deliveries: [AWAY], extra: { [`POST ${D}/deliveries/${AWAY.uuid}/reassign`]: answer('dispatch.pickup.409.cash_limit') } });
    renderPage(<CouriersView />);
    await press('Boshqa kuryerga berish', await card());
    const dialog = await screen.findByRole('alertdialog');
    await userEvent.click(await within(dialog).findByRole('radio', { name: /Jasur Tursunov/ }));
    await press('Boshqa kuryerga berish', dialog);
    expect(await within(dialog).findByRole('alert')).toHaveTextContent('shu kuryerning limitini oshiring');
    expect(within(dialog).queryByRole('checkbox')).not.toBeInTheDocument();
  });

  it('does not ask about lost food that no courier holds', async () => {
    serve({ deliveries: [CANCELED] });
    renderPage(<CouriersView />);
    await press('Ovqat qaytdi', await card());
    expect(within(await screen.findByRole('alertdialog')).queryByRole('radio')).not.toBeInTheDocument();
  });

  it('writes lost food down with a note, and says what changed on an old screen', async () => {
    const returned = `POST ${D}/deliveries/${AWAY.uuid}/returned`;
    const answers = ['dispatch.returned.422.decision_not_allowed', 'dispatch.returned.409.invalid_state'];
    const { calls } = serve({ held: [CANCELED], extra: { [returned]: () => answer(answers.shift()!)() } });
    renderPage(<CouriersView />);
    await press('Ovqat qaytdi', await card());
    const dialog = await screen.findByRole('alertdialog');
    await userEvent.click(within(dialog).getByRole('radio', { name: "Yo'qoldi yoki buzildi" }));
    expect(dialog).toHaveTextContent('uning puli kuryerning qarziga yoziladi');
    await press("Ovqat yo'qoldi", dialog);
    expect(within(dialog).getByRole('alert')).toHaveTextContent('Sababini yozing');
    await userEvent.type(within(dialog).getByLabelText("Nima bo'lgani"), "Yo'lda tushirib qo'ygan");
    await press("Ovqat yo'qoldi", dialog);
    expect(await within(dialog).findByText(/hali ishlamaydi/)).toBeInTheDocument();
    await press("Ovqat yo'qoldi", dialog);
    expect(await screen.findByText(/Buyurtma o'zgargan/)).toBeInTheDocument();
    expect(await writes(calls)[0]!.json()).toEqual({ result: 'lost', note: "Yo'lda tushirib qo'ygan", version: CANCELED.version });
  });
});

describe('the end of a shift with cash', () => {
  it('says what the courier still owes before the shift is ended', async () => {
    const live = courierFixture('dispatch.couriers_live.cash').response.data as unknown as LiveCourier[];
    serve({ extra: { [`GET ${D}/couriers/live`]: () => ok([{ ...live[0], on_shift: true, needs_reassign: false, cash_balance: '60000.00' }]), [`POST ${D}/couriers/41/shift/end`]: answer('courier.shift_end.409.cash_in_hand') } });
    renderPage(<CouriersView />);
    const list = await screen.findByRole('list', { name: 'Smenadagi kuryerlar' });
    expect(list).toHaveTextContent("Restoranga qarzi 60 000 so'm");
    await press(/smenani tugatish/, list);
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog).toHaveTextContent("Restoranga qarzi 60 000 so'm. Smena tugasa ham hisobi shundayligicha qoladi.");
    await press('Smenani tugatish', dialog);
    expect(await within(dialog).findByRole('alert')).toHaveTextContent(/Kuryerda restoranning [\d\s]+ so'm puli bor/);
  });
});
