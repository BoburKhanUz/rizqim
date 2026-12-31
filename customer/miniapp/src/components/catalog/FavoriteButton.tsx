import { Heart } from 'lucide-react';
import { catalogTexts } from '../../i18n/extra/catalog';
import { cx } from '../ui';

interface FavoriteButtonProps {
  active: boolean;
  onToggle: () => void;
  // On a photo the button gets its own surface so the heart stays visible
  onPhoto?: boolean;
  className?: string;
}

// The heart of a store: a 44x44 toggle.
export function FavoriteButton({ active, onToggle, onPhoto = false, className }: FavoriteButtonProps) {
  const t = catalogTexts.use();
  const label = t(active ? 'favoriteRemove' : 'favoriteAdd');
  return (
    <button
      type="button"
      aria-pressed={active}
      aria-label={label}
      title={label}
      onClick={onToggle}
      className={cx(
        'flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full transition-transform motion-safe:active:scale-90',
        'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
        onPhoto && 'bg-surface',
        className,
      )}
    >
      <Heart aria-hidden="true" className={cx('size-[22px]', active ? 'fill-action text-action' : onPhoto ? 'text-fg' : 'text-fg-muted')} />
    </button>
  );
}
