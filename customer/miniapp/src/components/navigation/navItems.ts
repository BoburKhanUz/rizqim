import {
  BarChart3,
  ClipboardList,
  LayoutGrid,
  PackageX,
  User as UserIcon,
  Users,
} from 'lucide-react';
import type { ComponentType } from 'react';
import { BasketIcon, HomeIcon, PersonIcon, ReceiptIcon } from './shopIcons';
import type { TranslationKey } from '../../store/languageStore';
import type { UserRole } from '../../types';

export interface NavItem {
  to: string;
  icon: ComponentType<{ className?: string; 'aria-hidden'?: 'true' }>;
  labelKey: TranslationKey;
  // Shows the number of items in the cart
  cartBadge?: boolean;
  // Shows a dot while an order is on its way
  orderDot?: boolean;
}

const PROFILE: NavItem = { to: '/profile', icon: UserIcon, labelKey: 'nav_profile' };

const CUSTOMER: NavItem[] = [
  { to: '/', icon: HomeIcon, labelKey: 'nav_home' },
  { to: '/orders', icon: ReceiptIcon, labelKey: 'nav_orders', orderDot: true },
  { to: '/cart', icon: BasketIcon, labelKey: 'cart', cartBadge: true },
  { ...PROFILE, icon: PersonIcon },
];

const STAFF: Partial<Record<UserRole, NavItem[]>> = {
  owner: [
    { to: '/admin/analytics', icon: BarChart3, labelKey: 'nav_analytics' },
    { to: '/admin/catalog', icon: LayoutGrid, labelKey: 'nav_menu' },
    { to: '/manager', icon: ClipboardList, labelKey: 'nav_orders' },
    { to: '/admin/employees', icon: Users, labelKey: 'nav_employees' },
    PROFILE,
  ],
  manager: [
    { to: '/manager', icon: ClipboardList, labelKey: 'nav_orders' },
    { to: '/admin/stoplist', icon: PackageX, labelKey: 'nav_stoplist' },
    PROFILE,
  ],
  courier: [{ to: '/courier', icon: ClipboardList, labelKey: 'nav_deliveries' }, PROFILE],
};

// The tabs of the bottom navigation of `role` (customers and anyone without a staff role get the shop's).
export function getNavItems(role: UserRole | null | undefined): NavItem[] {
  return (role && STAFF[role]) || CUSTOMER;
}

// The pages that are no tab themselves, by the tab they belong to: the shop's under the catalogue, the person's own under
// the profile (both have the bell and the way to the complaints), an order under the orders
const SHOP_PAGES = /^\/(?:stores?|category)(?:\/|$)/;
const OWN_PAGES = /^\/(?:notifications|complaints|profile)(?:\/|$)/;
const ORDER_PAGES = /^\/orders(?:\/|$)/;

// The tab of `items` that `pathname` belongs to: itself, or the one its page is under; null when the role has no such tab.
export function tabOf(pathname: string, items: NavItem[]): string | null {
  const path = pathname.replace(/(.)\/+$/, '$1');
  const tab = SHOP_PAGES.test(path) ? '/' : OWN_PAGES.test(path) ? PROFILE.to : ORDER_PAGES.test(path) ? '/orders' : path;
  return items.some((item) => item.to === tab) ? tab : null;
}

// Screens without a way "back": every tab of every role, and the order confirmation. Everywhere else Telegram's
// BackButton is shown (hooks/useTelegramBackButton.ts).
export const ROOT_PATHS: ReadonlySet<string> = new Set([
  ...CUSTOMER.map((item) => item.to),
  ...Object.values(STAFF).flatMap((items) => items.map((item) => item.to)),
  '/success',
]);

// The same for one role: a screen that is a tab of the manager's (the stop-list) is a page with a way back for the owner,
// who opens it from the menu.
export function getRootPaths(role: UserRole | null | undefined): ReadonlySet<string> {
  return new Set([...getNavItems(role).map((item) => item.to), '/success']);
}
