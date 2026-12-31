import { useState } from 'react';
import { Star, Utensils, X } from 'lucide-react';
import { ActionBar, RoundButton, ShopButton, softFieldClass } from '../../components/look';
import { FOCUS } from '../../components/look/classes';
import { useFullScreenPage } from '../../components/navigation/fullScreen';
import { useLeave } from '../../components/navigation/useLeave';
import { useSettled } from '../../hooks/useSettled';
import { cx, Field } from '../../components/ui';
import { orderViewTexts } from '../../i18n/extra/orderView';
import { getApiErrorMessage, logApiError } from '../../lib/apiError';
import { showAlert } from '../../lib/dialogs';
import { formatDate } from '../../lib/format';
import { hapticFeedback } from '../../lib/telegram';
import { isTelegramHost, selectionChanged } from '../../lib/twa';
import { useKeyboard, useOffline } from '../../platform/hooks';
import api from '../../services/api';
import { useLanguageStore } from '../../store/languageStore';
import type { Order } from '../../types';
import { storeNameOf } from './orderView';

// How the food was: the stars and a few words. While the keyboard is open the picture goes, so the stars, the words being
// typed and the button are on the screen together
export function RatePage({ order }: { order: Order }) {
  const { t, language } = useLanguageStore();
  const tx = orderViewTexts.use();
  const leave = useLeave(`/orders/${order.uuid}`);
  const { offline } = useOffline();
  const keyboard = useKeyboard();
  const [rating, setRating] = useState(5);
  const [comment, setComment] = useState('');
  const [isSending, setIsSending] = useState(false);
  // Opened from a button at the same place, with the stars already chosen; a star and then the button may be fast
  const settled = useSettled(order.uuid, false);
  useFullScreenPage();

  const send = async () => {
    hapticFeedback('medium');
    setIsSending(true);
    try {
      await api.post(`/stores/${order.store_id}/rate`, { rating, comment, order_id: order.id });
      hapticFeedback('success');
      leave();
      void showAlert(t('rateThanks'));
    } catch (err) {
      logApiError('Failed to submit rating:', err);
      hapticFeedback('error');
      void showAlert(getApiErrorMessage(err) || t('genericError'));
      setIsSending(false);
    }
  };

  const about = [storeNameOf(order), formatDate(order.created_at, language)].filter(Boolean).join(', ');

  return (
    <div className="flex min-h-[70vh] flex-col px-5 pb-4">
      <div className="flex min-h-15 items-center pt-2">{!isTelegramHost() && <RoundButton icon={X} label={t('close')} className="-ml-2" disabled={isSending} onClick={leave} />}</div>
      {!keyboard.open && (
        <span aria-hidden="true" className="mx-auto mt-5 flex size-[116px] items-center justify-center rounded-full bg-soft">
          <Utensils className="size-12" />
        </span>
      )}
      <h1 className={cx('text-center font-extrabold break-words', keyboard.open ? 'text-heading' : 'mt-5 text-hero')}>{tx('rateTitle')}</h1>
      <p className="mt-1 text-center text-body break-words text-fg-muted">{about}</p>

      <div role="radiogroup" aria-label={t('rateTitle')} className={cx('flex justify-center gap-1.5', keyboard.open ? 'mt-1' : 'mt-5')}>
        {[1, 2, 3, 4, 5].map((star) => (
          <button
            key={star}
            type="button"
            role="radio"
            aria-checked={star === rating}
            aria-label={t('rateStars', { n: star })}
            onClick={() => {
              selectionChanged();
              setRating(star);
            }}
            className={cx('flex h-14 w-14 min-w-0 cursor-pointer items-center justify-center rounded-full', FOCUS)}
          >
            <Star aria-hidden="true" className={cx('size-[46px] transition-colors motion-reduce:transition-none', star <= rating ? 'fill-accent text-accent' : 'fill-track text-track')} />
          </button>
        ))}
      </div>

      <Field label={t('rateComment')} className="mt-6 [&>label]:text-note [&>label]:font-semibold">
        {(control) => (
          <textarea
            {...control}
            value={comment}
            onChange={(event) => setComment(event.target.value)}
            placeholder={tx('ratePlaceholder')}
            className={cx(softFieldClass, 'resize-none', keyboard.open ? 'h-20' : 'h-[132px]')}
          />
        )}
      </Field>

      <ActionBar>
        <ShopButton kind="main" fullWidth loading={isSending} disabled={offline} onClick={() => void (settled() && send())}>
          {isSending ? t('rateSending') : t('rateSend')}
        </ShopButton>
      </ActionBar>
    </div>
  );
}
