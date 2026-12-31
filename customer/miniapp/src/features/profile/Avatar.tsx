import { UserRound } from 'lucide-react';
import { cx } from '../../components/ui';

/** The first letters of the name on a soft circle. */
export function Avatar({ name, className }: { name?: string | null; className: string }) {
  const words = (name ?? '').trim().split(/\s+/).filter(Boolean);
  const initials = words.slice(0, 2).map((word) => [...word][0]).join('').toUpperCase();
  return (
    <span aria-hidden="true" className={cx('flex shrink-0 items-center justify-center rounded-full bg-soft font-extrabold', className)}>
      {initials || <UserRound className="size-1/2" />}
    </span>
  );
}
