'use client';

import { useState } from 'react';
import { Button, Dialog, Field, fieldClass } from '@rizqim/ui';
import { COSTING_BASE_UNITS, INGREDIENT_KINDS, useSaveCostingIngredient, type CostingBaseUnit, type CostingIngredient, type IngredientKindKey } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { describeError } from '../../menu/serverError';
import { ErrorText } from './shared';

// Add or edit one ingredient (also used by the recipe editor to add one while writing a recipe)
export function IngredientDialog({
  ingredient,
  rawOnly = false,
  onClose,
  onSaved,
}: {
  ingredient: CostingIngredient | null;
  // Only raw ingredients can be made (a prepared recipe takes no prepared ones)
  rawOnly?: boolean;
  onClose: () => void;
  onSaved: (saved: CostingIngredient) => void;
}) {
  const { t } = useI18n();
  const [name, setName] = useState(ingredient?.name ?? '');
  const [unit, setUnit] = useState<CostingBaseUnit>(ingredient?.base_unit ?? 'kg');
  const [kind, setKind] = useState<IngredientKindKey>(ingredient?.kind ?? 'raw');
  const [note, setNote] = useState(ingredient?.supplier_note ?? '');
  const save = useSaveCostingIngredient(onSaved);
  const locked = ingredient?.locked ?? false;
  const error = save.error ? describeError(save.error, t) : null;

  const submit = () =>
    save.mutate({
      id: ingredient?.id ?? null,
      // A locked unit and kind are not sent: the server would refuse a change
      input: { name: name.trim(), supplier_note: note.trim() || null, ...(locked ? {} : { base_unit: unit, kind }) },
    });

  return (
    <Dialog
      open
      onClose={onClose}
      busy={save.isPending}
      closeLabel={t('cost_close')}
      title={ingredient ? t('cost_ingEdit') : t('cost_ingAdd')}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={save.isPending}>
            {t('cost_cancel')}
          </Button>
          <Button loading={save.isPending} disabled={name.trim() === ''} onClick={submit}>
            {t('cost_save')}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <Field label={t('cost_ingName')} error={error?.fields.name}>
          {(control) => <input {...control} className={fieldClass} value={name} maxLength={120} onChange={(event) => setName(event.target.value)} />}
        </Field>
        <Field label={t('cost_ingUnit')} hint={locked ? t('cost_ingLocked') : undefined} error={error?.fields.base_unit}>
          {(control) => (
            <select {...control} className={fieldClass} value={unit} disabled={locked} onChange={(event) => setUnit(event.target.value as CostingBaseUnit)}>
              {COSTING_BASE_UNITS.map((value) => (
                <option key={value} value={value}>
                  {t(`cost_unit_${value}`)}
                </option>
              ))}
            </select>
          )}
        </Field>
        {!rawOnly && (
          <Field label={t('cost_ingKind')} error={error?.fields.kind}>
            {(control) => (
              <select {...control} className={fieldClass} value={kind} disabled={locked} onChange={(event) => setKind(event.target.value as IngredientKindKey)}>
                {INGREDIENT_KINDS.map((value) => (
                  <option key={value} value={value}>
                    {t(`cost_kind_${value}`)}
                  </option>
                ))}
              </select>
            )}
          </Field>
        )}
        <Field label={t('cost_ingSupplier')} hint={t('cost_ingSupplierHint')} error={error?.fields.supplier_note}>
          {(control) => <input {...control} className={fieldClass} value={note} maxLength={255} onChange={(event) => setNote(event.target.value)} />}
        </Field>
        <ErrorText message={error && Object.keys(error.fields).length === 0 ? error.message : null} />
      </div>
    </Dialog>
  );
}
