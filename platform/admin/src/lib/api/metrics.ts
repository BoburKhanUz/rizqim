'use client';

import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { download, get, type DownloadedFile } from './client';

// Ko'rsatkichlar (P4-31, docs/API.md "Ko'rsatkichlar") and the Excel exports of the lists ("Excel eksport"). Typed by hand
// until the generated client is regenerated (the shapes follow AdminMetricsController / AdminExportController). Money is a
// decimal string ("120000.00"), percents are strings with one decimal ("4.2"), months are "YYYY-MM" (Asia/Tashkent).

export const METRICS_MONTHS = [6, 12, 24] as const;
export const DEFAULT_MONTHS = 12;

export interface MrrChange {
  direction: 'up' | 'down' | 'same';
  // Against the start of the month
  amount: string;
  percent: string | null;
}

export interface MetricsCards {
  mrr: string;
  mrr_change: MrrChange;
  arr: string;
  paying_stores: number;
  trialing_stores: number;
  // MRR per paying store; null when none pays
  arpa: string | null;
  active_stores: number;
  // The latest finished month
  churn_rate: string | null;
  churn_month: string | null;
  gmv_month: string;
  commission_month: string;
  // false while the Bugun aggregate lacks days of the month
  revenue_complete: boolean;
}

export interface MetricsSeriesPoint {
  month: string;
  partial: boolean;
  mrr: string;
  paying_stores: number;
  trialing_stores: number;
  active_stores: number;
}

export interface MovementPart {
  mrr: string;
  stores: number;
}

export interface MovementMonth {
  month: string;
  partial: boolean;
  opening: string;
  closing: string;
  new: MovementPart;
  expansion: MovementPart;
  contraction: MovementPart;
  churned: MovementPart;
  net_new: string;
  paying_stores: number;
  trialing_stores: number;
}

export interface ChurnMonth {
  month: string;
  partial: boolean;
  active_at_start: number;
  active_at_end: number;
  churned: number;
  went_inactive: number;
  subscription_ended: number;
  rate: string | null;
  revenue_rate: string | null;
}

export interface RevenueMonth {
  month: string;
  partial: boolean;
  orders: number;
  gmv: string;
  commission: string;
  subscription_revenue: string;
  missing_days: number;
  complete: boolean;
}

export interface MetricsOverview {
  timezone: string;
  generated_at: string;
  months: number;
  cards: MetricsCards;
  series: MetricsSeriesPoint[];
  movement: MovementMonth[];
  churn: ChurnMonth[];
  revenue: RevenueMonth[];
}

export interface FunnelStage {
  stage: string;
  label: string;
  reached: number;
  share: string | null;
  median_days: number | null;
  samples: number;
}

export interface Funnel {
  months: number;
  from: string;
  applications: number;
  active: number;
  rejected: number;
  open: number;
  conversion: string | null;
  median_days_to_active: number | null;
  stages: FunnelStage[];
}

export const getMetrics = (months: number, refresh: boolean, signal?: AbortSignal) =>
  get<MetricsOverview>('/metrics', { query: { months, refresh: refresh ? 1 : undefined }, signal });
export const getFunnel = (months: number, signal?: AbortSignal) => get<Funnel>('/metrics/funnel', { query: { months }, signal });

export const METRICS_KEYS = {
  all: ['admin-metrics'] as const,
  overview: (months: number) => ['admin-metrics', 'overview', months] as const,
  funnel: (months: number) => ['admin-metrics', 'funnel', months] as const,
};

const POLL_MS = 5 * 60_000;

export const useMetrics = (months: number, enabled = true) =>
  useQuery({ queryKey: METRICS_KEYS.overview(months), queryFn: ({ signal }) => getMetrics(months, false, signal), enabled, placeholderData: keepPreviousData, refetchInterval: POLL_MS });

export const useFunnel = (months: number, enabled = true) =>
  useQuery({ queryKey: METRICS_KEYS.funnel(months), queryFn: ({ signal }) => getFunnel(months, signal), enabled, placeholderData: keepPreviousData, refetchInterval: POLL_MS });

// --- T4: Mijozlar, Kogorta, Voronka (docs/API.md "T4, 15-qadam" and "T4, 16-qadam") ------------------------------------------
// Counts and sums only, never a person. `collecting: false` = the statistics are switched off: the shape is the same, all zero.
// A null figure is "not counted / not available yet" and is shown as "—", never as 0.

export const CUSTOMER_MONTHS = [6, 12, 24] as const;
export type CustomerOrdersBucket = '1' | '2' | '3-4' | '5-9' | '10+';
export type StoresCountBucket = '1' | '2' | '3+';
export type AcquisitionKind = 'organic' | 'referral' | 'campaign' | 'store_link';
export type CohortSegment = 'all' | 'organic' | 'referral' | 'campaign' | 'store_link';
export const COHORT_SEGMENTS: readonly CohortSegment[] = ['all', 'organic', 'referral', 'campaign', 'store_link'];
export type FunnelStepKey = 'app_open' | 'store_view' | 'add_to_cart' | 'checkout_start' | 'order_placed' | 'confirmed' | 'delivered';

export interface CustomerMonth {
  month: string;
  new: number;
  returning: number;
  active: number;
  repeat_rate: string | null;
  returned_30d: string | null;
  orders: number;
  frequency: string | null;
  gmv: string;
}

export interface CustomersReport {
  timezone: string;
  collecting: boolean;
  computed_at: string | null;
  months: CustomerMonth[];
  totals: { customers: number; repeat_customers: number; gmv: string; commission: string; ltv_gmv: string | null; ltv_commission: string | null };
  histogram: { bucket: CustomerOrdersBucket; customers: number }[];
  stores_per_customer: { bucket: StoresCountBucket; customers: number }[];
  first_channel: { channel: string; label: string; customers: number }[];
  acquisition: { kind: AcquisitionKind; customers: number; gmv: string }[];
}

export interface CohortRow {
  cohort: string;
  customers: number;
  retention: (string | null)[];
  ltv_gmv: (string | null)[];
  ltv_commission: (string | null)[];
}

export interface CohortsReport {
  timezone: string;
  segment: CohortSegment;
  campaign: { id: number; name: string } | null;
  collecting: boolean;
  computed_at: string | null;
  cohorts: CohortRow[];
}

export interface CohortQuery {
  months: number;
  segment: CohortSegment;
  campaign_id: number | null;
}

export interface MiniAppStep {
  step: FunnelStepKey;
  sessions: number;
  of_previous: string | null;
  of_first: string | null;
}

export interface MiniAppFunnel {
  period: { from: string; to: string; days: number; timezone: string; basis: string };
  collecting: boolean;
  data_since: string | null;
  computed_at: string | null;
  users_daily_sum: number;
  orders_without_session: number;
  steps: MiniAppStep[];
  series: { date: string; sessions: number; order_sessions: number; delivered_sessions: number }[];
  by_platform: { platform: number; label?: string; sessions: number; order_sessions: number }[];
}

export interface MiniAppFunnelQuery {
  from: string;
  to: string;
  platform: number | null;
  // 0 = visits without a campaign; null = all
  campaign_id: number | null;
}

export const MINI_APP_PLATFORMS: readonly { value: number; label: string }[] = [
  { value: 1, label: 'iOS' },
  { value: 2, label: 'Android' },
  { value: 3, label: 'Telegram Desktop' },
  { value: 4, label: 'macOS' },
  { value: 5, label: 'Web' },
  { value: 6, label: 'Web A' },
];
export const MINI_APP_MAX_DAYS = 93;

const compactQuery = (query: Record<string, string | number | null | undefined>) => Object.fromEntries(Object.entries(query).filter(([, value]) => value !== null && value !== undefined && value !== ''));

export const getCustomersReport = (months: number, signal?: AbortSignal) => get<CustomersReport>('/metrics/customers', { query: { months }, signal });
export const getCohortsReport = (query: CohortQuery, signal?: AbortSignal) =>
  get<CohortsReport>('/metrics/cohorts', { query: compactQuery({ months: query.months, segment: query.segment, campaign_id: query.segment === 'campaign' ? query.campaign_id : null }), signal });
export const getMiniAppFunnel = (query: MiniAppFunnelQuery, signal?: AbortSignal) =>
  get<MiniAppFunnel>('/metrics/mini-app-funnel', { query: compactQuery({ from: query.from, to: query.to, platform: query.platform, campaign_id: query.campaign_id }), signal });

export const ANALYTICS_KEYS = {
  customers: (months: number) => ['admin-metrics', 'customers', months] as const,
  cohorts: (query: CohortQuery) => ['admin-metrics', 'cohorts', query] as const,
  miniAppFunnel: (query: MiniAppFunnelQuery) => ['admin-metrics', 'mini-app-funnel', query] as const,
};

export const useCustomersReport = (months: number, enabled = true) =>
  useQuery({ queryKey: ANALYTICS_KEYS.customers(months), queryFn: ({ signal }) => getCustomersReport(months, signal), enabled });
export const useCohortsReport = (query: CohortQuery, enabled = true) =>
  useQuery({ queryKey: ANALYTICS_KEYS.cohorts(query), queryFn: ({ signal }) => getCohortsReport(query, signal), enabled });
export const useMiniAppFunnel = (query: MiniAppFunnelQuery, enabled = true) =>
  useQuery({ queryKey: ANALYTICS_KEYS.miniAppFunnel(query), queryFn: ({ signal }) => getMiniAppFunnel(query, signal), enabled });

// --- Excel exports -------------------------------------------------------------------------------------------------------

// The lists that export, and the path under /admin/exports of each (the same filters as the list's own endpoint)
export const EXPORT_PATHS = {
  orders: 'orders',
  stores: 'stores',
  applications: 'store-applications',
  payouts: 'finance/payouts',
  topups: 'finance/topups',
  balances: 'finance/balances',
  invoices: 'pos/invoices',
  devices: 'pos/devices',
  audit: 'audit-logs',
  cohorts: 'cohorts',
  courierPayouts: 'delivery/payouts',
  agentPay: 'agent-pay',
} as const;

export type ExportList = keyof typeof EXPORT_PATHS;

// The list's own filters, as the screen holds them (an interface of strings, numbers and booleans); empty ones are dropped
export type ExportQuery = object;

export function downloadExport(list: ExportList, query: ExportQuery = {}): Promise<DownloadedFile> {
  const clean: Record<string, string | number> = {};
  for (const [name, value] of Object.entries(query)) {
    if (value === undefined || value === null || value === '' || value === false) continue;
    if (value === true) clean[name] = 1;
    else if (typeof value === 'string' || typeof value === 'number') clean[name] = value;
  }
  return download(`/exports/${EXPORT_PATHS[list]}`, clean, `rizqim-${EXPORT_PATHS[list].replace('/', '-')}.xlsx`);
}
