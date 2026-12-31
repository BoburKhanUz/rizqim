import { createElement } from 'react';
import { Utensils } from 'lucide-react';
import type { Category } from '../../types';
import { categoryPicture } from '../../pictures';
import { ProductImage, cx } from '../ui';

// A category's picture: the server's, else the app's own cut-out on its ground, else an icon
export function CategoryTile({ category }: { category: Pick<Category, 'name' | 'image_url' | 'image_thumb_urls'> }) {
  const own = categoryPicture(category.name);
  return (
    <ProductImage
      src={category.image_url}
      thumbs={category.image_thumb_urls}
      sizes="62px"
      className="size-[62px] rounded-tile"
      fallback={
        <span aria-hidden="true" data-testid="category-drawing" className={cx('flex size-[62px] shrink-0 items-center justify-center rounded-tile text-on-sun', own?.ground ?? 'bg-plate')}>
          {own?.src ? <img src={own.src} alt="" decoding="async" className="size-[86%] object-contain" /> : createElement(own?.icon ?? Utensils, { className: 'size-7', strokeWidth: 1.75 })}
        </span>
      }
    />
  );
}
