import type { ReactNode } from 'react';
import { SlidersHorizontal } from 'lucide-react';
import { Button, cx } from '@rizqim/ui';
import { useT } from './I18nProvider';

// A phone keeps the less used filters behind one button, so the list starts on the first screen; from `sm` up they are always
// shown. `active` counts the folded filters that are on. Goes inside the filters' grid: its fields stay cells of that grid.
export function FilterFold({ open, onToggle, active, children }: { open: boolean; onToggle: () => void; active: number; children: ReactNode }) {
  const t = useT();
  return (
    <>
      <Button variant="secondary" icon={SlidersHorizontal} aria-expanded={open} onClick={onToggle} className="sm:hidden">
        {active > 0 ? t('filtersOn', { count: active }) : t('filters')}
      </Button>
      <div className={cx('contents', !open && 'max-sm:hidden')}>{children}</div>
    </>
  );
}
