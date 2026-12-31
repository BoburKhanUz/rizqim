import type { ReactNode } from 'react';
import type { ImageThumbs } from '../../types';
import { ProductImage, cx } from '../ui';

interface DishRowProps {
  name: string;
  // Under the name: the restaurant, what is in it
  note?: string | null;
  price: ReactNode;
  // After the price: "Tugadi", why it cannot be ordered
  state?: ReactNode;
  image: string | null | undefined;
  thumbs?: ImageThumbs | null;
  // It cannot be ordered now
  off?: boolean;
  // A tap anywhere on the row
  onOpen?: () => void;
  // On the photo's corner: the "+", or the stepper
  control?: ReactNode;
}

// A dish as a row: its words, and its photo with the "+" on it. The menu of a store, what a search found.
export function DishRow({ name, note, price, state, image, thumbs, off = false, onOpen, control }: DishRowProps) {
  return (
    <div className="relative flex gap-4 py-3.5">
      <div className="flex min-w-0 flex-1 flex-col gap-1">
        <h3 className={cx('text-headline font-bold break-words', off ? 'text-fg-muted' : 'text-fg')}>
          {onOpen ? (
            <button type="button" onClick={onOpen} className="cursor-pointer text-left after:absolute after:inset-0 after:content-['']">
              {name}
            </button>
          ) : (
            name
          )}
        </h3>
        {note && <p className="line-clamp-2 text-note text-fg-muted">{note}</p>}
        <p className={cx('mt-auto text-item font-bold', off ? 'text-fg-muted' : 'text-fg')}>{price}</p>
        {state}
      </div>
      <div className="relative h-28 w-31 shrink-0">
        <ProductImage src={image} thumbs={thumbs} sizes="124px" className={cx('size-full rounded-tile', off && 'opacity-50 grayscale')} />
        {control}
      </div>
    </div>
  );
}

// A dish that is not there yet
export function DishRowSkeleton() {
  return (
    <div className="flex gap-4 py-3.5">
      <div className="flex-1 space-y-2 pt-1">
        <div className="h-4 w-1/2 animate-pulse rounded-control bg-soft" />
        <div className="h-3 w-full animate-pulse rounded-control bg-soft" />
        <div className="h-4 w-1/3 animate-pulse rounded-control bg-soft" />
      </div>
      <div className="h-28 w-31 animate-pulse rounded-tile bg-soft" />
    </div>
  );
}
