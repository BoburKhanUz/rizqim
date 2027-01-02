import {
  Activity,
  Bike,
  ChartLine,
  ClipboardList,
  Cpu,
  HandCoins,
  History,
  LayoutDashboard,
  MapPinned,
  Megaphone,
  MonitorSmartphone,
  Plug,
  Settings,
  ShieldCheck,
  Store,
  Users,
  UsersRound,
  type LucideIcon,
} from 'lucide-react';
import type { MessageKey } from '@/i18n';
import type { AdminMe } from './api/types';

// The sections of the control center, in the order of the sidebar (docs/PHASE4_PLAN.md, section 4), and the admin
// permissions (without the "admin." prefix, see `hasPermission`) that open each one: a section shows when the member has ANY
// of them. An item without permissions is open to every signed-in member. The backend decides what a member may do; this only
// hides links the backend would refuse anyway.
//
// Stage B (P4-13 Bugun, P4-14 Buyurtmalar, P4-15 Monitoring) replaces the placeholder in app/(app)/<section>/page.tsx; the
// sidebar entries, permissions and routes are already here.
export type NavKey =
  | 'today'
  | 'metrics'
  | 'orders'
  | 'delivery'
  | 'stores'
  | 'agents'
  | 'pos'
  | 'finance'
  | 'customers'
  | 'marketing'
  | 'monitoring'
  | 'integrations'
  | 'system'
  | 'team'
  | 'roles'
  | 'audit'
  | 'sessions';

export interface NavItem {
  key: NavKey;
  href: string;
  label: MessageKey;
  anyOf: readonly string[];
  icon: LucideIcon;
  // Other paths that belong to the section (search results point at /users/12 inside "Mijozlar va yordam")
  alsoPaths?: readonly string[];
  // Built in this stage (false: the page is a calm placeholder)
  built: boolean;
}

// Who sees what RIZQIM's couriers and agents are paid
export const SEE_PAY = ['finance.view', 'payouts.approve'] as const;

export const NAV_ITEMS: readonly NavItem[] = [
  { key: 'today', href: '/today', label: 'nav_today', anyOf: ['today.view'], icon: LayoutDashboard, built: true },
  // P4-31 Ko'rsatkichlar: MRR, churn, conversion; finance.view or stores.view
  { key: 'metrics', href: '/metrics', label: 'nav_metrics', anyOf: ['finance.view', 'stores.view'], icon: ChartLine, built: true },
  { key: 'orders', href: '/orders', label: 'nav_orders', anyOf: ['orders.view'], icon: ClipboardList, built: true },
  // PHASE8 2D: RIZQIM's own couriers; also by what the server says is open of it (canOpen)
  { key: 'delivery', href: '/delivery', label: 'nav_delivery', anyOf: ['delivery.view', ...SEE_PAY], icon: Bike, built: true },
  { key: 'stores', href: '/stores', label: 'nav_stores', anyOf: ['stores.view'], icon: Store, built: true },
  // RIZQIM's field agents; also by whether the server has them switched on (canOpen)
  { key: 'agents', href: '/agents', label: 'nav_agents', anyOf: ['agents.view', ...SEE_PAY], icon: MapPinned, built: true },
  { key: 'pos', href: '/pos', label: 'nav_pos', anyOf: ['subscriptions.manage', 'finance.view', 'devices.view'], icon: MonitorSmartphone, built: true },
  { key: 'finance', href: '/finance', label: 'nav_finance', anyOf: ['finance.view'], icon: HandCoins, built: true },
  { key: 'customers', href: '/customers', label: 'nav_customers', anyOf: ['users.view', 'support.view'], icon: UsersRound, alsoPaths: ['/users'], built: true },
  { key: 'marketing', href: '/marketing', label: 'nav_marketing', anyOf: ['marketing.view'], icon: Megaphone, built: true },
  { key: 'monitoring', href: '/monitoring', label: 'nav_monitoring', anyOf: ['monitoring.view'], icon: Activity, built: true },
  { key: 'integrations', href: '/integrations', label: 'nav_integrations', anyOf: ['integrations.view'], icon: Plug, built: true },
  // Tizim
  // P4-31 Tizim sozlamalari: settings, payment providers, regions, feature flags (system.manage)
  { key: 'system', href: '/system', label: 'system_navLabel', anyOf: ['system.manage'], icon: Settings, built: true },
  { key: 'team', href: '/team', label: 'nav_team', anyOf: ['team.manage'], icon: Users, built: true },
  { key: 'roles', href: '/roles', label: 'nav_roles', anyOf: ['team.manage'], icon: ShieldCheck, built: true },
  { key: 'audit', href: '/audit', label: 'nav_audit', anyOf: ['audit.view'], icon: History, built: true },
  { key: 'sessions', href: '/sessions', label: 'nav_sessions', anyOf: [], icon: Cpu, built: true },
];

// The last five items are the "Tizim" group
export const SYSTEM_KEYS: readonly NavKey[] = ['system', 'team', 'roles', 'audit', 'sessions'];

// Where a signed-in member always can go
export const FALLBACK_HOME = '/sessions';

// Permissions are named "admin.<name>" by the backend; both spellings are accepted
const bare = (permission: string) => (permission.startsWith('admin.') ? permission.slice('admin.'.length) : permission);

export function hasPermission(granted: readonly string[], required: string): boolean {
  const wanted = bare(required);
  return granted.some((permission) => bare(permission) === wanted);
}

export const hasAny = (granted: readonly string[], required: readonly string[]): boolean => required.length === 0 || required.some((permission) => hasPermission(granted, permission));

// What the server has switched on (GET /auth/me). Yetkazish: off, its routes answer 404, or all but the payouts. Agentlar: off, all 404
export type SwitchedOn = Pick<AdminMe, 'delivery' | 'agents'>;

export function canOpen(item: NavItem, granted: readonly string[], on: SwitchedOn = {}): boolean {
  if (item.key === 'delivery') return on.delivery !== undefined && hasAny(granted, on.delivery === 'all' ? item.anyOf : SEE_PAY);
  return (item.key !== 'agents' || on.agents === true) && hasAny(granted, item.anyOf);
}

export const visibleNav = (granted: readonly string[], on?: SwitchedOn): NavItem[] => NAV_ITEMS.filter((item) => canOpen(item, granted, on));

const inPath = (pathname: string, base: string) => pathname === base || pathname.startsWith(`${base}/`);

// The section a path belongs to (`/orders/abc` → orders)
export const sectionOf = (pathname: string): NavItem | undefined => NAV_ITEMS.find((item) => inPath(pathname, item.href) || item.alsoPaths?.some((path) => inPath(pathname, path)));

// Where to land after signing in: the first section the member may open
export const homePath = (granted: readonly string[], on?: SwitchedOn): string => visibleNav(granted, on)[0]?.href ?? FALLBACK_HOME;

