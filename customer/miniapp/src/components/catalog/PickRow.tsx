import type { ReactNode } from 'react';
import { Check } from 'lucide-react';
import { cx } from '../ui';

interface PickRowProps {
  // radio: one of the group; checkbox: several may be taken
  single: boolean;
  checked: boolean;
  disabled?: boolean;
  onPick: () => void;
  title: ReactNode;
  note?: ReactNode;
  // What it adds to the price, or why it cannot be taken
  value?: ReactNode;
  // The mark stands at the end of the row, after the value
  markAtEnd?: boolean;
  className?: string;
}

// One choice of a dish as a row: an extra, a part of a combo. A tap on a taken one gives it back, so it is a button and
// not a native radio. Rows stand in a `divide-y divide-line` list.
export function PickRow({ single, checked, disabled = false, onPick, title, note, value, markAtEnd = false, className }: PickRowProps) {
  const mark = (
    <span
      aria-hidden="true"
      className={cx(
        'flex size-[22px] shrink-0 items-center justify-center',
        single ? 'rounded-full' : 'rounded-[5px]',
        checked ? (single ? 'border-2 border-action' : 'bg-action text-on-action') : 'border-[1.5px] border-fg-muted',
        disabled && 'opacity-50',
      )}
    >
      {checked && (single ? <span className="size-3 rounded-full bg-action" /> : <Check className="size-4 stroke-[3]" />)}
    </span>
  );
  return (
    <button
      type="button"
      role={single ? 'radio' : 'checkbox'}
      aria-checked={checked}
      disabled={disabled}
      onClick={onPick}
      className={cx(
        'flex min-h-13 min-w-0 flex-1 cursor-pointer items-center gap-3.5 py-2 text-left focus-visible:outline-2 focus-visible:outline-brand disabled:cursor-not-allowed',
        className,
      )}
    >
      {!markAtEnd && mark}
      <span className="min-w-0 flex-1">
        <span className={cx('block text-item font-semibold break-words', disabled ? 'text-fg-muted' : 'text-fg')}>{title}</span>
        {note && <span className="block text-note text-fg-muted">{note}</span>}
      </span>
      {value && <span className={cx('shrink-0 text-fg-muted', markAtEnd ? 'text-note' : 'text-body font-semibold')}>{value}</span>}
      {markAtEnd && mark}
    </button>
  );
}

// The heading of a group of choices, with what it asks for at the other end
export function PickHead({ id, title, rule }: { id: string; title: ReactNode; rule: ReactNode }) {
  return (
    <div className="flex flex-wrap items-baseline justify-between gap-x-3">
      <h3 id={id} className="min-w-0 text-headline font-bold break-words text-fg">{title}</h3>
      <p className="text-note text-fg-muted">{rule}</p>
    </div>
  );
}
