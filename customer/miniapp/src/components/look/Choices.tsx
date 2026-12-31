import type { ReactNode } from 'react';
import { cx } from '@rizqim/ui';
import { selectionChanged } from '../../lib/twa';
import { choiceClasses, FOCUS } from './classes';

const CONTROL = 'size-[22px] shrink-0 accent-action outline-none';

interface SegmentedProps<T extends string> {
  segments: ReadonlyArray<{ value: T; label: string; disabled?: boolean; note?: string }>; // `note`: why it is off
  value: T | null;
  onChange: (value: T) => void;
  // What is chosen here, for a screen reader: "Qanday olasiz"
  label: string;
  // A press on the taken one is told too: it makes a default the person's own choice
  reselect?: boolean;
  className?: string;
}

// Two or three ways of the same thing side by side ("Yetkazib berish | Olib ketish").
export function Segmented<T extends string>({ segments, value, onChange, label, reselect = false, className }: SegmentedProps<T>) {
  return (
    <div role="group" aria-label={label} className={cx('flex flex-wrap rounded-field bg-soft p-1', className)}>
      {segments.map((segment) => {
        const taken = segment.value === value;
        return (
          <button
            key={segment.value}
            type="button"
            aria-pressed={taken}
            disabled={segment.disabled}
            onClick={() => {
              if (taken && !reselect) return;
              selectionChanged();
              onChange(segment.value);
            }}
            className={cx(
              // Side by side; one under another where the longest word has no room (the phone's largest text)
              'min-h-11 min-w-min flex-1 cursor-pointer rounded-control px-2 py-1 text-body transition-colors disabled:cursor-not-allowed',
              FOCUS,
              segment.disabled && !segment.note && 'opacity-50',
              // In the dark theme the raised part is lighter than its ground, as in the light one
              taken ? 'bg-surface font-bold text-fg shadow-lift dark:bg-outline' : 'font-semibold text-fg-muted',
            )}
          >
            {segment.label}
            {segment.note && <span className="block text-note font-medium">{segment.note}</span>}
          </button>
        );
      })}
    </div>
  );
}

interface ChipProps {
  selected: boolean;
  onClick: () => void;
  children: ReactNode;
  disabled?: boolean;
  className?: string;
}

// One of a row of filters or answers: a toggle (aria-pressed), 46px.
export function Chip({ selected, onClick, children, disabled, className }: ChipProps) {
  return (
    <button
      type="button"
      aria-pressed={selected}
      disabled={disabled}
      onClick={() => {
        selectionChanged();
        onClick();
      }}
      className={cx('min-h-[46px] shrink-0 rounded-control px-4 py-1.5 text-note font-bold text-fg', FOCUS, choiceClasses(selected, disabled), className)}
    >
      {children}
    </button>
  );
}

interface ChoiceProps {
  type: 'radio' | 'checkbox';
  // The group of the radios
  name?: string;
  checked: boolean;
  onChange: (checked: boolean) => void;
  title: ReactNode;
  // Under the title
  note?: ReactNode;
  disabled?: boolean;
  className?: string;
}

// A choice as a tile, two or three in a row: a size with its price. `hideControl`: the edge alone says which is taken.
export function ChoiceTile({ type, name, checked, onChange, title, note, disabled, hideControl = false, className }: ChoiceProps & { hideControl?: boolean }) {
  return (
    <label className={cx('relative flex min-w-0 flex-1 flex-col rounded-button px-4', hideControl ? 'gap-0.5 py-2.5' : 'gap-1 py-3.5', choiceClasses(checked, disabled), className)}>
      <span className="flex items-center justify-between gap-2">
        <span className="min-w-0 text-item font-bold break-words">{title}</span>
        <input type={type} name={name} checked={checked} disabled={disabled} onChange={(event) => onChange(event.target.checked)} className={hideControl ? 'absolute opacity-0' : cx(CONTROL, 'size-5')} />
      </span>
      {note && <span className={cx('text-body font-semibold', checked ? 'text-fg' : 'text-fg-muted')}>{note}</span>}
    </label>
  );
}

// A choice as a row: an extra with its price (the box in front), a way to pay (`icon`, `controlAtEnd`). Rows stand in a
// `divide-y divide-line` list.
export function ChoiceRow({
  type, name, checked, onChange, title, note, disabled, value, icon, controlAtEnd = false, className,
}: ChoiceProps & { value?: ReactNode; icon?: ReactNode; controlAtEnd?: boolean }) {
  const control = <input type={type} name={name} checked={checked} disabled={disabled} onChange={(event) => onChange(event.target.checked)} className={CONTROL} />;
  return (
    <label className={cx('flex min-h-13 cursor-pointer items-center gap-3.5 rounded-control py-2 has-focus-visible:outline-2 has-focus-visible:outline-brand', disabled && 'cursor-not-allowed text-fg-muted', className)}>
      {!controlAtEnd && control}
      {icon}
      <span className="min-w-0 flex-1">
        <span className={cx('block text-item break-words', note ? 'font-bold' : 'font-semibold')}>{title}</span>
        {note && <span className="block text-note text-fg-muted">{note}</span>}
      </span>
      {value && <span className="shrink-0 text-right text-body font-semibold text-fg-muted">{value}</span>}
      {controlAtEnd && control}
    </label>
  );
}
