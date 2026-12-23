'use client';

import { useState } from 'react';
import { Pencil } from 'lucide-react';
import { Button, Dialog, fieldClass, IconButton } from '@rizqim/ui';
import { unitLabel, UNITS_OF_BASE, useSetStockThresholds, type StockThresholdItem, type StockUnitKey, type ThresholdedBalance } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { decimalInput, ErrorText, trimDecimal } from '../../costing/ingredients/shared';
import { describeError } from '../../menu/serverError';
import { formatStock } from './shared';

// The low-stock thresholds of one branch: one row edited in place, or all of them in a dialog. The server converts units
// and decides what is low; an empty field clears the threshold.

interface Draft {
  text: string;
  unit: StockUnitKey;
}

const stored = (row: ThresholdedBalance): string => (row.min_quantity == null ? '' : trimDecimal(row.min_quantity));
const startDraft = (row: ThresholdedBalance): Draft => ({ text: stored(row), unit: row.base_unit as StockUnitKey });

// What to send for a draft: null is "clear", undefined is "not a number above zero"
function parsed(text: string): string | null | undefined {
  if (text.trim() === '') return null;
  const value = decimalInput(text, { decimals: 6 });
  return value === null || /^0*(\.0*)?$/.test(value) ? undefined : value;
}

function UnitSelect({ row, draft, label, onChange }: { row: ThresholdedBalance; draft: Draft; label: string; onChange: (unit: StockUnitKey) => void }) {
  const { t } = useI18n();
  return (
    <select aria-label={label} className={`${fieldClass} w-24`} value={draft.unit} onChange={(event) => onChange(event.target.value as StockUnitKey)}>
      {UNITS_OF_BASE[row.base_unit!].map((unit) => (
        <option key={unit} value={unit}>
          {t(`rcpt_u_${unit}`)}
        </option>
      ))}
    </select>
  );
}

export function ThresholdCell({ row, branchId, canManage }: { row: ThresholdedBalance; branchId: number; canManage: boolean }) {
  const { t, language } = useI18n();
  const [draft, setDraft] = useState<Draft | null>(null);
  const save = useSetStockThresholds(branchId, () => setDraft(null));
  const editable = canManage && row.base_unit !== null && !row.archived;
  const value = draft ? parsed(draft.text) : undefined;
  const submit = () => {
    if (draft && value !== undefined) save.mutate([{ ingredient_id: row.ingredient_id, min_quantity: value, unit: draft.unit }]);
  };

  return (
    // The row opens the history on a click: clicks in here must not
    <div className="cursor-auto" onClick={(event) => event.stopPropagation()}>
      {draft === null ? (
        <div className="flex items-center gap-1">
          <span className="tabular-nums">
            {row.min_quantity == null ? '—' : `${formatStock(row.min_quantity, language)} ${row.base_unit ? unitLabel(row.base_unit, language) : ''}`}
          </span>
          {editable && (
            <IconButton
              icon={Pencil}
              label={t('sc_editThreshold', { name: row.name })}
              onClick={() => {
                save.reset();
                setDraft(startDraft(row));
              }}
            />
          )}
        </div>
      ) : (
        <form
          className="flex flex-col gap-1"
          onSubmit={(event) => {
            event.preventDefault();
            submit();
          }}
        >
          <div className="flex items-center gap-1">
            <input
              autoFocus
              inputMode="decimal"
              aria-label={t('sc_thresholdOf', { name: row.name })}
              aria-invalid={value === undefined}
              className={`${fieldClass} w-24`}
              value={draft.text}
              onChange={(event) => setDraft({ ...draft, text: event.target.value })}
            />
            <UnitSelect row={row} draft={draft} label={t('sc_unitOf', { name: row.name })} onChange={(unit) => setDraft({ ...draft, unit })} />
          </div>
          <div className="flex gap-1">
            <Button type="submit" loading={save.isPending} disabled={value === undefined}>
              {t('sc_save')}
            </Button>
            <Button variant="secondary" disabled={save.isPending} onClick={() => setDraft(null)}>
              {t('sc_cancel')}
            </Button>
          </div>
          <ErrorText message={save.error ? firstError(describeError(save.error, t)) : value === undefined ? t('sc_badNumber') : null} />
        </form>
      )}
    </div>
  );
}

const firstError = (view: { message: string; fields: Record<string, string> }): string => Object.values(view.fields)[0] ?? view.message;

export function ThresholdsDialog({ branchId, rows, onClose, onSaved }: { branchId: number; rows: ThresholdedBalance[]; onClose: () => void; onSaved: () => void }) {
  const { t } = useI18n();
  // Only the rows the person touched
  const [drafts, setDrafts] = useState<Record<number, Draft>>({});
  const save = useSetStockThresholds(branchId, onSaved);
  const list = rows.filter((row) => row.base_unit !== null && !row.archived);
  const changed = list.flatMap((row) => {
    const draft = drafts[row.ingredient_id];
    if (!draft || (draft.text.trim() === stored(row) && draft.unit === row.base_unit)) return [];
    return [{ row, draft, value: parsed(draft.text) }];
  });
  const bad = changed.some((item) => item.value === undefined);
  const submit = () =>
    save.mutate(changed.map((item): StockThresholdItem => ({ ingredient_id: item.row.ingredient_id, min_quantity: item.value as string | null, unit: item.draft.unit })));

  return (
    <Dialog
      open
      title={t('sc_bulk')}
      description={t('sc_bulkHint')}
      closeLabel={t('sc_close')}
      busy={save.isPending}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" disabled={save.isPending} onClick={onClose}>
            {t('sc_cancel')}
          </Button>
          <Button loading={save.isPending} disabled={changed.length === 0 || bad} onClick={submit}>
            {t('sc_save')}
          </Button>
        </>
      }
    >
      <ul className="flex flex-col gap-2">
        {list.map((row) => {
          const draft = drafts[row.ingredient_id] ?? startDraft(row);
          const set = (patch: Partial<Draft>) => setDrafts((current) => ({ ...current, [row.ingredient_id]: { ...draft, ...patch } }));
          return (
            <li key={row.ingredient_id} className="flex items-center gap-2">
              <span className="min-w-0 flex-1 text-body text-fg">{row.name}</span>
              <input
                inputMode="decimal"
                aria-label={t('sc_thresholdOf', { name: row.name })}
                aria-invalid={parsed(draft.text) === undefined}
                className={`${fieldClass} w-24`}
                value={draft.text}
                onChange={(event) => set({ text: event.target.value })}
              />
              <UnitSelect row={row} draft={draft} label={t('sc_unitOf', { name: row.name })} onChange={(unit) => set({ unit })} />
            </li>
          );
        })}
      </ul>
      <ErrorText message={save.error ? firstError(describeError(save.error, t)) : bad ? t('sc_badNumber') : null} />
    </Dialog>
  );
}
