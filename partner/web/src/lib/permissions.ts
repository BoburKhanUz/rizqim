import {
  Armchair,
  BadgeCheck,
  Bike,
  CalendarCheck,
  CalendarDays,
  CalendarHeart,
  CalendarRange,
  ChartColumn,
  ChartPie,
  CookingPot,
  ClipboardList,
  Coins,
  Calculator,
  Gift,
  HandCoins,
  History,
  Hourglass,
  LayoutDashboard,
  Map,
  Megaphone,
  MessageSquareWarning,
  PackageX,
  PiggyBank,
  Printer,
  ReceiptText,
  Sandwich,
  Scale,
  Settings,
  ShieldCheck,
  Store,
  Tags,
  Timer,
  UtensilsCrossed,
  Users,
  Wallet,
  Warehouse,
  type LucideIcon,
} from 'lucide-react';
import type { MessageKey } from '@/i18n';

// The sections of the panel and the backend permissions (docs/AUTH.md, GET /me/permissions) that open each one: a
// section shows when the person has ANY of its permissions. The backend decides what a person may do; this only hides
// links to sections the backend would refuse anyway (and each page still shows the server's 403 when it comes).
//   dashboard  today's board summary (orders.view) and the analytics (reports.view)
//   stoplist   the stop-list of a branch (stoplist.manage)
//   batches    the batches (kazan) of a branch, /stoplist/batches (batches.manage: cooks have it without the stop-list)
//   dailymenu  "Bugungi menyu" and kompleks (menu.manage, or stoplist.manage for the manager who runs the day; P6-15)
//   yield      the yield report and the write-offs (reports.view; P6-15)
//   staffpay   wage rules, work time and pay statements, "Ish haqi" (staff_pay.view / staff_pay.manage; P6-23)
//   branches   edit a branch (branches.manage, a branch-bound manager their own) or create/delete (settings.manage)
//   zones      draw delivery zones (zones.manage, owner only)
//   floor      halls, places, the floor map, room tariffs, per-guest items (tables.manage; tariffs and guest items inside need
//              settings.manage, changing halls the owner or manager role)
//   complaints the customers' complaints and the store's answers (orders.view; answering needs orders.manage), owner and managers
//   couriers   who is on shift, deliveries, issues, the courier settings and the couriers' money (orders.assign_courier /
//              orders.cancel / staff.manage / courier_cash.manage), only in a store that uses the courier app (feature
//              `courierApp`; Phase 7 K1, K2)
//   bookings   the booking calendar (bookings.manage)
//   banquets   the events calendar, an event, packages and prices (banquets.manage; P6-51/P6-52, module banquet)
//   accounts   customer accounts, nasiya (customer_accounts.manage)
//   brands     brands in one kitchen: channels, prices, branches, dishes (menu.view / menu.manage; P6-55, module multi_brand)
//   banquetreport the "Tadbirlar" report and the banquet payment rules (banquets.manage / reports.view; P6-53)
//   channelrevenue the channel net revenue report and the channel commissions (reports.view; P6-55)
//   vouchers   gift certificates: list, history, block, report and Excel (vouchers.manage / reports.view; P6-43)
//   shifts     shifts with X and Z reports (pos.close_shift or reports.view)
//   tips       tips (choy puli): report, pool split, tip settings, service charge rules (reports.view / tips.manage /
//              settings.manage; P6-22)
//   possetup   kitchen stations, routes, printers, branch POS settings (settings.manage)
//   kitchentimes the prep time report of the kitchen display, per station, dish and hour (reports.view; P6-33)
//   permissions what each role may do alone, the "Huquqlar" page (permissions.manage, the owner)
//   audit      the store's harakatlar jurnali (audit.view, the owner by default; P4-32, the old store panel's log)
//   billing    the plan, devices, invoices and how to pay, "Tarif va to'lov" (finance.view)
//   marketing  the store's customer link, QR code and own campaigns (reports.view; changing needs settings.manage; T3 step 21)
//   fiscal     MXIK readiness (menu.view / settings.manage), fiscal settings (settings.manage), receipts (finance.view / reports.view);
//              the section opens for menu.manage (not every menu.view: cooks and waiters have it), settings.manage, finance.view, reports.view
export type NavKey =
  | 'dashboard'
  | 'orders'
  | 'complaints'
  | 'couriers'
  | 'bookings'
  | 'banquets'
  | 'floor'
  | 'menu'
  | 'stoplist'
  | 'batches'
  | 'combos'
  | 'dailymenu'
  | 'yield'
  | 'kitchentimes'
  | 'staffpay'
  | 'shifts'
  | 'tips'
  | 'accounts'
  | 'vouchers'
  | 'brands'
  | 'channelrevenue'
  | 'banquetreport'
  | 'staff'
  | 'branches'
  | 'zones'
  | 'settings'
  | 'possetup'
  | 'permissions'
  | 'audit'
  | 'fiscal'
  | 'reports'
  | 'marketing'
  | 'costing'
  | 'stock'
  | 'finance'
  | 'billing';

export interface NavItem {
  key: NavKey;
  href: string;
  label: MessageKey;
  anyOf: readonly string[];
  icon: LucideIcon;
  // The path the section owns when `href` is only its first page
  base?: string;
  // Pages of the section, listed under it in the sidebar; with `anyOf` a page shows only with one of them
  children?: ReadonlyArray<{ href: string; label: MessageKey; anyOf?: readonly string[] }>;
  // Shown only while the store has this feature on
  feature?: NavFeature;
}

// 'complaints' is on for the owner and the managers: the server lists the store's complaints to these two roles only
export type NavFeature = 'courierApp' | 'complaints';
const NO_FEATURES: readonly NavFeature[] = [];

export const NAV_ITEMS: readonly NavItem[] = [
  { key: 'dashboard', href: '/dashboard', label: 'nav_dashboard', anyOf: ['orders.view', 'reports.view'], icon: LayoutDashboard },
  { key: 'orders', href: '/orders', label: 'nav_orders', anyOf: ['orders.view'], icon: ClipboardList },
  { key: 'complaints', href: '/complaints', label: 'cmpl_nav', anyOf: ['orders.view'], icon: MessageSquareWarning, feature: 'complaints' },
  { key: 'couriers', href: '/couriers', label: 'cour_nav', anyOf: ['orders.assign_courier', 'orders.cancel', 'staff.manage', 'courier_cash.manage'], icon: Bike, feature: 'courierApp' },
  { key: 'bookings', href: '/bookings', label: 'nav_bookings', anyOf: ['bookings.manage'], icon: CalendarDays },
  // P6-51/P6-52: the to'yxona's events (halls × dates × slots), packages and prices
  { key: 'banquets', href: '/banquets', label: 'bq_nav', anyOf: ['banquets.manage'], icon: CalendarHeart },
  { key: 'floor', href: '/floor', label: 'nav_floor', anyOf: ['tables.manage'], icon: Armchair },
  { key: 'menu', href: '/menu', label: 'nav_menu', anyOf: ['menu.view', 'menu.manage'], icon: UtensilsCrossed },
  { key: 'stoplist', href: '/stoplist', label: 'nav_stoplist', anyOf: ['stoplist.manage'], icon: PackageX },
  { key: 'batches', href: '/stoplist/batches', label: 'nav_batches', anyOf: ['batches.manage'], icon: CookingPot },
  // P6-31: the combo constructor (module combo)
  { key: 'combos', href: '/menu/combos', label: 'nav_combos', anyOf: ['menu.view', 'menu.manage'], icon: Sandwich },
  { key: 'dailymenu', href: '/daily-menu', label: 'nav_dailymenu', anyOf: ['menu.manage', 'stoplist.manage'], icon: CalendarCheck },
  { key: 'yield', href: '/yield', label: 'nav_yield', anyOf: ['reports.view'], icon: Scale },
  // P6-33: the kitchen's prep times (KDS v2)
  { key: 'kitchentimes', href: '/kitchen-times', label: 'kds_nav', anyOf: ['reports.view'], icon: Hourglass },
  { key: 'staffpay', href: '/staff-pay', label: 'nav_staffpay', anyOf: ['staff_pay.view', 'staff_pay.manage'], icon: Coins },
  { key: 'shifts', href: '/shifts', label: 'nav_shifts', anyOf: ['pos.close_shift', 'reports.view'], icon: Timer },
  { key: 'tips', href: '/tips', label: 'nav_tips', anyOf: ['reports.view', 'tips.manage', 'settings.manage'], icon: PiggyBank },
  { key: 'accounts', href: '/accounts', label: 'nav_accounts', anyOf: ['customer_accounts.manage'], icon: HandCoins },
  // P6-43: gift certificates sold at the till
  { key: 'vouchers', href: '/vouchers', label: 'vch_nav', anyOf: ['vouchers.manage', 'reports.view'], icon: Gift },
  // P6-55: brands in one kitchen (module multi_brand) and the channel net revenue report
  { key: 'brands', href: '/brands', label: 'dk_nav_brands', anyOf: ['menu.view', 'menu.manage'], icon: Tags },
  { key: 'channelrevenue', href: '/reports/channels', label: 'dk_nav_revenue', anyOf: ['reports.view'], icon: ChartPie },
  // P6-53: the "Tadbirlar" report (a report reader too) and the payment rules
  { key: 'banquetreport', href: '/banquets/report', label: 'bqp_reportNav', anyOf: ['banquets.manage', 'reports.view'], icon: CalendarRange },
  { key: 'staff', href: '/staff', label: 'nav_staff', anyOf: ['staff.view'], icon: Users },
  { key: 'branches', href: '/branches', label: 'nav_branches', anyOf: ['branches.manage', 'settings.manage'], icon: Store },
  { key: 'zones', href: '/zones', label: 'nav_zones', anyOf: ['zones.manage'], icon: Map },
  { key: 'settings', href: '/settings', label: 'nav_settings', anyOf: ['settings.manage'], icon: Settings },
  { key: 'possetup', href: '/pos-setup', label: 'nav_possetup', anyOf: ['settings.manage'], icon: Printer },
  { key: 'permissions', href: '/permissions', label: 'nav_permissions', anyOf: ['permissions.manage'], icon: ShieldCheck },
  { key: 'audit', href: '/audit', label: 'nav_audit', anyOf: ['audit.view'], icon: History },
  { key: 'fiscal', href: '/fiscal', label: 'nav_fiscal', anyOf: ['settings.manage', 'menu.manage', 'finance.view', 'reports.view'], icon: ReceiptText },
  { key: 'reports', href: '/reports', label: 'nav_reports', anyOf: ['reports.view'], icon: ChartColumn },
  // T3 step 21: the store's own customer link, its QR code and campaigns (read: reports.view, change: settings.manage)
  { key: 'marketing', href: '/marketing', label: 'mk_nav', anyOf: ['reports.view'], icon: Megaphone },
  // A1 "Tannarx": ingredients and their prices, recipes, dish margins and profit (costs.manage implies reading)
  {
    key: 'costing',
    href: '/costing/menu',
    base: '/costing',
    label: 'cost_nav',
    anyOf: ['costs.view', 'costs.manage'],
    icon: Calculator,
    children: [
      { href: '/costing/menu', label: 'cost_navMenu' },
      { href: '/costing/ingredients', label: 'cost_navIngredients' },
      { href: '/costing/prices', label: 'cost_navPrices' },
      { href: '/costing/recipes', label: 'cost_navRecipes' },
      { href: '/costing/profit', label: 'cost_navProfit' },
    ],
  },
  // A2 "Ombor": balances, movements and stock-in (stock.manage implies reading). A3: counts, waste and dishes without a
  // recipe; each page shows with its own permissions, and the section starts at the first one the person has
  {
    key: 'stock',
    href: '/stock',
    base: '/stock',
    label: 'rcpt_nav',
    anyOf: ['stock.view', 'stock.manage', 'stock.count', 'stock.adjust', 'costs.view', 'costs.manage'],
    icon: Warehouse,
    children: [
      { href: '/stock', label: 'rcpt_navBalances', anyOf: ['stock.view', 'stock.manage'] },
      { href: '/stock/movements', label: 'rcpt_navMovements', anyOf: ['stock.view', 'stock.manage'] },
      { href: '/stock/receipts', label: 'rcpt_navReceipts', anyOf: ['stock.view', 'stock.manage'] },
      { href: '/stock/counts', label: 'cnt_navCounts', anyOf: ['stock.count', 'stock.adjust'] },
      { href: '/stock/waste', label: 'sc_navWaste', anyOf: ['stock.view', 'stock.manage'] },
      { href: '/stock/no-recipe', label: 'sc_navNoRecipe', anyOf: ['stock.view', 'stock.manage', 'costs.view', 'costs.manage'] },
    ],
  },
  { key: 'finance', href: '/finance', label: 'nav_finance', anyOf: ['finance.view'], icon: Wallet },
  { key: 'billing', href: '/billing', label: 'nav_billing', anyOf: ['finance.view'], icon: BadgeCheck },
];

// The person has at least one of `required`
export const hasAny = (permissions: readonly string[], required: readonly string[]): boolean => required.some((p) => permissions.includes(p));

export const canOpen = (item: NavItem, permissions: readonly string[]): boolean => hasAny(permissions, item.anyOf);

// Only the pages `permissions` opens; a section whose first page is closed starts at its first open one
function withOpenChildren(item: NavItem, permissions: readonly string[]): NavItem {
  if (!item.children) return item;
  const children = item.children.filter((child) => !child.anyOf || hasAny(permissions, child.anyOf));
  const href = children.some((child) => child.href === item.href) ? item.href : (children[0]?.href ?? item.href);
  return { ...item, href, children };
}

// The sections `permissions` opens, in menu order; one that belongs to a feature only with it among the store's `features`
export const visibleNav = (permissions: readonly string[], features: readonly NavFeature[] = NO_FEATURES): NavItem[] =>
  NAV_ITEMS.filter((item) => canOpen(item, permissions) && (!item.feature || features.includes(item.feature))).map((item) => withOpenChildren(item, permissions));

const inPath = (pathname: string, href: string) => pathname === href || pathname.startsWith(`${href}/`);
const inSection = (pathname: string, item: NavItem) => inPath(pathname, item.base ?? item.href);

// The section a path belongs to, the most specific one (`/orders/abc` → orders, `/stoplist/batches` → batches)
export const sectionOf = (pathname: string): NavItem | undefined =>
  NAV_ITEMS.filter((item) => inSection(pathname, item)).sort((a, b) => b.href.length - a.href.length)[0];

// Where to land after signing in: the first section the person may open
export const homePath = (permissions: readonly string[]): string | null => visibleNav(permissions)[0]?.href ?? null;

// A waiter of a branch lands on their phone screens (wave U-2), everyone else on their first section
export const landingPath = (access: { role: string; branchId: number | null; permissions: readonly string[] }): string | null =>
  access.role === 'waiter' && access.branchId !== null ? '/waiter' : homePath(access.permissions);
