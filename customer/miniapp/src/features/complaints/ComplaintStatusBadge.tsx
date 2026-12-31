import { CircleCheck, Clock, Eye, Lock, MessageSquare, type LucideIcon } from 'lucide-react';
import { cx } from '../../components/ui';
import { TONE_BADGE, type StatusTone } from '../../lib/orderStatus';
import { useStatusLabel } from './useStatusLabel';

// Status of a complaint: tone + icon + label (the label says it, the colour only helps)
const STATUS_LOOK: Record<string, { tone: StatusTone | 'brand'; icon: LucideIcon }> = {
  pending: { tone: 'warning', icon: Clock },
  owner_replied: { tone: 'info', icon: MessageSquare },
  in_review: { tone: 'brand', icon: Eye },
  resolved: { tone: 'success', icon: CircleCheck },
  closed: { tone: 'neutral', icon: Lock },
};

const BADGE: Record<StatusTone | 'brand', string> = { ...TONE_BADGE, brand: 'bg-brand-soft text-brand-soft-fg' };

export function ComplaintStatusBadge({ status }: { status: string }) {
  const statusLabel = useStatusLabel();
  const look = STATUS_LOOK[status] ?? { tone: 'neutral' as const, icon: Clock };
  const label = statusLabel(status);
  const Icon = look.icon;
  return (
    <span className={cx('inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-1 text-caption font-bold', BADGE[look.tone])}>
      <Icon aria-hidden="true" className="size-3.5 shrink-0" />
      {label}
    </span>
  );
}
