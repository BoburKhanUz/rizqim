import { useMemo, useRef, useState } from 'react';
import { useTrackOnce } from '../hooks/useAnalytics';
import { track } from '../lib/analytics';
import { Check } from 'lucide-react';
import { hapticFeedback } from '../lib/telegram';
import { nativeMainButton } from '../lib/twa';
import { showAlert } from '../lib/dialogs';
import { useMainButton } from '../hooks/useMainButton';
import { formatMoney } from '../lib/format';
import { formatUnitPrice } from '../lib/catalog';
import { toAmount } from '../lib/money';
import { lineTotal } from '../lib/linePrice';
import { groupsOf, selectionProblem, toCartModifiers, type ModifierSelection } from '../lib/modifiers';
import { comboDelta, comboProblem, defaultComboSelection, isCombo, optionsOf, toCartCombo, toggleOption, type CartComboPart, type ComboSelection } from '../lib/combo';
import { NO_AVAILABILITY, isProductUnavailable, isVariantUnavailable, type AvailabilityView } from '../lib/menuAvailability';
import { addQuantities, formatQuantity, isMeasuredUnit, minQuantityOf, quantityStepOf, subtractQuantities } from '../lib/quantity';
import { storeText } from '../lib/storeText';
import { catalogTexts } from '../i18n/extra/catalog';
import { getAddBlockedMessage, getVariantStock } from '../lib/stock';
import { quantityOfVariant, useCartStore, type CartModifier } from '../store/cartStore';
import { Button, Dialog, ProductImage, cx } from './ui';
import { OFF_BUTTON } from './ui/offButton';
import { ModifierGroupField } from './catalog/ModifierGroupField';
import { ComboSlotField } from './catalog/ComboSlotField';
import { QuantityStepper } from './catalog/QuantityStepper';
import { useSheetSwipe } from './catalog/sheetSwipe';
import { SoldOutBadge } from './catalog/SoldOutBadge';
import type { Product, ProductVariant } from '../types';

// What the customer picked on the sheet.
export interface ProductChoice {
  variant: ProductVariant;
  quantity: number; // a fraction for an item sold by weight
  modifiers: CartModifier[];
  // P6-31: a combo's parts (absent on a plain dish)
  combo?: CartComboPart[];
}

interface ProductSheetProps {
  isOpen: boolean;
  onClose: () => void;
  product: Product | null;
  // What is stopped on the menu now (stop-list, sold out); without it only the stock the catalog carries counts
  availability?: AvailabilityView;
  onAdd: (choice: ProductChoice) => void;
}

// The sheet of a product: the variant, the modifier groups (required ones must be chosen), the weight of an item sold
// by the kilogram, and the running price of the line.
export default function ProductSheet({ isOpen, onClose, product, availability = NO_AVAILABILITY, onAdd }: ProductSheetProps) {
  if (!isOpen || !product) return null;

  // Keyed by product so every product starts with its own default selection
  return <Sheet key={product.uuid} product={product} availability={availability} onClose={onClose} onAdd={onAdd} />;
}

// The bottom padding of the sheet (@rizqim/ui Dialog)
const OVER_SHEET_PADDING = { bottom: 'calc(-20px - var(--rz-inset-bottom))', marginBottom: 'calc(-20px - var(--rz-inset-bottom))' };

interface SheetProps {
  product: Product;
  availability: AvailabilityView;
  onClose: () => void;
  onAdd: (choice: ProductChoice) => void;
}

function Sheet({ product, availability, onClose, onAdd }: SheetProps) {
  const t = catalogTexts.use();
  const content = useRef<HTMLDivElement>(null);
  useSheetSwipe(content, onClose);
  const variants = useMemo(() => product.variants ?? [], [product]);
  const groups = useMemo(() => groupsOf(product), [product]);
  const cartItems = useCartStore((state) => state.items);
  // Analytics (wave P): the dish's card was opened (once per opening; the sheet is keyed by product)
  useTrackOnce(String(product.id), () => track('product_view', { store_id: product.store_id, product_id: product.id }));

  // A variant the customer can pick: not switched off, not sold out, not stopped
  const isSelectable = (variant: ProductVariant) => !isVariantUnavailable(product, variant, availability);
  const productUnavailable = isProductUnavailable(product, availability);

  // Starts on the first variant that can be ordered; with none, nothing is selected and nothing can be added
  const [selectedUuid, setSelectedUuid] = useState<string | null>(() => variants.find(isSelectable)?.uuid ?? null);
  const selectedVariant = variants.find((v) => v.uuid === selectedUuid) ?? null;
  const [selection, setSelection] = useState<ModifierSelection>({});
  // The quantity per variant: switching variant starts from that variant's own least quantity
  const [quantities, setQuantities] = useState<Record<string, number>>({});

  const measured = isMeasuredUnit(selectedVariant?.unit);
  const step = quantityStepOf(selectedVariant);
  const minimum = minQuantityOf(selectedVariant);
  const quantity = selectedVariant ? (quantities[selectedVariant.uuid] ?? minimum) : 1;
  const showQuantity = selectedVariant !== null && (measured || groups.length > 0 || isCombo(product));

  const inCart = quantityOfVariant(cartItems, selectedVariant?.uuid);
  const stock = getVariantStock(selectedVariant);
  const atStockLimit = stock !== null && addQuantities(addQuantities(inCart, quantity), step) > stock;

  // What makes the choice incomplete: a required group without a choice, or one whose every choice is stopped
  const modifierIssue = (() => {
    const issue = selectionProblem(groups, selection);
    if (!issue) return null;
    const blocked = groups.find((group) => {
      const free = group.modifiers.filter((modifier) => !availability.isModifierStopped(modifier.id));
      return group.is_required && free.length === 0;
    });
    return blocked ? t('nameUnavailable', { name: blocked.name }) : issue;
  })();

  const modifiers = toCartModifiers(groups, selection);
  // P6-31: a combo's parts, picked slot by slot (defaults preselected); their deltas join the price like a modifier
  const combo = isCombo(product) ? product.combo! : null;
  const [comboSelection, setComboSelection] = useState<ComboSelection>(() => (combo ? defaultComboSelection(combo, availability) : {}));
  const comboParts = combo ? toCartCombo(combo, comboSelection) : [];
  const comboIssue = combo ? comboProblem(combo, comboSelection, availability) : null;
  const priced = combo ? [...modifiers, { priceDelta: comboDelta(comboParts), quantity: 1 }] : modifiers;
  const total = selectedVariant
    ? lineTotal({ price: toAmount(selectedVariant.price), quantity, unit: selectedVariant.unit, modifiers: priced })
    : 0;

  const handleSelect = (variant: ProductVariant) => {
    if (!isSelectable(variant)) return;
    hapticFeedback('light');
    setSelectedUuid(variant.uuid);
  };

  const setQuantity = (next: number) => {
    if (selectedVariant) setQuantities((current) => ({ ...current, [selectedVariant.uuid]: next }));
  };

  const handleIncrement = () => {
    if (!selectedVariant) return;
    const blocked = getAddBlockedMessage(selectedVariant, addQuantities(inCart, quantity), step);
    if (blocked) {
      hapticFeedback('error');
      void showAlert(blocked);
      return;
    }
    hapticFeedback('light');
    setQuantity(addQuantities(quantity, step));
  };

  const handleDecrement = () => {
    if (quantity <= minimum) return;
    hapticFeedback('light');
    setQuantity(Math.max(minimum, subtractQuantities(quantity, step)));
  };

  const selectionIssue = modifierIssue ?? comboIssue;
  const canConfirm = selectedVariant !== null && isSelectable(selectedVariant) && selectionIssue === null;

  const handleConfirm = () => {
    if (!selectedVariant || !canConfirm) return;
    hapticFeedback('success');
    onAdd({ variant: selectedVariant, quantity, modifiers, ...(combo ? { combo: comboParts } : {}) });
    onClose();
  };

  const confirmText = productUnavailable
    ? t('soldOut')
    : !selectedVariant
      ? t('pickVariantButton')
      : selectionIssue ?? t('confirm', { price: formatMoney(total) });

  // The confirm action is Telegram's MainButton; outside Telegram the button sits in the sheet itself (the page's
  // own dock is behind the scrim)
  const hasNativeButton = nativeMainButton() !== null;
  useMainButton({ text: confirmText, onClick: handleConfirm, enabled: canConfirm, visible: hasNativeButton });

  const basePrice =
    product.price && toAmount(product.price) > 0
      ? toAmount(product.price)
      : variants.length > 0
        ? Math.min(...variants.map((v) => toAmount(v.price)))
        : 0;

  return (
    <Dialog
      open
      variant="sheet"
      onClose={onClose}
      title={product.name}
      description={variants.length > 1 ? t('pickVariant') : combo ? t('comboHint') : undefined}
    >
      <div ref={content} className="flex gap-3 rounded-card bg-surface-2 p-3">
        <ProductImage src={product.image_url} thumbs={product.image_thumb_urls} sizes="64px" className="size-16 rounded-control" />
        <div className="min-w-0 flex-1">
          <p className="line-clamp-2 text-footnote text-fg-muted">{storeText(product.description, 'dishNoDescription')}</p>
          <p className="mt-1 text-footnote font-bold text-fg">
            {variants.length === 1 && variants[0] ? t('priceIs', { price: formatUnitPrice(variants[0]) }) : t('basePriceIs', { price: formatMoney(basePrice) })}
          </p>
        </div>
      </div>

      {variants.length > 1 && (
        <div role="radiogroup" aria-label={t('variants')} className="flex flex-col gap-2">
          {variants.map((v) => {
            const isSelected = selectedVariant?.uuid === v.uuid;
            const isSoldOut = isVariantUnavailable(product, v, availability);

            return (
              <button
                key={v.id}
                type="button"
                role="radio"
                aria-checked={isSelected}
                disabled={isSoldOut}
                onClick={() => handleSelect(v)}
                className={cx(
                  'flex min-h-14 w-full items-center gap-3 rounded-card border-2 px-3 py-2 text-left transition-colors',
                  'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                  isSoldOut
                    ? 'cursor-not-allowed border-line bg-surface-2'
                    : isSelected
                      ? 'cursor-pointer border-brand bg-brand-soft'
                      : 'cursor-pointer border-line bg-surface',
                )}
              >
                <span
                  aria-hidden="true"
                  className={cx(
                    'flex size-6 shrink-0 items-center justify-center rounded-full border-2',
                    isSelected ? 'border-brand bg-brand text-on-brand' : 'border-fg-subtle bg-surface',
                  )}
                >
                  {isSelected && <Check className="size-4 stroke-[3]" />}
                </span>
                <span className="min-w-0 flex-1">
                  <span className={cx('block text-body font-bold', isSoldOut ? 'text-fg-muted' : 'text-fg')}>{v.name}</span>
                </span>
                {isSoldOut && <SoldOutBadge nextBatch={availability.nextBatch(product.id, v.id)} />}
                <span className={cx('shrink-0 pl-2 text-body font-bold', isSoldOut ? 'text-fg-muted' : 'text-fg')}>{formatUnitPrice(v)}</span>
              </button>
            );
          })}
        </div>
      )}

      {selectedVariant &&
        combo?.slots.map((slot) => (
          <ComboSlotField
            key={slot.id}
            slot={slot}
            options={optionsOf(slot, availability)}
            picked={comboSelection[slot.id] ?? []}
            onPick={(uuid) => {
              hapticFeedback('light');
              setComboSelection((current) => toggleOption(current, slot, uuid));
            }}
          />
        ))}

      {selectedVariant &&
        groups.map((group) => (
          <ModifierGroupField key={group.id} group={group} selection={selection} onChange={setSelection} availability={availability} />
        ))}

      {showQuantity && (
        <div className="flex items-center justify-between gap-3 rounded-card bg-surface-2 p-3">
          <div className="min-w-0">
            <p className="text-body font-bold text-fg">{t(measured ? 'weight' : 'quantity')}</p>
            {measured && (
              <p className="text-footnote text-fg-muted">
                {t(minimum > step ? 'byStepFrom' : 'byStep', { step: formatQuantity(step, selectedVariant?.unit), min: formatQuantity(minimum, selectedVariant?.unit) })}
              </p>
            )}
          </div>
          <QuantityStepper
            quantity={quantity}
            valueLabel={formatQuantity(quantity, selectedVariant?.unit)}
            decrementLabel={t('decrease', { name: product.name })}
            incrementLabel={t('increase', { name: product.name })}
            decrementDimmed={quantity <= minimum}
            incrementDimmed={atStockLimit}
            onDecrement={handleDecrement}
            onIncrement={handleIncrement}
          />
        </div>
      )}
      {/* What is still missing, in words at full contrast (the button names one thing at a time) */}
      {selectionIssue && !productUnavailable && (
        <p role="status" className="text-footnote font-bold text-danger-soft-fg">
          {selectionIssue}
        </p>
      )}

      {/* Outside Telegram the confirm button is the sheet's own: pinned to the bottom, so a long combo never hides it.
          A pinned box stops at the sheet's own padding: it goes down by that much, or the choices show in a strip under it */}
      {!hasNativeButton && (
        <div className="sticky bottom-0 -mx-5 flex gap-2 border-t border-line bg-surface px-5 pb-[calc(20px+var(--rz-inset-bottom))] pt-3 [&>*]:flex-1" style={OVER_SHEET_PADDING}>
          <Button size="lg" variant={canConfirm ? 'primary' : 'secondary'} disabled={!canConfirm} onClick={handleConfirm} className={canConfirm ? undefined : OFF_BUTTON}>
            {confirmText}
          </Button>
        </div>
      )}
    </Dialog>
  );
}
