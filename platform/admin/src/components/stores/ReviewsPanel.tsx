'use client';

import { useState } from 'react';
import { EyeOff, Eye, Star } from 'lucide-react';
import { Button, Card, CardSkeletons, EmptyState, InlineError, Pill } from '@rizqim/ui';
import { useModerateReview, useStoreReviews, type ReviewFilter, type StoreReview } from '@/lib/api/stores';
import { errorText, fieldError } from '@/lib/errors';
import { when } from '@/lib/format';
import { useT } from '../I18nProvider';
import { ReasonForm } from './StoreDialogs';

const FILTERS: readonly ReviewFilter[] = ['all', 'hidden', 'visible'];

// Q1: the "Sharhlar" tab of a store's card. Reads GET /admin/stores/{id}/reviews (stores.view). Hiding and showing a review
// (admin.reviews.moderate) ask for a reason; the step-up (403 reauth_required) is asked by the shell, which repeats the call.
export function ReviewsPanel({ storeId, canModerate, onNotice }: { storeId: number; canModerate: boolean; onNotice: (message: string) => void }) {
  const t = useT();
  const [filter, setFilter] = useState<ReviewFilter>('all');
  const [page, setPage] = useState(1);
  const [acting, setActing] = useState<{ review: StoreReview; hide: boolean } | null>(null);
  const reviews = useStoreReviews(storeId, filter, page);
  const moderate = useModerateReview();

  if (reviews.isError) {
    return <InlineError title={t('stores_reviews_loadError')} message={errorText(reviews.error, t)} retryLabel={t('retry')} retrying={reviews.isFetching} onRetry={() => void reviews.refetch()} />;
  }
  if (!reviews.isSuccess) return <CardSkeletons count={3} lines={3} label={t('loading')} />;

  const { data: rows, counts, store } = reviews.data;
  const countOf: Record<ReviewFilter, number> = { all: counts.total, hidden: counts.hidden, visible: counts.total - counts.hidden };
  const pick = (next: ReviewFilter) => {
    setFilter(next);
    setPage(1);
  };
  const close = () => {
    setActing(null);
    moderate.reset();
  };

  return (
    <>
      <p className="text-footnote text-fg-muted">{t('stores_reviews_summary', { rating: store.rating, count: store.review_count })}</p>
      <div role="group" aria-label={t('stores_reviews_filters')} className="flex flex-wrap gap-2">
        {FILTERS.map((key) => (
          <Button key={key} variant={filter === key ? 'primary' : 'secondary'} aria-pressed={filter === key} onClick={() => pick(key)}>
            {t(`stores_reviews_${key}`, { count: countOf[key] })}
          </Button>
        ))}
      </div>

      {rows.length === 0 ? (
        <EmptyState icon={Star} title={t('stores_reviews_empty')} />
      ) : (
        <ul aria-label={t('stores_reviews_list')} className="flex flex-col gap-3">
          {rows.map((review) => (
            <li key={review.id}>
              <Card className="flex flex-col gap-2">
                <div className="flex flex-wrap items-center gap-2 text-footnote">
                  <span className="font-bold text-fg">{'★'.repeat(Math.max(0, Math.min(5, review.rating)))}</span>
                  <span className="text-fg-muted">{review.rating}/5</span>
                  <span className="text-fg">{review.author ? review.author.name : t('stores_reviews_deletedAuthor')}</span>
                  {review.author?.phone && <span className="text-fg-muted">{review.author.phone}</span>}
                  <span className="text-fg-muted">{when(review.created_at)}</span>
                  {review.order_id !== null && <span className="text-fg-muted">{t('stores_reviews_order', { id: review.order_id })}</span>}
                  {review.hidden && <Pill tone="warning">{t('stores_reviews_badge')}</Pill>}
                </div>
                <p className="break-words text-footnote text-fg">{review.comment || t('stores_reviews_noComment')}</p>
                {review.hidden && (
                  <div className="flex flex-col gap-0.5 text-caption text-fg-muted">
                    <span>{t('stores_reviews_hiddenBy', { name: review.hidden_by?.name ?? '—', time: when(review.hidden_at) })}</span>
                    {review.hidden_reason && <span>{t('stores_reviews_hiddenReason', { reason: review.hidden_reason })}</span>}
                  </div>
                )}
                {canModerate && (
                  <div>
                    <Button variant="secondary" icon={review.hidden ? Eye : EyeOff} onClick={() => setActing({ review, hide: !review.hidden })}>
                      {t(review.hidden ? 'stores_reviews_unhide' : 'stores_reviews_hide')}
                    </Button>
                  </div>
                )}
              </Card>
            </li>
          ))}
        </ul>
      )}

      {reviews.data.last_page > 1 && (
        <div className="flex items-center justify-between gap-2">
          <Button variant="secondary" disabled={reviews.data.current_page <= 1} onClick={() => setPage(reviews.data.current_page - 1)}>
            {t('stores_prev')}
          </Button>
          <span className="text-footnote text-fg-muted">{t('stores_pageOf', { page: reviews.data.current_page, pages: reviews.data.last_page })}</span>
          <Button variant="secondary" disabled={reviews.data.current_page >= reviews.data.last_page} onClick={() => setPage(reviews.data.current_page + 1)}>
            {t('stores_next')}
          </Button>
        </div>
      )}

      {acting && canModerate && (
        <ReasonForm
          title={t(acting.hide ? 'stores_reviews_hideTitle' : 'stores_reviews_unhideTitle')}
          text={t(acting.hide ? 'stores_reviews_hideText' : 'stores_reviews_unhideText')}
          submitLabel={t(acting.hide ? 'stores_reviews_hideConfirm' : 'stores_reviews_unhideConfirm')}
          tone={acting.hide ? 'danger' : 'primary'}
          busy={moderate.isPending}
          error={moderate.error ? errorText(moderate.error, t) : null}
          reasonError={fieldError(moderate.error, 'reason')}
          onClose={close}
          onSubmit={(reason) =>
            moderate.mutate(
              { id: acting.review.id, hide: acting.hide, reason },
              {
                onSuccess: () => {
                  onNotice(t(acting.hide ? 'stores_reviews_hideDone' : 'stores_reviews_unhideDone'));
                  setActing(null);
                },
              },
            )
          }
        />
      )}
    </>
  );
}
