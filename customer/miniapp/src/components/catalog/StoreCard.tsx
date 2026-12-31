import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import type { StoreListItem } from '../../types';
import { formatMoney } from '../../lib/format';
import { realImageUrl } from '../../lib/image';
import { isAcceptingOrders } from '../../lib/marketplace';
import { catalogTexts } from '../../i18n/extra/catalog';
import { cx } from '../ui';
import { FavoriteButton } from './FavoriteButton';
import { Offscreen } from './Offscreen';
import { Rating } from './Rating';
import { StoreLogo } from './StoreLogo';

const LINK = 'rounded-photo focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';

// A restaurant as a row: its picture, its name and what is known of it
export function StoreRow({ to, onClick, name, imageUrl, off = false, children }: { to: string; onClick?: () => void; name: string; imageUrl: string | null | undefined; off?: boolean; children?: ReactNode }) {
  return (
    <Link to={to} onClick={onClick} className={cx('flex min-w-0 flex-1 items-center gap-3.5', LINK)}>
      <StoreLogo name={name} logoUrl={imageUrl} className={cx('h-23 w-26 rounded-tile', off && 'grayscale')} />
      <span className="flex min-w-0 flex-1 flex-col text-note text-fg-muted">
        <h3 className="text-headline font-bold break-words text-fg">{name}</h3>
        {children}
      </span>
    </Link>
  );
}

interface StoreCardProps {
  store: StoreListItem;
  // cover: its big photo, on the home screen; row: a row of the list of all restaurants, with the heart
  variant: 'cover' | 'row';
  isFavorite?: boolean;
  onToggleFavorite?: () => void;
}

// A restaurant of the lists. Only what the API really sent is shown: no rating, delivery time or minimum order is made up.
export function StoreCard({ store, variant, isFavorite = false, onToggleFavorite }: StoreCardProps) {
  const t = catalogTexts.use();
  const rating = Number(store.rating) > 0 && store.review_count > 0 ? Number(store.rating) : null;
  const from = store.delivery_fee_from !== undefined;
  const fee = Number(store.delivery_fee_from ?? store.delivery_fee ?? 0);
  const off = !isAcceptingOrders(store) || !store.is_open;
  const state = !store.is_open
    ? store.opens_at ? `${t('closed')} · ${t('opensAt', { time: store.opens_at })}` : t('closed')
    : off ? t('notAccepting') : null;
  const feeText = formatMoney(fee);
  const delivery = fee > 0 ? t('lineDelivery', { amount: from ? t('priceFrom', { amount: feeText }) : feeText }) : null;
  const minOrder = store.min_order > 0 ? t('lineMinOrder', { amount: formatMoney(store.min_order) }) : null;
  // A row is narrow: only the first thing known
  const known = [store.delivery_time, delivery ?? minOrder].filter(Boolean);
  const facts = (variant === 'row' ? known.slice(0, 1) : known).join(' · ');
  const to = `/store/${store.uuid}`;

  if (variant === 'cover') {
    const photo = realImageUrl(store.banner_url);
    return (
      <article>
        <Link to={to} className={cx('flex flex-col gap-2.5', LINK)}>
          <span className="relative flex h-37 items-center justify-center overflow-hidden rounded-photo bg-soft">
            {photo ? (
              <img src={photo} alt="" loading="lazy" decoding="async" className={cx('size-full object-cover', off && 'grayscale')} />
            ) : (
              <StoreLogo name={store.name} logoUrl={store.logo_url} className={cx('size-20 rounded-tile bg-surface!', off && 'grayscale')} />
            )}
            {state && <span className="absolute bottom-2.5 left-2.5 max-w-[calc(100%-20px)] rounded-full bg-night px-3 py-1 text-caption font-bold text-on-night ring-1 ring-night-line ring-inset">{state}</span>}
          </span>
          <span className="flex flex-col gap-0.5">
            <span className="flex items-center justify-between gap-3">
              <h3 className="min-w-0 text-headline font-bold break-words text-fg">{store.name}</h3>
              {rating !== null && <Rating value={rating} />}
            </span>
            {facts && <span className="block text-note text-fg-muted first-letter:uppercase">{facts}</span>}
          </span>
        </Link>
      </article>
    );
  }

  return (
    // The list of all restaurants is long; the home screen's is not
    <Offscreen as="article" name={`store:${store.id}`} estimate={92} className="flex items-center gap-2 py-3">
      <StoreRow to={to} name={store.name} imageUrl={realImageUrl(store.banner_url) ?? store.logo_url} off={off}>
        {store.description && <span className="line-clamp-2">{store.description}</span>}
        {state && <span className="font-bold text-fg">{state}</span>}
        {(rating !== null || facts) && (
          <span className={cx('mt-1.5 block', rating === null && 'first-letter:uppercase')}>
            {rating !== null && <Rating value={rating} className="mr-1.5 align-top" />}
            {rating !== null && facts ? `· ${facts}` : facts}
          </span>
        )}
      </StoreRow>
      {onToggleFavorite && <FavoriteButton active={isFavorite} onToggle={onToggleFavorite} />}
    </Offscreen>
  );
}
