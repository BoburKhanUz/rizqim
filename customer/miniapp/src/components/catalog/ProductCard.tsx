import type { MenuUnit, Product } from '../../types';
import { getProductBasePrice, hasSeveralPrices } from '../../lib/catalog';
import { formatMoney } from '../../lib/format';
import { isProductSoldOut } from '../../lib/stock';
import { isMeasuredUnit, unitLabel } from '../../lib/quantity';
import { catalogTexts } from '../../i18n/extra/catalog';
import { ProductImage, cx } from '../ui';
import { AddButton } from './AddButton';
import { Money } from './Money';
import { Offscreen } from './Offscreen';
import { SoldOutBadge } from './SoldOutBadge';

interface ProductCardProps {
  product: Product;
  // How many of it are already in the cart (all its variants together)
  cartQty: number;
  // Open the restaurant of the dish; without it the card is not a link
  onOpen?: () => void;
  onAdd: () => void;
  // The unit the price is per, when the product carries no variant to say it (a feed card with options)
  priceUnit?: MenuUnit | null;
  // The restaurant's name when the product does not carry its store (a feed card)
  storeName?: string;
  // The restaurant does not take orders now: this text instead of the add button
  blockedText?: string;
  // The full product is being loaded for its sheet (the add button waits)
  busy?: boolean;
}

// A dish of the feed and of the category pages (two columns): the photo with the "+" on it, the name, the restaurant, the price.
export function ProductCard({ product, priceUnit, storeName, cartQty, onOpen, onAdd, blockedText, busy = false }: ProductCardProps) {
  const t = catalogTexts.use();
  const store = product.store;
  // Only the stock the feed carries is known here (the stop-list is per store, see the store page)
  const soldOut = isProductSoldOut(product);
  const measured = (product.variants ?? []).find((variant) => isMeasuredUnit(variant.unit)) ?? (isMeasuredUnit(priceUnit ?? undefined) ? { unit: priceUnit ?? undefined } : undefined);
  const name = <span className="line-clamp-2 text-left">{product.name}</span>;

  return (
    <Offscreen as="article" name={`dish:${product.id}`} estimate={218} className="relative flex flex-col gap-2">
      <div className="relative">
        <ProductImage src={product.image_url} thumbs={product.image_thumb_urls} sizes="50vw" className={cx('h-[146px] w-full rounded-photo', soldOut && 'opacity-50 grayscale')} />
        {soldOut && <SoldOutBadge className="absolute left-2 top-2" />}
        {cartQty > 0 && (
          <span className="absolute right-2 top-2 flex h-6 min-w-6 items-center justify-center rounded-full bg-ink px-1.5 text-caption font-bold text-on-ink">
            {cartQty}
          </span>
        )}
        {!soldOut && !blockedText && <AddButton label={t('addToCart')} onClick={onAdd} busy={busy} className="bottom-2 right-2" />}
      </div>
      <div className="text-note text-fg-muted">
        <h3 className="text-item font-bold break-words text-fg">
          {onOpen ? (
            // The whole card opens the restaurant (the add button stays above this overlay)
            <button type="button" onClick={onOpen} className="cursor-pointer text-left after:absolute after:inset-0 after:content-['']">
              {name}
            </button>
          ) : (
            name
          )}
        </h3>
        {(store?.name ?? storeName) && <p className="truncate">{store?.name ?? storeName}</p>}
        <p className={cx('text-item font-bold', soldOut ? 'text-fg-muted' : 'text-fg')}>
          {hasSeveralPrices(product) ? t('priceFrom', { amount: formatMoney(getProductBasePrice(product)) }) : <Money amount={getProductBasePrice(product)} />}
          {measured && <span className="text-note font-medium text-fg-muted"> / {unitLabel(measured.unit)}</span>}
        </p>
        {!soldOut && blockedText && <p>{blockedText}</p>}
      </div>
    </Offscreen>
  );
}

// Dishes that are not there yet
export function ProductCardSkeletons({ className }: { className?: string }) {
  return [1, 2, 3, 4].map((i) => (
    <div key={i} className={cx('space-y-2', className)}>
      <div className="h-[146px] animate-pulse rounded-photo bg-soft" />
      <div className="h-4 w-3/4 animate-pulse rounded-control bg-soft" />
      <div className="h-3 w-1/2 animate-pulse rounded-control bg-soft" />
    </div>
  ));
}

// Two columns of dishes
export const DISH_GRID = 'grid grid-cols-2 gap-x-3.5 gap-y-6';
