import { Info, MapPinOff, Moon } from 'lucide-react';
import { formatKm, formatMoney } from '../../lib/format';
import { toAmount } from '../../lib/money';
import { refusalMessage } from '../../lib/orderErrors';
import { useLanguageStore } from '../../store/languageStore';
import type { DeliveryQuoteState } from '../../hooks/useDeliveryQuote';
import { NightNotice, ShopButton, SunNotice } from '../look';
import { Spinner } from '../ui';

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
        <p role="status" className="flex items-center gap-2 text-note text-fg-muted">
          <Spinner className="size-4" /> {t('quoteLoading')}
        </p>
      );

    case 'refused': {
      // The app's own words for the reason in the language it speaks now; else the server's sentence
      const reason = refusalMessage(quote.reason, null, quote.hours, quote.storeClosed) ?? quote.message;
      // A closed store refuses every address, and pickup too: neither is blamed or offered
      if (quote.storeClosed) return <NightNotice role="alert" icon={Moon}>{reason}</NightNotice>;
      return (
        <SunNotice
          role="alert"
          icon={MapPinOff}
          title={t('quoteRefusedTitle')}
          action={onChoosePickup && <ShopButton size="sm" onClick={onChoosePickup}>{t('quoteChoosePickup')}</ShopButton>}
        >
          {reason}
        </SunNotice>
      );
    }

    case 'error':
      return (
        <SunNotice role="alert" icon={Info} action={<ShopButton size="sm" onClick={quote.retry}>{t('quoteRetry')}</ShopButton>}>
          {t('quoteError')}
        </SunNotice>
      );

    case 'ready': {
      const { quote: data } = quote;
      const fee = toAmount(data.delivery_price);
      const minOrder = toAmount(data.min_order_amount);
      const km = data.pricing === 'distance' && data.distance_km !== undefined ? formatKm(data.distance_km) : null;
      return (
        <p role="status" className="flex flex-wrap gap-x-3 pl-9 text-note text-fg-muted">
          <span>
            {km === null ? t('quoteFee', { fee: fee > 0 ? formatMoney(fee) : t('cartFree') }) : fee > 0 ? t('quoteFeeKm', { fee: formatMoney(fee), km }) : t('quoteFreeKm', { km })}
          </span>
          {data.eta && <span className="whitespace-nowrap">{t('quoteEta', { n: data.eta.minutes })}</span>}
          {minOrder > 0 && <span>{t('quoteMinOrder', { amount: formatMoney(minOrder) })}</span>}
        </p>
      );
    }
  }
}
