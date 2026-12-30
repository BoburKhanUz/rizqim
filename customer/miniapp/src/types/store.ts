import type { Amount, Decimal } from './api';

// Mirrors App\Enums\StoreStatus.
export type StoreStatus =
  | 'pending'
  | 'under_review'
  | 'active'
  | 'suspended'
  | 'rejected'
  | 'payment_required'
  | 'finance_hold';

// Mirrors App\Enums\BranchStatus.
export type BranchStatus = 'active' | 'inactive' | 'temporarily_closed';

// Mirrors App\Enums\PaymentAccountType: whose merchant account takes the store's online payments. On the
// platform's account the money lands in the store's wallet and is paid out on request.
export type PaymentAccountType = 'own_account' | 'platform_account';

// Branch columns that the public store endpoints select (GET /stores, GET /catalog?store_id=...).
export interface BranchSummary {
  id: number;
  store_id: number;
  name: string;
  latitude: number | null;
  longitude: number | null;
  radius_km: number;
  address: string | null;
  phone: string | null;
  // Phase 8 (H2-F): whether the branch takes an order now (its own hours, else the store's; its status). Absent: not said
  is_open?: boolean;
}

// A full branch row (auth payload, owner endpoints).
export interface Branch extends BranchSummary {
  open_time: string | null; // "HH:MM:SS"
  close_time: string | null;
  is_active: boolean;
  status: BranchStatus;
  region_id: number | null;
  district_id: number | null;
  created_at: string;
  updated_at: string;
}

// One payment provider of Store.payment_settings. The API strips every secret (secret_key, ...) from it.
export interface PaymentProviderSettings {
  enabled?: boolean;
  merchant_id?: string;
  service_id?: string;
  available?: boolean; // false for a provider the platform cannot process yet (uzum, paynet) or, Paylov, not configured
}

// Store.payment_settings (a JSON column). A provider is either a bare boolean (legacy) or a settings object.
export interface PaymentSettings {
  cash?: boolean | PaymentProviderSettings;
  click?: boolean | PaymentProviderSettings;
  payme?: boolean | PaymentProviderSettings;
  uzum?: boolean | PaymentProviderSettings;
  paynet?: boolean | PaymentProviderSettings;
  // Wave P: {enabled: false, available: false} unless RIZQIM switched it on and its keys are all set
  paylov?: boolean | PaymentProviderSettings;
  delivery_fee?: Amount; // a JSON column: whatever the owner's form saved
  delivery_enabled?: boolean;
  delivery_by?: 'store' | 'rizqim' | 'none'; // delivery stage 1, a store with `self_delivery` only: delivery_enabled in other words
  delivery_by_options?: string[]; // stage 2: only where RIZQIM's couriers may be chosen
  pickup_enabled?: boolean;
  working_hours?: { open?: string; close?: string };
  allowed_methods?: string[];
}

export interface StoreRatingAuthor {
  id: number | null; // null: the author's account is gone (the name is then "O'chirilgan foydalanuvchi")
  name: string;
}

// A customer review (App\Models\StoreRating); `user` is eager-loaded by the store catalog endpoint.
export interface StoreRating {
  id: number;
  user_id: number;
  store_id: number;
  order_id: number | null;
  rating: number;
  comment: string | null;
  created_at: string;
  updated_at: string;
  user?: StoreRatingAuthor | null;
}

// The store columns the API serializes. Financial and internal columns (debt_balance, wallet_balance, credit_limit,
// commission_rate, tax numbers, ...) and payment secrets are removed by Store::toArray(); the public JSON does not
// carry the store's debt at all, only the derived `is_order_locked`.
export interface StoreBase {
  id: number;
  uuid: string;
  name: string;
  slug: string;
  is_active: boolean;
  status: StoreStatus;
  timezone: string;
  currency: string;
  language: string;
  theme_color: string;
  telegram_bot_username: string | null;
  payment_settings: PaymentSettings | null;
  address: string | null;
  location_url: string | null;
  logo: string | null;
  logo_url: string | null;
  banner: string | null;
  banner_url: string | null;
  description: string | null;
  is_open: boolean;
  open_time: string | null;
  close_time: string | null;
  min_order_amount: Decimal;
  min_order: number; // min_order_amount as a float (an accessor, so a JSON number)
  delivery_fee: number; // payment_settings.delivery_fee as a float (an accessor)
  delivery_fee_from?: Decimal; // only of a store that prices by the kilometre: the least a delivery costs
  is_premium: boolean;
  is_featured: boolean;
  is_order_locked: boolean;
  review_count: number;
  rating: Decimal;
  opens_at?: string | null; // Phase 8 (H2-F): "09:00", when a closed store opens next; null: open, or nobody can say
  accepting_orders?: boolean; // wave M2 (GET /catalog?store_id=): open now, not order-locked, reachable
  delivery_time?: string; // not sent by the API: screens show a placeholder
  created_at: string;
  updated_at: string;
}

// A store with the relations an endpoint may eager-load (the auth payload carries `branches`).
export interface Store extends StoreBase {
  branches?: Branch[];
  ratings?: StoreRating[];
}

// A store of the public list, GET /stores: only the columns StoreController::index selects. `rating` is not one
// of them, so the UI shows a placeholder for it.
export interface StoreListItem {
  id: number;
  uuid: string;
  name: string;
  address: string | null;
  logo: string | null;
  logo_url: string | null;
  banner: string | null;
  banner_url: string | null;
  description: string | null;
  is_open: boolean;
  opens_at?: string | null; // Phase 8 (H2-F): "09:00", when a closed store opens next
  is_premium: boolean;
  review_count: number;
  payment_settings: PaymentSettings | null;
  status: StoreStatus;
  open_time: string | null;
  close_time: string | null;
  min_order_amount: Decimal;
  min_order: number;
  delivery_fee: number;
  delivery_fee_from?: Decimal; // only of a store that prices by the kilometre: the least a delivery costs
  is_order_locked: boolean;
  branches: BranchSummary[];
  min_distance?: number; // km to the nearest branch, only when the request carried coordinates
  accepting_orders?: boolean; // wave M2: open now, not order-locked, reachable (missing on an older backend: unknown)
  rating?: Decimal; // not sent by this endpoint
  delivery_time?: string; // not sent by this endpoint
}

// Wave P (receipts): who sells the food (App\Domain\Receipts\SellerDetails): the store's legal name, STIR, legal
// address, phone and complaint contact. Any of them may be null (the screen leaves it out).
export interface StoreSeller {
  legal_name: string | null;
  tin: string | null;
  legal_address: string | null;
  phone: string | null;
  complaint_contact: string | null;
  // Wave Q1 (law art. 16): the store's return and refund terms, or the platform default (always present when sent)
  return_policy?: string;
  return_policy_is_default?: boolean;
}

// What GET /catalog?store_id=... returns as `store`: the store plus its branches and reviews.
export interface StoreCatalogStore extends StoreBase {
  branches: BranchSummary[];
  ratings: StoreRating[];
  seller?: StoreSeller | null; // wave P (missing on an older backend)
}

// GET /owner/settings (the owner's own store, settings screen).
export interface OwnerStoreSettings {
  id: number;
  name: string;
  logo: string | null;
  logo_url: string | null;
  banner: string | null;
  banner_url: string | null;
  description: string | null;
  address: string | null;
  location_url: string | null;
  is_open: boolean;
  min_order_amount: number;
  payment_settings: PaymentSettings;
  payment_account_type: PaymentAccountType;
  status: StoreStatus;
  is_order_locked: boolean;
  allowed_methods: string[];
}
