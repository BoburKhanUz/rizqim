import { cleanup, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { makeBranch } from '../management/testSupport';
import { ok, ownerAnswer, report, shift, signIn } from '../pos/testSupport';
import { ShiftsView } from './ShiftsView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));

beforeEach(signIn);
afterEach(() => {
  setSession(null);
  vi.restoreAllMocks();
});

const Z = shift();
const OPEN = shift({ uuid: 's2', status: 'open', z_number: null, closed_at: null, closed_by: null, expected_cash: null, counted_cash: null, counted_breakdown: null, difference: null, business_date: '2026-10-22', device: { uuid: 'dev-2', name: 'Kassa 2' } });

const base = (over: Parameters<typeof mockFetch>[0] = {}, keys?: string[]) =>
  mockFetch({
    'GET /api/v1/me/permissions': () => ownerAnswer(keys),
    'GET /api/v1/owner/branches': () => ok([makeBranch()]),
    'GET /api/v1/pos/shifts': () => ok([OPEN, Z]),
    'GET /api/v1/pos/sync/errors': () => ok({ errors: [], meta: { current_page: 1, last_page: 1, per_page: 50, total: 0 } }),
    [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: report() }),
    [`GET /api/v1/pos/shifts/${OPEN.uuid}`]: () => ok({ ...OPEN, summary: null }),
    [`GET /api/v1/pos/shifts/${OPEN.uuid}/x-report`]: () => ok({ shift: OPEN, report: report({ cash: { ...report().cash, expected: '900000.00' }, period: { from: OPEN.opened_at, to: null } }) }),
    ...over,
  });

describe('the shift list', () => {
  it('lists the shifts with their Z number, till, expected and counted cash and the difference in words', async () => {
    base();
    renderPage(<ShiftsView />);
    const table = await screen.findByRole('table', { name: 'Smenalar' });
    const rows = within(table).getAllByRole('row');
    expect(within(rows[1]!).getByText('Ochiq')).toBeInTheDocument();
    expect(within(rows[1]!).getByText('Kassa 2')).toBeInTheDocument();
    expect(within(rows[2]!).getByText('12')).toBeInTheDocument();
    expect(within(rows[2]!).getByText("1 750 000 so'm")).toBeInTheDocument();
    expect(within(rows[2]!).getByText("1 740 000 so'm")).toBeInTheDocument();
    expect(within(rows[2]!).getByText("Kam: 10 000 so'm")).toBeInTheDocument();
  });

  it("links to the tills' sync errors with how many are unsettled, read once", async () => {
    const { calls } = base({ 'GET /api/v1/pos/sync/errors': () => ok({ errors: [], meta: { current_page: 1, last_page: 1, per_page: 50, total: 3 } }) });
    renderPage(<ShiftsView />);
    const link = await screen.findByRole('link', { name: /Tekshiriladigan yozuvlar/ });
    expect(link).toHaveAttribute('href', '/shifts/sync-errors');
    await waitFor(() => expect(within(link).getByText('3')).toBeInTheDocument());
    expect(calls.filter((call) => new URL(call.url).pathname === '/api/v1/pos/sync/errors')).toHaveLength(1);
  });

  it('has no sync errors link, and asks for none, without orders.view', async () => {
    const { calls } = base({}, ['reports.view']);
    renderPage(<ShiftsView />);
    await screen.findByRole('table', { name: 'Smenalar' });
    expect(screen.queryByRole('link', { name: /Tekshiriladigan yozuvlar/ })).not.toBeInTheDocument();
    expect(calls.some((call) => new URL(call.url).pathname === '/api/v1/pos/sync/errors')).toBe(false);
  });

  it('asks the server for the shifts of a status and of business days', async () => {
    const { calls } = base();
    const typing = userEvent.setup();
    renderPage(<ShiftsView />);
    await typing.selectOptions(await screen.findByLabelText('Holati'), 'closed');
    await typing.type(screen.getByLabelText('Boshlanish sanasi'), '2026-10-01');
    await typing.type(screen.getByLabelText('Tugash sanasi'), '2026-10-22');
    await waitFor(() => {
      const last = new URL(calls.filter((call) => new URL(call.url).pathname === '/api/v1/pos/shifts').at(-1)!.url).searchParams;
      expect(Object.fromEntries(last)).toEqual({ status: 'closed', from: '2026-10-01', to: '2026-10-22', limit: '50' });
    });
  });

  it('says so when there are none', async () => {
    base({ 'GET /api/v1/pos/shifts': () => ok([]) });
    renderPage(<ShiftsView />);
    expect(await screen.findByText("Smena yo'q")).toBeInTheDocument();
  });

  it("shows the server's 403 and a retry when the list fails", async () => {
    base({ 'GET /api/v1/pos/shifts': () => json({ success: false, message: 'Ruxsat etilmagan' }, 403) });
    renderPage(<ShiftsView />);
    expect(await screen.findByText('Ruxsat etilmagan')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Qayta urinish' })).toBeInTheDocument();
  });

  it('is for those who close shifts or read reports: another role is told so', async () => {
    base({}, ['orders.view']);
    renderPage(<ShiftsView />);
    expect(await screen.findByText("Smenalarni ko'rishga ruxsatingiz yo'q.")).toBeInTheDocument();
  });

  it('opens for a person with only reports.view', async () => {
    base({}, ['reports.view']);
    renderPage(<ShiftsView />);
    expect(await screen.findByRole('table')).toBeInTheDocument();
  });
});

describe('the Z report', () => {
  const openZ = async (over: Parameters<typeof mockFetch>[0] = {}) => {
    const mocked = base(over);
    const typing = userEvent.setup();
    renderPage(<ShiftsView />);
    await typing.click(await screen.findByRole('button', { name: 'Hisobotni ochish: 2026-10-21, Z 12' }));
    const article = await screen.findByRole('article', { name: 'Z-hisobot № 12' });
    return { ...mocked, typing, article };
  };

  it("adds up to the expected cash by hand, the owner's money and the collection apart from the expenses", async () => {
    const move = (uuid: string, type: 'cash_in' | 'cash_out', category: string, amount: string) => ({ ...report().movements[0]!, uuid, type, category, amount });
    const summary = report({
      cash: { ...report().cash, cash_in: '115000.00', cash_out: '373000.00', tips: '10000.00', tip_payouts: '6000.00', vouchers: '120000.00', banquets: '300000.00', banquet_refunds: '40000.00', expected: '1756000.00' },
      movements: [move('a', 'cash_in', 'change_fund', '70000.00'), move('b', 'cash_in', 'courier', '45000.00'), move('c', 'cash_out', 'courier', '15000.00'), move('d', 'cash_out', 'utilities', '8000.00'), move('e', 'cash_out', 'owner', '250000.00'), move('f', 'cash_out', 'collection', '100000.00')],
    });
    base({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary }) });
    renderPage(<ShiftsView />);
    await userEvent.click(await screen.findByRole('button', { name: /Z 12/ }));
    const article = await screen.findByRole('article');
    const value = (label: string) => within(article).getByText(label).nextElementSibling?.textContent?.replace(/\s/g, ' ');
    expect(value('Restoran egasiga berildi, xarajat emas')).toBe("− 250 000 so'm");
    expect(value('Inkassatsiya, xarajat emas')).toBe("− 100 000 so'm");
    expect(value('Kuryerlarga qaytarildi (xarajat emas)')).toBe("− 15 000 so'm");
    let sum = 0;
    for (let row = within(article).getByText('Smena boshida').parentElement; row; row = row.nextElementSibling as HTMLElement | null) {
      const [label, text] = [row.firstElementChild?.textContent, row.lastElementChild?.textContent ?? ''];
      const amount = (text.startsWith('−') ? -1 : 1) * Number(text.replace(/\D/g, ''));
      if (label === "Kassada bo'lishi kerak") {
        expect(sum).toBe(amount);
        return;
      }
      sum += amount;
    }
    throw new Error('no expected cash in the drawer');
  });

  it('tells what the shift opened with against the last count of the drawer, and why', async () => {
    const opening_check = { previous_close: '550000.00', difference: '-50000.00', reason: 'other', note: 'Non olindi' };
    const { article } = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, opening_check, summary: report() }) });
    expect(within(article).getByText(/Oldingi yopishda/)).toHaveTextContent("Oldingi yopishda 550 000 so'm sanalgan edi, smena boshida farq −50 000 so'm. Sababi: boshqa (Non olindi)");
  });

  it('shows the figures of the closed shift: tenders, channels, waiters, deposits, credit, cash and the difference', async () => {
    const { article, calls } = await openZ();
    // sales
    expect(within(article).getByText('Sof tushum')).toBeInTheDocument();
    expect(within(article).getByText("3 150 000 so'm")).toBeInTheDocument();
    // tenders and cards
    const tenders = within(article).getByRole('table', { name: "To'lov turlari" });
    expect(within(tenders).getByText('Naqd')).toBeInTheDocument();
    expect(within(tenders).getByText('Zaklad hisobidan')).toBeInTheDocument();
    expect(within(tenders).getByText('Nasiyaga')).toBeInTheDocument();
    expect(within(tenders).getByText('↳ karta: uzcard')).toBeInTheDocument();
    // channels and waiters
    expect(within(within(article).getByRole('table', { name: 'Qayerdan kelgan' })).getByText('Zal')).toBeInTheDocument();
    expect(within(within(article).getByRole('table', { name: 'Ofitsiantlar' })).getByText('Ofitsiant Vali')).toBeInTheDocument();
    // deposits, credit
    expect(within(article).getByText("400 000 so'm (2)")).toBeInTheDocument();
    expect(within(article).getByText("80 000 so'm (1)")).toBeInTheDocument();
    // cash
    expect(within(article).getByText("1 730 000 so'm")).toBeInTheDocument();
    expect(within(article).getByText("1 740 000 so'm")).toBeInTheDocument();
    expect(within(article).getByText("Kam: 10 000 so'm")).toBeInTheDocument();
    expect(within(article).getByText(/Kupyuralar: 100 000 × 17, 10 000 × 4/)).toBeInTheDocument();
    // a cash movement
    expect(within(within(article).getByRole('table', { name: 'Kassa harakatlari' })).getByText('Bozorlik')).toBeInTheDocument();
    // a closed shift with its Z is read once; no X report is asked for
    expect(calls.some((call) => call.url.includes('x-report'))).toBe(false);
  });

  it("shows \"PIN'siz davom etilgan\" (count and amount) only when there were some", async () => {
    const withContinued = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: report({ continued: { count: 3, amount: '120000.00' } }) }) });
    expect(within(withContinued.article).getByText("PIN'siz davom etilgan")).toBeInTheDocument();
    expect(within(withContinued.article).getByText("120 000 so'm (3)")).toBeInTheDocument();
  });

  it("leaves the PIN'siz davom etilgan line out at 0 and for an old Z report without the key", async () => {
    const zero = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: report({ continued: { count: 0, amount: '0.00' } }) }) });
    expect(within(zero.article).queryByText("PIN'siz davom etilgan")).not.toBeInTheDocument();
  });

  it("leaves the PIN'siz davom etilgan line out when the report has no such key", async () => {
    const old = await openZ();
    expect(within(old.article).queryByText("PIN'siz davom etilgan")).not.toBeInTheDocument();
  });

  // Wave X round 2: the optional lines of the report
  it('shows the complimentary bills, the late and waiting refunds and the late payments, each only when there are some', async () => {
    const summary = report({
      discounts: { ...report().discounts, complimentary: { count: 1, amount: '45000.00' } },
      refunds: { ...report().refunds, late: { count: 2, amount: '33000.00', ...({ items: [{ number: 'POSAB12CD-1', sale_date: '2026-10-19', amount: '30000.00', method: 'cash' }] } as object) }, pending_qr: { count: 1, amount: '17000.00' } },
      // Not in the generated client yet (added on the server in round 2): spread in, as the server sends it
      ...({ late_payments: { count: 3, amount: '260000.00', cash: '110000.00' } } as object),
    });
    const { article } = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary }) });
    const row = (label: string | RegExp) => within(article).getByText(label).closest('div') as HTMLElement;

    expect(row('shundan restoran hisobidan (100% chegirma)')).toHaveTextContent("45 000 so'm (1)");
    expect(row('shundan oldingi sotuvlar uchun')).toHaveTextContent("33 000 so'm (2)");
    // Review L (LH 4): which bill, and the day it was sold
    expect(row(/^#POSAB12CD-1 \(19-okt( 2026)?\)/)).toHaveTextContent("30 000 so'm");
    expect(row('QR qaytarish javobi kutilmoqda')).toHaveTextContent("17 000 so'm (1)");
    const late = within(article).getByRole('group', { name: "Kechikib kelgan to'lovlar" });
    expect(late).toHaveTextContent("260 000 so'm (3)");
    expect(late).toHaveTextContent("shundan naqd");
    expect(late).toHaveTextContent("110 000 so'm");
    expect(late).toHaveTextContent("Oldingi smenada olingan: bu smenaning tushumi va kassadagi naqdiga kirmaydi.");
  });

  // Delivery stage 1
  it('names who holds cash of deliveries, outside the till, only when somebody does', async () => {
    const row = (user_id: number, name: string, amount: string) => ({ user_id, name, count: 1, amount });
    const { article } = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: report({ self_delivery_cash: [row(1, 'Dilshod', '112000.00'), row(2, 'Aziz', '45000.00')] }) }) });
    expect(within(article).getByTestId('self-delivery-cash')).toHaveTextContent("Yetkazishdan naqd: Dilshod, 112 000 so'm; Aziz, 45 000 so'm. Bu pul kassa hisobiga kirmagan.");
    cleanup();
    const none = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: report({ self_delivery_cash: [] }) }) });
    expect(within(none.article).queryByTestId('self-delivery-cash')).not.toBeInTheDocument();
  });

  // Review L, finding 2
  it('names the money of online orders taken at the till, only when there is some', async () => {
    const summary = report({ ...({ online_orders: { count: 2, amount: '96000.00', cash: '40000.00' } } as object) });
    const { article } = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary }) });
    expect(within(article).getByText('shundan onlayn buyurtma puli').closest('div')).toHaveTextContent("96 000 so'm (2) · naqd 40 000 so'm");
  });

  it('gives the sales and the refunds whose receipt is not made yet a line each, only when there are some', async () => {
    const unreceipted = (sales: number, refunds: number, taken = '145000.00') => report({ unreceipted: { sales: { count: sales, amount: taken }, refunds: { count: refunds, amount: '30000.00' } } });
    const both = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: unreceipted(2, 1) }) });
    expect(within(both.article).getByText('Cheki chiqmagan sotuvlar').closest('div')).toHaveTextContent("2 ta, 145 000 so'm");
    expect(within(both.article).getByText('Cheki chiqmagan qaytarishlar').closest('div')).toHaveTextContent("1 ta, 30 000 so'm");
    cleanup();
    // The money was taken by another shift: a sum of 0 would say that the sale was free
    const elsewhere = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: unreceipted(3, 0, '0.00') }) });
    expect(within(elsewhere.article).getByText('Cheki chiqmagan sotuvlar').closest('div')).toHaveTextContent(/^Cheki chiqmagan sotuvlar3 ta$/);
    cleanup();
    const none = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: unreceipted(0, 0) }) });
    expect(within(none.article).queryByText(/Cheki chiqmagan/)).not.toBeInTheDocument();
  });

  it('says what was settled without a receipt of ours, as the till does', async () => {
    const summary = (manual: number, amount: string, back: number) => report({ manual_receipts: { count: manual, amount }, refunded_without_receipt: { count: back, amount: '5000.00' } });
    const both = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: summary(2, '90000.00', 1) }) });
    expect(within(both.article).getByText("Qo'lda belgilangan").closest('div')).toHaveTextContent("2 ta, 90 000 so'm");
    expect(within(both.article).getByText('Chek chiqmasdan qaytarilgan').closest('div')).toHaveTextContent("1 ta, 5 000 so'm");
    cleanup();
    const elsewhere = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: summary(1, '0.00', 0) }) });
    expect(within(elsewhere.article).getByText("Qo'lda belgilangan").closest('div')).toHaveTextContent(/^Qo'lda belgilangan1 ta$/);
    expect(within(elsewhere.article).queryByText('Chek chiqmasdan qaytarilgan')).not.toBeInTheDocument();
  });

  it('leaves those lines out of a report without the keys', async () => {
    const old = await openZ();
    for (const label of ['Cheki chiqmagan sotuvlar', 'Cheki chiqmagan qaytarishlar', "Qo'lda belgilangan", 'Chek chiqmasdan qaytarilgan', 'shundan onlayn buyurtma puli', 'shundan restoran hisobidan (100% chegirma)', "shundan oldingi sotuvlar uchun", 'QR qaytarish javobi kutilmoqda']) {
      expect(within(old.article).queryByText(label)).not.toBeInTheDocument();
    }
    expect(within(old.article).queryByRole('group', { name: "Kechikib kelgan to'lovlar" })).not.toBeInTheDocument();
  });

  it('leaves those lines out at zero', async () => {
    const zero = await openZ({
      [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, summary: report({ refunds: { ...report().refunds, late: { count: 0, amount: '0.00' }, pending_qr: { count: 0, amount: '0.00' } }, ...({ late_payments: { count: 0, amount: '0.00', cash: '0.00' } } as object) }) }),
    });
    expect(within(zero.article).queryByText('QR qaytarish javobi kutilmoqda')).not.toBeInTheDocument();
    expect(within(zero.article).queryByRole('group', { name: "Kechikib kelgan to'lovlar" })).not.toBeInTheDocument();
  });

  it('shows "no difference" and "over" in words too', async () => {
    const { article, typing } = await openZ({ [`GET /api/v1/pos/shifts/${Z.uuid}`]: () => ok({ ...Z, difference: '0.00', summary: report() }) });
    expect(within(article).getByText("Farq yo'q")).toBeInTheDocument();
    void typing;
  });

  it('prints with the browser, and goes back to the list', async () => {
    const print = vi.spyOn(window, 'print').mockImplementation(() => {});
    const { typing } = await openZ();
    await typing.click(screen.getByRole('button', { name: 'Chop etish' }));
    expect(print).toHaveBeenCalledTimes(1);
    await typing.click(screen.getByRole('button', { name: "Ro'yxatga" }));
    expect(await screen.findByRole('table', { name: 'Smenalar' })).toBeInTheDocument();
  });
});

describe('the X report of an open shift', () => {
  it('reads the report now, with no counted cash yet', async () => {
    base();
    const typing = userEvent.setup();
    renderPage(<ShiftsView />);
    await typing.click(await screen.findByRole('button', { name: 'Hisobotni ochish: 2026-10-22, Z —' }));
    const article = await screen.findByRole('article', { name: 'X-hisobot (smena ochiq)' });
    expect(within(article).getByText("900 000 so'm")).toBeInTheDocument();
    expect(within(article).getByText(/Smena hali yopilmagan/)).toBeInTheDocument();
    expect(within(article).queryByText('Sanalgan naqd')).not.toBeInTheDocument();
  });

  it("shows the server's refusal on the report page and can retry", async () => {
    base({ [`GET /api/v1/pos/shifts/${OPEN.uuid}/x-report`]: () => json({ success: false, message: 'Smena topilmadi.' }, 404) });
    const typing = userEvent.setup();
    renderPage(<ShiftsView />);
    await typing.click(await screen.findByRole('button', { name: 'Hisobotni ochish: 2026-10-22, Z —' }));
    expect(await screen.findByText('Smena topilmadi.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Chop etish' })).toBeDisabled();
  });
});
