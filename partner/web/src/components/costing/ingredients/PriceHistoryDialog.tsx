'use client';

import { useState } from 'react';
import { CardSkeletons, Dialog, Button, Field, fieldClass, formatDateTime, InlineError, Notice } from '@rizqim/ui';
import { useIngredientPrices, useSetIngredientPrice, type CostingIngredient } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { describeError } from '../../menu/serverError';
import { DataTable, Td, Th } from '../../reports/ui';
import { decimalInput, ErrorText, exactMoney } from './shared';

// The price journal of one ingredient, newest first, with a new price on top for costs.manage
export function PriceHistoryDialog({ ingredient, canManage, onClose }: { ingredient: CostingIngredient; canManage: boolean; onClose: () => void }) {
  const { t, language } = useI18n();
  const query = useIngredientPrices(ingredient.id);
  const [price, setPrice] = useState('');
  const [note, setNote] = useState('');
  const [invalid, setInvalid] = useState(false);
  const [saved, setSaved] = useState(false);
  const save = useSetIngredientPrice(() => {
    setPrice('');
    setNote('');
    setSaved(true);
  });
  // A prepared ingredient is priced by its recipe, an archived one or one without a unit cannot be priced
  const priceable = canManage && ingredient.kind === 'raw' && !ingredient.archived && ingredient.base_unit !== null;
  const error = save.error ? describeError(save.error, t) : null;

  const submit = () => {
    const value = decimalInput(price, { decimals: 4 });
    setInvalid(value === null);
    setSaved(false);
    if (value !== null) save.mutate({ id: ingredient.id, price: value, note: note.trim() || null });
  };

  return (
    <Dialog open onClose={onClose} busy={save.isPending} closeLabel={t('cost_close')} title={t('cost_ingHistoryNamed', { name: ingredient.name })}>
      <div className="flex flex-col gap-3">
        {priceable && ingredient.base_unit && (
          <div className="flex flex-col gap-2">
            <Field label={t('cost_priceNew', { unit: t(`cost_unit_${ingredient.base_unit}`) })} error={invalid ? t('cost_priceInvalid') : error?.fields.price}>
              {(control) => <input {...control} inputMode="decimal" className={fieldClass} value={price} onChange={(event) => setPrice(event.target.value)} />}
            </Field>
            <Field label={t('cost_priceNote')}>{(control) => <input {...control} className={fieldClass} value={note} maxLength={255} onChange={(event) => setNote(event.target.value)} />}</Field>
            <div>
              <Button loading={save.isPending} disabled={price.trim() === ''} onClick={submit}>
                {t('cost_priceSet')}
              </Button>
            </div>
            <Notice message={saved ? t('cost_priceSaved') : null} />
            <ErrorText message={error && !error.fields.price ? error.message : null} />
          </div>
        )}
        {query.isPending ? (
          <CardSkeletons count={1} lines={3} label={t('loading')} />
        ) : query.isError ? (
          <InlineError title={t('loadErrorTitle')} message={describeError(query.error, t).message} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />
        ) : query.data.length === 0 ? (
          <p className="text-footnote text-fg-muted">{t('cost_priceHistoryEmpty')}</p>
        ) : (
          <DataTable caption={t('cost_ingHistoryNamed', { name: ingredient.name })}>
            <thead>
              <tr>
                <Th>{t('cost_priceWhen')}</Th>
                <Th numeric>{t('cost_ingPrice')}</Th>
                <Th>{t('cost_priceWho')}</Th>
                <Th>{t('cost_priceNote')}</Th>
              </tr>
            </thead>
            <tbody>
              {query.data.map((row) => (
                <tr key={row.id}>
                  <Td>{formatDateTime(row.effective_from, language)}</Td>
                  <Td numeric>{exactMoney(row.price, language)}</Td>
                  <Td muted>{row.author ?? '—'}</Td>
                  <Td muted>{row.note ?? ''}</Td>
                </tr>
              ))}
            </tbody>
          </DataTable>
        )}
      </div>
    </Dialog>
  );
}
