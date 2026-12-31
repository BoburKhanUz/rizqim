import type { ReactNode } from 'react';
import { cx } from '@rizqim/ui';

type IconProps = { className?: string };

// The customer's tabs: solid icons in the colour of their words, drawn for this bar (lucide has outlines only).
function Solid({ className, children }: IconProps & { children: ReactNode }) {
  return (
    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className={cx('shrink-0', className)}>
      {children}
    </svg>
  );
}

export const HomeIcon = ({ className }: IconProps) => (
  <Solid className={className}>
    <path d="M4 10.5 12 4l8 6.5V20h-5.5v-5.5h-5V20H4Z" fill="currentColor" />
  </Solid>
);

export const ReceiptIcon = ({ className }: IconProps) => (
  <Solid className={className}>
    <path d="M5.5 3.5h13v17l-3.25-2-3.25 2-3.25-2-3.25 2Z" fill="currentColor" />
    <path d="M9 8.5h6M9 12.5h6" className="stroke-page" />
  </Solid>
);

export const BasketIcon = ({ className }: IconProps) => (
  <Solid className={className}>
    <path d="M3.5 10.5h17L18.5 20h-13Z" fill="currentColor" />
    <path d="M7.5 10 11 4M16.5 10 13 4" />
  </Solid>
);

export const PersonIcon = ({ className }: IconProps) => (
  <Solid className={className}>
    <circle cx="12" cy="8" r="4" fill="currentColor" />
    <path d="M4.5 20.5a7.5 7.5 0 0 1 15 0Z" fill="currentColor" />
  </Solid>
);
