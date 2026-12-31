import { useRef } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { checkoutTexts } from '../../i18n/extra/checkout';
import { useCartStore } from '../../store/cartStore';
import { useLanguageStore } from '../../store/languageStore';
import { selectionChanged } from '../../lib/twa';
import { cx } from '@rizqim/ui';
import { TAB_STATE } from '../../features/appshell/scroll';
import { platform } from '../../platform';
import { useKeyboard } from '../../platform/hooks';
import { lookTexts } from '../../i18n/extra/look';
import { useOrderOnTheWay } from '../../hooks/useOrderOnTheWay';
import { useLook } from '../../lib/look';
import { tabOf, type NavItem } from './navItems';
import { useLabelScale } from './useLabelScale';

interface BarProps {
  items: NavItem[];
  // The customer's bar: solid icons, orange for the open tab, no blur
  shop: boolean;
  onTheWay: boolean;
}

// The tab bar at the bottom of the dock, for every role (the items come from navItems.ts). It pads itself by the
// bottom safe area, so its background reaches the edge of the screen.
export function BottomNav({ items }: { items: NavItem[] }) {
  return useLook() === 'shop' ? <ShopNav items={items} /> : <Bar items={items} shop={false} onTheWay={false} />;
}

// Only the customer's bar asks about an order of theirs
function ShopNav({ items }: { items: NavItem[] }) {
  return <Bar items={items} shop onTheWay={useOrderOnTheWay()} />;
}

function Bar({ items, shop, onTheWay }: BarProps) {
  const { t } = useLanguageStore();
  const totalItems = useCartStore((state) => state.getTotalItems());
  const { open: typing } = useKeyboard();
  const { pathname } = useLocation();
  const current = tabOf(pathname, items);
  const bar = useRef<HTMLElement>(null);
  // The lit tab is bold, so wider: which one it is counts too
  useLabelScale(bar, `${items.map((item) => t(item.labelKey)).join('|')}|${current}|${typing}`);

  // The room above the keyboard is the field's and the main button's
  if (typing) return null;

  return (
    <nav
      ref={bar}
      aria-label={checkoutTexts.get('mainNav')}
      className={cx(
        'flex items-stretch justify-around border-t border-line',
        shop
          ? 'bg-page px-1 pb-[max(var(--rz-inset-bottom),8px)]'
          : // Blurring what scrolls under it costs a cheap phone its frames: the installed app draws it solid
            cx('pb-[var(--rz-inset-bottom)]', platform.kind === 'app' ? 'bg-surface' : 'bg-surface/95 backdrop-blur-md'),
      )}
    >
      {items.map((item) => {
        const Icon = item.icon;
        const isActive = item.to === current;
        const dot = item.orderDot === true && onTheWay;
        const badge = item.cartBadge && totalItems > 0 ? totalItems : null;
        // The tab's name with what its number or dot means, read instead of the word that is seen: "Savat, 2 ta taom"
        const name = !shop ? null : badge !== null ? lookTexts.get('cartTab', { count: badge }) : dot ? lookTexts.get('ordersTabOnWay') : null;
        return (
          <Link
            key={item.to}
            to={item.to}
            state={TAB_STATE}
            onClick={() => selectionChanged()}
            // A page under the tab lights it too, but only the tab's own page is "this page"
            aria-current={!isActive ? undefined : pathname === item.to ? 'page' : true}
            className={cx(
              'flex min-w-0 flex-1 flex-col items-center justify-center gap-1 transition-colors',
              shop ? 'min-h-15.5 pt-2 pb-0.5 text-footnote leading-[1.23]' : 'min-h-14 py-2 text-caption',
              'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand',
              shop
                ? isActive ? 'font-extrabold text-tab-on' : 'font-semibold text-fg-muted'
                : isActive ? 'font-bold text-brand' : 'font-medium text-fg-muted',
            )}
          >
            {name && <span className="sr-only">{name}</span>}
            <span className="relative">
              <Icon aria-hidden="true" className={shop ? 'size-[26px]' : 'size-6'} />
              {badge !== null && (
                <span
                  aria-hidden={shop || undefined}
                  className={cx(
                    'absolute flex h-5 min-w-5 items-center justify-center rounded-full px-1 ring-2',
                    shop
                      ? // A larger text of the phone stays inside the circle
                        '-right-[11px] -top-[7px] bg-ink text-[length:min(var(--text-caption),16px)] leading-none font-extrabold text-on-ink ring-page'
                      : 'text-caption -right-2.5 -top-1.5 bg-danger font-bold text-on-danger ring-surface',
                  )}
                >
                  {badge}
                </span>
              )}
              {dot && <span data-testid="order-dot" className="absolute -right-1 -top-[3px] size-2.5 rounded-full bg-action ring-2 ring-page" />}
            </span>
            <span data-tab-label aria-hidden={name ? true : undefined} className={cx('max-w-full text-center', shop ? 'text-[length:calc(var(--text-footnote)*var(--rz-tab-scale,1))]' : 'text-[length:calc(var(--text-caption)*var(--rz-tab-scale,1))]')}>
              {t(item.labelKey)}
            </span>
          </Link>
        );
      })}
    </nav>
  );
}
