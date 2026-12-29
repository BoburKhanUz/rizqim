import type { Decimal } from './api';
import type { StoreBase, StoreCatalogStore } from './store';

// Small variants of a picture the server makes in the background (backend/config/menu.php): width 160 (sm) and 480 px
// (md). null, or missing on an older backend: only the picture itself is there.
export type ImageThumbs = Record<string, string>;

export interface Category {
  id: number;
  uuid: string;
  name: string;
  slug: string;
  parent_id: number | null;
  image: string | null;
  image_url: string | null;
  image_thumb_urls?: ImageThumbs | null;
}

// How a variant is sold (product_variants.unit, App\Enums\MenuUnit): per piece, or per kilogram / litre.
export type MenuUnit = 'piece' | 'kg' | 'l';

export interface ProductVariant {
  id: number;
  uuid: string;
  product_id: number;
  name: string | null;
  sku: string | null;
  price: Decimal; // a DECIMAL column, so usually a string ("12000.00"); the channel's price per unit (per kg for a weighed item)
  base_price?: Decimal; // the variant's own price when a channel price overrides `price`
  unit?: MenuUnit; // missing on an older backend: pieces
  quantity_step?: Decimal | null; // kg / l only: the step a quantity moves in ("0.100" when unset the server uses 0.1)
  min_quantity?: Decimal | null; // kg / l only: the least one line may take
  batch_consumption?: Decimal; // portions of a batch one unit takes (the owner's product list)
  stock: number | null; // a fraction for items sold by weight; null: not under stock control (no limit)
  attributes_json: Record<string, unknown> | null;
  is_active: boolean | number; // boolean on PostgreSQL; legacy drivers send 0/1
  created_at: string;
  updated_at: string;
}

// One choice of a modifier group (App\Models\Modifier) with the price it adds.
export interface Modifier {
  id: number;
  uuid: string;
  modifier_group_id: number;
  name: string;
  price_delta: Decimal; // added per piece, or once per line for an item sold by weight
  max_quantity: number; // how many times one item may take it
  sort_order: number;
  is_active: boolean;
}

// A group of modifiers as one product offers it: the rules are the effective ones for that product
// (CatalogPresenter merges the group's with the product's own).
export interface ModifierGroup {
  id: number;
  uuid: string;
  name: string;
  min_select: number;
  max_select: number | null; // null: any number
  is_required: boolean;
  sort_order: number;
  modifiers: Modifier[];
}

// P6-31: one option of a combo slot (App\Domain\Pos\Menu\Combos::present): a dish and what it adds to the combo's price.
export interface ComboOption {
  id: number;
  uuid: string;
  variant_id: number;
  variant_uuid: string;
  product_id: number | null;
  name: string;
  variant_name: string | null;
  quantity: number; // pieces of the dish in one combo
  price_delta: Decimal; // 0 or more, added to the combo's price
  modifiers: Array<{ id: number; uuid: string; name: string; quantity: number; price_delta: Decimal }>; // the preset
  is_default: boolean;
  label: string | null;
  receipt_label: string; // how the part reads under the combo (no price)
}

export interface ComboSlot {
  id: number;
  uuid: string;
  name: string; // "Asosiy", "Ichimlik", "Sous"
  min_picks: number; // 0: optional
  max_picks: number;
  is_required: boolean;
  allow_modifiers: boolean;
  options: ComboOption[];
}

export interface ProductCombo {
  id: number;
  uuid: string;
  product_id: number;
  slots: ComboSlot[];
}

// Mirrors the values the backend writes to products.status.
export type ProductStatus = 'active' | 'inactive' | 'draft' | 'out_of_stock';

export interface Product {
  id: number;
  uuid: string;
  store_id: number;
  category_id: number;
  name: string;
  slug: string;
  description: string | null;
  image: string | null;
  image_url: string | null;
  image_thumb_urls?: ImageThumbs | null;
  type: string;
  sku: string | null;
  status: ProductStatus;
  is_active: boolean;
  sort_order: number;
  has_variants: boolean;
  batch_tracked?: boolean; // sold from a batch ("qozon"): sold out while the branch has no open batch
  created_at: string;
  updated_at: string;
  variants: ProductVariant[];
  modifier_groups?: ModifierGroup[]; // active groups with their active modifiers; missing on an older backend
  combo?: ProductCombo | null; // P6-31: a combo's slots and options (null on every other product)
  store?: StoreBase; // only on the global feed (GET /catalog without store_id)
  category?: Category | null; // only on the owner's list (GET /owner/products)
  price?: Decimal; // not sent by the API: the UI falls back to the cheapest variant
}

// A banner of the home slider.
export interface Promo {
  id: number;
  title: string;
  image_url: string | null;
  store_uuid: string | null;
  product_id: number | null;
}

// GET /catalog (global feed).
export interface FeedCatalog {
  categories: Category[];
  products: Product[];
  promos: Promo[];
  highlight_product: Product | null;
}

// Wave M2: a light product card of the feed (GET /catalog?view=cards, docs/API.md "Market o'qish modeli").
export interface CardVariant {
  id: number;
  uuid: string;
  name: string | null;
  price: Decimal;
  unit: MenuUnit;
  stock: number | null;
}

export interface CardStore {
  id: number;
  uuid: string;
  name: string;
  address: string | null;
  logo_url: string | null;
  accepting_orders?: boolean; // the store list's rule (open now, not order-locked, reachable); missing on an older backend: unknown
}

export interface ProductCardItem {
  id: number;
  uuid: string;
  store_id: number;
  category_id: number;
  name: string;
  description: string | null;
  image_url: string | null;
  image_thumb_urls?: ImageThumbs | null;
  batch_tracked: boolean;
  price: Decimal | null; // the cheapest variant's price (the channel price)
  unit?: MenuUnit | null; // the unit of that variant ("/ kg" on a card with options); null when price is null
  // true: a variant to choose, modifiers, a weight or a combo: the full product comes from the store's menu
  needs_options: boolean;
  variant: CardVariant | null; // the one plain variant when needs_options is false
  store: CardStore;
}

// GET /catalog?view=cards (the home feed, a category)
export interface FeedCards {
  categories: Category[];
  products: ProductCardItem[];
  promos: Promo[];
  highlight_product: ProductCardItem | null;
}

// What cannot be ordered on one branch right now (GET /catalog/availability, MenuAvailability::forStore).
export interface BranchAvailability {
  branch_id: number;
  is_open?: boolean; // Phase 8 (H2-F): whether the branch takes an order now; absent: not said
  stopped: { products: number[]; variants: number[]; modifiers: number[] };
  sold_out: { variants: number[] }; // batch stock ("tugadi")
  stop_list?: Array<{ id: number | null; type: string; subject_id: number; reason: string | null; until: string | null }>;
  batches?: unknown[];
  // "Keyingi partiya HH:MM" (P6-15): when the branch plans to cook a dish next, earliest first
  next_batches?: NextBatch[];
}

export interface NextBatch {
  product_id: number;
  // null: the plan serves every variant of the dish
  product_variant_id: number | null;
  planned_at: string;
  // HH:MM in the store's time zone
  time: string;
}

// GET /catalog/availability?store_id=...
export interface MenuAvailabilityData {
  store_id: number;
  branches: BranchAvailability[];
  generated_at?: string;
}

// GET /catalog?store_id=... (one store).
export interface StoreCatalog {
  store: StoreCatalogStore;
  categories: Category[];
  products: Product[];
  availability?: BranchAvailability[]; // the same as GET /catalog/availability, `branches`
}
