import { CalendarClock } from 'lucide-react';
import type { PickupWords } from '@rizqim/staff';

// A pickup for later on the staff's card and screen of an order: when the customer comes, and when to start cooking
export function PickupForLater({ words }: { words: PickupWords }) {
  return (
    <p className="flex items-start gap-1.5 rounded-control bg-info-soft px-2.5 py-1.5 text-footnote text-info-soft-fg" data-testid="pickup-for-later">
      <CalendarClock aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
      <span className="min-w-0">
        <span className="font-bold">{words.forTime}</span>
        {words.cook && ` · ${words.cook}`}
      </span>
    </p>
  );
}
