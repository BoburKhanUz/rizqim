'use client';

import { useEffect, useRef } from 'react';
import { formatNumber } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';

// "28 000 yoki 2 800 so'mmi?": a typed price that seems to miss its zeros, asked about where it stands
export function PriceQuestion({ price, likely, onChoose }: { price: number; likely: readonly number[]; onChoose: (price: number) => void }) {
  const { t, language } = useI18n();
  const question = useRef<HTMLDivElement>(null);
  // Clear of the button bar and the keyboard, for the person who is at this dish
  useEffect(() => {
    const row = question.current?.closest('[data-dish]');
    if (!row || row.contains(document.activeElement)) question.current?.scrollIntoView?.({ block: 'nearest' });
  }, []);
  return (
    <div ref={question} className="mt-1.5 flex w-full flex-col gap-2">
      <p role="alert" className="text-body font-bold text-warning-soft-fg">
        {t('mph_price_zeros', { likely: likely.map((one) => formatNumber(one, language)).join(', '), price: formatNumber(price, language) })}
      </p>
      <div className="flex flex-wrap gap-2">
        {[...likely, price].map((one) => (
          <button
            key={one}
            type="button"
            onClick={() => onChoose(one)}
            className="min-h-11 rounded-card border border-fg bg-surface px-4 text-body font-bold tabular-nums text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
          >
            {formatNumber(one, language)}
          </button>
        ))}
      </div>
    </div>
  );
}
