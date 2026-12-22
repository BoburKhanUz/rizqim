import type { Amount, Decimal } from './api';
import type { PaymentAccountType, StoreStatus } from './store';
import type { ApiUser } from './user';

// The shapes below (employees, finance, analytics) are what the staff screens now read through @rizqim/staff, from the
// generated schema; they remain for the test fixtures (src/test/factories.ts) and Profile.tsx, which still reads
// /owner/settings with axios.
//
// The branch an employee works at, as GET /owner/employees embeds it (the invite response carries the whole Branch).
export interface EmployeeBranch {
  id: number;
  name: string;
}

// A manager or courier of the owner's store (GET /owner/employees). `branch` is null for an employee without a
// branch and absent from responses that do not load it (the transfer endpoint, a backend older than the field):
// "Filialsiz" is only right for null.
export type Employee = Omit<ApiUser, 'role' | 'branch'> & {
  role: 'manager' | 'courier';
  branch?: EmployeeBranch | null;
};

// Mirrors App\Enums\StoreTransactionType.
export type StoreTransactionType = 'commission' | 'topup' | 'settlement' | 'payout' | 'refund' | 'adjustment';

// A row of the store's debt ledger (App\Models\StoreTransaction). A commission adds to the debt (positive
// `amount`), a top-up reduces it (negative); the DECIMAL columns arrive as strings.
export interface LedgerTransaction {
  id: number;
  store_id: number;
  type: StoreTransactionType;
  amount: Decimal;
  balance_before: Decimal;
  balance_after: Decimal;
  reference_id: string | null;
  order_id: number | null;
  payment_id: string | null;
  performed_by: number | null;
  notes: string | null;
  created_at: string;
  updated_at: string;
}

// A row of the store's wallet of online payments (App\Models\StoreWalletTransaction, `float` casts).
export interface WalletTransaction {
  id: number;
  store_id: number;
  type: StoreTransactionType;
  amount: number;
  balance_before: number;
  balance_after: number;
  reference_id: string | null;
  order_id: number | null;
  payment_id: string | null;
  performed_by: number | null;
  notes: string | null;
  created_at: string;
  updated_at: string;
}

// payout_requests.status
export type PayoutStatus = 'pending' | 'completed' | 'rejected';

// A request to pay the wallet balance out to a card (App\Models\PayoutRequest).
export interface PayoutRequest {
  id: number;
  store_id: number;
  amount: Decimal;
  // The card, masked by the server ("8600 **** **** 1234"); card_number is the same masked text (P2-30)
  card: string;
  card_number: string;
  status: PayoutStatus;
  processed_by: number | null;
  processed_at: string | null;
  notes: string | null;
  resolution_notes: string | null;
  created_at: string;
  updated_at: string;
}

// GET /owner/finance. `debt_balance` is what the store owes the platform (negative: it has paid in advance),
// `wallet_balance` what the platform owes the store. The balances are floats today; Amount keeps the page right if
// the API ever sends them as decimal strings like the rest of the money.
export interface OwnerFinance {
  debt_balance: Amount;
  wallet_balance: Amount;
  credit_limit: Amount;
  min_payout_reserve: Amount;
  payment_account_type: PaymentAccountType;
  commission_rate: Amount; // percent
  status: StoreStatus;
  is_order_locked: boolean;
  ledger_transactions: LedgerTransaction[];
  wallet_transactions: WalletTransaction[];
  payout_requests: PayoutRequest[];
}

// GET /owner/analytics?period=today|week|month|year, or ?period=custom&from=YYYY-MM-DD&to=YYYY-MM-DD (at most 93 days).
// Server-side aggregates (App\Services\Order\OwnerAnalyticsService) of the store's orders created in the period
// (Asia/Tashkent calendar days), or of the branch's for a branch manager. Money is in whole numbers or floats (UZS);
// "revenue" is the total of the delivered orders.
export type AnalyticsPeriod = 'today' | 'week' | 'month' | 'year' | 'custom';

export interface OwnerAnalytics {
  period: { key: AnalyticsPeriod; from: string; to: string; days: number; timezone: string; basis: 'created_at' };
  summary: {
    orders_count: number;
    delivered_count: number;
    canceled_count: number; // canceled and rejected
    refunded_count: number;
    active_count: number;
    revenue: number;
    average_check: number;
  };
  by_status: Partial<Record<string, number>>;
  by_payment_method: Array<{ method: string; orders: number; revenue: number }>;
  by_order_type: Array<{ type: string; orders: number; revenue: number }>;
  top_products: Array<{ name: string; quantity: number; revenue: number }>;
  couriers: Array<{ id: number; name: string; delivered_count: number }>;
  times: { average_prep_seconds: number | null; average_delivery_seconds: number | null };
  daily: Array<{ date: string; orders: number; delivered: number; revenue: number }>;
  generated_at: string;
}

// GET /owner/costing/menu (A1 "Tannarx kartasi"), only what the owner's read-only card shows. Money is a decimal
// string and the percent a one-decimal string, both computed by the server; null is "not computed", never 0.
// TODO(A1): switch to generated schema
export interface CostingSummary {
  dishes: number; // rows: one per variant on sale
  with_recipe: number;
  no_recipe: number;
  price_missing: number;
  loss_making: number;
  avg_food_cost_percent: string | null;
}

export interface CostingLossRow {
  product_name: string;
  variant_id: number;
  variant_name: string | null;
  price: string;
  unit_cost: string | null;
  margin: string | null;
}

export interface CostingMenuData {
  rows: CostingLossRow[];
  summary: CostingSummary;
}
