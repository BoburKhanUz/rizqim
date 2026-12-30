import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { DeliveryPricing } from '@rizqim/staff';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { mockFetch, renderPage } from '@/test/helpers';
import { makeBranch, makePricing, makePricingBranch, makeTariff, makeZone, ok, permissions, refusal, signIn } from './testSupport';
import { ZonesView } from './ZonesView';

// The page of a store RIZQIM has switched prices by the kilometre on for: the choice of the way, the numbers of each
// branch and the server's price table. The page without it: ZonesView.test.tsx.

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));
vi.mock('./ZoneMap', () => ({ ZoneMap: () => <div data-testid="map" /> }));

beforeEach(signIn);
afterEach(() => setSession(null));

const NBSP = ' ';
const som = (text: string) => `${text.replace(/ /g, NBSP)}${NBSP}so'm`;
const WAY = { single: /^Bitta narx/, zones: /^Hududlar/, distance: /^Km bo'yicha/ };

// The server keeps what is saved, and counts 1 000 so'm a km in the table: enough to see whose prices are shown
function open(start: DeliveryPricing, over: Parameters<typeof mockFetch>[0] = {}) {
  let now = start;
  const mocked = mockFetch({
    'GET /api/v1/me/permissions': () => permissions(),
    'GET /api/v1/owner/branches': () => ok([makeBranch()]),
    'GET /api/v1/owner/delivery-zones': () => ok([]),
    'GET /api/v1/owner/settings': () => ok({ id: 1, name: 'Osh markazi', payment_settings: { delivery_fee: 12000 } }),
    'GET /api/v1/dispatch/settings': () => refusal('x', 403, { data: { reason: 'courier_app_off' } }),
    'GET /api/v1/owner/delivery-pricing': () => ok(now),
    'GET /api/v1/owner/delivery-pricing/table': (request) => {
      const base = Number(new URL(request.url).searchParams.get('base_fee'));
      return ok([1, 3, 5, 10].map((km) => ({ km, fee: (base + km * 1000).toFixed(2), reachable: km < 10 })));
    },
    'PUT /api/v1/owner/delivery-pricing': async (request) => {
      const input = (await request.json()) as { mode?: DeliveryPricing['mode'] };
      if (input.mode) now = { ...now, mode: input.mode, chosen: input.mode };
      return ok(now);
    },
    ...over,
  });
  renderPage(<ZonesView />);
  const sent = async () => {
    const puts = mocked.calls.filter((call) => call.method === 'PUT');
    return Promise.all(puts.map((call) => call.json()));
  };
  const asked = () => mocked.calls.filter((call) => call.url.includes('/delivery-pricing/table')).map((call) => Object.fromEntries(new URL(call.url).searchParams));
  return { ...mocked, sent, asked, typing: userEvent.setup() };
}
const table = () => within(screen.getByRole('region', { name: "Mijoz to'laydigan narx" }));
const BY_KM = { mode: 'distance', chosen: 'distance' } as const;

describe('the way deliveries are priced', () => {
  it('starts from the way in force, with nothing to save, and the zones only where they count', async () => {
    open(makePricing());
    expect(await screen.findByRole('radio', { name: WAY.single })).toBeChecked();
    expect(screen.getByRole('heading', { level: 1, name: 'Yetkazish narxi' })).toBeInTheDocument();
    expect(await screen.findByText(new RegExp(`Yetkazish narxi: ${som('12 000')}`))).toHaveTextContent(`Eng kam buyurtma: ${som('30 000')}`);
    expect(screen.getByRole('link', { name: "Sozlamalarda o'zgartirish" })).toHaveAttribute('href', '/settings');
    expect(screen.queryByTestId('map')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Yangi hudud' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Saqlash' })).not.toBeInTheDocument();
  });

  it('a store with zones that never chose has them as before', async () => {
    open(makePricing({ mode: 'zones' }), { 'GET /api/v1/owner/delivery-zones': () => ok([makeZone()]) });
    expect(await screen.findByRole('radio', { name: WAY.zones })).toBeChecked();
    expect(await screen.findByRole('button', { name: 'Markaz hududini ochish' })).toBeInTheDocument();
    expect(screen.getByTestId('map')).toBeInTheDocument();
  });

  it('is changed only by saving, says the zones are kept, and can be taken back', async () => {
    const { typing, sent } = open(makePricing({ mode: 'zones' }), { 'GET /api/v1/owner/delivery-zones': () => ok([makeZone()]) });
    await typing.click(await screen.findByRole('radio', { name: WAY.single }));
    expect(screen.getByText("Chizilgan hududlar o'chib ketmaydi, faqat ishlatilmaydi.")).toBeInTheDocument();
    await typing.click(screen.getByRole('button', { name: 'Bekor qilish' }));
    expect(screen.getByRole('radio', { name: WAY.zones })).toBeChecked();
    expect(await sent()).toEqual([]);

    await typing.click(screen.getByRole('radio', { name: WAY.single }));
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Saqlandi. Yangi buyurtmalar shu narxda hisoblanadi.')).toBeInTheDocument();
    expect(await sent()).toEqual([{ mode: 'single' }]);
    expect(screen.queryByRole('button', { name: 'Saqlash' })).not.toBeInTheDocument();
  });
});

describe('the numbers by the kilometre', () => {
  const fill = async (typing: ReturnType<typeof userEvent.setup>, values: Record<string, string>) => {
    for (const [label, value] of Object.entries(values)) {
      await typing.clear(screen.getByLabelText(label));
      await typing.type(screen.getByLabelText(label), value);
    }
  };
  const FOUR = { "Boshlang'ich narx": '8 000', 'Shu narxga kiradigan masofa': '2,5', 'Keyingi har 1 km narxi': '1 500', "Eng ko'p narx": '30 000' };

  it('are asked for the first time, and saved together with the way', async () => {
    const { typing, sent, asked } = open(makePricing({ branches: [makePricingBranch({ tariff: null, table: null })] }));
    await typing.click(await screen.findByRole('radio', { name: WAY.distance }));
    expect(table().getByText("To'rtta raqamni yozing, narxlar shu yerda chiqadi.")).toBeInTheDocument();

    // Nothing is sent without them, and each says what is wrong
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(screen.getByText("Qizil yozuvli joylarni to'g'rilang.")).toBeInTheDocument();
    expect(screen.getAllByText('Son kiriting (masalan, 12000).')).toHaveLength(3);
    expect(await sent()).toEqual([]);

    await fill(typing, FOUR);
    expect(await table().findByText(som('9 000'))).toBeInTheDocument();
    // Asked when the typing paused, not for every key
    expect(asked()).toEqual([{ branch_id: '1', base_fee: '8000', included_km: '2.5', per_km_fee: '1500', max_fee: '30000' }]);
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Saqlandi. Yangi buyurtmalar shu narxda hisoblanadi.')).toBeInTheDocument();
    expect(await sent()).toEqual([{ mode: 'distance', branches: [{ branch_id: 1, base_fee: 8000, included_km: 2.5, per_km_fee: 1500, max_fee: 30000, free_delivery_from: null }] }]);
  });

  it('show the saved table, then the prices of what is typed, and never the old ones as the new', async () => {
    const { typing, asked } = open(makePricing(BY_KM));
    expect(await screen.findByLabelText("Boshlang'ich narx")).toHaveValue('8 000');
    expect(table().getByText(som('9 500'))).toBeInTheDocument();
    expect(asked()).toEqual([]);

    await fill(typing, { "Boshlang'ich narx": '20 000' });
    await waitFor(() => expect(table().getByText(som('21 000'))).toBeInTheDocument());
    expect(table().queryByText(som('9 500'))).not.toBeInTheDocument();

    await fill(typing, { "Boshlang'ich narx": '10 000' });
    expect(table().getByText(som('21 000')).closest('dl')).toHaveAttribute('aria-busy', 'true');
    await waitFor(() => expect(table().getByText(som('11 000')).closest('dl')).toHaveAttribute('aria-busy', 'false'));
  });

  it('say what is wrong with a number once the typing pauses', async () => {
    const { typing, asked } = open(makePricing(BY_KM));
    await screen.findByLabelText("Boshlang'ich narx");
    await fill(typing, { "Boshlang'ich narx": '8 200', "Eng ko'p narx": '7 000' });
    expect(await screen.findByText("500 so'mga bo'linadigan summa yozing (masalan 8 000 yoki 8 500).")).toBeInTheDocument();
    await fill(typing, { "Boshlang'ich narx": '8 000' });
    expect(await screen.findByText("Eng ko'p narx boshlang'ich narxdan kam bo'lmasin.")).toBeInTheDocument();
    expect(asked()).toEqual([]);
  });

  it('say what is beyond the radius of the branch, and where it is changed', async () => {
    open(makePricing(BY_KM));
    await screen.findByLabelText("Boshlang'ich narx");
    expect(table().getByText(`10${NBSP}km yo'l`).nextElementSibling).toHaveTextContent('Yetkazilmaydi');
    expect(table().getByText(new RegExp(`Yetkazish radiusi 5${NBSP}km`))).toBeInTheDocument();
    expect(table().getByRole('link', { name: "Filiallarda o'zgartirish" })).toHaveAttribute('href', '/branches');
  });

  it('of a branch without any are those of another one, until it gets its own', async () => {
    const second = makePricingBranch({ id: 2, name: 'Yunusobod', has_point: false, tariff: makeTariff({ own: false }) });
    const { typing, sent } = open(makePricing({ ...BY_KM, branches: [makePricingBranch(), second] }));
    const card = within(await screen.findByRole('group', { name: 'Yunusobod' }));
    expect(card.getByText(/«Markaz» filiali narxida ishlaydi\./)).toBeInTheDocument();
    expect(card.getByRole('note')).toHaveTextContent('Filial joyi xaritada belgilanmagan');
    expect(card.queryByRole('textbox')).not.toBeInTheDocument();
    expect(screen.getAllByRole('note')).toHaveLength(1); // the first branch has a point

    await typing.click(card.getByRole('button', { name: "Alohida narx qo'yish" }));
    // They start from the ones it went by
    expect(card.getByLabelText("Boshlang'ich narx")).toHaveValue('8 000');
    await typing.clear(card.getByLabelText("Boshlang'ich narx"));
    await typing.type(card.getByLabelText("Boshlang'ich narx"), '6 000');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(async () => expect(await sent()).toEqual([{ branches: [{ branch_id: 2, base_fee: 6000, included_km: 2, per_km_fee: 1500, max_fee: 30000, free_delivery_from: null }] }]));
  });

  it('of one branch are changed for all that go by them, with nothing more to say', async () => {
    const pricing = (base: string) =>
      makePricing({ ...BY_KM, branches: [makePricingBranch({ tariff: makeTariff({ base_fee: base }) }), makePricingBranch({ id: 2, name: 'Yunusobod', tariff: makeTariff({ base_fee: base, own: false }) })] });
    const { typing, sent } = open(pricing('8000.00'), { 'PUT /api/v1/owner/delivery-pricing': () => ok(pricing('9000.00')) });
    const other = within(await screen.findByRole('group', { name: 'Yunusobod' }));
    const words = screen.getByRole('group', { name: 'Yunusobod' }).textContent;
    await fill(typing, { "Boshlang'ich narx": '9 000' });
    expect(screen.getByRole('group', { name: 'Yunusobod' }).textContent).toBe(words);

    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Saqlash' })).not.toBeInTheDocument());
    expect((await sent())[0]).toMatchObject({ branches: [{ branch_id: 1, base_fee: 9000 }] });
    expect(other.getByText(/«Markaz» filiali narxida ishlaydi\./)).toBeInTheDocument();
    // Its own ones would start from the new numbers
    await typing.click(other.getByRole('button', { name: "Alohida narx qo'yish" }));
    expect(other.getByLabelText("Boshlang'ich narx")).toHaveValue('9 000');
  });

  it('are drawn again from the answer for every branch: a save may have given another one its own', async () => {
    const going = (id: number, name: string) => makePricingBranch({ id, name, tariff: makeTariff({ own: false, branch_id: 2 }) });
    const source = makePricingBranch({ id: 2, name: 'Markaz', tariff: makeTariff({ branch_id: 2 }) });
    const after = [
      makePricingBranch({ id: 1, name: 'Chilonzor', tariff: makeTariff({ base_fee: '6000.00' }) }),
      source,
      makePricingBranch({ id: 3, name: 'Yunusobod', tariff: makeTariff({ branch_id: 3 }) }),
    ];
    const { typing } = open(makePricing({ ...BY_KM, branches: [going(1, 'Chilonzor'), source, going(3, 'Yunusobod')] }), {
      'PUT /api/v1/owner/delivery-pricing': () => ok(makePricing({ ...BY_KM, branches: after })),
    });
    const first = within(await screen.findByRole('group', { name: 'Chilonzor' }));
    const third = within(screen.getByRole('group', { name: 'Yunusobod' }));
    await typing.click(first.getByRole('button', { name: "Alohida narx qo'yish" }));
    await typing.clear(first.getByLabelText("Boshlang'ich narx"));
    await typing.type(first.getByLabelText("Boshlang'ich narx"), '6 000');
    expect(third.getByText(/«Markaz» filiali narxida ishlaydi\./)).toBeInTheDocument();

    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await third.findByLabelText("Boshlang'ich narx")).toHaveValue('8 000');
    expect(first.getByLabelText("Boshlang'ich narx")).toHaveValue('6 000');
    expect(screen.queryByRole('button', { name: 'Saqlash' })).not.toBeInTheDocument();
  });

  it("show the server's refusal under the field of its branch, and lose nothing typed", async () => {
    const { typing } = open(makePricing(BY_KM), {
      'PUT /api/v1/owner/delivery-pricing': () => refusal('Xato', 422, { errors: { 'branches.0.per_km_fee': ['1 km narxi 99 999 999 dan oshmasin.'] } }),
    });
    await screen.findByLabelText("Boshlang'ich narx");
    await fill(typing, { 'Keyingi har 1 km narxi': '999999999' });
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('1 km narxi 99 999 999 dan oshmasin.')).toBeInTheDocument();
    expect(screen.getByLabelText('Keyingi har 1 km narxi')).toHaveValue('999999999');
  });

  it('warn that a courier paid by the delivery fee earns nothing on a free delivery', async () => {
    const warning = /bepul yetkazishda kuryerga ham 0 so'm yoziladi/;
    const { typing, calls } = open(makePricing(BY_KM), { 'GET /api/v1/dispatch/settings': () => ok({ pay_mode: 'delivery_fee' }) });
    await screen.findByLabelText("Boshlang'ich narx");
    expect(screen.queryByText(warning)).not.toBeInTheDocument();
    expect(calls.some((call) => call.url.endsWith('/dispatch/settings'))).toBe(false);
    await typing.type(screen.getByLabelText('Shu summadan yetkazish bepul'), '150 000');
    expect(await screen.findByText(warning)).toBeInTheDocument();
  });

  it('do not warn where the couriers are paid another way', async () => {
    const { calls } = open(makePricing({ ...BY_KM, branches: [makePricingBranch({ tariff: makeTariff({ free_delivery_from: '150000.00' }) })] }), { 'GET /api/v1/dispatch/settings': () => ok({ pay_mode: 'per_delivery' }) });
    expect(await screen.findByLabelText('Shu summadan yetkazish bepul')).toHaveValue('150 000');
    await waitFor(() => expect(calls.some((call) => call.url.endsWith('/dispatch/settings'))).toBe(true));
    expect(screen.queryByText(/kuryerga ham/)).not.toBeInTheDocument();
  });
});
