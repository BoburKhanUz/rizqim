'use client';

import { useState } from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { Button, Card, cx, Field, fieldClass, FormError, IconButton, Notice } from '@rizqim/ui';
import { getApiErrorMessage, unitLabel, useCostingPriceList, type WhatIfOverride } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { money, parsePrice } from './format';

export const MAX_OVERRIDES = 20;

interface Row {
  key: number;
  ingredientId: string;
  price: string;
}

// "Go'sht 95 000 → 110 000 bo'lsa": up to 20 ingredient prices are sent to the server, which answers the table with
// "if" figures. Nothing is saved.
export function WhatIfPanel({
  active,
  busy,
  error,
  onRun,
  onClear,
}: {
  // The table shows the "if" columns
  active: boolean;
  busy: boolean;
  error: unknown;
  onRun: (prices: WhatIfOverride[]) => void;
  // The inputs changed or were cleared: the shown answer no longer matches them
  onClear: () => void;
}) {
  const { t, language } = useI18n();
  const list = useCostingPriceList();
  const ingredients = (list.data ?? []).filter((item) => item.kind === 'raw' && item.base_unit !== null);
  const [rows, setRows] = useState<Row[]>([{ key: 0, ingredientId: '', price: '' }]);

  const change = (next: Row[]) => {
    setRows(next);
    onClear();
  };
  const patch = (key: number, part: Partial<Row>) => change(rows.map((row) => (row.key === key ? { ...row, ...part } : row)));

  const filled = rows.filter((row) => row.ingredientId !== '');
  const prices = filled.flatMap((row) => {
    const price = parsePrice(row.price);
    return price === null ? [] : [{ ingredient_id: Number(row.ingredientId), price }];
  });
  const ready = prices.length > 0 && prices.length === filled.length;

  return (
    <Card className="flex flex-col gap-4">
      <div>
        <h2 className="text-headline font-bold text-fg">{t('cr_wiTitle')}</h2>
        <p className="text-footnote text-fg-muted">{t('cr_wiText')}</p>
      </div>
      {list.isError && <FormError message={getApiErrorMessage(list.error) ?? t('loadErrorText')} />}
      <form
        className="flex flex-col gap-3"
        onSubmit={(event) => {
          event.preventDefault();
          if (ready) onRun(prices);
        }}
      >
        {rows.map((row) => {
          const chosen = ingredients.find((item) => String(item.id) === row.ingredientId);
          return (
            <div key={row.key} className="flex flex-wrap items-start gap-3">
              <Field label={t('cr_wiIngredient')} className="min-w-[min(100%,14rem)]">
                {(props) => (
                  <select {...props} className={fieldClass} value={row.ingredientId} onChange={(event) => patch(row.key, { ingredientId: event.target.value })}>
                    <option value="">{t('cr_wiChoose')}</option>
                    {ingredients.map((item) => (
                      <option key={item.id} value={item.id} disabled={item.id !== chosen?.id && rows.some((other) => other.ingredientId === String(item.id))}>
                        {item.name}
                      </option>
                    ))}
                  </select>
                )}
              </Field>
              <Field
                label={t('cr_wiNewPrice')}
                hint={chosen ? (chosen.price === null ? t('cr_wiNoPrice') : t('cr_wiCurrent', { price: money(chosen.price, language), unit: unitLabel(chosen.base_unit, language) })) : undefined}
                error={row.price !== '' && parsePrice(row.price) === null ? t('cr_wiBadPrice') : undefined}
              >
                {(props) => <input {...props} className={cx(fieldClass, 'w-44')} inputMode="decimal" value={row.price} onChange={(event) => patch(row.key, { price: event.target.value })} />}
              </Field>
              {rows.length > 1 && <IconButton icon={Trash2} label={t('cr_wiRemove')} className="mt-6" onClick={() => change(rows.filter((other) => other.key !== row.key))} />}
            </div>
          );
        })}
        <div className="flex flex-wrap items-center gap-2">
          <Button
            variant="secondary"
            icon={Plus}
            disabled={rows.length >= MAX_OVERRIDES}
            onClick={() => change([...rows, { key: Math.max(...rows.map((row) => row.key)) + 1, ingredientId: '', price: '' }])}
          >
            {t('cr_wiAdd')}
          </Button>
          <Button type="submit" loading={busy} disabled={!ready}>
            {t('cr_wiRun')}
          </Button>
          {active && (
            <Button variant="ghost" onClick={() => change([{ key: 0, ingredientId: '', price: '' }])}>
              {t('cr_wiClear')}
            </Button>
          )}
          {rows.length >= MAX_OVERRIDES && <p className="text-footnote text-fg-muted">{t('cr_wiLimit', { n: MAX_OVERRIDES })}</p>}
        </div>
      </form>
      {error != null && <FormError message={getApiErrorMessage(error) ?? t('unknownError')} />}
      {active && <Notice message={t('cr_wiShown')} />}
    </Card>
  );
}
