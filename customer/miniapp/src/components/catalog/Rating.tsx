import { Star } from 'lucide-react';
import { catalogTexts } from '../../i18n/extra/catalog';
import { cx } from '../ui';

// "★ 4.8"
export function Rating({ value, className }: { value: number; className?: string }) {
  return (
    <span className={cx('inline-flex shrink-0 items-center gap-1 font-bold text-fg', className)}>
      <Star aria-hidden="true" strokeWidth={0} className="size-4 fill-accent" />
      {value.toFixed(1)}
    </span>
  );
}

// As many stars as were given
export function Stars({ count }: { count: number }) {
  const t = catalogTexts.use();
  return (
    <span role="img" aria-label={t('stars', { count })} className="flex gap-0.5">
      {Array.from({ length: Math.max(0, Math.round(count)) }, (_, i) => (
        <Star key={i} aria-hidden="true" strokeWidth={0} className="size-4 fill-accent" />
      ))}
    </span>
  );
}
