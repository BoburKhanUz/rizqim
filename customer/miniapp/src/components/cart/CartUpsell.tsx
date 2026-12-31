import { Plus } from 'lucide-react';
import { ProductImage } from '../ui';
import { BAND, RoundButton } from '../look';
import { getProductBasePrice } from '../../lib/catalog';
import { formatMoney } from '../../lib/format';
import { isMeasuredUnit, unitLabel } from '../../lib/quantity';
import { useLanguageStore } from '../../store/languageStore';
import type { Product } from '../../types';

// A few more dishes of the same restaurant.
export function CartUpsell({ products, onAdd }: { products: Product[]; onAdd: (product: Product) => void }) {
  const { t } = useLanguageStore();
  if (products.length === 0) return null;
  return (
    <section aria-label={t('cartUpsellTitle')} className={`${BAND} pt-4 pb-2`}>
      <h2 className="text-headline font-bold text-fg">{t('cartUpsellTitle')}</h2>
      <ul className="scrollbar-hide -mx-5 mt-3 flex gap-3 overflow-x-auto px-5">
        {products.map((product) => (
          <li key={product.id} className="flex w-[7.375rem] shrink-0 flex-col">
            <ProductImage src={product.image_url} thumbs={product.image_thumb_urls} sizes="118px" className="h-[78px] w-full rounded-field" />
            <h3 className="mt-2 line-clamp-2 text-note leading-[1.3] font-bold break-words text-fg">{product.name}</h3>
            <div className="mt-auto flex items-center justify-between">
              <p className="min-w-0 text-note text-fg-muted">
                {formatMoney(getProductBasePrice(product))}
                {product.variants?.some((variant) => isMeasuredUnit(variant.unit)) ? ` / ${unitLabel('kg')}` : ''}
              </p>
              <RoundButton icon={Plus} label={`${t('cartAdd')}: ${product.name}`} onClick={() => onAdd(product)} className="-mr-2.5" />
            </div>
          </li>
        ))}
      </ul>
    </section>
  );
}
