'use client';

import { useRef, useState } from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { Button, Card, ConfirmDialog, Field, fieldClass, InlineError } from '@rizqim/ui';
import {
  getLargeWriteoffLines,
  isStaffApiError,
  isUnknownOutcome,
  STOCK_WRITEOFF_REASONS,
  UNITS_OF_BASE,
  useCreateStockWriteoff,
  useStockIngredients,
  type StockUnitKey,
  type StockWriteoffInput,
  type StockWriteoffReason,
} from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { decimalInput, ErrorText } from '../../costing/ingredients/shared';
import { describeError, unplacedMessages } from '../../menu/serverError';
import { newReceiptKey } from '../receipts/amounts';

const MAX_LINES = 50;

interface Line {
  id: number;
  ingredientId: number | null;
  quantity: string;
  unit: StockUnitKey | null;
}

const emptyLine = (id: number): Line => ({ id, ingredientId: null, quantity: '', unit: null });

interface Props {
  branchId: number;
  onClose: () => void;
  // replayed: the server already had this write-off under the key and wrote nothing
  onSaved: (replayed: boolean) => void;
}

// One write-off under one idempotency key, as the stock-in form does it: a definite refusal (4xx) wrote nothing, so the
// next save takes a new key; after an unknown outcome the key stays, edited or not, so nothing is written off twice.
export function WriteoffForm({ branchId, onClose, onSaved }: Props) {
  const { t } = useI18n();
  const key = useRef<string | null>(null);
  const unanswered = useRef(false);
  const [unknown, setUnknown] = useState(false);
  const nextId = useRef(1);
  const [lines, setLines] = useState<Line[]>(() => [emptyLine(0)]);
  const [reason, setReason] = useState<StockWriteoffReason | ''>('');
  const [note, setNote] = useState('');
  // The server's question about a quantity above the balance
  const [large, setLarge] = useState<{ message: string; input: StockWriteoffInput; names: string[] } | null>(null);
  const ingredients = useStockIngredients(branchId);
  const save = useCreateStockWriteoff((saved) => onSaved(saved.replayed === true));

  const list = ingredients.data ?? [];
  const change = (id: number, patch: Partial<Line>) => setLines((current) => current.map((line) => (line.id === id ? { ...line, ...patch } : line)));

  const rows = lines.map((line) => {
    const item = list.find((candidate) => candidate.id === line.ingredientId) ?? null;
    const units = item ? UNITS_OF_BASE[item.base_unit] : [];
    const unit = line.unit && units.includes(line.unit) ? line.unit : (item?.base_unit ?? null);
    const quantity = decimalInput(line.quantity);
    const badQuantity = line.quantity.trim() !== '' && (quantity === null || /^0*(\.0*)?$/.test(quantity));
    const ready = item !== null && unit !== null && quantity !== null && !badQuantity;
    return { line, item, units, unit, quantity, badQuantity, ready };
  });
  // An untouched extra line is left out
  const filled = rows.filter((row) => row.line.ingredientId !== null || row.line.quantity !== '');
  const noteMissing = reason === 'other' && note.trim() === '';
  const ready = reason !== '' && !noteMissing && filled.length > 0 && filled.every((row) => row.ready);

  const send = (input: StockWriteoffInput) =>
    save.mutate(input, {
      onError: (error) => {
        if (isUnknownOutcome(error)) {
          key.current = input.idempotency_key;
          unanswered.current = true;
          setUnknown(true);
        } else if (!unanswered.current || (isStaffApiError(error) && error.reason === 'idempotency_key_reused')) {
          key.current = null;
        }
        const named = getLargeWriteoffLines(error);
        if (named === null) return;
        const names = named.flatMap((line) => {
          const name = line.name || filled[line.index]?.item?.name;
          return name ? [name] : [];
        });
        setLarge({ message: describeError(error, t).message, input, names });
      },
    });

  const submit = () => {
    if (reason === '') return;
    key.current ??= newReceiptKey();
    send({
      branch_id: branchId,
      idempotency_key: key.current,
      reason,
      note: note.trim() || null,
      lines: filled.map((row) => ({ ingredient_id: row.item!.id, quantity: row.quantity!, unit: row.unit! })),
    });
  };

  const isLarge = getLargeWriteoffLines(save.error) !== null;
  const error = save.error && !isLarge ? describeError(save.error, t) : null;
  const general = error ? (Object.keys(error.fields).length === 0 ? error.message : unplacedMessages(error.fields, /^lines\.\d+\.|^note$|^reason$/).join(' ') || null) : null;
  // The server names a line by its place in what was sent
  const fieldOf = (id: number, field: string) => {
    const index = filled.findIndex((row) => row.line.id === id);
    return index < 0 ? undefined : error?.fields[`lines.${index}.${field}`];
  };

  return (
    <Card className="flex flex-col gap-4 border-brand" aria-label={t('sc_writeoffNew')}>
      <h2 className="text-headline font-bold text-fg">{t('sc_writeoffNew')}</h2>
      {ingredients.isError && (
        <InlineError title={t('loadErrorTitle')} message={describeError(ingredients.error, t).message} retryLabel={t('retry')} retrying={ingredients.isFetching} onRetry={() => void ingredients.refetch()} />
      )}
      <Field label={t('sc_reason')} error={error?.fields.reason} className="max-w-sm">
        {(control) => (
          <select {...control} className={fieldClass} value={reason} onChange={(event) => setReason(event.target.value as StockWriteoffReason | '')}>
            <option value="">{t('sc_chooseReason')}</option>
            {STOCK_WRITEOFF_REASONS.map((value) => (
              <option key={value} value={value}>
                {t(`sc_reason_${value}`)}
              </option>
            ))}
          </select>
        )}
      </Field>
      <Field label={t(reason === 'other' ? 'sc_noteRequired' : 'sc_note')} error={error?.fields.note}>
        {(control) => <input {...control} className={fieldClass} value={note} maxLength={255} onChange={(event) => setNote(event.target.value)} />}
      </Field>
      <ul className="flex flex-col gap-3">
        {rows.map((row, index) => {
          const n = index + 1;
          const id = row.line.id;
          return (
            <li key={id} className="flex flex-wrap items-start gap-2 border-b border-line pb-3">
              <Field label={t('sc_lineIngredient', { n })} error={fieldOf(id, 'ingredient_id')} className="min-w-[min(100%,13rem)] flex-1">
                {(control) => (
                  <select {...control} className={fieldClass} value={row.line.ingredientId ?? ''} onChange={(event) => change(id, { ingredientId: event.target.value ? Number(event.target.value) : null, unit: null })}>
                    <option value="">{ingredients.isPending ? t('loading') : t('sc_choose')}</option>
                    {list.map((item) => (
                      <option key={item.id} value={item.id}>
                        {item.name}
                      </option>
                    ))}
                  </select>
                )}
              </Field>
              <Field label={t('sc_lineQuantity', { n })} error={fieldOf(id, 'quantity') ?? (row.badQuantity ? t('sc_badNumber') : undefined)} className="w-32">
                {(control) => <input {...control} inputMode="decimal" className={fieldClass} value={row.line.quantity} onChange={(event) => change(id, { quantity: event.target.value })} />}
              </Field>
              <Field label={t('sc_lineUnit', { n })} error={fieldOf(id, 'unit')} className="w-28">
                {(control) => (
                  <select {...control} className={fieldClass} value={row.unit ?? ''} disabled={row.item === null} onChange={(event) => change(id, { unit: event.target.value as StockUnitKey })}>
                    {row.units.map((unit) => (
                      <option key={unit} value={unit}>
                        {t(`rcpt_u_${unit}`)}
                      </option>
                    ))}
                  </select>
                )}
              </Field>
              {lines.length > 1 && (
                <div className="pt-6">
                  <Button variant="ghost" icon={Trash2} aria-label={t('sc_removeLine', { n })} onClick={() => setLines((current) => current.filter((line) => line.id !== id))} />
                </div>
              )}
            </li>
          );
        })}
      </ul>
      {lines.length < MAX_LINES && (
        <div>
          <Button variant="secondary" icon={Plus} onClick={() => setLines((current) => [...current, emptyLine(nextId.current++)])}>
            {t('sc_addLine')}
          </Button>
        </div>
      )}
      <ErrorText message={general} />
      {unknown && (
        <p role="alert" className="text-footnote font-bold text-warning-soft-fg">
          {t('sc_unknown')}
        </p>
      )}
      <div className="flex flex-wrap gap-2">
        <Button loading={save.isPending} disabled={!ready} onClick={submit}>
          {t('sc_writeoffSave')}
        </Button>
        <Button variant="secondary" onClick={onClose} disabled={save.isPending}>
          {t('sc_cancel')}
        </Button>
      </div>
      {large && (
        <ConfirmDialog
          title={t('sc_largeTitle')}
          text={large.message}
          extra={
            large.names.length > 0 && (
              <ul className="flex flex-col gap-1 text-body font-bold text-fg">
                {large.names.map((name, index) => (
                  <li key={`${name}-${index}`}>{name}</li>
                ))}
              </ul>
            )
          }
          confirmLabel={t('sc_largeConfirm')}
          cancelLabel={t('sc_largeBack')}
          closeLabel={t('sc_close')}
          busy={save.isPending}
          onConfirm={() => {
            const input = { ...large.input, confirm: true };
            setLarge(null);
            send(input);
          }}
          onClose={() => setLarge(null)}
        />
      )}
    </Card>
  );
}
