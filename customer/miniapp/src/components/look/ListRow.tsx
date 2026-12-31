import type { ReactNode } from 'react';
import { ChevronRight, type LucideIcon } from 'lucide-react';
import { Link } from 'react-router-dom';
import { cx } from '@rizqim/ui';
import { FOCUS } from './classes';

interface ListRowProps {
  title: ReactNode;
  icon?: LucideIcon;
  // Under the title; with it the title is bold and the icon ink
  note?: ReactNode;
  // At the end, before the arrow: "2 ta", "O'zbekcha"
  value?: ReactNode;
  // Where it leads: a page of the app (`to`), an address outside (`href`), or what it does (`onClick`). None: only a line
  to?: string;
  href?: string;
  onClick?: () => void;
  disabled?: boolean;
  danger?: boolean;
  // Instead of the arrow (a switch, a spinner)
  end?: ReactNode;
  className?: string;
}

// A line of a list (the profile, the settings, what the cart is made of), at least 58px. Rows stand in a
// `divide-y divide-line` list.
export function ListRow({ title, icon: Icon, note, value, to, href, onClick, disabled, danger = false, end, className }: ListRowProps) {
  const leads = Boolean(to || href || onClick);
  const look = cx(
    'flex w-full items-center gap-3.5 py-2 text-left', note ? 'min-h-[62px]' : 'min-h-[58px]',
    leads && 'cursor-pointer disabled:cursor-not-allowed disabled:opacity-50', leads && FOCUS, className,
  );
  const tone = danger ? 'text-danger-soft-fg' : note ? 'text-fg' : 'text-fg-muted';
  const body = (
    <>
      {Icon && <Icon aria-hidden="true" className={cx('size-[22px] shrink-0', tone)} />}
      <span className="min-w-0 flex-1">
        <span className={cx('block text-item break-words', note ? 'font-bold' : 'font-semibold', danger ? 'text-danger-soft-fg' : 'text-fg')}>{title}</span>
        {note && <span className="block text-note break-words text-fg-muted">{note}</span>}
      </span>
      {value && <span className="max-w-1/2 text-right text-note text-fg-muted">{value}</span>}
      {end ?? (leads && <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />)}
    </>
  );
  if (to) return <Link to={to} onClick={onClick} className={look}>{body}</Link>;
  if (href) return <a href={href} target="_blank" rel="noreferrer" onClick={onClick} className={look}>{body}</a>;
  if (onClick) return <button type="button" onClick={onClick} disabled={disabled} className={look}>{body}</button>;
  return <div className={look}>{body}</div>;
}
