'use client';

import { useState } from 'react';
import { Button, cx, Dialog, Field, fieldClass, FormError } from '@rizqim/ui';
import type { Category } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import type { ImportPhoto } from '../photo/kind';
import { LineCut } from '../photo/LineCut';
import type { ImportItem } from './api';
import { categoryOf, editOf, isPrice, likelyPrices, nameOf, variantsOf, withEdit, type Edits } from './check';
import { PriceInput } from './PriceInput';
import { PriceQuestion } from './PriceQuestion';
import type { ItemActions } from './useCheck';
import { portionOf, priceTrouble } from './words';

interface DishSheetProps {
  item: ImportItem;
  items: readonly ImportItem[];
  edits: Edits;
  categories: Category[];
  known: ReadonlySet<number>;
  photo: ImportPhoto | undefined;
  url: string | undefined;
  wide: boolean;
  errors: Record<string, string> | undefined;
  actions: ItemActions;
  onClose: () => void;
}

// "Taomni tuzatish": one dish as it will be on the menu. Nothing changes before "Saqlash".
export function DishSheet({ item, items, edits, categories, known, photo, url, wide, errors = {}, actions, onClose }: DishSheetProps) {
  const { t, language } = useI18n();
  const edit = editOf(item, edits);
  const before = categoryOf(item, edits, known);
  const [name, setName] = useState(nameOf(item, edit));
  const [category, setCategory] = useState(before === null ? '' : String(before));
  const [variants, setVariants] = useState(() => variantsOf(item, edit));
  const [sure, setSure] = useState(edit?.sure ?? {});
  const [checked, setChecked] = useState(false);
  const likelyOf = (index: number) => likelyPrices(item, { of: item.name, sure }, index, variants[index]?.price ?? null, items);
  const nameError = name.trim() === '' ? (checked ? t('mph_name_needed') : undefined) : errors.name;
  const change = (index: number, part: Partial<(typeof variants)[number]>) => setVariants((old) => old.map((variant, i) => (i === index ? { ...variant, ...part } : variant)));
  const placed = /^(name|variants\.\d+\.(name|price))$/;

  const save = () => {
    setChecked(true);
    if (name.trim() === '' || variants.some((variant, index) => !isPrice(variant.price) || likelyOf(index).length > 0)) return;
    const chosen = category === '' ? null : Number(category);
    actions.edit(item, (old) => withEdit(old, item, { name: name.trim(), variants, sure, answered: true, ...(chosen !== null && chosen !== before && { categoryId: chosen }) }));
    onClose();
  };

  return (
    <Dialog open onClose={onClose} variant={wide ? 'center' : 'sheet'} title={t('mph_edit')} closeLabel={t('ph_close')}>
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          save();
        }}
      >
        {!wide && <LineCut line={item} photo={photo} url={url} whole />}
        {Object.entries(errors)
          .filter(([field]) => !placed.test(field))
          .map(([field, message]) => (
            <FormError key={field} message={message} />
          ))}
        <Field label={t('mph_name')} error={nameError}>
          {(props) => <input {...props} value={name} maxLength={255} autoComplete="off" onChange={(event) => setName(event.target.value)} className={cx(fieldClass, 'min-h-12 font-bold')} />}
        </Field>
        <Field label={t('mph_category')}>
          {(props) => (
            <select {...props} value={category} onChange={(event) => setCategory(event.target.value)} className={cx(fieldClass, 'min-h-12')}>
              {before === null && <option value="">{t('mph_group_choose')}</option>}
              {categories.map((one) => (
                <option key={one.id} value={one.id}>
                  {one.name}
                </option>
              ))}
            </select>
          )}
        </Field>
        <div className="grid grid-cols-2 gap-2">
          <span aria-hidden="true" className="text-footnote font-bold text-fg-muted">
            {t('mph_portion')}
          </span>
          <span aria-hidden="true" className="text-footnote font-bold text-fg-muted">
            {t('mph_price')}
          </span>
          {variants.map((variant, index) => {
            const open = !isPrice(variant.price);
            const message = errors[`variants.${index}.price`] ?? errors[`variants.${index}.name`] ?? (checked && open ? priceTrouble(variant.price, t, language) : undefined);
            const likely = checked ? likelyOf(index) : [];
            const nth = variants.length > 1 ? ` ${index + 1}` : '';
            return (
              <div key={index} className="contents">
                <input
                  value={variant.name ?? ''}
                  aria-label={`${t('mph_portion')}${nth}`}
                  placeholder={variant.unit === 'kg' ? t('mph_kg') : t('mph_portion_one')}
                  maxLength={255}
                  autoComplete="off"
                  onChange={(event) => change(index, { name: event.target.value || null })}
                  className={cx(fieldClass, 'min-h-12')}
                />
                <PriceInput
                  value={variant.price}
                  aria-label={`${t('mph_price')}: ${portionOf(variant, t) || name}`}
                  aria-invalid={message ? true : undefined}
                  placeholder={t('mph_price_write')}
                  enterKeyHint="done"
                  onChange={(price) => {
                    setChecked(false);
                    change(index, { price });
                  }}
                  className={cx(fieldClass, 'min-h-12 font-bold tabular-nums', checked && open && openFieldInSheet)}
                />
                {message && (
                  <p role="alert" className="col-span-2 text-footnote font-bold text-danger-soft-fg">
                    {message}
                  </p>
                )}
                {likely.length > 0 && variant.price !== null && (
                  <div className="col-span-2">
                    <PriceQuestion
                      price={variant.price}
                      likely={likely}
                      onChoose={(price) => {
                        setSure((old) => ({ ...old, [index]: price }));
                        change(index, { price });
                      }}
                    />
                  </div>
                )}
              </div>
            );
          })}
        </div>
        <div className="sticky -bottom-5 -mx-5 -mb-5 flex flex-col gap-1 bg-surface px-5 pb-3 pt-2">
          <Button type="submit" size="lg" fullWidth className="min-h-13.5">
            {t('ph_save')}
          </Button>
          <Button
            variant="ghost"
            className="text-fg-muted!"
            onClick={() => {
              actions.skip(item, true);
              onClose();
            }}
          >
            {t('mph_skip')}
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

const openFieldInSheet = 'border-danger!';
