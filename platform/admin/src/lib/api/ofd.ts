'use client';

import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError, call } from './client';
import { POS_KEYS, POS_POLL_MS, type Named, type Page } from './pos';

// OFD marketpleys (F to'lqini, D qadami; docs/API.md "OFD marketpleys", docs/OPERATIONS.md 43-bo'lim): RIZQIM's own receipts of
// online marketplace orders — the platform's state and VFMs, each store's readiness with its switch, the send journal, the sales
// whose receipt is stuck and the daily reports (/pos/ofd endpoints, AdminPosOfdController). Reads: devices.view; writes:
// stores.manage, a step-up and a reason. Money is a decimal string, times are ISO 8601. The API never sends the signed document
// or a customer's phone.

export interface OfdTerminal {
  terminal_id: string;
  environment: string;
  status: 'standby' | 'active' | 'retired';
  current: boolean;
  not_before: string;
  not_after: string;
  days_left: number;
  valid: boolean;
  last_receipt_seq: number;
  key_name: string;
  fingerprint: string;
  activated_at: string | null;
  retired_at: string | null;
  signature_rejected_at: string | null;
  open_receipts: number;
}

export interface OfdOverview {
  enabled: boolean;
  environment: string;
  ready: boolean;
  problems: { code: string; text: string }[];
  commissioner_tin: string | null;
  terminals: OfdTerminal[];
  receipts: { pending: number; failed: number; uncertain: number; blocked: number; manual_refunds: number; last_accepted_at: string | null };
  stores: { enabled: number; komitent_missing: number };
  daily_report: { terminal_id: string; report_date: string; status: string; sent_at: string | null } | null;
}

export type KomitentStatus = 'registered' | 'missing' | 'manual' | null;
export interface OfdKomitent {
  status: KomitentStatus;
  checked_at: string | null;
  detail: string | null;
}

export interface OfdStoreRow {
  id: number;
  name: string;
  enabled: boolean;
  ready: boolean;
  fiscal_enabled: boolean;
  komitent_id_kind: 'tin' | 'pinfl' | null;
  komitent_id: string | null;
  komitent: OfdKomitent;
}

export interface OfdMxikProblem {
  mxik: string;
  package_code: string | null;
  problem: string;
  text: string;
  replacement: string | null;
  products: Named[];
  charges: string[];
}

export interface OfdStoreCard {
  store: Named;
  enabled: boolean;
  ready: boolean;
  can_enable: boolean;
  commissioner_tin: string | null;
  komitent: OfdKomitent;
  local: {
    fiscal_enabled: boolean;
    komitent_id_kind: 'tin' | 'pinfl' | null;
    komitent_id: string | null;
    products_missing_mxik: number;
    products_missing_package: number;
    products_missing_package_sample: Named[];
    charges_missing_mxik: string[];
    charges_missing_package: string[];
  };
  last_check: {
    checked_at: string;
    vat: { status: string; payer: boolean | null; tax_regime: string; detail: string | null };
    mxik: { status: string; detail: string | null; checked: number; problems: OfdMxikProblem[] };
  } | null;
}

export const OFD_ROW_STATUSES = ['allocated', 'accepted', 'rejected', 'replaced'] as const;
export type OfdRowStatus = (typeof OFD_ROW_STATUSES)[number];

export interface OfdReceiptRow {
  id: number;
  receipt_uuid: string;
  store: Named | null;
  order: { id: number; short_code: string | null } | null;
  terminal_id: string;
  receipt_seq: number;
  kind: number;
  is_refund: boolean;
  amount: string;
  vat: string;
  status: OfdRowStatus;
  uncertain: boolean;
  // The OFD may hold this number: unanswered now, or refused after an unanswered send. Such a sale is never built again
  may_be_registered: boolean;
  sends: number;
  receipt_status: 'pending' | 'failed' | 'issued' | null;
  error: string | null;
  ofd_code: number | null;
  ofd_message: string | null;
  receipt_time: string;
  created_at: string | null;
  last_sent_at: string | null;
  accepted_at: string | null;
  fiscal_sign: string | null;
  qr_url: string | null;
  non_fiscal: boolean;
  retryable: boolean;
  superseded: boolean;
  payment_id: number | null;
  rebuildable: boolean;
  rebuild_refusal: string | null;
}

export interface OfdSaleRow {
  payment_id: number;
  store: Named | null;
  order: { id: number; short_code: string | null } | null;
  provider: string;
  amount: string;
  paid_at: string | null;
  // manual_refund: the order was cancelled, the money goes back by hand (Click, Payme) and the refund receipt is still owed
  status: 'blocked' | 'failed' | 'manual_refund';
  problems: { code: string; text: string }[];
  receipt_uuid: string | null;
  rebuildable: boolean;
  rebuild_refusal: string | null;
}

export interface OfdDailyReportRow {
  id: number;
  terminal_id: string;
  report_date: string;
  status: 'pending' | 'accepted' | 'failed';
  attempts: number;
  sent_at: string | null;
  receipts: number;
  sales: string;
  refunds: string;
  vat: string;
  ofd_code: number | null;
  ofd_message: string | null;
}

// What a retry or a rebuild answers: the receipt afterwards and its journal rows; `message` is the server's sentence
export interface OfdSendResult {
  receipt_uuid: string;
  status: 'pending' | 'failed' | 'issued';
  error: string | null;
  rebuilt?: number;
  amount?: string;
  rows: OfdReceiptRow[];
  message: string;
}

export interface OfdStoreFilters {
  scope: 'rollout' | 'enabled' | 'all';
  q: string;
  page: number;
}
export const DEFAULT_OFD_STORE_FILTERS: OfdStoreFilters = { scope: 'rollout', q: '', page: 1 };

export interface OfdReceiptFilters {
  status: OfdRowStatus | '';
  uncertain: boolean;
  may_be_registered: boolean;
  store_id: string;
  q: string;
  page: number;
}
export const DEFAULT_OFD_RECEIPT_FILTERS: OfdReceiptFilters = { status: '', uncertain: false, may_be_registered: false, store_id: '', q: '', page: 1 };

export interface OfdSaleFilters {
  status: 'open' | 'blocked' | 'failed' | 'manual_refund';
  store_id: string;
  page: number;
}
export const DEFAULT_OFD_SALE_FILTERS: OfdSaleFilters = { status: 'open', store_id: '', page: 1 };

const data = async <T>(promise: ReturnType<typeof call>): Promise<T> => (await promise).data as T;
const withMessage = async <T>(promise: ReturnType<typeof call>): Promise<T & { message: string }> => {
  const answer = await promise;
  return { ...(answer.data as T), message: answer.message };
};
const compact = (filters: object): Record<string, string | number> => {
  const query: Record<string, string | number> = {};
  for (const [name, value] of Object.entries(filters)) {
    if (value === '' || value === false || value === null || value === undefined) continue;
    query[name] = value === true ? 1 : (value as string | number);
  }
  return query;
};

export const getOfdOverview = (signal?: AbortSignal) => data<OfdOverview>(call('GET', '/pos/ofd/overview', { signal }));
export const listOfdStores = (filters: OfdStoreFilters, signal?: AbortSignal) => data<Page<OfdStoreRow>>(call('GET', '/pos/ofd/stores', { query: { ...compact(filters), per_page: 30 }, signal }));
export const getOfdStore = (id: number, signal?: AbortSignal) => data<OfdStoreCard>(call('GET', `/pos/ofd/stores/${id}`, { signal }));
export const checkOfdStore = (id: number) => data<OfdStoreCard>(call('POST', `/pos/ofd/stores/${id}/check`, { body: {} }));
export const switchOfdStore = (id: number, input: { enabled: boolean; reason: string }) => withMessage<OfdStoreCard>(call('POST', `/pos/ofd/stores/${id}/switch`, { body: input }));
export const confirmOfdKomitent = (id: number, input: { registered: boolean; detail?: string; reason: string }) => withMessage<OfdStoreCard>(call('POST', `/pos/ofd/stores/${id}/komitent`, { body: input }));
export const listOfdReceipts = (filters: OfdReceiptFilters, signal?: AbortSignal) => data<Page<OfdReceiptRow>>(call('GET', '/pos/ofd/receipts', { query: { ...compact(filters), per_page: 30 }, signal }));
export const retryOfdReceipt = (uuid: string, reason: string) => withMessage<Omit<OfdSendResult, 'message'>>(call('POST', `/pos/ofd/receipts/${encodeURIComponent(uuid)}/retry`, { body: { reason } }));
export const listOfdSales = (filters: OfdSaleFilters, signal?: AbortSignal) => data<Page<OfdSaleRow>>(call('GET', '/pos/ofd/sales', { query: { ...compact(filters), per_page: 30 }, signal }));
export const rebuildOfdSale = (paymentId: number, reason: string) => withMessage<Omit<OfdSendResult, 'message'>>(call('POST', `/pos/ofd/sales/${paymentId}/rebuild`, { body: { reason } }));
export const manualRefundOfdSale = (paymentId: number, reason: string) => withMessage<Omit<OfdSendResult, 'message'>>(call('POST', `/pos/ofd/sales/${paymentId}/manual-refund`, { body: { reason } }));
export const listOfdDailyReports = (page: number, signal?: AbortSignal) => data<Page<OfdDailyReportRow>>(call('GET', '/pos/ofd/daily-reports', { query: { page, per_page: 30 }, signal }));

// Under the section's key, so every POS write refreshes these too
export const OFD_KEYS = {
  all: [...POS_KEYS.all, 'ofd'] as const,
  overview: [...POS_KEYS.all, 'ofd', 'overview'] as const,
  stores: (filters: OfdStoreFilters) => [...POS_KEYS.all, 'ofd', 'stores', filters] as const,
  store: (id: number) => [...POS_KEYS.all, 'ofd', 'store', id] as const,
  receipts: (filters: OfdReceiptFilters) => [...POS_KEYS.all, 'ofd', 'receipts', filters] as const,
  sales: (filters: OfdSaleFilters) => [...POS_KEYS.all, 'ofd', 'sales', filters] as const,
  dailyReports: (page: number) => [...POS_KEYS.all, 'ofd', 'daily-reports', page] as const,
};

export const useOfdOverview = (enabled = true) => useQuery({ queryKey: OFD_KEYS.overview, queryFn: ({ signal }) => getOfdOverview(signal), enabled, refetchInterval: POS_POLL_MS });
export const useOfdStores = (filters: OfdStoreFilters, enabled = true) =>
  useQuery({ queryKey: OFD_KEYS.stores(filters), queryFn: ({ signal }) => listOfdStores(filters, signal), enabled, placeholderData: keepPreviousData });
export const useOfdStore = (id: number | null) => useQuery({ queryKey: OFD_KEYS.store(id ?? 0), queryFn: ({ signal }) => getOfdStore(id as number, signal), enabled: id !== null });
export const useOfdReceipts = (filters: OfdReceiptFilters, enabled = true) =>
  useQuery({ queryKey: OFD_KEYS.receipts(filters), queryFn: ({ signal }) => listOfdReceipts(filters, signal), enabled, placeholderData: keepPreviousData, refetchInterval: POS_POLL_MS });
export const useOfdSales = (filters: OfdSaleFilters, enabled = true) =>
  useQuery({ queryKey: OFD_KEYS.sales(filters), queryFn: ({ signal }) => listOfdSales(filters, signal), enabled, placeholderData: keepPreviousData, refetchInterval: POS_POLL_MS });
export const useOfdDailyReports = (page: number, enabled = true) =>
  useQuery({ queryKey: OFD_KEYS.dailyReports(page), queryFn: ({ signal }) => listOfdDailyReports(page, signal), enabled, placeholderData: keepPreviousData });

function useOfdWrite<I, R>(fn: (input: I) => Promise<R>) {
  const client = useQueryClient();
  // Also after a refusal: what the server refused for (a receipt accepted meanwhile, a rebuild by someone else) is on the lists
  return useMutation({ mutationFn: fn, onSettled: () => client.invalidateQueries({ queryKey: POS_KEYS.all }) });
}

export const useCheckOfdStore = () => useOfdWrite((id: number) => checkOfdStore(id));
export const useSwitchOfdStore = () => useOfdWrite(({ id, ...input }: { id: number; enabled: boolean; reason: string }) => switchOfdStore(id, input));
export const useConfirmOfdKomitent = () => useOfdWrite(({ id, ...input }: { id: number; registered: boolean; detail?: string; reason: string }) => confirmOfdKomitent(id, input));
export const useRetryOfdReceipt = () => useOfdWrite(({ uuid, reason }: { uuid: string; reason: string }) => retryOfdReceipt(uuid, reason));
export const useRebuildOfdSale = () => useOfdWrite(({ paymentId, reason }: { paymentId: number; reason: string }) => rebuildOfdSale(paymentId, reason));
export const useManualRefundOfdSale = () => useOfdWrite(({ paymentId, reason }: { paymentId: number; reason: string }) => manualRefundOfdSale(paymentId, reason));

// `data.problems` of a refused rebuild (422 still_blocked): what the store still has to fix
export function refusalProblems(error: unknown): { code: string; text: string }[] {
  const problems = error instanceof ApiError ? error.data.problems : null;
  if (!Array.isArray(problems)) return [];
  return problems.filter((problem): problem is { code: string; text: string } => typeof problem === 'object' && problem !== null && typeof (problem as { text?: unknown }).text === 'string' && typeof (problem as { code?: unknown }).code === 'string');
}
