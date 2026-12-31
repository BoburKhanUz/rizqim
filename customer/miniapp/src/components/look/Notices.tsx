import type { HTMLAttributes, ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import { cx } from '@rizqim/ui';

// The black card: the cashback, "invite a friend", "opens tomorrow at 09:00". Muted words on it: text-night-muted. In the
// dark theme it has an edge: black on dark is told apart by it.
export function NightCard({ className, ...rest }: HTMLAttributes<HTMLDivElement>) {
  return <div className={cx('rounded-panel bg-night p-5 text-on-night ring-1 ring-night-line ring-inset', className)} {...rest} />;
}

interface NoticeProps {
  title?: ReactNode;
  children?: ReactNode;
  icon?: LucideIcon;
  // Under the words: a small button
  action?: ReactNode;
  // 'alert': said at once by a screen reader; 'status': when it is idle
  role?: 'alert' | 'status';
  className?: string;
}

const TONE = {
  sun: { card: 'bg-sun text-on-sun', words: '' },
  soft: { card: 'bg-soft text-fg', words: 'text-fg-muted' },
  night: { card: 'bg-night text-on-night ring-1 ring-night-line ring-inset', words: 'text-night-muted' },
} as const;

function NoticeCard({ tone, title, children, icon: Icon, action, role, className }: NoticeProps & { tone: keyof typeof TONE }) {
  return (
    <div role={role} className={cx('flex gap-3 rounded-button px-4 py-3.5', TONE[tone].card, className)}>
      {Icon && <Icon aria-hidden="true" className="mt-px size-[22px] shrink-0" />}
      <div className="min-w-0 flex-1 break-words">
        {title && <strong className="block text-item font-bold">{title}</strong>}
        {children && <div className={cx('text-note', TONE[tone].words)}>{children}</div>}
        {action && <div className="mt-2.5">{action}</div>}
      </div>
    </div>
  );
}

// Something the customer has to do something about, that is no error: a dish has run out, the sum is under the least.
export const SunNotice = (props: NoticeProps) => <NoticeCard tone="sun" {...props} />;
// Something to know
export const SoftNotice = (props: NoticeProps) => <NoticeCard tone="soft" {...props} />;
// The restaurant is closed, and until when
export const NightNotice = (props: NoticeProps) => <NoticeCard tone="night" {...props} />;
