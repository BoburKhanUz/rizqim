import { X } from 'lucide-react';
import { ProductImage, cx } from '../ui';
import { QuantityStepper, RoundButton } from '../look';
import { formatMoney } from '../../lib/format';
import type { CartLineIssue } from '../../lib/menuAvailability';
import { cartLineParts } from '../../lib/cartLineTitle';
import { formatQuantity, isMeasuredUnit, unitLabel } from '../../lib/quantity';
import { cartLineTotal, type CartItem } from '../../store/cartStore';
import { catalogTexts } from '../../i18n/extra/catalog';
import { useLanguageStore } from '../../store/languageStore';

interface CartLineProps {
  item: CartItem;
  title: string;
  // The same line at the menu's current prices: the ones the order is charged at
  priced: CartItem;
  issue: CartLineIssue | undefined;
  // No more of it in stock: the "+" stays pressable (it says why) but looks off
  atStockLimit: boolean;
  onDecrement: () => void;
  onIncrement: () => void;
  onRemove: () => void;
}

// One dish of the cart: its picture, what is in it, what it costs and how many.
export function CartLine({ item, title, priced, issue, atStockLimit, onDecrement, onIncrement, onRemove }: CartLineProps) {
  const { t } = useLanguageStore();
  const tc = catalogTexts.use();
  // A changed price is a note under the line, not a reason to grey it out
  const blocked = issue !== undefined && issue.problem !== 'price_changed';
  // Fewer of it can still be ordered: the stepper stays. Anything else can only be taken out
  const onlyRemovable = blocked && issue.problem !== 'insufficient';
  const { dish, size } = cartLineParts(item, title);
  const measured = isMeasuredUnit(item.unit);
  const minimum = measured ? item.minQuantity ?? item.quantityStep ?? 0.1 : 1;
  return (
    <li className="flex items-center gap-3.5 py-2.5">
      <ProductImage src={item.image} sizes="68px" className={cx('size-[68px] rounded-button', blocked && 'opacity-60 grayscale')} />
      {/* The stepper stands beside the words, or under them where they are left too little room (a weighed dish, big letters) */}
      <div className="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-1.5">
        <div className="min-w-0 flex-[1_1_7em] text-item">
          <p className={cx('text-item leading-[1.3] font-bold break-words', blocked ? 'text-fg-muted' : 'text-fg')}>{dish}</p>
          {size && <p className="text-note break-words text-fg-muted">{size}</p>}
          {item.combo && item.combo.length > 0 && (
            <ul aria-label={t('cartComboParts')} className="text-note text-fg-muted">
              {item.combo.map((part, index) => (
                <li key={`${part.optionUuid}-${index}`}>
                  <span>{part.label}</span>
                  {part.priceDelta > 0 && <span className="whitespace-nowrap">{` +${formatMoney(part.priceDelta)}`}</span>}
                </li>
              ))}
            </ul>
          )}
          {priced.modifiers && priced.modifiers.length > 0 && (
            <ul aria-label={t('cartChosenModifiers')} className="text-note text-fg-muted">
              {priced.modifiers.map((modifier) => (
                <li key={modifier.uuid}>
                  {modifier.name}
                  {modifier.quantity > 1 ? ` × ${modifier.quantity}` : ''}
                  {modifier.priceDelta !== 0 ? ` · +${formatMoney(modifier.priceDelta * modifier.quantity)}` : ''}
                </li>
              ))}
            </ul>
          )}
          {!onlyRemovable && (
            <>
              <p className="mt-0.5 text-body font-bold text-fg">{formatMoney(cartLineTotal(priced))}</p>
              {(measured || item.quantity > 1) && (
                <p className="text-note text-fg-muted">
                  {measured ? `${formatMoney(priced.price)} / ${unitLabel(item.unit)}` : `${formatMoney(priced.price)} × ${item.quantity}`}
                </p>
              )}
            </>
          )}
          {issue && (
            <p role="status" className={cx('mt-0.5 text-body font-bold', blocked ? 'text-danger-soft-fg' : 'text-fg')}>
              {issue.problem === 'sold_out' ? tc('soldOut') : issue.message}
            </p>
          )}
        </div>
        {onlyRemovable ? (
          <RoundButton icon={X} tone="soft" label={t('cartRemoveLine', { name: item.name })} onClick={onRemove} className="ml-auto" />
        ) : (
          <QuantityStepper
            quantity={item.quantity}
            valueLabel={measured ? formatQuantity(item.quantity, item.unit) : undefined}
            removeAtOne
            removeAt={minimum}
            incrementDimmed={atStockLimit || blocked}
            decrementLabel={t(item.quantity <= minimum ? 'cartRemoveLine' : 'cartDecrease', { name: item.name })}
            incrementLabel={t('cartIncrease', { name: item.name })}
            onDecrement={onDecrement}
            onIncrement={onIncrement}
            className="ml-auto"
          />
        )}
      </div>
    </li>
  );
}
