import type { ReactNode } from 'react';
import { ChevronRight, type LucideIcon } from 'lucide-react';
import { cx } from '@rizqim/ui';

interface SelectRowProps {
  title: ReactNode;
  note?: ReactNode;
  icon: LucideIcon;
  // What is chosen here, for a screen reader: "Filialni tanlang"
  label: string;
  value: string | number;
  onChange: (value: string) => void;
  // The <option>s
  children: ReactNode;
  className?: string;
}

// A ListRow that chooses from a list: the phone's own picker opens on a tap anywhere in the row. The select lies over the
// row, unseen, so what stands in the row can be more than the words of the chosen option.
export function SelectRow({ title, note, icon: Icon, label, value, onChange, children, className }: SelectRowProps) {
  return (
    <div className={cx('relative flex min-h-[62px] w-full items-center gap-3.5 rounded-control py-2 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand', className)}>
      <Icon aria-hidden="true" className="size-[22px] shrink-0 text-fg" />
      <span className="min-w-0 flex-1">
        <span className="block text-item font-bold break-words text-fg">{title}</span>
        {note && <span className="block text-note break-words text-fg-muted">{note}</span>}
      </span>
      <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />
      <select aria-label={label} value={value} onChange={(event) => onChange(event.target.value)} className="absolute inset-0 size-full cursor-pointer text-item opacity-0">
        {children}
      </select>
    </div>
  );
}
