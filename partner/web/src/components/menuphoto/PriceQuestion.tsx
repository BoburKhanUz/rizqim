'use client';

import { formatNumber } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';

// "2 800 so'mmi yoki 28 000 so'mmi?": a typed price that seems to miss its zeros, asked about where it stands
export function PriceQuestion({ price, likely, onChoose }: { price: number; likely: number; onChoose: (price: number) => void }) {
  const { t, language } = useI18n();
  return (
    <div className="mt-1.5 flex w-full flex-col gap-2">
      <p role="alert" className="text-body font-bold text-warning-soft-fg">
        {t('mph_price_zeros', { price: formatNumber(price, language), likely: formatNumber(likely, language) })}
      </p>
      <div className="flex flex-wrap gap-2">
        {[price, likely].map((one) => (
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
