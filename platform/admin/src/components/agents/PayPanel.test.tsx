import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { AgentMonth, ListPayout } from '@/lib/api/agents';
import { DEFAULT_MAP_CONFIG } from '@/lib/map';
import { json, meBody, mockFetch, renderPage } from '@/test/helpers';
import { AgentsView } from './AgentsView';

vi.mock('./PlaceMap', () => ({ PlaceMap: () => null }));
vi.mock('next/navigation', () => import('@/test/navigation'));

// The server's own answers: backend tests hold the fixtures to it
const fixture = (name: string): { status: number; response: { data: Record<string, unknown>; message: string } } => JSON.parse(readFileSync(join(process.cwd(), `../../packages/api-spec/fixtures/agents/admin.${name}.json`), 'utf8'));
const say = (name: string) => () => {
  const { status, response } = fixture(name);
  return json(response, status);
};

const named = (...names: string[]) => names.map((name) => `admin.${name}`);
const SUPER = named('agents.view', 'agents.manage', 'finance.view', 'payouts.approve', 'system.manage', 'export');
const FINANCE = named('finance.view', 'payouts.approve', 'export');
const SALES = named('agents.view', 'agents.manage');
const VIEWER = named('agents.view', 'finance.view');

function setup(routes: Parameters<typeof mockFetch>[0] = {}, { permissions = SUPER, at = '/agents?tab=pay' } = {}) {
  window.history.replaceState(null, '', at);
  const mocks = mockFetch({
    'GET /auth/me': () => json(meBody({ permissions, agents: true })),
    'GET /agents': say('agents'),
    'GET /agent-disputes': say('agent_disputes'),
    'GET /agent-pay': say('agent_pay'),
    'GET /agent-pay/lists/88': say('agent_pay_list'),
    'GET /agent-pay/lists/80': say('agent_pay_list.paid'),
    'GET /agents/7/pay': say('agent_month'),
    'GET /agents/11/pay': say('agent_month.no_contract'),
    ...routes,
  });
  const view = renderPage(<AgentsView tiles={DEFAULT_MAP_CONFIG} />);
  return { ...mocks, view, user: userEvent.setup() };
}
const text = (element: HTMLElement) => element.textContent!.replace(/\u00a0/g, ' ');
const tile = (name: RegExp) => text(screen.getByRole('heading', { name }).parentElement!);
const row = (name: RegExp) => within(screen.getByRole('list', { name: "Agentlar bo'yicha" })).getByRole('button', { name });

beforeEach(() => {
  window.scrollTo = vi.fn();
});

describe("To'lov", () => {
  it('says what the next list would take and who gets what; an agent with two contracts has two rows', async () => {
    const { callsTo } = setup();
    expect(await screen.findByRole('heading', { name: "1–15 fevral uchun to'lov" })).toBeInTheDocument();
    expect(tile(/^Kartalarga/)).toBe("Kartalarga102 167 so'm27-fevral, 3 ta agent");
    expect(tile(/^Daromad solig'i, 7,77%/)).toContain("7 402 so'm");
    expect(tile(/^Ijtimoiy soliq, 8,88%/)).toContain("8 458 so'm");
    expect(tile(/^RIZQIMdan jami/)).toContain("118 027 so'm");
    const rows = within(screen.getByRole('list', { name: "Agentlar bo'yicha" })).getAllByRole('listitem').map(text);
    expect(rows).toHaveLength(4);
    expect(rows[1]).toBe("Sardor NamunayevFuqarolik-huquqiy shartnoma № NAMUNA-7Ochilgan joylar 1 ta, 7 777Foiz 26 542Kafolat farqi 0Tuzatish 1 300Jami 35 619Soliq 2 768Kartaga 32 851");
    expect(rows[2]).toContain('YaTT shartnomasi № NAMUNA-10/2');
    expect(callsTo('GET', '/agents/7/pay')).toHaveLength(0);
  });

  it('makes the list and opens it; the same press again is the same request', async () => {
    let times = 0;
    const { user, callsTo } = setup({ 'POST /agent-pay/lists': () => (++times === 1 ? json({ success: false, message: 'Xato' }, 503) : say('agent_pay_list_created')()) });
    await user.click(await screen.findByRole('button', { name: "Ro'yxat tuzish" }));
    await screen.findByText('Xato');
    await user.click(screen.getByRole('button', { name: "Ro'yxat tuzish" }));
    const id = String(fixture('agent_pay_list_created').response.data.id);
    await waitFor(() => expect(window.location.search).toBe(`?tab=pay&list=${id}`));
    const [first, second] = callsTo('POST', '/agent-pay/lists').map((call) => call.headers.get('Idempotency-Key'));
    expect(first).toBeTruthy();
    expect(second).toBe(first);
  });

  it('leads to the list somebody else has just made', async () => {
    const { user } = setup({ 'POST /agent-pay/lists': () => json({ success: false, message: "Ro'yxat bor.", code: 'list_exists', data: { reason: 'list_exists', list_id: 88 } }, 409) });
    await user.click(await screen.findByRole('button', { name: "Ro'yxat tuzish" }));
    await user.click(await screen.findByRole('button', { name: "Shu ro'yxatni ochish" }));
    expect(window.location.search).toBe('?tab=pay&list=88');
    expect(await screen.findByText(/^Tuzdi: Moliya Namunayeva/)).toBeInTheDocument();
  });

  it.each([
    ['period_open', "Bu davr hali tugamagan. Ro'yxat davr tugagandan keyin tuziladi."],
    ['nothing_to_pay', "Bu davr uchun to'lanadigan haq yo'q."],
  ])('says why no list can be made: %s', async (state, words) => {
    setup({ 'GET /agent-pay': say(`agent_pay.${state}`) });
    expect(await screen.findByText(words)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "Ro'yxat tuzish" })).not.toBeInTheDocument();
  });

  it('shows no number of what is not set, and leads to the settings', async () => {
    const { view } = setup({ 'GET /agent-pay': say('agent_pay.payday_unset'), 'GET /agent-disputes': say('agent_disputes.empty') });
    expect(await screen.findByText("To'lov kunlari kiritilmagan. Ro'yxat tuzib bo'lmaydi.")).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Sozlamalarga' })).toHaveAttribute('href', '/system?tab=settings');
    expect(await screen.findByText("E'tiroz yo'q")).toBeInTheDocument();
    expect(text(view.container)).not.toContain("so'm");
  });

  it('without the tax says what is earned, not what goes to the cards', async () => {
    setup({ 'GET /agent-pay': say('agent_pay.tax_unset') });
    expect(await screen.findByText("Soliq foizlari kiritilmagan. Ro'yxat tuzib bo'lmaydi.")).toBeInTheDocument();
    expect(tile(/^Jami haq/)).toContain("109 569 so'm");
    expect(screen.queryByRole('heading', { name: /^Kartalarga/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "Ro'yxat tuzish" })).not.toBeInTheDocument();
  });

  it('does not say "no list" beside the button that makes one', async () => {
    const { response } = fixture('agent_pay');
    setup({ 'GET /agent-pay': () => json({ ...response, data: { ...response.data, unset: { payday: false, tax: true } } }) });
    expect(await screen.findByText('Soliq foizlari kiritilmagan.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: "Ro'yxat tuzish" })).toBeEnabled();
  });

  it('names who owes and what was paid for orders given back, and leads to a correction', async () => {
    const { user, view, callsTo } = setup({ 'POST /agents/7/pay/corrections': say('agent_corrected.minus') });
    expect(await screen.findByText(/^Nargiza Namunayeva: 1\s111\sso'm$/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Nargiza/ })).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /^Bekzod Namunayev: 2\s222\sso'm$/ }));
    expect(screen.getByLabelText('Nima qilinadi')).toHaveValue('minus');
    expect(screen.getByRole('dialog', { name: 'Tuzatish: Bekzod Namunayev' })).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Yopish' }));
    await user.click(screen.getByRole('button', { name: 'Sardor Namunayev, Namuna choyxonasi: 44 ta mijozdan 39 tasi qolgan' }));
    await user.type(screen.getByLabelText("Summa, so'm"), '4444');
    await user.type(screen.getByLabelText('Sabab'), 'Buyurtmalar qaytarilgan');
    await user.click(screen.getByRole('button', { name: 'Tuzatishni yozish' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(callsTo('POST', '/agents/7/pay/corrections')[0]!.body).toMatchObject({ amount: '-4444', place_uuid: '0198c0de-0000-4000-8000-000000000032' });
    view.unmount();
    setup({}, { permissions: VIEWER });
    await screen.findByText(/^Bekzod Namunayev: 2/);
    expect(screen.queryByRole('button', { name: /Bekzod|Sardor Namunayev, Namuna/ })).not.toBeInTheDocument();
  });

  it('says that a list is being made already', async () => {
    const { user } = setup({ 'POST /agent-pay/lists': say('agent_pay_list_created.409.list_being_made') });
    await user.click(await screen.findByRole('button', { name: "Ro'yxat tuzish" }));
    expect(await screen.findByText("Ro'yxat tuzilyapti, bir daqiqadan keyin qarang.")).toBeInTheDocument();
  });

  it('leads from who has no contract to typing one', async () => {
    const { user, callsTo } = setup({ 'POST /agents/11/contracts': say('agent_contract_added') });
    await user.click(await screen.findByRole('button', { name: 'Kamola Namunayeva' }));
    expect(screen.getByRole('button', { name: 'Bekzod Namunayev, 24-fevraldan boshlanadi' })).toBeInTheDocument();
    await user.click(await screen.findByRole('button', { name: 'Yangi shartnoma' }));
    const form = screen.getByRole('dialog', { name: 'Yangi shartnoma' });
    await user.selectOptions(within(form).getByLabelText('Turi'), 'YaTT shartnomasi');
    await user.type(within(form).getByLabelText('Raqami'), 'NAMUNA-11');
    await user.type(within(form).getByLabelText('Boshlanadi'), '2027-02-20');
    await user.click(within(form).getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Shartnoma saqlandi.')).toBeInTheDocument();
    expect(callsTo('POST', '/agents/11/contracts')[0]!.body).toEqual({ kind: 'yatt', number: 'NAMUNA-11', starts_on: '2027-02-20', ends_on: null });
  });
});

describe('a list', () => {
  const at = '/agents?tab=pay&list=88';

  it('opens from its address; a row opens what it is made of', async () => {
    const { user } = setup({}, { at });
    expect(await screen.findByRole('heading', { name: "1–15 fevral uchun to'lov" })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: "E'tirozlar" })).not.toBeInTheDocument();
    await user.click(row(/^Dilshod.*NAMUNA-10\/2/));
    const opened = text(screen.getByRole('list', { name: 'Ochilgan joylar' }));
    expect(opened).toContain("Namuna lavashxonasi10-fevral44 ta mijoz sanalgan21 ta buyurtma sanalmagan: mijozi yoki manzili takror1 ta buyurtma sanalmagan: RIZQIM yoki restoran odamlariniki16 ta mijoz boshqa agent joyida ham sanalgan");
    expect(opened).toContain('Restoranning RIZQIMga qarzi chegaradan oshgan');
    expect(text(screen.getByRole('list', { name: "Buyurtmalardan, joylar bo'yicha" }))).toBe("Namuna lavashxonasi26 ta buyurtma, 23 ta mijozRestoranning RIZQIMga qarzi: 61 700 so'm6 543 so'm");
    // What is as it should be is not said
    expect(opened).not.toContain('yonma-yon');
    expect(screen.queryByText(/^Shartnoma boshlanishi/)).not.toBeInTheDocument();
    expect(screen.queryByRole('list', { name: "Boshqa agentdan o'tgan joylar" })).not.toBeInTheDocument();
    expect(opened).not.toContain('keyin qaytarilgan');
    await user.click(row(/^Sardor/));
    expect(screen.getByText('3 tasining buyurtmasi keyin qaytarilgan, 41 tasi qolgan')).toBeInTheDocument();
    await user.click(row(/^Jasur/));
    expect(text(screen.getByRole('list', { name: 'Kafolat farqi' }))).toBe("Yanvar: 8 ta joy ochgan7 tasida hali sanaladigan buyurtma yo'q54 321 so'm");
    expect(text(screen.getByRole('list', { name: 'Tuzatishlar' }))).toBe("Ikkita buyurtma bekor bo'lgan, haqi qaytarib olindi.2-fevral, Namuna qahvaxonasi, Ofis Namunayeva-3 333 so'm");
    expect(text(screen.getByText(/^Shartnoma boshlanishi/))).toMatch(/^Shartnoma boshlanishi: 11-yanvar 2027\. Keyin kiritilgan: 14-yan, \d\d:20, Ofis Namunayeva$/);
    expect(text(screen.getByRole('list', { name: "Boshqa agentdan o'tgan joylar" }))).toMatch(/^Namuna qahvaxonasi3-fev, \d\d:15\. Oldingi agent: Nodir Namunayev\. Ko'chirgan: Ofis Namunayeva$/);
    await user.click(screen.getByRole('button', { name: "To'lovga qaytish" }));
    expect(window.location.search).toBe('?tab=pay');
    expect(await screen.findByRole('button', { name: "Ro'yxat tuzish" })).toBeInTheDocument();
  });

  it('says of near customers and a debt over its limit; one customer an order is nothing to say', async () => {
    const body = fixture('agent_pay_list').response;
    const payout = (body.data.payouts as ListPayout[]).find(({ id }) => id === 903)!;
    payout.entries[0]!.marks!.near = 5;
    Object.assign(payout.shares[0]!, { customers: payout.shares[0]!.orders, debt_over_limit: true });
    const { user } = setup({ 'GET /agent-pay/lists/88': () => json(body) }, { at });
    await user.click(await screen.findByRole('button', { name: /^Dilshod.*NAMUNA-10\/2/ }));
    expect(screen.getByText('5 ta mijoz bir uyda yoki yonma-yon manzilda')).toBeInTheDocument();
    expect(text(screen.getByRole('list', { name: "Buyurtmalardan, joylar bo'yicha" }))).toBe("Namuna lavashxonasi26 ta buyurtmaRestoranning RIZQIMga qarzi: 61 700 so'm, chegaradan oshgan6 543 so'm");
  });

  it('is not approved by whom it pays: the answer says it, and so does the page if it only comes out then', async () => {
    const own = fixture('agent_pay_list_approved.403.own_pay');
    const { user } = setup({ 'POST /agent-pay/lists/88/approve': say('agent_pay_list_approved.403.own_pay') }, { at });
    await user.click(await screen.findByRole('button', { name: 'Tasdiqlash' }));
    expect(await screen.findByText(own.response.message)).toBeInTheDocument();
  });

  it('is approved by who may', async () => {
    const { user, callsTo } = setup({ 'POST /agent-pay/lists/88/approve': say('agent_pay_list_approved') }, { at });
    await user.click(await screen.findByRole('button', { name: 'Tasdiqlash' }));
    expect(await screen.findByText(fixture('agent_pay_list_approved').response.message)).toBeInTheDocument();
    expect(callsTo('POST', '/agent-pay/lists/88/approve')[0]!.headers.get('Idempotency-Key')).toBeTruthy();
  });

  it.each([['own'], ['own_correction'], ['not_superadmin']])('says why this person cannot approve it, and lets them reject it: %s', async (state) => {
    const { user, callsTo } = setup({ 'GET /agent-pay/lists/88': say(`agent_pay_list.${state}`), 'POST /agent-pay/lists/88/reject': say('agent_pay_list_rejected') }, { at });
    const why = fixture(`agent_pay_list.${state}`).response.data.approve_why_not as { text: string };
    expect(await screen.findByText(why.text)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Tasdiqlash' })).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Rad etish' }));
    const dialog = screen.getByRole('dialog', { name: 'Rad etish' });
    await user.type(within(dialog).getByLabelText('Sabab'), 'Tekshirish kerak');
    await user.click(within(dialog).getByRole('button', { name: 'Rad etish' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(callsTo('POST', '/agent-pay/lists/88/reject')[0]!.body).toEqual({ reason: 'Tekshirish kerak' });
  });

  it('marks one contract of an agent as paid, by the payout and not by the agent', async () => {
    const { user, callsTo } = setup({ 'GET /agent-pay/lists/88': say('agent_pay_list.approved'), 'POST /agent-pay/lists/88/paid': say('agent_pay_list_paid') }, { at });
    await user.click(await screen.findByRole('button', { name: /^Dilshod.*NAMUNA-10\/2/ }));
    await user.click(screen.getByRole('button', { name: "To'landi: Dilshod Namunayev" }));
    const dialog = screen.getByRole('dialog', { name: /^Dilshod Namunayev: 14\s320\sso'm/ });
    await user.type(within(dialog).getByLabelText("O'tkazma raqami"), 'NAMUNA-701');
    await user.click(within(dialog).getByRole('button', { name: "To'landi" }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(callsTo('POST', '/agent-pay/lists/88/paid')[0]!.body).toEqual({ payout_id: 903, way: 'card', ref: 'NAMUNA-701' });
  });

  it('shows who is paid already, and what a rejected one says', async () => {
    const { response } = fixture('agent_pay_list.part_paid');
    const payouts = (response.data.payouts as ListPayout[]).map((one) => (one.paid ? { ...one, paid: { ...one.paid, ref: `№ ${one.paid.ref}` } } : one));
    const { user, view } = setup({ 'GET /agent-pay/lists/88': () => json({ ...response, data: { ...response.data, payouts } }) }, { at });
    await user.click(await screen.findByRole('button', { name: /^Jasur.*To'landi$/ }));
    expect(screen.getByText(/^Kartaga, № NAMUNA-700\. Moliya Namunayeva/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^To'landi: Jasur/ })).not.toBeInTheDocument();
    view.unmount();
    setup({ 'GET /agent-pay/lists/88': say('agent_pay_list.rejected') }, { at });
    expect(await screen.findByText(/^Rad etdi: Rahbar Namunayev.*ochilgan joyini tekshirish kerak\./)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Tasdiqlash|Rad etish|Excel/ })).not.toBeInTheDocument();
  });
});

describe('who sees what of the pay', () => {
  it('who only pays: the pay alone, and the agents are never asked for', async () => {
    const { callsTo } = setup({}, { permissions: FINANCE, at: '/agents' });
    expect(await screen.findByRole('button', { name: "Ro'yxat tuzish" })).toBeInTheDocument();
    expect(screen.getAllByRole('tab').map((tab) => tab.textContent)).toEqual(["To'lov"]);
    expect(screen.queryByRole('heading', { name: "E'tirozlar" })).not.toBeInTheDocument();
    expect(callsTo('GET', '/agents')).toHaveLength(0);
    expect(callsTo('GET', '/agent-disputes')).toHaveLength(0);
  });

  it('who only pays writes a correction from the row of an agent, before the list and in it', async () => {
    const { user, callsTo } = setup({ 'GET /agents/9/pay': say('agent_month'), 'POST /agents/9/pay/corrections': say('agent_corrected.403.only_superadmin'), 'POST /agents/7/pay/corrections': say('agent_corrected') }, { permissions: FINANCE });
    await user.click(await screen.findByRole('button', { name: /^Jasur/ }));
    expect(screen.getByText(/^Shartnoma boshlanishi: 11-yanvar 2027/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Tuzatish: Jasur Namunayev' }));
    await user.type(screen.getByLabelText("Summa, so'm"), '4444');
    await user.type(screen.getByLabelText('Sabab'), 'Tekshirilmoqda');
    await user.click(screen.getByRole('button', { name: 'Tuzatishni yozish' }));
    expect(await screen.findByText(fixture('agent_corrected.403.only_superadmin').response.message)).toBeInTheDocument();
    expect(callsTo('POST', '/agents/9/pay/corrections')[0]!.body).toMatchObject({ amount: '4444', dispute_uuid: null });
    await user.click(screen.getByRole('button', { name: 'Yopish' }));

    await user.click(screen.getByRole('button', { name: /^16–31 yanvar/ }));
    await user.click(await screen.findByRole('button', { name: /^Sardor/ }));
    await user.click(screen.getByRole('button', { name: 'Tuzatish: Sardor Namunayev' }));
    await user.type(screen.getByLabelText("Summa, so'm"), '4444');
    await user.type(screen.getByLabelText('Sabab'), 'Tekshirilmoqda');
    await user.click(screen.getByRole('button', { name: 'Tuzatishni yozish' }));
    expect(await screen.findByText('Tuzatish yozildi.')).toBeInTheDocument();
  });

  it('who does not see the pay: the disputes in its place, with no correction', async () => {
    const { user, callsTo } = setup({}, { permissions: SALES });
    await user.click(await screen.findByRole('button', { name: /^Dilshod/ }));
    expect(screen.getByRole('tab', { name: "E'tirozlar (2)" })).toBeInTheDocument();
    expect(within(screen.getByRole('dialog')).queryByRole('button', { name: 'Tuzatish' })).not.toBeInTheDocument();
    expect(callsTo('GET', '/agent-pay')).toHaveLength(0);
  });

  it('who only looks: no button that changes anything', async () => {
    const { user } = setup({}, { permissions: VIEWER });
    expect(await screen.findByText("Davr tugadi. Ro'yxat hali tuzilmagan.")).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Ro'yxat tuzish|Kamola|Jasur/ })).not.toBeInTheDocument();
    await user.click(await screen.findByRole('button', { name: /^Dilshod.*Ochilgan joy haqi yozilmagan/ }));
    expect(screen.queryByLabelText('Javob')).not.toBeInTheDocument();
  });
});

describe("E'tirozlar", () => {
  it('a late one is corrected and then answered; what is typed stays meanwhile', async () => {
    const uuid = '0198c0de-0000-4000-8000-000000000061';
    const { user, callsTo } = setup({ 'POST /agents/7/pay/corrections': say('agent_corrected'), [`POST /agent-disputes/${uuid}/answer`]: say('agent_dispute_answered') });
    const list = await screen.findByRole('list', { name: "E'tirozlar" });
    expect(within(list).getAllByRole('button').map((one) => text(one).match(/Kechikdi|Javob kutmoqda|Javob berilgan/)![0])).toEqual(['Kechikdi', 'Javob kutmoqda', 'Javob berilgan', 'Javob berilgan']);
    await user.click(within(list).getByRole('button', { name: /^Sardor.*Buyurtma kam yozilgan/ }));
    await user.type(screen.getByLabelText('Javob'), 'Tekshirdik');
    await user.click(screen.getByRole('button', { name: 'Tuzatish' }));
    const correct = screen.getByRole('dialog', { name: 'Tuzatish: Sardor Namunayev' });
    expect(within(correct).getByLabelText('Joy')).toHaveDisplayValue('Namuna kafesi');
    await user.type(within(correct).getByLabelText("Summa, so'm"), '2 500');
    await user.type(within(correct).getByLabelText('Sabab'), 'Uchta buyurtma');
    await user.click(within(correct).getByRole('button', { name: 'Tuzatishni yozish' }));
    expect(await screen.findByLabelText('Javob')).toHaveValue('Tekshirdik');
    expect(callsTo('POST', '/agents/7/pay/corrections')[0]!.body).toEqual({ amount: '2500', reason: 'Uchta buyurtma', place_uuid: '0198c0de-0000-4000-8000-000000000033', dispute_uuid: uuid });
    await user.click(screen.getByRole('button', { name: 'Javob berish' }));
    expect(await screen.findByText('Javob yuborildi.')).toBeInTheDocument();
    expect(callsTo('POST', `/agent-disputes/${uuid}/answer`)[0]!.body).toEqual({ answer: 'Tekshirdik' });
  });
});

describe("an agent's own pay", () => {
  const open = async (button: string, options = {}) => {
    const mocks = setup(options, { at: '/agents' });
    await mocks.user.click(await screen.findByRole('button', { name: /^Sardor/ }));
    await mocks.user.click(screen.getByRole('button', { name: button }));
    return mocks;
  };

  it('is the month as the agent sees it; a sum is taken off with a minus', async () => {
    const { user, callsTo } = await open('Haqi', { 'POST /agents/7/pay/corrections': say('agent_corrected.minus') });
    const dialog = screen.getByRole('dialog', { name: 'Haqi: Sardor Namunayev' });
    expect(await within(dialog).findByText('1–20 fevral: jami')).toBeInTheDocument();
    expect(text(dialog)).toContain("27-fevralda to'lanadi32 851 so'm");
    expect(text(dialog)).toContain("6-fevral, 31-yanvargacha yozilgan haq uchun, 7 770 so'm soliq ushlangan92 229 so'm");
    expect(text(dialog)).not.toContain('qarzi');
    expect(text(dialog)).toContain("Kafolat: kamida 99 999 so'mJoy ochish: 2 / 8");
    expect(text(dialog)).toContain("Namuna somsaxonasi11 ta buyurtma, 9 / 44 mijoz, muddat tugagan1 111 so'm");
    await user.click(within(dialog).getByRole('button', { name: 'Tuzatish' }));
    await user.selectOptions(screen.getByLabelText('Nima qilinadi'), 'Haqidan ayiriladi');
    await user.type(screen.getByLabelText("Summa, so'm"), '7777');
    await user.type(screen.getByLabelText('Sabab'), 'Tekshirilmoqda');
    await user.click(screen.getByRole('button', { name: 'Tuzatishni yozish' }));
    expect(await screen.findByText('Tuzatish yozildi.')).toBeInTheDocument();
    expect(callsTo('POST', '/agents/7/pay/corrections')[0]!.body).toMatchObject({ amount: '-7777', place_uuid: null, dispute_uuid: null });
  });

  it('says of a pay-day that has passed, and of what is owed from before', async () => {
    const { response } = fixture('agent_month');
    const pay = response.data.pay as AgentMonth['pay'];
    await open('Haqi', { 'GET /agents/7/pay': () => json({ ...response, data: { ...response.data, pay: { ...pay, debt: '321.00', next: { ...pay.next, late: true, pays_on: '2027-02-06' } } } }) });
    const dialog = screen.getByRole('dialog', { name: 'Haqi: Sardor Namunayev' });
    expect(await within(dialog).findByText("6-fevralda to'lanishi kerak edi, hali to'lanmagan")).toBeInTheDocument();
    expect(text(dialog)).toContain("Oldingi oylardan qarzi, to'lovdan ayiriladi321 so'm");
  });

  it('a contract that has paid keeps its kind and number; its end is changed', async () => {
    const { user, callsTo } = await open('Shartnoma', { 'PUT /agents/7/contracts/302': say('agent_contract_changed') });
    await user.click(await screen.findByRole('button', { name: "O'zgartirish: № NAMUNA-7" }));
    expect(screen.getByLabelText('Turi')).toBeDisabled();
    expect(screen.getByLabelText('Raqami')).toBeDisabled();
    expect(screen.queryByRole('button', { name: 'Shartnomani bekor qilish' })).not.toBeInTheDocument();
    await user.clear(screen.getByLabelText('Tugaydi'));
    await user.type(screen.getByLabelText('Tugaydi'), '2027-03-31');
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Shartnoma saqlandi.')).toBeInTheDocument();
    expect(callsTo('PUT', '/agents/7/contracts/302')[0]!.body).toEqual({ kind: 'gpx', number: 'NAMUNA-7', starts_on: '2027-01-04', ends_on: '2027-03-31' });
  });

  it('a contract nothing was earned by is cancelled after a second press', async () => {
    const month = fixture('agent_month').response;
    const contracts = fixture('agent_contract_changed').response.data.contracts;
    const { user, callsTo } = await open('Shartnoma', { 'GET /agents/7/pay': () => json({ ...month, data: { ...month.data, contracts } }), 'PUT /agents/7/contracts/305': say('agent_contract_changed.cancelled') });
    await user.click(await screen.findByRole('button', { name: "O'zgartirish: № NAMUNA-7/2" }));
    await user.click(screen.getByRole('button', { name: 'Shartnomani bekor qilish' }));
    expect(callsTo('PUT', '/agents/7/contracts/305')).toHaveLength(0);
    await user.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Shartnomani bekor qilish' }));
    expect(await screen.findByText('Shartnoma bekor qilindi.')).toBeInTheDocument();
    expect(callsTo('PUT', '/agents/7/contracts/305')[0]!.body).toMatchObject({ number: 'NAMUNA-7/2', cancel: true });
  });
});
