import userEvent from '@testing-library/user-event';
import { screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { json, meBody, ok, renderPage } from '@/test/helpers';
import { landingReport, mockMarketingFetch, referralReport } from './fixtures';
import { LandingTab } from './LandingTab';
import { ReferralsTab } from './ReferralsTab';

const ME = { 'GET /auth/me': () => json(meBody()) };

describe('ReferralsTab', () => {
  it('shows counts, rewards and clawbacks apart, the masked phone and the note not to add the reports', async () => {
    const { callsTo } = mockMarketingFetch({ ...ME, 'GET /marketing/referrals': () => ok(referralReport()) });
    renderPage(<ReferralsTab />);

    const counts = await screen.findByLabelText("Do'st taklifi sonlari");
    expect(counts).toHaveTextContent('Taklif qilganlar');
    expect(counts).toHaveTextContent('Buyurtmalardan jonli sanalgan');
    const rewards = screen.getByLabelText('Bonuslar');
    expect(rewards).toHaveTextContent("Berilgan bonuslar jami30 000 so'm (6 ta)");
    expect(screen.getByTestId('ref-clawed-back')).toHaveTextContent("Qaytarib olingan (alohida, ayirilmagan)5 000 so'm (1 ta)");
    const top = screen.getByRole('table', { name: "Eng ko'p taklif qilganlar" });
    expect(within(top).getByText('+998 90 *** ** 67')).toBeInTheDocument();
    expect(screen.getByText(/kampaniya va do'st taklifi hisobotlarini qo'shmang/i)).toBeInTheDocument();
    expect(callsTo('GET', '/marketing/referrals')[0]?.query.get('from')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it('names the rollup time of the first orders when they were not counted live', async () => {
    mockMarketingFetch({ ...ME, 'GET /marketing/referrals': () => ok(referralReport({ first_orders_computed_at: '2026-12-07T00:30:00+05:00', top: [] })) });
    renderPage(<ReferralsTab />);
    expect(await screen.findByText(/Tungi jamlanmadan:/)).toBeInTheDocument();
    expect(screen.getByText("Bu davrda taklif yo'q")).toBeInTheDocument();
  });
});

describe('ReferralsTab phone', () => {
  it('shows a dash for a missing phone and says whether numbers are masked', async () => {
    mockMarketingFetch({ ...ME, 'GET /marketing/referrals': () => ok(referralReport({ top: [{ user_id: 8, name: null, phone: null, invited: 1, rewarded: 0, reward_amount: '0.00' }] })) });
    renderPage(<ReferralsTab />);
    const top = await screen.findByRole('table', { name: "Eng ko'p taklif qilganlar" });
    expect(within(top).getAllByText('—')).toHaveLength(2);
    expect(screen.getByText(/to'liq ko'rsatilgan|yashirin/)).toBeInTheDocument();
  });
});

describe('report refetch failure', () => {
  it('shows the error, not the old numbers, when a changed period fails to load', async () => {
    let calls = 0;
    mockMarketingFetch({ ...ME, 'GET /marketing/landing': () => (++calls === 1 ? ok(landingReport()) : json({ success: false, message: 'Server xatosi.' }, 500)) });
    const user = userEvent.setup();
    renderPage(<LandingTab />);
    expect(await screen.findByTestId('landing-total')).toHaveTextContent('90');
    const from = screen.getByLabelText('Boshlanishi');
    await user.clear(from);
    await user.type(from, '2026-11-01');
    expect(await screen.findByRole('alert')).toHaveTextContent("Ma'lumot yuklanmadi");
    expect(screen.queryByTestId('landing-total')).not.toBeInTheDocument();
  });
});

describe('LandingTab', () => {
  it("labels visits as page views, not people, and lists every breakdown", async () => {
    mockMarketingFetch({ ...ME, 'GET /marketing/landing': () => ok(landingReport()) });
    renderPage(<LandingTab />);

    expect(await screen.findByTestId('landing-total')).toHaveTextContent('90');
    expect(screen.getByText("Sahifa ko'rishlar jami")).toBeInTheDocument();
    expect(screen.getByText(/odamlar soni emas/)).toBeInTheDocument();
    expect(screen.getByRole('table', { name: "Sahifalar bo'yicha" })).toHaveTextContent('/partners');
    expect(screen.getByRole('table', { name: "Kampaniya bo'yicha" })).toHaveTextContent('Instagram dekabr (k_ab12cd34)');
    expect(screen.getByRole('table', { name: 'Qayerdan kelgan' })).toHaveTextContent('instagram.com');
    expect(screen.queryByText("Statistika hali yig'ilmayapti")).not.toBeInTheDocument();
  });

  it('says calmly that nothing is collected and does not show a fake zero', async () => {
    mockMarketingFetch({ ...ME, 'GET /marketing/landing': () => ok(landingReport({ collecting: false, total: 0, series: [], by_path: [], by_source: [], by_campaign: [], by_referrer: [], by_lang: [] })) });
    renderPage(<LandingTab />);
    expect(await screen.findByText("Statistika hali yig'ilmayapti")).toBeInTheDocument();
    expect(screen.getByTestId('landing-total')).toHaveTextContent('—');
  });

  it('says the old counts are shown when collecting is off but counts exist, and names the other bucket', async () => {
    mockMarketingFetch({ ...ME, 'GET /marketing/landing': () => ok(landingReport({ collecting: false, by_lang: [{ lang: 'other', visits: 4 }] })) });
    renderPage(<LandingTab />);
    expect(await screen.findByText("Statistika hozir yig'ilmayapti; oldin sanalganlar ko'rinadi")).toBeInTheDocument();
    expect(screen.getByRole('table', { name: "Til bo'yicha" })).toHaveTextContent('Boshqa');
  });
});
