import { AlertTriangle, Bike, Clock } from 'lucide-react';
import { formatKm, formatMoney } from '../../lib/format';
import { toAmount } from '../../lib/money';
import { refusalMessage } from '../../lib/orderErrors';
import { useLanguageStore } from '../../store/languageStore';
import type { DeliveryQuoteState } from '../../hooks/useDeliveryQuote';
import { Button, Spinner } from '../ui';

interface DeliveryQuoteNoteProps {
  quote: DeliveryQuoteState & { retry: () => void };
  // Pickup is the way out of an address nobody delivers to; absent when the store takes no pickup
  onChoosePickup?: () => void;
}

// What the server said about delivering to the chosen address, under the address: the fee (or "Bepul"), the minimum
// order and the time, or why it will not deliver there. Nothing is calculated here.
export function DeliveryQuoteNote({ quote, onChoosePickup }: DeliveryQuoteNoteProps) {
  const t = useLanguageStore((state) => state.t);
  switch (quote.status) {
    case 'off':
    case 'unconfigured':
      return null;

    case 'loading':
      return (
        <p role="status" className="flex items-center gap-2 text-footnote text-fg-muted">
          <Spinner className="size-4" /> {t('quoteLoading')}
        </p>
      );

    case 'refused':
      return (
        <div role="alert" className="flex items-start gap-3 rounded-card bg-danger-soft p-3 text-danger-soft-fg">
          <AlertTriangle aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
          <div className="flex min-w-0 flex-col items-start gap-2">
            {/* A closed store refuses every address, and pickup too: neither is blamed or offered */}
            {!quote.storeClosed && <p className="text-footnote font-bold">{t('quoteRefusedTitle')}</p>}
            {/* The app's own words for the reason in the language it speaks now; else the server's sentence */}
            <p className="text-footnote">{refusalMessage(quote.reason, null, quote.hours, quote.storeClosed) ?? quote.message}</p>
            {onChoosePickup && !quote.storeClosed && (
              <Button variant="secondary" onClick={onChoosePickup}>
                {t('quoteChoosePickup')}
              </Button>
            )}
          </div>
        </div>
      );

    case 'error':
      return (
        <div role="alert" className="flex items-start gap-3 rounded-card bg-warning-soft p-3 text-warning-soft-fg">
          <AlertTriangle aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
          <div className="flex min-w-0 flex-col items-start gap-2">
            <p className="text-footnote">{t('quoteError')}</p>
            <Button variant="secondary" onClick={quote.retry}>
              {t('quoteRetry')}
            </Button>
          </div>
        </div>
      );

    case 'ready': {
      const { quote: data } = quote;
      const fee = toAmount(data.delivery_price);
      const minOrder = toAmount(data.min_order_amount);
      const km = data.pricing === 'distance' && data.distance_km !== undefined ? formatKm(data.distance_km) : null;
      return (
        <div role="status" className="flex flex-col gap-1.5 rounded-card bg-surface-2 p-3 text-footnote text-fg-muted">
          <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-fg">
            <span className="flex items-center gap-2 font-bold">
              <Bike aria-hidden="true" className="size-4 shrink-0 text-brand" />
              {km === null ? t('quoteFee', { fee: fee > 0 ? formatMoney(fee) : t('cartFree') }) : fee > 0 ? t('quoteFeeKm', { fee: formatMoney(fee), km }) : t('quoteFreeKm', { km })}
            </span>
            {data.eta && (
              <span className="flex items-center gap-1 whitespace-nowrap font-normal text-fg-muted">
                <Clock aria-hidden="true" className="size-4" /> {t('quoteEta', { n: data.eta.minutes })}
              </span>
            )}
          </p>
          {minOrder > 0 && <p>{t('quoteMinOrder', { amount: formatMoney(minOrder) })}</p>}
        </div>
      );
    }
  }
}
