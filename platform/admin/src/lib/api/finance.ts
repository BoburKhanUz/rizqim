'use client';

import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { call, download, type DownloadedFile } from './client';

// Moliya (P4-23, docs/API.md "Moliya"): the payout queue with two-member approval from 1 000 000 so'm, the netting of a
// store's debt ("Hisoblangan — Ushlangan qarz — O'tkaziladi"), top-ups, settlement failures, balances and debts, manual
// adjustments and the monthly revenue report with its Excel export. Typed by hand until the generated client is regenerated
// (the shapes follow AdminFinance*Controller). Money is a decimal string ("120000.00"), times are ISO 8601.

export interface Named {
  id: number;
  name: string;
}

// --- Summary ------------------------------------------------------------------------------------------------------------

export interface FinanceSummary {
  payouts: { pending: number; awaiting_second: number; open_amount: string };
  adjustments: { pending: number };
  settlement_failures: { count: number; gave_up: number };
  topups: { stuck: number };
  balances: { over_limit: number; wallet_total: string; debt_total: string; subscription_debt_total: string };
  threshold: string;
}

// --- Payouts ------------------------------------------------------------------------------------------------------------

export const PAYOUT_FILTERS = ['open', 'pending', 'awaiting_second', 'completed', 'rejected', 'all'] as const;
export type PayoutFilter = (typeof PAYOUT_FILTERS)[number];
export type PayoutStatus = 'pending' | 'awaiting_second' | 'completed' | 'rejected';

export interface NettingLine {
  kind: 'invoice' | 'commission';
  label: string;
  amount: string;
  invoice: { id: number; uuid: string; number: string; period: string } | null;
  transaction_id: number | null;
}

export interface PayoutRow {
  id: number;
  store: Named | null;
  amount: string;
  card: string;
  status: PayoutStatus;
  status_label: string;
  needs_second_approval: boolean;
  first_approval: { by: Named | null; at: string | null; note: string | null } | null;
  netted_amount: string | null;
  transferred_amount: string | null;
  created_at: string | null;
  processed_at: string | null;
}

export interface PayoutCard extends PayoutRow {
  threshold: string;
  notes: string | null;
  resolution_notes: string | null;
  processed_by: Named | null;
  breakdown: { accrued: string; netted: string; transfer: string; preview: boolean; lines: NettingLine[] } | null;
  balances: { wallet: string; debt: string; subscription_debt: string; commission_debt: string; credit_limit: string } | null;
  actions: { can_approve: boolean; can_reject: boolean; approve_completes: boolean };
}

export interface PayoutPage {
  data: PayoutRow[];
  next_cursor: string | null;
  per_page: number;
  counts: { pending: number; awaiting_second: number; open_amount: string };
  threshold: string;
}

// --- Top-ups, settlement failures, balances, ledger -------------------------------------------------------------------

export const TOPUP_STATUSES = ['all', 'pending', 'paid', 'cancelled'] as const;
export type TopupStatus = (typeof TOPUP_STATUSES)[number];

export interface TopupFilters {
  status: TopupStatus;
  provider: '' | 'click' | 'payme';
  stuck: boolean;
}

export interface TopupRow {
  id: number;
  uuid: string;
  store: Named | null;
  amount: string;
  provider: string;
  status: string;
  status_label: string;
  provider_transaction_id: string | null;
  stuck: boolean;
  transaction_id: number | null;
  created_at: string | null;
  paid_at: string | null;
}

export interface TopupPage {
  data: TopupRow[];
  next_cursor: string | null;
  per_page: number;
  counts: { pending: number; stuck: number };
}

export interface SettlementFailure {
  uuid: string;
  short_code: string | null;
  store: Named | null;
  total: string;
  commission: string;
  payment_method: string | null;
  payment_owner: string | null;
  failed_at: string | null;
  attempts: number;
  max_attempts: number;
  gave_up: boolean;
  error: string | null;
}

export const BALANCE_FILTERS = ['all', 'over_limit', 'debt', 'subscription_debt', 'wallet'] as const;
export type BalanceFilter = (typeof BALANCE_FILTERS)[number];

export interface BalanceRow {
  store: Named & { status: string; status_label: string };
  wallet_balance: string;
  debt_balance: string;
  subscription_debt: string;
  commission_debt: string;
  credit_limit: string;
  over_limit: boolean;
  is_order_locked: boolean;
  pending_payouts: string;
}

export interface BalanceTotals {
  over_limit: number;
  wallet_total: string;
  debt_total: string;
  subscription_debt_total: string;
  commission_debt_total: string;
}

export interface BalancePage {
  data: BalanceRow[];
  page: number;
  per_page: number;
  total: number;
  totals: BalanceTotals;
}

export interface LedgerRow {
  id: number;
  type: string;
  amount: string;
  balance_before: string;
  balance_after: string;
  notes: string | null;
  order: { uuid: string; short_code: string | null } | null;
  subscription_invoice: { id: number; number: string; period: string } | null;
  payout_request_id: number | null;
  reference_id: string | null;
  performed_by: Named | null;
  created_at: string | null;
}

export interface LedgerPage {
  store: Named;
  data: LedgerRow[];
  next_cursor: string | null;
  per_page: number;
}

// --- Adjustments --------------------------------------------------------------------------------------------------------

export const ADJUSTMENT_KINDS = ['debt_charge', 'debt_credit', 'debt_payment', 'wallet_credit', 'wallet_debit'] as const;
export type AdjustmentKind = (typeof ADJUSTMENT_KINDS)[number];
export const ADJUSTMENT_FILTERS = ['all', 'pending', 'applied', 'rejected'] as const;
export type AdjustmentFilter = (typeof ADJUSTMENT_FILTERS)[number];

export interface Adjustment {
  id: number;
  uuid: string;
  store: Named | null;
  kind: AdjustmentKind;
  kind_label: string;
  ledger: 'debt' | 'wallet';
  amount: string;
  signed_amount: string;
  reason: string;
  status: 'pending' | 'applied' | 'rejected';
  status_label: string;
  needs_second_approval: boolean;
  requested_by: Named | null;
  requested_at: string | null;
  approved_by: Named | null;
  approved_at: string | null;
  rejected_by: Named | null;
  rejected_at: string | null;
  decision_note: string | null;
  applied_at: string | null;
  document: { name: string; mime: string | null; size: number | null } | null;
  transactions: { ledger: 'debt' | 'wallet'; id: number; type: string; amount: string; balance_before: string; balance_after: string; notes: string | null; subscription_invoice_id: number | null }[];
  mine: boolean;
  can_approve: boolean;
  can_reject: boolean;
}

export interface AdjustmentPage {
  data: Adjustment[];
  next_cursor: string | null;
  per_page: number;
  counts: { pending: number };
  kinds: { value: AdjustmentKind; label: string; ledger: 'debt' | 'wallet'; sign: 1 | -1 }[];
  threshold: string;
}

export interface NewAdjustment {
  store_id: number;
  kind: AdjustmentKind;
  amount: string;
  reason: string;
  document?: File | null;
}

// --- Report -------------------------------------------------------------------------------------------------------------

export interface MonthlyReport {
  period: string;
  timezone: string;
  // Owner decision 3: referral bonuses RIZQIM paid out of its own income in the month (its cost), and what is left after
  // them (`net` = total − referral_bonuses)
  totals: { orders: number; gmv: string; commission: string; commission_refunded: string; subscription: string; total: string; referral_count?: number; referral_bonuses?: string; delivery?: string; net?: string };
  // PHASE8: what RIZQIM's own couriers brought and cost in the month; only in a month that had any (docs/BILLING.md)
  delivery?: { deliveries: number; failed_trips: number; fees: string; courier_pay: string; platform_part: string; refunded: string; commission_kept: string; net: string };
  channels: { channel: string; label: string; orders: number; gmv: string; commission: string; commission_refunded: string }[];
  subscriptions: { invoices: number; invoiced: string; paid: string; outstanding: string };
  stores: { store: Named; orders: number; gmv: string; commission: string; commission_by_channel: Record<string, string>; subscription: string; total: string }[];
}

// Keshbek (users.balance): the month's movements read back from their records, the balances now (the platform's
// liability; negative = debts after a clawback) and the reconciliation of the movements with SUM(users.balance) —
// `difference` is 0 while every balance change left a record (docs/API.md "Keshbek hisoboti")
export interface KeshbekMovement {
  count: number;
  amount: string;
}

export interface KeshbekReport {
  period: string;
  timezone: string;
  as_of: string;
  issued: KeshbekMovement;
  clawed_back: KeshbekMovement;
  legacy_store_paid: KeshbekMovement;
  spent: KeshbekMovement;
  returned: KeshbekMovement;
  // Balances moved from one account to another (an invite row merged into the account that accepted it): net 0, not
  // part of the reconciliation's movement
  transferred: KeshbekMovement;
  // Phase 9 (account deletion): what left the balances with erased accounts (forfeited keshbek less the debts written
  // off; negative when the debts outweigh). A movement: − erased. Optional: an older backend does not send it.
  erased?: KeshbekMovement;
  outstanding: { positive: string; negative: string; net: string; holders: number; debtors: number };
  reconciliation: { opening: string; movement: string; closing: string; after_period: string; expected_now: string; live: string; difference: string };
  // invalid_payload_values: payload values of keshbek payments the report could not read (an amount that is not a plain
  // decimal is not counted; a time without an offset falls back to the payment's created_at)
  unrecorded: { keshbek_orders_without_payment: number; invalid_payload_values: number };
  // T4: information only, not part of the reconciliation. paid_to_stores is GROSS (commission and refunds not subtracted);
  // reversed is what refunds took back from the stores in the month. Optional: an older backend does not send them.
  paid_to_stores?: KeshbekMovement;
  reversed?: KeshbekMovement;
}

// One day of the daily series (T4): `liability` is the SUM of all balances ("Balanslar jami"). holders / unexplained are null when
// not known; a backfilled day is calculated backwards, not measured
export interface KeshbekDay {
  date: string;
  liability: string;
  holders: number | null;
  issued: string;
  clawed_back: string;
  legacy_store_paid: string;
  redeemed: string;
  returned: string;
  // Phase 9: the day's share of the month report's `erased` (a movement: − erased). Optional: an older backend
  erased?: string;
  unexplained: string | null;
  backfilled: boolean;
}

export interface KeshbekDaily {
  period: { from: string; to: string; days: number; timezone: string; basis: string };
  backfilled_from: string | null;
  computed_at: string | null;
  days: KeshbekDay[];
}

// --- Calls --------------------------------------------------------------------------------------------------------------

const data = async <T>(promise: ReturnType<typeof call>): Promise<T> => (await promise).data as T;
const money = (key: string) => ({ headers: { 'Idempotency-Key': key } });

export const getSummary = (signal?: AbortSignal) => data<FinanceSummary>(call('GET', '/finance/summary', { signal }));

export const listPayouts = (status: PayoutFilter, cursor: string | null, signal?: AbortSignal) =>
  data<PayoutPage>(call('GET', '/finance/payouts', { query: { status, per_page: 30, cursor }, signal }));
export const getPayout = (id: number, signal?: AbortSignal) => data<PayoutCard>(call('GET', `/finance/payouts/${id}`, { signal }));
// Money actions carry an Idempotency-Key: one per dialog, so a retried click never runs twice
export const decidePayout = (id: number, decision: 'approve' | 'reject', reason: string, key: string) =>
  data<PayoutCard>(call('POST', `/finance/payouts/${id}/${decision}`, { body: { reason }, ...money(key) }));

export const listTopups = (filters: TopupFilters, cursor: string | null, signal?: AbortSignal) =>
  data<TopupPage>(call('GET', '/finance/topups', { query: { status: filters.status, provider: filters.provider || undefined, stuck: filters.stuck ? 1 : undefined, per_page: 30, cursor }, signal }));

export const listSettlementFailures = (signal?: AbortSignal) =>
  data<{ data: SettlementFailure[]; count: number; max_attempts: number }>(call('GET', '/finance/settlement-failures', { signal }));
export const retrySettlement = (uuid: string, reason: string, key: string) =>
  data<{ booked: boolean; order: SettlementFailure | null }>(call('POST', `/finance/settlement-failures/${encodeURIComponent(uuid)}/retry`, { body: { reason }, ...money(key) }));

export const listBalances = (filter: BalanceFilter, q: string, page: number, signal?: AbortSignal) =>
  data<BalancePage>(call('GET', '/finance/balances', { query: { filter, q: q.trim() || undefined, page, per_page: 30 }, signal }));
export const getLedger = (storeId: number, ledger: 'debt' | 'wallet', cursor: string | null, signal?: AbortSignal) =>
  data<LedgerPage>(call('GET', `/finance/stores/${storeId}/ledger`, { query: { ledger, per_page: 50, cursor }, signal }));

export const listAdjustments = (status: AdjustmentFilter, cursor: string | null, signal?: AbortSignal) =>
  data<AdjustmentPage>(call('GET', '/finance/adjustments', { query: { status, per_page: 30, cursor }, signal }));
export const getAdjustment = (id: number, signal?: AbortSignal) => data<Adjustment>(call('GET', `/finance/adjustments/${id}`, { signal }));

// A document goes as multipart (FormData); without one, plain JSON
export function createAdjustment(input: NewAdjustment, key: string): Promise<Adjustment> {
  const { document, ...fields } = input;
  if (document) {
    const form = new FormData();
    for (const [name, value] of Object.entries(fields)) form.set(name, String(value));
    form.set('document', document, document.name);
    return data<Adjustment>(call('POST', '/finance/adjustments', { body: form, ...money(key) }));
  }
  return data<Adjustment>(call('POST', '/finance/adjustments', { body: fields, ...money(key) }));
}
export const decideAdjustment = (id: number, decision: 'approve' | 'reject', reason: string, key: string) =>
  data<Adjustment>(call('POST', `/finance/adjustments/${id}/${decision}`, { body: { reason }, ...money(key) }));
export const downloadAdjustmentDocument = (adjustment: Pick<Adjustment, 'id' | 'document'>): Promise<DownloadedFile> =>
  download(`/finance/adjustments/${adjustment.id}/document`, undefined, adjustment.document?.name ?? 'hujjat');

export const getMonthlyReport = (period: string, signal?: AbortSignal) => data<MonthlyReport>(call('GET', '/finance/reports/monthly', { query: { period }, signal }));
export const downloadMonthlyReport = (period: string): Promise<DownloadedFile> => download('/finance/reports/monthly/export', { period }, `rizqim-daromad-${period}.xlsx`);
export const getKeshbekReport = (period: string, signal?: AbortSignal) => data<KeshbekReport>(call('GET', '/finance/reports/keshbek', { query: { period }, signal }));
export const getKeshbekDaily = (from: string, to: string, signal?: AbortSignal) => data<KeshbekDaily>(call('GET', '/finance/reports/keshbek/daily', { query: { from, to }, signal }));
export const downloadKeshbekReport = (period: string): Promise<DownloadedFile> => download('/finance/reports/keshbek/export', { period }, `rizqim-keshbek-${period}.xlsx`);

// --- Hooks --------------------------------------------------------------------------------------------------------------

export const FINANCE_KEYS = {
  all: ['admin-finance'] as const,
  summary: ['admin-finance', 'summary'] as const,
  payouts: (status: PayoutFilter) => ['admin-finance', 'payouts', status] as const,
  payout: (id: number) => ['admin-finance', 'payout', id] as const,
  topups: (filters: TopupFilters) => ['admin-finance', 'topups', filters] as const,
  failures: ['admin-finance', 'settlement-failures'] as const,
  balances: (filter: BalanceFilter, q: string, page: number) => ['admin-finance', 'balances', filter, q, page] as const,
  ledger: (storeId: number, ledger: 'debt' | 'wallet') => ['admin-finance', 'ledger', storeId, ledger] as const,
  adjustments: (status: AdjustmentFilter) => ['admin-finance', 'adjustments', status] as const,
  adjustment: (id: number) => ['admin-finance', 'adjustment', id] as const,
  report: (period: string) => ['admin-finance', 'report', period] as const,
  keshbek: (period: string) => ['admin-finance', 'keshbek', period] as const,
  keshbekDaily: (from: string, to: string) => ['admin-finance', 'keshbek-daily', from, to] as const,
};

const POLL_MS = 60_000;

const useInfinitePages = <T extends { next_cursor: string | null }>(key: readonly unknown[], fetch: (cursor: string | null, signal: AbortSignal) => Promise<T>, enabled: boolean) =>
  useInfiniteQuery({
    queryKey: key,
    queryFn: ({ pageParam, signal }) => fetch(pageParam, signal),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.next_cursor,
    enabled,
  });

export const useFinanceSummary = (enabled = true) => useQuery({ queryKey: FINANCE_KEYS.summary, queryFn: ({ signal }) => getSummary(signal), enabled, refetchInterval: POLL_MS });
export const usePayouts = (status: PayoutFilter, enabled = true) => useInfinitePages(FINANCE_KEYS.payouts(status), (cursor, signal) => listPayouts(status, cursor, signal), enabled);
export const usePayout = (id: number | null) => useQuery({ queryKey: FINANCE_KEYS.payout(id ?? 0), queryFn: ({ signal }) => getPayout(id ?? 0, signal), enabled: id !== null });
export const useTopups = (filters: TopupFilters, enabled = true) => useInfinitePages(FINANCE_KEYS.topups(filters), (cursor, signal) => listTopups(filters, cursor, signal), enabled);
export const useSettlementFailures = (enabled = true) => useQuery({ queryKey: FINANCE_KEYS.failures, queryFn: ({ signal }) => listSettlementFailures(signal), enabled, refetchInterval: POLL_MS });
export const useBalances = (filter: BalanceFilter, q: string, page: number, enabled = true) =>
  useQuery({ queryKey: FINANCE_KEYS.balances(filter, q, page), queryFn: ({ signal }) => listBalances(filter, q, page, signal), enabled, placeholderData: keepPreviousData });
export const useLedger = (storeId: number | null, ledger: 'debt' | 'wallet') =>
  useInfinitePages(FINANCE_KEYS.ledger(storeId ?? 0, ledger), (cursor, signal) => getLedger(storeId ?? 0, ledger, cursor, signal), storeId !== null);
export const useAdjustments = (status: AdjustmentFilter, enabled = true) => useInfinitePages(FINANCE_KEYS.adjustments(status), (cursor, signal) => listAdjustments(status, cursor, signal), enabled);
export const useAdjustment = (id: number | null) => useQuery({ queryKey: FINANCE_KEYS.adjustment(id ?? 0), queryFn: ({ signal }) => getAdjustment(id ?? 0, signal), enabled: id !== null });
export const useMonthlyReport = (period: string, enabled = true) => useQuery({ queryKey: FINANCE_KEYS.report(period), queryFn: ({ signal }) => getMonthlyReport(period, signal), enabled: enabled && /^\d{4}-\d{2}$/.test(period) });
export const useKeshbekReport = (period: string, enabled = true) => useQuery({ queryKey: FINANCE_KEYS.keshbek(period), queryFn: ({ signal }) => getKeshbekReport(period, signal), enabled: enabled && /^\d{4}-\d{2}$/.test(period) });

// Every write refreshes the whole section (the summary, the queues and the card it answered)
function useFinanceWrite<I, R>(fn: (input: I) => Promise<R>, seed?: (client: ReturnType<typeof useQueryClient>, result: R) => void) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: fn,
    onSuccess: (result) => {
      seed?.(client, result);
      void client.invalidateQueries({ queryKey: FINANCE_KEYS.all });
    },
  });
}

export const useDecidePayout = () =>
  useFinanceWrite(
    (input: { id: number; decision: 'approve' | 'reject'; reason: string; key: string }) => decidePayout(input.id, input.decision, input.reason, input.key),
    (client, card) => client.setQueryData(FINANCE_KEYS.payout(card.id), card),
  );
export const useRetrySettlement = () => useFinanceWrite((input: { uuid: string; reason: string; key: string }) => retrySettlement(input.uuid, input.reason, input.key));
export const useCreateAdjustment = () =>
  useFinanceWrite(
    (input: NewAdjustment & { key: string }) => {
      const { key, ...rest } = input;
      return createAdjustment(rest, key);
    },
    (client, adjustment) => client.setQueryData(FINANCE_KEYS.adjustment(adjustment.id), adjustment),
  );
export const useDecideAdjustment = () =>
  useFinanceWrite(
    (input: { id: number; decision: 'approve' | 'reject'; reason: string; key: string }) => decideAdjustment(input.id, input.decision, input.reason, input.key),
    (client, adjustment) => client.setQueryData(FINANCE_KEYS.adjustment(adjustment.id), adjustment),
  );

// --- Davr akti (T2): a store's period statement (docs/BILLING.md "Davr akti") --------------------------------------------
// GET /finance/stores/{id}/statement?from&to (finance.view) and its export (finance.view + export). The same numbers the store
// sees, plus `store.status` and `platform.referral_bonus`. Every amount is a two-decimal string, shown as it came.

export interface StatementLineRow {
  key: string;
  label: string;
  amount: string;
  count: number;
}

export interface StatementAccountBlock {
  opening: string;
  closing: string;
  movement: string;
  rows_count: number;
  lines: StatementLineRow[];
}

export interface StatementSummaryEntry {
  key: string;
  label: string;
  amount: string;
  net_effect: string;
}

export interface StatementMethodRow {
  method: string;
  collected_by: string;
  count: number;
  amount: string;
}

export interface StoreStatement {
  store: { id: number; name: string; legal_name: string | null; tax_number: string | null; status: string };
  period: { from: string; to: string; timezone: string; is_open: boolean; generated_at: string };
  accounts: { wallet: StatementAccountBlock; debt: StatementAccountBlock };
  summary: StatementSummaryEntry[];
  net: { opening: string; closing: string; change: string };
  info: {
    delivered_count: number;
    revenue: string;
    platform_collected: string;
    store_collected: string;
    by_method: StatementMethodRow[];
    discounts: string;
    delivery_fees: string;
    partially_refunded: string;
  };
  checks: { balanced: boolean };
  platform: { referral_bonus: { amount: string; count: number } };
}

// One failed check of a refused statement (409 `statement_unbalanced`, `data.diagnostics[]`): ids and names, never a figure
export interface StatementDiagnostic {
  invariant: string;
  account: string | null;
  row_id: number | null;
  detail: string;
}

export type StatementFormat = 'csv' | 'xlsx';

export const getStoreStatement = (id: number, from: string, to: string, signal?: AbortSignal) =>
  data<StoreStatement>(call('GET', `/finance/stores/${id}/statement`, { query: { from, to }, signal }));
export const downloadStoreStatement = (id: number, from: string, to: string, format: StatementFormat): Promise<DownloadedFile> =>
  download(`/finance/stores/${id}/statement/export`, { from, to, format }, `rizqim_akt_${id}_${from}_${to}.${format}`);

export const useStoreStatement = (id: number, from: string, to: string, enabled = true) =>
  useQuery({ queryKey: ['admin-finance', 'store-statement', id, from, to] as const, queryFn: ({ signal }) => getStoreStatement(id, from, to, signal), enabled, retry: false });
export const useKeshbekDaily = (from: string, to: string, enabled = true) =>
  useQuery({ queryKey: FINANCE_KEYS.keshbekDaily(from, to), queryFn: ({ signal }) => getKeshbekDaily(from, to, signal), enabled: enabled && /^\d{4}-\d{2}-\d{2}$/.test(from) && /^\d{4}-\d{2}-\d{2}$/.test(to) });
