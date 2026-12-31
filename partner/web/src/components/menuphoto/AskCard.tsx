'use client';

import { memo, useId, useState } from 'react';
import { buttonClasses, cx, fieldClass, formatNumber } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import type { ImportItem, ImportPhoto, ItemVariant } from './api';
import { isPrice, likelyPrices, nameOf, withPrice, withTypedPrice, type ItemEdit } from './check';
import { LineCut } from './LineCut';
import { PriceInput } from './PriceInput';
import { PriceQuestion } from './PriceQuestion';
import type { ItemActions } from './useCheck';
import { portionOf, priceLabel, priceTrouble, whyAsked } from './words';

// The colours of a field that waits for a price
export const openField = 'border-2! border-warning! bg-warning-soft/40! placeholder:text-fg-muted! focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-warning';

interface AskCardProps {
  item: ImportItem;
  edit: ItemEdit | undefined;
  items: readonly ImportItem[];
  photo: ImportPhoto | undefined;
  url: string | undefined;
  wide: boolean;
  // What else there is to know about it
  note: string | undefined;
  error: string | undefined;
  // The button was pressed: what is typed and not right says why
  insist: boolean;
  actions: ItemActions;
}

// A dish with a price the paper does not tell clearly: its own line of the photo, and the price to say
export const AskCard = memo(function AskCard({ item, edit, items, photo, url, wide, note, error, insist, actions }: AskCardProps) {
  const { t } = useI18n();
  const name = nameOf(item, edit);
  const cut = !wide && item.box && <LineCut item={item} photo={photo} url={url} />;
  const see = (
    <button
      type="button"
      onClick={() => actions.see(item)}
      aria-label={t('mph_see_photo_name', { name })}
      className="-my-2 inline-flex min-h-11 items-center rounded-control px-1.5 text-body font-bold text-brand focus-visible:outline-2 focus-visible:outline-brand"
    >
      {t('mph_see_photo')}
    </button>
  );
  return (
    <li
      data-dish={item.key}
      onFocus={() => actions.look(item)}
      className={cx('flex flex-col', wide ? 'gap-2.5 border-t border-line px-4 py-4 first:border-t-0' : 'gap-3 rounded-card border border-line bg-surface p-3')}
    >
      {cut && (
        <button type="button" onClick={() => actions.see(item)} aria-label={t('mph_see_photo_name', { name })} className="block w-full rounded-control focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
          {cut}
        </button>
      )}
      <div className={cx('flex flex-col gap-3', !wide && 'px-1')}>
        <div className="flex flex-wrap items-center justify-between gap-x-3">
          <p className="min-w-0 text-headline font-bold text-fg [overflow-wrap:anywhere]">{name}</p>
          {!cut && see}
        </div>
        {note && <p className="-mt-3 text-footnote text-fg-muted [overflow-wrap:anywhere]">{note}</p>}
        {item.variants.map(
          (variant, index) =>
            !isPrice(variant.price) && <Slot key={index} item={item} items={items} insist={insist} edit={edit} variant={variant} index={index} name={name} why={whyAsked(item, variant, items, t, actions.language)} wide={wide} actions={actions} />,
        )}
        {error && (
          <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
            {error}
          </p>
        )}
        <button
          type="button"
          onClick={() => actions.skip(item, true)}
          aria-label={`${name}: ${t('mph_skip')}`}
          className="-mb-1 -mt-2 inline-flex min-h-11 items-center self-start rounded-control text-left text-body font-bold text-fg-muted focus-visible:outline-2 focus-visible:outline-brand"
        >
          {t('mph_skip')}
        </button>
      </div>
    </li>
  );
});

// One price that is asked: what was seen as buttons and "another one", or a field
function Slot({ item, items, insist, edit, variant, index, name, why, wide, actions }: { item: ImportItem; items: readonly ImportItem[]; insist: boolean; edit: ItemEdit | undefined; variant: ItemVariant; index: number; name: string; why: string; wide: boolean; actions: ItemActions }) {
  const { t, language } = useI18n();
  const id = useId();
  const options = variant.options.filter(isPrice);
  const said = edit?.variants?.[index]?.price ?? null;
  const typed = edit?.typed?.[index] ?? null;
  const [other, setOther] = useState(typed !== null);
  // Enter or "Tayyor" was pressed with something that cannot be taken as it is
  const [tried, setTried] = useState(false);
  const likely = likelyPrices(item, edit, index, typed, items);
  const told = tried || (insist && typed !== null);
  const short = told && !isPrice(typed);
  const field = wide || options.length === 0 || other;
  const say = (price: number, byKeyboard: boolean, sure = true) => {
    setTried(false);
    actions.edit(item, (edits) => withPrice(edits, item, index, price, { items, sure }));
    actions.next(`${item.key}:${index}`, byKeyboard);
  };
  const portion = portionOf(variant, t);
  return (
    <form
      noValidate
      data-slot={`${item.key}:${index}`}
      data-open={isPrice(said) ? undefined : ''}
      tabIndex={-1}
      role="group"
      aria-labelledby={`${id}-name ${id}-why`}
      className="flex flex-col gap-2 rounded-control outline-none focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand"
      onSubmit={(event) => {
        event.preventDefault();
        if (isPrice(typed) && likely.length === 0) say(typed, true, false);
        else setTried(true);
      }}
    >
      <span id={`${id}-name`} className="sr-only">
        {portion ? `${name}, ${portion}` : name}
      </span>
      <p id={`${id}-why`} className="-mt-3 text-body text-warning-soft-fg">
        {why}
      </p>
      {options.length > 0 && portion && <p className="text-body text-fg-muted">{priceLabel(variant, t)}</p>}
      <div className={cx('flex flex-wrap gap-2', wide && 'items-start')}>
        {options.map((price) => (
          <button
            key={price}
            type="button"
            aria-pressed={price === said}
            onClick={() => say(price, false)}
            className={cx(
              'min-h-12.5 rounded-card border border-fg px-4 text-headline font-bold tabular-nums text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
              wide ? 'min-h-11!' : 'flex-1',
              price === said && 'bg-fg text-surface',
            )}
          >
            {formatNumber(price, language)}
          </button>
        ))}
        {options.length > 0 && !field && (
          <button
            type="button"
            onClick={() => {
              setOther(true);
              actions.focusField(`${item.key}:${index}`);
            }}
            className="min-h-12.5 rounded-card border border-line px-4 text-body font-bold text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
          >
            {t('mph_price_other')}
          </button>
        )}
        {field && (
          <div className={cx('min-w-0', wide ? 'min-w-40 flex-1' : 'w-full')}>
            <label htmlFor={id} className={cx('mb-1.5 block text-body text-fg-muted', (wide || (options.length > 0 && portion)) && 'sr-only')}>
              {priceLabel(variant, t)}
            </label>
            <div className="flex flex-wrap gap-2">
              <PriceInput
                id={id}
                value={typed ?? (options.includes(said ?? 0) ? null : said)}
                placeholder={t('mph_price_write')}
                enterKeyHint="next"
                aria-invalid={short || undefined}
                aria-describedby={short ? `${id}-short` : undefined}
                onChange={(price) => {
                  setTried(false);
                  actions.edit(item, (edits) => withTypedPrice(edits, item, index, price));
                }}
                className={cx(fieldClass, 'w-auto! min-w-0 flex-1 basis-32 font-bold tabular-nums placeholder:font-medium', !isPrice(said) && openField, !wide && 'min-h-12')}
              />
              {isPrice(typed) && (
                <button type="submit" className={buttonClasses({ className: 'shrink-0' })}>
                  {t('mph_price_ready')}
                </button>
              )}
            </div>
            {short && (
              <p id={`${id}-short`} role="alert" className="mt-1.5 text-footnote font-bold text-danger-soft-fg">
                {priceTrouble(typed, t, language)}
              </p>
            )}
            {told && isPrice(typed) && likely.length > 0 && <PriceQuestion price={typed} likely={likely} onChoose={(price) => say(price, false)} />}
          </div>
        )}
      </div>
    </form>
  );
}
