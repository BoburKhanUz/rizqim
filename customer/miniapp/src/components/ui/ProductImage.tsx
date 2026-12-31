import { useState, type ReactNode } from 'react';
import { Utensils, UtensilsCrossed } from 'lucide-react';
import { realImageUrl } from '../../lib/image';
import { useLook } from '../../lib/look';
import { cx } from '@rizqim/ui';
import type { ImageThumbs } from '../../types';

interface ProductImageProps {
  src: string | null | undefined;
  // The server's small variants of it (image_thumb_urls), when they are made
  thumbs?: ImageThumbs | null;
  // How wide the picture is shown ("80px"): with it the browser takes the smallest variant that is sharp enough
  sizes?: string;
  // Size and shape, e.g. "size-20 rounded-control"
  className?: string;
  // Instead of the icon when there is no picture
  fallback?: ReactNode;
}

// The widths the server makes (backend/config/menu.php, thumbnails.sizes)
const THUMB_WIDTHS = { sm: 160, md: 480 } as const;

function srcSetOf(thumbs: ImageThumbs | null | undefined): string | undefined {
  const variants = (['sm', 'md'] as const).flatMap((size) => (thumbs?.[size] ? [`${thumbs[size]} ${THUMB_WIDTHS[size]}w`] : []));
  return variants.length > 0 ? variants.join(', ') : undefined;
}

// A dish photo, or a neutral placeholder (an icon on the inset colour) when it has none or it does not load. While it
// loads its place pulses quietly. A small variant that does not load gives way to the photo itself.
export function ProductImage({ src, thumbs, sizes, className, fallback }: ProductImageProps) {
  // Crossed out it reads as "no food" to a customer; the staff's menu keeps its icon
  const Placeholder = useLook() === 'shop' ? Utensils : UtensilsCrossed;
  const url = realImageUrl(src);
  const srcSet = srcSetOf(thumbs);
  // What failed and what arrived is told by the address: a card that gets another dish starts anew
  const [failedSet, setFailedSet] = useState<string | null>(null);
  const [failed, setFailed] = useState<string | null>(null);
  const [loaded, setLoaded] = useState<string | null>(null);
  if (url && failed !== url) {
    const small = srcSet !== undefined && failedSet !== srcSet;
    return (
      <img
        // A new element for the photo itself: the browser would not try again on the one that failed
        key={small ? 'small' : 'full'}
        src={url}
        srcSet={small ? srcSet : undefined}
        sizes={small ? sizes : undefined}
        alt=""
        loading="lazy"
        decoding="async"
        onLoad={() => setLoaded(url)}
        onError={() => (small ? setFailedSet(srcSet) : setFailed(url))}
        className={cx('shrink-0 bg-surface-2 object-cover', loaded !== url && 'motion-safe:animate-pulse', className)}
      />
    );
  }
  if (fallback !== undefined) return fallback;
  return (
    <span aria-hidden="true" data-testid="product-image-placeholder" className={cx('flex shrink-0 items-center justify-center bg-surface-2 text-fg-subtle', className)}>
      <Placeholder className="size-1/3 min-h-5 min-w-5" />
    </span>
  );
}
