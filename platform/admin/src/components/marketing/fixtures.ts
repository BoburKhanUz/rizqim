import { vi } from 'vitest';
import { ADMIN, type Call } from '@/test/helpers';
import type { Banner, Campaign, CampaignCard, CampaignPage, CampaignReportList, CampaignReportOne, CampaignTotals, Category, LandingReport, ReferralReport, PromoCode, PromoCodeCard, PromoCodePage } from '@/lib/api/marketing';

// Builders for the Marketing tests: one realistic row each, overridden per test.

export const banner = (overrides: Partial<Banner> = {}): Banner => ({
  id: 1,
  title: 'Dekabr aksiyasi',
  image_url: 'https://rizqim.test/storage/promos/dekabr.png',
  image_preview: '/marketing/promos/1/image?v=1',
  store: { id: 12, name: 'Lazzat Oshxona' },
  product: null,
  is_active: true,
  starts_at: null,
  ends_at: null,
  sort_order: 1,
  status: 'live',
  status_label: "Ko'rinmoqda",
  created_at: '2026-10-20T10:00:00+05:00',
  updated_at: '2026-10-20T10:00:00+05:00',
  ...overrides,
});

export const bannerList = (rows: Banner[] = [banner(), banner({ id: 2, title: 'Yangi yil', sort_order: 2, store: null, status: 'scheduled', starts_at: '2026-12-25T09:00:00+05:00' })]) => ({
  data: rows,
  statuses: { live: "Ko'rinmoqda", scheduled: 'Rejalashtirilgan', ended: 'Tugagan', inactive: "O'chiq" },
});

export const code = (overrides: Partial<PromoCode> = {}): PromoCode => ({
  id: 1,
  code: 'YANGI10',
  type: 'percentage',
  type_label: 'Foiz',
  value: '10.00',
  min_order_amount: '50000.00',
  max_discount_amount: '8000.00',
  usage_limit: 100,
  per_user_limit: 1,
  store: null,
  is_active: true,
  expires_at: '2026-12-31T23:59:00+05:00',
  status: 'active',
  status_label: 'Faol',
  stats: { uses: 12, unique_customers: 9, discount_total: '84000.00', gmv: '1250000.00' },
  locked: true,
  created_at: '2026-10-01T10:00:00+05:00',
  updated_at: '2026-10-01T10:00:00+05:00',
  ...overrides,
});

export const codeCard = (overrides: Partial<PromoCodeCard> = {}): PromoCodeCard => ({
  ...code(),
  recent_orders: [{ uuid: 'ab12cd34-1111-4222-8333-444455556666', status: 'delivered', discount: '8000.00', total: '92000.00', created_at: '2026-10-27T13:00:00+05:00' }],
  ...overrides,
});

export const codePage = (rows: PromoCode[] = [code(), code({ id: 2, code: 'BEPUL5000', type: 'fixed', value: '5000.00', max_discount_amount: null, usage_limit: null, per_user_limit: null, locked: false, stats: { uses: 0, unique_customers: 0, discount_total: '0.00', gmv: '0.00' } })], overrides: Partial<PromoCodePage> = {}): PromoCodePage => ({
  data: rows,
  current_page: 1,
  last_page: 1,
  per_page: 30,
  total: rows.length,
  statuses: { active: 'Faol', inactive: "O'chirilgan", expired: 'Muddati tugagan', exhausted: 'Limit tugagan' },
  types: { percentage: 'Foiz', fixed: 'Belgilangan summa' },
  ...overrides,
});

export const campaign = (overrides: Partial<Campaign> = {}): Campaign => ({
  id: 5,
  uuid: 'a0000000-0000-4000-8000-000000000005',
  code: 'k_ab12cd34',
  name: 'Instagram dekabr',
  channel: 'instagram',
  channel_label: 'Instagram',
  store: null,
  starts_at: '2026-12-01T09:00:00+05:00',
  ends_at: null,
  is_active: true,
  status: 'active',
  status_label: 'Faol',
  cost: '500000.00',
  notes: null,
  links: { miniapp: 'https://t.me/rizqim_bot/app?startapp=c_k_ab12cd34', bot: 'https://t.me/rizqim_bot?start=c_k_ab12cd34', landing: 'https://rizqim.uz/?utm_campaign=k_ab12cd34' },
  signups: 14,
  created_at: '2026-12-01T09:00:00+05:00',
  updated_at: '2026-12-01T09:00:00+05:00',
  ...overrides,
});

export const campaignCard = (overrides: Partial<CampaignCard> = {}): CampaignCard => ({ ...campaign(), counts: { signups: 14, with_phone: 9, pending: 3 }, collecting: true, ...overrides });

export const campaignPage = (
  rows: Campaign[] = [campaign(), campaign({ id: 6, code: 'flayer1', name: 'Flayer Chilonzor', channel: 'flyer', channel_label: 'Flayer', is_active: false, status: 'inactive', status_label: "O'chirilgan", signups: 0, cost: null })],
  overrides: Partial<CampaignPage> = {},
): CampaignPage => ({
  data: rows,
  current_page: 1,
  last_page: 1,
  per_page: 30,
  total: rows.length,
  collecting: true,
  statuses: { active: 'Faol', scheduled: 'Rejalashtirilgan', ended: 'Tugagan', inactive: "O'chirilgan" },
  channels: { instagram: 'Instagram', flyer: 'Flayer' },
  ...overrides,
});

export const category = (overrides: Partial<Category> = {}): Category => ({
  id: 1,
  uuid: 'c0000000-0000-4000-8000-000000000001',
  name: 'Taomlar',
  slug: 'taomlar',
  parent: null,
  image_url: null,
  image_preview: null,
  sort_order: 1,
  is_active: true,
  products_count: 14,
  children_count: 1,
  updated_at: '2026-10-20T10:00:00+05:00',
  ...overrides,
});

export const categoryList = (): Category[] => [
  category(),
  category({ id: 2, uuid: 'c0000000-0000-4000-8000-000000000002', name: 'Burgerlar', slug: 'burgerlar', parent: { id: 1, name: 'Taomlar' }, sort_order: 2, products_count: 6, children_count: 0 }),
  category({ id: 3, uuid: 'c0000000-0000-4000-8000-000000000003', name: 'Ichimliklar', slug: 'ichimliklar', sort_order: 3, products_count: 0, children_count: 0, is_active: false }),
];

// --- fetch ---------------------------------------------------------------------------------------------------------------

type Handler = (request: Request) => Response | Promise<Response>;

// Like the shared mockFetch (test/helpers), but a multipart/form-data body is read too: its fields, and each file as {name, size, type}
export function mockMarketingFetch(routes: Record<string, Handler>) {
  const calls: Call[] = [];
  const fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    const request = input instanceof Request ? input : new Request(new URL(String(input), 'http://localhost:3000'), init);
    const url = new URL(request.url);
    const method = request.method;
    let body: unknown = null;
    if (method !== 'GET') {
      if ((request.headers.get('content-type') ?? '').startsWith('multipart/form-data')) {
        const fields: Record<string, unknown> = {};
        for (const [name, value] of (await request.clone().formData()).entries()) fields[name] = typeof value === 'string' ? value : { name: value.name, size: value.size, type: value.type };
        body = fields;
      } else {
        const text = await request.clone().text();
        body = text ? JSON.parse(text) : null;
      }
    }
    calls.push({ method, path: url.pathname.replace(ADMIN, ''), query: url.searchParams, body, headers: request.headers });
    const key = `${method} ${url.pathname.replace(ADMIN, '')}`;
    const handler = routes[key];
    if (!handler) throw new Error(`Unexpected request: ${key}`);
    return handler(request);
  });
  vi.stubGlobal('fetch', fetchMock);
  return { fetchMock, calls, callsTo: (method: string, path: string) => calls.filter((call) => call.method === method && call.path === path) };
}

// --- Reports (T4 step 17) ----------------------------------------------------------------------------------------------------

const PERIOD = { from: '2026-12-01', to: '2026-12-07', days: 7, timezone: 'Asia/Tashkent', basis: 'created_at' };

export const totals = (overrides: Partial<CampaignTotals> = {}): CampaignTotals => ({
  visits: 120,
  landing_visits: 40,
  signups: 14,
  phone_verified: 9,
  first_orders: 5,
  orders: 8,
  gmv_30d: '640000.00',
  gmv_all: '700000.00',
  commission_30d: '64000.00',
  commission_all: '70000.00',
  cost_per_first_order: '100000.00',
  ...overrides,
});

export const campaignReportList = (overrides: Partial<CampaignReportList> = {}): CampaignReportList => ({
  period: PERIOD,
  collecting: true,
  computed_at: '2026-12-07T12:00:00+05:00',
  money_computed_at: '2026-12-07T00:30:00+05:00',
  rows: [
    { id: 5, code: 'k_ab12cd34', name: 'Instagram dekabr', channel: 'instagram', channel_label: 'Instagram', store: null, ...totals() },
    { id: 6, code: 'flayer1', name: 'Flayer Chilonzor', channel: 'flyer', channel_label: 'Flayer', store: { id: 12, name: 'Lazzat Oshxona' }, ...totals({ signups: 2, first_orders: 0, cost_per_first_order: null }) },
  ],
  ...overrides,
});

export const campaignReportOne = (overrides: Partial<CampaignReportOne> = {}): CampaignReportOne => ({
  campaign: { id: 5, code: 'k_ab12cd34', name: 'Instagram dekabr', channel: 'instagram', channel_label: 'Instagram', cost: '500000.00' },
  period: PERIOD,
  collecting: true,
  computed_at: '2026-12-07T12:00:00+05:00',
  money_computed_at: '2026-12-07T00:30:00+05:00',
  window_days: 30,
  totals: totals(),
  series: [
    { date: '2026-12-01', visits: 50, landing_visits: 10, signups: 6, first_orders: 2, orders: 3, gmv: '240000.00', commission: '24000.00' },
    { date: '2026-12-02', visits: 70, landing_visits: 30, signups: 8, first_orders: 3, orders: 5, gmv: '400000.00', commission: '40000.00' },
  ],
  ...overrides,
});

export const referralReport = (overrides: Partial<ReferralReport> = {}): ReferralReport => ({
  period: PERIOD,
  referrers: 3,
  referred_signups: 7,
  referred_first_orders: 4,
  first_orders_computed_at: null,
  referred_gmv: '320000.00',
  rewards: {
    count: 6,
    amount: '30000.00',
    platform_paid: { count: 5, amount: '25000.00' },
    legacy_store_paid: { count: 1, amount: '5000.00' },
    clawed_back: { count: 1, amount: '5000.00' },
  },
  top: [{ user_id: 7, name: 'Ali Valiyev', phone: '+998 90 *** ** 67', invited: 4, rewarded: 3, reward_amount: '15000.00' }],
  ...overrides,
});

export const landingReport = (overrides: Partial<LandingReport> = {}): LandingReport => ({
  period: PERIOD,
  collecting: true,
  total: 90,
  series: [
    { date: '2026-12-01', visits: 40 },
    { date: '2026-12-02', visits: 50 },
  ],
  by_path: [{ path: '/', visits: 70 }, { path: '/partners', visits: 20 }],
  by_source: [{ utm_source: 'instagram', utm_medium: 'social', visits: 30 }],
  by_campaign: [{ utm_campaign: 'k_ab12cd34', campaign: { id: 5, name: 'Instagram dekabr' }, visits: 25 }, { utm_campaign: 'other', campaign: null, visits: 3 }],
  by_referrer: [{ host: 'instagram.com', visits: 28 }],
  by_lang: [{ lang: 'uz', visits: 80 }, { lang: 'ru', visits: 10 }],
  ...overrides,
});
