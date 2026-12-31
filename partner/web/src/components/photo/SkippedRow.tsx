'use client';

import { useT } from '../I18nProvider';

// A line that is left out, why (`note`), and the way back
export function SkippedRow({ name, note, back, onBack }: { name: string; note?: string | null; back?: string; onBack: () => void }) {
  const t = useT();
  return (
    <li className="flex min-h-14 items-center justify-between gap-3 py-1 pl-4 pr-2">
      <span className="min-w-0 text-body text-fg-muted [overflow-wrap:anywhere]">
        {name}
        {note && <span className="block text-footnote">{note}</span>}
      </span>
      <button
        type="button"
        aria-label={back ? `${name}: ${back}` : t('ph_bring_back_name', { name })}
        onClick={onBack}
        className="min-h-11 shrink-0 rounded-control px-2 text-body font-bold text-brand focus-visible:outline-2 focus-visible:outline-brand"
      >
        {back ?? t('ph_bring_back')}
      </button>
    </li>
  );
}
