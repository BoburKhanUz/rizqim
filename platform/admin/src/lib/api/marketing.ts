'use client';

import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BACKEND_PREFIX, call, download, type DownloadedFile } from './client';

// Marketing (P4-31, docs/API.md "Marketing"): banners and promotions, promo codes with their usage numbers, categories. Typed by
// hand until the generated client is regenerated (the shapes follow AdminMarketing*Controller). Money is a decimal string
// ("5000.00"), times are ISO 8601 (Asia/Tashkent). Every change carries a `reason`; deleting also needs the step-up (the shell
// asks for it on a 403 reauth_required). Files go as multipart/form-data (a FormData body), flags as "1"/"0".

export interface Named {
  id: number;
  name: string;
}

// --- Banners and promotions -------------------------------------------------------------------------------------------

export const BANNER_STATUSES = ['live', 'scheduled', 'ended', 'inactive'] as const;
export type BannerStatus = (typeof BANNER_STATUSES)[number];

export interface Banner {
  id: number;
  title: string;
  image_url: string | null;
  // The admin path of the image (below /api/v1/admin), shown with imageSrc()
  image_preview: string | null;
  store: Named | null;
  product: (Named & { store_id: number }) | null;
  is_active: boolean;
  starts_at: string | null;
  ends_at: string | null;
  sort_order: number;
  status: BannerStatus;
  status_label: string;
  created_at: string | null;
  updated_at: string | null;
}

export interface BannerList {
  data: Banner[];
  statuses: Record<string, string>;
}

// What the Mini App's home screen lists right now
export interface PreviewBanner {
  id: number;
  title: string;
  image_url: string | null;
  image_preview: string | null;
  store_uuid: string | null;
  product_id: number | null;
}

export interface BannerInput {
  title?: string;
  // A new picture (required for a new banner)
  image?: File | null;
  store_id?: number | null;
  product_id?: number | null;
  is_active?: boolean;
  // ISO 8601 with its offset, or null to clear
  starts_at?: string | null;
  ends_at?: string | null;
  reason: string;
}

// --- Promo codes -------------------------------------------------------------------------------------------------------------

export const CODE_STATUSES = ['active', 'inactive', 'expired', 'exhausted'] as const;
export type CodeStatus = (typeof CODE_STATUSES)[number];
export type CodeType = 'percentage' | 'fixed';

export interface PromoCode {
  id: number;
  code: string;
  type: CodeType;
  type_label: string;
  // A percent for `percentage`, so'm for `fixed`
  value: string;
  min_order_amount: string;
  max_discount_amount: string | null;
  usage_limit: number | null;
  per_user_limit: number | null;
  store: Named | null;
  is_active: boolean;
  expires_at: string | null;
  status: CodeStatus;
  status_label: string;
  // new_customers / returned_30d (T4): customers whose first order was with the code / who ordered again within 30 days; they can
  // go DOWN later as orders are refunded or cancelled. Optional: an older backend does not send them.
  stats: { uses: number; unique_customers: number; discount_total: string; gmv: string; new_customers?: number; returned_30d?: number };
  // Some order carries the code: what it gives can no longer change
  locked: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface PromoCodeCard extends PromoCode {
  recent_orders: Array<{ uuid: string; status: string; discount: string; total: string; created_at: string | null }>;
}

export interface PromoCodePage {
  data: PromoCode[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  statuses: Record<string, string>;
  types: Record<string, string>;
}

export interface CodeFilters {
  q: string;
  status: CodeStatus | '';
  page: number;
}

export const DEFAULT_CODE_FILTERS: CodeFilters = { q: '', status: '', page: 1 };

export interface CodeInput {
  code?: string;
  type?: CodeType;
  value?: string;
  min_order_amount?: string | null;
  max_discount_amount?: string | null;
  usage_limit?: number | null;
  per_user_limit?: number | null;
  store_id?: number | null;
  is_active?: boolean;
  expires_at?: string | null;
  reason: string;
}

// --- Categories --------------------------------------------------------------------------------------------------------------

export interface Category {
  id: number;
  uuid: string;
  name: string;
  slug: string;
  parent: Named | null;
  image_url: string | null;
  image_preview: string | null;
  sort_order: number;
  is_active: boolean;
  products_count: number;
  children_count: number;
  updated_at: string | null;
}

export interface CategoryInput {
  name?: string;
  parent_id?: number | null;
  is_active?: boolean;
  image?: File | null;
  remove_image?: boolean;
  reason: string;
}

// --- Campaigns (T3 step 4, docs/API.md "marketing/campaigns") ---------------------------------------------------------------

export const CAMPAIGN_STATUS_FILTERS = ['active', 'inactive'] as const;
export type CampaignStatusFilter = (typeof CAMPAIGN_STATUS_FILTERS)[number] | 'all';
export const CAMPAIGN_CHANNELS = ['telegram_ads', 'instagram', 'flyer', 'influencer', 'store_qr', 'landing', 'other'] as const;
export type CampaignChannel = (typeof CAMPAIGN_CHANNELS)[number];
export const QR_TARGETS = ['bot', 'miniapp', 'landing'] as const;
export type QrTarget = (typeof QR_TARGETS)[number];
export type QrFormat = 'png' | 'svg';
export type CampaignStatus = 'active' | 'scheduled' | 'ended' | 'inactive';

export interface Campaign {
  id: number;
  uuid: string;
  code: string;
  name: string;
  channel: CampaignChannel;
  channel_label: string;
  store: Named | null;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;
  status: CampaignStatus;
  status_label: string;
  cost: string | null;
  notes: string | null;
  // The Telegram links are null while the bot's username is not configured
  links: { miniapp: string | null; bot: string | null; landing: string };
  signups: number;
  created_at: string | null;
  updated_at: string | null;
}

export interface CampaignCard extends Campaign {
  counts: { signups: number; with_phone: number; pending: number };
  // Whether attribution is switched on: while false links and QR work, nothing is counted
  collecting: boolean;
}

export interface CampaignPage {
  data: Campaign[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  collecting: boolean;
  statuses: Record<string, string>;
  channels: Record<string, string>;
}

export interface CampaignFilters {
  q: string;
  status: CampaignStatusFilter;
  channel: CampaignChannel | '';
  page: number;
}

export const DEFAULT_CAMPAIGN_FILTERS: CampaignFilters = { q: '', status: 'all', channel: '', page: 1 };

export interface CampaignInput {
  name?: string;
  channel?: CampaignChannel;
  // Create only; empty = the server makes one
  code?: string;
  store_id?: number | null;
  starts_at?: string | null;
  ends_at?: string | null;
  cost?: string | null;
  notes?: string | null;
  reason: string;
}

// --- Reports (T4 step 17, docs/API.md "kampaniya, do'st taklifi va sayt hisobotlari") ----------------------------------------

export interface ReportPeriod {
  from: string;
  to: string;
  days: number;
  timezone: string;
  basis: string;
}

// gmv_* / commission_* are null while the customer rollup is off or has never run ("not counted", never 0)
export interface CampaignTotals {
  visits: number;
  landing_visits: number;
  signups: number;
  phone_verified: number;
  first_orders: number;
  orders: number;
  gmv_30d: string | null;
  gmv_all: string | null;
  commission_30d: string | null;
  commission_all: string | null;
  cost_per_first_order: string | null;
}

export interface CampaignReportRow extends CampaignTotals {
  id: number;
  code: string;
  name: string;
  channel: CampaignChannel;
  channel_label: string;
  store: Named | null;
}

export interface CampaignReportList {
  period: ReportPeriod;
  collecting: boolean;
  computed_at: string | null;
  money_computed_at: string | null;
  rows: CampaignReportRow[];
}

export interface CampaignDay {
  date: string;
  visits: number;
  landing_visits: number;
  signups: number;
  first_orders: number;
  orders: number;
  gmv: string;
  commission: string;
}

export interface CampaignReportOne {
  campaign: { id: number; code: string; name: string; channel: CampaignChannel; channel_label: string; cost: string | null };
  period: ReportPeriod;
  collecting: boolean;
  computed_at: string | null;
  money_computed_at: string | null;
  window_days: number;
  totals: CampaignTotals;
  series: CampaignDay[];
}

export interface Reward {
  count: number;
  amount: string;
}

export interface ReferralReport {
  period: ReportPeriod;
  referrers: number;
  referred_signups: number;
  referred_first_orders: number;
  // null = counted live from the orders; a time = from the nightly rollup
  first_orders_computed_at: string | null;
  referred_gmv: string;
  rewards: Reward & { platform_paid: Reward; legacy_store_paid: Reward; clawed_back: Reward };
  // phone is masked unless the member has pii.view (a reveal is audited by the backend)
  top: Array<{ user_id: number; name: string | null; phone: string | null; invited: number; rewarded: number; reward_amount: string }>;
}

export interface LandingReport {
  period: ReportPeriod;
  collecting: boolean;
  total: number;
  series: Array<{ date: string; visits: number }>;
  by_path: Array<{ path: string; visits: number }>;
  by_source: Array<{ utm_source: string; utm_medium: string; visits: number }>;
  by_campaign: Array<{ utm_campaign: string; campaign: Named | null; visits: number }>;
  by_referrer: Array<{ host: string; visits: number }>;
  by_lang: Array<{ lang: string; visits: number }>;
}

export interface ReportRange {
  from: string;
  to: string;
}

// --- Pickers -----------------------------------------------------------------------------------------------------------------

export interface Lookup {
  stores: Named[];
  products: Array<Named & { store_id: number }>;
}

// --- Calls -------------------------------------------------------------------------------------------------------------------

const data = async <T>(promise: ReturnType<typeof call>): Promise<T> => (await promise).data as T;
const compact = (filters: object): Record<string, string | number> => {
  const query: Record<string, string | number> = {};
  for (const [name, value] of Object.entries(filters)) if (value !== '' && value !== null && value !== undefined) query[name] = value as string | number;
  return query;
};

// A path the backend gave (image_preview) as the address an <img> loads through the proxy (same origin, the session cookie)
export const imageSrc = (path: string | null): string | undefined => (path ? `${BACKEND_PREFIX}${path}` : undefined);

// Fields of a change as multipart/form-data: a flag is "1"/"0", an empty value clears (Laravel reads "" as null)
function form(fields: Record<string, string | number | boolean | File | null | undefined>): FormData {
  const body = new FormData();
  for (const [name, value] of Object.entries(fields)) {
    if (value === undefined) continue;
    if (value === null) body.set(name, '');
    else if (typeof value === 'boolean') body.set(name, value ? '1' : '0');
    else if (typeof value === 'number') body.set(name, String(value));
    else body.set(name, value);
  }
  return body;
}

const bannerBody = (input: BannerInput) => {
  const { image, ...rest } = input;
  return image ? form({ ...rest, image }) : rest;
};

export const listBanners = (status: BannerStatus | '', signal?: AbortSignal) => data<BannerList>(call('GET', '/marketing/promos', { query: compact({ status }), signal }));
export const previewBanners = (signal?: AbortSignal) => data<{ data: PreviewBanner[] }>(call('GET', '/marketing/promos/preview', { signal }));
export const createBanner = (input: BannerInput & { title: string; image: File }) => data<Banner>(call('POST', '/marketing/promos', { body: form({ ...input }) }));
export const updateBanner = (id: number, input: BannerInput) => data<Banner>(call('POST', `/marketing/promos/${id}`, { body: bannerBody(input) }));
export const orderBanners = (ids: number[], reason: string) => data<BannerList>(call('PUT', '/marketing/promos/order', { body: { ids, reason } }));
export const deleteBanner = (id: number, reason: string) => data<{ id: number }>(call('DELETE', `/marketing/promos/${id}`, { body: { reason } }));

export const listCodes = (filters: CodeFilters, signal?: AbortSignal) => data<PromoCodePage>(call('GET', '/marketing/promo-codes', { query: { ...compact(filters), per_page: 30 }, signal }));
export const getCode = (id: number, signal?: AbortSignal) => data<PromoCodeCard>(call('GET', `/marketing/promo-codes/${id}`, { signal }));
export const createCode = (input: CodeInput & { code: string; type: CodeType; value: string }) => data<PromoCodeCard>(call('POST', '/marketing/promo-codes', { body: input }));
export const updateCode = (id: number, input: CodeInput) => data<PromoCodeCard>(call('PATCH', `/marketing/promo-codes/${id}`, { body: input }));
export const setCodeActive = (id: number, active: boolean, reason: string) => data<PromoCodeCard>(call('POST', `/marketing/promo-codes/${id}/${active ? 'activate' : 'deactivate'}`, { body: { reason } }));
export const deleteCode = (id: number, reason: string) => data<{ id: number }>(call('DELETE', `/marketing/promo-codes/${id}`, { body: { reason } }));

export const listCampaigns = (filters: CampaignFilters, signal?: AbortSignal) =>
  data<CampaignPage>(call('GET', '/marketing/campaigns', { query: { ...compact({ status: filters.status === 'all' ? '' : filters.status, channel: filters.channel, search: filters.q, page: filters.page }), per_page: 30 }, signal }));
export const getCampaign = (id: number, signal?: AbortSignal) => data<CampaignCard>(call('GET', `/marketing/campaigns/${id}`, { signal }));
export const createCampaign = (input: CampaignInput & { name: string; channel: CampaignChannel }) => data<CampaignCard>(call('POST', '/marketing/campaigns', { body: input }));
export const updateCampaign = (id: number, input: CampaignInput) => data<CampaignCard>(call('PATCH', `/marketing/campaigns/${id}`, { body: input }));
export const setCampaignActive = (id: number, active: boolean, reason: string) => data<CampaignCard>(call('POST', `/marketing/campaigns/${id}/${active ? 'activate' : 'deactivate'}`, { body: { reason } }));
// The QR image of one of a campaign's links, as a file (the proxy hands it on as an attachment)
export const downloadCampaignQr = (id: number, code: string, target: QrTarget, format: QrFormat): Promise<DownloadedFile> =>
  download(`/marketing/campaigns/${id}/qr`, { target, format }, `rizqim-${code}-${target}.${format}`);

export const getCampaignReports = (range: ReportRange, signal?: AbortSignal) => data<CampaignReportList>(call('GET', '/marketing/campaigns/report', { query: { ...range }, signal }));
export const getCampaignReport = (id: number, range: ReportRange, signal?: AbortSignal) => data<CampaignReportOne>(call('GET', `/marketing/campaigns/${id}/report`, { query: { ...range }, signal }));
export const downloadCampaignsExport = (range: ReportRange): Promise<DownloadedFile> => download('/exports/campaigns', { ...range }, 'rizqim-campaigns.xlsx');
export const getReferralReport = (range: ReportRange, signal?: AbortSignal) => data<ReferralReport>(call('GET', '/marketing/referrals', { query: { ...range }, signal }));
export const getLandingReport = (range: ReportRange, signal?: AbortSignal) => data<LandingReport>(call('GET', '/marketing/landing', { query: { ...range }, signal }));

export const listCategories = (signal?: AbortSignal) => data<{ data: Category[] }>(call('GET', '/marketing/categories', { signal }));
export const createCategory = (input: CategoryInput & { name: string }) => {
  const { image, ...rest } = input;
  return data<Category>(call('POST', '/marketing/categories', { body: image ? form({ ...rest, image }) : rest }));
};
export const updateCategory = (id: number, input: CategoryInput) => {
  const { image, ...rest } = input;
  return data<Category>(call('POST', `/marketing/categories/${id}`, { body: image ? form({ ...rest, image }) : rest }));
};
export const orderCategories = (ids: number[], reason: string) => data<{ data: Category[] }>(call('PUT', '/marketing/categories/order', { body: { ids, reason } }));
export const deleteCategory = (id: number, reason: string) => data<{ id: number }>(call('DELETE', `/marketing/categories/${id}`, { body: { reason } }));

export const lookup = (query: { q?: string; store_id?: number }, signal?: AbortSignal) => data<Lookup>(call('GET', '/marketing/lookup', { query: compact(query), signal }));

// --- Hooks -------------------------------------------------------------------------------------------------------------------

export const MARKETING_KEYS = {
  all: ['admin-marketing'] as const,
  banners: (status: BannerStatus | '') => ['admin-marketing', 'banners', status] as const,
  preview: ['admin-marketing', 'preview'] as const,
  codes: (filters: CodeFilters) => ['admin-marketing', 'codes', filters] as const,
  code: (id: number) => ['admin-marketing', 'code', id] as const,
  campaigns: (filters: CampaignFilters) => ['admin-marketing', 'campaigns', filters] as const,
  campaign: (id: number) => ['admin-marketing', 'campaign', id] as const,
  campaignReports: (range: ReportRange) => ['admin-marketing', 'campaign-reports', range] as const,
  campaignReport: (id: number, range: ReportRange) => ['admin-marketing', 'campaign-report', id, range] as const,
  referrals: (range: ReportRange) => ['admin-marketing', 'referrals', range] as const,
  landing: (range: ReportRange) => ['admin-marketing', 'landing', range] as const,
  categories: ['admin-marketing', 'categories'] as const,
  lookup: (query: object) => ['admin-marketing', 'lookup', query] as const,
};

// A write refreshes everything of the section (a banner's change also moves the preview, a code's the card and the list)
function useMarketingWrite<I, R>(fn: (input: I) => Promise<R>) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: fn,
    onSuccess: () => client.invalidateQueries({ queryKey: MARKETING_KEYS.all }),
  });
}

export const useBanners = (status: BannerStatus | '', enabled = true) =>
  useQuery({ queryKey: MARKETING_KEYS.banners(status), queryFn: ({ signal }) => listBanners(status, signal), enabled, placeholderData: keepPreviousData });
export const useBannerPreview = (enabled = true) => useQuery({ queryKey: MARKETING_KEYS.preview, queryFn: ({ signal }) => previewBanners(signal), enabled });
export const useCreateBanner = () => useMarketingWrite(createBanner);
export const useUpdateBanner = () => useMarketingWrite(({ id, ...input }: BannerInput & { id: number }) => updateBanner(id, input));
export const useOrderBanners = () => useMarketingWrite(({ ids, reason }: { ids: number[]; reason: string }) => orderBanners(ids, reason));
export const useDeleteBanner = () => useMarketingWrite(({ id, reason }: { id: number; reason: string }) => deleteBanner(id, reason));

export const useCodes = (filters: CodeFilters, enabled = true) =>
  useQuery({ queryKey: MARKETING_KEYS.codes(filters), queryFn: ({ signal }) => listCodes(filters, signal), enabled, placeholderData: keepPreviousData });
export const useCode = (id: number | null, enabled = true) =>
  useQuery({ queryKey: MARKETING_KEYS.code(id ?? 0), queryFn: ({ signal }) => getCode(id as number, signal), enabled: enabled && id !== null });
export const useCreateCode = () => useMarketingWrite(createCode);
export const useUpdateCode = () => useMarketingWrite(({ id, ...input }: CodeInput & { id: number }) => updateCode(id, input));
export const useSetCodeActive = () => useMarketingWrite(({ id, active, reason }: { id: number; active: boolean; reason: string }) => setCodeActive(id, active, reason));
export const useDeleteCode = () => useMarketingWrite(({ id, reason }: { id: number; reason: string }) => deleteCode(id, reason));

export const useCampaigns = (filters: CampaignFilters, enabled = true) =>
  useQuery({ queryKey: MARKETING_KEYS.campaigns(filters), queryFn: ({ signal }) => listCampaigns(filters, signal), enabled, placeholderData: keepPreviousData });
export const useCampaign = (id: number | null, enabled = true) =>
  useQuery({ queryKey: MARKETING_KEYS.campaign(id ?? 0), queryFn: ({ signal }) => getCampaign(id as number, signal), enabled: enabled && id !== null });
export const useCreateCampaign = () => useMarketingWrite(createCampaign);
export const useUpdateCampaign = () => useMarketingWrite(({ id, ...input }: CampaignInput & { id: number }) => updateCampaign(id, input));
export const useSetCampaignActive = () => useMarketingWrite(({ id, active, reason }: { id: number; active: boolean; reason: string }) => setCampaignActive(id, active, reason));

export const useCampaignReports = (range: ReportRange, enabled = true) =>
  useQuery({ queryKey: MARKETING_KEYS.campaignReports(range), queryFn: ({ signal }) => getCampaignReports(range, signal), enabled, placeholderData: keepPreviousData });
export const useCampaignReport = (id: number | null, range: ReportRange, enabled = true) =>
  useQuery({ queryKey: MARKETING_KEYS.campaignReport(id ?? 0, range), queryFn: ({ signal }) => getCampaignReport(id as number, range, signal), enabled: enabled && id !== null, placeholderData: keepPreviousData });
export const useReferralReport = (range: ReportRange, enabled = true) =>
  useQuery({ queryKey: MARKETING_KEYS.referrals(range), queryFn: ({ signal }) => getReferralReport(range, signal), enabled, placeholderData: keepPreviousData });
export const useLandingReport = (range: ReportRange, enabled = true) =>
  useQuery({ queryKey: MARKETING_KEYS.landing(range), queryFn: ({ signal }) => getLandingReport(range, signal), enabled, placeholderData: keepPreviousData });

export const useCategories = (enabled = true) => useQuery({ queryKey: MARKETING_KEYS.categories, queryFn: ({ signal }) => listCategories(signal), enabled });
export const useCreateCategory = () => useMarketingWrite(createCategory);
export const useUpdateCategory = () => useMarketingWrite(({ id, ...input }: CategoryInput & { id: number }) => updateCategory(id, input));
export const useOrderCategories = () => useMarketingWrite(({ ids, reason }: { ids: number[]; reason: string }) => orderCategories(ids, reason));
export const useDeleteCategory = () => useMarketingWrite(({ id, reason }: { id: number; reason: string }) => deleteCategory(id, reason));

// The store / product picker: results of a search (a few at a time)
export const useLookup = (query: { q: string; store_id?: number }, enabled = true) =>
  useQuery({ queryKey: MARKETING_KEYS.lookup(query), queryFn: ({ signal }) => lookup(query, signal), enabled, placeholderData: keepPreviousData, staleTime: 30_000 });
