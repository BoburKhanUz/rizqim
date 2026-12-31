import { useLayoutEffect } from 'react';
import { MessageSquare } from 'lucide-react';
import { catalogTexts } from '../../i18n/extra/catalog';
import { formatDate } from '../../lib/format';
import { storeText } from '../../lib/storeText';
import type { StoreCatalogStore } from '../../types';
import { SellerInfo } from '../SellerInfo';
import { EmptyState, PageHeader } from '../ui';
import { Stars } from './Rating';

// The reviews of a restaurant (/store/:id?section=reviews), and who sells the food.
export function StoreReviews({ store }: { store: StoreCatalogStore }) {
  const t = catalogTexts.use();
  const rating = Number(store.rating);
  const reviews = store.ratings ?? [];
  // The address is the menu's but for the question mark, and the menu may be scrolled down
  useLayoutEffect(() => window.scrollTo(0, 0), []);

  return (
    <div className="flex flex-col px-5 pb-6 animate-fade-in">
      <PageHeader back title={store.name} />
      {rating > 0 && store.review_count > 0 && (
        <div className="flex items-center gap-5 pb-2 pt-4">
          <span className="text-[56px] leading-14 font-extrabold text-fg">{rating.toFixed(1)}</span>
          <div className="flex min-w-0 flex-col gap-1">
            <Stars count={rating} />
            <p className="text-body text-fg-muted">{t('reviewsBased', { count: store.review_count })}</p>
          </div>
        </div>
      )}
      {reviews.length > 0 ? (
        <section aria-label={t('reviews')} className="divide-y divide-line">
          {reviews.map((review) => (
            <article key={review.id} className="py-3.5">
              <div className="flex items-center justify-between gap-3">
                <p className="min-w-0 truncate text-item font-bold text-fg">{storeText(review.user?.name, 'customer')}</p>
                <p className="shrink-0 text-note text-fg-muted">{formatDate(review.created_at)}</p>
              </div>
              <div className="mt-1">
                <Stars count={review.rating} />
              </div>
              {review.comment && <p className="mt-1.5 text-body leading-[1.47] break-words text-fg">{review.comment}</p>}
            </article>
          ))}
        </section>
      ) : (
        <EmptyState icon={MessageSquare} title={t('noReviews')} />
      )}
      <SellerInfo seller={store.seller} showOperator className="mt-5" />
    </div>
  );
}
