'use client';

import { useT } from '../I18nProvider';

// A line that is left out, and the way back
export function SkippedRow({ name, onBack }: { name: string; onBack: () => void }) {
  const t = useT();
  return (
    <li className="flex min-h-14 items-center justify-between gap-3 py-1 pl-4 pr-2">
      <span className="min-w-0 text-body text-fg-muted [overflow-wrap:anywhere]">{name}</span>
      <button
        type="button"
        aria-label={t('ph_bring_back_name', { name })}
        onClick={onBack}
        className="min-h-11 shrink-0 rounded-control px-2 text-body font-bold text-brand focus-visible:outline-2 focus-visible:outline-brand"
      >
        {t('ph_bring_back')}
      </button>
    </li>
  );
}
