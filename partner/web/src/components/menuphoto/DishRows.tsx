'use client';

import { memo, useState } from 'react';
import { ChevronRight, Pencil, X } from 'lucide-react';
import { cx, fieldClass, formatNumber, IconButton } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import type { ImportItem } from './api';
import { editOf, isPrice, likelyPrices, nameOf, openPricesOf, twoPrices, variantsOf, withEdit, withPrice, withReprice, type Edits, type ItemEdit } from './check';
import { openField } from './AskCard';
import { PriceInput } from './PriceInput';
import { PriceQuestion } from './PriceQuestion';
import type { ItemActions } from './useCheck';
import { portionOf, priceLabel, priceTrouble } from './words';

export const LIST = 'overflow-hidden rounded-card border border-line bg-surface [&>li+li]:border-t [&>li+li]:border-line';
// Three hundred dishes: the ones out of sight are not laid out
const FAR = '[content-visibility:auto] [contain-intrinsic-size:auto_57px]';

const NOTE = 'w-full text-footnote text-warning-soft-fg [overflow-wrap:anywhere]';

interface RowProps {
  item: ImportItem;
  items: readonly ImportItem[];
  // The button was pressed: a price that is not right says why
  insist: boolean;
  edit: ItemEdit | undefined;
  // What else there is to know about it
  note: string | undefined;
  errors: Record<string, string> | undefined;
  actions: ItemActions;
}

function Errors({ errors }: { errors: Record<string, string> | undefined }) {
  return errors ? (
    <p role="alert" className="w-full text-footnote font-bold text-danger-soft-fg">
      {Object.values(errors).join(' ')}
    </p>
  ) : null;
}

// A phone: the whole row opens the dish
export const DishRow = memo(function DishRow({ item, items, edit, note, errors, actions }: RowProps) {
  const { t, language } = useI18n();
  const name = nameOf(item, edit);
  return (
    <li className={FAR} data-dish={item.key}>
      <button
        type="button"
        onClick={() => actions.open(item)}
        data-open={errors || openPricesOf(item, edit, items) > 0 ? '' : undefined}
        className="flex min-h-14 w-full flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2 text-left focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand"
      >
        <span className="min-w-0 flex-1 basis-32 text-body text-fg [overflow-wrap:anywhere]">{name}</span>
        <span className="ml-auto flex items-center gap-2">
          <span className="flex flex-col gap-0.5">
            {variantsOf(item, edit).map((variant, index) => (
              <span key={index} className="flex flex-wrap items-baseline justify-end gap-x-2">
                <span className="text-footnote text-fg-muted">{portionOf(variant, t)}</span>
                <span className="text-body font-bold tabular-nums text-fg">{variant.price === null ? '—' : formatNumber(variant.price, language)}</span>
              </span>
            ))}
          </span>
          <ChevronRight aria-hidden="true" className="size-4.5 shrink-0 text-fg-subtle" />
        </span>
        {note && <span className={NOTE}>{note}</span>}
        <Errors errors={errors} />
      </button>
    </li>
  );
});

// A computer: the name and the prices are fields of the row itself
export const DishFields = memo(function DishFields({ item, items, insist, edit, note, errors, actions }: RowProps) {
  const { t, language } = useI18n();
  // The price that was left with Enter or Tab as it cannot stay
  const [left, setLeft] = useState<number | null>(null);
  const name = nameOf(item, edit);
  const variants = variantsOf(item, edit);
  const several = variants.length > 2;
  const change = (index: number, price: number | null, sure = false) => {
    setLeft(null);
    actions.edit(item, (edits) => withPrice(edits, item, index, price, { items, sure }));
  };
  return (
    <li className={cx('flex flex-wrap items-center gap-x-2 gap-y-2 px-2.5 py-2', FAR)} data-dish={item.key} onFocus={() => actions.look(item)}>
      <input
        value={name}
        aria-label={t('mph_name')}
        aria-invalid={name.trim() === '' || errors?.name !== undefined || undefined}
        maxLength={255}
        onChange={(event) => {
          const value = event.target.value;
          actions.edit(item, (edits) => withEdit(edits, item, { name: value }));
        }}
        className={cx(fieldClass, 'flex-1 basis-24 bg-surface! text-body!', several && 'basis-full')}
      />
      {variants.map((variant, index) => {
        const portion = portionOf(variant, t);
        const slot = `${item.key}:${index}`;
        const open = !isPrice(variant.price) || likelyPrices(item, edit, index, variant.price, items).length > 0;
        return (
          <label key={index} className="flex items-center gap-2 text-footnote text-fg-muted">
            {portion}
            <PriceInput
              value={variant.price}
              aria-label={`${name}: ${priceLabel(variant, t)}`}
              aria-invalid={open || undefined}
              data-slot={slot}
              data-open={open ? '' : undefined}
              onChange={(price) => change(index, price)}
              onKeyDown={(event) => {
                if (event.nativeEvent.isComposing) return;
                if (open && (event.key === 'Enter' || event.key === 'Tab')) setLeft(index);
                if (event.key !== 'Enter') return;
                event.preventDefault();
                if (!open) actions.next(slot, true);
              }}
              className={cx(fieldClass, 'w-25! bg-surface! px-2.5 text-right text-body! font-bold tabular-nums', open && openField)}
            />
          </label>
        );
      })}
      <span className="ml-auto flex">
        <IconButton icon={Pencil} label={t('mph_edit_name', { name })} onClick={() => actions.open(item)} />
        <IconButton icon={X} label={t('mph_skip_name', { name })} onClick={() => actions.skip(item, true)} />
      </span>
      {variants.map((variant, index) => {
        const likely = likelyPrices(item, edit, index, variant.price, items);
        if (left !== index && !(insist && variant.price !== null)) return null;
        if (likely.length > 0 && isPrice(variant.price)) return <PriceQuestion key={index} price={variant.price} likely={likely} onChoose={(price) => change(index, price, true)} />;
        return isPrice(variant.price) ? null : (
          <p key={index} role="alert" className="w-full text-footnote font-bold text-danger-soft-fg">
            {priceTrouble(variant.price, t, language)}
          </p>
        );
      })}
      {note && <p className={cx(NOTE, 'px-1')}>{note}</p>}
      <Errors errors={errors} />
    </li>
  );
});

// A dish the menu has already. With another price on the paper one of the two is chosen; the menu's own stays unless said otherwise.
export function ExistingRow({ item, items, edits, error, actions }: { item: ImportItem; items: readonly ImportItem[]; edits: Edits; error: string | undefined; actions: ItemActions }) {
  const { t, language } = useI18n();
  const prices = twoPrices(item, edits);
  const differ = prices !== null && prices.menu !== prices.paper;
  const reprice = edits.items[item.key]?.of === item.name && edits.items[item.key]?.reprice === true;
  return (
    <li className="flex flex-col gap-2 px-4 py-3" data-dish={item.key} onFocus={() => actions.look(item)}>
      <div className="flex flex-wrap items-baseline justify-between gap-x-3">
        <span className="min-w-0 text-body text-fg [overflow-wrap:anywhere]">{nameOf(item, editOf(item, edits))}</span>
        {prices && <span className="text-footnote text-fg-muted">{t(differ ? 'mph_existing_other' : 'mph_existing_same')}</span>}
      </div>
      {differ && (
        <div role="radiogroup" aria-label={t('mph_price_of', { name: item.name })} className="flex flex-wrap gap-1 rounded-card bg-surface-2 p-1">
          {[false, true].map((paper) => (
            <label
              key={String(paper)}
              className="flex min-h-11 flex-1 cursor-pointer items-center justify-center whitespace-nowrap rounded-control px-3 text-center text-body font-medium text-fg-muted has-checked:bg-surface has-checked:font-bold has-checked:text-fg has-checked:shadow-sm has-focus-visible:outline-2 has-focus-visible:outline-brand"
            >
              <input type="radio" className="sr-only" name={`price-${item.key}`} checked={reprice === paper} onChange={() => actions.edit(item, (old) => withReprice(old, items, item, paper))} />
              {t(paper ? 'mph_price_becomes' : 'mph_price_stays', { price: formatNumber(paper ? prices.paper : prices.menu, language) })}
            </label>
          ))}
        </div>
      )}
      {error && (
        <p role="alert" className="text-footnote font-bold text-warning-soft-fg">
          {error}
        </p>
      )}
    </li>
  );
}

export function SkippedRow({ item, edit, actions }: { item: ImportItem; edit: ItemEdit | undefined; actions: ItemActions }) {
  const { t } = useI18n();
  const name = nameOf(item, edit);
  return (
    <li className="flex min-h-14 items-center justify-between gap-3 py-1 pl-4 pr-2">
      <span className="min-w-0 text-body text-fg-muted [overflow-wrap:anywhere]">{name}</span>
      <button
        type="button"
        aria-label={t('mph_bring_back_name', { name })}
        onClick={() => actions.skip(item, false)}
        className="min-h-11 shrink-0 rounded-control px-2 text-body font-bold text-brand focus-visible:outline-2 focus-visible:outline-brand"
      >
        {t('mph_bring_back')}
      </button>
    </li>
  );
}
