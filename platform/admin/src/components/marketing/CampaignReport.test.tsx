import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { json, meBody, ok, renderPage, stubFileSaving, xlsx } from '@/test/helpers';
import { campaignPage, campaignReportList, campaignReportOne, mockMarketingFetch, totals } from './fixtures';
import { CampaignsTab } from './CampaignsTab';

const ME = (permissions: string[]) => ({ 'GET /auth/me': () => json(meBody({ permissions: permissions.map((name) => `admin.${name}`) })) });
const VIEW = ['marketing.view'];
const LIST = { 'GET /marketing/campaigns': () => ok(campaignPage()) };

afterEach(() => vi.restoreAllMocks());

describe('CampaignReport', () => {
  it('lists every campaign for the period; money that was not counted is a dash with its hint, never 0', async () => {
    const list = campaignReportList({ rows: campaignReportList().rows.map((row) => ({ ...row, ...totals({ gmv_30d: null, gmv_all: null, commission_30d: null, commission_all: null }) })) });
    const { callsTo } = mockMarketingFetch({ ...ME(VIEW), ...LIST, 'GET /marketing/campaigns/report': () => ok(list) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);

    await user.click(await screen.findByRole('button', { name: 'Hisobot' }));
    const table = await screen.findByRole('table', { name: 'Kampaniyalar hisoboti' });
    const cells = within(within(table).getAllByRole('row')[1]!).getAllByRole('cell');
    expect(cells[2]).toHaveTextContent('5');
    expect(cells[3]).toHaveTextContent('—');
    expect(within(cells[3]!).getByLabelText('Hali hisoblanmagan')).toBeInTheDocument();
    expect(cells[3]).not.toHaveTextContent('0');
    expect(callsTo('GET', '/marketing/campaigns/report')[0]?.query.get('from')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    // No export without the export permission
    expect(screen.queryByRole('button', { name: 'Excel yuklab olish' })).not.toBeInTheDocument();
  });

  it('says calmly that nothing is collected yet', async () => {
    mockMarketingFetch({ ...ME(VIEW), ...LIST, 'GET /marketing/campaigns/report': () => ok(campaignReportList({ collecting: false, rows: [] })) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);
    await user.click(await screen.findByRole('button', { name: 'Hisobot' }));
    expect(await screen.findByText("Statistika hali yig'ilmayapti")).toBeInTheDocument();
  });

  it('opens one campaign: totals, the cost per first order, the daily chart with its table', async () => {
    const { callsTo } = mockMarketingFetch({ ...ME(VIEW), ...LIST, 'GET /marketing/campaigns/5/report': () => ok(campaignReportOne()) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);

    await user.click(await screen.findByRole('button', { name: 'Instagram dekabr: kunlik hisobotni ochish' }));
    const dialog = await screen.findByRole('dialog', { name: 'Hisobot: Instagram dekabr' });
    const totalsList = within(dialog).getByLabelText('Davr jami');
    expect(totalsList).toHaveTextContent("640 000 so'm");
    expect(totalsList).toHaveTextContent("100 000 so'm");
    expect(within(dialog).getAllByRole('group', { name: /Kunlik: Ro'yxatdan o'tganlar/ }).length).toBeGreaterThan(0);
    const daily = within(dialog).getByRole('table', { name: 'Kunlik jadval' });
    expect(within(daily).getAllByRole('row')).toHaveLength(3);
    expect(callsTo('GET', '/marketing/campaigns/5/report')[0]?.query.get('to')).toMatch(/^\d{4}-\d{2}-\d{2}$/);

    await user.click(within(dialog).getByRole('button', { name: 'Birinchi buyurtmalar' }));
    expect(within(dialog).getAllByRole('group', { name: /Kunlik: Birinchi buyurtmalar/ }).length).toBeGreaterThan(0);
  });

  it('shows dashes and the reason when the customer rollup is off', async () => {
    mockMarketingFetch({
      ...ME(VIEW),
      ...LIST,
      'GET /marketing/campaigns/5/report': () => ok(campaignReportOne({ money_computed_at: null, totals: totals({ gmv_30d: null, gmv_all: null, commission_30d: null, commission_all: null, cost_per_first_order: null }) })),
    });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);
    await user.click(await screen.findByRole('button', { name: 'Instagram dekabr: kunlik hisobotni ochish' }));
    const dialog = await screen.findByRole('dialog', { name: 'Hisobot: Instagram dekabr' });
    const totalsList = within(dialog).getByLabelText('Davr jami');
    expect(within(totalsList).getAllByLabelText('Hali hisoblanmagan')).toHaveLength(4);
    expect(within(totalsList).getByLabelText("Xarajat yozilmagan yoki birinchi buyurtma yo'q.")).toBeInTheDocument();
    expect(within(dialog).getByText(/chiziqcha 0 degani emas|Chiziqcha 0 degani emas/)).toBeInTheDocument();
    expect(within(dialog).getByText(/oxirgi ishlashi — hali ishlamagan/)).toBeInTheDocument();
  });

  it('shows only the banner for one campaign while nothing is collected', async () => {
    mockMarketingFetch({ ...ME(VIEW), ...LIST, 'GET /marketing/campaigns/5/report': () => ok(campaignReportOne({ collecting: false, series: [] })) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);
    await user.click(await screen.findByRole('button', { name: 'Instagram dekabr: kunlik hisobotni ochish' }));
    const dialog = await screen.findByRole('dialog', { name: 'Hisobot: Instagram dekabr' });
    expect(await within(dialog).findByText("Statistika hali yig'ilmayapti")).toBeInTheDocument();
    expect(within(dialog).queryByLabelText('Davr jami')).not.toBeInTheDocument();
    expect(within(dialog).queryByRole('table')).not.toBeInTheDocument();
  });

  it('exports the period to Excel for a member with the export permission', async () => {
    const saved = stubFileSaving();
    const { callsTo } = mockMarketingFetch({ ...ME([...VIEW, 'export']), ...LIST, 'GET /marketing/campaigns/report': () => ok(campaignReportList()), 'GET /exports/campaigns': () => xlsx(2) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);
    await user.click(await screen.findByRole('button', { name: 'Hisobot' }));
    const button = await screen.findByRole('button', { name: 'Excel yuklab olish' });
    await waitFor(() => expect(button).toBeEnabled());
    await user.click(button);
    await waitFor(() => expect(saved).toHaveLength(1));
    expect(callsTo('GET', '/exports/campaigns')[0]?.query.get('from')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it('refuses a period longer than 366 days before asking the server', async () => {
    const { callsTo } = mockMarketingFetch({ ...ME(VIEW), ...LIST, 'GET /marketing/campaigns/report': () => ok(campaignReportList()) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);
    await user.click(await screen.findByRole('button', { name: 'Hisobot' }));
    await screen.findByRole('table', { name: 'Kampaniyalar hisoboti' });
    const before = callsTo('GET', '/marketing/campaigns/report').length;
    const from = screen.getByLabelText('Boshlanishi');
    await user.clear(from);
    await user.type(from, '2020-01-01');
    expect(await screen.findByRole('alert')).toHaveTextContent('366 kun');
    expect(callsTo('GET', '/marketing/campaigns/report').length).toBe(before);
  });
});
