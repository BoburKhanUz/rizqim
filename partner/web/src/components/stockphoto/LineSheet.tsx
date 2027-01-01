'use client';

import { useState } from 'react';
import { Button, cx, Dialog, Field, fieldClass, FormError } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import type { ImportPhoto } from '../photo/kind';
import { LineCut } from '../photo/LineCut';
import type { StockLine } from './api';
import { NO_EDITS, plain, rowOf, withEdit, type LineEdit } from './check';
import { isMore, parse, show } from './decimal';
import { DecimalInput } from './DecimalInput';
import { IngredientField } from './IngredientField';
import type { LineActions } from './LineRow';
import { UnitChoice } from './UnitChoice';
import { eachQuestion } from './words';

interface LineSheetProps {
  line: StockLine;
  edit: LineEdit | undefined;
  branchId: number;
  photo: ImportPhoto | undefined;
  url: string | undefined;
  wide: boolean;
  errors: Record<string, string> | undefined;
  actions: LineActions;
  onClose: () => void;
}

// "120000.00" as a person would write it
const tidy = (value: string | null) => (isMore(value) ? show(parse(value) as bigint) : value);

const PLACED = /^(ingredient_id|new(\.name)?|quantity|amount|pack_each)$/;

// "Qatorni tuzatish": one line as it goes into stock. Closing it another way than with "Saqlash" keeps what was typed too: a number
// that somebody typed is never dropped without a word.
export function LineSheet({ line, edit: before, branchId, photo, url, wide, errors = {}, actions, onClose }: LineSheetProps) {
  const t = useT();
  const [change, setChange] = useState<Partial<LineEdit>>({});
  const row = rowOf(line, withEdit({ ...NO_EDITS, lines: before ? { [line.key]: before } : {} }, line, change));
  const [text, setText] = useState(row.target.name);
  const [checked, setChecked] = useState(false);
  const set = (part: Partial<LineEdit>) => setChange((old) => ({ ...old, ...part }));

  // While its field is empty the number of the paper is no answer: it is typed again, or the sheet is left another way
  const emptied = change.quantity !== undefined && !isMore(change.quantity);
  const isNew = row.target.id === null;
  // Typed, but nothing of the list chosen: it is not known which ingredient is meant
  const unclear = text.trim() === '' || (!isNew && plain(text) !== plain(row.target.name));

  const save = () => {
    setChecked(true);
    if (unclear || emptied || row.open.length > 0) return;
    actions.edit(line, { ...change, answered: true });
    onClose();
  };
  // An emptied field is no answer: what was there stays
  const { quantity, ...rest } = change;
  const kept = isMore(quantity) ? change : rest;
  const leave = () => {
    if (Object.keys(kept).length > 0) actions.edit(line, kept);
    onClose();
  };

  return (
    <Dialog open onClose={leave} variant={wide ? 'center' : 'sheet'} title={t('sph_edit')} closeLabel={t('ph_close')}>
      <form
        noValidate
        // A field that is typed in stands clear of the button and of the keyboard under it
        className="flex flex-col gap-4 [&_input]:scroll-mb-[calc(var(--rz-inset-bottom)+100px)]"
        onSubmit={(event) => {
          event.preventDefault();
          save();
        }}
      >
        <LineCut line={line} photo={photo} url={url} whole />
        {Object.entries(errors)
          .filter(([field]) => !PLACED.test(field))
          .map(([field, message]) => (
            <FormError key={field} message={message} />
          ))}
        <IngredientField
          branchId={branchId}
          target={row.target}
          text={text}
          error={checked && unclear ? t(text.trim() === '' ? 'sph_ingredient_needed' : 'sph_ingredient_choose') : (errors.ingredient_id ?? errors['new.name'] ?? errors.new)}
          onType={(next) => {
            setText(next);
            if (!isNew) return;
            // Emptied, it is as it was before the sheet: its last letter is no name
            if (next.trim() !== '') return set({ target: { id: null, name: next.trim() } });
            const others = { ...change };
            delete others.target;
            setChange(others);
          }}
          onChoose={(target) => {
            setText(target.name);
            set({ target, each: null });
          }}
        />
        <div className="flex flex-wrap items-end gap-2">
          <Field label={t('sph_quantity')} error={checked && (emptied || row.open.includes('quantity')) ? t('sph_quantity_needed') : errors.quantity} className="min-w-32 flex-1">
            {(props) => <DecimalInput {...props} value={emptied ? (change.quantity ?? null) : row.quantity} enterKeyHint="done" onChange={(quantity) => set({ quantity })} className={cx(fieldClass, 'min-h-12 font-bold tabular-nums')} />}
          </Field>
          {row.units.length > 1 ? (
            <UnitChoice units={row.units} value={row.unit.unit} name={row.target.name} onChoose={(unit) => set({ unit, each: null })} />
          ) : (
            <span className="flex min-h-12 items-center text-body font-bold text-fg">{t(`sph_u_${row.unit.unit}`)}</span>
          )}
        </div>
        {row.asksEach && (
          <Field label={eachQuestion(row.asksEach, t)} error={checked && row.open.includes('each') ? t('sph_quantity_needed') : errors.pack_each}>
            {(props) => <DecimalInput {...props} value={row.eachTyped} enterKeyHint="done" onChange={(each) => set({ each, ...(emptied && { quantity: undefined }) })} className={cx(fieldClass, 'min-h-12 font-bold tabular-nums')} />}
          </Field>
        )}
        <Field label={t('sph_amount')} error={errors.amount}>
          {(props) => <DecimalInput {...props} decimals={2} value={change.amount === undefined ? tidy(row.amount) : change.amount} enterKeyHint="done" onChange={(amount) => set({ amount })} className={cx(fieldClass, 'min-h-12 font-bold tabular-nums')} />}
        </Field>
        <div className="sticky -bottom-5 -mx-5 -mb-5 flex flex-col gap-1 bg-surface px-5 pb-3 pt-2">
          <Button type="submit" size="lg" fullWidth className="min-h-13.5">
            {t('ph_save')}
          </Button>
          <Button
            variant="ghost"
            className="text-fg-muted! [html[data-keyboard]_&]:hidden"
            onClick={() => {
              actions.edit(line, { ...kept, skip: true });
              onClose();
            }}
          >
            {t('sph_skip')}
          </Button>
        </div>
      </form>
    </Dialog>
  );
}
