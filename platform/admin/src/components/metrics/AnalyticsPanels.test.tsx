import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { fireEvent } from '@testing-library/react';
import { json, meBody, mockFetch, ok, refusal, renderPage } from '@/test/helpers';
import { cohortsReport, customersReport, miniAppFunnel, overview, funnel } from './fixtures';
import { MetricsView } from './MetricsView';
import type { MetricsTab } from './tabs';

const campaigns = { data: [{ id: 5, code: 'reklama', name: 'Reklama oktyabr' }], current_page: 1, last_page: 1, per_page: 30, total: 1, collecting: true, statuses: {}, channels: {} };

function setup(tab: MetricsTab, routes: Parameters<typeof mockFetch>[0] = {}, permissions = ['admin.finance.view', 'admin.export', 'admin.marketing.view']) {
  const mocks = mockFetch({
    'GET /auth/me': () => json(meBody({ permissions })),
    'GET /metrics': () => ok(overview()),
    'GET /metrics/funnel': () => ok(funnel()),
    'GET /marketing/campaigns': () => ok(campaigns),
    ...routes,
  });
  renderPage(<MetricsView initialTab={tab} />);
  return { ...mocks, user: userEvent.setup() };
}

describe('Mijozlar tab', () => {
  it('shows the figures and "—" (never 0) for what is not counted yet', async () => {
    const report = customersReport({ totals: { ...customersReport().totals, ltv_gmv: null, ltv_commission: null } });
    const { user } = setup('customers', { 'GET /metrics/customers': () => ok(report) });
    const cards = await screen.findByRole('list', { name: "Mijozlar ko'rsatkichlari" });
    expect(within(cards).getByText('23')).toBeInTheDocument();
    const ltv = within(cards).getByRole('heading', { level: 3, name: /LTV, GMV/ }).closest('li') as HTMLElement;
    expect(within(ltv).getByText('—')).toBeInTheDocument();
    expect(ltv).not.toHaveTextContent(/0\s*so'm/);

    await user.click(within(screen.getByRole('group', { name: "Qaytganlar ulushi — ko'rinish" })).getByRole('button', { name: 'Jadval' }));
    const table = screen.getByRole('table', { name: 'Qaytganlar ulushi' });
    // The month still inside its 30 days: returned_30d null is a dash, not 0%
    expect(within(table).getByRole('row', { name: /sen 2026/ })).toHaveTextContent('42,9%');
    expect(within(table).getByRole('row', { name: /sen 2026/ })).toHaveTextContent('—');
    expect(within(table).getByRole('row', { name: /avg 2026/ })).toHaveTextContent('40,0%');
  });

  it('says that the statistics are not being collected, calmly and without zeros', async () => {
    setup('customers', { 'GET /metrics/customers': () => ok(customersReport({ collecting: false, computed_at: null, months: [], histogram: [], acquisition: [], first_channel: [], stores_per_customer: [] })) });
    expect(await screen.findByText("Statistika hali yig'ilmayapti")).toBeInTheDocument();
    expect(screen.queryByRole('list', { name: "Mijozlar ko'rsatkichlari" })).not.toBeInTheDocument();
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  it('says "not computed yet" before the first nightly count', async () => {
    setup('customers', { 'GET /metrics/customers': () => ok(customersReport({ computed_at: null })) });
    expect(await screen.findByText(/Hali hisoblanmagan: mijoz jamlanmasi/)).toBeInTheDocument();
  });

  it('shows "not computed" instead of zero cards when it is switched on but nothing was counted yet', async () => {
    setup('customers', { 'GET /metrics/customers': () => ok(customersReport({ computed_at: null, months: [] })) });
    expect(await screen.findByText('Hali hisoblanmagan')).toBeInTheDocument();
    expect(screen.queryByRole('list', { name: "Mijozlar ko'rsatkichlari" })).not.toBeInTheDocument();
  });

  it('prints a dash above the repeat-rate chart when every month is null', async () => {
    const months = customersReport().months.map((row) => ({ ...row, repeat_rate: null }));
    setup('customers', { 'GET /metrics/customers': () => ok(customersReport({ months })) });
    const chart = await screen.findByRole('group', { name: /Qaytganlar ulushi: 3 oy/ });
    expect(chart).toHaveTextContent('—');
    expect(chart).not.toHaveTextContent('0%');
  });

  it('shows a member without the permission the forbidden state and asks for nothing', async () => {
    const { callsTo } = setup('customers', {}, ['admin.orders.view']);
    expect(await screen.findByText("Ko'rsatkichlarni ko'rish uchun moliya yoki ovqatxonalarni ko'rish ruxsati kerak.")).toBeInTheDocument();
    expect(callsTo('GET', '/metrics/customers')).toHaveLength(0);
  });

  it('shows an error, not a crash, when the report fails', async () => {
    setup('customers', { 'GET /metrics/customers': () => refusal(500, 'Server xatosi.') });
    expect(await screen.findByText('Mijozlar hisoboti yuklanmadi')).toBeInTheDocument();
  });
});

describe('Kogorta tab', () => {
  it('draws the retention table with dashes for months that have not started', async () => {
    setup('cohorts', { 'GET /metrics/cohorts': () => ok(cohortsReport()) });
    const table = await screen.findByRole('table', { name: /Qaytish/ });
    const october = within(table).getByRole('row', { name: /okt 2026/ });
    expect(october).toHaveTextContent('100,0%');
    expect(within(october).getAllByText('—')).toHaveLength(2);
    expect(within(table).getByRole('row', { name: /avg 2026/ })).toHaveTextContent('30,0%');
  });

  it('switches to LTV with money, and asks for the campaign before it loads the campaign segment', async () => {
    const { user, callsTo } = setup('cohorts', { 'GET /metrics/cohorts': () => ok(cohortsReport()) });
    await screen.findByRole('table', { name: /Qaytish/ });
    await user.selectOptions(screen.getByLabelText("Ko'rsatkich"), 'ltv_gmv');
    expect(within(await screen.findByRole('table', { name: /LTV, GMV/ })).getByRole('row', { name: /avg 2026/ })).toHaveTextContent(/90\s000\sso'm/);

    const before = callsTo('GET', '/metrics/cohorts').length;
    await user.selectOptions(screen.getByLabelText('Segment'), 'campaign');
    expect(await screen.findByText("Bu segment uchun kampaniya kerak. Ro'yxatdan birini tanlang.")).toBeInTheDocument();
    expect(callsTo('GET', '/metrics/cohorts')).toHaveLength(before);

    await user.selectOptions(await screen.findByLabelText('Kampaniya'), '5');
    await waitFor(() => expect(callsTo('GET', '/metrics/cohorts').some((call) => call.query.get('segment') === 'campaign' && call.query.get('campaign_id') === '5')).toBe(true));
  });

  it('says "not computed" (not "no cohorts") when nothing was counted yet', async () => {
    setup('cohorts', { 'GET /metrics/cohorts': () => ok(cohortsReport({ computed_at: null, cohorts: [] })) });
    expect(await screen.findByText('Hali hisoblanmagan')).toBeInTheDocument();
    expect(screen.queryByText("Kogorta yo'q")).not.toBeInTheDocument();
  });

  it('falls back to the id box when the campaign list is refused, and takes whole numbers from 1', async () => {
    const { user, callsTo } = setup('cohorts', { 'GET /metrics/cohorts': () => ok(cohortsReport()), 'GET /marketing/campaigns': () => refusal(403, 'Ruxsat yo\'q.') });
    await screen.findByRole('table', { name: /Qaytish/ });
    await user.selectOptions(screen.getByLabelText('Segment'), 'campaign');
    const box = await screen.findByLabelText('Kampaniya raqami');
    await user.type(box, '0');
    expect(box).toHaveValue('');
    await user.type(box, '7');
    await waitFor(() => expect(callsTo('GET', '/metrics/cohorts').some((call) => call.query.get('campaign_id') === '7')).toBe(true));
  });

  it('does not ask for the campaign list without marketing.view: the id box with a plain hint', async () => {
    const { user, callsTo } = setup('cohorts', { 'GET /metrics/cohorts': () => ok(cohortsReport()) }, ['admin.finance.view']);
    await screen.findByRole('table', { name: /Qaytish/ });
    await user.selectOptions(screen.getByLabelText('Segment'), 'campaign');
    expect(await screen.findByLabelText('Kampaniya raqami')).toBeInTheDocument();
    expect(screen.getByText(/ro'yxatini ko'rish ruxsatingiz yo'q/)).toBeInTheDocument();
    expect(callsTo('GET', '/marketing/campaigns')).toHaveLength(0);
  });

  it('says more campaigns exist when the list has another page, and searches', async () => {
    const { user, callsTo } = setup('cohorts', { 'GET /metrics/cohorts': () => ok(cohortsReport()), 'GET /marketing/campaigns': () => ok({ ...campaigns, last_page: 3 }) });
    await screen.findByRole('table', { name: /Qaytish/ });
    await user.selectOptions(screen.getByLabelText('Segment'), 'campaign');
    expect(await screen.findByText('Yana bor — qidiring')).toBeInTheDocument();
    await user.type(screen.getByLabelText('Kampaniya qidirish'), 'rek');
    await waitFor(() => expect(callsTo('GET', '/marketing/campaigns').some((call) => call.query.get('search') === 'rek')).toBe(true));
  });

  it('says that nothing is collected when the switch is off', async () => {
    setup('cohorts', { 'GET /metrics/cohorts': () => ok(cohortsReport({ collecting: false, cohorts: [] })) });
    expect(await screen.findByText("Statistika hali yig'ilmayapti")).toBeInTheDocument();
  });

  it('shows the export button only to a member with the export permission', async () => {
    setup('cohorts', { 'GET /metrics/cohorts': () => ok(cohortsReport()) });
    expect(await screen.findByRole('button', { name: 'Excel yuklab olish' })).toBeInTheDocument();
  });

  it('has no export button without the permission', async () => {
    setup('cohorts', { 'GET /metrics/cohorts': () => ok(cohortsReport()) }, ['admin.stores.view']);
    await screen.findByRole('table', { name: /Qaytish/ });
    expect(screen.queryByRole('button', { name: 'Excel yuklab olish' })).not.toBeInTheDocument();
  });
});

describe('Voronka tab', () => {
  it('shows the steps with both percents, the platforms and the note about orders without events', async () => {
    setup('funnel', { 'GET /metrics/mini-app-funnel': () => ok(miniAppFunnel()) });
    const steps = await screen.findByRole('list', { name: 'Voronka bosqichlari' });
    const items = within(steps).getAllByRole('listitem');
    expect(items).toHaveLength(7);
    expect(items[1]).toHaveTextContent('Ovqatxonani ochdi');
    expect(items[1]).toHaveTextContent('oldingidan 80,0% · birinchidan 80,0%');
    expect(items[2]).toHaveTextContent('oldingidan 50,0% · birinchidan 40,0%');
    // The first step has no previous: a dash
    expect(items[0]).toHaveTextContent('oldingidan —');
    expect(screen.getByText('Mini App va mobil ilova buyurtmalari, hodisasi kelmagan')).toBeInTheDocument();
    expect(screen.getByText(/Sessiyasiz buyurtmalar: 7 ta/)).toBeInTheDocument();
    const platforms = screen.getByRole('table', { name: "Platformalar bo'yicha" });
    expect(within(platforms).getByRole('row', { name: /Android/ })).toHaveTextContent('500');
  });

  it('says that nothing is collected when the switch is off', async () => {
    setup('funnel', { 'GET /metrics/mini-app-funnel': () => ok(miniAppFunnel({ collecting: false, data_since: null, computed_at: null, steps: [], series: [], by_platform: [], orders_without_session: 0, users_daily_sum: 0 })) });
    expect(await screen.findByText("Statistika hali yig'ilmayapti")).toBeInTheDocument();
    expect(screen.queryByRole('list', { name: 'Voronka bosqichlari' })).not.toBeInTheDocument();
  });

  it('refuses a period of more than 93 days without asking the server', async () => {
    const { callsTo } = setup('funnel', { 'GET /metrics/mini-app-funnel': () => ok(miniAppFunnel()) });
    await screen.findByRole('list', { name: 'Voronka bosqichlari' });
    const before = callsTo('GET', '/metrics/mini-app-funnel').length;
    fireEvent.change(screen.getByLabelText('Boshlanish sanasi'), { target: { value: '2025-01-01' } });
    expect(await screen.findByRole('alert')).toHaveTextContent('93 kun');
    expect(callsTo('GET', '/metrics/mini-app-funnel')).toHaveLength(before);
  });

  it('counts the 93-day limit with both ends: 93 days asks the server, 94 does not', async () => {
    const { callsTo } = setup('funnel', { 'GET /metrics/mini-app-funnel': () => ok(miniAppFunnel()) });
    await screen.findByRole('list', { name: 'Voronka bosqichlari' });
    fireEvent.change(screen.getByLabelText('Tugash sanasi'), { target: { value: '2026-10-28' } });
    fireEvent.change(screen.getByLabelText('Boshlanish sanasi'), { target: { value: '2026-07-28' } });
    await waitFor(() => expect(callsTo('GET', '/metrics/mini-app-funnel').some((call) => call.query.get('from') === '2026-07-28' && call.query.get('to') === '2026-10-28')).toBe(true));
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
    const before = callsTo('GET', '/metrics/mini-app-funnel').length;
    fireEvent.change(screen.getByLabelText('Boshlanish sanasi'), { target: { value: '2026-07-27' } });
    expect(await screen.findByRole('alert')).toHaveTextContent('93 kun');
    expect(callsTo('GET', '/metrics/mini-app-funnel')).toHaveLength(before);
  });

  it('warns when the period starts before the data does', async () => {
    // Yesterday: the page opens on the last 30 days, which begin before it whatever the day of the run
    const since = new Date(Date.now() - 86_400_000).toISOString().slice(0, 10);
    setup('funnel', { 'GET /metrics/mini-app-funnel': () => ok(miniAppFunnel({ data_since: since })) });
    const shown = since.split('-').reverse().join('.');
    expect(await screen.findByText((text) => text.includes(`ma'lumot yig'ila boshlagan kundan (${shown}) oldin boshlanadi`))).toBeInTheDocument();
  });

  it('drops the old numbers and shows the error when a filter change fails', async () => {
    let fail = false;
    const { user } = setup('funnel', { 'GET /metrics/mini-app-funnel': () => (fail ? refusal(500, 'Server xatosi.') : ok(miniAppFunnel())) });
    await screen.findByRole('list', { name: 'Voronka bosqichlari' });
    fail = true;
    await user.selectOptions(screen.getByLabelText('Platforma'), '2');
    expect(await screen.findByText('Voronka yuklanmadi')).toBeInTheDocument();
    expect(screen.queryByRole('list', { name: 'Voronka bosqichlari' })).not.toBeInTheDocument();
  });

  it('sends the platform and the campaign filters, "without a campaign" as 0', async () => {
    const { user, callsTo } = setup('funnel', { 'GET /metrics/mini-app-funnel': () => ok(miniAppFunnel()) });
    await screen.findByRole('list', { name: 'Voronka bosqichlari' });
    await user.selectOptions(screen.getByLabelText('Platforma'), '2');
    await user.selectOptions(screen.getByLabelText('Kampaniya'), '0');
    await waitFor(() => expect(callsTo('GET', '/metrics/mini-app-funnel').some((call) => call.query.get('platform') === '2' && call.query.get('campaign_id') === '0')).toBe(true));
  });

  it('shows the server message on a 422 instead of crashing', async () => {
    setup('funnel', { 'GET /metrics/mini-app-funnel': () => refusal(422, "Davr 93 kundan oshmasin.", {}, { errors: { to: ["Davr 93 kundan oshmasin."] } }) });
    expect(await screen.findByText('Voronka yuklanmadi')).toBeInTheDocument();
  });
});
