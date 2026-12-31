'use client';

import { cx } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import type { RowUnit, UnitChoice as Choice } from './api';

// "bog'lam | kg": what a quantity is counted in, one press
export function UnitChoice({ units, value, name, onChoose }: { units: Choice[]; value: RowUnit; name: string; onChoose: (unit: RowUnit) => void }) {
  const t = useT();
  return (
    <div role="group" aria-label={`${t('sph_unit')}: ${name}`} className="flex min-h-12 shrink-0 overflow-hidden rounded-control border border-line bg-surface">
      {units.map(({ unit }) => (
        <button
          key={unit}
          type="button"
          aria-pressed={unit === value}
          onClick={() => onChoose(unit)}
          className={cx('min-w-12 px-3 text-body font-bold focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-current', unit === value ? 'bg-fg text-surface' : 'text-fg')}
        >
          {t(`sph_u_${unit}`)}
        </button>
      ))}
    </div>
  );
}
