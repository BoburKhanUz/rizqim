import { Plus } from 'lucide-react';
import { cx } from '../ui';

interface AddButtonProps {
  label: string;
  onClick: () => void;
  // How much of it is in the cart already ("1", "0,5 kg"): stands in place of the plus
  count?: string;
  // The full product is being loaded for its sheet
  busy?: boolean;
  className?: string;
}

// The round "+" on a dish's photo.
export function AddButton({ label, onClick, count, busy = false, className }: AddButtonProps) {
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      onClick={onClick}
      disabled={busy}
      aria-busy={busy || undefined}
      className={cx(
        'absolute z-10 flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-full bg-action text-main font-extrabold text-on-action shadow-lift transition-transform',
        'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-wait motion-safe:active:scale-90',
        count && count.length > 2 && 'px-3',
        className,
      )}
    >
      {count ?? <Plus aria-hidden="true" className={cx('size-[22px]', busy && 'motion-safe:animate-pulse')} />}
    </button>
  );
}
