import { useId, type ReactNode } from 'react';
import { cx } from '@rizqim/ui';

interface ShopSectionProps {
  title: ReactNode;
  // At the other end of the heading's line: a link, a count. Goes under the heading where a large text leaves no room
  action?: ReactNode;
  children?: ReactNode;
  className?: string;
}

// A part of a page under its 21px heading.
export function ShopSection({ title, action, children, className }: ShopSectionProps) {
  const id = useId();
  return (
    <section aria-labelledby={id} className={cx('flex flex-col gap-3.5', className)}>
      <div className="flex flex-wrap items-center justify-between gap-x-3">
        <h2 id={id} className="text-heading font-extrabold text-fg">{title}</h2>
        {action}
      </div>
      {children}
    </section>
  );
}
