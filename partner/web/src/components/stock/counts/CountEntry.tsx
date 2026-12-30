'use client';

import { useMemo, useRef, useState } from 'react';
import { Plus, RotateCcw, Send } from 'lucide-react';
import { Button, Card, ConfirmDialog, Field, fieldClass } from '@rizqim/ui';
import { UNITS_OF_BASE, useSaveStockCountLines, useStockCountAction, type StockBaseUnit, type StockCountDetail, type StockUnitKey } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { decimalInput, ErrorText, trimDecimal } from '../../costing/ingredients/shared';
import { describeError } from '../../menu/serverError';

// The blind entry table of a draft. It shows what was typed and nothing else: no balance, no expected quantity, to anyone.
// Each row saves itself when left; saves run one after another so an older one can never overwrite a newer one.

interface Edit {
  text: string;
  unit: StockUnitKey;
}

type RowState = { status: 'saving' | 'saved' } | { status: 'error'; message: string };

interface Row {
  id: number;
  name: string;
  base: StockBaseUnit;
  // The saved quantity in the base unit, as typed text
  saved: string | null;
}

const isBad = (text: string): boolean => text.trim() !== '' && decimalInput(text) === null;

export function CountEntry({ uuid, detail }: { uuid: string; detail: StockCountDetail }) {
  const { t } = useI18n();
  const [search, setSearch] = useState('');
  const [added, setAdded] = useState<ReadonlySet<number>>(new Set());
  const [edits, setEdits] = useState<Record<number, Edit>>({});
  const [states, setStates] = useState<Record<number, RowState>>({});
  const [confirming, setConfirming] = useState(false);
  const [flushing, setFlushing] = useState(false);
  const [notSaved, setNotSaved] = useState(false);
  const queue = useRef<Promise<void>>(Promise.resolve());
  // What the server was last given per row ("quantity|unit"), and the rows whose last save failed
  const sent = useRef<Record<number, string>>({});
  const failed = useRef(new Set<number>());
  const save = useSaveStockCountLines(uuid);
  const action = useStockCountAction(uuid);

  const all = useMemo<Row[]>(() => {
    const lines = new Map(detail.lines.map((line) => [line.ingredient_id, line]));
    const rows: Row[] = detail.ingredients.map((item) => {
      const line = lines.get(item.id);
      lines.delete(item.id);
      return { id: item.id, name: item.name, base: item.base_unit, saved: line ? trimDecimal(line.quantity) : null };
    });
    // A line whose ingredient has left the pick list since (archived)
    for (const line of lines.values()) rows.push({ id: line.ingredient_id, name: line.name ?? `#${line.ingredient_id}`, base: line.base_unit ?? 'piece', saved: trimDecimal(line.quantity) });
    return rows.sort((a, b) => a.name.localeCompare(b.name));
  }, [detail]);

  const valueOf = (row: Row): Edit => edits[row.id] ?? { text: row.saved ?? '', unit: row.base };
  const listed = all.filter((row) => row.saved !== null || added.has(row.id) || edits[row.id] !== undefined);
  const q = search.trim().toLowerCase();
  const shown = listed.filter((row) => row.name.toLowerCase().includes(q));
  const found = q === '' ? [] : all.filter((row) => !listed.includes(row) && row.name.toLowerCase().includes(q));
  const counted = listed.filter((row) => {
    const { text } = valueOf(row);
    return text.trim() !== '' && !isBad(text);
  }).length;
  const anyBad = listed.some((row) => isBad(valueOf(row).text));

  const commit = (row: Row, edit: Edit | undefined) => {
    if (!edit || isBad(edit.text)) return;
    const quantity = edit.text.trim() === '' ? null : decimalInput(edit.text);
    const signature = `${quantity ?? ''}|${edit.unit}`;
    const before = sent.current[row.id] ?? `${row.saved ?? ''}|${row.base}`;
    // An empty row the server never had needs nothing
    if (!failed.current.has(row.id) && (signature === before || (quantity === null && row.saved === null && sent.current[row.id] === undefined))) return;
    sent.current[row.id] = signature;
    failed.current.delete(row.id);
    setStates((current) => ({ ...current, [row.id]: { status: 'saving' } }));
    queue.current = queue.current.then(async () => {
      try {
        await save.mutateAsync([{ ingredient_id: row.id, quantity, unit: edit.unit }]);
        setStates((current) => ({ ...current, [row.id]: { status: 'saved' } }));
      } catch (error) {
        // A newer value of the row is waiting: its own save decides
        if (sent.current[row.id] !== signature) return;
        failed.current.add(row.id);
        const view = describeError(error, t);
        setStates((current) => ({ ...current, [row.id]: { status: 'error', message: Object.values(view.fields)[0] ?? view.message } }));
      }
    });
  };

  const submit = async () => {
    setFlushing(true);
    setNotSaved(false);
    await queue.current;
    setFlushing(false);
    if (failed.current.size > 0) {
      setNotSaved(true);
      setConfirming(false);
      return;
    }
    action.mutate({ action: 'submit' }, { onSettled: () => setConfirming(false) });
  };

  return (
    <Card className="flex flex-col gap-4">
      <p className="text-footnote font-bold text-warning-soft-fg">{t('cnt_entryNote')}</p>
      <div className="flex flex-wrap items-end gap-3">
        <Field label={t('cnt_search')} className="min-w-[min(100%,14rem)]">
          {(control) => <input {...control} className={fieldClass} value={search} onChange={(event) => setSearch(event.target.value)} />}
        </Field>
        <Button variant="secondary" icon={Plus} disabled={listed.length === all.length} onClick={() => setAdded(new Set(all.map((row) => row.id)))}>
          {t('cnt_addAll')}
        </Button>
        <p data-testid="progress" aria-live="polite" className="min-h-11 content-center text-body font-bold text-fg">
          {t('cnt_progress', { counted, total: all.length })}
        </p>
      </div>
      {found.length > 0 && (
        <div className="flex flex-wrap gap-2">
          {found.map((row) => (
            <Button key={row.id} variant="ghost" icon={Plus} onClick={() => setAdded((current) => new Set(current).add(row.id))}>
              {t('cnt_add', { name: row.name })}
            </Button>
          ))}
        </div>
      )}
      {listed.length === 0 && <p className="text-body text-fg-muted">{t('cnt_noRows')}</p>}
      <ul className="flex flex-col">
        {shown.map((row) => {
          const value = valueOf(row);
          const state = states[row.id];
          const change = (patch: Partial<Edit>): Edit => {
            const next = { ...value, ...patch };
            setEdits((current) => ({ ...current, [row.id]: next }));
            return next;
          };
          return (
            <li key={row.id} className="flex flex-wrap items-center gap-2 border-t border-line py-2">
              <span className="min-w-40 flex-1 text-body font-bold text-fg">{row.name}</span>
              <input
                aria-label={t('cnt_quantity', { name: row.name })}
                aria-invalid={isBad(value.text) || undefined}
                inputMode="decimal"
                className={`${fieldClass} w-32`}
                value={value.text}
                onChange={(event) => change({ text: event.target.value })}
                onBlur={() => commit(row, edits[row.id])}
                onKeyDown={(event) => {
                  if (event.key === 'Enter') commit(row, edits[row.id]);
                }}
              />
              <select
                aria-label={t('cnt_unit', { name: row.name })}
                className={`${fieldClass} w-28`}
                value={value.unit}
                onChange={(event) => {
                  const next = change({ unit: event.target.value as StockUnitKey });
                  if (next.text.trim() !== '') commit(row, next);
                }}
              >
                {UNITS_OF_BASE[row.base].map((unit) => (
                  <option key={unit} value={unit}>
                    {t(`rcpt_u_${unit}`)}
                  </option>
                ))}
              </select>
              <span className="min-w-32 text-footnote text-fg-muted" aria-live="polite">
                {isBad(value.text) ? (
                  <span className="font-bold text-danger-soft-fg">{t('cnt_badNumber')}</span>
                ) : state?.status === 'error' ? (
                  <span role="alert" className="font-bold text-danger-soft-fg">
                    {t('cnt_saveFailed', { message: state.message })}
                  </span>
                ) : state ? (
                  t(state.status === 'saving' ? 'cnt_saving' : 'cnt_saved')
                ) : null}
              </span>
              {state?.status === 'error' && <Button variant="ghost" icon={RotateCcw} aria-label={t('cnt_retrySave', { name: row.name })} onClick={() => commit(row, value)} />}
            </li>
          );
        })}
      </ul>
      <ErrorText message={notSaved ? t('cnt_notSaved') : action.isError ? describeError(action.error, t).message : null} />
      <div>
        <Button icon={Send} disabled={counted === 0 || anyBad} onClick={() => setConfirming(true)}>
          {t('cnt_submit')}
        </Button>
      </div>
      {confirming && (
        <ConfirmDialog
          title={t('cnt_submitTitle')}
          text={t('cnt_submitText', { counted, left: all.length - counted })}
          confirmLabel={t('cnt_submit')}
          cancelLabel={t('cnt_dialogBack')}
          closeLabel={t('cnt_close')}
          tone="primary"
          busy={flushing || action.isPending}
          onConfirm={() => void submit()}
          onClose={() => setConfirming(false)}
        />
      )}
    </Card>
  );
}
