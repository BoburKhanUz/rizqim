import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { OWNER_PERMISSIONS, permissionsAnswer } from '../menu/menuFixtures';
import { dailySettings, dayReport, hourlyReport, ok, salesReport, todayAnalytics, topProducts } from './fixtures';
import { ReportsView } from './ReportsView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));
const saveBlob = vi.hoisted(() => vi.fn());
const scope = vi.hoisted(() => ({ branchId: null as number | null }));
vi.mock('../shell/BranchScope', () => ({
  useBranchScope: () => ({
    branchId: scope.branchId,
    branches: [
      { id: 1, name: 'Chorsu' },
      { id: 2, name: 'Yunusobod' },
    ],
    branchName: (id: number | null) => (id === 2 ? 'Yunusobod' : null),
  }),
}));
vi.mock('./download', () => ({ saveBlob }));

beforeEach(() => setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } }));
afterEach(() => {
  setSession(null);
  saveBlob.mockReset();
  scope.branchId = null;
});

const params = (request: Request) => Object.fromEntries(new URL(request.url).searchParams);
const callsTo = (calls: Request[], path: string, method = 'GET') => calls.filter((call) => new URL(call.url).pathname === `/api/v1/${path}` && call.method === method);

function routes(over: Record<string, (request: Request) => Response | Promise<Response>> = {}, permissions: string[] = [...OWNER_PERMISSIONS, 'reports.view', 'settings.manage']) {
  return {
    'GET /api/v1/owner/analytics': () => json(ok(todayAnalytics)),
    'GET /api/v1/me/permissions': () => permissionsAnswer(permissions),
    'GET /api/v1/owner/reports/sales': () => json(ok(salesReport)),
    'GET /api/v1/owner/reports/top-products': () => json(ok(topProducts)),
    'GET /api/v1/owner/reports/day': () => json(ok(dayReport)),
    'GET /api/v1/owner/reports/hourly': () => json(ok(hourlyReport)),
    'GET /api/v1/owner/reports/daily-settings': () => json(ok(dailySettings)),
    ...over,
  };
}

it('opens on the day a link names ("To\'liq hisobotni ochish" of Kechagi kun)', async () => {
  const { calls } = mockFetch(routes());
  renderPage(<ReportsView day="2026-10-05" />);
  expect(await screen.findByTestId('day-report')).toBeInTheDocument();
  expect(screen.getByRole('tab', { name: 'Kunlik' })).toHaveAttribute('aria-selected', 'true');
  expect(screen.getByLabelText('Savdo kuni')).toHaveValue('2026-10-05');
  expect(callsTo(calls, 'owner/reports/day').map(params)).toEqual([{ date: '2026-10-05' }]);
});

const openTab = (name: string) => userEvent.click(screen.getByRole('tab', { name }));

describe('Kunlik', () => {
  it("tells debts returned, advances and the owner's money apart, and the drawer's lines add up", async () => {
    const drawer = {
      opening: '150000.00', sales: '200000.00', repayments: '300000.00', deposits: '190000.00', vouchers: '120000.00', banquets: '300000.00', tips: '10000.00', couriers_in: '45000.00', cash_in: '470000.00',
      refunds: '30000.00', deposit_refunds: '40000.00', banquet_refunds: '300000.00', tip_payouts: '6000.00', expenses: '88000.00', couriers_out: '15000.00', owner: '250000.00', collection: '100000.00', expected: '956000.00',
    };
    const cash = { purchases: '60000.00', cash_out: '373000.00', wages: '20000.00', total: '453000.00', by_category: [], drawer };
    const extras = { cash, repayments: { count: 2, amount: '360000.00', cash: '300000.00' }, deposits: { taken: { count: 3, amount: '280000.00', cash: '190000.00' }, refunded: { count: 1, amount: '40000.00', cash: '40000.00' } } };
    const shifts = dayReport.shifts.map((shift, index) => (index === 0 ? { ...shift, opening_check: { previous_close: '200000.00', difference: '-50000.00', reason: 'owner', note: null } } : shift));
    mockFetch(routes({ 'GET /api/v1/owner/reports/day': () => json(ok({ ...dayReport, ...extras, shifts })) }));
    renderPage(<ReportsView />);
    await openTab('Kunlik');

    const report = within(await screen.findByTestId('day-report'));
    const apart = report.getByRole('region', { name: 'Olingan pul, lekin tushum emas' });
    expect(apart).toHaveTextContent("Qarz qaytarildi2 ta · 360 000 so'm (shundan naqd: 300 000 so'm)");
    expect(apart).toHaveTextContent("Bron zakladlari olindi3 ta · 280 000 so'm (shundan naqd: 190 000 so'm)");
    const block = report.getByRole('region', { name: 'Naqd pul hisobi' });
    expect(block).toHaveTextContent("Restoran egasiga berildi, xarajat emas− 250 000 so'm");
    expect(block).toHaveTextContent("Boshqa chiqim: 8 000 so'm");
    expect(block).toHaveTextContent("smena boshida farq −50 000 so'm. Sababi: restoran egasiga berilgan");
    // By hand: every line of the block, as it is written
    const rows = within(block).getAllByRole('listitem').map((row) => row.lastElementChild?.textContent ?? '');
    const values = rows.map((text) => (text.startsWith('−') ? -1 : 1) * Number(text.replace(/\D/g, '')));
    expect(values.slice(0, -1).reduce((sum, value) => sum + value, 0)).toBe(956000);
    expect(values.at(-1)).toBe(956000);
    expect(report.queryByRole('region', { name: 'Kassadan chiqim' })).not.toBeInTheDocument();
  });

  // Review L (LH 4): the money left today's drawer, the sale is of another day
  it('names the bill and the day of a refund for an earlier sale', async () => {
    const late = { count: 1, amount: '85000.00', items: [{ number: 'POSAB12CD-1', sale_date: '2026-10-19', amount: '85000.00', method: 'cash' }] };
    mockFetch(routes({ 'GET /api/v1/owner/reports/day': () => json(ok({ ...dayReport, refunds: { ...dayReport.refunds, late } })) }));
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    const refunds = within(await screen.findByTestId('day-report')).getByRole('region', { name: 'Qaytarishlar' });
    expect(refunds).toHaveTextContent("Shundan oldingi sotuvlar uchun1 ta · 85 000 so'm");
    expect(refunds).toHaveTextContent(/#POSAB12CD-1 \(19-okt( 2026)?\)85 000 so'm/);
  });

  it('counts cash handed on between the shifts of one till once', async () => {
    const zero = { sales: '0.00', repayments: '0.00', deposits: '0.00', vouchers: '0.00', banquets: '0.00', tips: '0.00', couriers_in: '0.00', cash_in: '0.00', refunds: '0.00', deposit_refunds: '0.00', banquet_refunds: '0.00', tip_payouts: '0.00', expenses: '0.00', couriers_out: '0.00', owner: '0.00', collection: '0.00' };
    const drawer = { ...zero, opening: '100000.00', sales: '250000.00', count_over: '2000.00', between_in: '30000.00', count_short: '5000.00', between_out: '50000.00', expected: '327000.00' };
    let tills = 1;
    mockFetch(routes({ 'GET /api/v1/owner/reports/day': () => json(ok({ ...dayReport, cash: { ...dayReport.cash, tills, drawer } })) }));
    const { unmount } = renderPage(<ReportsView />);
    await openTab('Kunlik');
    const block = await screen.findByRole('region', { name: 'Naqd pul hisobi' });
    expect(block).toHaveTextContent("Smena boshida (kunning birinchi smenasi)100 000 so'm");
    expect(block).toHaveTextContent("Smenalar orasida qo'yildi+ 30 000 so'm");
    expect(block).toHaveTextContent("Smenalar orasida olindi− 50 000 so'm");
    expect(block).toHaveTextContent("Sanoqda ortiqcha chiqdi+ 2 000 so'm");
    expect(block).toHaveTextContent("Sanoqda kam chiqdi− 5 000 so'm");
    unmount();

    tills = 2;
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    expect(await screen.findByRole('region', { name: 'Naqd pul hisobi' })).toHaveTextContent('Smena boshida (2 kassa jami)');
  });

  it('asks for yesterday\'s business day and shows the day report', async () => {
    const { calls } = mockFetch(routes());
    renderPage(<ReportsView />);
    await openTab('Kunlik');

    const report = within(await screen.findByTestId('day-report'));
    expect(params(callsTo(calls, 'owner/reports/day')[0]!)).toEqual({ date: '2026-10-20' });
    expect(screen.getByLabelText('Savdo kuni')).toHaveValue('2026-10-20');
    expect(report.getByText("14 380 000 so'm")).toBeInTheDocument(); // revenue
    expect(report.getByText('212')).toBeInTheDocument(); // bills
    expect(report.getByText("67 830 so'm")).toBeInTheDocument(); // average
    expect(report.getByText("15 020 000 so'm")).toBeInTheDocument(); // till + online
    expect(report.getByText(/\+8%/)).toBeInTheDocument();
    expect(report.getByText(/−3%/)).toBeInTheDocument();
    const tenders = within(report.getByRole('region', { name: "To'lov turlari" }));
    expect(tenders.getByText('Naqd')).toBeInTheDocument();
    expect(tenders.getByText('Karta')).toBeInTheDocument();
    expect(tenders.getByText("120 ta · 8 950 000 so'm")).toBeInTheDocument();
    expect(report.queryByText('Sertifikatdan')).not.toBeInTheDocument(); // a nil tender is not listed
    expect(report.getByRole('region', { name: 'Qaytarishlar' })).toBeInTheDocument();
    expect(report.getByRole('region', { name: 'Chegirmalar' })).toHaveTextContent('shundan internetsiz: 2 ta');
    expect(report.getByRole('region', { name: 'Kassadan chiqim' })).toHaveTextContent("1 960 000 so'm");
    expect(report.getByRole('table', { name: "Eng ko'p sotilgan taomlar" })).toHaveTextContent("To'y oshi");
    expect(report.getByRole('region', { name: "Filiallar bo'yicha" })).toHaveTextContent('Yunusobod');
    expect(report.getByRole('region', { name: 'Xodimlar' })).toHaveTextContent('Dilnoza');
    expect(report.getByRole('region', { name: 'Xodimlar' })).toHaveTextContent('Jasur');
    // the shift of Yunusobod is still open
    expect(report.getByRole('status')).toHaveTextContent('Smena hali ochiq: Yunusobod — raqamlar yakuniy emas.');
  });

  it('follows the date and the branch chosen', async () => {
    scope.branchId = 2;
    const { calls } = mockFetch(routes());
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    await screen.findByTestId('day-report');
    fireEvent.change(screen.getByLabelText('Savdo kuni'), { target: { value: '2026-10-18' } });
    await waitFor(() => expect(callsTo(calls, 'owner/reports/day')).toHaveLength(2));
    expect(params(callsTo(calls, 'owner/reports/day')[0]!)).toEqual({ date: '2026-10-20', branch_id: '2' });
    expect(params(callsTo(calls, 'owner/reports/day')[1]!)).toEqual({ date: '2026-10-18', branch_id: '2' });
  });

  it('hides the Telegram settings without settings.manage, and does not ask for them', async () => {
    const { calls } = mockFetch(routes({}, ['reports.view']));
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    await screen.findByTestId('day-report');
    await waitFor(() => expect(callsTo(calls, 'me/permissions')).toHaveLength(1));
    await new Promise((resolve) => setTimeout(resolve, 20));
    expect(screen.queryByRole('region', { name: 'Kunlik hisobot Telegramga' })).not.toBeInTheDocument();
    expect(callsTo(calls, 'owner/reports/daily-settings')).toHaveLength(0);
  });

  it('offers the profit message only with a costs permission: off by default, private chats of the owners and the managers who may see costs', async () => {
    const { calls } = mockFetch(
      routes({ 'PUT /api/v1/owner/reports/daily-settings': () => json(ok({ ...dailySettings, include_profit: true })) }, [...OWNER_PERMISSIONS, 'reports.view', 'settings.manage', 'costs.view']),
    );
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    const card = within(await screen.findByRole('region', { name: 'Kunlik hisobot Telegramga' }));
    const toggle = card.getByRole('switch', { name: 'Foyda xabarini ham yuborish' });
    expect(toggle).not.toBeChecked();
    expect(card.getByText(/Faqat shaxsiy chatga yuboriladi: biznes egalariga va tannarxni ko'rish ruxsati berilgan menejerlarga/)).toBeInTheDocument();

    await userEvent.click(toggle);
    await userEvent.click(card.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(callsTo(calls, 'owner/reports/daily-settings', 'PUT')).toHaveLength(1));
    expect(await callsTo(calls, 'owner/reports/daily-settings', 'PUT')[0]!.json()).toMatchObject({ enabled: true, include_profit: true });
  });

  it('does not show the profit switch without a costs permission', async () => {
    mockFetch(routes({}, ['reports.view', 'settings.manage']));
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    const card = within(await screen.findByRole('region', { name: 'Kunlik hisobot Telegramga' }));
    expect(card.queryByRole('switch', { name: 'Foyda xabarini ham yuborish' })).not.toBeInTheDocument();
  });

  it('shows the settings to the owner and saves them with the right body', async () => {
    const { calls } = mockFetch(
      routes({
        'PUT /api/v1/owner/reports/daily-settings': () => json(ok({ ...dailySettings, send_time: '22:00', recipients: 'store_chat', branch_ids: [2] })),
      }),
    );
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    const card = within(await screen.findByRole('region', { name: 'Kunlik hisobot Telegramga' }));
    expect(card.getByRole('switch', { name: 'Kunlik hisobot yoqilgan' })).toBeChecked();
    expect(card.getByLabelText('Yuborish vaqti')).toHaveValue('23:30');
    expect(card.getByLabelText('Qayerga yuboriladi')).toHaveValue('owners');

    await userEvent.selectOptions(card.getByLabelText('Yuborish vaqti'), '22:00');
    await userEvent.selectOptions(card.getByLabelText('Qayerga yuboriladi'), 'store_chat');
    await userEvent.click(card.getByRole('checkbox', { name: 'Yunusobod' }));
    await userEvent.click(card.getByRole('button', { name: 'Saqlash' }));

    await waitFor(() => expect(callsTo(calls, 'owner/reports/daily-settings', 'PUT')).toHaveLength(1));
    expect(await callsTo(calls, 'owner/reports/daily-settings', 'PUT')[0]!.json()).toEqual({ enabled: true, send_time: '22:00', recipients: 'store_chat', branch_ids: [2], per_branch: false, include_low_stock: true });
    expect(await screen.findByText('Sozlamalar saqlandi.')).toBeInTheDocument();
  });

  it('can switch the report off', async () => {
    const { calls } = mockFetch(routes({ 'PUT /api/v1/owner/reports/daily-settings': () => json(ok({ ...dailySettings, enabled: false })) }));
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    const card = within(await screen.findByRole('region', { name: 'Kunlik hisobot Telegramga' }));
    await userEvent.click(card.getByRole('switch', { name: 'Kunlik hisobot yoqilgan' }));
    await userEvent.click(card.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(callsTo(calls, 'owner/reports/daily-settings', 'PUT')).toHaveLength(1));
    expect(await callsTo(calls, 'owner/reports/daily-settings', 'PUT')[0]!.json()).toMatchObject({ enabled: false, branch_ids: null });
  });

  it('shows the API\'s validation errors', async () => {
    mockFetch(
      routes({
        'PUT /api/v1/owner/reports/daily-settings': () => json({ message: 'The given data was invalid.', errors: { send_time: ["Bu vaqt mumkin emas."], branch_ids: ["Filial topilmadi."] } }, 422),
      }),
    );
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    const card = within(await screen.findByRole('region', { name: 'Kunlik hisobot Telegramga' }));
    await userEvent.click(card.getByRole('button', { name: 'Saqlash' }));
    expect(await card.findByText('Bu vaqt mumkin emas.')).toBeInTheDocument();
    expect(card.getByText('Filial topilmadi.')).toBeInTheDocument();
    expect(card.queryByText('Sozlamalar saqlandi.')).not.toBeInTheDocument();
  });

  it('shows a refusal that belongs to the whole form', async () => {
    mockFetch(routes({ 'PUT /api/v1/owner/reports/daily-settings': () => json({ message: 'Ruxsat yo\'q.' }, 403) }));
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    const card = within(await screen.findByRole('region', { name: 'Kunlik hisobot Telegramga' }));
    await userEvent.click(card.getByRole('button', { name: 'Saqlash' }));
    expect(await card.findByRole('alert')).toHaveTextContent("Ruxsat yo'q.");
  });

  it('sends a test with no date, and a resend with the chosen date', async () => {
    const { calls } = mockFetch(
      routes({
        'POST /api/v1/owner/reports/daily-settings/test': async (request) => {
          const body = (await request.clone().json()) as { date?: string };
          return json(ok({ queued: true, business_date: body.date ?? '2026-10-20', chats: 1 }));
        },
      }),
    );
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    const card = within(await screen.findByRole('region', { name: 'Kunlik hisobot Telegramga' }));

    await userEvent.click(card.getByRole('button', { name: 'Sinov yuborish' }));
    expect(await card.findByText("Yuborishga qo'yildi: 2026-10-20, 1 ta chat.")).toBeInTheDocument();
    const path = 'owner/reports/daily-settings/test';
    expect(await callsTo(calls, path, 'POST')[0]!.json()).toEqual({});

    fireEvent.change(card.getByLabelText('Qayta yuborish sanasi'), { target: { value: '2026-10-18' } });
    await userEvent.click(card.getByRole('button', { name: 'Qayta yuborish (sana)' }));
    await waitFor(() => expect(callsTo(calls, path, 'POST')).toHaveLength(2));
    expect(await callsTo(calls, path, 'POST')[1]!.json()).toEqual({ date: '2026-10-18' });
    expect(await card.findByText("Yuborishga qo'yildi: 2026-10-18, 1 ta chat.")).toBeInTheDocument();
  });

  it('says why a test could not be sent', async () => {
    mockFetch(routes({ 'POST /api/v1/owner/reports/daily-settings/test': () => json({ message: 'Chat yo\'q', data: { reason: 'no_chat' } }, 422) }));
    renderPage(<ReportsView />);
    await openTab('Kunlik');
    const card = within(await screen.findByRole('region', { name: 'Kunlik hisobot Telegramga' }));
    await userEvent.click(card.getByRole('button', { name: 'Sinov yuborish' }));
    expect(await card.findByRole('alert')).toHaveTextContent("Yuboradigan chat yo'q.");
  });
});

describe('Soatlik', () => {
  it('asks for the last 7 days and draws 24 bars in the API\'s order with the busiest hour highlighted', async () => {
    const { calls } = mockFetch(routes());
    renderPage(<ReportsView />);
    await openTab('Soatlik');

    const group = await screen.findByRole('group', { name: 'Soatlik savdo grafigi: 24 ta soat' });
    expect(params(callsTo(calls, 'owner/reports/hourly')[0]!)).toEqual({ from: '2026-10-15', to: '2026-10-21' });
    const bars = within(group).getAllByRole('button');
    expect(bars).toHaveLength(24);
    expect(bars[0]).toHaveAccessibleName(/^05:00/); // the business day starts at 05
    expect(bars[23]).toHaveAccessibleName(/^04:00/);
    const peaks = bars.filter((bar) => bar.hasAttribute('data-peak'));
    expect(peaks).toHaveLength(1);
    expect(peaks[0]).toHaveAccessibleName(/^13:00/);

    expect(screen.getByTestId('hourly-peak')).toHaveTextContent("Eng gavjum: 13:00–14:00, o'rtacha 1 240 000 so'm");
    expect(screen.getByText(/Jami: 40 000 000 so'm · qaytarish 100 000 so'm · 900 ta chek/)).toBeInTheDocument();
  });

  it('shows the same hours as a table, the busiest row marked', async () => {
    mockFetch(routes());
    renderPage(<ReportsView />);
    await openTab('Soatlik');
    await screen.findByTestId('hourly-peak');
    await userEvent.click(screen.getByRole('button', { name: 'Jadval' }));
    const rows = within(screen.getByRole('table', { name: 'Soatlik savdo' })).getAllByRole('row');
    expect(rows).toHaveLength(25);
    expect(within(rows[1]!).getByText('05:00')).toBeInTheDocument();
    const marked = rows.filter((row) => row.hasAttribute('data-peak'));
    expect(marked).toHaveLength(1);
    expect(within(marked[0]!).getByText('13:00')).toBeInTheDocument();
    expect(within(marked[0]!).getAllByText("1 240 000 so'm").length).toBeGreaterThan(0);
  });

  it('takes one day or a range and the branch', async () => {
    scope.branchId = 2;
    const { calls } = mockFetch(routes());
    renderPage(<ReportsView />);
    await openTab('Soatlik');
    await screen.findByTestId('hourly-peak');
    await userEvent.click(screen.getByRole('button', { name: 'Kecha' }));
    await waitFor(() => expect(callsTo(calls, 'owner/reports/hourly')).toHaveLength(2));
    expect(params(callsTo(calls, 'owner/reports/hourly')[0]!)).toEqual({ from: '2026-10-15', to: '2026-10-21', branch_id: '2' });
    expect(params(callsTo(calls, 'owner/reports/hourly')[1]!)).toEqual({ from: '2026-10-20', to: '2026-10-20', branch_id: '2' });
  });

  it('does not ask for a period longer than 93 days', async () => {
    const { calls } = mockFetch(routes());
    renderPage(<ReportsView />);
    await openTab('Soatlik');
    await screen.findByTestId('hourly-peak');
    await userEvent.click(screen.getByRole('button', { name: 'Boshqa davr' }));
    fireEvent.change(screen.getByLabelText('Boshlanish sanasi'), { target: { value: '2026-01-01' } });
    expect(await screen.findByRole('alert')).toHaveTextContent("Davr ko'pi bilan 93 kun bo'lishi mumkin.");
    expect(callsTo(calls, 'owner/reports/hourly').filter((call) => params(call).from === '2026-01-01')).toHaveLength(0);
  });

  it('says so when there are no sales', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/reports/hourly': () => json(ok({ ...hourlyReport, peak: null, totals: { received: '0.00', refunded: '0.00', bills: 0 } })) }));
    renderPage(<ReportsView />);
    await openTab('Soatlik');
    expect(await screen.findByText("Bu davrda savdo yo'q")).toBeInTheDocument();
  });
});

describe('Buxgalteriya', () => {
  it('downloads the workbook for the period and branch, with the MXIK and cash-only note', async () => {
    scope.branchId = 2;
    const { calls } = mockFetch(
      routes({
        'GET /api/v1/owner/reports/accounting-export': () =>
          new Response('xlsx', { headers: { 'Content-Type': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition': 'attachment; filename="rizqim_buxgalteriya_20261001_20261021.xlsx"' } }),
      }),
    );
    renderPage(<ReportsView />);
    await openTab('Buxgalteriya');
    expect(screen.getByText(/MXIK kodi — taomning bugungi kodi/)).toBeInTheDocument();
    expect(screen.getByText(/faqat kassadan naqd chiqqanlari bor/)).toBeInTheDocument();

    await userEvent.click(await screen.findByRole('button', { name: 'Excel yuklab olish' }));
    await waitFor(() => expect(saveBlob).toHaveBeenCalled());
    expect(params(callsTo(calls, 'owner/reports/accounting-export')[0]!)).toEqual({ from: '2026-10-01', to: '2026-10-21', branch_id: '2' });
    expect(callsTo(calls, 'owner/reports/accounting-export')[0]!.headers.get('Authorization')).toBe('Bearer token');
    expect(saveBlob.mock.calls[0]![1]).toBe('rizqim_buxgalteriya_20261001_20261021.xlsx');
    expect(await screen.findByText('Yuklab olindi: rizqim_buxgalteriya_20261001_20261021.xlsx')).toBeInTheDocument();
  });

  it('asks for the chosen period', async () => {
    const { calls } = mockFetch(routes({ 'GET /api/v1/owner/reports/accounting-export': () => new Response('x') }));
    renderPage(<ReportsView />);
    await openTab('Buxgalteriya');
    await userEvent.click(await screen.findByRole('button', { name: 'Oxirgi 30 kun' }));
    await userEvent.click(screen.getByRole('button', { name: 'Excel yuklab olish' }));
    await waitFor(() => expect(saveBlob).toHaveBeenCalled());
    expect(params(callsTo(calls, 'owner/reports/accounting-export')[0]!)).toEqual({ from: '2026-09-22', to: '2026-10-21' });
    // no name from the server: the one built from the period
    expect(saveBlob.mock.calls[0]![1]).toBe('rizqim_buxgalteriya_20260922_20261021.xlsx');
  });

  it('says why a download was refused', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/reports/accounting-export': () => json({ message: 'x' }, 429, { 'Retry-After': '30' }) }));
    renderPage(<ReportsView />);
    await openTab('Buxgalteriya');
    await userEvent.click(await screen.findByRole('button', { name: 'Excel yuklab olish' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('30 soniyadan keyin');
    expect(saveBlob).not.toHaveBeenCalled();
  });
});
