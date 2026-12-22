'use client';

import { useEffect, useState } from 'react';
import { Button, CardSkeletons, Dialog, Field, fieldClass } from '@rizqim/ui';
import { useCopyRecipe, useImportOshRecipe, useOshPreview, type RecipeRef } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { describeError, type ErrorView } from '../../menu/serverError';
import { decimalInput, ErrorText, trimDecimal } from '../ingredients/shared';
import { useRecipeChoices } from './choices';

// A target the server does not know (deleted meanwhile, another store's) is refused as 422 `to.N.id`: nothing is copied
const copyError = ({ message, fields }: ErrorView) => Object.entries(fields).find(([key]) => /^to\.\d+\.id$/.test(key))?.[1] ?? message;

// "O'xshashidan nusxa": the recipe of another dish (modifier, prepared ingredient) becomes this one's new version
export function CopyDialog({ target, hasRecipe, onClose, onDone }: { target: RecipeRef; hasRecipe: boolean; onClose: () => void; onDone: () => void }) {
  const { t } = useI18n();
  const choices = useRecipeChoices();
  const [from, setFrom] = useState('');
  const [skipped, setSkipped] = useState<string | null>(null);
  const copy = useCopyRecipe((result) => {
    // The server says why nothing was copied (the source's lines do not fit this target)
    if (result.copied.length > 0) onDone();
    else setSkipped(result.skipped[0]?.message ?? null);
  });
  const list = target.target === 'modifier' ? choices.modifiers : target.target === 'ingredient' ? choices.prepared : choices.dishes;
  const options = list.filter((item) => !(item.target === target.target && item.id === target.id));
  const source = options.find((item) => `${item.target}:${item.id}` === from);

  return (
    <Dialog
      open
      onClose={onClose}
      busy={copy.isPending}
      closeLabel={t('cost_close')}
      title={t('cost_copyTitle')}
      description={hasRecipe ? t('cost_copyReplace') : undefined}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={copy.isPending}>
            {t('cost_cancel')}
          </Button>
          <Button
            loading={copy.isPending}
            disabled={!source}
            onClick={() => {
              setSkipped(null);
              if (source) copy.mutate({ from: { target: source.target, id: source.id }, to: [target], replace: hasRecipe });
            }}
          >
            {t('cost_copyDo')}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <Field label={t('cost_copyFrom')}>
          {(control) => (
            <select {...control} className={fieldClass} value={from} onChange={(event) => setFrom(event.target.value)}>
              <option value="">{t('cost_recipeChoose')}</option>
              {options.map((item) => (
                <option key={`${item.target}:${item.id}`} value={`${item.target}:${item.id}`}>
                  {item.label}
                </option>
              ))}
            </select>
          )}
        </Field>
        <ErrorText message={copy.error ? copyError(describeError(copy.error, t)) : skipped} />
      </div>
    </Dialog>
  );
}

// "Osh me'yorlaridan nusxa": the server proposes the recipe from the banquet osh calculator, the owner confirms it
export function OshDialog({ productId, onClose, onDone }: { productId: number; onClose: () => void; onDone: () => void }) {
  const { t } = useI18n();
  const preview = useOshPreview();
  const { mutate } = preview;
  const [typed, setTyped] = useState<string | null>(null);
  const save = useImportOshRecipe(onDone);
  useEffect(() => mutate(productId), [mutate, productId]);

  const data = preview.data;
  const yieldQuantity = typed ?? (data?.yield_quantity ? trimDecimal(data.yield_quantity) : '');
  const blocked = !data || data.lines.length === 0 || data.lines.some((line) => line.unit_conflict) || yieldQuantity.trim() === '';
  const error = save.error ? describeError(save.error, t) : null;

  return (
    <Dialog
      open
      onClose={onClose}
      busy={save.isPending}
      closeLabel={t('cost_close')}
      title={t('cost_oshTitle')}
      description={data && data.current_version > 0 ? t('cost_oshReplace') : undefined}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={save.isPending}>
            {t('cost_cancel')}
          </Button>
          <Button
            loading={save.isPending}
            disabled={blocked}
            onClick={() => data && save.mutate({ product_id: productId, yield_quantity: decimalInput(yieldQuantity) ?? yieldQuantity.trim(), expected_version: data.current_version })}
          >
            {t('cost_oshSave')}
          </Button>
        </>
      }
    >
      {preview.error ? (
        <ErrorText message={describeError(preview.error, t).message} />
      ) : !data ? (
        <CardSkeletons count={1} lines={3} label={t('loading')} />
      ) : (
        <div className="flex flex-col gap-3">
          {!data.in_calculator && <p className="text-footnote font-bold text-warning-soft-fg">{t('cost_oshNotListed')}</p>}
          {data.lines.length === 0 && <p className="text-footnote text-fg-muted">{t('cost_oshEmpty')}</p>}
          <ul className="flex flex-col gap-1">
            {data.lines.map((line) => (
              <li key={line.name}>
                {line.name}: {trimDecimal(line.quantity)} {t(`cost_unit_${line.unit}`)}
                {!line.exists && <span className="text-footnote text-fg-muted"> ({t('cost_oshNew')})</span>}
                {line.unit_conflict && <span className="text-footnote font-bold text-danger-soft-fg"> ({t('cost_oshConflict')})</span>}
              </li>
            ))}
          </ul>
          <Field label={t('cost_oshYield', { unit: t(`cost_unit_${data.yield_unit}`) })} hint={data.yield_missing ? t('cost_oshYieldMissing') : undefined} error={error?.fields.yield_quantity}>
            {(control) => <input {...control} inputMode="decimal" className={fieldClass} value={yieldQuantity} onChange={(event) => setTyped(event.target.value)} />}
          </Field>
          <ErrorText message={error && !error.fields.yield_quantity ? (error.fields.lines ?? error.message) : null} />
        </div>
      )}
    </Dialog>
  );
}
