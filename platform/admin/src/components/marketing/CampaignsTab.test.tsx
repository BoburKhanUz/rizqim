import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { json, meBody, ok, refusal, renderPage, stubFileSaving } from '@/test/helpers';
import { campaignCard, campaignPage, mockMarketingFetch } from './fixtures';
import { CampaignsTab } from './CampaignsTab';

const ME = (permissions: string[]) => ({ 'GET /auth/me': () => json(meBody({ permissions: permissions.map((name) => `admin.${name}`) })) });
const MANAGE = ['marketing.view', 'marketing.manage'];
const LIST = { 'GET /marketing/campaigns': () => ok(campaignPage()) };

afterEach(() => {
  vi.restoreAllMocks();
});

async function reasonDialog(user: ReturnType<typeof userEvent.setup>, name: string, reason: string, confirm: string) {
  const dialog = await screen.findByRole('dialog', { name });
  const button = within(dialog).getByRole('button', { name: confirm });
  expect(button).toBeDisabled();
  await user.type(within(dialog).getByLabelText('Sabab'), reason);
  expect(button).toBeEnabled();
  await user.click(button);
  return dialog;
}

describe('CampaignsTab', () => {
  it('lists the campaigns with channel, status and signups, and sends the filters', async () => {
    const { callsTo } = mockMarketingFetch({ ...ME(MANAGE), ...LIST });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);

    const list = await screen.findByRole('list', { name: "Kampaniyalar ro'yxati" });
    const first = within(list).getAllByRole('listitem')[0]!;
    expect(within(first).getByRole('heading', { name: 'Instagram dekabr' })).toBeInTheDocument();
    expect(within(first).getByText('Faol')).toBeInTheDocument();
    expect(first.textContent).toContain('k_ab12cd34');
    expect(within(first).getByText('14')).toBeInTheDocument();
    expect(screen.getByText('Jami: 2')).toBeInTheDocument();
    expect(screen.queryByText(/Statistika hali yoqilmagan/)).not.toBeInTheDocument();

    await user.type(screen.getByLabelText('Kampaniya qidirish'), 'flayer');
    await waitFor(() => expect(callsTo('GET', '/marketing/campaigns').at(-1)?.query.get('search')).toBe('flayer'));
    await user.click(screen.getByRole('button', { name: "O'chirilgan" }));
    await waitFor(() => expect(callsTo('GET', '/marketing/campaigns').at(-1)?.query.get('status')).toBe('inactive'));
    await user.selectOptions(screen.getByLabelText("Reklama joyi bo'yicha"), 'flyer');
    await waitFor(() => expect(callsTo('GET', '/marketing/campaigns').at(-1)?.query.get('channel')).toBe('flyer'));
  });

  it('limits the search box to the 50 characters the server accepts', async () => {
    mockMarketingFetch({ ...ME(MANAGE), ...LIST });
    renderPage(<CampaignsTab />);
    expect(await screen.findByLabelText('Kampaniya qidirish')).toHaveAttribute('maxlength', '50');
  });

  it('says that nothing is counted while collecting is off', async () => {
    mockMarketingFetch({ ...ME(MANAGE), 'GET /marketing/campaigns': () => ok(campaignPage(undefined, { collecting: false })) });
    renderPage(<CampaignsTab />);

    expect(await screen.findByText('Statistika hali yoqilmagan — havolalar va QR ishlaydi, lekin hech narsa sanalmaydi')).toBeInTheDocument();
  });

  it('hides every write button from a member without marketing.manage', async () => {
    mockMarketingFetch({ ...ME(['marketing.view']), ...LIST });
    renderPage(<CampaignsTab />);

    await screen.findByRole('list', { name: "Kampaniyalar ro'yxati" });
    expect(screen.queryByRole('button', { name: 'Yangi kampaniya' })).not.toBeInTheDocument();
    expect(screen.queryByRole('switch')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /tahrirlash/ })).not.toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: /haqida batafsil/ })).toHaveLength(2);
  });

  it('creates a campaign with a typed code and a reason', async () => {
    const { callsTo } = mockMarketingFetch({ ...ME(MANAGE), ...LIST, 'POST /marketing/campaigns': () => ok(campaignCard(), {}) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);

    await user.click(await screen.findByRole('button', { name: 'Yangi kampaniya' }));
    const dialog = await screen.findByRole('dialog', { name: 'Yangi kampaniya' });
    await user.type(within(dialog).getByLabelText('Nomi'), 'Bloger yanvar');
    await user.selectOptions(within(dialog).getByLabelText('Reklama joyi'), 'influencer');
    await user.type(within(dialog).getByLabelText('Kod'), 'Yanvar_1');
    await user.type(within(dialog).getByLabelText('Sabab'), 'Yanvar reklamasi');
    await user.click(within(dialog).getByRole('button', { name: 'Saqlash' }));

    await waitFor(() => expect(callsTo('POST', '/marketing/campaigns')).toHaveLength(1));
    expect(callsTo('POST', '/marketing/campaigns')[0]!.body).toEqual({ name: 'Bloger yanvar', channel: 'influencer', code: 'yanvar_1', reason: 'Yanvar reklamasi' });
    expect(await screen.findByText('Kampaniya yaratildi.')).toBeInTheDocument();
  });

  it('checks the form before sending: a bad code and an end before the start', async () => {
    const { callsTo } = mockMarketingFetch({ ...ME(MANAGE), ...LIST });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);

    await user.click(await screen.findByRole('button', { name: 'Yangi kampaniya' }));
    const dialog = await screen.findByRole('dialog', { name: 'Yangi kampaniya' });
    await user.type(within(dialog).getByLabelText('Nomi'), 'Test');
    await user.type(within(dialog).getByLabelText('Kod'), 'a b');
    expect(await within(dialog).findByText(/Kod 3–32 belgi/)).toBeInTheDocument();
    await user.clear(within(dialog).getByLabelText('Kod'));
    await user.type(within(dialog).getByLabelText('Boshlanishi'), '2026-12-10T10:00');
    await user.type(within(dialog).getByLabelText('Tugashi'), '2026-12-09T10:00');
    expect(await within(dialog).findByText("Tugash vaqti boshlanishdan keyin bo'lishi kerak.")).toBeInTheDocument();
    await user.type(within(dialog).getByLabelText('Sabab'), 'Sinov uchun');
    expect(within(dialog).getByRole('button', { name: 'Saqlash' })).toBeDisabled();
    expect(callsTo('POST', '/marketing/campaigns')).toHaveLength(0);
  });

  it.each([
    ['code_taken', /Bu kod band\. Kodlar qayta/],
    ['code_reserved', /restoranlar kodlari uchun band/],
  ])('shows the backend refusal %s at the code field', async (reason, text) => {
    mockMarketingFetch({ ...ME(MANAGE), ...LIST, 'POST /marketing/campaigns': () => refusal(422, 'Rad etildi.', { reason }, { code: reason }) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);

    await user.click(await screen.findByRole('button', { name: 'Yangi kampaniya' }));
    const dialog = await screen.findByRole('dialog', { name: 'Yangi kampaniya' });
    await user.type(within(dialog).getByLabelText('Nomi'), 'Test');
    await user.type(within(dialog).getByLabelText('Kod'), 'r1a_xyz');
    await user.type(within(dialog).getByLabelText('Sabab'), 'Sinov uchun');
    await user.click(within(dialog).getByRole('button', { name: 'Saqlash' }));

    expect(await within(dialog).findByText(text)).toBeInTheDocument();
    expect(screen.getByRole('dialog', { name: 'Yangi kampaniya' })).toBeInTheDocument();
  });

  it('switches a campaign off only with a reason', async () => {
    const { callsTo } = mockMarketingFetch({ ...ME(MANAGE), ...LIST, 'POST /marketing/campaigns/5/deactivate': () => ok(campaignCard({ is_active: false })) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);

    await user.click(await screen.findByRole('switch', { name: "Instagram dekabr kampaniyasini o'chirish" }));
    await reasonDialog(user, "Kampaniyani o'chirish", 'Reklama tugadi', "O'chirish");

    await waitFor(() => expect(callsTo('POST', '/marketing/campaigns/5/deactivate')).toHaveLength(1));
    expect(callsTo('POST', '/marketing/campaigns/5/deactivate')[0]!.body).toEqual({ reason: 'Reklama tugadi' });
    expect(await screen.findByText("Kampaniya o'chirildi.")).toBeInTheDocument();
  });

  it('switches a campaign on with a reason', async () => {
    const { callsTo } = mockMarketingFetch({ ...ME(MANAGE), ...LIST, 'POST /marketing/campaigns/6/activate': () => ok(campaignCard({ id: 6 })) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);

    await user.click(await screen.findByRole('switch', { name: 'Flayer Chilonzor kampaniyasini yoqish' }));
    await reasonDialog(user, 'Kampaniyani yoqish', 'Qayta boshlandi', 'Yoqish');
    await waitFor(() => expect(callsTo('POST', '/marketing/campaigns/6/activate')).toHaveLength(1));
  });

  it('saves only what was changed when a campaign is edited', async () => {
    const { callsTo } = mockMarketingFetch({ ...ME(MANAGE), ...LIST, 'PATCH /marketing/campaigns/5': () => ok(campaignCard({ name: 'Yangi nom' })) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);

    await user.click(await screen.findByRole('button', { name: 'Instagram dekabr kampaniyasini tahrirlash' }));
    const dialog = await screen.findByRole('dialog', { name: 'Instagram dekabr kampaniyasini tahrirlash' });
    expect(within(dialog).getByLabelText('Kod')).toBeDisabled();
    await user.clear(within(dialog).getByLabelText('Nomi'));
    await user.type(within(dialog).getByLabelText('Nomi'), 'Yangi nom');
    await user.type(within(dialog).getByLabelText('Sabab'), 'Nomi tuzatildi');
    await user.click(within(dialog).getByRole('button', { name: 'Saqlash' }));

    await waitFor(() => expect(callsTo('PATCH', '/marketing/campaigns/5')).toHaveLength(1));
    expect(callsTo('PATCH', '/marketing/campaigns/5')[0]!.body).toEqual({ name: 'Yangi nom', reason: 'Nomi tuzatildi' });
  });

  it('shows the links of a card, copies one and downloads a QR through the proxied path', async () => {
    const saved = stubFileSaving();
    const { callsTo } = mockMarketingFetch({
      ...ME(['marketing.view']),
      ...LIST,
      'GET /marketing/campaigns/5': () => ok(campaignCard()),
      'GET /marketing/campaigns/5/qr': () => new Response('<svg/>', { status: 200, headers: { 'Content-Type': 'image/svg+xml', 'Content-Disposition': 'attachment; filename="rizqim-k_ab12cd34-bot.svg"' } }),
    });
    const user = userEvent.setup();
    const writeText = vi.spyOn(navigator.clipboard, 'writeText');
    renderPage(<CampaignsTab />);

    await user.click(await screen.findByRole('button', { name: 'Instagram dekabr kampaniyasi haqida batafsil' }));
    const dialog = await screen.findByRole('dialog', { name: 'Kampaniya: Instagram dekabr' });
    expect(await within(dialog).findByText('https://t.me/rizqim_bot?start=c_k_ab12cd34')).toBeInTheDocument();
    expect(within(dialog).getByText('9')).toBeInTheDocument();

    await user.click(within(dialog).getByRole('button', { name: 'Telegram bot havolasidan nusxa olish' }));
    await waitFor(() => expect(writeText).toHaveBeenCalledWith('https://t.me/rizqim_bot?start=c_k_ab12cd34'));

    await user.click(within(dialog).getByRole('button', { name: 'Telegram bot QR (SVG)' }));
    await waitFor(() => expect(saved).toEqual(['rizqim-k_ab12cd34-bot.svg']));
    const call = callsTo('GET', '/marketing/campaigns/5/qr')[0]!;
    expect(call.query.get('target')).toBe('bot');
    expect(call.query.get('format')).toBe('svg');
  });

  it('says a link does not exist while the bot name is not configured', async () => {
    mockMarketingFetch({ ...ME(['marketing.view']), ...LIST, 'GET /marketing/campaigns/5': () => ok(campaignCard({ links: { miniapp: null, bot: null, landing: 'https://rizqim.uz/?utm_campaign=k' }, collecting: false })) });
    const user = userEvent.setup();
    renderPage(<CampaignsTab />);

    await user.click(await screen.findByRole('button', { name: 'Instagram dekabr kampaniyasi haqida batafsil' }));
    const dialog = await screen.findByRole('dialog', { name: 'Kampaniya: Instagram dekabr' });
    expect(await within(dialog).findAllByText("Bot nomi sozlanmagan: havola yo'q")).toHaveLength(2);
    expect(within(dialog).queryByRole('button', { name: 'Telegram bot QR (PNG)' })).not.toBeInTheDocument();
    expect(within(dialog).getByRole('button', { name: 'Sayt QR (PNG)' })).toBeInTheDocument();
  });
});
