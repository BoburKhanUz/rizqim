import type { ButtonHTMLAttributes } from 'react';
import type { LucideIcon } from 'lucide-react';
import { cx } from '@rizqim/ui';
import { FOCUS } from './classes';

const TONE = {
  plain: 'text-fg',
  soft: 'bg-soft text-fg',
  // Over a photo: a ground of its own
  photo: 'bg-surface text-fg',
  // The "+" on a dish
  action: 'bg-action text-on-action shadow-lift',
} as const;

export interface RoundButtonProps extends Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'aria-label' | 'children'> {
  icon: LucideIcon;
  label: string;
  tone?: keyof typeof TONE;
  // A picked heart: filled, orange
  filled?: boolean;
}

// A round 44px button that is only an icon.
export function RoundButton({ icon: Icon, label, tone = 'plain', filled = false, className, type = 'button', ...rest }: RoundButtonProps) {
  return (
    <button
      type={type}
      aria-label={label}
      title={label}
      className={cx('inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full transition-transform disabled:opacity-50 motion-safe:active:scale-95', FOCUS, TONE[tone], className)}
      {...rest}
    >
      <Icon aria-hidden="true" className={cx('size-[22px]', filled && 'fill-action text-action')} />
    </button>
  );
}
