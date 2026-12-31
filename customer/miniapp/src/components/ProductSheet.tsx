import { useId, useMemo, useState } from 'react';
import { useTrackOnce } from '../hooks/useAnalytics';
import { track } from '../lib/analytics';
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
import { ownText } from '../lib/storeText';
import { catalogTexts } from '../i18n/extra/catalog';
import { getAddBlockedMessage, getVariantStock } from '../lib/stock';
import { quantityOfVariant, useCartStore, type CartModifier } from '../store/cartStore';
import { ProductImage, cx } from './ui';
import { ChoiceTile, ShopButton } from './look';
import { DishPage } from './catalog/DishPage';
import { ModifierGroupField } from './catalog/ModifierGroupField';
import { ComboSlotField } from './catalog/ComboSlotField';
import { QuantityStepper } from './catalog/QuantityStepper';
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
  // The restaurant's name, over the dish's
  storeName?: string;
  onAdd: (choice: ProductChoice) => void;
}

// The page of a dish, over the one it was opened from: the variant, the modifier groups (required ones must be chosen), the weight of an item sold
// by the kilogram, and the running price of the line.
export default function ProductSheet({ isOpen, onClose, product, availability = NO_AVAILABILITY, storeName, onAdd }: ProductSheetProps) {
  if (!isOpen || !product) return null;

  // Keyed by product so every product starts with its own default selection
  return <Sheet key={product.uuid} product={product} availability={availability} storeName={storeName} onClose={onClose} onAdd={onAdd} />;
}

interface SheetProps {
  product: Product;
  availability: AvailabilityView;
  storeName?: string;
  onClose: () => void;
  onAdd: (choice: ProductChoice) => void;
}

function Sheet({ product, availability, storeName, onClose, onAdd }: SheetProps) {
  const t = catalogTexts.use();
  const variantGroup = useId();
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

  // The confirm action is Telegram's MainButton; outside Telegram the button sits on the page itself (the dock is behind it)
  const hasNativeButton = nativeMainButton() !== null;
  useMainButton({ text: confirmText, onClick: handleConfirm, enabled: canConfirm, visible: hasNativeButton });

  const single = variants.length === 1 ? variants[0] : null;
  const wordsFirst = groups.length > 0 || combo !== null;
  const stepper = selectedVariant && (
    <QuantityStepper
      size={measured ? 'weight' : hasNativeButton ? 'line' : 'bar'}
      quantity={quantity}
      valueLabel={measured ? formatQuantity(quantity, selectedVariant.unit) : undefined}
      decrementLabel={t('decrease', { name: product.name })}
      incrementLabel={t('increase', { name: product.name })}
      decrementDimmed={quantity <= minimum}
      incrementDimmed={atStockLimit}
      onDecrement={handleDecrement}
      onIncrement={handleIncrement}
    />
  );

  return (
    <DishPage
      onClose={onClose}
      over={wordsFirst ? undefined : storeName}
      title={product.name}
      titleSize={wordsFirst ? 'screen' : 'hero'}
      description={ownText(product.description) ?? undefined}
      photoSize={!product.image_url || wordsFirst ? 'short' : measured ? 'medium' : 'tall'}
      photo={<ProductImage src={product.image_url} thumbs={product.image_thumb_urls} sizes="100vw" className={cx(productUnavailable && 'grayscale')} />}
      // Outside Telegram the confirm button is the page's own
      bar={!hasNativeButton && (
        <>
          {!measured && stepper}
          <ShopButton kind={canConfirm ? 'main' : 'soft'} disabled={!canConfirm} onClick={handleConfirm} className="min-h-14 min-w-0 flex-1 px-2!">
            {confirmText}
          </ShopButton>
        </>
      )}
    >
      {/* A combo's price moves with what is picked: the button alone says it */}
      {single && (!combo || productUnavailable) && (
        <p className="-mt-4 flex flex-wrap items-center gap-x-3 text-item font-bold">
          {!combo && (isMeasuredUnit(single.unit) ? `${formatQuantity(1, single.unit)}: ${formatMoney(single.price)}` : formatUnitPrice(single))}
          {productUnavailable && <SoldOutBadge nextBatch={availability.nextBatch(product.id)} className="items-start" />}
        </p>
      )}

      {variants.length > 1 && (
        <section className="flex flex-col gap-2.5">
          {!wordsFirst && <h3 className="text-headline font-bold">{t('pickVariant')}</h3>}
          <div role="radiogroup" aria-label={t('variants')} className="grid grid-cols-2 gap-3">
            {variants.map((v) => {
              const isSoldOut = isVariantUnavailable(product, v, availability);
              return (
                <ChoiceTile
                  key={v.id}
                  type="radio"
                  name={variantGroup}
                  hideControl={wordsFirst}
                  checked={selectedVariant?.uuid === v.uuid}
                  disabled={isSoldOut}
                  onChange={() => handleSelect(v)}
                  title={v.name}
                  note={
                    <>
                      <span className="block">{formatUnitPrice(v)}</span>
                      {isSoldOut && <SoldOutBadge nextBatch={availability.nextBatch(product.id, v.id)} className="mt-1 items-start" />}
                    </>
                  }
                />
              );
            })}
          </div>
        </section>
      )}

      {combo && <p className="-mt-5 text-body text-fg-muted">{t('comboHint')}</p>}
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

      {measured && stepper && (
        <section className="flex flex-col gap-2.5">
          <h3 className="text-headline font-bold">{t('weight')}</h3>
          {stepper}
          <p className="text-note text-fg-muted">
            {t(minimum > step ? 'byStepFrom' : 'byStep', { step: formatQuantity(step, selectedVariant?.unit), min: formatQuantity(minimum, selectedVariant?.unit) })}
          </p>
        </section>
      )}
      {/* Beside Telegram's own button there is no place for it */}
      {!measured && hasNativeButton && stepper && (
        <div className="flex items-center justify-between gap-3">
          <h3 className="text-headline font-bold">{t('quantity')}</h3>
          {stepper}
        </div>
      )}
      {/* What is still missing is on the button; a screen reader hears it change */}
      <p role="status" className="sr-only">
        {!productUnavailable && selectionIssue}
      </p>
    </DishPage>
  );
}
